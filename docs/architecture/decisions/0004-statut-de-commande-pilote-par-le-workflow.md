# 0004 — Statut de commande piloté uniquement par le workflow

- **Statut :** Accepté le 2026-12-03 (révisé à la conception de l'étape 9 : le marking store écrit aussi les dates d'étape)
- **Date :** 2026-12-03
- **Auteur :** agent `architecte`

## Contexte

`CLAUDE.md` §4.3 interdit `$order->setStatus(...)` : le statut (`App\Enum\OrderStatus`) ne change que par les transitions de la `state_machine` `order_process`. Or le marking store fourni par Symfony (`MethodMarkingStore`, type `method`) exige **soit une méthode publique `set<Propriété>()`, soit une propriété publique** (vérifié dans `vendor/symfony/workflow/MarkingStore/MethodMarkingStore.php`, `getType()`). Symfony 7.4 y a ajouté la prise en charge des `BackedEnum` (conversion `::from()` selon le type du paramètre ou de la propriété), mais **l'exigence de visibilité publique demeure**. Une visibilité asymétrique PHP 8.4 (`public private(set)`) ne fonctionne pas : la propriété est vue comme publique, puis l'écriture depuis le marking store échoue.

Par ailleurs, `Order` porte des dates d'étape (`paidAt`, `shippedAt`) sans setter ; il faut décider qui les écrit.

## Décision

1. Entité `Order` : `private OrderStatus $status = OrderStatus::Cart;` (colonne `VARCHAR(20)`, `enumType: OrderStatus::class`), accesseur `getStatus(): OrderStatus`, **aucune méthode publique qui modifie le statut ni les dates d'étape**.
2. Méthode **privée** `Order::changeStatus(OrderStatus $status, \DateTimeImmutable $at): void` : affecte le statut et, à la première entrée dans la place concernée, la date d'étape (`Paid` → `paidAt ??= $at`, `Shipped` → `shippedAt ??= $at`). C'est le **seul** code qui écrit `status`, `paidAt` et `shippedAt`.
3. Marking store personnalisé `App\Workflow\OrderStatusMarkingStore implements MarkingStoreInterface` (classe `final`, constructeur `ClockInterface $clock`), déclaré par `marking_store: { service: App\Workflow\OrderStatusMarkingStore }` dans `config/packages/workflow.yaml` :
   - `getMarking()` : vérifie que le sujet est une `Order` (sinon `\InvalidArgumentException`) et renvoie `new Marking([$order->getStatus()->value => 1])` ;
   - `setMarking()` : exige exactement une place (sinon `\LogicException`), la convertit par `OrderStatus::from()`, puis appelle `changeStatus()` au moyen d'une fermeture liée à la portée de la classe, mise en cache dans une propriété statique : `\Closure::bind(static function (Order $o, OrderStatus $s, \DateTimeImmutable $at): void { $o->changeStatus($s, $at); }, null, Order::class)`, avec `$this->clock->now()`.
4. Le marking store n'émet aucun événement et ne valide pas les transitions : c'est le rôle du `Workflow`. Il peut donc servir, **hors application**, à placer une commande de démonstration ou de test dans un état donné sans déclencher les abonnés (voir ADR 0005, §7) ; le code applicatif passe toujours par `WorkflowInterface::apply()` (via `App\Service\Order\OrderTransitions`).
5. Tests garde-fous :
   - par réflexion, `Order` ne possède aucune méthode publique `setStatus`/`setPaidAt`/`setShippedAt` ni propriété publique `status` ;
   - aucun fichier de `src/` n'écrit `status` par réflexion (`ReflectionProperty(Order::class, 'status')` interdit, y compris dans `OrderFactory`).

## Conséquences

- La règle « transitions uniquement » est garantie par le code, pas seulement par une convention : hors du workflow (et du marking store, qui n'est injecté nulle part ailleurs), il n'existe aucun moyen public de changer le statut.
- Statut et date d'étape changent ensemble, dans le même appel : impossible d'avoir une commande `paid` sans `paidAt`.
- `workflow:dump order_process`, les gardes, les événements (`workflow.order_process.completed.pay`…) et l'intégration EasyAdmin (actions de transition à l'étape 11) fonctionnent normalement.
- Le schéma de `docs/architecture/database-schema.md` (étape 4) indiquait que `paidAt` serait renseigné par l'abonné de `pay` : c'est désormais le marking store ; l'abonné de `completed.pay` (étape 10) se limite au stock et à l'e-mail.
- Une petite classe d'infrastructure de plus à maintenir et à tester.
- Alternatives écartées :
  - `MethodMarkingStore` + `setStatus()` public annoté `@internal` : la règle redevient une simple convention, violable par n'importe quel contrôleur ;
  - propriété publique ou *property hook* : même problème ;
  - `public private(set)` : incompatible avec `MethodMarkingStore` (voir contexte) ;
  - écrire les dates dans un abonné `workflow.order_process.entered.*` : exige des setters publics de dates, et laisse possible un état incohérent si l'abonné n'est pas appelé (fixtures, tests) ;
  - écrire la propriété par `ReflectionProperty::setValue()` dans le marking store : équivalent fonctionnellement, mais contourne toute logique de l'entité (dates) ; la fermeture liée appelle une méthode de l'entité, qui reste maîtresse de ses invariants.
