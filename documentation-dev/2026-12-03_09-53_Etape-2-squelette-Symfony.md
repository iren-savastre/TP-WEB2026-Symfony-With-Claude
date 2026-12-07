# Étape 2 — Squelette Symfony 7.4 LTS webapp

- **Date** : 2026-12-03 09:53
- **Branche** : feature/04-install-symfony

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Brief de `dev-symfony`, diagnostic et relance de phpMyAdmin sur 8081, arbitrage du verdict, mise à jour de `PLAN.md` et de la mémoire, rédaction de la fiche |
| dev-symfony | sonnet | Génération du squelette `symfony/skeleton:7.4.*` + `webapp` dans le conteneur `php`, configuration `.env`, ajout de `strict_types` : OK |
| verificateur | haiku | Lints, PHPUnit, `about`, connexion BDD, Compose, HTTP : OK ; un écart signalé (`config/reference.php` sans `strict_types`) |

**Échecs et reprises** : `verificateur` a rendu ÉCHEC pour un seul point : `config/reference.php` sans `declare(strict_types=1);`. Ce fichier est régénéré automatiquement par Symfony (réécrit pendant la vérification elle-même), donc l'ajout manuel est perdu. La session principale l'exclut de la règle (décision notée dans `.claude/MEMORY.md`) ; verdict retenu : OK. Chez `dev-symfony`, un premier essai de copie du squelette a échoué (nettoyage prématuré du dossier temporaire), refait sans impact.

## Fichier(s) modifié(s)

- `.gitignore` — modifié
- `composer.json` — créé
- `composer.lock` — créé
- `symfony.lock` — créé
- `.editorconfig` — créé
- `.env` — créé
- `.env.dev` — créé
- `.env.test` — créé
- `bin/console` — créé
- `bin/phpunit` — créé
- `config/` (packages, routes, `bundles.php`, `services.yaml`, `preload.php`, `reference.php`…) — créé
- `public/index.php` — créé
- `src/Kernel.php` — créé
- `templates/base.html.twig` — créé
- `assets/` — créé
- `importmap.php` — créé
- `migrations/` — créé
- `tests/bootstrap.php` — créé
- `translations/` — créé
- `phpunit.dist.xml` — créé
- `PLAN.md` — modifié
- `CLAUDE.md` — modifié (§1 : état du dépôt et commandes Docker depuis Claude Code)
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-03_09-53_Etape-2-squelette-Symfony.md` — créé

## Résumé des changements

- Squelette Symfony 7.4.25 LTS créé dans `/tmp/skeleton` du conteneur `php`, copié à la racine sans écraser l'existant, puis `composer require webapp`.
- Configuration Docker des recettes Flex désactivée (`extra.symfony.docker = false`) : `compose.yaml` inchangé, aucun `compose.override.yaml`.
- `.env` : `DATABASE_URL` MariaDB 11.4 (`serverVersion=11.4.0-MariaDB`, `utf8mb4`), `MAILER_DSN=smtp://mailer:1025`.
- `declare(strict_types=1);` ajouté aux fichiers PHP générés (sauf `config/reference.php`, régénéré par Symfony).
- Versions : PHP 8.5.13, Symfony 7.4.25, Doctrine ORM 3.8.0, PHPUnit 13.4.8.
- Hors dépôt : conteneur phpMyAdmin recréé sur le port 8081 (8080 occupé par l'Apache local).

## Raison

Étape 2 de `PLAN.md` : disposer d'un squelette Symfony fonctionnel dans la stack Docker avant d'installer les bundles (étape 3).

## Vérification

`verificateur` : `lint:container`, `lint:twig`, `lint:yaml` OK ; PHPUnit OK (aucun test) ; `about` OK (Symfony 7.4.25, PHP 8.5.13, dev) ; `dbal:run-sql "SELECT 1"` OK ; `docker compose config -q` OK avec `.env` ; http://localhost:8000 → page « Welcome to Symfony » (404 attendu) ; `vendor/`, `var/`, `.env.local` non suivis. Écart accepté : `config/reference.php` (fichier généré). Points d'attention : `.env.dev` contient un `APP_SECRET` de dev (usage standard de Symfony, sans valeur réelle) ; `composer.json` exige encore `php >=8.2` (à relever à l'étape 3).

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire », « Décisions ».

## Message de commit proposé

```
feat: squelette Symfony 7.4 LTS webapp configuré pour la stack Docker (MariaDB, Mailpit)
```
