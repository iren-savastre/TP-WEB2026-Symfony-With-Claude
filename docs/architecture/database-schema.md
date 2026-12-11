# Schéma de la base de données

> **Statut : implémenté (étapes 4 et 5, migration `Version20261203103825`) ; règles de cycle de vie complétées à la conception de l'étape 9 (aucune migration).** Rédigé par l'agent `architecte` le 2026-12-03.
> Classification des produits (§2) : **option B retenue** par l'utilisateur (ADR 0002).
> Décisions associées : [ADR 0001](decisions/0001-uuid-v7-et-montants-en-centimes.md), [ADR 0002](decisions/0002-classification-des-produits.md), [ADR 0003](decisions/0003-snapshot-de-commande-et-immutabilite.md), [ADR 0004](decisions/0004-statut-de-commande-pilote-par-le-workflow.md), [ADR 0005](decisions/0005-workflow-order-process-et-cycle-de-vie-de-la-commande.md), [ADR 0006](decisions/0006-controle-du-stock-et-concurrence.md), [ADR 0008](decisions/0008-traduction-de-l-interface-et-langue-en-prefixe-d-url.md), [ADR 0010](decisions/0010-langue-roumaine-et-livraison-en-roumanie.md).

Contexte technique : Symfony 7.4, PHP 8.5, Doctrine ORM 3.8 / DBAL 4.6, MariaDB 11.4 (`utf8mb4`). Mapping par attributs (`src/Entity/`), schéma modifié **uniquement par migrations**.

---

## 1. Vue d'ensemble

| Entité | Table | Clé primaire | Rôle |
| --- | --- | --- | --- |
| `User` | `user` | UUIDv7 | Compte client ou administrateur (étape 7). |
| `Category` | `category` | `int` auto-incrémenté | Type d'article (Nais roumains, Buciums, Accessoires et entretien…). |
| `Product` | `product` | UUIDv7 | Article du catalogue (instrument ou matériel). |
| `Order` | `customer_order` | UUIDv7 | Commande, pilotée par le workflow `order_process`. |
| `OrderItem` | `order_item` | `int` auto-incrémenté | Ligne de commande **figée** (snapshot). |
| `ShippingAddress` | *(colonnes `shipping_*` de `customer_order`)* | — | Adresse de livraison figée, *embeddable* Doctrine. |

Enums PHP (`src/Enum/`) :

| Enum | Valeurs (`string`) | Stockage |
| --- | --- | --- |
| `App\Enum\OrderStatus` | `cart`, `pending_payment`, `paid`, `shipped`, `cancelled`, `refunded` | `VARCHAR(20)` via `enumType` |
| `App\Enum\AppLocale` | `fr`, `en`, `nl`, `ro` (ADR 0010) | `VARCHAR(5)` via `enumType` (colonne `customer_order.locale`) ; pas de migration pour `ro` |
| `App\Enum\InstrumentFamily` *(option B)* | `pan_flute`, `bucium` (ADR 0009 ; remplace `clarinet` / `piano`) | `VARCHAR(20)` via `enumType` |
| `App\Enum\ProductCondition` | `new`, `used`, `restored` | `VARCHAR(20)` via `enumType` (colonne `item_condition`) |

Pourquoi `Category` et `OrderItem` gardent un identifiant entier : ils n'apparaissent jamais par leur identifiant dans une URL publique (la catégorie est adressée par son `slug`, la ligne de commande n'est vue qu'à travers sa commande). La règle UUIDv7 de `CLAUDE.md` §4.1 vise `Product`, `Order` et `User`.

Pourquoi `customer_order` : `ORDER` est un mot réservé SQL ; nommer la table `order` imposerait des guillemets inverses partout (SQL brut, phpMyAdmin, requêtes natives).

---

## 2. Classification des produits

Option B retenue (ADR 0002). Ses valeurs d'enum ont été amendées par l'ADR 0009 (étape 15) : `pan_flute` et `bucium` remplacent `clarinet` et `piano`. Aucune migration : la colonne reste `VARCHAR(20)`. Le tableau ci-dessous garde les options de l'étape 4 ; ses exemples (clarinettes, pianos) sont historiques, les catégories actuelles sont dans `src/Story/AppStory.php`.

