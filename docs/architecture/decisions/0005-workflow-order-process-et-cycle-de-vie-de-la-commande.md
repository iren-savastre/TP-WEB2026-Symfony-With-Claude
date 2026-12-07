# 0005 — Workflow `order_process` et cycle de vie de la commande

- **Statut :** Accepté le 2026-12-03 (conception de l'étape 9, prépare l'étape 10)
- **Date :** 2026-12-03
- **Auteur :** agent `architecte`

## Contexte

`CLAUDE.md` §4.3 impose une `state_machine` nommée `order_process` dont les places sont les valeurs de `App\Enum\OrderStatus` (`cart`, `pending_payment`, `paid`, `shipped`, `cancelled`, `refunded`), sans aucun `setStatus()` (ADR 0004). Le panier vit en session (`CartService`, paires `[uuid => quantité]`, étape 8) et ne réserve aucun stock. La commande est réservée aux clients connectés. L'étape 10 ajoutera `PaymentGatewayInterface`, `FakePaymentController` (Succès → `pay`, Échec → retour au checkout, Abandon → `cancelled`) et un abonné à `workflow.order_process.completed.pay` (stock + e-mail).

Il faut fixer : les transitions, les gardes, le moment où l'entité `Order` naît, le sort du panier en session et des commandes en attente abandonnées, et la façon dont les fixtures placent une commande dans un état donné.

## Décision

### 1. Transitions

| Transition | De | Vers | Déclenchée par | Garde |
| --- | --- | --- | --- | --- |
| `checkout` | `cart` | `pending_payment` | client (`CheckoutService`) | au moins une ligne, adresse de livraison, client et e-mail renseignés |
| `pay` | `pending_payment` | `paid` | passerelle de paiement (étape 10, `OrderPaymentService`) | stock suffisant pour chaque ligne (étape 10, ADR 0006) |
| `ship` | `paid` | `shipped` | administrateur (étape 11) | aucune |
| `cancel` | `cart`, `pending_payment` | `cancelled` | client (« Abandon », étape 10), nouveau checkout (§4), administrateur | aucune |
| `refund` | `paid`, `shipped` | `refunded` | administrateur (étape 11) | aucune |

- Une commande payée ne s'« annule » pas : elle se **rembourse** (`refund`). `cancelled` et `refunded` sont des places finales.
- `cancel` depuis `cart` n'est pas utilisée par l'application (aucune commande `cart` persistée, §3) ; elle est conservée pour que la place initiale ne soit pas une impasse dans le graphe et pour l'administration.
- Les noms de transition sont portés par une enum `App\Enum\OrderTransition: string` (`Checkout = 'checkout'`, `Pay`, `Ship`, `Cancel`, `Refund`) : aucune chaîne magique dans le code ; un test vérifie la synchronisation avec la configuration.
- **Aucune garde de sécurité** (`is_granted()`) dans le workflow : elles échouent hors requête HTTP (fixtures, commandes console, tests). Le contrôle d'accès est fait par les contrôleurs (`#[IsGranted]`, `OrderVoter`) et EasyAdmin (`ROLE_ADMIN`). Les gardes du workflow ne portent que sur des **règles métier**, écrites en PHP (`App\Workflow\OrderGuardSubscriber`, événements `workflow.order_process.guard.<transition>`) avec un `TransitionBlocker` au message en français, plutôt qu'en expressions YAML (testables unitairement, messages exploitables).
- Configuration : `config/packages/workflow.yaml`, places déclarées par le motif `App\Enum\OrderStatus::*` et arcs par `!php/enum` (source de vérité unique : l'enum), `marking_store: { service: App\Workflow\OrderStatusMarkingStore }` (ADR 0004), `audit_trail` activé en `dev`, métadonnée `label` en français par transition (réutilisable par EasyAdmin à l'étape 11).

### 2. Point d'accès unique aux transitions

Service `App\Service\Order\OrderTransitions` (enveloppe mince autour de `WorkflowInterface` injecté par `#[Target('order_process')]`) :
- `can(Order, OrderTransition): bool`, `apply(Order, OrderTransition): void` ; `apply()` traduit `NotEnabledTransitionException` en `App\Service\Order\Exception\OrderTransitionException` portant les messages des `TransitionBlocker` ;
- **ne fait pas de `flush()`** : l'appelant maîtrise la transaction (checkout, paiement, back-office).

### 3. Naissance de l'entité `Order` : au checkout, jamais en `cart` persistée

- Le panier reste **en session** jusqu'au checkout. L'application **ne persiste jamais** de commande au statut `cart`.
- Au checkout, `CheckoutService` construit une `Order` en mémoire (place initiale `cart`), y copie les lignes (`addItem()`, snapshot ADR 0003), l'e-mail et l'adresse, puis, **dans une seule transaction** : annule les commandes en attente du client (§4), `persist()`, applique `checkout` (→ `pending_payment`), `flush()`.
- `createdAt` de la commande est donc la date du passage de commande : aucune colonne `checkedOutAt` n'est nécessaire.
- La place `cart` reste la place initiale du workflow (règle imposée) ; elle n'existe en base que si un administrateur ou une fixture la crée. La commande de démonstration au statut `cart` d'`AppStory` est supprimée ; les requêtes « Mes commandes » excluent `cart` par sécurité.
- Les contrôles susceptibles d'échouer (panier vide, produit retiré, stock ou prix changé) sont faits **avant** d'ouvrir la transaction : sous Doctrine ORM 3, une exception levée dans `wrapInTransaction()` ferme l'`EntityManager`, ce qui empêcherait le contrôleur de réafficher le panier dans la même requête.

