# phpMyAdmin sur le port 8081 par défaut

- **Date** : 2026-12-07 11:39
- **Branche** : feature/13-ci-preproduction

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | Diagnostic (`docker compose config`), modification de `compose.yaml`, docs, mémoire, contrôle manuel, fiche |

**Échecs et reprises** : une première solution proposée à l'utilisateur (`PHPMYADMIN_PORT=8081` dans `.env.local`) était inopérante : Docker Compose ne lit pas `.env.local`. Détectée avec `docker compose config` (port publié resté à 8080), puis remplacée par la solution ci-dessous, choisie par l'utilisateur.

## Fichier(s) modifié(s)

- `compose.yaml` — modifié
- `docs/devops/docker-setup.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-07_11-39_Port-phpMyAdmin-8081-par-defaut.md` — créé

## Résumé des changements

- `compose.yaml` : port de phpMyAdmin `127.0.0.1:${PHPMYADMIN_PORT:-8081}:80` (défaut 8081 au lieu de 8080), avec un commentaire.
- `docs/devops/docker-setup.md` : défaut 8081 dans le tableau des services ; le paragraphe sur les ports précise que Compose lit `.env` mais pas `.env.local` (sauf `--env-file`).
- `.claude/MEMORY.md` : décision ajoutée, point ouvert correspondant retiré ; correction de la phrase de l'étape 12 qui laissait croire qu'un `.env.local` suffisait.

## Raison

Après le correctif M2 de l'étape 12, `devops` avait passé `PHPMYADMIN_PORT=8081` à la main : rien ne le fixait, et un `docker compose up` sans cette variable remettait phpMyAdmin sur 8080, port pris par un Apache local sur ce poste.

## Vérification

Sans objet pour `verificateur` (aucun code PHP, Twig ni config Symfony modifié). Contrôle manuel : `docker compose config --quiet` OK ; `docker compose up -d phpmyadmin` sans variable → `127.0.0.1:8081->80/tcp` ; depuis Windows, `http://localhost:8081` et `http://localhost:8000` répondent 200.

## Mémoire

`.claude/MEMORY.md` : Décisions (phpMyAdmin 8081 par défaut, piège `.env.local`), Points ouverts (ligne `PHPMYADMIN_PORT` retirée).

## Message de commit proposé

```
chore: phpMyAdmin sur le port 8081 par défaut (8080 pris sur le poste de dev)
```
