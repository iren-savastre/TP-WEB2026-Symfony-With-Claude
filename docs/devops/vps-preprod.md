# Déploiement sur le VPS de préproduction

**État : préparé, non déployé.** Aucun VPS n'existe encore. Ce document décrit l'infrastructure prête (`compose.prod.yaml`, cible `prod` de `docker/php/Dockerfile`, `docker/nginx/prod/`) et la procédure à suivre le jour venu. **Le déploiement n'intervient qu'après un passage de l'agent `auditeur-securite`** sur l'état à déployer.

Fichiers concernés : `compose.prod.yaml` (stack autonome, projet `ecommerce-preprod`), `docker/php/Dockerfile` (cibles `prod` et `nginx-prod`), `docker/php/php.prod.ini`, `docker/nginx/prod/default.conf.template`, `docker/nginx/prod/hsts.conf`, `.dockerignore`.

## 1. Prérequis du VPS

- Linux à jour, Docker Engine et plugin Compose v2 ; utilisateur de déploiement non root membre du groupe `docker`.
- Pare-feu : seuls 22 (SSH, idéalement par clé uniquement) et 443/80 (reverse proxy) ouverts. **Aucun autre port** : ni 8000 (nginx de la stack), ni 3306, ni phpMyAdmin.
- Un nom de domaine pointant vers le VPS.
- Un **reverse proxy HTTPS externe à la stack** (Caddy, Traefik ou nginx de l'hôte) qui termine TLS et transmet vers `127.0.0.1:8000`. Il doit :
  - **ajouter** l'adresse du client à `X-Forwarded-For` ;
  - **écraser** `X-Forwarded-Proto` (`https`) et `X-Forwarded-Host` (jamais les relayer tels que reçus du client) ;
  - conserver l'en-tête `Host` d'origine.
- Un relais SMTP réel pour `MAILER_DSN` (pas de Mailpit en préproduction).

## 2. Architecture déployée

| Service | Image | Rôle |
|---|---|---|
| `nginx` | cible `nginx-prod` (`nginx:1.27-alpine` + `public/` compilé) | Publié **uniquement sur `127.0.0.1:${NGINX_PORT:-8000}`**. Sert assets, uploads, miniatures ; délègue le PHP à `php:9000`. |
| `php` | cible `prod` (code, dépendances `--no-dev` et cache embarqués) | PHP-FPM, utilisateur `www-data`, OPcache sans revalidation + préchargement. Ni Composer ni git. |
| `worker` | même image que `php` | `messenger:consume async --time-limit=3600 --memory-limit=128M --limit=500 -v`, relancé par `restart: unless-stopped`. |
| `database` | `mariadb:11.4` | Aucun port publié, pas de script d'init de base de test. |

Pas de phpMyAdmin ni de Mailpit. Réseau Docker au sous-réseau fixe `172.30.0.0/24` (la passerelle `172.30.0.1` est l'adresse du reverse proxy vue par nginx).

Volumes nommés persistants : `database_data`, `sessions_data` (**`var/share` entier** : les sessions sont dans `var/share/prod/sessions`, par environnement), `logs_data` (`var/log`), `uploads_data` (`public/uploads/products`, monté `:ro` dans nginx), `media_cache_data` (`public/media/cache`, `:ro` dans nginx). Le conteneur `php` démarre avant `nginx` (healthcheck) : les volumes sont ainsi créés avec les droits de `www-data`.

nginx (`default.conf.template`) : `server_tokens off`, serveur par défaut qui coupe (`return 444`) toute requête dont le `Host` n'est pas `SERVER_NAME`, `client_max_body_size 3M`, HSTS `max-age=300` (sans `includeSubDomains` ni `preload`) émis seulement si `X-Forwarded-Proto: https`, `set_real_ip_from 172.30.0.1` (journaux nginx avec la vraie IP client). `/healthz` répond 200 pour le healthcheck.

## 3. Variables d'environnement et secrets

Aucun secret n'est versionné ni embarqué dans l'image. `compose.prod.yaml` n'a **aucune valeur par défaut** pour les secrets : une variable absente fait échouer `docker compose` (`${VAR:?...}`). Les vraies variables d'environnement l'emportent toujours sur les fichiers `.env` de Symfony (y compris le `.env.local.php` généré au build).

| Variable | Rôle |
|---|---|
| `APP_SECRET` | Secret Symfony (CSRF, remember-me, URL signées). |
| `DB_USER`, `DB_PASSWORD`, `DB_NAME`, `DB_ROOT_PASSWORD` | Base MariaDB ; `DATABASE_URL` en est déduite par le compose. Mots de passe sans caractère à encoder dans une URL (hexadécimal). |
| `MAILER_DSN` | Relais SMTP réel. |
| `TRUSTED_HOSTS` | Regex **ancrée** du nom d'hôte public, ex. `'^preprod\.example\.com$'` (entre quotes simples dans le fichier d'environnement). **Exacte, jamais `.*`** : les liens de vérification d'adresse e-mail sont construits avec l'hôte de la requête (ADR 0012, audit étape 18, B1) ; une valeur trop large permettrait de faire envoyer par la boutique un e-mail dont le lien pointe vers un autre domaine. |
| `TRUSTED_PROXIES` | Défaut `172.30.0.1` (passerelle du sous-réseau fixé). **Sans elle, cookies sans `Secure` et limiteurs partagés derrière le proxy.** |
| `DEFAULT_URI` | URL publique (`https://...`) pour les URL générées hors requête (worker, e-mails). |
| `SHOP_EMAIL` | Adresse d'expédition des e-mails. |
| `SERVER_NAME` | Nom d'hôte pour nginx (même domaine que `TRUSTED_HOSTS`). |
| `NGINX_PORT` | Port local de nginx (défaut 8000). |

Stockage : fichier **`.env.prod.local`** sur le VPS, hors dépôt (déjà couvert par `.gitignore` : `.env.*.local`), droits `chmod 600`, propriétaire l'utilisateur de déploiement. Commande : `docker compose -f compose.prod.yaml --env-file .env.prod.local ...`. Alternative possible plus tard : coffre Symfony (`secrets:set`), la clé de déchiffrement `config/secrets/prod/prod.decrypt.private.php` restant hors dépôt.

Génération (ne rien coller dans une conversation ni un ticket) :

```bash
openssl rand -hex 32   # APP_SECRET, DB_PASSWORD, DB_ROOT_PASSWORD (une valeur distincte chacun)
```

Rotation : changer `APP_SECRET` invalide les sessions « se souvenir de moi » et les liens signés (acceptable en préproduction) ; après modification de `.env.prod.local`, `docker compose ... up -d` recrée php et worker. Changer `DB_PASSWORD` exige aussi `ALTER USER` dans MariaDB (la variable ne s'applique qu'à l'initialisation du volume). Rotation recommandée à chaque départ d'une personne ayant eu accès au VPS.

## 4. Procédure de déploiement

Depuis le VPS, dans le dépôt cloné (étiquette ou commit audité) :

```bash
git fetch && git checkout <commit-audité>
alias dc='docker compose -f compose.prod.yaml --env-file .env.prod.local'

dc build                          # construit php (cible prod) et nginx (cible nginx-prod)
dc up -d database                 # attendre « healthy »
dc run --rm php php bin/console doctrine:migrations:migrate -n
dc run --rm php php bin/console doctrine:schema:validate
dc up -d                          # (re)crée nginx, php, worker
dc exec php php bin/console messenger:stop-workers   # le worker se relance avec le nouveau code
```

**Premier déploiement après la correction F4** (`liip_imagine` restreint à `public/uploads/products`) : purger les miniatures générées avec l'ancienne configuration :

```bash
dc exec php php bin/console liip:imagine:cache:remove
```

**Test de fumée** (depuis le VPS, avec l'en-tête `Host` du site) :

```bash
curl -sI -H 'Host: preprod.example.com' -H 'X-Forwarded-Proto: https' http://127.0.0.1:8000/ | head -5
curl -s -o /dev/null -w '%{http_code}\n' -H 'Host: preprod.example.com' http://127.0.0.1:8000/_profiler   # attendu : 404
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8000/                                          # Host inconnu : 000 (connexion coupée, 444)
```

Puis depuis l'extérieur : page d'accueil en HTTPS, connexion, cookie de session avec `Secure` et `HttpOnly`, `/admin` redirige vers la connexion, `/admin/_ea_ui_kit` répond 404, en-tête `Strict-Transport-Security` présent, aucun en-tête `Server` détaillé ni `X-Powered-By`.

Retour arrière : relancer `dc build` sur le commit précédent. Les migrations ne sont pas réversibles automatiquement : restaurer la sauvegarde pré-déploiement si une migration est en cause.

Aucune commande destructrice n'est à lancer sans réflexion : **`dc down -v` supprime les volumes (base, uploads, sessions)**.

## 5. Sauvegardes

À mettre en place avant d'accueillir des données réelles (cron sur le VPS, copie hors serveur, chiffrée) :

- **Base** : `dc exec -T database sh -c 'mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --single-transaction --routines --all-databases' | gzip > sauvegarde-$(date +%F).sql.gz` ; sauvegarde avant chaque migration ; restauration testée au moins une fois.
- **Uploads** : volume `uploads_data` (`public/uploads/products`), par exemple `docker run --rm -v ecommerce-preprod_uploads_data:/data:ro -v "$PWD":/backup alpine tar czf /backup/uploads-$(date +%F).tgz -C /data .`. Les miniatures (`media_cache_data`) se régénèrent : inutile de les sauvegarder.
- Conserver `.env.prod.local` dans un coffre de mots de passe, pas dans la sauvegarde en clair.

## 6. Journaux

- Tout part sur stdout/stderr, collecté par Docker. `compose.prod.yaml` configure le pilote `json-file` avec **rotation** (10 Mo × 5 fichiers par service) : pas de journal qui grossit sans fin.
- **Audit des actions du back-office** (finding F6) : canal Monolog `admin`, JSON sur stderr (conteneur `php`), champ `channel=admin`. Aucun fichier `admin.log` en production. Consultation : `dc logs php | grep '"channel":"admin"'`. Les journaux Docker étant locaux et rotatifs (≈ 50 Mo), les exporter hors du VPS (agent de collecte, ou `docker logs` archivé par cron) si une conservation plus longue est requise.
- Journaux d'accès nginx : `dc logs nginx`. Les `/uploads/` et `/assets/` ne sont pas journalisés.
- Volume `logs_data` (`var/log`) : monté par précaution, normalement vide en production (Monolog écrit sur stderr).
- Point de vigilance : le jeton CSRF des transitions de commande d'EasyAdmin passe dans la query string (`_token`) et apparaît donc dans les journaux d'accès nginx. Jeton à usage limité dans le temps, accès aux journaux à restreindre.

## 7. Surveillance

```bash
dc ps                                                       # tous « healthy » / « Up »
dc exec php php bin/console messenger:failed:show           # messages en échec (e-mails non partis)
dc exec php php bin/console messenger:failed:retry          # après correction
dc logs --tail 100 worker
```

À contrôler après chaque déploiement et régulièrement. Un worker qui redémarre en boucle (`Restarting`) signale généralement une migration non appliquée ou une base injoignable.

## 8. phpMyAdmin et accès à la base

Pas de phpMyAdmin dans la stack de préproduction. En cas de besoin ponctuel : tunnel SSH vers un client local, par exemple `ssh -L 3307:<IP du conteneur database>:3306 user@vps` (adresse obtenue par `docker inspect`), ou directement `dc exec database mariadb -u app -p`. Ne jamais publier le port 3306 ni lancer phpMyAdmin sur le VPS.

## 9. Risque accepté : images remplacées ou supprimées (finding F5)

`vich_uploader` est configuré avec `delete_on_update: false` et `delete_on_remove: false` : l'image d'un produit remplacée ou supprimé reste sur le disque et **reste servie** par nginx (`/uploads/products/<fichier>`) à quiconque connaît l'URL. C'est **voulu et accepté** : l'historique des commandes (`OrderItem.productImage`, snapshot immuable) référence le nom de fichier au moment de l'achat. Conséquences : l'espace disque croît lentement ; une image retirée pour raison légale ne disparaît pas automatiquement. Procédure en cas de retrait forcé : supprimer le fichier dans le volume (`dc exec php rm public/uploads/products/<fichier>`), puis `liip:imagine:cache:remove` ; l'historique affichera alors une image manquante.

## 10. Points ouverts

- **CSP complète** (avec nonces) : le `Content-Security-Policy` actuel se limite à `frame-ancestors 'none'` à cause de l'importmap inline d'AssetMapper.
- **HSTS** volontairement à `max-age=300` : à relever (puis `includeSubDomains`) une fois le HTTPS stable. Pas de `preload`.
- Jeton CSRF des transitions admin dans la query string (voir §6).
- Pas d'intégration/déploiement continu : la CI (`.github/workflows/ci.yml`) vérifie seulement ; le déploiement est manuel.
- Sauvegardes, supervision externe et exportation des journaux : procédures décrites, à automatiser sur le VPS réel.
- Sous-réseau fixe `172.30.0.0/24` : à changer s'il entre en conflit avec le réseau du VPS (modifier alors `compose.prod.yaml`, `TRUSTED_PROXIES` et `set_real_ip_from` ensemble).
- Vérifier sur le VPS réel que l'adresse source vue par nginx pour le reverse proxy est bien `172.30.0.1` (selon la configuration Docker) ; sinon adapter `TRUSTED_PROXIES` et `set_real_ip_from`.
