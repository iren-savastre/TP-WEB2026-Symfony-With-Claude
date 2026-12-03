# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-03** — Branche `feature/04-install-symfony`. Étape 3 faite (même branche que l'étape 2, un seul commit prévu) : `php >=8.5`, Vich 3.0, Liip 2.19, EasyAdmin 5.10, UX Twig/Live Component 3.8, Workflow 7.4, Fixtures 4.3 + Foundry 2.17 (dev). Vich et Liip configurés à la main (recettes contrib ignorées). `verificateur` OK ; aucun test PHPUnit encore. Prochaine étape : étape 4 (modèle de données : `architecte` → `dev-symfony` → `migrations`), sur une nouvelle branche après commit.
- **2026-12-03** — Branche `feature/04-install-symfony`. Étape 2 faite : squelette Symfony 7.4.25 `webapp` (Doctrine ORM 3.8, PHPUnit 13.4) généré dans le conteneur `php`, `.env` pointant sur MariaDB et Mailpit, `verificateur` OK (lints, `about`, connexion BDD, HTTP 8000). phpMyAdmin relancé sur 8081 (l'utilisateur doit ajouter `export PHPMYADMIN_PORT=8081` dans son `~/.bashrc`). Prochaine étape : étape 3 (bundles, agent `dev-symfony`) en relevant `"php"` à `>=8.5` dans `composer.json`.
- **2026-12-01** — Branche `feature/03-devops-docker`. Étape 1 faite : `compose.yaml` + `docker/` (php 8.5-fpm UID 1000, nginx, MariaDB 11.4, phpMyAdmin, Mailpit), stack démarrée et vérifiée (`verificateur` OK ; lints/PHPUnit non exécutables sans squelette). Sur ce poste, lancer avec `PHPMYADMIN_PORT=8081` (8080 pris par Apache). Commandes Docker depuis Claude Code : `MSYS_NO_PATHCONV=1 wsl.exe -d Ubuntu-22.04 --cd /home/webdev/TP-WEB2026-Symfony-With-Claude -- docker compose ...`. Prochaine étape : étape 2 (squelette Symfony, agent `dev-symfony`).
- **2026-12-01** — Branche `feature/02-repare-with-doctor`. `PLAN.md` mis à jour : étape 0 cochée, relevé du poste de dev ajouté. À corriger avant l'étape 1 : ports **8080 (Apache) et 3306 (MariaDB local) occupés** dans WSL, `core.autocrlf` non défini, extensions PHP CLI `intl`/`mbstring`/`xml`/`pdo_mysql` absentes dans WSL.
- **2026-12-01** — Branche `feature/01-choice-instruments`. Choix de l'étape 0 (instruments, public cible, langues) reportés depuis le `README.md` dans `CLAUDE.md` §1 et dans « Décisions » ; `CLAUDE.md` renvoie aussi au cahier des charges et à `PLAN.md`. Prochaine étape : étape 1 (stack Docker, agent `devops`).

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops`
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony`
- [x] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry) et relever `"php"` à `>=8.5` dans `composer.json`
- [ ] Étape 4 : modèle de données (`User`, `Product`, `Order`, `OrderItem`, enum `OrderStatus`) — `architecte` puis `dev-symfony` et `migrations`
- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Étape 0 (source : `README.md`, commit 85e5d00) : famille d'instruments **clarinettes et pianos** (instruments et matériel) ; public cible : passionnés de musique et collectionneurs d'instruments rares ; traductions futures : anglais et néerlandais (2026-12-01).
- `declare(strict_types=1);` : obligatoire dans les fichiers PHP écrits ou maintenus par le projet ; exception pour les fichiers régénérés automatiquement par Symfony (ex. `config/reference.php`, réécrit à chaque réchauffage du cache) (2026-12-03).
- Recettes Flex : configuration Docker désactivée (`extra.symfony.docker = false`) pour que `compose.yaml` reste maîtrisé à la main (2026-12-03).
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).

## Points ouverts

- Catégorie / type d'instrument dans le modèle de données : à décider à l'étape 4 (`architecte`).
