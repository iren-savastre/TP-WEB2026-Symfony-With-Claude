# 0002 — Classification des produits

- **Statut :** Accepté le 2026-12-03 — **option B** retenue par l'utilisateur (enum `InstrumentFamily` + entité `Category` plate). **Amendé par l'ADR 0009** (2026-12-09) : les familles `clarinet` / `piano` sont remplacées par `pan_flute` / `bucium` ; la structure (option B) reste en vigueur.
- **Date :** 2026-12-03
- **Auteur :** agent `architecte`

## Contexte

La boutique vend des **clarinettes et des pianos, instruments et matériel** (anches, becs, ligatures, écouvillons, bancs, housses, partitions, produits d'entretien…), pour des passionnés et des collectionneurs. Le catalogue doit pouvoir être filtré ; le back-office EasyAdmin doit permettre de classer les produits ; les fixtures Foundry doivent produire des données réalistes ; une traduction anglais / néerlandais viendra plus tard.

Deux axes existent naturellement : **pour quel instrument** (clarinette ou piano) et **quel type d'article** (instrument, accessoire, partition…).

## Options étudiées

### Option A — Une entité `Category` plate

Catégories du type : « Clarinettes », « Pianos », « Anches et becs », « Accessoires de piano », « Partitions clarinette », « Partitions piano », « Entretien ».

- Avantages : le plus simple (une table, un CRUD EasyAdmin, un filtre) ; facile à expliquer.
- Inconvénients : les deux axes sont mélangés, d'où des doublons (« Partitions clarinette » / « Partitions piano ») ; impossible d'afficher « tout pour la clarinette » sans liste de catégories codée en dur.
- Catalogue : un menu de catégories. Fixtures : une story qui crée 6 à 8 catégories. EasyAdmin : `CategoryCrudController` + `AssociationField` dans le produit.

### Option B — Enum `InstrumentFamily` + entité `Category` plate (recommandée)

- `App\Enum\InstrumentFamily` (`clarinet`, `piano`) portée par `Product::family` (non nulle) ;
- `Category` plate pour le type d'article : « Instruments », « Anches et becs », « Accessoires », « Partitions », « Entretien »…

- Avantages : les deux axes sont séparés, sans doublon ; filtres combinables (« Clarinettes › Partitions ») ; la famille, liée au choix de l'étape 0, est stable et typée (pas de faute de frappe, `match` exhaustif, libellés traduisibles via `TranslatableInterface` sans traduire de contenu en base) ; les catégories restent éditables dans le back-office.
- Inconvénients : un champ de plus ; ajouter une famille (saxophone…) demande une modification de code et une migration légère ; un article commun aux deux instruments (métronome, pupitre) doit être rattaché à l'une des familles, ou nécessiterait plus tard une valeur « commun ».
- Catalogue : deux entrées de menu (Clarinettes / Pianos) puis filtre par catégorie. Fixtures : catégories créées par une story, `family` tirée au hasard ou fixée par factory (`ProductFactory::new(['family' => InstrumentFamily::Piano])`). EasyAdmin : `ChoiceField` (ou `EnumField` selon la version) sur `family` + `AssociationField` sur `category` + filtres `ChoiceFilter` / `EntityFilter`.

### Option C — Hiérarchie de catégories (`parent` auto-référencé)

Arbre du type « Clarinettes › Anches », « Pianos › Bancs ».

- Avantages : le plus souple (profondeur libre), modèle classique des grands sites.
- Inconvénients : requêtes récursives ou chargement de l'arbre pour « tous les produits d'une branche » ; cycles à interdire ; EasyAdmin n'a pas d'éditeur d'arbre natif ; fixtures plus longues ; surdimensionné pour deux familles et une dizaine de types d'articles.
- Catalogue : menu à deux niveaux. Fixtures : story qui crée parents puis enfants. EasyAdmin : `AssociationField` `parent` + contrôle anti-cycle à écrire.

## Décision (proposée)

**Option B.** Elle reflète exactement le domaine choisi à l'étape 0 (deux familles d'instruments, instruments et matériel) sans la complexité d'un arbre, et prépare proprement la traduction. Le schéma de `docs/architecture/database-schema.md` est rédigé avec cette option ; ce qui change avec A ou C y est indiqué (§2).

## Conséquences

- Avec B : création de `src/Enum/InstrumentFamily.php`, colonne `product.family` (`VARCHAR(20)`), index `(is_active, family)`.
- Avec A : pas d'enum ni de colonne `family`.
- Avec C : colonne `category.parent_id` (FK nullable, `ON DELETE RESTRICT`), relation `parent` / `children`, validation anti-cycle.
- Dans tous les cas : `Product::category` obligatoire, suppression d'une catégorie non vide refusée.
- À confirmer par l'utilisateur avant que `dev-symfony` écrive les entités ; ce fichier passera alors au statut « Accepté » avec l'option retenue.
