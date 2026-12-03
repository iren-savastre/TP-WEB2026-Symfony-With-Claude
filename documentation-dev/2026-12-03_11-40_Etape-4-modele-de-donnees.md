# Étape 4 — Modèle de données

- **Date** : 2026-12-03 11:40
- **Branche** : feature/05-modele-donnees

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Briefs, questions produit à l'utilisateur, ADR 0002 passé en « Accepté », mise à jour de `PLAN.md`, `CLAUDE.md`, de la mémoire et rédaction de la fiche |
| architecte | opus | Conception : `docs/architecture/database-schema.md`, ADR 0001 à 0004, options de classification : OK |
| dev-symfony | sonnet | Enums, entités, repositories, configuration Vich, 17 tests unitaires, mise à jour du schéma (champs collection) : OK |
| migrations | sonnet | Correctif de l'adresse de livraison nullable, migration `Version20261203103825` générée, relue et appliquée, essai de bout en bout : OK (base de test non créée, droits manquants) |
| verificateur | haiku | Lints, PHPUnit 17/17, `schema:validate`, `migrations:status`, règles de `CLAUDE.md` : OK |

**Échecs et reprises** : aucun échec d'agent. Une incohérence de conception (embeddable `ShippingAddress` NOT NULL alors qu'un panier n'a pas d'adresse) a été signalée par `dev-symfony` et corrigée par `migrations`.

## Décisions de l'utilisateur

- Classification **option B** : enum `InstrumentFamily` (clarinette, piano) + entité `Category` plate (ADR 0002 accepté).
- Champs « collection » sur `Product` : `brand`, `yearOfManufacture`, `condition` (enum `ProductCondition` : neuf, occasion, restauré).
- Prix TTC sans TVA détaillée ; commande réservée aux clients connectés.

## Fichier(s) modifié(s)

- `docs/architecture/database-schema.md` — créé
- `docs/architecture/decisions/0001-uuid-v7-et-montants-en-centimes.md` — créé
- `docs/architecture/decisions/0002-classification-des-produits.md` — créé
- `docs/architecture/decisions/0003-snapshot-de-commande-et-immutabilite.md` — créé
- `docs/architecture/decisions/0004-statut-de-commande-pilote-par-le-workflow.md` — créé
- `src/Enum/OrderStatus.php` — créé
- `src/Enum/InstrumentFamily.php` — créé
- `src/Enum/ProductCondition.php` — créé
- `src/Entity/Category.php` — créé
- `src/Entity/Product.php` — créé
- `src/Entity/User.php` — créé
- `src/Entity/Order.php` — créé
- `src/Entity/OrderItem.php` — créé
- `src/Entity/Embeddable/ShippingAddress.php` — créé
- `src/Repository/CategoryRepository.php` — créé
- `src/Repository/ProductRepository.php` — créé
- `src/Repository/UserRepository.php` — créé
- `src/Repository/OrderRepository.php` — créé
- `config/packages/vich_uploader.yaml` — modifié
- `tests/Unit/Entity/OrderTest.php` — créé
- `tests/Unit/Entity/OrderItemTest.php` — créé
- `tests/Unit/Entity/ProductTest.php` — créé
- `tests/Unit/Entity/UserTest.php` — créé
- `migrations/Version20261203103825.php` — créé
- `PLAN.md` — modifié
- `CLAUDE.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-03_11-40_Etape-4-modele-de-donnees.md` — créé

## Résumé des changements

- UUIDv7 (`Uuid::v7()` au constructeur, `BINARY(16)` en base) pour `User`, `Product`, `Order` ; entier auto pour `Category` et `OrderItem`.
- Montants et stock en `INT UNSIGNED` (centimes), aucun `float`.
- `Product` : famille, catégorie, slug, description, prix, stock, `active`, image Vich (`imageFilename` 255), marque, année, état (`item_condition`), dates.
- `Order` (table `customer_order`) : référence `CMD-XXXXXXXX`, statut sans setter public, `addItem()` seul point d'entrée, total calculé, adresse `ShippingAddress` embarquée (nullable pour un panier, `getShippingAddress()` renvoie `null` si vide), dates de paiement et d'expédition.
- `OrderItem` immuable (`readOnly` Doctrine + `private readonly`), fabrique `snapshot()`.
- `User` : email unique en minuscules, rôles, mot de passe haché, `PasswordUpgraderInterface` ; `security.yaml` non touché (étape 7).
- Vich : `delete_on_update` et `delete_on_remove` à `false` pour préserver les images des commandes passées.
- Clés étrangères : product → category `RESTRICT` ; order → user et order_item → product `SET NULL` ; order_item → order `CASCADE`.

## Raison

Étape 4 de `PLAN.md` : poser un modèle de données conforme aux règles de `CLAUDE.md` §4.1 et §4.3, avant les données de démo, le catalogue et la commande.

## Vérification

`verificateur` : OK — `lint:container`, `lint:twig`, `lint:yaml` OK ; PHPUnit 17 tests / 34 assertions OK ; `doctrine:schema:validate` OK (mapping et synchronisation) ; 1 migration à jour ; `strict_types` partout ; aucun `float` ; UUIDv7 ; `imageFilename` 255 ; `OrderItem` immuable ; aucun `setStatus()` public ; pas de fichier parasite. Essai de bout en bout par `migrations` (transaction annulée) : panier sans adresse persisté et relu, stockage `BINARY(16)` confirmé.

**Reste à faire** : base `app_test` non créée (l'utilisateur MariaDB `app` n'a pas les droits) → agent `devops` avant les premiers tests qui utilisent la base.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire », « Décisions », « Points ouverts ».

## Message de commit proposé

```
feat: modèle de données (User, Category, Product, Order, OrderItem), migration initiale et tests unitaires
```
