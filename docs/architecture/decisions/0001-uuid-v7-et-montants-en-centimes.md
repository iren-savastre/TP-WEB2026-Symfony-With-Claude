# 0001 — Identifiants UUIDv7 et montants en centimes entiers

- **Statut :** Accepté (règles imposées par `CLAUDE.md` §4.1 et le cahier des charges)
- **Date :** 2026-12-03
- **Auteur :** agent `architecte`

## Contexte

Le cahier des charges impose des identifiants non séquentiels dans les URL publiques et interdit le type `float` pour l'argent. Il reste à préciser **comment** appliquer ces règles avec Doctrine ORM 3.8 / DBAL 4.6 sur MariaDB 11.4, et quelles entités sont concernées.

## Décision

1. **UUIDv7** pour `User`, `Product` et `Order` :
   - propriété `private Uuid $id` (`Symfony\Component\Uid\Uuid`), colonne `#[ORM\Column(type: UuidType::NAME)]` ;
   - valeur générée **dans le constructeur** (`Uuid::v7()`), sans `#[ORM\GeneratedValue]` : l'identifiant est connu avant le `persist()` ;
   - stockage `BINARY(16)` (DBAL ne propose pas de type GUID natif pour MariaDB ; le type `uuid` de Symfony bascule alors en binaire) ;
   - routes contraintes par `Requirement::UUID_V7`.
2. **Identifiant entier auto-incrémenté** pour `Category` et `OrderItem` : jamais exposés par leur identifiant (la catégorie l'est par son `slug`, la ligne de commande à travers sa commande).
3. **Montants en centimes `int`** : propriétés suffixées `InCents`, colonnes `integer` non signées. Plafond de validation à 100 000 000 centimes (1 000 000 €) par prix unitaire et quantité limitée à 99 par ligne, ce qui garde tous les totaux sous la limite d'un `INT UNSIGNED` (≈ 42,9 millions d'euros). Prix **TTC**, sans ventilation de TVA dans cette version.
4. Conversion en euros **uniquement à l'affichage** (Twig, `MoneyField::setStoredAsCents()` dans EasyAdmin).

## Conséquences

- Positives : URLs non devinables, tri chronologique natif par `id`, identifiants disponibles avant insertion (Foundry, panier, tests) ; aucun arrondi flottant.
- Négatives : les UUID binaires sont illisibles dans phpMyAdmin (`HEX(id)`) ; tout paramètre UUID en DQL doit être typé (`UuidType::NAME`) ou converti (`toBinary()`, `ArrayParameterType::BINARY` pour `IN`) sous peine de requêtes qui ne renvoient rien. Index un peu plus gros qu'avec des entiers (16 octets contre 4).
- Alternatives écartées :
  - UUID stockés en `CHAR(36)` : lisibles mais deux fois plus volumineux, et contraire au comportement par défaut du type `uuid` sur MariaDB ;
  - type `UUID` natif de MariaDB (10.7+) : non géré par DBAL 4.6 ;
  - UUID partout (y compris `Category`, `OrderItem`) : aucun bénéfice de sécurité pour des identifiants non exposés ;
  - `DECIMAL(10,2)` pour l'argent : correct en base mais hydraté en `string` en PHP, conversions ambiguës ; l'entier en centimes est imposé.
