# 0006 — Contrôle du stock et concurrence

- **Statut :** Accepté le 2026-12-03 (contrôle au checkout à l'étape 9, verrou et décrément à l'étape 10)
- **Date :** 2026-12-03
- **Auteur :** agent `architecte`

## Contexte

Le panier en session ne réserve rien (étape 8). `CLAUDE.md` §4.3 impose que la décrémentation du stock soit déclenchée par l'événement `workflow.order_process.completed.pay`. Entre le checkout (`pending_payment`) et le paiement, un autre client peut acheter les derniers exemplaires : risque de **survente**. Les produits de la boutique sont souvent des pièces uniques (instruments de collection, stock 1), ce qui rend ce cas réaliste.

## Décision

1. **Checkout (étape 9) : contrôle sans verrou.** `CheckoutService` relit les produits du panier avec `Query::HINT_REFRESH` (sinon l'*identity map* renverrait l'état chargé plus tôt dans la requête) et refuse la commande (`CartChangedException`, messages en français) si un produit est introuvable, inactif, ou si la quantité dépasse le stock. Aucun `SELECT … FOR UPDATE` : le checkout n'écrit rien sur `product`, un verrou n'empêcherait aucune survente et allongerait la transaction.
2. **Prix contrôlé aussi** : le formulaire de checkout transporte le total affiché (`expectedTotalInCents`, champ caché) ; s'il diffère du total calculé à partir des prix relus, la commande est refusée et le récapitulatif réaffiché (le client ne paie jamais un montant qu'il n'a pas vu).
3. **Paiement (étape 10) : verrou, garde, puis décrément atomique, dans une seule transaction** ouverte par `OrderPaymentService::confirm()` :
   1. `ProductRepository::lockForOrder(Order)` : `SELECT … FOR UPDATE` des produits des lignes, **triés par `id`** (ordre de verrouillage constant contre les interblocages), avec `HINT_REFRESH` ;
   2. garde `workflow.order_process.guard.pay` (`OrderGuardSubscriber`) : bloque si un produit lié est absent/inactif ou si `stock < quantité` ;
   3. si `pay` est bloquée : application de `cancel` dans la même transaction, résultat `PaymentResult::OutOfStock`, message « article épuisé, commande annulée, aucun débit » ; aucune exception (l'`EntityManager` reste utilisable) ;
   4. sinon `apply(pay)` ; l'abonné de `completed.pay` décrémente par requête conditionnelle `ProductRepository::decrementStock(Uuid $productId, int $quantity): bool` (`UPDATE product SET stock = stock - :q WHERE id = :id AND stock >= :q`) ; 0 ligne modifiée lève `InsufficientStockException` (filet de sécurité, en principe impossible grâce au verrou) et annule toute la transaction.
4. Lignes dont le produit a été supprimé (`product = null`, ADR 0003) : la garde `pay` bloque (impossible de livrer).
5. **Remboursement** (`refund`) : **pas de remise en stock automatique** dans cette version (un instrument retourné doit être contrôlé ; l'administrateur ajuste le stock à la main).
6. Plafond de quantité : `CartService` plafonne aussi chaque ligne à **99** (`CartService::MAX_QUANTITY_PER_LINE`), valeur déjà imposée par `OrderItem::snapshot()` (ADR 0001) ; sans ce plafond, un panier à 120 exemplaires ferait échouer le checkout par une exception technique.

### Complément (audit de l'étape 10) : verrou de la commande et idempotence

Le statut lu en mémoire peut être périmé (une autre requête a déjà payé) : deux `confirm()` décrémentaient le stock deux fois, et un `confirm()` périmé pouvait faire passer une commande `paid` à `cancelled`. Dans la transaction de `confirm()` (et de `abandon()`), l'ordre de verrouillage est désormais **constant : la commande d'abord** (`refresh($order, PESSIMISTIC_WRITE)`, qui relit aussi le statut), **puis les produits** (`lockForOrder`). Le statut est revérifié sous verrou : s'il n'est plus `pending_payment`, `confirm()` renvoie `PaymentResult::AlreadyProcessed` et `abandon()` renvoie `false`, **sans transition ni effet de bord** (ni stock, ni e-mail) : les deux opérations sont idempotentes. Même principe au checkout : `findPendingPaymentForUser($user, true)` lit sous `FOR UPDATE` dans la transaction, ce qui sérialise deux checkouts concurrents du même client (un seul `pending_payment`). Le contrôleur redirige le propriétaire vers le détail de la commande avec un message « déjà traitée » (la 404 reste pour les autres).

## Conséquences

- Survente impossible au paiement : deux paiements concurrents sur la dernière pièce sont sérialisés par le verrou ; le second voit `stock = 0`, sa commande est annulée sans débit.
- La survente reste **possible au sens commercial** entre checkout et paiement (deux clients en `pending_payment` sur la même pièce) : le premier qui paie l'emporte, l'autre est prévenu au moment de payer. Acceptable pour un bac à sable ; une réservation de stock serait la parade complète (écartée ci-dessous).
- Avec une vraie passerelle (Stripe, paiement capturé avant le webhook), une rupture découverte au webhook imposerait un remboursement automatique ou une capture différée (`capture_method: manual`) : à traiter si Stripe est branché.
- L'`UPDATE` DQL contourne l'*identity map* : après décrément, l'entité `Product` en mémoire est périmée (ne pas la réutiliser dans la même requête, ou `refresh()`).
- Alternatives écartées :
  - **décrémenter au checkout** : contraire à CLAUDE.md §4.3, et un abandon devrait restituer le stock (risque de fuite) ;
  - **réservation temporaire de stock** (table `stock_reservation` + expiration) : parade complète, mais une entité, une tâche planifiée et une migration de plus pour un démonstrateur ;
  - **verrou optimiste** (`#[ORM\Version]` sur `Product`) : migration, et le moindre changement de fiche produit dans le back-office ferait échouer des paiements ;
  - **verrou pessimiste dès le checkout** : n'empêche rien puisqu'aucune écriture n'y a lieu.
