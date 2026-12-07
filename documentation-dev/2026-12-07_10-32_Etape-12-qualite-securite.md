# Étape 12 — Qualité, sécurité et documentation

- **Date** : 2026-12-07 10:32
- **Branche** : feature/12-qualite-securite

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | Orchestration sur deux jours (04/12 dans WSL, 07/12 depuis une session Windows), relecture des correctifs M1 et du gabarit `order_items`, décisions soumises à l'utilisateur, fiche, mémoire, `PLAN.md` |
| redacteur-docs | haiku | 04/12 — `docs/devops/docker-setup.md`, `docs/architecture/overview.md`, corrections du README (déjà commités en `258f79e`) — OK |
| auditeur-securite | opus | 04/12 — audit complet (back-office compris) : 0 critique, 0 élevée, 2 moyennes (M1, M2), 6 faibles (F1 à F6) + info montants — OK |
| testeur | sonnet | 04/12 — interrompu (PC éteint), 7 fichiers de tests laissés non vérifiés |
| testeur | sonnet | 07/12 — relecture des 7 fichiers : complets, aucun doublon réel, suite complète OK (418 tests) ; commités par l'utilisateur en `d82c83d` |
| dev-symfony | sonnet | Correctifs M1, F1, F2, F3 et info montants + test `AdminRememberMeTest` — lints OK, tests Admin (48) et Security (49) OK |
| devops | sonnet | M2 : ports nginx, phpMyAdmin, Mailpit liés à `127.0.0.1` ; accès depuis Windows vérifié (8000, 8081, 8025 → 200) |
| testeur | sonnet | Non-régression F1, F2, F3 (+ relecture de la logique du test M1) — OK |
| dev-symfony | sonnet | Installation de PHPStan niveau 6 : 55 erreurs (> 20, arrêt et rapport), puis correction des 55 après décision de l'utilisateur — `[OK] No errors` |
| verificateur | haiku | Lints, `doctrine:schema:validate`, PHPStan, PHPUnit complet, `docker compose ps` — OK |

**Échecs et reprises** : `testeur` interrompu le 04/12 (PC éteint), relancé le 07/12. `dev-symfony` s'est arrêté volontairement au-delà de 20 erreurs PHPStan (consigne) et a repris après décision de l'utilisateur (option « tout corriger »). Les agents ont été lancés comme agents généraux avec la définition de `.claude/agents/<agent>.md` (session ouverte hors du dépôt), au niveau prévu par `.claude/models.md`.

## Fichier(s) modifié(s)

Hors fichiers déjà commités (`258f79e` docs, `d82c83d` tests du testeur interrompu) :

