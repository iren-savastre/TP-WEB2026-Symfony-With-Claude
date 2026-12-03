# Étape 6 — Catalogue public

- **Date** : 2026-12-03 12:10
- **Branche** : feature/06-catalogue

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | Orchestration, relecture du correctif du filtre `price`, fiche, mise à jour de `.claude/MEMORY.md` et `PLAN.md` |
| dev-symfony | sonnet | Layout, accueil, liste filtrée/triée/paginée, fiche produit (UUID), filtre Twig `price`, requêtes dans le repository et le service ; lints et 21 tests OK |
| testeur | sonnet | 38 tests (unitaire prix, intégration repository, fonctionnels des pages) ; bug de formatage des prix ≥ 1 000 € trouvé et corrigé ; 56 tests OK |
| verificateur | haiku | Lints, routes, PHPUnit (56 tests, 265 assertions), contrôles HTTP et UTF-8, contrôles statiques : OK |

**Échecs et reprises** : aucun échec d'agent. Le bug du filtre `price` a été corrigé par `testeur` ; la session principale a relu le correctif.

## Fichier(s) modifié(s)

- `templates/base.html.twig` — modifié
- `assets/styles/app.css` — modifié
- `src/Controller/HomeController.php` — créé
- `src/Controller/CatalogController.php` — créé
- `src/Dto/Catalog/CatalogQuery.php` — créé
- `src/Dto/Catalog/CatalogPage.php` — créé
- `src/Enum/ProductSort.php` — créé
- `src/Service/Catalog/CatalogService.php` — créé
- `src/Repository/ProductRepository.php` — modifié
- `src/Twig/PriceExtension.php` — créé
- `templates/home/index.html.twig` — créé
- `templates/catalog/index.html.twig` — créé
- `templates/catalog/_card.html.twig` — créé
- `templates/catalog/show.html.twig` — créé
- `tests/Unit/Twig/PriceExtensionTest.php` — créé
- `tests/Integration/Repository/ProductRepositoryTest.php` — créé
- `tests/Functional/CatalogueTest.php` — créé
- `tests/Support/CatalogDonneesTrait.php` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- **Layout** : boutique « Maison Anche & Ivoire ».
  - `lang="fr"`, lien d'évitement, navigation avec `aria-current`, zone des messages flash, pied de page.
  - CSS maison responsive via AssetMapper, sans Node ni CDN.
  - Emplacements commentés pour la connexion et le panier.
- **Routes** :
  - `app_home` `/` : les 6 derniers produits actifs en stock.
  - `app_catalog` `/catalogue` : paramètres `?famille=clarinet|piano&categorie=<slug>&tri=nouveautes|prix-croissant|prix-decroissant&page=N`, 12 produits par page.
  - `app_product_show` `/catalogue/{id}` : route limitée aux UUID, produit chargé par `#[MapEntity]`.
- **Entrées** : DTO `readonly` `CatalogQuery` validé et lu par `#[MapQueryString]`. Un paramètre invalide, une page ≤ 0 ou hors plage renvoie une 404.
- **Couches** : les contrôleurs sont maigres. Les requêtes sont dans `ProductRepository::searchCatalog()` (avec Paginator) et `findLatestActive()`, et l'orchestration dans `CatalogService`.
- **Affichage** :
  - Seuls les produits `active` sont listés. Un produit inactif renvoie une 404 sur sa fiche.
  - Un produit en stock 0 est marqué « Épuisé ». Un produit sans image affiche « Pas de photo ».
  - Le bouton « Ajouter au panier » est un placeholder désactivé, en attendant l'étape 8.
- **Filtre `price`** : centimes `int` vers « 1 399,00 € », en arithmétique entière, avec une espace fine insécable entre les milliers et une espace insécable avant « € ».
- **Miniatures** : filtres Liip existants (`product_thumb` 300×300, `product_detail` 800×800).

## Bug corrigé

`PriceExtension::formatPrice()` appliquait `strrev()` à une chaîne qui contenait déjà le séparateur U+202F, codé sur 3 octets. Tout prix à partir de 1 000 € donnait donc de l'UTF-8 invalide. La correction inverse les groupes de chiffres séparément, puis les joint avec le séparateur. Des tests de non-régression couvrent ce cas : 199900 et 1234567 centimes, et la fiche produit à 12 345,67 €.

## Raison

Fournir le module « Catalogue » du cahier des charges : liste, détail et miniatures, avec des URL contenant l'UUID et des contrôleurs maigres.

## Vérification

`verificateur` : **OK**
- `lint:container`, `lint:twig` (5 fichiers) et `lint:yaml` passent. Les routes sont présentes.
- PHPUnit : 56 tests, 265 assertions.
- HTTP :
  - `/`, `/catalogue` et `?famille=piano` : 200 ;
  - `?famille=xx` et `/catalogue/abc` : 404 ;
  - fiche produit : 200 ;
  - HTML UTF-8 valide avec des prix ≥ 1 000 €.
- Contrôles statiques : `strict_types` présent partout, aucun `float`, aucune requête Doctrine dans les contrôleurs.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire », « Points ouverts ».

## Message de commit proposé

```
feat: catalogue public (accueil, liste filtrée/triée/paginée, fiche produit par UUID)

- layout Twig « Maison Anche & Ivoire », CSS AssetMapper
- DTO CatalogQuery (#[MapQueryString]), CatalogService, ProductRepository::searchCatalog()
- filtre Twig price (centimes int, sans float), correctif des milliers en UTF-8
- tests : unitaire prix, intégration repository, fonctionnels des pages (56 tests)
```
