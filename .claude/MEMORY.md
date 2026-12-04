# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

Historique complet : `git log` et `documentation-dev/`. Ne garder ici que les 2 dernières entrées.

- **2026-12-04** — Branche `feature/11-back-office` (étape 10 commitée en `7d6f82c`). Étape 11 faite : dashboard `/admin`, CRUD produits (Vich ; stock saisissable seulement à la création, puis action « Ajuster le stock » relative sous verrou via `StockAdjuster`), catégories, utilisateurs (sans création, suppression ni mot de passe), commandes en lecture seule avec transitions ship / cancel / refund via `AdminOrderTransitions` (`admin-crud` puis `dev-symfony`) ; `verificateur` OK (360 tests, 0 ignoré). Prochaine étape : étape 12 (qualité, audit de sécurité complet, docs), sur une nouvelle branche après commit.
- **2026-12-04 15:54** — Branche `feature/12-qualite-securite` (étape 11 + correctif CSRF paiement commités en `0941a91`). **Étape 12 EN COURS, interrompue (PC éteint)** :
  - Fait, non commité : `docs/devops/docker-setup.md`, `docs/architecture/overview.md`, liens + « 6 services » + lien journal dans `README.md` (`redacteur-docs`) ; décision PHPStan seul notée.
  - `testeur` interrompu en cours de route : 7 fichiers de tests non suivis (`tests/Functional/Cart/ComposantsLiveLimitesTest.php`, `tests/Integration/Order/{AdminOrderTransitions,OrderPaidSubscriber,SnapshotCommandeApresModificationProduit}Test.php`, `tests/Integration/Workflow/OrderProcessMatriceTest.php`, `tests/Unit/Entity/OrderMontantsCentimesTest.php`, `tests/Unit/EventSubscriber/OrderPaidSubscriberTest.php`) — NON vérifiés : relancer `testeur` pour les relire, les terminer et mesurer la couverture (pcov/xdebug ?).
  - Audit `auditeur-securite` fait (0 critique, 0 élevée). À corriger ensuite (accord de l'utilisateur) : **M1** `^/admin` → `[ROLE_ADMIN, IS_AUTHENTICATED_FULLY]` + `#[IsGranted('ROLE_ADMIN')]` sur `DashboardController` ; **F1** surcharger `templates/bundles/EasyAdminBundle/flash_messages.html.twig` (le bundle fait `|raw`, `ProductCrudController` y met le nom du produit) ; **F2** `Assert\Image` + `maxWidth/maxHeight: 4000` ; **F3** `LessThanOrEqual` sur stock (1 000 000) et `Category::position` (65 535) ; **info** `MoneyField` `setFormTypeOption('input', 'integer')` et filtre `price` dans `templates/admin/field/order_items.html.twig` (`dev-symfony`) ; **M2** ports `127.0.0.1:` dans `compose.yaml` (nginx, phpMyAdmin, Mailpit) en vérifiant l'accès depuis Windows (`devops`).
  - Ensuite : installer PHPStan (niveau 6, extensions Symfony + Doctrine, `--dev`), `verificateur`, fiche `documentation-dev/` de l'étape 12 (agents : redacteur-docs haiku, auditeur-securite opus, testeur sonnet interrompu, …), cocher l'étape 12 dans `PLAN.md`.

## À faire

Étapes terminées : cochées dans `PLAN.md`.

- [ ] Étape 12 : couverture de tests, audit de sécurité complet (inclure le back-office), docs — `testeur`, `auditeur-securite`, `redacteur-docs`
- [ ] Reportés de l'audit étape 12 (avant préproduction, étape 13) : **F4** `liip_imagine` `data_root: public` → restreindre à `public/uploads/products` (adapter les gabarits) ; **F5** images remplacées/supprimées toujours servies (`delete_on_update/remove: false`, voulu pour l'historique) → purge des orphelins ou acceptation documentée ; **F6** aucune trace des actions admin → canal Monolog dédié ou `audit_trail` en prod ; `trusted_proxies` (sinon cookies sans `Secure` derrière le proxy HTTPS : gravité moyenne), `trusted_hosts`, `server_tokens off`, `APP_ENV=prod`, retirer `/admin/_ea_ui_kit`.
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
- Étape 9 — statut piloté par le workflow (ADR 0004 accepté, ADR 0003 accepté) : marking store `App\Workflow\OrderStatusMarkingStore` (service), seul écrivain du statut via la méthode privée `Order::changeStatus()` qui pose aussi `paidAt` / `shippedAt` ; aucun setter public ; `OrderFactory` rejoue le chemin par le marking store (MockClock), plus de réflexion sur `status` (2026-12-03).
- Étape 9 — `order_process` (ADR 0005) : transitions `checkout` (cart→pending_payment), `pay`, `ship`, `cancel` (cart|pending_payment→cancelled), `refund` (paid|shipped→refunded), noms portés par l'enum `OrderTransition` ; gardes métier en PHP, jamais de `is_granted()` dans le workflow ; aucune `Order` `cart` persistée (création au checkout dans une transaction) ; une seule commande `pending_payment` par client ; panier session vidé seulement après paiement réussi ; checkout `IS_AUTHENTICATED_FULLY` ; `OrderVoter` (refus en 404) ; aucune migration (2026-12-03).
- Stock (ADR 0006) : contrôle sans verrou au checkout (lecture rafraîchie + total attendu) ; au paiement `SELECT … FOR UPDATE` trié, garde `pay` (rupture → `cancel`), décrément atomique conditionnel dans l'abonné `completed.pay` ; pas de remise en stock au remboursement ; panier plafonné à 99 par ligne (2026-12-03).
- Formulaires HTML : `FormType` + DTO mutable (ADR 0007) ; `#[MapRequestPayload]` / `#[MapQueryString]` + DTO `readonly` réservés aux API et paramètres d'URL (2026-12-03).
- Choix de l'utilisateur (étape 12) : **PHPStan seul** (niveau 6, extensions Symfony et Doctrine, `--dev`) ; **pas de PHP-CS-Fixer** (2026-12-04).
- Choix de l'utilisateur (étape 9) : livraison vers **FR, BE, LU, NL** ; **livraison offerte** (total = somme des lignes, pas de frais de port) ; **pas d'expiration** automatique des commandes `pending_payment` ; e-mails via Messenger asynchrone avec un **service `worker` Docker** (`messenger:consume`) à ajouter par `devops` avant l'étape 10 (2026-12-03).

