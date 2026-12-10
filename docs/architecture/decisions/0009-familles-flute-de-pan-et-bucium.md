# 0009 — Familles d'instruments : flûte de Pan et bucium (remplace en partie l'ADR 0002)

- **Statut :** **Accepté le 2026-12-09** (proposé le 2026-12-09 ; étape 15, branche `feature/15-instruments`, mis en œuvre et fusionné dans `main` par la PR n° 5). Le remplacement des familles est un choix de l'utilisateur du 2026-12-09 ; les points ouverts du §6 ont été tranchés par lui (§6, « Choix de l'utilisateur »).
- **Date :** 2026-12-09
- **Auteur :** agent `architecte`
- **Remplace en partie :** ADR 0002 (contexte métier et valeurs de l'enum ; la structure « option B » reste en vigueur)

## 1. Contexte

L'étape 0 avait retenu les **clarinettes et pianos** ; l'ADR 0002 en a tiré l'option B : enum `App\Enum\InstrumentFamily` (`clarinet`, `piano`) portée par `Product::family` (colonne `product.family VARCHAR(20) NOT NULL`, `enumType`, index `idx_product_catalogue (is_active, family)`), plus une entité `Category` plate pour le type d'article.

Le 2026-12-09, l'utilisateur a décidé que la **flûte de Pan** (dont le *nai* roumain) et le **bucium** (trompe de berger roumaine, famille élargie aux trompes des Carpates : tulnic, trâmbiță) **remplacent** les clarinettes et les pianos : il n'y aura plus que ces deux familles. Catalogue de démo d'environ 25 produits, marques = ateliers fictifs, une photo libre Wikimedia Commons par produit. Le public cible ne change pas. L'étape 16 (langue `ro`, livraison en Roumanie) suivra.

Pourquoi un nouvel ADR plutôt qu'une réécriture de 0002 : 0002 est **accepté** et sa décision structurante (option B) ne change pas ; seuls le domaine et les valeurs changent. Un ADR accepté ne se réécrit pas : 0002 reçoit une mention « amendé par 0009 » et reste lisible tel qu'il a été décidé.

## 2. Décision

1. **Structure inchangée** (option B de 0002) : enum `InstrumentFamily` + `Category` plate. Aucune nouvelle entité, aucun nouveau champ.
2. **Valeurs de l'enum** : `case PanFlute = 'pan_flute';` et `case Bucium = 'bucium';`. Les cas `Clarinet` et `Piano` sont **supprimés** (pas de cas « déprécié » conservé : plus aucune donnée ni aucun code ne doit les produire, et un `match` exhaustif sur l'enum resterait pollué).
   - Convention conservée : valeurs anglaises en `snake_case`, comme les autres enums stockées en base (`OrderStatus`, `ProductCondition`) ; `bucium` est un nom propre de l'instrument, identique dans toutes les langues.
   - Le *nai*, le siku, l'antara, la syrinx… relèvent de `pan_flute` ; le tulnic et la trâmbiță relèvent de `bucium` (famille « trompes de berger des Carpates »), ce qui élargit le choix de photos libres.
3. **Libellés** : clés `enum.instrument_family.pan_flute` et `enum.instrument_family.bucium` dans les catalogues `messages+intl-icu` fr / en / nl (ADR 0008) ; les clés `clarinet` / `piano` sont supprimées (le test `EnumsTraduisiblesTest` refuse toute clé orpheline).
4. **Navigation** : les liens « Clarinettes » / « Pianos » codés en dur (`base.html.twig`, `home/index.html.twig`, clés `nav.clarinets` / `nav.pianos`) sont remplacés par une boucle sur les cas de l'enum (fonction Twig `enum()`, Twig 3.31) avec le libellé de l'enum : plus aucune valeur de famille écrite en dur dans un gabarit. Les clés `nav.clarinets` / `nav.pianos` sont supprimées.
5. **Catégories** : toujours plates et éditables ; elles décrivent le type d'article. Les catégories propres à une famille sont nommées comme telles ; une catégorie commune (« Accessoires et entretien ») accueille les accessoires des deux familles, ce que permet le filtre combiné famille × catégorie prévu par 0002.