| Option | Modèle | Ce qui change dans ce schéma |
| --- | --- | --- |
| A | Une seule entité `Category` plate : « Clarinettes », « Pianos », « Accessoires clarinette », « Accessoires piano », « Partitions »… | Supprimer `InstrumentFamily` et la colonne `product.family`. |
| **B (recommandée)** | Enum `InstrumentFamily` (clarinette / piano) **+** entité `Category` plate (Instruments, Anches et becs, Accessoires, Partitions, Entretien…) | Schéma tel que décrit ci-dessous. |
| C | `Category` hiérarchique (`parent_id` auto-référencé) : Clarinettes > Anches… | Supprimer `family`, ajouter `category.parent_id` (FK nullable vers `category.id`, `ON DELETE RESTRICT`) et une relation `parent` / `children`. |

Détail des avantages et inconvénients : [ADR 0002](decisions/0002-classification-des-produits.md).

---

## 3. Diagramme

```mermaid
erDiagram
    USER ||--o{ CUSTOMER_ORDER : "passe (user_id, SET NULL)"
    CUSTOMER_ORDER ||--|{ ORDER_ITEM : "contient (order_id, CASCADE)"
    PRODUCT |o--o{ ORDER_ITEM : "référence (product_id, SET NULL)"
    CATEGORY ||--o{ PRODUCT : "classe (category_id, RESTRICT)"

    USER {
        binary16 id PK "UUIDv7"
        varchar180 email UK
        json roles
        varchar255 password "haché"
        varchar100 first_name
        varchar100 last_name
        datetime created_at
        datetime email_verified_at "null = non vérifiée"
    }
    CATEGORY {
        int id PK
        varchar100 name UK
        varchar120 slug UK
        smallint position
        json translations "en, nl, ro (ADR 0013)"
    }
    PRODUCT {
        binary16 id PK "UUIDv7"
        int category_id FK
        varchar20 family "InstrumentFamily (option B)"
        varchar150 name
        varchar170 slug
        longtext description
        int_unsigned price_in_cents
        int_unsigned stock
        tinyint is_active
        varchar100 brand "nullable"
        smallint_unsigned year_of_manufacture "nullable"
        varchar20 item_condition "ProductCondition"
        varchar255 image_filename "nullable"
        json translations "en, nl, ro (ADR 0013)"
        datetime created_at
        datetime updated_at
    }
    CUSTOMER_ORDER {
        binary16 id PK "UUIDv7"
        varchar16 reference UK
        varchar20 status "OrderStatus"
        varchar5 locale "AppLocale, defaut fr"
        binary16 user_id FK "nullable"
        varchar180 customer_email
        varchar150 shipping_full_name "nullable"
        varchar255 shipping_street "nullable"
        varchar255 shipping_street_complement "nullable"
        varchar10 shipping_postal_code "nullable"
        varchar100 shipping_city "nullable"
        char2 shipping_country_code "nullable"
        int_unsigned total_in_cents
        datetime created_at
        datetime updated_at
        datetime paid_at "nullable"
        datetime shipped_at "nullable"
    }
    ORDER_ITEM {
        int id PK
        binary16 order_id FK
        binary16 product_id FK "nullable"
        varchar150 product_name
        varchar255 product_image "nullable"
        int_unsigned unit_price_in_cents
        int_unsigned quantity
    }
```

---

## 4. Détail par entité

