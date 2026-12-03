# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-03** — Branche `feature/08-panier` (étape 7 commitée en `6cb1bfd`). Étape 8 faite : `CartService` (session `[uuid => int]`, vue en une requête via `ProductRepository::findByUuids()`), composants Live `AddToCartButtonComponent`, `CartLiveComponent` (`/panier`), `CartCounterComponent` (événement `cart:updated`), aucun `fetch()` (`dev-symfony`) ; 47 tests dont conservation du panier à la connexion (`testeur`) ; `verificateur` OK (141 tests, 2 ignorés). Prochaine étape : étape 9 (commande et workflow `order_process` : `architecte` d'abord, puis `dev-symfony`, `testeur`), sur une nouvelle branche après commit.
- **2026-12-03** — Branche `feature/07-authentification` (étape 6 commitée en `75381e8`). Étape 7 faite : `/connexion`, `/deconnexion` (POST), `/inscription`, `/mon-compte`, rôles, throttling, remember_me, locale `fr` (`dev-symfony`) ; tests (`testeur`) ; audit (`auditeur-securite` : 0 critique/élevée) puis corrections M1-M3 et F1-F4 (`dev-symfony`, `devops`) ; `verificateur` OK (94 tests, 2 ignorés : `/admin`, à réactiver à l'étape 11). Prochaine étape : étape 8 (panier Live Components, `dev-symfony` puis `testeur`), sur une nouvelle branche après commit.
- **2026-12-03** — Branche `feature/06-catalogue` (étapes 4-5 commitées en `eacee19` sur `feature/05-modele-donnees`). Étape 6 faite : layout « Maison Anche & Ivoire », routes `app_home` `/`, `app_catalog` `/catalogue` (filtres famille/catégorie, tri, 12 par page), `app_product_show` `/catalogue/{uuid}`, DTO `CatalogQuery`, `CatalogService`, `ProductRepository::searchCatalog()`, filtre Twig `price` (bug UTF-8 des milliers corrigé par `testeur`), 38 nouveaux tests ; `verificateur` OK (56 tests). Prochaine étape : étape 7 (authentification, `dev-symfony` puis `auditeur-securite`), sur une nouvelle branche après commit.
- **2026-12-03** — Branche `feature/05-modele-donnees` (étapes 4 et 5 non encore commitées). Étape 5 faite : base `app_test` + droits via `docker/database/init/10-test-database.sh` (`devops` ; sur volume existant, rejouer `docker compose exec -T database bash /docker-entrypoint-initdb.d/10-test-database.sh`), factories Foundry, `AppStory` (8 catégories, 37 produits, 5 utilisateurs, 7 commandes), images sources dans `src/DataFixtures/images/` copiées dans `public/uploads/products/`, `AppStoryTest` (`testeur`), `verificateur` OK (21 tests). Comptes de démo : `admin@example.com` / `client@example.com`, mot de passe `password` (connexion possible seulement après l'étape 7). Prochaine étape : étape 6 (catalogue front public).
- **2026-12-03** — Branche `feature/05-modele-donnees`. Étape 4 faite : schéma et ADR 0001-0004 (`architecte`), enums + 7 entités + repositories + 17 tests unitaires (`dev-symfony`), migration `Version20261203103825` appliquée et adresse de livraison nullable pour les paniers (`migrations`), `verificateur` OK. Bloquant à venir : base `app_test` non créable par l'utilisateur `app` (droits MariaDB) → `devops` au début de l'étape 5. Prochaine étape : étape 5 (données de démo Foundry, agent `testeur`).
- **2026-12-03** — Branche `feature/04-install-symfony`. Étape 3 faite (même branche que l'étape 2, un seul commit prévu) : `php >=8.5`, Vich 3.0, Liip 2.19, EasyAdmin 5.10, UX Twig/Live Component 3.8, Workflow 7.4, Fixtures 4.3 + Foundry 2.17 (dev). Vich et Liip configurés à la main (recettes contrib ignorées). `verificateur` OK ; aucun test PHPUnit encore. Prochaine étape : étape 4 (modèle de données : `architecte` → `dev-symfony` → `migrations`), sur une nouvelle branche après commit.
- **2026-12-03** — Branche `feature/04-install-symfony`. Étape 2 faite : squelette Symfony 7.4.25 `webapp` (Doctrine ORM 3.8, PHPUnit 13.4) généré dans le conteneur `php`, `.env` pointant sur MariaDB et Mailpit, `verificateur` OK (lints, `about`, connexion BDD, HTTP 8000). phpMyAdmin relancé sur 8081 (l'utilisateur doit ajouter `export PHPMYADMIN_PORT=8081` dans son `~/.bashrc`). Prochaine étape : étape 3 (bundles, agent `dev-symfony`) en relevant `"php"` à `>=8.5` dans `composer.json`.
- **2026-12-01** — Branche `feature/03-devops-docker`. Étape 1 faite : `compose.yaml` + `docker/` (php 8.5-fpm UID 1000, nginx, MariaDB 11.4, phpMyAdmin, Mailpit), stack démarrée et vérifiée (`verificateur` OK ; lints/PHPUnit non exécutables sans squelette). Sur ce poste, lancer avec `PHPMYADMIN_PORT=8081` (8080 pris par Apache). Commandes Docker depuis Claude Code : `MSYS_NO_PATHCONV=1 wsl.exe -d Ubuntu-22.04 --cd /home/webdev/TP-WEB2026-Symfony-With-Claude -- docker compose ...`. Prochaine étape : étape 2 (squelette Symfony, agent `dev-symfony`).
- **2026-12-01** — Branche `feature/02-repare-with-doctor`. `PLAN.md` mis à jour : étape 0 cochée, relevé du poste de dev ajouté. À corriger avant l'étape 1 : ports **8080 (Apache) et 3306 (MariaDB local) occupés** dans WSL, `core.autocrlf` non défini, extensions PHP CLI `intl`/`mbstring`/`xml`/`pdo_mysql` absentes dans WSL.
- **2026-12-01** — Branche `feature/01-choice-instruments`. Choix de l'étape 0 (instruments, public cible, langues) reportés depuis le `README.md` dans `CLAUDE.md` §1 et dans « Décisions » ; `CLAUDE.md` renvoie aussi au cahier des charges et à `PLAN.md`. Prochaine étape : étape 1 (stack Docker, agent `devops`).

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops`
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony`
- [x] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry) et relever `"php"` à `>=8.5` dans `composer.json`
- [x] Étape 4 : modèle de données (`User`, `Product`, `Order`, `OrderItem`, enum `OrderStatus`) — `architecte` puis `dev-symfony` et `migrations`
- [x] Créer la base `app_test` et donner les droits à `app` (script `docker/database/init/` + commande ponctuelle root) — agent `devops`
- [x] Étape 5 : factories et story Foundry de démo — agent `testeur`
- [x] Étape 6 : catalogue (front public) — voir `PLAN.md`
- [x] Étape 7 : authentification (inscription, connexion, rôles, CSRF) — `dev-symfony` puis `auditeur-securite`
- [x] Étape 8 : panier Symfony UX Live (`CartService`, `CartLiveComponent`, `AddToCartButtonComponent`) — `dev-symfony` puis `testeur`
- [ ] Étape 9 : commande et workflow `order_process` (marking store ADR 0004, snapshot, transaction, subscriber `completed.pay`) — `architecte` puis `dev-symfony`, `testeur`
- [ ] Rédiger `docs/devops/docker-setup.md` (y inclure la commande ponctuelle du script d'init `app_test`) et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Étape 0 (source : `README.md`, commit 85e5d00) : famille d'instruments **clarinettes et pianos** (instruments et matériel) ; public cible : passionnés de musique et collectionneurs d'instruments rares ; traductions futures : anglais et néerlandais (2026-12-01).
- `declare(strict_types=1);` : obligatoire dans les fichiers PHP écrits ou maintenus par le projet ; exception pour les fichiers régénérés automatiquement par Symfony (ex. `config/reference.php`, réécrit à chaque réchauffage du cache) (2026-12-03).
- Recettes Flex : configuration Docker désactivée (`extra.symfony.docker = false`) pour que `compose.yaml` reste maîtrisé à la main (2026-12-03).
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).
- Modèle de données (règles imposées, ADR 0001) : UUIDv7 générés au constructeur et stockés en `BINARY(16)` pour `User`, `Product`, `Order` ; `int` auto pour `Category` et `OrderItem` ; montants en centimes `int` non signés, prix TTC ; table `customer_order` (`order` est réservé) ; schéma dans `docs/architecture/database-schema.md` (2026-12-03).
- Choix de l'utilisateur (étape 4) : classification **option B** (enum `InstrumentFamily` clarinette/piano + entité `Category` plate, ADR 0002) ; champs « collection » sur `Product` : marque, année de fabrication (facultative), état (neuf / occasion / restauré) ; prix **TTC** sans TVA détaillée ; commande **réservée aux clients connectés** (2026-12-03).

## Points ouverts

- ADR 0003 (snapshot de commande, `delete_on_update/remove: false` pour Vich) et 0004 (marking store personnalisé à l'étape 9) : statut « Proposé », appliqués par défaut.
- `OrderFactory` pose le statut et les dates des commandes de démo par réflexion (pas de `setStatus()`, ADR 0004) — contournement réservé aux fixtures/tests ; à revoir quand le workflow `order_process` existera (étape 9). Les fixtures ne décrémentent pas les stocks des commandes payées.
- Script d'init `app_test` non testé sur un volume MariaDB neuf.
- Catalogue : le paramètre `famille` utilise les valeurs d'enum anglaises (`clarinet`, `piano`) alors que le reste des URL est en français ; `framework.default_locale` vaut encore `en` (à régler avant les traductions). Pas de pages d'erreur personnalisées.
- Sécurité (audit étape 7), à traiter plus tard :
  - F5 : configurer `framework.trusted_proxies` (IP exacte du reverse proxy) avant la préproduction, sinon les limiteurs (connexion, inscription) partagent l'IP du proxy ; envisager un limiteur par e-mail seul.
  - HSTS et CSP complète (avec nonces, à cause de l'importmap) en préproduction HTTPS.
  - `server_tokens off;` (nginx expose encore sa version).
  - Pas de vérification d'e-mail : énumération possible à l'inscription (message « compte déjà existant »), risque accepté.
  - Exiger `IS_AUTHENTICATED_FULLY` pour les actions sensibles (paiement, profil).
- CSRF stateless : connexion, inscription et déconnexion exigent JavaScript (contrôleur Stimulus `csrf-protection`).
- Panier (étape 8) : stock non réservé (contrôle définitif à la commande, étape 9) ; le compteur d'en-tête (`count()` sans SQL) peut inclure un article devenu indisponible jusqu'au passage sur `/panier` ; pas de bouton d'ajout rapide sur les cartes du catalogue.
- Tests `/admin` ignorés tant qu'EasyAdmin n'existe pas (`AccesTest`) : vérifier qu'ils passent à l'étape 11.
