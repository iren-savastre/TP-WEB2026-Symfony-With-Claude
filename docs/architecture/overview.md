# Vue d'ensemble de l'architecture

Plateforme e-commerce factice (démonstrateur technique) sur **Symfony 7.4 LTS**, PHP 8.5, MariaDB 11.4, Docker en développement. Le domaine est celui des **flûtes de Pan et des buciums** (boutique « Souffle des Carpates », nom traduit sur le front et dans les e-mails : « Breath of the Carpathians », « Adem van de Karpaten », « Suflul Carpaților » ; clé `brand.name`, amendement de l'ADR 0009) : nais roumains, flûtes andines, buciums et trompes des Carpates, avec leurs accessoires et produits d'entretien, vendus à des passionnés et collectionneurs d'instruments rares. Ce domaine a remplacé celui de l'étape 0 (clarinettes et pianos) à l'étape 15 (ADR 0009).

Règles et contexte : `CLAUDE.md` (§4 et §5). Modèle de données : `docs/architecture/database-schema.md`. Infrastructure : `docs/devops/docker-setup.md`. Décisions : `docs/architecture/decisions/`.

## Services Docker

Six services dans `compose.yaml` : `nginx` (port 8000), `php` (PHP-FPM), `worker` (consommateur Messenger `async`), `database` (MariaDB 11.4), `phpmyadmin`, `mailer` (Mailpit). Détail dans `docs/devops/docker-setup.md`.

## Couches

Le code suit une séparation stricte :

1. **Contrôleurs maigres** (`src/Controller/`) : lisent la requête, délèguent, rendent la vue. Aucune requête Doctrine complexe ni règle métier.
2. **Services** (`src/Service/`) : logique métier (panier, catalogue, checkout, paiement, stock, transitions). Les transactions (`EntityManager::wrapInTransaction`) et les verrous sont posés ici.
3. **Repositories et entités Doctrine** (`src/Repository/`, `src/Entity/`) : persistance. Les requêtes de verrouillage (`SELECT … FOR UPDATE`) sont dans `ProductRepository` et `OrderPaymentService`.
4. **Workflow** (`src/Workflow/`) : machine à états `order_process` et son marking store.

Les formulaires HTML utilisent `FormType` + DTO mutable (`src/Form/`, `src/Dto/`), ADR 0007. Les DTO `readonly` avec `#[MapRequestPayload]` / `#[MapQueryString]` sont réservés aux API et aux paramètres d'URL (`CatalogQuery`).

## Modules

| Module | Composants principaux | Notes |
|---|---|---|
| Catalogue (public) | `CatalogController`, `CatalogService`, `ProductRepository`, `ProductSort` | Filtres, tri, pagination ; URL des fiches avec UUIDv7 ; miniatures LiipImagine (`product_thumb`, `product_detail`). |
| Contenu traduit du catalogue | colonne JSON `translations` de `Product` et `Category`, `ContentTranslations`, `ContentTranslationsType` (back-office), `src/DataFixtures/catalogue_traductions.yaml` (démo) | Noms et descriptions des produits, noms des catégories en `en`, `nl`, `ro` (ADR 0013) ; le français reste dans `name` / `description` (référence, back-office, slug). Front : `product.nameIn(app.locale)`, `descriptionIn()`, `category.nameIn()`, avec repli silencieux champ par champ sur le français ; aucune requête de plus (colonne de la ligne). URL inchangées : `?categorie=` garde le slug français. Back-office : onglets « Français (référence) » et « Traductions », colonne « Traductions » (« Complètes » / « Manquantes : … »). |
| Authentification | `SecurityController`, `RegistrationController`, `UserRegistration`, `RegistrationThrottle`, `LoginTimingEqualizerSubscriber`, `EmailVerificationController`, `EmailVerifier`, `EmailVerificationMailer`, `EmailVerificationThrottle` | Rôles `ROLE_USER` / `ROLE_ADMIN`. Limitation de débit à l'inscription et à la connexion. Vérification de l'adresse e-mail par lien signé (24 h, compte connecté), renvoi limité à 3 par heure et 10 par jour (ADR 0012). |
| Panier | `CartService` (session, `RequestStack`), `CartController`, `CartLiveComponent`, `AddToCartButtonComponent`, `CartCounterComponent` | Session : paires `[productUuid => quantité]` uniquement. Symfony UX Live Components, sans `fetch()` manuel. Ligne plafonnée à 99. Aucun stock réservé. |
| Compte client | `AccountController`, `AccountOrderController`, `OrderVoter` | Historique des commandes. Une commande d'un autre client répond en 404. |
| Checkout | `CheckoutController`, `CheckoutService`, `CheckoutType`, `CheckoutData`, `ShippingAddress` (embarquée) | Commande réservée aux clients connectés (`IS_AUTHENTICATED_FULLY`) dont l'adresse e-mail est vérifiée (`EmailNotVerifiedException`, ADR 0012). Création de la `Order` et des `OrderItem` dans une transaction. Contrôle du stock et du total attendu (ADR 0006). |
| Workflow `order_process` | `OrderTransitions`, `OrderStatusMarkingStore`, `OrderGuardSubscriber`, `OrderTransition`, `OrderStatus` | Seul écrivain du statut : `OrderStatusMarkingStore` (ADR 0004). Gardes métier en PHP. |
| Paiement factice | `PaymentGatewayInterface`, `FakePaymentGateway`, `FakePaymentController`, `OrderPaymentService`, `PaymentResult` | Derrière l'interface : migration possible vers Stripe sans toucher aux contrôleurs. Trois issues simulées : succès, échec, abandon. |
| Post-paiement | `OrderPaidSubscriber` (`workflow.order_process.completed.pay`) | Décrément atomique du stock, puis e-mail de confirmation mis en file. |
| Suivi de commande | `OrderStatusEmailSubscriber` (`completed.ship`, `completed.refund`, `completed.cancel`), `CancellationReason` | E-mails « expédiée », « remboursée », « annulée » (rupture de stock et annulation par la boutique seulement), dans la langue de la commande (ADR 0011). |
| E-mails et Messenger | `OrderMailer` + enum `OrderEmail`, vue `OrderEmailView` (`src/Dto/Email/`), gabarits `emails/order_*` et `emails/_order_status_layout`, transport `async` (Doctrine), service `worker` | E-mails asynchrones, mis en file dans la transaction de la transition (transport Doctrine sur la connexion de l'ORM). **Aucune entité dans le contexte d'un e-mail** : valeurs simples seulement (ADR 0011 §8). Le nom de la boutique (expéditeur, corps, objet quand il le cite) est traduit à la construction de l'e-mail, dans la langue de l'e-mail, et voyage en chaîne (`shopName`). Le worker doit être redémarré après modification (`docker compose restart worker`). Échecs : transport `failed`. |
| Crédits photos (public) | `PhotoCreditsController` (`/{_locale}/credits-photos`), `PhotoCreditCatalog`, `PhotoCredit`, enums `PhotoLicense` / `PhotoCreditRemark`, fonction Twig `photo_credit()` | Attribution exigée par les licences CC BY / CC BY-SA des photos de démo (27 produits + 2 photos de l'accueil). **Source unique : `config/photo_credits.yaml`** (pas en base), lue aussi par l'accueil pour les crédits sous ses photos ; `src/DataFixtures/images/CREDITS.md` en est la version lisible, la concordance (photos versionnées, YAML, `CREDITS.md`, noms de produits d'`AppStory`) est vérifiée par `CreditsPhotosTest`. Interface et remarques traduites ; titres, auteurs et licences tels quels. Lien dans le pied de page. |
| Pages d'erreur | `templates/bundles/TwigBundle/Exception/` (`error404`, `error403`, `error` + `_message`), `ErrorPageLocaleSubscriber` | Affichées hors mode debug (prévisualisation en dev : `/_error/404`, `/_error/403`, `/_error/500`). 404 et 403 dans la mise en page de la boutique (aucun accès à la base : compteur de panier en session) ; **500 et autres codes dans un gabarit minimal** (ni base, ni session, ni composant Live, ni JavaScript). Message traduit dans la langue de l'URL (préfixe déduit même sans route trouvée, sinon français), liens vers l'accueil et le catalogue, aucun détail technique. 404 neutre (une commande d'autrui répond aussi 404, ADR 0005). Dans `/admin`, une 500 garde la page d'erreur d'EasyAdmin (en français). |
| Back-office | `/admin` : `DashboardController`, `ProductCrudController`, `CategoryCrudController`, `UserCrudController`, `OrderCrudController`, `AdminOrderTransitions`, `StockAdjuster` | EasyAdmin 5, réservé à `ROLE_ADMIN`. Commandes en lecture seule, avec transitions ship / cancel / refund. Stock ajusté par action relative sous verrou. |

## Règles clés

- **Identifiants** : UUIDv7 (`Symfony\Component\Uid\UuidV7`) pour `User`, `Product`, `Order` (stockés en `BINARY(16)`) ; `int` auto-incrémenté pour `Category` et `OrderItem` (ADR 0001).
- **Montants** : entiers en centimes (`int`), jamais de `float`. Prix TTC. Livraison offerte : le total est la somme des lignes.
- **Images** : seul le nom de fichier est stocké (`imageFilename`, `VARCHAR(255)`). Les fichiers sont dans `public/uploads/products/`, servis par nginx.
- **Snapshot de commande** : `OrderItem` copie `productName`, `productImage` et `unitPriceInCents` au moment de l'achat (ADR 0003) ; le nom est copié **dans la langue de la commande** (ADR 0013 § 6), ce que lisent l'historique client et les e-mails ; le back-office affiche la langue de chaque commande.
- **Statut** : jamais de `setStatus()`. Le statut ne change que par les transitions de `order_process`. Les dates `paidAt` / `shippedAt` sont posées par le marking store (ADR 0004).
- **Stock** (ADR 0006) : pas de réservation au panier. Contrôle sans verrou au checkout. Au paiement : verrouillage `SELECT … FOR UPDATE` des produits, triés par identifiant, puis garde `pay` ; rupture → transition `cancel`. Décrément conditionnel (`UPDATE … WHERE stock >= :quantité`) dans l'abonné. Pas de remise en stock au remboursement.
- **Idempotence du paiement** : `OrderPaymentService::confirm()` ne fait rien si la commande n'est plus `pending_payment` sous verrou.
- **Migrations uniquement** : pas de `doctrine:schema:update --force`.

## Cycle de vie de la commande

Le diagramme reproduit `config/packages/workflow.yaml` (`state_machine`, `initial_marking: cart`). Les noms de transitions sont portés par l'enum `App\Enum\OrderTransition`.

```mermaid
stateDiagram-v2
    [*] --> cart
    cart --> pending_payment : checkout
    pending_payment --> paid : pay
    paid --> shipped : ship
    paid --> refunded : refund
    shipped --> refunded : refund
    cart --> cancelled : cancel
    pending_payment --> cancelled : cancel
```

Gardes (`OrderGuardSubscriber`) : `checkout` exige au moins une ligne, un client rattaché, un e-mail et une adresse de livraison ; `pay` refuse si un produit a disparu, est désactivé ou n'est plus en quantité suffisante.

Aucune commande `cart` n'est persistée : la commande naît au checkout, dans une transaction, directement en `pending_payment` (ADR 0005). Une seule commande `pending_payment` par client.

## Parcours de paiement

```text
Checkout (CheckoutController → CheckoutService::placeOrder)
  → Order pending_payment
  → PaymentGatewayInterface::startPayment() (FakePaymentGateway : URL de simulation)
  → FakePaymentController (succès | échec | abandon)
      succès  → OrderPaymentService::confirm() → transition pay
                → OrderPaidSubscriber : décrément du stock, e-mail (file async)
      échec   → retour au checkout (message flash), commande inchangée
      abandon → OrderPaymentService::abandon() → transition cancel
```

Le panier en session n'est vidé qu'après un paiement réussi (ADR 0005).

## Index des ADR

Rédigés par l'agent `architecte`. Dossier : `docs/architecture/decisions/`.

| N° | Titre | Statut |
|---|---|---|
| 0001 | [Identifiants UUIDv7 et montants en centimes entiers](decisions/0001-uuid-v7-et-montants-en-centimes.md) | Accepté (2026-12-03) |
| 0002 | [Classification des produits](decisions/0002-classification-des-produits.md) | Accepté (2026-12-03), option B : enum `InstrumentFamily` + `Category` plate ; valeurs amendées par 0009 |
| 0003 | [Snapshot de commande et immutabilité](decisions/0003-snapshot-de-commande-et-immutabilite.md) | Accepté (2026-12-03) |
| 0004 | [Statut de commande piloté par le workflow](decisions/0004-statut-de-commande-pilote-par-le-workflow.md) | Accepté (2026-12-03), révisé à l'étape 9 |
| 0005 | [Workflow `order_process` et cycle de vie de la commande](decisions/0005-workflow-order-process-et-cycle-de-vie-de-la-commande.md) | Accepté (2026-12-03) |
| 0006 | [Contrôle du stock et concurrence](decisions/0006-controle-du-stock-et-concurrence.md) | Accepté (2026-12-03) |
| 0007 | [Formulaires HTML : FormType et DTO mutable](decisions/0007-formulaires-html-formtype-et-dto-mutable.md) | Accepté (2026-12-03) |
| 0008 | [Traduction de l'interface (fr, en, nl) et langue en préfixe d'URL](decisions/0008-traduction-de-l-interface-et-langue-en-prefixe-d-url.md) | Accepté (2026-12-09), mis en œuvre à l'étape 14 ; amendé par 0010 |
| 0009 | [Familles d'instruments : flûte de Pan et bucium](decisions/0009-familles-flute-de-pan-et-bucium.md) | Accepté (2026-12-09), remplace en partie 0002 ; note d'amendement du 2026-12-10 (nom traduit) |
| 0010 | [Langue roumaine (`ro`) et livraison en Roumanie](decisions/0010-langue-roumaine-et-livraison-en-roumanie.md) | Accepté (2026-12-09), amende 0008 |
| 0011 | [E-mails de suivi de commande : expédiée, remboursée, annulée](decisions/0011-e-mails-de-suivi-de-commande.md) | Accepté (2026-12-09) |
| 0012 | [Vérification de l'adresse e-mail à l'inscription](decisions/0012-verification-de-l-adresse-e-mail.md) | Accepté (2026-12-10) |
| 0013 | [Traduction du contenu du catalogue (produits et catégories) en en, nl, ro](decisions/0013-traduction-du-contenu-du-catalogue.md) | Accepté (2026-12-10), mis en œuvre à l'étape 22 ; amende 0003, 0008 et 0010 |

## Points ouverts

Voir `.claude/MEMORY.md`, section « Points ouverts » : sécurité en préproduction (`trusted_proxies`, HSTS, CSP complète), webhook Stripe futur, risque de survente résiduel entre deux clients en attente de paiement (ADR 0006).
