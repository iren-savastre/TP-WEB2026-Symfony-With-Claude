# Correctif CI : image de démonstration absente sur un clone neuf

- **Date** : 2026-12-07 15:18
- **Branche** : feature/13-ci-preproduction

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Reproduction de la CI (run 47836039951, commit `9985b2b`) sur un clone neuf dans `var/ci-clone` (supprimé ensuite), diagnostic, correctif du test, vérification ciblée sur dossier d'uploads vide, rédaction de la fiche |
| verificateur | haiku | Verdict OK |

**Échecs et reprises** : second passage de la CI en échec à l'étape PHPUnit (1 échec sur 462) ; logs GitHub inaccessibles sans authentification, d'où la reproduction locale.

## Fichier(s) modifié(s)

- `tests/Functional/Catalog/ImagesLiipImagineTest.php` — modifié
- `documentation-dev/2026-12-07_15-18_Correctif-CI-image-de-demo-absente.md` — créé

## Résumé des changements

- `testUneImageTeleverseeEstResolue` : si `public/uploads/products/clarinette-la.jpg` est absente, le test la copie depuis `src/DataFixtures/images/` (versionné) et la supprime au `tearDown` (uniquement s'il l'a copiée).

## Raison

`public/uploads/` est ignoré par git : sur un clone neuf (CI), l'image n'existe pas tant qu'aucune story ne l'a copiée, et ce test s'exécute avant. En local, l'image était présente grâce aux fixtures : l'échec n'apparaissait qu'en CI. Reproduit sur clone neuf (1 échec, 462 tests), puis corrigé et vérifié sur dossier d'uploads vide (10 tests OK, dossier laissé propre).

## Vérification

`verificateur` : **OK** — `lint:container`, `lint:twig` (25), `lint:yaml` (32), PHPStan 0 erreur, PHPUnit 462 tests, 1600 assertions. Validation finale : prochain run de la CI.

## Mémoire

Inchangé (le point « vérifier le premier passage de la CI » reste ouvert jusqu'au run vert).

## Message de commit proposé

```
test: copier l'image de démo si absente (public/uploads ignoré par git, CI sur clone neuf)
```
