# Étape 14 — Lot 2 : textes français du front extraits en clés de traduction

- **Date** : 2026-12-08 14:43
- **Branche** : feature/14-traductions

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Reprise (case du lot 1, point de reprise), orchestration depuis une session hors du dépôt, rédaction de la fiche |
| dev-symfony | sonnet | Catalogues `fr` (`messages+intl-icu`, `validators`, `emails+intl-icu`), gabarits du front, formulaires, contraintes, flash `TranslatableMessage`, enums `TranslatableInterface` (`label()` supprimées), e-mail de confirmation ; tests adaptés |
| verificateur | haiku | Verdict OK |

**Échecs et reprises** : `dev-symfony` a vu le run complet de PHPUnit rester bloqué (sans CPU) et a dû lancer les dossiers séparément ; Docker Desktop était arrêté au début de la mission. `verificateur` n'a pas reproduit le blocage : run complet terminé normalement. Cause probable : processus PHP restants d'une run interrompue (remède : `docker compose restart php`, puis `doctrine:database:drop --env=test --force --if-exists`).

## Fichier(s) modifié(s)

- `translations/messages+intl-icu.fr.yaml` — créé
- `translations/validators.fr.yaml` — créé
- `translations/emails+intl-icu.fr.yaml` — créé
- `tests/Unit/Enum/EnumsTraduisiblesTest.php` — créé
- `tests/Unit/Enum/OrderStatusTest.php` — supprimé
- `src/Enum/InstrumentFamily.php` — modifié
- `src/Enum/OrderStatus.php` — modifié
- `src/Enum/ProductCondition.php` — modifié
- `src/Enum/ProductSort.php` — modifié
- `src/Service/Cart/CartView.php` — modifié
- `src/Service/CartService.php` — modifié
- `src/Service/Order/CheckoutService.php` — modifié
- `src/Service/Order/Exception/CartChangedException.php` — modifié
- `src/Service/Order/Exception/EmptyCartException.php` — modifié
- `src/Service/Order/OrderTransitions.php` — modifié
- `src/Service/Security/EmailAlreadyUsedException.php` — modifié
- `src/Service/Security/UserRegistration.php` — modifié
- `src/Controller/Admin/OrderCrudController.php` — modifié
- `src/Controller/Admin/ProductCrudController.php` — modifié
- `src/Controller/CheckoutController.php` — modifié
- `src/Controller/FakePaymentController.php` — modifié
- `src/Controller/RegistrationController.php` — modifié
- `src/Twig/Components/AddToCartButtonComponent.php` — modifié
- `src/EventSubscriber/OrderPaidSubscriber.php` — modifié
- `src/Dto/Catalog/CatalogQuery.php` — modifié
- `src/Dto/Checkout/CheckoutData.php` — modifié
- `src/Dto/RegistrationData.php` — modifié
- `src/Form/CheckoutType.php` — modifié
- `src/Form/RegistrationType.php` — modifié
- `templates/base.html.twig` — modifié
- `templates/account/index.html.twig` — modifié
- `templates/account/order_show.html.twig` — modifié
- `templates/account/orders.html.twig` — modifié
- `templates/cart/index.html.twig` — modifié
- `templates/catalog/_card.html.twig` — modifié
- `templates/catalog/index.html.twig` — modifié
- `templates/catalog/show.html.twig` — modifié
- `templates/checkout/index.html.twig` — modifié
- `templates/components/AddToCartButtonComponent.html.twig` — modifié
- `templates/components/CartCounterComponent.html.twig` — modifié
- `templates/components/CartLiveComponent.html.twig` — modifié
- `templates/emails/order_confirmation.html.twig` — modifié
- `templates/emails/order_confirmation.txt.twig` — modifié
- `templates/home/index.html.twig` — modifié
- `templates/order/_summary.html.twig` — modifié
- `templates/payment/fake_gateway.html.twig` — modifié
- `templates/security/login.html.twig` — modifié
- `templates/security/register.html.twig` — modifié
- `templates/security/register_too_many.html.twig` — modifié
- `tests/Integration/Order/CheckoutServiceTest.php` — modifié
- `tests/Unit/EventSubscriber/OrderPaidSubscriberTest.php` — modifié
- `tests/Unit/Service/CartServiceTest.php` — modifié
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-08_14-43_Etape-14-lot-2-textes-en-cles.md` — créé

## Résumé des changements

- **Catalogues français de référence** en YAML imbriqué, clés sémantiques anglaises `snake_case` : `messages+intl-icu` (interface, formulaires, flash, enums), `validators` (sans ICU), `emails+intl-icu` (objet et corps de l'e-mail de confirmation, versions HTML et texte).
- **Front** : 20 gabarits sur 25 convertis (les 5 restants sont ceux de l'administration) ; libellés de formulaires et contraintes de validation en clés ; flash du front en `TranslatableMessage`.
- **Exceptions métier** : `EmptyCartException` et `EmailAlreadyUsedException` exposent une constante `TRANSLATION_KEY` ; `CartChangedException::getProblems()` (clé + paramètres) remplace `getMessages()` ; les contrôleurs construisent les `TranslatableMessage`. `CartView::$messages` devient `list<TranslatableMessage>`. `AddToCartButtonComponent` traduit lui-même son message (propriété Live limitée à une chaîne).
- **Enums** `OrderStatus`, `ProductCondition`, `InstrumentFamily`, `ProductSort` : `TranslatableInterface` (clé `enum.<enum>.<valeur>`), `label()` supprimées ; usages EasyAdmin et `OrderTransitions` passés par le traducteur (locale `fr`).
- **E-mail** : objet traduit via `TranslatorInterface` (domaine `emails`) dans `OrderPaidSubscriber` ; phrase contenant du HTML rendue avec `|raw` après échappement du paramètre.
- Phrases contenant des liens (`cart.login_required.*`, `login.no_account`, `register.too_many.*`) découpées en fragments.
- **Laissé en français en dur, volontairement** : back-office (libellés, flash, gabarits `admin/*`, `bundles/EasyAdminBundle/flash_messages.html.twig`), contraintes des entités `User`, `Category`, `Product` et du DTO `StockAdjustmentData` (formulaires d'administration), `InsufficientStockException` et `OrderGuardSubscriber` (internes), `aria-label` multilingue du sélecteur de langue. Dates, pays et prix : lot 3.
- **Écarts connus** : apostrophes désormais échappées en `&#039;` dans le source HTML (rendu identique) ; ICU ajoute un séparateur de milliers dans `catalog.count` et `pagination.page_of` au-delà de 999 (sans effet avec le catalogue actuel).

## Raison

Lot 2 de l'étape 14 (ADR 0008 §5) : passer tous les textes du front par le traducteur **à rendu français identique**, avec les tests fonctionnels existants comme filet, avant d'ajouter l'anglais et le néerlandais (lot 3).

## Vérification

`verificateur` : **OK** — `lint:container` dev et test ; `lint:twig` (25) ; `lint:yaml config/ translations/` (35) ; `lint:translations` ; `debug:translation fr --only-missing --domain=messages` sans clé manquante ; PHPStan 0 erreur ; PHPUnit complet 461 tests, 1640 assertions (4 min 24 s).
Non vérifié à la main : rendu des pages et de l'e-mail dans un navigateur et dans Mailpit.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » mis à jour.

## Message de commit proposé

```
feat: extraire les textes français du front en clés de traduction (étape 14, lot 2)
```
