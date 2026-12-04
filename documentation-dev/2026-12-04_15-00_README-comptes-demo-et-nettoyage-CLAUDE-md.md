# README : comptes de démo ; nettoyage de CLAUDE.md (/doctor)

- **Date** : 2026-12-04 15:00
- **Branche** : feature/11-back-office

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | Diagnostic `/doctor` et allègement de `CLAUDE.md` ; ajout des comptes de démo au `README.md` (petite modification faite directement) ; rédaction de la fiche |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `README.md` — modifié
- `CLAUDE.md` — modifié

## Résumé des changements

- `README.md` : section « Comptes de démo » (5 comptes de `AppStory`, mot de passe `password`, admin `admin@example.com`), liens connexion / back-office, commande de rechargement des fixtures et avertissement « développement uniquement ».
- `CLAUDE.md` (passage de `/doctor`) : §2.1 réduit à un renvoi vers `compose.yaml` + piège du `worker` à redémarrer ; §2.2 sans les lignes dérivables de `composer.json` (Vich/Liip déjà en §4.1, EasyAdmin, fixtures) ; §5.2 aligné sur l'ADR 0007 (`FormType` + DTO mutable pour les formulaires HTML, `#[MapRequestPayload]` / `#[MapQueryString]` réservés aux API et paramètres d'URL), car l'ancienne rédaction contredisait la décision.
- Hors dépôt (non versionné) : skill `anthropic-skills:chrome-browser` désactivée dans `~/.claude/settings.json` ; serveur MCP `claude-artifacts` désactivé par l'utilisateur.

## Raison

Retrouver facilement les identifiants de test (demande de l'utilisateur) ; réduire le contexte chargé à chaque session et supprimer une consigne contradictoire.

## Vérification

Sans objet (documentation uniquement ; route `/connexion` vérifiée dans `SecurityController`).

## Mémoire

Inchangé.

## Message de commit proposé

```
docs: comptes de démo dans le README et allègement de CLAUDE.md (alignement §5.2 sur l'ADR 0007)
```