Conventions communes :
- `declare(strict_types=1);` en tête de chaque fichier ; classes `final` sauf contrainte Doctrine.
- Identifiants UUID : propriété `private Uuid $id` (`Symfony\Component\Uid\Uuid`), colonne `#[ORM\Column(type: UuidType::NAME)]` + `#[ORM\Id]`, **générée dans le constructeur** par `Uuid::v7()` (l'identifiant existe avant le `persist()` : pratique pour Foundry, le panier et les tests). Pas de `GeneratedValue`.
- Montants : `int`, colonne `integer` avec `options: ['unsigned' => true]`, suffixe `InCents` dans le nom PHP.
- Dates : `\DateTimeImmutable`, colonne `datetime_immutable`, obtenues par `Symfony\Component\Clock\Clock::get()->now()` (remplaçable par une `MockClock` en test). Aucun bundle d'horodatage (Gedmo / stof non installés) : `createdAt` est fixé dans le constructeur, `updatedAt` mis à jour par un callback `#[ORM\PreUpdate]` (`#[ORM\HasLifecycleCallbacks]` sur la classe).
- Messages de validation en français.

### 4.1 `User` (table `user`)

Implémente `UserInterface` et `PasswordAuthenticatedUserInterface`. Contrainte de classe : `#[UniqueEntity(fields: ['email'], message: 'Un compte existe déjà avec cette adresse e-mail.')]`.

| Propriété PHP | Type PHP | Colonne Doctrine | Null | Validation / remarque |
| --- | --- | --- | --- | --- |
| `id` | `Uuid` | `uuid` (BINARY(16)), PK | non | UUIDv7 généré au constructeur |
| `email` | `string` | `string(180)`, **unique** | non | `NotBlank`, `Email`, `Length(max: 180)` ; normalisé en minuscules (`mb_strtolower(trim())`) dans le setter |
| `roles` | `list<string>` | `json` | non | `getRoles()` ajoute toujours `ROLE_USER` ; seul `ROLE_ADMIN` est stocké en plus |
| `password` | `string` | `string(255)` | non | **Toujours le hash** (hasher `auto`) ; jamais de mot de passe en clair dans l'entité : le champ du formulaire d'inscription est non mappé (étape 7) |
| `firstName` | `string` | `string(100)` | non | `NotBlank`, `Length(max: 100)` |
| `lastName` | `string` | `string(100)` | non | `NotBlank`, `Length(max: 100)` |
| `createdAt` | `\DateTimeImmutable` | `datetime_immutable` | non | constructeur |
| `emailVerifiedAt` | `?\DateTimeImmutable` | `datetime_immutable` | oui | null tant que l'adresse n'est pas vérifiée ; `markEmailVerified()` ne réécrit jamais une date existante ; `setEmail()` la remet à null si l'adresse change (ADR 0012) |
| `orders` | `Collection<Order>` | OneToMany inverse (`mappedBy: 'user'`) | — | aucune cascade |

`getUserIdentifier()` renvoie l'e-mail. `eraseCredentials()` est une méthode vide : Symfony 7.4 l'impose encore dans `UserInterface` (dépréciée, retirée en 8.0) ; elle est sans effet car aucun mot de passe en clair n'est conservé dans l'entité.

### 4.2 `Category` (table `category`) — option B

| Propriété PHP | Type PHP | Colonne Doctrine | Null | Validation / remarque |
| --- | --- | --- | --- | --- |
| `id` | `?int` | `integer`, PK auto | non | |
| `name` | `string` | `string(100)`, **unique** | non | `NotBlank`, `Length(max: 100)`, `UniqueEntity` |
| `slug` | `string` | `string(120)`, **unique** | non | calculé depuis `name` (`AsciiSlugger`), URL `/categorie/{slug}` |
| `position` | `int` | `smallint` unsigned, défaut 0 | non | ordre d'affichage du menu, `PositiveOrZero` |
| `translations` | `array<string, array{name?: string}>` | `json` (MariaDB : `LONGTEXT` + `CHECK (json_valid(…))`), sans défaut | non | traductions du nom en `en`, `nl`, `ro` (ADR 0013) ; **jamais `fr`** (le français reste dans `name`) ; `All` + `Collection(name: Length(max: 100))` ; normalisées par `setTranslations()` |
| `products` | `Collection<Product>` | OneToMany inverse (`mappedBy: 'category'`) | — | aucune cascade |

`__toString()` renvoie `name` (utile pour `AssociationField` d'EasyAdmin).

Traductions (ADR 0013) : `getNameIn(AppLocale|string $locale)` renvoie le nom traduit, ou le français s'il manque (repli silencieux) ; `getMissingTranslations()` liste les langues sans nom (colonne « Traductions » du back-office). `name`, `slug`, `UniqueEntity` et `__toString()` restent **français** : le filtre `?categorie=<slug>` garde le slug français dans toutes les langues.

### 4.3 `Product` (table `product`)

Classe annotée `#[Vich\Uploadable]` et `#[ORM\HasLifecycleCallbacks]`.

| Propriété PHP | Type PHP | Colonne Doctrine | Null | Validation / remarque |
| --- | --- | --- | --- | --- |
| `id` | `Uuid` | `uuid` (BINARY(16)), PK | non | UUIDv7 ; URL publique `/produit/{id}/{slug}` |
| `category` | `Category` | ManyToOne, propriétaire, `JoinColumn(nullable: false, onDelete: 'RESTRICT')` | non | `NotNull` |
| `family` | `InstrumentFamily` | `string(20)`, `enumType` | non | `NotNull` — *option B uniquement* |
| `name` | `string` | `string(150)` | non | `NotBlank`, `Length(min: 2, max: 150)` |
| `slug` | `string` | `string(170)`, indexé | non | recalculé à chaque changement de nom ; **non unique** (décoratif : l'URL est résolue par l'UUID, un slug périmé redirige vers le bon) |
| `description` | `string` | `text` | non | `NotBlank` |
| `priceInCents` | `int` | `integer` unsigned | non | `Positive`, `LessThanOrEqual(100_000_000)` (1 000 000 €) ; prix **TTC** |
| `stock` | `int` | `integer` unsigned, défaut 0 | non | `PositiveOrZero` ; `unsigned` = garde-fou SQL contre un stock négatif |
| `active` | `bool` | `boolean` (`is_active`), défaut `true` | non | produit visible au catalogue ; on **désactive** plutôt que de supprimer un produit déjà vendu |
| `brand` | `?string` | `string(100)` | oui | marque (facteur d'instruments, éditeur…), `Length(max: 100)` |
| `yearOfManufacture` | `?int` | `smallint` unsigned | oui | année de fabrication ; `GreaterThanOrEqual(1700)` et callback refusant une année future |
| `condition` | `ProductCondition` | `string(20)`, `enumType`, colonne **`item_condition`** (`condition` est un mot réservé SQL), défaut `new` | non | `new` (neuf), `used` (occasion), `restored` (restauré) |
| `imageFilename` | `?string` | `string(255)` | oui | nom de fichier seul (jamais de BLOB), écrit par Vich |
| `translations` | `array<string, array{name?: string, description?: string}>` | `json` (MariaDB : `LONGTEXT` + `CHECK (json_valid(…))`), sans défaut | non | traductions du nom et de la description en `en`, `nl`, `ro` (ADR 0013) ; **jamais `fr`** ; `All` + `Collection(name: Length(min: 2, max: 150), description: Length(max: 10000))` — 150 car le nom traduit est copié dans `order_item.product_name` ; normalisées par `setTranslations()` |
| `imageFile` | `?File` | **non mappé** | oui | `#[Vich\UploadableField(mapping: 'products', fileNameProperty: 'imageFilename')]` + `Image(maxSize: '2M', mimeTypes: ['image/jpeg', 'image/png', 'image/webp'])` |
| `createdAt` | `\DateTimeImmutable` | `datetime_immutable` | non | constructeur |
| `updatedAt` | `\DateTimeImmutable` | `datetime_immutable` | non | `PreUpdate` **et** `setImageFile()` (voir §5) |

Index : `idx_product_catalogue (is_active, family)` pour la liste publique ; l'index de `category_id` est créé automatiquement par la clé étrangère ; `idx_product_slug (slug)`.

Traductions du contenu (ADR 0013, migration `Version20261210145732`) : le français reste dans `name` / `description` (back-office, recherche EasyAdmin, slug, `__toString()`) ; le front lit `getNameIn($locale)` / `getDescriptionIn($locale)` (Twig : `product.nameIn(app.locale)`), avec **repli champ par champ** sur le français. `setTranslations()` normalise : seules les langues d'`AppLocale` hors `fr`, champs connus, `trim()`, champs puis langues vides retirés, langues dans l'ordre d'`AppLocale` (JSON stable). `getMissingTranslations()` : langues dont le nom ou la description manque. La colonne fait partie de la ligne : aucune requête ni jointure de plus (pas de N+1) ; pas d'index ni de tri sur les noms traduits. Après la migration, recharger les fixtures (`doctrine:fixtures:load -n`) pour obtenir les textes de démo traduits ; sans rechargement, tout s'affiche en français.

### 4.4 `Order` (table `customer_order`)

| Propriété PHP | Type PHP | Colonne Doctrine | Null | Validation / remarque |
| --- | --- | --- | --- | --- |
| `id` | `Uuid` | `uuid` (BINARY(16)), PK | non | UUIDv7 ; URL `/mon-compte/commandes/{id}` (accès contrôlé par `OrderVoter`, refus en 404 ; ADR 0005) |
| `reference` | `string` | `string(16)`, **unique** | non | référence lisible `CMD-XXXXXXXX` (8 caractères base 32 Crockford tirés de `random_bytes()`), générée au constructeur ; **non séquentielle** (ne révèle pas le volume de ventes) |
| `status` | `OrderStatus` | `string(20)`, `enumType`, indexé | non | initialisé à `OrderStatus::Cart` ; **aucun setter public** (voir §6 et ADR 0004) |
| `locale` | `AppLocale` | `string(5)`, `enumType`, `options: ['default' => 'fr']` (`NOT NULL DEFAULT 'fr'`) | non | langue de la commande (`fr`, `en`, `nl`, `ro`), fixée **une fois** par le constructeur `Order::__construct(AppLocale $locale = AppLocale::Fr)` (langue de la requête de checkout), **aucun setter** ; langue des e-mails de la commande (ADR 0008 §7) ; les commandes antérieures valent `fr` |
| `user` | `?User` | ManyToOne, propriétaire, `JoinColumn(nullable: true, onDelete: 'SET NULL')` | oui | la commande survit à la suppression du compte |
| `customerEmail` | `string` | `string(180)` | non | copie de l'e-mail au moment de la commande (destinataire de la confirmation) |
| `shippingAddress` | `?ShippingAddress` | `#[ORM\Embedded(columnPrefix: 'shipping_')]` | oui | `null` tant que la commande est au statut `cart` (colonnes `shipping_*` nullable) ; obligatoire pour la transition `checkout` (garde, ADR 0005) ; adresse **figée** (voir 4.6) |
| `totalInCents` | `int` | `integer` unsigned | non | somme des lignes, maintenue **uniquement** par `addItem()` ; aucun setter |
| `items` | `Collection<OrderItem>` | OneToMany inverse (`mappedBy: 'order'`), `cascade: ['persist']`, `orphanRemoval: true`, `OrderBy(['id' => 'ASC'])` | — | pas de `removeItem()` |
| `createdAt` | `\DateTimeImmutable` | `datetime_immutable` | non | constructeur |
| `updatedAt` | `\DateTimeImmutable` | `datetime_immutable` | non | `PreUpdate` |
| `paidAt` | `?\DateTimeImmutable` | `datetime_immutable` | oui | écrit par le marking store à l'entrée dans `paid` (méthode privée `changeStatus()`, ADR 0004) |
| `shippedAt` | `?\DateTimeImmutable` | `datetime_immutable` | oui | écrit par le marking store à l'entrée dans `shipped` (ADR 0004) |

Index : unique `reference`, `idx_order_status (status)` ; l'index `user_id` vient de la clé étrangère.

Méthode métier : `addItem(Product $product, int $quantity): OrderItem` — refuse (exception `\LogicException`) si `status !== OrderStatus::Cart`, crée la ligne par `OrderItem::snapshot($this, $product, $quantity)`, l'ajoute à la collection et ajoute `getLineTotalInCents()` à `totalInCents`.

### 4.5 `OrderItem` (table `order_item`)

Classe `#[ORM\Entity(readOnly: true)]` ; **toutes les propriétés mappées sont `private readonly`** ; constructeur privé + fabrique nommée `OrderItem::snapshot(Order $order, Product $product, int $quantity): self`, appelée uniquement depuis `Order::addItem()`.

| Propriété PHP | Type PHP | Colonne Doctrine | Null | Validation / remarque |
| --- | --- | --- | --- | --- |
| `id` | `?int` | `integer`, PK auto | non | seule propriété non `readonly` (affectée par Doctrine après l'insertion) |
| `order` | `Order` | ManyToOne, propriétaire, `inversedBy: 'items'`, `JoinColumn(nullable: false, onDelete: 'CASCADE')` | non | |
| `product` | `?Product` | ManyToOne, `JoinColumn(nullable: true, onDelete: 'SET NULL')` | oui | lien « vivant » (décrémentation du stock, lien vers la fiche) ; peut devenir `null`, l'historique reste lisible grâce au snapshot |
| `productName` | `string` | `string(150)` | non | **copie** du nom du produit **dans la langue de la commande** (`Product::getNameIn($order->getLocale())`, repli sur le français ; ADR 0013 § 6, amende ADR 0003) ; les commandes antérieures gardent leur nom français |
| `productImage` | `?string` | `string(255)` | oui | **copie** de `Product::imageFilename` |
| `unitPriceInCents` | `int` | `integer` unsigned | non | **copie** de `Product::priceInCents` |
| `quantity` | `int` | `integer` unsigned | non | `Range(min: 1, max: 99)` (contrôle aussi fait par le service de commande) |

Méthode dérivée (non stockée) : `getLineTotalInCents(): int` = `unitPriceInCents * quantity`.

### 4.6 `ShippingAddress` (embeddable, `src/Entity/Embeddable/ShippingAddress.php`)

`#[ORM\Embeddable]`, `final class` à propriétés `private readonly` promues ; pas de setter : pour changer d'adresse on crée un nouvel objet (ce qui n'arrive qu'avant le paiement).

| Propriété | Type PHP | Colonne (préfixe `shipping_`) | Null | Validation |
| --- | --- | --- | --- | --- |
| `fullName` | `string` | `string(150)` | oui (colonne) | `NotBlank`, `Length(max: 150)` |
| `street` | `string` | `string(255)` | oui (colonne) | `NotBlank` |
| `streetComplement` | `?string` | `string(255)` | oui | |
| `postalCode` | `string` | `string(10)` | oui (colonne) | `NotBlank`, `Length(max: 10)` |
| `city` | `string` | `string(100)` | oui (colonne) | `NotBlank` |
| `countryCode` | `string` | `string(2)` (fixe) | oui (colonne) | `Country` (ISO 3166-1 alpha-2, ex. `BE`, `FR`, `NL`) |

Pourquoi un snapshot et pas une entité `Address` liée : une commande est une archive ; si le client modifie son adresse ensuite, la commande expédiée doit garder l'adresse d'origine. Un carnet d'adresses du client (entité `Address`) pourra être ajouté plus tard sans toucher à ce modèle : on copiera l'adresse choisie dans l'embeddable.

---

## 5. Images (VichUploader + LiipImagine)

- Mapping Vich `products` existant (`public/uploads/products`, `SmartUniqueNamer`).
- Dans `Product` : `imageFile` non persisté, `imageFilename` persisté, `updatedAt` persisté. Le setter `setImageFile(?File $file)` **doit** mettre à jour `updatedAt` quand `$file !== null` : sans changement d'une propriété mappée, Doctrine ne voit aucune modification et Vich ne déclenche pas l'upload lors d'une édition.
- **Changement de configuration requis** : passer `delete_on_update` et `delete_on_remove` à `false` dans `config/packages/vich_uploader.yaml`. Sinon, remplacer l'image d'un produit supprimerait le fichier encore référencé par `order_item.product_image` (snapshot cassé). Coût : les anciennes images restent sur le disque (acceptable pour un bac à sable ; un nettoyage des fichiers orphelins pourra être écrit plus tard). Voir ADR 0003.
- Affichage : filtres Liip `product_thumb` / `product_detail` appliqués sur `uploads/products/<imageFilename>` ; pour une ligne de commande, sur `uploads/products/<productImage>`.
- EasyAdmin (étape 11) : upload par `Field::new('imageFile')->setFormType(VichImageType::class)` en formulaire, affichage par `ImageField::new('imageFilename')->setBasePath('/uploads/products')` en liste. Ne pas utiliser `ImageField` pour l'upload (il contourne Vich).

---

## 6. Règles métier et invariants

1. **Montants** : uniquement des `int` en centimes ; aucune propriété, variable ni colonne `float` / `decimal` pour un prix. Formatage à l'affichage seulement (filtre Twig `format_currency` sur `montant / 100`, ou `MoneyField::new(...)->setStoredAsCents()` dans EasyAdmin). Prix TTC, pas de ventilation de TVA dans cette version.
2. **Total de commande** : `Order::totalInCents` = Σ `OrderItem::getLineTotalInCents()`, garanti par construction (`addItem()` est le seul point d'entrée). Test unitaire dédié.
3. **Snapshot** : une `OrderItem` n'est jamais modifiée après insertion (`readonly` PHP + `readOnly` Doctrine). Les prix, noms et images du catalogue peuvent évoluer sans changer l'historique.
4. **Statut** : modifié **exclusivement** par le workflow `order_process` (`state_machine`). `Order` expose `getStatus(): OrderStatus` et **aucun** `setStatus()`. Le workflow écrit la propriété privée via un *marking store* personnalisé `App\Workflow\OrderStatusMarkingStore`, qui appelle la méthode privée `Order::changeStatus()` (statut + date d'étape `paidAt` / `shippedAt`), voir ADR 0004. Transitions : `checkout` (`cart` → `pending_payment`), `pay` (→ `paid`), `ship` (→ `shipped`), `cancel` (`cart` | `pending_payment` → `cancelled`), `refund` (`paid` | `shipped` → `refunded`), voir ADR 0005.
   - **Cycle de vie** : l'application ne persiste jamais de commande `cart` ; la commande naît au checkout (snapshot + transition `checkout` dans une transaction), d'où `createdAt` = date de commande. Une seule commande `pending_payment` par client (un nouveau checkout annule la précédente). Le panier en session n'est vidé qu'après paiement réussi.
5. **Stock** : jamais négatif (validation + colonne `unsigned`). Contrôle sans verrou au checkout (lecture rafraîchie, refus si stock ou prix changé) ; au paiement (étape 10), dans une transaction : `SELECT … FOR UPDATE` des produits triés par `id`, garde `workflow.order_process.guard.pay` (rupture → `cancel` sans débit), puis décrémentation par l'abonné de `workflow.order_process.completed.pay` au moyen d'une requête atomique conditionnelle `UPDATE product SET stock = stock - :q WHERE id = :id AND stock >= :q` (0 ligne modifiée = exception, transaction annulée). Pas de remise en stock automatique au remboursement. Voir ADR 0006.
6. **Suppressions** : catégorie avec produits → refusée (`RESTRICT`) ; produit vendu → lignes conservées (`SET NULL`), mais on préfère `active = false` ; utilisateur → commandes conservées (`SET NULL`, e-mail et adresse figés dans la commande) ; commande → jamais supprimée par l'application (le `CASCADE` vers les lignes n'est qu'un filet de cohérence).

---

## 7. Pièges connus

- **UUID sous MariaDB = `BINARY(16)`** : DBAL 4.6 ne connaît pas de type GUID natif pour MariaDB, le type `uuid` de Symfony stocke donc 16 octets binaires. Conséquences :
  - phpMyAdmin affiche des caractères illisibles : utiliser `SELECT HEX(id) ...` (MariaDB n'a pas `BIN_TO_UUID()`) ;
  - en DQL / QueryBuilder, **toujours typer le paramètre** : `->setParameter('id', $uuid, UuidType::NAME)` ; une chaîne RFC 4122 non typée ne correspond à rien, sans erreur ;
  - pour `IN (:ids)` (ex. produits du panier, stockés en chaînes en session) : convertir avec `array_map(fn (string $id) => Uuid::fromString($id)->toBinary(), $ids)` et passer `ArrayParameterType::BINARY` ;
  - `find()`, `findBy(['id' => ...])`, les relations et `#[MapEntity]` convertissent tout seuls (ils connaissent le type de la colonne) ; contraindre la route : `requirements: ['id' => Requirement::UUID_V7]` pour renvoyer 404 plutôt qu'une exception de conversion ;
  - tri chronologique : `ORDER BY id` fonctionne (UUIDv7 = horodatage en tête, octets comparés dans l'ordre) ;
  - EasyAdmin 5 gère les identifiants `Uuid` (URLs en RFC 4122) ; la recherche plein texte ne porte pas sur `id`.
- **`readOnly: true` Doctrine** ignore silencieusement les modifications au `flush()` : c'est pourquoi on y ajoute `readonly` PHP, qui lève une `\Error` à toute tentative d'écriture.
- **Vich et `updatedAt`** : voir §5.
- **Mot réservé `order`** : table nommée `customer_order`.
- **Panier en session** : un UUID de produit supprimé ou désactivé peut y rester ; `CartService` (étape 8) doit ignorer les identifiants inconnus.
- **Base de test** : `when@test` ajoute le suffixe `_test` au nom de la base ; l'utilisateur MariaDB `app` doit pouvoir la créer (`doctrine:database:create --env=test`) avant de lancer des tests qui touchent la base.