- `README.md` — modifié
- `compose.yaml` — modifié
- `composer.json` — modifié
- `composer.lock` — modifié
- `symfony.lock` — modifié
- `phpstan.dist.neon` — créé
- `config/packages/security.yaml` — modifié
- `docs/devops/docker-setup.md` — modifié
- `src/Controller/Admin/CategoryCrudController.php` — modifié
- `src/Controller/Admin/DashboardController.php` — modifié
- `src/Controller/Admin/OrderCrudController.php` — modifié
- `src/Controller/Admin/ProductCrudController.php` — modifié
- `src/Controller/Admin/UserCrudController.php` — modifié
- `src/Entity/Category.php` — modifié
- `src/Entity/Embeddable/ShippingAddress.php` — modifié
- `src/Entity/Product.php` — modifié
- `src/Factory/OrderFactory.php` — modifié
- `src/Form/Admin/StockAdjustmentType.php` — modifié
- `src/Form/CheckoutType.php` — modifié
- `src/Form/RegistrationType.php` — modifié
- `src/Repository/ProductRepository.php` — modifié
- `src/Service/Catalog/StockAdjuster.php` — modifié
- `src/Story/AppStory.php` — modifié
- `src/Twig/Components/CartLiveComponent.php` — modifié
- `src/Workflow/OrderStatusMarkingStore.php` — modifié
- `templates/admin/field/order_items.html.twig` — modifié
- `templates/bundles/EasyAdminBundle/flash_messages.html.twig` — créé
- `tests/Functional/Account/CommandesClientTest.php` — modifié
- `tests/Functional/Admin/AdminFlashEchappementTest.php` — créé
- `tests/Functional/Cart/ComposantsLiveLimitesTest.php` — modifié
- `tests/Functional/Cart/ComposantsLiveTest.php` — modifié
- `tests/Functional/Cart/PanierPageTest.php` — modifié
- `tests/Functional/Checkout/ValidationCommandeTest.php` — modifié
- `tests/Functional/Payment/PaiementFactifTest.php` — modifié
- `tests/Functional/Security/AdminRememberMeTest.php` — créé
- `tests/Functional/Security/ConnexionTest.php` — modifié
- `tests/Functional/Security/InscriptionTest.php` — modifié
- `tests/Integration/Admin/StockAdjusterTest.php` — modifié
- `tests/Integration/AppStoryTest.php` — modifié
- `tests/Integration/Order/OrderPaymentConcurrenceTest.php` — modifié
- `tests/Integration/Workflow/OrderProcessMatriceTest.php` — modifié
- `tests/Support/PanierSessionTrait.php` — modifié
- `tests/Unit/Entity/LimitesValidationTest.php` — créé
- `tests/Unit/Entity/OrderMontantsCentimesTest.php` — modifié
- `tests/Unit/Workflow/OrderGuardSubscriberTest.php` — modifié
- `tests/bootstrap.php` — modifié
- `documentation-dev/2026-12-07_10-32_Etape-12-qualite-securite.md` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- **Tests (couverture des parties critiques)** : panier, commande, paiement et stock sont couverts (relecture des priorités de `testeur.md`). Pas de mesure en pourcentage : ni pcov ni xdebug, et l'utilisateur a jugé la mesure inutile (le plan demande des tests sur les parties critiques, pas un taux).
- **M1** : `^/admin` exige `allow_if: "is_granted('ROLE_ADMIN') and is_granted('IS_AUTHENTICATED_FULLY')"` (une liste `roles: [A, B]` serait un OU logique) + `#[IsGranted('ROLE_ADMIN')]` sur `DashboardController`. Un cookie « Rester connecté » seul renvoie vers `/connexion`.
- **M2** : ports publiés liés à `127.0.0.1` (nginx, phpMyAdmin, Mailpit) ; la base ne publie aucun port.
- **F1** : surcharge du gabarit flash d'EasyAdmin sans `|raw` (le nom du produit, saisi, y était rendu brut).
- **F2** : `Assert\Image` du produit borné à 4000 × 4000 px.
- **F3** : `Product::STOCK_MAX = 1_000_000` (validation + refus dans `StockAdjuster::adjust()`), `Category::$position` ≤ 65 535.
- **Info montants** : `MoneyField` en `input: integer` ; détail des lignes de commande avec le filtre `price`.
- **PHPStan niveau 6** (extensions Symfony et Doctrine) sur `src/` et `tests/`, 0 erreur, sans baseline. `containerXmlPath` pointe vers le conteneur de **test** (nécessite `APP_ENV=test php bin/console cache:warmup`). 3 exceptions ciblées et commentées dans `phpstan.dist.neon` : `method.unused` sur `Order::changeStatus()` (appelé par le marking store, ADR 0004) ; `doctrine.associationType` / `doctrine.columnType` sur `Product::$category` / `$family` (nullables en PHP pour les formulaires, `NOT NULL` en base, garantis par `#[Assert\NotNull]`).
- Pas de PHP-CS-Fixer (décision du 04/12).

## Raison

Étape 12 de `PLAN.md` : qualité, sécurité et documentation avant la préproduction (étape 13). Correctifs d'audit acceptés par l'utilisateur le 04/12 ; PHPStan choisi par l'utilisateur, avec correction complète décidée le 07/12.

## Vérification

`verificateur` : **OK** — `lint:container` OK, `lint:twig` 25 fichiers OK, `lint:yaml` 32 fichiers OK, `doctrine:schema:validate` OK, PHPStan `No errors`, `bin/phpunit` : 431 tests, 1468 assertions, 0 échec, 0 erreur, 0 ignoré ; 6 services Docker up (worker compris) ; `declare(strict_types=1)` présent dans les 128 fichiers PHP de `src/` et `tests/`.

## Mémoire

`.claude/MEMORY.md` : Point de reprise (étape 12 terminée), À faire (étape 12 retirée), Décisions (couverture sans pourcentage, PHPStan corrigé à 0), Points ouverts (garde `pay` et lignes en double, `PHPMYADMIN_PORT` non persisté, conteneur de test pour PHPStan).

## Message de commit proposé

```
fix: correctifs de l'audit étape 12 (accès admin, ports Docker, flash échappés, bornes) et PHPStan niveau 6
```
