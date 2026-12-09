# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

Historique complet : `git log` et `documentation-dev/`. Ne garder ici que les 2 dernières entrées.

- **2026-12-08 16:13** — Branche `feature/14-traductions`. Lots 1 à 4 commités et poussés (dernier : `44f23f6`, `Order.locale` + e-mail traduit). Piège : la clé SSH de WSL n'est pas reconnue par GitHub, pousser depuis Git Bash Windows (`git -C //wsl.localhost/Ubuntu-22.04/home/webdev/TP-WEB2026-Symfony-With-Claude push`).
- **2026-12-08 16:39** — Branche `feature/14-traductions`. **Lot 5 et photos des produits terminés, en attente de deux commits séparés** (fiche commune `documentation-dev/2026-12-08_16-39_Etape-14-lot-5-et-photos-des-produits.md`) : test de parité des catalogues, parcours en/nl, étape CI « Contrôle des traductions », contraintes du back-office en clés ; 36 photos Wikimedia Commons (une par produit, `src/DataFixtures/images/CREDITS.md`), la housse de piano à queue sans photo (choix possible de l'utilisateur : la garder ainsi ou changer de produit). PHPUnit complet OK (588 tests, 3996 assertions). Prochaine action : commits, push, CI verte, puis revue `auditeur-securite` (motifs `access_control`) et `verificateur`, puis pull request de l'étape 14.

## À faire

Étapes terminées : cochées dans `PLAN.md`.

- [ ] Déploiement de préproduction quand un VPS sera disponible (procédure : `docs/devops/vps-preprod.md`) ; confirmer sur place l'IP source vue par nginx (`172.30.0.1`, `TRUSTED_PROXIES`) et le comportement derrière le vrai reverse proxy.

## Décisions

- Choix de l'utilisateur (étape 13, 2026-12-07) : pas encore de VPS → préproduction **préparée seulement** ; F5 (images remplacées toujours servies) **accepté et documenté** ; F6 par **canal Monolog `admin`** (JSON sur stderr en prod) ; CI avec **setup-php + service MariaDB** (pas les images Docker du projet pour les tests). `compose.prod.yaml` autonome (pas un override) ; sessions dans `%kernel.share_dir%/sessions` (par environnement : volume sur `var/share` entier).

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
- Choix de l'utilisateur (étape 12) : **PHPStan seul** (niveau 6, extensions Symfony et Doctrine, `--dev`) ; **pas de PHP-CS-Fixer** (2026-12-04). Confirmé le 2026-12-07 : les 55 erreurs sont corrigées, **sans baseline** ; seules 3 exceptions ciblées et commentées dans `phpstan.dist.neon`. `containerXmlPath` pointe vers le conteneur de test : lancer `APP_ENV=test php bin/console cache:warmup` avant `vendor/bin/phpstan analyse` (à prévoir dans la CI).
- phpMyAdmin publie **8081 par défaut** (`${PHPMYADMIN_PORT:-8081}` dans `compose.yaml`), car 8080 est pris par Apache sur ce poste ; choix de l'utilisateur. Piège : Compose lit `.env`, jamais `.env.local` sans `--env-file` (2026-12-07).
- Couverture de tests (étape 12) : pas de mesure en pourcentage (ni pcov ni xdebug) ; l'utilisateur juge suffisant de tester les parties critiques demandées par `PLAN.md` (2026-12-07).
- Choix de l'utilisateur (étape 14, 2026-12-07) : langue en **préfixe d'URL** pour le front (`/fr`, `/en`, `/nl`), `/admin` en français sans préfixe ; **interface seule** traduite (produits et catégories tels que saisis) ; **e-mail dans la langue de la commande** (2026-12-07).
- Étape 14 — traductions (ADR 0008, proposé) : enum `AppLocale` + `enabled_locales` + paramètre `app.locales` alignés (testé) ; chemins **non traduits** (`/en/catalogue`) ; `/` → 302 selon Accept-Language (défaut `fr`, `Vary`), sans session ; `set_locale_from_accept_language` désactivé ; Live Components préfixés (`/{_locale}/_components`) ; non préfixés : `/admin`, `/media/cache`, `/_profiler`, `/_wdt`, webhooks ; `access_control` en `^/(%app.locales%)/…` + `#[IsGranted]` ; YAML, clés sémantiques, domaines `messages+intl-icu`, `validators` (sans ICU), `emails+intl-icu`, catalogue fr de référence ; enums `TranslatableInterface` (`label()` supprimées) ; flash front en `TranslatableMessage` ; prix en arithmétique entière par locale (pas d'`intl-extra`), dates via clé `format.datetime` ; `customer_order.locale` `VARCHAR(5)` défaut `fr` fixé au constructeur d'`Order`, pas sur `User` ; locale portée par `TemplatedEmail::locale()` (pas de message Messenger propre) ; test de parité des catalogues + `debug:translation --only-missing` en CI (2026-12-07).
- Choix de l'utilisateur (étape 9) : livraison vers **FR, BE, LU, NL** ; **livraison offerte** (total = somme des lignes, pas de frais de port) ; **pas d'expiration** automatique des commandes `pending_payment` ; e-mails via Messenger asynchrone avec un **service `worker` Docker** (`messenger:consume`) à ajouter par `devops` avant l'étape 10 (2026-12-03).

## Points ouverts

- **PHPUnit depuis Claude Code (Git Bash → `wsl.exe` → `docker compose exec -T`)** : le run complet peut se figer (CPU arrêté, aucune sortie), surtout en tâche de fond : la sortie de PHPUnit traverse un tuyau que personne ne vide. **Toujours rediriger la sortie dans un fichier du conteneur** : `docker compose exec -T php sh -c 'php bin/phpunit > var/phpunit-out.txt 2>&1; echo EXIT $? >> var/phpunit-out.txt'`, puis lire le fichier. Après un blocage : `docker compose restart php`, puis `doctrine:database:drop --env=test --force --if-exists`. Diagnostiqué le 2026-12-08 (run complet OK dès la redirection).
- Étape 14 : `debug:translation --only-missing` ne signale pas une clé absente seulement en `en` / `nl` (repli sur `fr`, code 0) ; le vrai filet est `PariteCataloguesTest`. L'ADR 0008 §8 (« code de sortie non nul si une clé manque ») est à préciser par `architecte`. Piège des commandes `sh -c` passées par `wsl.exe` : échapper les variables (`\$l`), sinon WSL les remplace par du vide.
- Photos de démo (Wikimedia Commons) : les licences CC BY / CC BY-SA imposent l'attribution ; `CREDITS.md` suffit pour le dépôt, une page « Crédits photos » sera nécessaire si le site devient public. La plupart des photos sont de la bonne marque mais pas du modèle exact.

- Étape 13 : `App\Entity\Order::items` trie avec `"ASC"` (dépréciation Doctrine, utiliser `SortDirection`), non corrigé. `composer dump-env prod` embarque les valeurs de `.env` (mot de passe de dev non secret), écrasées par les vraies variables. Le worker prod redémarre en boucle tant que les migrations ne sont pas appliquées (migrer avant `up -d`).

- Garde `pay` (relevé par `testeur`, 2026-12-07) : si un même produit figure sur deux lignes d'une commande, la garde compare chaque ligne au stock sans les cumuler ; seul le décrément atomique détecte la rupture → `InsufficientStockException` (500, rollback correct) au lieu d'une annulation propre. Inatteignable via `CheckoutService` (une ligne par produit) ; documenté dans `OrderPaidSubscriberTest`.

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
