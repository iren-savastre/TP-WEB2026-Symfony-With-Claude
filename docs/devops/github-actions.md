# Intégration continue (GitHub Actions)

Un seul workflow : `.github/workflows/ci.yml`, nommé **CI**. Il vérifie le code (lints, analyse statique, migrations, tests) et la construction de l'image de production. **Il ne déploie rien.**

## 1. Déclencheurs et réglages généraux

| Réglage | Valeur | Effet |
|---|---|---|
| `on` | `push`, `pull_request` | Chaque push, sur toute branche, et chaque pull request. |
| `permissions` | `contents: read` | Le jeton du workflow ne peut que lire le dépôt. |
| `concurrency` | groupe `ci-${{ github.ref }}`, `cancel-in-progress: true` | Un nouveau push sur la même branche annule l'exécution en cours de cette branche (statut « Cancelled », pas un échec). |
| `runs-on` | `ubuntu-24.04` | Pour les deux jobs. |
| `timeout-minutes` | `20` | Par job. |

Les actions sont épinglées par SHA de commit (version en commentaire) :

| Action | Version |
|---|---|
| `actions/checkout` | v7.0.1 (`3d3c42e…`) |
| `shivammathur/setup-php` | v2 (`d52fc21…`) |
| `actions/cache` | v6.1.0 (`55cc834…`) |

Les deux jobs, `tests` et `image-prod`, n'ont pas de dépendance entre eux (`needs` absent) : ils s'exécutent en parallèle.

## 2. Job `tests` — « Lint, PHPStan, tests »

### Environnement

- **PHP 8.5** installé sur le runner par `shivammathur/setup-php` (pas les images Docker du projet), avec :
  - extensions : `intl`, `pdo_mysql`, `gd`, `zip`, `mbstring`, `ctype`, `iconv`, `opcache` (les mêmes que `docker/php/Dockerfile`) ;
  - `ini-values` : `opcache.enable_cli=0`, `memory_limit=512M` ;
  - `coverage: none` (ni Xdebug ni pcov) ;
  - `tools: composer:v2`.
- **Service MariaDB** : image `mariadb:11.4`, port `3306:3306`, `MARIADB_ROOT_PASSWORD: ci_root_password` (mot de passe jetable, propre à ce job). Healthcheck `healthcheck.sh --connect --innodb_initialized` (intervalle 10 s, délai 5 s, 10 essais) : les étapes ne démarrent qu'une fois la base prête.
- **Variables d'environnement du job** :
  - `APP_ENV: test` — toutes les commandes `bin/console` du job tournent en environnement `test` ;
  - `DATABASE_URL: "mysql://root:ci_root_password@127.0.0.1:3306/app?serverVersion=11.4.0-MariaDB&charset=utf8mb4"`. En env `test`, Doctrine ajoute le suffixe `_test` (`dbname_suffix` de `config/packages/doctrine.yaml`) : la base réellement utilisée est **`app_test`**.

### Étapes, dans l'ordre

| # | Étape | Commande(s) |
|---|---|---|
| 1 | Récupérer le code | `actions/checkout` |
| 2 | Installer PHP 8.5 | `shivammathur/setup-php` (voir ci-dessus) |
| 3 | Repérer le cache Composer | `composer config cache-files-dir` (sortie `dir`) |
| 4 | Cache Composer | `actions/cache` sur ce dossier ; clé `composer-<OS>-<hash de composer.lock>`, clé de repli `composer-<OS>-` |
| 5 | Valider `composer.json` et `composer.lock` | `composer validate --strict --no-check-publish` |
| 6 | Installer les dépendances | `composer install --prefer-dist --no-progress` (dépendances de dev comprises) |
| 7 | Lint du conteneur, de Twig et de YAML | `php bin/console lint:container`<br>`php bin/console lint:twig templates/`<br>`php bin/console lint:yaml config/ translations/` |
| 8 | Contrôle des traductions | `php bin/console lint:translations`, puis `php bin/console debug:translation "$locale" --domain="$domain" --only-missing` pour chaque langue `en`, `nl`, `ro` et chaque domaine `messages`, `validators`, `emails` |
| 9 | Base de test et migrations | `php bin/console doctrine:database:create --if-not-exists`<br>`php bin/console doctrine:migrations:migrate --no-interaction`<br>`php bin/console doctrine:schema:validate` |
| 10 | PHPStan | `php bin/console cache:warmup` (env `test` par la variable du job), puis `vendor/bin/phpstan analyse --no-progress` |
| 11 | PHPUnit | `php bin/phpunit` |

