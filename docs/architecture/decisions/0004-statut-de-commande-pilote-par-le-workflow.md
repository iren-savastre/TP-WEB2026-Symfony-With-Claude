# 0004 — Statut de commande piloté uniquement par le workflow

- **Statut :** Proposé (entité à l'étape 4, marking store à l'étape 9)
- **Date :** 2026-12-03
- **Auteur :** agent `architecte`

## Contexte

`CLAUDE.md` §4.3 interdit `$order->setStatus(...)` : le statut (`App\Enum\OrderStatus`) ne change que par les transitions de la `state_machine` `order_process`. Or le marking store fourni par Symfony (`MethodMarkingStore`, type `method`) exige **soit une méthode publique `setStatus()`, soit une propriété publique `$status`** (vérifié dans `vendor/symfony/workflow/MarkingStore/MethodMarkingStore.php`). Une visibilité asymétrique PHP 8.4 (`public private(set)`) ne fonctionne pas : la propriété est vue comme publique, puis l'écriture depuis le marking store échoue.

## Décision

1. Entité `Order` : `private OrderStatus $status = OrderStatus::Cart;` (colonne `VARCHAR(20)`, `enumType: OrderStatus::class`), accesseur `getStatus(): OrderStatus`, **aucune méthode publique qui modifie le statut**.
2. Étape 9 : marking store personnalisé `App\Workflow\OrderStatusMarkingStore implements MarkingStoreInterface`, déclaré par `marking_store: { service: App\Workflow\OrderStatusMarkingStore }` dans la configuration de `order_process` :
   - `getMarking()` lit `getStatus()` et renvoie `new Marking([$status->value => 1])` ;
   - `setMarking()` convertit la place en `OrderStatus::from(...)` et l'écrit dans la propriété privée au moyen d'une fermeture liée à la portée de la classe (`\Closure::bind(static function (Order $o, OrderStatus $s): void { $o->status = $s; }, null, Order::class)`).
3. Test unitaire garde-fou : par réflexion, `Order` ne possède aucune méthode publique `setStatus` ni propriété publique `status`.

## Conséquences

- La règle « transitions uniquement » est garantie par le code, pas seulement par une convention : hors du workflow, il n'existe aucun moyen public de changer le statut.
- `workflow:dump order_process`, les gardes, les événements (`workflow.order_process.completed.pay`…) et l'intégration EasyAdmin (actions de transition à l'étape 11) fonctionnent normalement.
- Une petite classe d'infrastructure de plus à maintenir et à tester.
- Alternatives écartées :
  - `MethodMarkingStore` + `setStatus()` public annoté `@internal` : la règle redevient une simple convention, violable par n'importe quel contrôleur ;
  - propriété publique ou *property hook* : même problème ;
  - `public private(set)` : incompatible avec `MethodMarkingStore` (voir contexte).
