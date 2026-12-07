# Étape 3 — Installation et configuration des bundles

- **Date** : 2026-12-03 10:25
- **Branche** : feature/04-install-symfony

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Brief de `dev-symfony` et `verificateur`, mise à jour de `PLAN.md`, `CLAUDE.md` et de la mémoire, rédaction de la fiche |
| dev-symfony | sonnet | Contrainte PHP relevée, installation des bundles, configuration de Vich et Liip, `.gitignore` : OK |
| verificateur | haiku | Lints, PHPUnit, `composer validate`, `debug:config`, `debug:router`, versions, `strict_types`, `.gitignore`, HTTP : OK |

**Échecs et reprises** : aucun pour les agents. Chez `dev-symfony`, un premier `sed` a corrompu `config/bundles.php`, corrigé aussitôt (lint OK).

## Fichier(s) modifié(s)

- `composer.json` — modifié
- `composer.lock` — modifié
- `symfony.lock` — modifié
- `config/bundles.php` — modifié
- `config/packages/vich_uploader.yaml` — créé
- `config/packages/liip_imagine.yaml` — créé
- `config/routes/liip_imagine.yaml` — créé
- `config/packages/twig_component.yaml` — créé
- `config/packages/workflow.yaml` — créé
- `config/packages/zenstruck_foundry.yaml` — créé
- `config/routes/easyadmin.yaml` — créé
- `config/routes/ux_live_component.yaml` — créé
- `src/DataFixtures/AppFixtures.php` — créé
- `src/Story/AppStory.php` — créé
- `importmap.php` — modifié
- `assets/controllers.json` et fichiers de `assets/` touchés par ux-live-component — modifié
- `public/uploads/products/.gitkeep` — créé
- `.gitignore` — modifié
- `PLAN.md` — modifié
- `CLAUDE.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-03_10-25_Etape-3-installation-bundles.md` — créé

## Résumé des changements

- `composer.json` : `"php": ">=8.5"`, `composer update --lock`.
- Bundles installés : vich/uploader-bundle 3.0.0, liip/imagine-bundle 2.19.0, easycorp/easyadmin-bundle 5.10.4, symfony/ux-twig-component 3.8.0, symfony/ux-live-component 3.8.1 (ux-turbo 3.8.0 déjà présent), symfony/workflow 7.4.24 ; en dev : doctrine/doctrine-fixtures-bundle 4.3.1, zenstruck/foundry 2.17.1.
- Vich (configuré à la main, recette contrib ignorée) : driver ORM, mapping `products` vers `public/uploads/products` (`/uploads/products`), `SmartUniqueNamer`.
- Liip (configuré à la main) : driver `gd`, loader sur `public/`, cache `media/cache`, filtres `product_thumb` (300×300) et `product_detail` (800×800), routes Liip déclarées.
- `.gitignore` : images envoyées et cache Liip ignorés, `public/uploads/products/.gitkeep` suivi.
- Nginx inchangé (sert déjà les statiques de `public/` et laisse passer la route de résolution Liip).
- Aucune entité, aucun workflow `order_process`, aucun Dashboard, aucune factory (étapes 4, 5, 9, 11).

## Raison

Étape 3 de `PLAN.md` : disposer de toutes les briques de la stack avant de concevoir le modèle de données (étape 4).

## Vérification

`verificateur` : OK — `lint:container`, `lint:twig`, `lint:yaml` (32 fichiers) OK ; PHPUnit OK mais aucun test ; `composer validate` OK ; `php >=8.5` ; versions conformes ; `debug:config` Vich et Liip conformes ; routes Liip et Live Component présentes ; `strict_types` présent (exception admise pour les fichiers régénérés par Symfony/Flex : `config/reference.php`, `config/bundles.php`) ; `.gitignore` conforme ; `docker compose config -q` OK, aucun `compose.override.yaml` ; http://localhost:8000 → 404 du squelette (attendu).

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire ».

## Message de commit proposé

Étapes 2 et 3 non séparables (même branche, `composer.json` partagé) — un seul commit :

```
feat: squelette Symfony 7.4 LTS webapp et bundles de la stack (Vich, Liip, EasyAdmin 5, UX Live, Workflow, Foundry)
```