## Points ouverts

- Les fixtures ne décrémentent pas les stocks des commandes payées (voulu : le marking store est appelé sans événements).
- Script d'init `app_test` non testé sur un volume MariaDB neuf.
- Catalogue : le paramètre `famille` utilise les valeurs d'enum anglaises (`clarinet`, `piano`) alors que le reste des URL est en français ; `framework.default_locale` passé à `fr` à l'étape 7. Pas de pages d'erreur personnalisées.
- Sécurité (audit étape 7), à traiter plus tard :
  - F5 : configurer `framework.trusted_proxies` (IP exacte du reverse proxy) avant la préproduction, sinon les limiteurs (connexion, inscription) partagent l'IP du proxy ; envisager un limiteur par e-mail seul.
  - HSTS et CSP complète (avec nonces, à cause de l'importmap) en préproduction HTTPS.
  - `server_tokens off;` (nginx expose encore sa version).
  - Pas de vérification d'e-mail : énumération possible à l'inscription (message « compte déjà existant »), risque accepté.
  - Exiger `IS_AUTHENTICATED_FULLY` pour les actions sensibles (paiement, profil).
- CSRF stateless : connexion, inscription et déconnexion exigent JavaScript (contrôleur Stimulus `csrf-protection`). Piège (bug corrigé le 2026-12-04 sur le paiement) : tout jeton listé dans `stateless_token_ids` doit être dans un input `data-controller="csrf-protection"` ou `name="_csrf_token"`, sinon pas de double-submit et Symfony le refuse après une connexion (anti-rétrogradation) ; garde-fou : `JetonsCsrfStatelessGabaritsTest`. Les tests fonctionnels n'exécutent pas le JS : ce type de bug n'apparaît qu'en navigateur.
- Paiement (audit étape 10), à traiter plus tard :
  - Futur webhook Stripe : vérifier la signature `Stripe-Signature` (secret hors dépôt), idempotence (`event.id` unique, `payment_intent` sur `Order`), contrôler montant/devise/`order_id`, ne jamais confirmer sur la seule URL de retour ; rupture après capture → remboursement ou `capture_method: manual`.
  - F2 accepté : `InsufficientStockException` (filet de sécurité) donne une 500, avec rollback complet.
  - Le test de course rejoue une séquence entrelacée (deux EntityManager), pas un vrai parallélisme.
- Commande (étape 9) : risque résiduel documenté (ADR 0006) : deux clients peuvent être en attente de paiement sur la même pièce, le premier qui paie l'emporte. Le formulaire de checkout n'a pas de champ e-mail (e-mail du compte).
- Panier (étape 8) : stock non réservé (contrôle au checkout, verrou au paiement à l'étape 10) ; le compteur d'en-tête (`count()` sans SQL) peut inclure un article devenu indisponible jusqu'au passage sur `/panier` ; pas de bouton d'ajout rapide sur les cartes du catalogue.
- Back-office (étape 11) : le jeton CSRF des transitions de commande passe dans la query string (`_token`), faute de surcharger le template d'action EasyAdmin ; les routes `new` / `edit` / `delete` de `/admin/order` existent mais répondent en erreur (actions désactivées, testé) ; un admin peut retirer son propre `ROLE_ADMIN` ; upload réel d'image et filtres produits non vérifiés à la main.
