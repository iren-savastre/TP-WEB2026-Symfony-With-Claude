# Étape 13 — CI GitHub Actions et préparation de la préproduction

- **Date** : 2026-12-07 13:08
- **Branche** : feature/13-ci-preproduction

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, recueil des décisions utilisateur (pas de VPS : préparer seulement ; F5 accepté et documenté ; F6 par canal Monolog dédié ; CI setup-php + service MariaDB), rédaction de la fiche et de la mémoire |
| auditeur-securite | opus | Audit ciblé de préparation à la préproduction (lecture seule) : 1 critique (stack en dev par défaut, profiler exposé si déployée telle quelle), 3 hautes (trusted_proxies, secrets/DSN de dev forcés, pas d'image prod), 9 moyennes, 8 basses ; `composer audit` sans vulnérabilité |
| devops | sonnet | Dockerfile multi-étapes (dev, build, prod, nginx-prod), `compose.prod.yaml` autonome, nginx prod durci, `.dockerignore`, CI GitHub Actions (tests + image prod), `vps-preprod.md` ; stack prod lancée en local avec variables factices (projet de test `ecommerce-preprod`, volumes de test supprimés par `down -v`) |
| dev-symfony | sonnet | Configuration prod (trusted_proxies/hosts/headers, sessions persistantes, UI kit EasyAdmin désactivé, exclusion Foundry), F4 LiipImagine, F6 journal d'audit admin, `SHOP_EMAIL` ; lints, 431 tests et PHPStan OK |
| testeur | sonnet | 31 tests de non-régression (journal admin, LiipImagine, configuration prod) ; aucun bug trouvé ; 462 tests OK |
| verificateur | haiku | Verdict OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `.env` — modifié
- `.dockerignore` — créé
- `.github/workflows/ci.yml` — créé
- `compose.yaml` — modifié
- `compose.prod.yaml` — créé
- `config/packages/framework.yaml` — modifié
- `config/packages/liip_imagine.yaml` — modifié
- `config/packages/monolog.yaml` — modifié
- `config/packages/notifier.yaml` — modifié
- `config/services.yaml` — modifié
- `docker/nginx/default.conf` — modifié
- `docker/nginx/prod/default.conf.template` — créé
- `docker/nginx/prod/hsts.conf` — créé
- `docker/php/Dockerfile` — modifié
- `docker/php/php.prod.ini` — créé
- `docs/devops/docker-setup.md` — modifié
- `docs/devops/vps-preprod.md` — créé
- `src/Controller/Admin/OrderCrudController.php` — modifié
- `src/EventSubscriber/AdminAuditSubscriber.php` — créé
- `src/Service/Admin/AdminAuditLogger.php` — créé
- `src/Service/Catalog/StockAdjuster.php` — modifié
- `src/Service/Order/AdminOrderTransitions.php` — modifié
- `templates/catalog/_card.html.twig` — modifié
- `templates/catalog/show.html.twig` — modifié
- `templates/components/CartLiveComponent.html.twig` — modifié
- `templates/order/_summary.html.twig` — modifié
- `tests/Functional/Admin/JournalAuditAdminTest.php` — créé
- `tests/Functional/Catalog/ImagesLiipImagineTest.php` — créé
- `tests/Integration/Admin/JournalAuditServicesTest.php` — créé
- `tests/Support/EspionJournalAdmin.php` — créé
- `tests/Unit/Config/ConfigurationProductionTest.php` — créé
- `documentation-dev/2026-12-07_13-08_Etape-13-CI-et-preproduction.md` — créé
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié

## Résumé des changements

- **CI** (`ci.yml`, push et pull request, actions épinglées par SHA) : job `tests` (PHP 8.5 via setup-php, service MariaDB 11.4, `composer validate --strict --no-check-publish`, lints, migrations + `schema:validate` sur `app_test`, cache test + PHPStan, PHPUnit) ; job `image-prod` (build des cibles `prod` et `nginx-prod`, `lint:container` prod dans l'image, absence de composer/git/phpunit, utilisateur non root, `nginx -t`).
- **Image de production** : Dockerfile multi-étapes, contexte racine ; `composer install --no-dev --classmap-authoritative`, `dump-env prod`, `asset-map:compile`, cache chauffé ; `php.prod.ini` (erreurs masquées, OPcache sans revalidation + preload) ; `www-data`, healthcheck ; image nginx embarquant `public/` compilé. Cible `dev` inchangée dans son comportement. Versions épinglées (php-extension-installer 2.13.4, Mailpit v1.34.1).
- **`compose.prod.yaml`** autonome : `APP_ENV=prod`, `APP_DEBUG=0`, secrets obligatoires `${VAR:?}`, sous-réseau fixe `172.30.0.0/24`, worker borné (`--time-limit=3600 --memory-limit=128M --limit=500`), volumes persistants (`var/share`, `var/log`, uploads, cache media en `:ro` côté nginx), nginx sur `127.0.0.1`, ni phpMyAdmin ni Mailpit, `restart`, healthchecks, `no-new-privileges`, rotation des logs Docker.
- **nginx prod** : `server_tokens off` (aussi en dev), `server_name` par envsubst + serveur par défaut `444`, HSTS `max-age=300` si `X-Forwarded-Proto: https`, `client_max_body_size 3M`, `real_ip`.
- **Configuration Symfony** : `trusted_proxies` / `trusted_headers` / `trusted_hosts` en prod (variables `TRUSTED_PROXIES`, `TRUSTED_HOSTS`) ; sessions en fichier dans `%kernel.share_dir%/sessions` ; `easyadmin.ui_kit.enabled: false` en prod ; DataFixtures/Factory/Story exclus des services en prod ; handler `deprecation` retiré en prod ; `SHOP_EMAIL` (services et notifier).
- **F4** : `liip_imagine.data_root` restreint à `public/uploads/products`, gabarits passant le nom de fichier seul, `twig.mode: lazy`.
- **F6** : canal Monolog `admin` (JSON sur stderr en prod, `var/log/admin.log` en dev) ; `AdminAuditSubscriber` (création, modification avec changeset — valeurs seulement pour prix, stock, actif, roles, catégorie, position —, suppression) ; journalisation des transitions admin, des refus (warning) et des ajustements de stock ; UUID de l'admin, jamais d'e-mail, de hash ni de jeton.
- **F5** : risque accepté, documenté dans `vps-preprod.md`.
- **Documentation** : `vps-preprod.md` (prérequis, reverse proxy, secrets et rotation, déploiement, test de fumée `/_profiler` → 404, sauvegardes, logs, surveillance `messenger:failed`, points ouverts).

## Raison

Étape 13 de `PLAN.md` : intégration continue à chaque push et préparation d'un déploiement de préproduction sain derrière un reverse proxy HTTPS, en traitant les reportés de l'audit étape 12 et les constats de l'audit ciblé. Aucun VPS n'existe encore : rien n'a été déployé.

## Vérification

`verificateur` : **OK** — `lint:container` dev, test et prod ; `lint:twig` (25) ; `lint:yaml` (32) ; PHPStan 0 erreur ; PHPUnit 462 tests, 1601 assertions ; `docker compose config` dev et prod (variables factices) ; http://localhost:8000 → 200.
Non vérifié : exécution réelle de la CI sur GitHub ; comportement derrière un vrai reverse proxy (IP `172.30.0.1` à confirmer sur le VPS).

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise, À faire, Décisions, Points ouverts. `PLAN.md` : case CI cochée.

## Message de commit proposé

```
feat: CI GitHub Actions, image de production, compose.prod.yaml et durcissement préproduction

- CI : lints, migrations, PHPStan, PHPUnit et build de l'image prod
- Dockerfile multi-étapes (dev, prod, nginx-prod), nginx prod durci
- trusted_proxies/hosts, sessions persistantes, UI kit EasyAdmin désactivé en prod
- F4 : LiipImagine restreint à public/uploads/products
- F6 : journal d'audit des actions admin (canal Monolog admin)
- procédure de préproduction (docs/devops/vps-preprod.md), F5 accepté

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
```
