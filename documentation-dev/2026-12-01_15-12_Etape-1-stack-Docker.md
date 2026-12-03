# Étape 1 — Stack Docker de dev

- **Date** : 2026-12-01 15:12
- **Branche** : feature/03-devops-docker

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Brief de `devops`, relecture de `compose.yaml`, mise à jour de `PLAN.md` et de la mémoire, rédaction de la fiche |
| devops | sonnet | Création de `compose.yaml` et `docker/`, build et démarrage de la stack, vérifications : OK |
| verificateur | haiku | Vérification de la stack : OK ; lints Symfony et PHPUnit non exécutables (pas de squelette) |

**Échecs et reprises** : aucun (un premier essai de `devops` a échoué sans rien écrire à cause de la conversion des chemins par Git Bash, corrigée avec `MSYS_NO_PATHCONV=1`).

## Fichier(s) modifié(s)

- `compose.yaml` — créé
- `docker/php/Dockerfile` — créé
- `docker/php/php.ini` — créé
- `docker/nginx/default.conf` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-01_15-12_Etape-1-stack-Docker.md` — créé

## Résumé des changements

- `compose.yaml` (projet `ecommerce-sandbox`) : `nginx` 1.27 (port 8000), `php` construit depuis `docker/php` (UID/GID 1000, `DATABASE_URL` et `MAILER_DSN` injectés), `database` MariaDB 11.4 (volume `database_data`, healthcheck, port non publié), `phpmyadmin` (8080), `mailer` Mailpit (8025). Ports surchargeables par variables.
- Dockerfile PHP 8.5-fpm : extensions `intl`, `pdo_mysql`, `zip`, `gd`, `opcache`, Composer 2, utilisateur `app` (1000:1000).
- `php.ini` de dev (Europe/Paris, 512M, erreurs affichées, opcache avec revalidation).
- Nginx : racine `public/`, front controller `index.php` uniquement, `/uploads/products/` servi directement.

## Raison

Étape 1 de `PLAN.md` : toutes les briques tournent dans Docker. La stack démarre sans application et laisse la place au squelette Symfony de l'étape 2.

## Vérification

`verificateur` : OK — `docker compose config` valide, 5 services démarrés (`database` et `mailer` healthy), extensions PHP présentes, PHP 8.5.13, Composer 2.11.3, uid 1000, `nginx -t` OK, connexion PDO à MariaDB 11.4.14 OK, HTTP 8000 → 404 (attendu), 8081 → 200, 8025 → 200. Lints Symfony et PHPUnit : non exécutables tant que le squelette n'existe pas, à revérifier à l'étape 2.

Port réellement utilisé pour phpMyAdmin : 8081 (`PHPMYADMIN_PORT=8081`), car 8080 est occupé par l'Apache local de WSL.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire ».

## Message de commit proposé

```
feat: ajouter la stack Docker de dev (nginx, php 8.5-fpm, MariaDB 11.4, phpMyAdmin, Mailpit)
```
