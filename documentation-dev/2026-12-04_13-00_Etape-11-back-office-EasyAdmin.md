# Étape 11 — Back-office EasyAdmin

- **Date** : 2026-12-04 13:00
- **Branche** : feature/11-back-office

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | Orchestration (découpage CRUD simples / logique métier), rédaction de la fiche, mise à jour de `MEMORY.md` et `PLAN.md` |
| admin-crud | haiku | Dashboard `/admin`, CRUD produits (upload Vich, stock saisissable seulement à la création), catégories, utilisateurs (sans création, suppression ni mot de passe) ; réactivation des 2 tests `/admin` de `AccesTest` — OK |
| dev-symfony | sonnet | Commandes en lecture seule avec transitions ship / cancel / refund via le workflow (verrou, CSRF), ajustement relatif du stock sous verrou, 20 tests — OK (360 tests) |
| verificateur | haiku | Cache, lints (container, Twig, YAML), PHPUnit complet, contrôles `strict_types` / `float` / `setStatus` — OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `src/Controller/Admin/DashboardController.php` — créé
- `src/Controller/Admin/ProductCrudController.php` — créé
- `src/Controller/Admin/CategoryCrudController.php` — créé
- `src/Controller/Admin/UserCrudController.php` — créé
- `src/Controller/Admin/OrderCrudController.php` — créé
- `src/Service/Order/AdminOrderTransitions.php` — créé
- `src/Service/Catalog/StockAdjuster.php` — créé
- `src/Service/Catalog/Exception/StockAdjustmentException.php` — créé
- `src/Dto/Admin/StockAdjustmentData.php` — créé
- `src/Form/Admin/StockAdjustmentType.php` — créé
- `templates/admin/dashboard.html.twig` — créé
- `templates/admin/product/ajuster_stock.html.twig` — créé
- `templates/admin/field/order_items.html.twig` — créé
- `templates/admin/field/shipping_address.html.twig` — créé
- `tests/Functional/Security/AccesTest.php` — modifié
- `tests/Functional/Admin/AdminCommandesTest.php` — créé
- `tests/Functional/Admin/AdminStockTest.php` — créé
- `tests/Integration/Admin/StockAdjusterTest.php` — créé
- `PLAN.md` — modifié (étape 11 cochée)
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- **Dashboard** `/admin` (ROLE_ADMIN) : compteurs produits, catégories, utilisateurs ; menu Catalogue / Clients / Ventes / Retour au site (EasyAdmin 5 : `MenuItem::linkTo()`, pas de `linkToCrud()`).
- **Produits** : prix en `MoneyField` stocké en centimes, image via `VichImageType`, filtres famille / catégorie / état / actif. Stock saisissable uniquement à la création ; ensuite, action « Ajuster le stock » (delta signé, ±1000, ≠ 0) appliquée par `StockAdjuster` sous `SELECT … FOR UPDATE`, refus d'un stock négatif.
- **Catégories** : CRUD simple. **Utilisateurs** : pas de création ni de suppression, pas de mot de passe ; édition prénom, nom, rôles.
- **Commandes** : lecture seule (NEW / EDIT / DELETE / BATCH_DELETE désactivés), statut en français, total en euros, lignes snapshot et adresse via des templates de champ dédiés. Actions `expedier`, `annuler`, `rembourser` affichées seulement si `OrderTransitions::can()` l'autorise, en POST avec jeton CSRF, exécutées par `AdminOrderTransitions` (verrou de la commande, `pay` / `checkout` refusés).
- Tests `/admin` de `AccesTest` réactivés ; 20 tests ajoutés.

## Raison

Étape 11 de `PLAN.md`. Le statut des commandes reste piloté uniquement par le workflow `order_process` (ADR 0004 / 0005). L'ajustement relatif du stock règle le point ouvert de l'étape 10 : une édition absolue pendant un paiement aurait écrasé le décrément (ADR 0006).

## Vérification

`verificateur` : **OK** — `lint:container`, `lint:twig` (24 fichiers), `lint:yaml` (32 fichiers) OK ; `bin/phpunit` : 360 tests, 1368 assertions, 0 échec, 0 ignoré (340 tests / 2 ignorés avant l'étape).

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise, À faire (étape 11 retirée), Points ouverts (stock back-office résolu, limites EasyAdmin ajoutées, tests `/admin` retirés).

## Message de commit proposé

```
feat: back-office EasyAdmin (dashboard, CRUD produits/catégories/utilisateurs, commandes en lecture seule avec transitions, ajustement relatif du stock)
```