Remarques :
- **Seul cache** : celui des archives Composer (étapes 3 et 4). `vendor/` n'est pas mis en cache ; le job `image-prod` n'a aucun cache.
- Les étapes `run` de plusieurs lignes s'exécutent avec `bash -e` (comportement par défaut de GitHub Actions) : la première commande en échec arrête l'étape. Dans la boucle de l'étape 8, seule la première combinaison langue/domaine fautive est donc signalée.
- **Étape 8** : `debug:translation` sort en code 65 si un message utilisé dans le code ou les gabarits n'existe dans aucun catalogue. Le repli sur le français masque une clé absente seulement en `en`, `nl` ou `ro` : ce cas est couvert par PHPUnit (`tests/Unit/Traductions/PariteCataloguesTest.php`). La commande est limitée aux domaines du projet, car les gabarits d'EasyAdmin (domaine `_undefined`) apportent leurs propres traductions. Détail : [docker-setup.md, « Contrôle des traductions »](docker-setup.md#contrôle-des-traductions-étape-14-adr-0008-8--ro-ajouté-à-létape-16-adr-0010).
- **Étape 10** : `phpstan.dist.neon` (niveau 6, `src` et `tests`, extensions Symfony et Doctrine, sans baseline) lit le conteneur de **test** compilé, `var/cache/test/App_KernelTestDebugContainer.xml` (`containerXmlPath`). D'où le `cache:warmup` juste avant, en env `test`.
- **Étape 11** : `bin/phpunit` est appelé via `php`, car le fichier est versionné sans bit d'exécution (commits depuis Windows, `core.fileMode=false`). `phpunit.dist.xml` force `APP_ENV=test`. Les tests utilisent la base `app_test` migrée à l'étape 9.

## 3. Job `image-prod` — « Image de production »

Vérifie que l'image de préproduction se construit et démarre, sans base de données.

| # | Étape | Commande |
|---|---|---|
| 1 | Récupérer le code | `actions/checkout` |
| 2 | Construire l'image php (cible `prod`, sans dépendances de dev) | `docker build -f docker/php/Dockerfile --target prod -t ci-php-prod .` |
| 3 | Construire l'image nginx (cible `nginx-prod`) | `docker build -f docker/php/Dockerfile --target nginx-prod -t ci-nginx-prod .` |
| 4 | Compiler le conteneur Symfony en prod | `docker run --rm` de `ci-php-prod` avec `php bin/console lint:container`, et des valeurs factices : `APP_ENV=prod`, `APP_DEBUG=0`, `APP_SECRET`, `DATABASE_URL`, `MAILER_DSN=null://null`, `TRUSTED_HOSTS`, `TRUSTED_PROXIES`, `DEFAULT_URI`, `SHOP_EMAIL`. Seul le démarrage du noyau est vérifié (aucune connexion à la base). |
| 5 | Vérifier l'image prod | `sh -c '! command -v composer && ! command -v git && [ "$(id -u)" != 0 ] && [ ! -d vendor/phpunit ]'` : ni Composer, ni git, utilisateur non root, pas de PHPUnit (donc pas de dépendances de dev). |
| 6 | Vérifier la configuration nginx | `docker run --rm --add-host php:127.0.0.1 -e SERVER_NAME=ci.invalid ci-nginx-prod sh -c '/docker-entrypoint.d/20-envsubst-on-templates.sh && nginx -t'` (hôte `php` factice : nginx résout `fastcgi_pass` au chargement). |

## 4. Reproduire les contrôles en local

Depuis la racine du projet dans WSL, stack de dev démarrée (`docker compose up -d`). Le conteneur `php` utilise la base `app_test` du service `database` (voir [docker-setup.md, « Base de test `app_test` »](docker-setup.md#base-de-test-app_test)). En local, `APP_ENV` vaut `dev` par défaut : préciser `--env=test` ou `APP_ENV=test` là où la CI s'appuie sur sa variable de job.

| Contrôle CI | Commande locale |
|---|---|
| Validation Composer | `docker compose exec php composer validate --strict --no-check-publish` |
| Lints | `docker compose exec php php bin/console lint:container`<br>`docker compose exec php php bin/console lint:twig templates/`<br>`docker compose exec php php bin/console lint:yaml config/ translations/` |
| Traductions | `docker compose exec php php bin/console lint:translations`<br>`docker compose exec php sh -c 'for l in en nl ro; do for d in messages validators emails; do php bin/console debug:translation $l --domain=$d --only-missing \|\| echo "ÉCHEC $l $d"; done; done'` |
| Migrations sur la base de test | `docker compose exec php php bin/console doctrine:migrations:migrate --env=test --no-interaction`<br>`docker compose exec php php bin/console doctrine:schema:validate --env=test` |
| PHPStan | `docker compose exec -e APP_ENV=test php php bin/console cache:warmup`<br>`docker compose exec php vendor/bin/phpstan analyse --no-progress` |
| PHPUnit | voir ci-dessous |
| Image de production | depuis WSL (hors conteneur) : les commandes `docker build` / `docker run` du job `image-prod`, telles quelles |

**PHPUnit en local** : rediriger la sortie dans un fichier du conteneur, puis le lire (lancé depuis Claude Code via `wsl.exe`, un run complet dont la sortie passe par le tuyau peut se figer) :

```bash
docker compose exec -T php sh -c 'php bin/phpunit > var/phpunit-out.txt 2>&1; echo EXIT $? >> var/phpunit-out.txt'
docker compose exec php tail -n 30 var/phpunit-out.txt
```

`EXIT 0` en dernière ligne = suite verte. Après un blocage : `docker compose restart php`, puis `docker compose exec php php bin/console doctrine:database:drop --env=test --force --if-exists` (recréer ensuite la base et la migrer).

Pièges :
- Une commande `sh -c '…'` passée par `wsl.exe` depuis Git Bash : échapper les variables (`\$l`), sinon WSL les remplace par du vide.
- La CI tourne sur une base **neuve** à chaque exécution ; la base `app_test` locale, elle, persiste. Une migration qui passe en local sur une base déjà migrée peut échouer en CI : en cas de doute, supprimer puis recréer `app_test` avant de migrer.

## 5. Lire un échec dans l'onglet Actions

1. Sur GitHub, onglet **Actions** du dépôt (ou section « Checks » de la pull request, lien « Details ») : chaque exécution du workflow **CI** porte le message du commit et la branche.
2. Ouvrir l'exécution en échec (croix rouge), puis le job concerné : **Lint, PHPStan, tests** ou **Image de production**.
3. L'étape fautive est marquée d'une croix : la déplier pour voir la sortie. Les étapes suivantes du job sont ignorées ; l'autre job continue (pas de dépendance entre eux).
4. Repérer le contrôle d'après le nom de l'étape :
   - *Valider composer.json…* : `composer.lock` pas à jour ou `composer.json` invalide → `composer update --lock` en local, puis commit du lock.
   - *Lint…* : le message donne le fichier et la ligne (gabarit Twig, YAML, service mal câblé).
   - *Contrôle des traductions* : `lint:translations` signale une erreur de syntaxe (ICU) ; `debug:translation` affiche un tableau des messages manquants pour la langue et le domaine en cours, et sort en code 65.
   - *Base de test et migrations* : erreur SQL d'une migration, ou `doctrine:schema:validate` qui signale un mapping non synchronisé avec la base (migration manquante).
   - *PHPStan* : liste des erreurs par fichier et ligne, avec leur identifiant.
   - *PHPUnit* : le récapitulatif en fin de sortie liste les tests en échec ou en erreur, avec le message et la trace.
   - *Image de production* : échec de `docker build` (étape du Dockerfile en cause), de `lint:container` en prod (variable d'environnement ou service propre à la prod), ou de `nginx -t`.
5. Reproduire en local (section 4), corriger, pousser : une nouvelle exécution démarre et annule celle encore en cours sur la même branche. Le bouton **Re-run jobs** relance une exécution sans nouveau commit (utile pour un échec passager, par exemple au démarrage du service MariaDB).

## 6. Ce que la CI ne fait pas

- **Pas de déploiement automatique.** La préproduction est déployée **à la main, par le formateur, sur son VPS**, selon la procédure de [vps-preprod.md](vps-preprod.md). La CI se contente de vérifier que l'image de production se construit.
- **N'utilise pas les images Docker du projet pour les tests** (choix de l'étape 13) : PHP est installé par `setup-php`, la base est un service MariaDB 11.4 ; seul le job `image-prod` construit les images, sans les exécuter contre une base.
- Pas de mesure de couverture (`coverage: none`), pas de PHP-CS-Fixer (choix de l'étape 12 : PHPStan seul).
- Pas de chargement des fixtures, pas de test dans un navigateur (le JavaScript, dont les jetons CSRF stateless, n'est pas exécuté par les tests fonctionnels).
- Pas de publication d'image dans un registre, pas de secrets GitHub utilisés (identifiants factices ou jetables uniquement).
