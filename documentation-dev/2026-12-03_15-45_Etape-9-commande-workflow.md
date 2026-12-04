# Étape 9 — Commande et workflow `order_process`

- **Date** : 2026-12-03 15:45
- **Branche** : feature/09-commande-workflow

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | Orchestration, recueil des 4 choix de l'utilisateur, correction du bug des messages de transition, fiche, mise à jour de `.claude/MEMORY.md` et `PLAN.md` |
| architecte | opus | Conception (marking store, transitions, cycle de vie, stock, formulaire, découpage) et préparation de l'étape 10 ; ADR 0003 et 0004 acceptés (0004 révisé), ADR 0005 à 0007 créés ; aucune migration |
| dev-symfony | sonnet | Implémentation : workflow, marking store, gardes, checkout transactionnel, voter, historique client, fixtures sans réflexion sur le statut ; 141 tests OK |
| devops | sonnet | Service Docker `worker` (`messenger:consume async`) ; e-mail asynchrone testé jusqu'à Mailpit |
| testeur | sonnet | 148 tests ajoutés (unitaires, intégration, fonctionnels) ; 1 bug signalé (messages de transition en anglais) ; 289 tests OK |
| verificateur | haiku | Lints, `workflow:dump`, schéma et migrations, fixtures, PHPUnit, routes, HTTP, contrôles statiques : OK |

**Échecs et reprises** : aucun échec d'agent.
- **Bug trouvé par `testeur`** : `OrderTransitions::apply()` exposait le blocage anglais de Symfony (« The marking does not enable the transition. ») au lieu de son message français de repli.
- **Correction** : la session principale ignore désormais les blocages `TransitionBlocker::BLOCKED_BY_MARKING`, et le test de non-régression est réactivé.

## Choix de l'utilisateur

