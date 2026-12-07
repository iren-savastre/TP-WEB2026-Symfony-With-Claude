# Correctif CI : PHPUnit non exécutable sur GitHub Actions

- **Date** : 2026-12-07 14:26
- **Branche** : feature/13-ci-preproduction

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Diagnostic du premier run CI (run 47829881785, commit `6e3ac9b`) via l'API GitHub, correctif d'une ligne, rédaction de la fiche |

**Échecs et reprises** : premier passage réel de la CI en échec à l'étape PHPUnit (code de sortie 126) ; toutes les autres étapes et le job « Image de production » au vert.

## Fichier(s) modifié(s)

- `.github/workflows/ci.yml` — modifié
- `documentation-dev/2026-12-07_14-26_Correctif-CI-phpunit-non-executable.md` — créé

## Résumé des changements

- Étape PHPUnit : `bin/phpunit` → `php bin/phpunit`, avec un commentaire.

## Raison

`bin/phpunit` et `bin/console` sont versionnés en `100644` (sans bit d'exécution) : commits depuis Windows avec `core.fileMode=false`. Sur le runner Linux, l'exécution directe échoue (126 = permission refusée). Les autres étapes appelaient déjà `php bin/console`. En option, l'humain peut aussi rendre les scripts exécutables dans Git : `git update-index --chmod=+x bin/console bin/phpunit`.

## Vérification

`lint:yaml .github/workflows/ci.yml` : OK (lancé par la session principale ; changement d'une ligne de YAML de CI, sans code applicatif : pas de passage de `verificateur`). La validation réelle est le prochain run de la CI.

## Mémoire

Inchangé (le point « vérifier le premier passage de la CI » reste ouvert jusqu'au run vert).

## Message de commit proposé

```
fix(ci): lancer PHPUnit via php (bin/phpunit versionné sans bit d'exécution)
```