### 4. Une seule commande `pending_payment` par client ; panier vidé au paiement

- Un nouveau checkout **annule** (`cancel`) les commandes `pending_payment` existantes du client, dans la même transaction. Aucun stock n'étant réservé, il n'y a rien à libérer.
- La session panier **n'est pas vidée au checkout** : elle l'est seulement après un paiement réussi (contrôleur de paiement, étape 10). Ainsi « Échec → retour au checkout » (CLAUDE.md §4.4) retrouve le panier intact ; un nouveau checkout recrée une commande et annule l'ancienne.
- « Abandon » (étape 10) applique `cancel` à la commande et renvoie au panier, toujours intact.
- Pas d'expiration automatique des commandes en attente dans cette version (voir « Questions ouvertes »).

### 5. Accès

- Checkout : `GET|POST /commande/validation` (`app_checkout`), `#[IsGranted('IS_AUTHENTICATED_FULLY')]` (un client reconnu par « se souvenir de moi » doit se reconnecter, puis revient au checkout) ; doublé d'une règle `access_control` `^/commande` → `IS_AUTHENTICATED_FULLY`.
- Étape 10 : `^/paiement` → `IS_AUTHENTICATED_FULLY`.
- Historique : `/mon-compte/commandes` (`app_account_orders`) et `/mon-compte/commandes/{id}` (`app_account_order_show`, `Requirement::UUID_V7`), `ROLE_USER` (consultation possible avec « se souvenir de moi »).
- `App\Security\Voter\OrderVoter` : `ORDER_VIEW` (propriétaire ou `ROLE_ADMIN`), `ORDER_PAY` et `ORDER_CANCEL` (propriétaire et statut `pending_payment`, utilisés à l'étape 10). Refus rendu en **404** (`#[IsGranted(..., statusCode: 404)]`) pour ne pas confirmer l'existence d'une commande d'autrui.

### 6. Préparation de l'étape 10

- `CheckoutController` redirige, après succès, vers l'URL fournie par `PaymentGatewayInterface::startPayment(Order): string` (étape 10) ; à l'étape 9, vers le détail de la commande.
- `OrderPaymentService` (étape 10, indépendant de la passerelle) : `confirm(Order): PaymentResult` (verrou + garde + `pay`, ou `cancel` si rupture, ADR 0006), `abandon(Order): void` (`cancel`). L'échec de paiement n'applique **aucune** transition.
- L'abonné `workflow.order_process.completed.pay` s'exécute dans la transaction ouverte par `confirm()` ; il décrémente le stock et envoie l'e-mail. Les dates d'étape sont écrites par le marking store (ADR 0004), pas par l'abonné.

### 7. Fixtures et tests

- `OrderFactory` ne pose plus le statut par réflexion : elle **rejoue le chemin** jusqu'au statut demandé (ex. `paid` = `pending_payment` puis `paid`) en appelant directement `OrderStatusMarkingStore::setMarking()` avec une `MockClock` réglée sur la date de chaque étape (`createdAt`, `paidAt`, `shippedAt`). Le marking store étant le seul écrivain du statut, aucune règle n'est contournée, et **aucun événement n'est émis** : les fixtures ne décrémentent pas le stock et n'envoient pas d'e-mail (c'est voulu : elles décrivent un historique, pas des transitions vécues).
- Seule `createdAt` (et `updatedAt`) reste posée par réflexion dans la factory (date de création historique, sans rapport avec le statut).
- Les tests du **comportement** du workflow (gardes, transitions interdites, abonnés) passent par le vrai service `OrderTransitions` / `CheckoutService`, jamais par la factory.

## Conséquences

- Aucune migration pour l'étape 9 : les colonnes existantes suffisent (`status` indexé, `paid_at`, `shipped_at`, adresse nullable pour la place `cart`).
- Aucune ligne « panier » orpheline en base ; le back-office ne montre que de vraies commandes.
- Le panier survit à un échec ou à un abandon de paiement ; il peut diverger de la commande en attente si le client le modifie entre-temps (le prochain checkout fait foi et annule l'ancienne commande).
- Double soumission du formulaire : deux commandes créées, la première aussitôt annulée par la seconde — sans conséquence (aucun débit, aucun stock réservé).
- Alternatives écartées :
  - **persister une `Order` `cart` dès le premier ajout au panier** (panier en base) : contraire à CLAUDE.md §4.2 (panier en session), multiplie les commandes orphelines, impose un nettoyage ;
  - **vider le panier au checkout** : « Échec → retour au checkout » retrouverait un panier vide ;
  - **plusieurs commandes en attente par client** : historique pollué, risque de payer deux fois la même intention d'achat ;
  - **reprendre la commande en attente existante au lieu d'en créer une nouvelle** : il faudrait comparer et resynchroniser panier et lignes figées (immuables, ADR 0003) ; recréer est plus simple et toujours exact ;
  - **appliquer les transitions réelles dans `OrderFactory`** : déclencherait l'abonné de `pay` (stock décrémenté, e-mails envoyés au chargement des fixtures) et imposerait des gardes satisfaites ;
  - **réflexion sur `status` dans la factory** (état de l'étape 5) : contourne la seule voie d'écriture et laisse dates et statut incohérents.