Toutes les recommandations d'`architecte` ont été retenues :
- livraison vers **FR, BE, LU, NL** ;
- **livraison offerte** ;
- **pas d'expiration** des commandes en attente ;
- e-mails par **service `worker`** Docker.

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0003-snapshot-de-commande-et-immutabilite.md` — modifié
- `docs/architecture/decisions/0004-statut-de-commande-pilote-par-le-workflow.md` — modifié
- `docs/architecture/decisions/0005-workflow-order-process-et-cycle-de-vie-de-la-commande.md` — créé
- `docs/architecture/decisions/0006-controle-du-stock-et-concurrence.md` — créé
- `docs/architecture/decisions/0007-formulaires-html-formtype-et-dto-mutable.md` — créé
- `docs/architecture/database-schema.md` — modifié
- `compose.yaml` — modifié
- `config/packages/workflow.yaml` — modifié
- `config/packages/security.yaml` — modifié
- `src/Enum/OrderTransition.php` — créé
- `src/Enum/OrderStatus.php` — modifié
- `src/Entity/Order.php` — modifié
- `src/Workflow/OrderStatusMarkingStore.php` — créé
- `src/Workflow/OrderGuardSubscriber.php` — créé
- `src/Service/Order/OrderTransitions.php` — créé
- `src/Service/Order/CheckoutService.php` — créé
- `src/Service/Order/Exception/OrderTransitionException.php` — créé
- `src/Service/Order/Exception/EmptyCartException.php` — créé
- `src/Service/Order/Exception/CartChangedException.php` — créé
- `src/Dto/Checkout/CheckoutData.php` — créé
- `src/Form/CheckoutType.php` — créé
- `src/Security/Voter/OrderVoter.php` — créé
- `src/Controller/CheckoutController.php` — créé
- `src/Controller/AccountOrderController.php` — créé
- `src/Twig/CountryExtension.php` — créé
- `src/Repository/ProductRepository.php` — modifié
- `src/Repository/OrderRepository.php` — modifié
- `src/Service/CartService.php` — modifié
- `src/Twig/Components/AddToCartButtonComponent.php` — modifié
- `src/Factory/OrderFactory.php` — modifié
- `src/Story/AppStory.php` — modifié
- `templates/checkout/index.html.twig` — créé
- `templates/account/orders.html.twig` — créé
- `templates/account/order_show.html.twig` — créé
- `templates/order/_summary.html.twig` — créé
- `templates/components/CartLiveComponent.html.twig` — modifié
- `templates/account/index.html.twig` — modifié
- `assets/styles/app.css` — modifié
- `tests/Unit/Enum/OrderStatusTest.php` — créé
- `tests/Unit/Workflow/OrderStatusMarkingStoreTest.php` — créé
- `tests/Unit/Workflow/OrderGuardSubscriberTest.php` — créé
- `tests/Unit/Dto/CheckoutDataTest.php` — créé
- `tests/Unit/Security/OrderVoterTest.php` — créé
- `tests/Unit/Entity/OrderEncapsulationTest.php` — créé
- `tests/Unit/Entity/OrderTest.php` — modifié
- `tests/Unit/Service/CartServiceTest.php` — modifié
- `tests/Integration/Workflow/OrderProcessWorkflowTest.php` — créé
- `tests/Integration/Order/CheckoutServiceTest.php` — créé
- `tests/Integration/Repository/OrderRepositoryTest.php` — créé
- `tests/Integration/OrderFactoryTest.php` — créé
- `tests/Integration/AppStoryTest.php` — modifié
- `tests/Functional/Checkout/ValidationCommandeTest.php` — créé
- `tests/Functional/Account/CommandesClientTest.php` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- **Workflow `order_process`** (`state_machine`) : places `cart`, `pending_payment`, `paid`, `shipped`, `cancelled`, `refunded`.
  - Transitions : `checkout`, `pay`, `ship`, `cancel` (depuis cart et pending_payment), `refund` (depuis paid et shipped), avec des libellés en français.
  - Les noms des transitions sont portés par l'enum `OrderTransition`.
- **Marking store** `OrderStatusMarkingStore` : c'est le seul à écrire le statut, via la méthode privée `Order::changeStatus()`, qui pose aussi `paidAt` et `shippedAt`. Il n'existe aucun setter public de statut.
- **Gardes** (`OrderGuardSubscriber`) : `checkout` exige des lignes, une adresse, un client et un e-mail ; `pay` exige un produit actif et un stock suffisant (préparée pour l'étape 10). Les messages sont en français.
- **Checkout** `/commande/validation` (`IS_AUTHENTICATED_FULLY`) : formulaire `CheckoutType` avec le DTO `CheckoutData`, pré-rempli avec la dernière adresse. `CheckoutService::placeOrder()` fonctionne ainsi :
  1. les contrôles se font avant la transaction, sur une lecture rafraîchie des produits : stock, produit actif, plafond de 99, total attendu ;
  2. le snapshot des lignes est pris via `addItem` ;
  3. dans une transaction : annulation de la commande en attente précédente, `persist`, `checkout` ;
  4. le panier n'est vidé qu'après un paiement réussi (étape 10).
- **Historique** : `/mon-compte/commandes` et `/mon-compte/commandes/{uuid}`. `OrderVoter` limite la consultation au propriétaire ou à un admin ; un refus renvoie une 404.
- **Fixtures** : `OrderFactory` rejoue les statuts via le marking store avec une `MockClock`, sans réflexion sur le statut. `AppStory` n'a plus de commande `cart`.
- **Panier** : plafond de 99 par ligne.
- **Service `worker`** : consomme la file Messenger `async`, pour l'e-mail de confirmation de l'étape 10.
- **Migration** : aucune.

## Raison

Module « Commande » du cahier des charges : création depuis le panier avec des lignes figées, dans une transaction. La règle `CLAUDE.md` §4.3 impose de ne jamais passer par `setStatus()` : uniquement des transitions de la `state_machine` `order_process`. L'étape prépare aussi le paiement factice de l'étape 10.

## Vérification

`verificateur` : **OK**
- `lint:container`, `lint:twig` (17 fichiers) et `lint:yaml` passent, ainsi que `docker compose config`. Le service `worker` tourne.
- `workflow:dump order_process` est conforme : 6 places et 7 arcs.
- `doctrine:schema:validate` passe, aucune migration n'est en attente, et les fixtures se chargent.
- PHPUnit : 289 tests, 1005 assertions, 2 ignorés (`/admin`, étape 11), 0 dépréciation.
- Routes et HTTP : `/commande/validation` et `/mon-compte/commandes` en anonyme redirigent vers `/connexion` (302).
- Contrôles statiques : aucun appel `->setStatus(`, aucune réflexion sur le statut, aucun `float`, aucun `fetch(`, `strict_types` présent partout.

## Mémoire

`.claude/MEMORY.md` mis à jour :
- « Décisions » : décisions d'`architecte` et choix de l'utilisateur ;
- « Point de reprise », « À faire » ;
- « Points ouverts » : lignes caduques retirées.

## Message de commit proposé

```
feat: commande et workflow order_process (checkout transactionnel, marking store, historique client)

- state_machine order_process (checkout, pay, ship, cancel, refund), marking store sans setStatus()
- gardes métier, OrderTransitions, CheckoutService (snapshot + transaction), OrderVoter
- pages /commande/validation et /mon-compte/commandes, livraison FR/BE/LU/NL offerte
- service Docker worker pour la file Messenger
- ADR 0005 à 0007, ADR 0003 et 0004 acceptés ; 289 tests
```
