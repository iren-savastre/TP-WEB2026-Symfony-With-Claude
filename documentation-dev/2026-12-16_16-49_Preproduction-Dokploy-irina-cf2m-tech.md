# Préproduction via Dokploy (irina.cf2m.tech)

- **Date** : 2026-12-16 16:49
- **Branche** : preprod

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | réinstallation de la base `app` de dev (volume partagé avec un autre projet nommé « ecommerce-sandbox », base supprimée sur accord de l'utilisateur, puis migrations + fixtures) ; recueil des choix Dokploy ; orchestration ; fiche |
| devops | sonnet (Sonnet 5.5) | stack `compose.dokploy.yaml`, cible nginx `nginx-dokploy`, proxies de confiance, doc Dokploy ; essai local complet sous un projet séparé, puis nettoyage |
| verificateur | haiku | lints + PHPUnit (936 tests) + `compose config` : OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `compose.dokploy.yaml` — créé (déjà commité par l'utilisateur dans `401ec2d`)
- `docker/php/Dockerfile` — modifié (déjà commité dans `401ec2d`)
- `docker/nginx/prod/default.conf.template` — modifié (déjà commité dans `401ec2d`)
- `docker/nginx/prod/real-ip.conf` — créé (déjà commité dans `401ec2d`)
- `docker/nginx/prod/real-ip-private.conf` — créé (déjà commité dans `401ec2d`)
- `docs/devops/dokploy-preprod.md` — créé
- `docs/devops/vps-preprod.md` — modifié
- `docs/devops/docker-setup.md` — modifié
- `README.md` — modifié
- `documentation-dev/2026-12-16_16-49_Preproduction-Dokploy-irina-cf2m-tech.md` — créé
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Choix de l'utilisateur : service « Docker Compose » de Dokploy depuis Git avec un fichier dédié ; Mailpit dans la stack ; données de démo chargées une seule fois à la main.
- `compose.dokploy.yaml` : sans port publié pour le site, sans sous-réseau fixe ; `nginx` sur `dokploy-network` (domaine configuré dans l'UI, port 80, Let's Encrypt) ; service one-shot `migrate` avant `php` (`service_completed_successfully`) ; Mailpit sur `127.0.0.1:8025` du VPS (tunnel SSH) ; service `demo-fixtures` sous le profil `demo`.
- `TRUSTED_PROXIES` par défaut `PRIVATE_SUBNETS` ; nginx : `set_real_ip_from` déplacé dans un snippet (`real-ip.conf` pour le VPS classique, `real-ip-private.conf` pour Dokploy).
- Dockerfile : suppression de `.env` / `.env.local` après `composer dump-env prod` (Dokploy écrit un `.env` avec les secrets dans le contexte de build) ; secret Symfony passé sous le nom `SF_APP_SECRET`.
- Stack VPS classique (`compose.prod.yaml`) inchangée.

## Raison

Mettre le site en préproduction sur https://irina.cf2m.tech/ via Dokploy (HTTPS par Traefik), sans casser la procédure VPS existante.

## Vérification

`verificateur` : **OK** — `lint:container`, `lint:twig`, `lint:yaml`, PHPUnit 936 tests / 13 990 assertions, `docker compose -f compose.dokploy.yaml config -q`. Essai local de la stack par `devops` : `/fr` en 200, HSTS, migrations rejouées sans erreur, e-mail reçu dans Mailpit, fixtures chargées. Non vérifié (vrai serveur) : certificat Let's Encrypt, routage Traefik, réseau `dokploy-network` déclaré deux fois, IP réelle de Traefik, cookie `Secure` dans le navigateur, noms des champs de l'UI Dokploy. Audit `auditeur-securite` avant préproduction : non fait.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise », « Décisions », « À faire ».

## Message de commit proposé

```
docs: procédure de préproduction Dokploy (irina.cf2m.tech)
```
