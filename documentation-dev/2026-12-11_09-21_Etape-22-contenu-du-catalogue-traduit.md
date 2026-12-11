# Étape 22 — Contenu du catalogue traduit (ADR 0013)

- **Date** : 2026-12-11 09:21
- **Branche** : feature/22-catalogue-traduit

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, choix soumis à l'utilisateur (option 3 : tout traduire), relecture du roumain par l'utilisateur, corrections siringă et kugikly, notes d'amendement des ADR 0003, 0008 et 0010, correctif B1 de l'audit, rédaction de la fiche |
| architecte | opus | ADR 0013 (colonne JSON `translations`, repli sur le français, snapshot dans la langue de la commande) ; accepté par l'utilisateur |
| redacteur (textes) | opus | `src/DataFixtures/catalogue_traductions.yaml` : 27 produits et 5 catégories en en, nl, ro |
| dev-symfony + migrations | opus (surclassé) | lot 1 : `ContentTranslations`, `getNameIn()` / `getDescriptionIn()`, migration `Version20261210145732` ; lot 2 : front, panier, checkout, crédits, `OrderItem::snapshot()` ; lecture du YAML par `AppStory` ; doc |
| admin-crud | opus (surclassé) | lot 3 : onglet « Traductions », colonne d'état, détail, colonne « Langue » des commandes (`ContentTranslationsField`, `ContentTranslationsType`) |
| testeur | opus (surclassé) | lot 5 : 6 fichiers de tests créés, 2 étendus ; 935 tests OK |
| auditeur-securite | opus | lot 6 : aucun constat critique, haut ou moyen ; B1 (lecture d'une valeur non textuelle en base → TypeError) **corrigé** ; B2 (caractères invisibles acceptés dans les noms) **accepté** par l'utilisateur |
| verificateur | opus (surclassé, haiku prévu) | lot 7 : **OK** (935 tests, PHPStan, lints, migration aller-retour, 13 pages contrôlées dans les 4 langues) |

**Échecs et reprises** : `verificateur` coupé une fois côté client (mémoire du poste basse) pendant PHPUnit ; la suite a continué dans le conteneur et il a rendu un compte rendu complet ensuite. L'agent du code a d'abord abîmé la clé `'product.description'|trans` de la fiche produit par un remplacement automatique ; corrigé et couvert par un test.

## Fichier(s) modifié(s)

- `CLAUDE.md` — modifié
- `README.md` — modifié
- `docs/architecture/database-schema.md` — modifié
- `docs/architecture/decisions/0003-snapshot-de-commande-et-immutabilite.md` — modifié
- `docs/architecture/decisions/0008-traduction-de-l-interface-et-langue-en-prefixe-d-url.md` — modifié
- `docs/architecture/decisions/0010-langue-roumaine-et-livraison-en-roumanie.md` — modifié
- `docs/architecture/overview.md` — modifié
- `docs/devops/vps-preprod.md` — modifié
- `src/Controller/Admin/CategoryCrudController.php` — modifié
- `src/Controller/Admin/OrderCrudController.php` — modifié
- `src/Controller/Admin/ProductCrudController.php` — modifié
- `src/Controller/PhotoCreditsController.php` — modifié
- `src/Entity/Category.php` — modifié
- `src/Entity/OrderItem.php` — modifié
- `src/Entity/Product.php` — modifié
- `src/Factory/CategoryFactory.php` — modifié
- `src/Factory/ProductFactory.php` — modifié
- `src/Repository/ProductRepository.php` — modifié
- `src/Service/CartService.php` — modifié
- `src/Service/Order/CheckoutService.php` — modifié
- `src/Story/AppStory.php` — modifié
- `templates/catalog/_card.html.twig` — modifié
- `templates/catalog/index.html.twig` — modifié
- `templates/catalog/show.html.twig` — modifié
- `templates/checkout/index.html.twig` — modifié
- `templates/components/CartLiveComponent.html.twig` — modifié
- `templates/credits/_entry.html.twig` — modifié
- `tests/Integration/Order/EmailConfirmationLangueTest.php` — modifié
- `tests/Unit/Entity/OrderItemTest.php` — modifié
- `docs/architecture/decisions/0013-traduction-du-contenu-du-catalogue.md` — créé
- `migrations/Version20261210145732.php` — créé
- `src/Admin/Field/ContentTranslationsField.php` — créé
- `src/DataFixtures/catalogue_traductions.yaml` — créé
- `src/Entity/ContentTranslations.php` — créé
- `src/Form/Admin/ContentTranslationsType.php` — créé
- `templates/admin/field/translations.html.twig` — créé
- `templates/admin/field/translations_status.html.twig` — créé
- `tests/Functional/Admin/AdminTraductionsCatalogueTest.php` — créé
- `tests/Functional/Traductions/CatalogueTraduitTest.php` — créé
- `tests/Unit/DataFixtures/TraductionsCatalogueDemoTest.php` — créé
- `tests/Unit/Entity/TraductionsContenuTest.php` — créé
- `tests/Unit/Entity/TraductionsValidationTest.php` — créé
- `tests/Unit/Traductions/GabaritsFrontContenuTraduitTest.php` — créé
- `documentation-dev/2026-12-11_09-21_Etape-22-contenu-du-catalogue-traduit.md` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Colonne JSON `translations` sur `product` et `category` (en, nl, ro ; le français reste dans les colonnes existantes), repli champ par champ sur le français.
- Site : catalogue, fiche, « Dernières arrivées », panier, récapitulatif de commande et crédits photos dans la langue de la page. Le filtre `?categorie=` garde le slug français ; les marques ne sont pas traduites.
- Commandes : `OrderItem::productName` copié dans la langue de la commande (e-mails compris).
- Back-office : onglets « Français (référence) » / « Traductions », colonne « Traductions » (« Complètes » ou « Manquantes : … »), colonne « Langue » des commandes.
- Données de démo : 27 produits et 5 catégories traduits (`catalogue_traductions.yaml`, lu par `AppStory`). Roumain relu par l'utilisateur ; **en et nl non relus par l'utilisateur**.
- Correctif B1 de l'audit : une traduction non textuelle écrite directement en base retombe sur le français au lieu de provoquer une erreur 500 (test ajouté dans `TraductionsContenuTest`).
- Notes d'amendement datées dans les ADR 0003, 0008 et 0010 ; README : section « Au-delà du cahier des charges ».

## Raison

Choix de l'utilisateur (option 3, 2026-12-10) : sous `/nl` ou `/ro`, les noms de produits et de catégories restaient en français et le site paraissait mélangé.

## Vérification

`verificateur` : **OK** (935 tests, 13985 assertions ; PHPStan sans erreur ; `lint:container`, `lint:twig`, `lint:yaml`, `lint:translations` ; aucune traduction manquante ; migration prev/migrate et diff vide ; `asset-map:compile` prod ; worker redémarré). Après le correctif B1 : tests unitaires des entités et `CatalogueTraduitTest` OK (85 tests), PHPStan sans erreur.

## Mémoire

`.claude/MEMORY.md` : point de reprise, décisions (règle « interface seule » marquée caduque ; audit B1/B2 ; **gel du code après l'étape 22**), points ouverts (B2).

## Message de commit proposé

```
feat: contenu du catalogue traduit en en, nl et ro (ADR 0013)
```
