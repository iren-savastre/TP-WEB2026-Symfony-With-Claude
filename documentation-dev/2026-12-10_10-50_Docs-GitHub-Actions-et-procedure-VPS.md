# Documentation GitHub Actions et relecture de la procédure VPS

- **Date** : 2026-12-10 10:50
- **Branche** : docs/github-actions-preprod

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, liens README / `docker-setup.md`, corrections de commentaires et du README validées par l'utilisateur, rédaction de la fiche |
| redacteur-docs | opus (surclassé, haiku prévu) | `docs/devops/github-actions.md` écrit d'après `.github/workflows/ci.yml` (jobs `tests` et `image-prod`, reproduction en local, lecture d'un échec, ce que la CI ne fait pas) ; lien dans le README |
| devops | opus (surclassé, sonnet prévu) | `docs/devops/vps-preprod.md` relu « comme le formateur » et réécrit (15 sections) ; données de démo et sauvegardes testées sur une base jetable ; 6 défauts de configuration signalés, non corrigés |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `docs/devops/github-actions.md` — créé
- `docs/devops/vps-preprod.md` — modifié
- `docs/devops/docker-setup.md` — modifié
- `README.md` — modifié
- `compose.prod.yaml` — modifié (commentaire d'en-tête seulement)
- `.env` — modifié (commentaire seulement)
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-10_10-50_Docs-GitHub-Actions-et-procedure-VPS.md` — créé

## Résumé des changements

- Nouveau `docs/devops/github-actions.md`, exigé par le cahier des charges : déclencheurs, jobs `tests` et `image-prod`, commandes exactes dans l'ordre réel de `ci.yml`, équivalents locaux par `docker compose exec php`, lecture d'un échec, limites (aucun déploiement automatique).
- `vps-preprod.md` réécrit pour un formateur partant d'un VPS vide : résumé en 5 étapes, tableau des variables, `.env.prod.local`, reverse proxy (Caddy, nginx), e-mails sans SMTP (Mailpit à côté de la pile, tunnel SSH), premier déploiement dans le bon ordre (base, migrations, fixtures, puis tout), données de démo par une image outil jetable et changement du mot de passe admin, vérifications finales, mise à jour et retour arrière (`:precedent`), sauvegardes et restauration.
- Défauts signalés par `devops`, arbitrés par l'utilisateur : (2) commentaire d'en-tête de `compose.prod.yaml` corrigé (plus de `up -d --build` direct) ; (3) README : comptes de démo autorisés en préproduction via la procédure, jamais en production ; « préproduction (GitHub CI) » corrigé ; (5) exemple `TRUSTED_PROXIES=172.30.0.1` dans `.env`. (1) `messenger:stop-workers` sans effet en prod (cache non partagé) : accepté, la doc utilise `dc restart worker`. (4) Pas de Mailpit dans `compose.prod.yaml` : Mailpit reste lancé à côté de la pile, comme décrit dans la doc.
- Liens : `vps-preprod.md` dans « Documentation technique » du README ; `docker-setup.md` renvoie à `github-actions.md`.

## Raison

Rendu du TP le 14 décembre : le formateur déploie seul la préproduction sur son VPS et le cahier des charges exige une documentation GitHub Actions.

## Vérification

Sans objet pour le code (documentation et commentaires seulement). `docker compose -f compose.prod.yaml config -q` avec des variables factices : OK après la modification du commentaire. Procédure du § 7 (fixtures) et sauvegarde testées par `devops` sur une base et un volume jetables, supprimés ensuite. Non vérifiable sans le vrai VPS : IP source `172.30.0.1` derrière le reverse proxy réel. À vérifier sur GitHub : l'ancre du lien vers « Contrôle des traductions » de `docker-setup.md`.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise », « À faire » (tâche documentaire cochée), « Décisions » (Mailpit à côté de la pile, `stop-workers` remplacé par `restart worker`).

## Message de commit proposé

```
docs: pipeline GitHub Actions documenté ; procédure de déploiement VPS relue et complétée (ordre des migrations, données de démo, e-mails, reverse proxy, retour arrière)
```