## 3. Schéma et données existantes

- **Aucune migration de schéma** : la colonne est un `VARCHAR(20)` sans contrainte `CHECK` ni type `ENUM` SQL (vérifié dans `migrations/Version20261203103825.php`) ; `pan_flute` (9 caractères) et `bucium` tiennent dans 20. `doctrine:migrations:diff` doit rester vide (à vérifier par `dev-symfony`).
- **Lignes existantes** : une base de dev chargée avant l'étape 15 contient des `product.family` = `clarinet` / `piano` (37 lignes sur le poste de dev le 2026-12-09). Doctrine refuse d'hydrater une valeur inconnue de l'enum : le catalogue et le back-office produits répondraient en erreur 500. **Rechargement obligatoire des fixtures** (`doctrine:fixtures:load`) sur toute base de dev et de test ; à signaler dans la fiche et le `README.md`.
- **Pas de migration de données** : il n'existe aucune base de production (préproduction seulement préparée, étape 13), et aucune correspondance clarinette → flûte de Pan n'aurait de sens métier.
- **Commandes passées** : le snapshot `OrderItem` (ADR 0003) copie le nom, l'image et le prix unitaire, **pas la famille** ; les commandes existantes ne dépendent donc pas de l'enum. Le rechargement des fixtures purge de toute façon les commandes de démo.
- Les anciennes images copiées dans `public/uploads/products/` (ignoré par Git) et leurs miniatures `public/media/cache/` ne sont pas effacées par la story (qui ne doit pas supprimer les images téléversées par l'admin) : nettoyage manuel facultatif.

## 4. URL du catalogue

- Le paramètre `famille` porte la valeur de l'enum (`#[MapQueryString]` sur `CatalogQuery`) : `?famille=pan_flute`, `?famille=bucium`.
- Les anciennes URL `?famille=clarinet` / `?famille=piano` répondent **404**, comme toute valeur invalide (`?famille=tuba`, comportement testé). Pas de redirection 301 : boutique de démonstration, aucun lien externe à préserver.
- Le point ouvert « valeurs anglaises dans des URL françaises » demeure (voir §6) ; découpler la valeur d'URL de la valeur stockée imposerait un résolveur de paramètre dédié, écarté pour deux valeurs.

## 5. Conséquences

- Code : `InstrumentFamily` (2 cas), catalogues de traduction, `base.html.twig`, `home/index.html.twig`, `AppStory` (catégories, ~25 produits, commandes de démo), images de `src/DataFixtures/images/` et `CREDITS.md`. `ProductCrudController`, `ProductFactory`, `CatalogQuery`, `CatalogController` et les gabarits du catalogue utilisent déjà `InstrumentFamily::cases()` ou la valeur de l'enum : aucun changement de code.
- Tests : ceux qui citent `InstrumentFamily::Clarinet` / `Piano`, la valeur `piano` dans une URL, le nom de la boutique, l'image `clarinette-la-buffet-r13.jpg` ou le seuil « au moins 30 produits » doivent changer ; les noms de produits d'exemple (« Clarinette Buffet R13 »…) peuvent rester, ce ne sont que des chaînes.
- Documentation : `README.md`, `CLAUDE.md` (§1, domaine), `docs/architecture/overview.md`, `docs/architecture/database-schema.md` (valeurs de l'enum), mention d'amendement dans 0002.
- Invariants inchangés : montants en centimes `int`, UUIDv7, snapshot `OrderItem`, workflow `order_process`, traductions par clés (ADR 0008) et test de parité.
- Étape 16 (`ro`) : les nouvelles clés d'enum devront exister en roumain (le test `EnumsTraduisiblesTest` itère déjà sur `AppLocale`) ; les noms propres roumains (nai, bucium, tulnic, trâmbiță) sont saisis avec les diacritiques à virgule (`ș` U+0219, `ț` U+021B) et le slug `AsciiSlugger` doit les translittérer.

## 6. Points ouverts (choix produit, non tranchés ici)

1. **Nom de la boutique** : « Maison Anche & Ivoire » ne correspond plus (anche = clarinette, ivoire = touches de piano).
2. **Valeur d'URL** : `pan_flute` (anglais, cohérent avec la base) ou une valeur française / roumaine (`flute-de-pan`, `nai`) au prix d'un découplage URL / base.
3. **Libellés des familles** : « Flûtes de Pan » ou « Nais » ; « Buciums », « Bucium et trompes des Carpates »… dans chaque langue.

**Choix de l'utilisateur (2026-12-09)** :

1. Boutique renommée **« Souffle des Carpates »**.
2. Valeurs d'URL = valeurs de l'enum : **`pan_flute`** / **`bucium`** (pas de découplage URL / base).
3. Libellés **Flûtes de Pan / Buciums** (en : Pan flutes / Buciums ; nl : Panfluiten / Buciums ; ro : Naiuri / Buciume).
4. En outre : **une catégorie commune « Accessoires et entretien »** aux deux familles ; catalogue de démo final de **22 produits** (et non ~25 comme annoncé aux §1 et §5 : 3 produits retirés faute de photo libre fidèle).

## 7. Alternatives écartées

- **Réécrire l'ADR 0002** : perdrait la trace de la décision de l'étape 4, toujours valable sur le fond.
- **Garder `clarinet` / `piano` en plus** : contraire au choix de l'utilisateur (remplacement, pas ajout).
- **Migration de données `clarinet` → `pan_flute`, `piano` → `bucium`** : fabriquerait des produits incohérents (une clarinette classée flûte de Pan) ; aucune base de production à préserver.
- **Contrainte `CHECK` ou type `ENUM` SQL** : non retenue à l'étape 4, et chaque changement de famille exigerait une migration ; la validation reste dans l'enum PHP.
- **Familles en table (entité `InstrumentFamily`)** : rendrait les familles éditables mais déplacerait les libellés en base, hors du système de traduction par clés (ADR 0008) ; surdimensionné pour deux familles.

## Note d'amendement (2026-12-10) — nom de la boutique traduit

Choix de l'utilisateur (2026-12-09, roumain validé le 2026-12-10) : le nom de la boutique (§6, point 1) est **traduit** sur le front et dans les e-mails : fr « Souffle des Carpates », en « Breath of the Carpathians », nl « Adem van de Karpaten », ro « Suflul Carpaților » (virgule souscrite). Le back-office reste en français. Le reste de la décision est inchangé.

- **Source unique** : la clé `brand.name` du domaine `messages` (`translations/messages+intl-icu.*.yaml`). Le paramètre `app.shop_name` et la variable globale Twig `shop_name` sont supprimés. Les textes qui citent le nom (domaines `messages` et `emails`) le reçoivent toujours par le paramètre ICU `{shop_name}` : le nom n'est pas recopié dans le domaine `emails`.
- **Site** : les gabarits passent `'brand.name'|trans` au paramètre `{shop_name}` ; le flash de bienvenue porte un `TranslatableMessage('brand.name')` en paramètre, traduit à l'affichage dans la langue de la page.
- **E-mails** : `OrderMailer` (langue de la commande) et `EmailVerificationMailer` (langue de la requête) traduisent `brand.name` **à la construction de l'e-mail**, dans la langue de l'e-mail, et utilisent cette même chaîne pour le nom de l'expéditeur (`From`), l'objet et le contexte `shopName`. L'en-tête `From` est construit avant la mise en file : le traduire au rendu dans le worker ne le changerait pas. Le contexte reste strictement scalaire (ADR 0011 §8) ; le contrôle existant est conservé.

## Note d'amendement (2026-12-10) — 27 produits de démo

Choix de l'utilisateur (étape 20, 2026-12-10) : le catalogue de démo passe de **22 à 27 produits** (§6, point 4), avec cinq photos libres Wikimedia Commons de plus : flûte de Pan des îles Salomon, nai alto courbé 22 tubes, bucium courbe décoré au fer (photo d'une ligawka de Pologne, instrument apparenté), kougikly russes et flûte de Pan d'Ica (Pérou). Auteurs, licences et remarques dans `src/DataFixtures/images/CREDITS.md`. Les familles, les catégories et le reste de la décision sont inchangés ; rechargement des fixtures nécessaire (`doctrine:fixtures:load -n`).
