# 0003 — Snapshot de commande et immutabilité

- **Statut :** Accepté le 2026-12-03 (implémenté à l'étape 4, confirmé par la conception de l'étape 9 — voir ADR 0005)
- **Date :** 2026-12-03
- **Auteur :** agent `architecte`

## Contexte

`CLAUDE.md` §4.1 impose qu'`OrderItem` soit une archive immuable copiant `productName`, `productImage` et `unitPriceInCents`. Il faut décider comment garantir cette immuabilité avec Doctrine, si d'autres données de la commande doivent aussi être figées, et comment éviter que l'image copiée disparaisse.

## Décision

1. **`OrderItem` immuable à deux niveaux** :
   - `#[ORM\Entity(readOnly: true)]` : Doctrine n'émet jamais d'`UPDATE` pour cette entité ;
   - propriétés mappées `private readonly` (sauf `id`, affecté par Doctrine après insertion), constructeur privé, fabrique `OrderItem::snapshot(Order, Product, int $quantity)` appelée seulement par `Order::addItem()`. Toute tentative de modification lève une `\Error` PHP au lieu d'être ignorée en silence.
2. **Lien produit conservé mais facultatif** : `OrderItem::product` nullable, `ON DELETE SET NULL` ; il sert à décrémenter le stock et à proposer un lien vers la fiche, jamais à afficher l'historique.
3. **Total figé** : `Order::totalInCents` stocké, alimenté uniquement par `addItem()` (refusé hors de l'état `cart`).
4. **Adresse de livraison et e-mail figés** dans la commande : *embeddable* `ShippingAddress` (colonnes `shipping_*`) et `customerEmail`. `Order::user` nullable, `ON DELETE SET NULL`.
5. **Images conservées** : `delete_on_update: false` et `delete_on_remove: false` pour le mapping Vich `products`, afin que `order_item.product_image` pointe toujours vers un fichier existant.

## Conséquences

- L'historique d'une commande reste exact même si le produit change de prix, de nom, d'image, est désactivé ou supprimé, ou si le client supprime son compte.
- Les anciennes images s'accumulent dans `public/uploads/products/` (nettoyage des orphelins à écrire plus tard si nécessaire).
- Une erreur de saisie sur une ligne ne se corrige pas : on annule la commande (`cancelled`) et on en crée une autre — comportement attendu d'une archive.
- Alternatives écartées :
  - `readOnly: true` seul : modifications ignorées silencieusement, bug invisible ;
  - pas de lien `product` (snapshot pur) : la décrémentation du stock devrait passer par un identifiant copié, sans intégrité référentielle ;
  - entité `Address` liée à la commande : une modification ultérieure de l'adresse réécrirait l'historique ;
  - copier l'image dans `public/uploads/orders/` à chaque commande : plus propre pour l'espace disque à long terme, mais une écriture de fichier dans la transaction de commande, inutile pour un bac à sable.

## Précisions (étape 9, 2026-12-03)

- Le snapshot est pris par `App\Service\Order\CheckoutService` au moment du passage de commande, à partir d'une lecture **rafraîchie** des produits (`Query::HINT_REFRESH`) : le prix copié est celui de la base à cet instant, pas celui d'une entité déjà chargée plus tôt dans la requête (affichage du panier).
- Toutes les lignes sont ajoutées tant que la commande est dans la place `cart` (en mémoire, jamais persistée dans cet état par l'application), puis la transition `checkout` la fait passer en `pending_payment` : à partir de là, `addItem()` refuse toute nouvelle ligne. Voir ADR 0005.

## Amendement du 2026-12-10 (ADR 0013)

Le nom copié dans `OrderItem::productName` est désormais celui **de la langue de la commande** (`Product::getNameIn($order->getLocale())`, repli sur le français si la traduction manque), et non plus toujours le nom français. Le principe du snapshot (copie figée au passage de commande) est inchangé. Voir l'ADR 0013, § 6.
