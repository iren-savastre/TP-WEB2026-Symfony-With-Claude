# Diagnostic /doctor et nettoyage de la configuration Claude Code

- **Date** : 2026-12-01 14:53
- **Branche** : feature/02-repare-with-doctor

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | `/doctor` : diagnostic en lecture seule, rapport, puis nettoyage validé par l'utilisateur ; rédaction de la fiche |

## Fichier(s) modifié(s)

- `CLAUDE.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-01_14-53_Diagnostic-doctor-et-nettoyage.md` — créé

Hors dépôt (réglages personnels, non versionnés) : `~/.claude/settings.json` modifié (mode auto par défaut, 3 skills désactivés).

## Résumé des changements

- Diagnostic : une seule installation (npm, 2.1.333, à jour), fichiers de réglages valides, 10 agents corrects, aucun hook, aucun refus de commande répété.
- `CLAUDE.md` §6 : suppression de la liste des agents par modèle, déjà présente dans `.claude/agents/*.md` et `.claude/models.md`.
- `.claude/MEMORY.md` : suppression du « Point de reprise » du 2026-11-30, qui venait du dépôt d'origine (branche `feature/04-update-doc` absente ici, ports annoncés libres à tort).
- `~/.claude/settings.json` : `permissions.defaultMode` = `auto` ; skills `anthropic-skills:morning`, `google-workspace` et `import-memory` désactivés.

## Raison

Réduire le contexte chargé à chaque session et retirer des informations en double ou périmées.

## Vérification

Sans objet (documentation et configuration uniquement).

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise » (entrée périmée retirée).

## Message de commit proposé

```
docs: alléger CLAUDE.md et la mémoire après diagnostic /doctor
```
