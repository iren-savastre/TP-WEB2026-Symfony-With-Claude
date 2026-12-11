# 0013 — Traduction du contenu du catalogue (produits et catégories) en en, nl, ro

- **Statut :** **Accepté le 2026-12-10** (proposé le 2026-12-10). Mis en œuvre à l'**étape 22** (branche `feature/22-catalogue-traduit`). Les points du § 12 ont été tranchés par l'utilisateur (voir « Choix de l'utilisateur »).
- **Date :** 2026-12-10
- **Auteur :** agent `architecte`
- **Amende :** ADR 0008 (§ Contexte, point 2 : « seule l'interface est traduite… aucun changement du modèle produit ») et ADR 0010 (règle « interface seule » maintenue à l'étape 16) ; ADR 0003 (langue du nom copié dans `OrderItem`,). ADR 0011 et 0012 inchangés.

## 1. Contexte

Le 2026-12-10, l'utilisateur a décidé de traduire aussi le **contenu** du catalogue, et pas seulement l'interface : **27 produits (nom et description) et 5 catégories (nom)**, en anglais, néerlandais et roumain. Le français reste la langue de référence. Le rendu du TP a lieu le 14 décembre : la solution doit être simple, sûre, livrable en une journée et ne laisser aucune dette cachée.

Existant (vérifié dans le dépôt le 2026-12-10, branche `feature/21-credits-et-pages-erreur`, et dans le conteneur `php`) :

- `Product` (UUIDv7 en `BINARY(16)`) : `name VARCHAR(150)` (`NotBlank`, `Length(2, 150)`), `slug` calculé depuis le nom par `setName()` (sert seulement à indexer les produits dans `AppStory` ; les URL publiques utilisent l'UUID : `/{_locale}/catalogue/{id}`), `description TEXT` (`NotBlank`), `brand` (marque). `__toString()` renvoie le nom.
- `Category` (`int` auto) : `name VARCHAR(100) UNIQUE` (`UniqueEntity`), `slug VARCHAR(120) UNIQUE` calculé depuis le nom, `position`. Le filtre du catalogue est `?categorie=<slug>` (`CatalogQuery`, regex `^[a-z0-9-]+$`), sur un slug français.
- Lectures : `ProductRepository::searchCatalog()` (catégorie déjà chargée par jointure, `Paginator`), `findLatestActive()` (« Dernières arrivées », sans jointure de catégorie), `findByUuids()` (panier, Live Components sous `/{_locale}/_components`), `CatalogService::categories()` (liste triée par `position`, `name`). **Aucune recherche ni aucun tri par nom** sur le front (tris : prix, nouveautés). EasyAdmin cherche sur `name`, `brand`, `slug`.
- Le nom du produit apparaît aussi dans des messages construits en PHP : `CartService::buildView()` (`TranslatableMessage` avec `name`), `CheckoutService::placeOrder()` (problèmes de panier, avec `name` ; la méthode reçoit déjà `AppLocale $locale`).
- `OrderItem::snapshot(Order, Product, int)` copie `$product->getName()` dans `product_name VARCHAR(150)` (ADR 0003). Les e-mails (ADR 0011) et l'historique client lisent ce snapshot, via `OrderEmailView` (scalaires seulement). `Order::getLocale()` est fixée au constructeur (ADR 0008 §7).
- Page « Crédits photos » (étape 21, en cours) : `config/photo_credits.yaml` porte pour chaque photo le nom **français** du produit (`product`), lu par `PhotoCreditCatalog` ; `CreditsPhotosTest` vérifie la concordance avec `AppStory`.
- `AppStory::catalogue()` : tableau PHP inline (catégorie, famille, nom, marque, année, état, prix, stock, image, description) ; les commandes de démo désignent les produits par leur **slug français**.
- Versions : PHP 8.5.13, Symfony 7.4.24, Doctrine ORM 3.8.0, DBAL 4.6.0, Migrations 3.10.0, EasyAdmin 5.10.4, Foundry 2.17.1, PHPStan 2.4.0 (niveau 6), MariaDB 11.4.14.
- **JSON déjà utilisé** : `user.roles JSON NOT NULL` ; `doctrine:schema:validate` est vert (« in sync ») sur MariaDB 11.4 / DBAL 4.6. Le type JSON ne crée donc pas de différence de schéma parasite dans ce projet.
- Échappement : Twig échappe tout (`product.description|nl2br` échappe avant d'insérer les `<br>`) ; le gabarit de flash EasyAdmin a été surchargé pour échapper le nom de produit (XSS stockée corrigée à l'étape 11). Aucun `|raw` sur du contenu catalogue.

## 2. Décision — résumé

1. **Stockage** : le français reste dans les colonnes actuelles (`name`, `description`) ; les traductions en, nl, ro vont dans **une colonne JSON `translations`** sur `product` et sur `category`. Aucune nouvelle entité, aucune extension tierce, aucune jointure.
2. **Repli** : **champ par champ** sur le français si la traduction manque ; jamais d'erreur, jamais de champ vide. Le back-office signale les traductions manquantes.
3. **Lecture** : méthodes d'entité `getNameIn($locale)` / `getDescriptionIn($locale)` ; dans Twig `product.nameIn(app.locale)`. Pas de N+1 par construction (la colonne vient avec la ligne).
4. **Back-office** : onglet « Traductions » dans les formulaires produit et catégorie (un bloc par langue), français obligatoire (inchangé), autres langues facultatives ; colonne d'état « Traductions » dans la liste.
5. **Commandes** : le snapshot `OrderItem::productName` copie le nom **dans la langue de la commande** (recommandé, à confirmer).
6. **URL** : inchangées (UUID pour les fiches, slug français pour `?categorie=`).
7. **Fixtures** : textes en, nl, ro dans un fichier de données YAML lu par `AppStory`, rédigés par un agent, roumain relu par l'utilisateur ; marques non traduites.
8. **Migration** : ajout de deux colonnes, sans copie de données ; `down()` les supprime.

## 3. Stockage

### 3.1 Décision : colonne JSON `translations`

`Product` :

```php
/**
 * Traductions du contenu (ADR 0013) : en, nl, ro. Le français reste dans « name » / « description ».
 *
 * @var array<string, array{name?: string, description?: string}>
 */
#[ORM\Column(type: Types::JSON)]
#[Assert\All([new Assert\Collection(
    fields: [
        'name' => new Assert\Optional([new Assert\Length(min: 2, max: 150)]),
        'description' => new Assert\Optional([new Assert\Length(max: 10000)]),
    ],
    allowExtraFields: false,
)])]
private array $translations = [];
```

`Category` : même colonne, champ `name` seulement (`Length(max: 100)`).

Forme stockée (exemple) : `{"en": {"name": "Romanian concert nai…", "description": "…"}, "ro": {"name": "…"}}`.

Méthodes (dans les deux entités, `description` pour `Product` seulement) :

- `getNameIn(AppLocale|string $locale): string` et `getDescriptionIn(AppLocale|string $locale): string` : traduction si elle existe et n'est pas vide, sinon le français. Une chaîne inconnue (`'de'`) ou `fr` renvoie le français. Le paramètre accepte `string` pour être appelé depuis Twig avec `app.locale`. Nommage choisi pour que Twig résolve `product.nameIn(…)` (préfixe `get`).
- `getTranslations(): array` / `setTranslations(array $translations): static` : le setter **normalise** — garde seulement les clés `AppLocale` autres que `fr`, seulement les champs connus, `trim()`, retire les champs vides puis les langues vides, et range les langues dans l'ordre de `AppLocale::cases()` (JSON stable, pas d'`UPDATE` parasite). `fr` n'est **jamais** stocké dans `translations` : une seule source du français.
- `getMissingTranslations(): list<AppLocale>` : langues (hors `fr`) dont le nom manque, ou la description pour un produit ; sert au back-office (§ 4 et § 5).
- `getName()`, `getDescription()`, `setName()`, le slug, `__toString()` et `UniqueEntity(name)` sur `Category` restent **français et inchangés** : back-office, recherche EasyAdmin, slug, `AppStory` et tests existants continuent de fonctionner.

Pourquoi un `Assert\Length(max: 150)` sur le nom traduit : il est copié dans `order_item.product_name VARCHAR(150)` (§ 6) ; un nom plus long ferait échouer l'insertion de la commande.

### 3.2 Pourquoi JSON plutôt que des entités de traduction

| Critère | JSON `translations` | Entités `ProductTranslation` / `CategoryTranslation` |
|---|---|---|
| Schéma | 2 colonnes ajoutées | 2 tables, clés étrangères (dont `BINARY(16)` vers `product`), index unique `(xxx_id, locale)` |
| Lecture sans N+1 | automatique : la colonne vient avec la ligne, dans **toutes** les requêtes existantes | il faut ajouter une jointure à chaque requête (`searchCatalog`, `findLatestActive`, `findByUuids`, `#[MapEntity]` de la fiche, catégories, crédits) ; une requête oubliée = N+1 silencieux ; filtrer la collection jointe par `WITH t.locale = :l` donne des collections partiellement hydratées (piège Doctrine connu) |
| Formulaire EasyAdmin | un `FormType` composé sur un tableau (le composant Form sait écrire `[en][name]` nativement), sans `DataMapper` | `CollectionField` (ajout/suppression manuels, choix de la langue, unicité à valider) ou `DataMapper` maison |
| Contraintes en base | aucune (validation en PHP et normalisation dans le setter) | clé étrangère, unicité par langue |
| Recherche / tri par nom traduit | `JSON_VALUE(translations, '$.en.name')` (non indexé) | jointure indexable |
| Ajouter une langue | aucune migration (une valeur de `AppLocale`) | aucune migration |

Le catalogue compte 27 produits, sans recherche ni tri par nom : l'avantage des entités (index, contraintes relationnelles) ne sert pas, alors que leur coût (jointures partout, formulaire de collection) est exactement ce qui fait déraper une livraison en un jour. Le JSON est déjà employé et validé par `doctrine:schema:validate` (`user.roles`).

### 3.3 Alternatives écartées

- **Gedmo Translatable** (`gedmo/doctrine-extensions` v3.22.2 : ORM `^2.20 || ^3.3`, conflit déclaré sous 3.3 ; compatible sur le papier avec ORM 3.8, plus `stof/doctrine-extensions-bundle` à ajouter et vérifier pour Symfony 7.4) : stocke par défaut dans une table générique `ext_translations` (`foreign_key` en chaîne) mal adaptée à un UUID `BINARY(16)` (il faudrait une entité de traduction personnelle) ; sans le `TranslationWalker` posé en indice sur chaque requête DQL (et le `Paginator`), traduit entité par entité au chargement (N+1) ; surtout, `getName()` change de sens selon la locale courante : ambigu pour le back-office (français), le slug et le snapshot. Dépendance et configuration nouvelles quatre jours avant le rendu.
- **KnpLabs DoctrineBehaviors Translatable** (`knplabs/doctrine-behaviors` v3.1.0 : ORM `^2.12 | ^3.0`, Symfony `^6.4 | ^7.3`) : entités de traduction + traits, accès par méthodes magiques (`__call` vers `translate()`) mal vus de PHPStan niveau 6 et de l'autocomplétion ; relation `translatable` historiquement pensée pour un identifiant entier (une branche du dépôt porte encore sur la colonne référencée codée en dur) ; peu de versions dans la branche 3.x. Même coût de jointures que les entités maison, plus une dépendance.
- **Entités de traduction maison** : voir § 3.2 ; bonne solution à plus grande échelle (milliers de produits, recherche par nom traduit), à reconsidérer si le catalogue devient réel.
- **Colonnes par langue** (`name_en`, `name_nl`, `name_ro`, `description_en`…) : 9 colonnes, une migration et du code à chaque langue ajoutée, champs EasyAdmin répétés ; rigide.
- **Catalogues Symfony** (`translations/catalogue.en.yaml`, clés `product.<uuid>.name`) : le contenu ne serait plus éditable dans le back-office et dépendrait des UUID de la base ; mélange interface et données.
- **Colonnes JSON séparées par champ** (`name_translations`, `description_translations`) : deux colonnes au lieu d'une pour `Product`, sans bénéfice ; un objet par langue regroupe ce que l'admin saisit ensemble.

## 4. Repli sur le français

- **Front** : repli **par champ** et **silencieux** (pas de mention « non traduit » sur le site) : un nom traduit sans description traduite affiche la description française. C'est le même principe que `translator.fallbacks: [fr]` pour l'interface (ADR 0008 §1). Le `<html lang>` de la page reste celui de la requête ; un attribut `lang="fr"` sur le texte affiché en repli serait plus juste pour les lecteurs d'écran, mais n'est **pas** retenu pour le 14 décembre (les 27 produits de démo seront entièrement traduits ; amélioration notée).
- **Back-office** : colonne « Traductions » dans la liste des produits et des catégories : « Complètes » ou « Manquantes : nl, ro » (`getMissingTranslations()`, gabarit de champ `admin/field/translations_status.html.twig`). Aide sous l'onglet : « Facultatif. Un champ vide s'affiche en français sur le site. »

## 5. Lecture (front)

Règle : sur le front, **plus aucun `product.name`, `product.description` ni `category.name`** dans les gabarits ; on écrit `product.nameIn(app.locale)`, `product.descriptionIn(app.locale)`, `category.nameIn(app.locale)`. Dans les Live Components, `app.locale` vaut la langue du préfixe `/{_locale}/_components` (ADR 0008 §2) : le re-rendu du panier reste dans la bonne langue.

| Endroit | Changement |
|---|---|
| `catalog/_card.html.twig` | nom (titre, `alt`, `aria-label`), catégorie en repli de la marque |
| `catalog/show.html.twig` | `title`, fil d'Ariane, `h1`, `alt`, `aria-label`, catégorie, description (`|nl2br` conservé) |
| `catalog/index.html.twig` | libellé des `<option>` de catégorie (la **valeur** reste le slug français) |
| `components/CartLiveComponent.html.twig` | nom et `aria-label` |
| `checkout/index.html.twig` | `line.product.name` |
| `home/index.html.twig` (« Dernières arrivées ») | via `_card` |
| `credits/_entry.html.twig` | voir ci-dessous |
| Gabarits de commande, compte, e-mails, `admin/field/order_items` | **aucun** : ils lisent le snapshot (§ 6) |
| `CartService::buildView()` | `name` = `$product->getNameIn($locale)`, locale tirée de la requête (`RequestStack`, déjà injecté), `fr` hors requête |
| `CheckoutService::placeOrder()` | `name` = `$product->getNameIn($locale)` (paramètre `$locale` déjà présent) |
| Back-office (`ProductCrudController`, flash d'ajustement de stock, `OrderGuardSubscriber`) | inchangé : français |

**N+1** : aucune requête nouvelle, puisque les traductions sont dans la ligne `product` / `category`. Les requêtes qui n'ont pas de jointure de catégorie (`findLatestActive()`) peuvent charger la catégorie à la demande quand la marque est vide (comportement existant) : ajouter `->addSelect('c')->innerJoin('p.category', 'c')` dans `findLatestActive()` (coût nul, supprime ce risque). Rien à faire pour `searchCatalog()` (déjà joint).

**Recherche et tri par nom** : il n'en existe pas sur le front ; aucun travail. Si un tri alphabétique apparaît un jour : `COALESCE(JSON_VALUE(p.translations, '$.<locale>.name'), p.name)` par une fonction DQL, ou passage aux entités de traduction (§ 3.3).

**Page « Crédits photos »** (étape 21) : elle crédite les photos de démo, décrites par `config/photo_credits.yaml` avec le nom français. Recommandation : afficher le nom dans la langue de la page en le lisant en base par nom de fichier — `ProductRepository::findByImageFilenames(list<string>): array<string, Product>` (une requête `WHERE image_filename IN (…)`), puis `nameIn(app.locale)` ; si aucun produit ne porte ce fichier (produit renommé, image remplacée dans le back-office, base vide), repli sur le nom français du YAML. `photo_credits.yaml`, `PhotoCreditCatalog` et `CreditsPhotosTest` ne changent pas (le nom français y reste l'identifiant lisible). Alternative : laisser les noms en français sur cette page (zéro code) — § 12.

## 6. Commandes : langue du nom copié dans `OrderItem`

**Recommandation : copier le nom dans la langue de la commande.** `OrderItem::snapshot()` utilise `$product->getNameIn($order->getLocale())` (la commande est déjà passée en paramètre ; signature inchangée ; repli sur le français si la traduction manque).

Pourquoi :

- l'instantané (ADR 0003) fige **ce que le client a acheté et vu** : un client qui commande sur `/ro` a lu le nom roumain ;
- les e-mails (ADR 0011) partent déjà dans la langue de la commande et lisent `productName` : ils deviennent entièrement cohérents **sans aucun changement** (`OrderEmailView` reste scalaire, la règle « aucune entité dans le contexte » est respectée) ;
- l'historique client (`mon-compte/commandes`) affiche chaque commande dans la langue où elle a été passée, comme ses e-mails : c'est une archive, pas une page traduite à la volée ;
- aucune migration sur `order_item`, aucun nouveau champ.

Conséquences :

- **Back-office** : une commande passée en `ro` affiche des noms roumains. Le lien `OrderItem::product` (s'il existe encore) permet de retrouver la fiche française ; ajouter la colonne « Langue » (`Order::locale`) à la liste et au détail des commandes dans EasyAdmin (petit ajout, `admin-crud`) pour que l'admin sache pourquoi.
- Commandes **déjà en base** : inchangées (noms français, ce qui était exact au moment de l'achat). Les commandes de démo `nl`, `en`, `ro` d'`AppStory` auront des noms traduits après rechargement des fixtures (les traductions sont posées avant `createOrders()`).
- ADR 0003 : seule la langue de la copie change ; immuabilité, `readOnly`, fabrique et lien produit inchangés. Note d'amendement à ajouter.

Alternatives écartées :

- **Nom français seulement** (état actuel) : simple pour l'admin, mais l'e-mail roumain et l'historique roumain listeraient des produits en français, alors que le client les a achetés sous leur nom roumain ; incohérent avec le choix de traduire le contenu.
- **Deux colonnes** (`product_name` en français pour l'admin + `product_name_localized`) : migration de `order_item`, deux sources à choisir dans chaque gabarit ; gain faible (l'admin dispose du lien produit et de la langue).
- **Traduire à l'affichage depuis le produit vivant** : casse le principe du snapshot (produit renommé ou supprimé → historique faux ou vide).

## 7. Slugs et URL

- **Fiches produit** : `/{_locale}/catalogue/{uuid}` — inchangé. Le slug du produit reste calculé sur le nom **français** et ne sert qu'aux fixtures.
- **Catégories** : le filtre reste `?categorie=<slug français>` (ex. `?categorie=nais-roumains` sur `/ro/catalogue`) ; seul le **libellé** de l'option est traduit. Conforme à ADR 0008 §5 (« les URL et leurs paramètres ne sont pas traduits ») et ADR 0009 §4 (valeurs d'URL non découplées). Le slug n'est pas recalculé depuis une traduction. Les liens existants, les tests d'URL et `hreflang` (même URL, préfixe changé) restent valides.
- Pas de slug par langue : il imposerait un résolveur par langue, des redirections entre slugs dans le sélecteur de langue, et ne sert à rien pour 5 catégories.

## 8. Back-office EasyAdmin

- Nouveau `App\Form\Admin\ContentTranslationsType` (compound, données = tableau) : option `fields` (`['name', 'description']` pour un produit, `['name']` pour une catégorie) ; un sous-formulaire par `AppLocale` **sauf `Fr`**, libellé `AppLocale::nativeName()` (« English », « Nederlands », « Română ») ; `name` en `TextType` (`required: false`, `Length` 2–150 ou ≤ 100), `description` en `TextareaType` (`required: false`, 6 lignes). Le composant Form écrit dans `[en][name]` sans `DataMapper` (parent sans `data_class`) ; `Product::setTranslations()` normalise.
- `ProductCrudController::configureFields()` : `FormField::addTab('Français (référence)')` devant les champs actuels (nom et description restent obligatoires : `NotBlank` inchangés), puis `FormField::addTab('Traductions')` et `Field::new('translations', false)->setFormType(ContentTranslationsType::class)->setFormTypeOption('fields', ['name', 'description'])->onlyOnForms()` avec l'aide du § 4. Page détail : traductions affichées (gabarit de champ), liste : colonne d'état (§ 4).
- `CategoryCrudController` : même chose avec `['name']`.
- Libellés du back-office en français (ADR 0008 : `/admin` en français) ; aucune clé de traduction nouvelle côté admin.
- Validation : les contraintes de l'entité (§ 3.1) s'appliquent à la soumission EasyAdmin ; les erreurs s'affichent sous le champ fautif.
- Recherche EasyAdmin : inchangée (nom français, marque, slug).

Alternatives écartées : un onglet par langue (il faudrait trois champs EasyAdmin distincts sur une même propriété, donc des propriétés virtuelles sur l'entité) ; `CollectionField` d'entrées libres (choix de langue manuel, doublons possibles) ; `a2lix/translation-form-bundle` (dépendance de plus, pensée pour Gedmo/Knp).

## 9. Fixtures

- **Fichier de données** `src/DataFixtures/catalogue_traductions.yaml`, lu par `AppStory` (`Yaml::parseFile`) après la création de chaque catégorie et de chaque produit (`setTranslations()`), **avant** `createOrders()` :

  ```yaml
  # Traductions du catalogue de démo (ADR 0013). Le français est dans AppStory ; clés = slugs français.
  categories:
      nais-roumains: { en: 'Romanian nais', nl: '…', ro: '…' }
  products:
      nai-de-concert-22-tubes-en-bambou-verni:
          en: { name: '…', description: '…' }
          nl: { name: '…', description: '…' }
          ro: { name: '…', description: '…' }
  ```

  Clés = **slugs français**, déjà utilisés par `createOrders()` : stables, lisibles, sans dupliquer le nom. Le français reste dans `AppStory::catalogue()` (pas de grand déplacement de code quatre jours avant le rendu ; `CreditsPhotosTest` lit les noms d'`AppStory`).
- Volume : 27 × 2 × 3 = **162 textes produits** + 5 × 3 = **15 noms de catégories**.
- **Rédaction** : par l'agent `dev-symfony` (lot 4), à partir des textes français ; règles : noms propres d'instruments conservés (nai, bucium, tulnic, trâmbiță, siku, antara, zampoña, rondador, kougikly) avec leurs pluriels usuels dans chaque langue (ro : *naiuri*, *buciume*, *tulnice*, *trâmbițe*, cohérents avec les libellés de famille de l'ADR 0009 : « Naiuri / Buciume ») ; mesures adaptées à la langue (en `2.4 m`, nl et ro `2,4 m`) ; vouvoiement en roumain inutile ici (textes descriptifs) ; **diacritiques roumains à virgule** (`ș`, `ț`), cédilles interdites (ADR 0010 §2.7) ; aucun HTML ; noms ≤ 150 caractères.
- **Marques non traduites** : ce sont des noms propres d'ateliers fictifs (« Atelier Doina », « Taller Viento del Lago »…). Cas particulier : « Facteur anonyme » est une expression française affichée comme marque sur 8 pièces de collection — voir § 12, point 4.
- **Relecture** : l'utilisateur relit les 59 textes **roumains** (5 catégories, 27 noms, 27 descriptions) (comme aux étapes 16 à 20) ; l'anglais et le néerlandais ne sont pas relus par lui (à dire dans la fiche).
- Propositions de noms de catégories (roumain à relire) :

  | fr | en | nl | ro |
  |---|---|---|---|
  | Nais roumains | Romanian nais | Roemeense nais | Naiuri românești |
  | Flûtes de Pan du monde | Pan flutes of the world | Panfluiten uit de hele wereld | Flaute de Pan din lume |
  | Buciums | Buciums | Buciums | Buciume |
  | Tulnics et trâmbițe | Tulnics and trâmbițe | Tulnics en trâmbițe | Tulnice și trâmbițe |
  | Accessoires et entretien | Accessories and care | Accessoires en onderhoud | Accesorii și întreținere |

- `ProductFactory` / `CategoryFactory` : `translations` vide par défaut (les tests existants ne changent pas) ; état `translated()` facultatif pour les tests.
- **Bases existantes** (poste de dev, base de test, préproduction du formateur) : après la migration, recharger les fixtures (`doctrine:fixtures:load -n`), comme à l'étape 15 (ADR 0009 §3) ; sans rechargement rien ne casse, tout s'affiche en français (repli). À écrire dans le `README.md` et `docs/devops/vps-preprod.md` (§ fixtures).

## 10. Migration

Une migration (agent `migrations`), réversible :

```sql
-- up()
ALTER TABLE product ADD translations JSON DEFAULT NULL;
UPDATE product SET translations = '[]';
ALTER TABLE product MODIFY translations JSON NOT NULL;
ALTER TABLE category ADD translations JSON DEFAULT NULL;
UPDATE category SET translations = '[]';
ALTER TABLE category MODIFY translations JSON NOT NULL;

-- down()
ALTER TABLE product DROP translations;
ALTER TABLE category DROP translations;
```

- En trois temps parce qu'une colonne `JSON NOT NULL` (sur MariaDB : `LONGTEXT` + `CHECK (json_valid(…))`) ajoutée à une table non vide recevrait une valeur implicite vide, refusée par la contrainte. `'[]'` est ce que Doctrine écrit pour un tableau vide (`json_encode([])`), comme pour `user.roles`. Mapping **sans** valeur par défaut, comme `user.roles`.
- Aucune copie de données : le français est déjà en place ; les traductions arrivent par les fixtures ou le back-office.
- `down()` supprime les traductions saisies (perte assumée et documentée dans le commentaire de la migration) ; le français est intact.
- Critères : `doctrine:migrations:migrate` puis `migrate prev` puis `migrate` sans erreur sur la base de test ; ensuite `doctrine:migrations:diff` **vide** et `doctrine:schema:validate` vert (le SQL réel est celui que génère `diff` ; s'il diffère de ce qui précède, garder celui de `diff` en conservant les trois temps).
- `docs/architecture/database-schema.md` : colonnes `translations` dans le diagramme et les tableaux de `Product` et `Category` (§ 4.2, 4.3), note sur le snapshot dans la langue de la commande (§ `OrderItem`).

## 11. Tests et plan de livraison

### 11.1 Tests (agent `testeur`)

Unitaires :

- `Product` / `Category` : `getNameIn()` / `getDescriptionIn()` — traduction présente ; langue absente → français ; champ absent dans une langue présente → français pour ce champ ; `fr`, chaîne inconnue → français ; `AppLocale` et `string` acceptés. `setTranslations()` — supprime `fr`, les langues inconnues, les champs inconnus, les valeurs vides ou blanches, ordonne les langues. `getMissingTranslations()`.
- `OrderItem::snapshot()` : commande `ro` → nom roumain ; commande `ro` sur un produit sans traduction → nom français ; commande `fr` → nom français.
- Validation : nom traduit de 151 caractères refusé (produit), 101 (catégorie).
- **Données de démo** (`TraductionsCatalogueDemoTest`) : le YAML se lit ; chaque produit et chaque catégorie d'`AppStory` y a une entrée, et réciproquement (aucune clé orpheline) ; chaque langue `AppLocale` hors `fr` a `name` (et `description` pour un produit), non vides ; longueurs ≤ 150 / 100 ; aucune cédille roumaine (ș/ț à virgule) ; aucun `<` ni `>` ; itère sur `AppLocale` (une langue ajoutée plus tard sera exigée).

Fonctionnels (base de test chargée par `AppStory`, ou produits créés par les fabriques) :

- `/en/catalogue`, `/nl/catalogue`, `/ro/catalogue` : noms traduits sur les cartes et dans les options de catégorie ; `?categorie=nais-roumains` filtre aussi sous `/ro` (slug français).
- Fiche produit en `en` et `ro` : `<title>`, `h1`, fil d'Ariane, catégorie, description traduits ; produit sans traduction `nl` → français affiché, réponse 200.
- Accueil « Dernières arrivées » en `nl`.
- Panier (Live Component) sous `/ro/_components/…` : nom roumain après re-rendu ; message d'ajustement de panier avec nom traduit.
- Checkout en `ro` : récapitulatif traduit ; commande créée avec `productName` roumain ; e-mail de confirmation (`ro`) avec le nom roumain (tests d'e-mail existants à compléter).
- Page « Crédits photos » en `en` : nom anglais ; photo sans produit correspondant → nom français du YAML.
- Back-office : édition d'un produit avec les trois langues (soumission EasyAdmin), valeurs relues en base ; nom traduit trop long → 422 avec erreur ; nom français vide toujours refusé ; colonne « Traductions » (« Manquantes : … ») ; même chose pour une catégorie.
- Non-régression : la recherche EasyAdmin par nom français fonctionne ; un nombre de requêtes SQL du catalogue (`/ro/catalogue`) **inférieur ou égal** à celui de `/fr/catalogue` (profileur, collecteur `db`) — garde-fou contre un N+1.
- Échappement : un nom traduit hostile (`<script>`) est échappé sur la fiche, la carte, le panier et dans le flash EasyAdmin.

### 11.2 Plan en lots (une journée)

| Lot | Agent | Contenu | Durée indicative |
|---|---|---|---|
| 1 | `dev-symfony` puis `migrations` | `translations` + méthodes sur `Product` et `Category`, contraintes ; migration (§ 10), `migrate` / `prev` / `migrate`, `diff` vide ; `database-schema.md` | 1 h 30 |
| 2 | `dev-symfony` | Gabarits du § 5, `CartService`, `CheckoutService`, `OrderItem::snapshot()`, `findLatestActive()` avec jointure, crédits (`findByImageFilenames`) | 1 h 30 |
| 3 | `admin-crud` | `ContentTranslationsType`, onglets et colonne d'état produit et catégorie, colonne « Langue » des commandes | 1 h 30 |
| 4 | `dev-symfony` | `catalogue_traductions.yaml` (177 textes), lecture dans `AppStory`, rechargement des fixtures ; **remise du roumain à l'utilisateur pour relecture** | 2 h |
| 5 | `testeur` | Tests du § 11.1 ; PHPStan niveau 6 sans baseline | 2 h |
| 6 | `auditeur-securite` (facultatif, court) | Relecture ciblée : échappement du contenu traduit (front, flash EasyAdmin, e-mails), validation des longueurs | 30 min |
| 7 | `verificateur` | `lint:container`, `lint:twig templates/`, `lint:yaml config/ translations/ src/DataFixtures/`, `doctrine:schema:validate`, PHPStan, PHPUnit complet (sortie redirigée dans un fichier, cf. `.claude/MEMORY.md`) | 30 min |

Puis : `docker compose restart worker` (le worker rend les e-mails avec le code chargé) ; documentation par `redacteur-docs` (`README.md`, `vps-preprod.md` : rechargement des fixtures ; `CLAUDE.md` §1 « Langue » : le contenu du catalogue est désormais traduit) ; notes d'amendement dans les ADR 0003, 0008 et 0010 et passage de cet ADR à « Accepté » par `architecte` ; mise à jour de `.claude/MEMORY.md` (la ligne « règle "interface seule" de l'ADR 0008 maintenue » de l'étape 16 devient caduque).

Les lots 2, 3 et 4 dépendent du lot 1 mais sont indépendants entre eux ; le lot 4 peut démarrer en premier (rédaction des textes) pour laisser le temps de la relecture du roumain.

## 12. Points à confirmer par l'utilisateur

1. **Stockage JSON** (colonne `translations`) plutôt que des entités de traduction ou une extension (§ 3) — **recommandé**.
2. **Snapshot des commandes dans la langue de la commande** (§ 6) : e-mails et historique cohérents, noms roumains visibles dans le back-office pour une commande roumaine (colonne « Langue » ajoutée) — **recommandé** ; alternative : garder le nom français partout.
3. **Repli silencieux sur le français, champ par champ**, sur le site ; signalement des traductions manquantes dans le back-office seulement (§ 4) — **recommandé**.
4. **Marques non traduites**, y compris « Facteur anonyme » (8 pièces de collection) — **recommandé : laisser tel quel** pour le 14 décembre (marque = texte saisi). Alternative (environ 30 min) : marque vide pour ces pièces et libellé d'interface traduit « Facteur anonyme / Unknown maker / Onbekende maker / Meșter necunoscut ».
5. **Page « Crédits photos »** : nom du produit dans la langue de la page, lu en base par nom de fichier avec repli sur le nom français (§ 5) — **recommandé** ; alternative : noms en français (zéro code).
6. **Textes en, nl, ro rédigés par l'agent ; roumain relu par l'utilisateur** (59 textes : 5 catégories et 27 × 2 produits), noms de catégories du § 9 à valider — **recommandé**.
7. **URL inchangées** : `?categorie=` garde le slug français dans toutes les langues (§ 7) — **recommandé**.
8. **Bases existantes** : rechargement des fixtures après la migration (dev, test, préproduction du formateur), pas de migration de données (§ 9, § 10) — **recommandé**.

## Conséquences

- Le contenu du catalogue est traduit sur tout le front (catalogue, fiche, accueil, panier, checkout, crédits) et dans les commandes et e-mails (si § 12.2 confirmé) ; le back-office reste en français et saisit les trois autres langues dans un onglet.
- Schéma : deux colonnes JSON, une migration réversible ; aucune nouvelle table, aucune nouvelle dépendance, aucune requête SQL de plus.
- Coût de maintenance : un produit ajouté au back-office sans traduction s'affiche en français dans les autres langues (signalé dans la liste) ; un produit de démo ajouté à `AppStory` exige ses traductions dans `catalogue_traductions.yaml` (garde-fou : `TraductionsCatalogueDemoTest`).
- Risque principal : un gabarit qui écrirait encore `product.name` sur le front afficherait du français sans erreur. Atténué par les tests fonctionnels en `en`, `nl`, `ro` sur chaque page listée au § 5 ; un test simple qui interdit `product.name`, `product.description` et `category.name` dans les gabarits du front (hors `admin/` et `emails/`) peut s'y ajouter.
- Limites connues : pas d'index ni de tri sur les noms traduits ; pas de `lang="fr"` sur le texte en repli ; unicité des noms de catégories vérifiée en français seulement.
- Invariants inchangés : UUIDv7, montants en centimes, immuabilité d'`OrderItem` (seule la langue copiée change), workflow `order_process`, aucune entité dans le contexte des e-mails, `/admin` en français, langue en préfixe d'URL, chemins et paramètres d'URL non traduits.

## Choix de l'utilisateur

**Tranchés le 2026-12-10 : les huit recommandations du § 12 sont acceptées.**

1. Stockage en colonne JSON `translations` sur `product` et `category`, français dans les colonnes existantes.
2. Nom copié dans `OrderItem` dans la langue de la commande (amende l'ADR 0003).
3. Repli silencieux sur le français, champ par champ ; manques signalés dans le back-office seulement.
4. Marques non traduites (« Facteur anonyme », ateliers fictifs).
5. Noms de produits traduits sur la page « Crédits photos ».
6. Textes rédigés par l'agent ; l'utilisateur relit les textes roumains.
7. Slug français gardé dans `?categorie=` pour toutes les langues.
8. Rechargement des fixtures sur toutes les bases (dev, test, préproduction), sans migration de données.

Nom roumain de la catégorie « Flûtes de Pan du monde » : **« Flaute de Pan din lume »** (choix de l'utilisateur, à la place de « Naiuri din lume » : le nai désigne la flûte de Pan roumaine).
