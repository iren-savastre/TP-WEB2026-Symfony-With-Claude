# 0010 — Langue roumaine (`ro`) et livraison en Roumanie (amende l'ADR 0008)

- **Statut :** **Accepté le 2026-12-09** (proposé le 2026-12-09 ; étape 16, branche `feature/16-roumain`, mis en œuvre et fusionné dans `main` par la PR n° 6). L'ajout du roumain, la livraison en Roumanie et la relecture des traductions par l'utilisateur sont des choix de l'utilisateur du 2026-12-09 ; les points du §5 ont été tranchés par lui (§5, « Choix de l'utilisateur »).
- **Date :** 2026-12-09
- **Auteur :** agent `architecte`
- **Amende :** ADR 0008 (liste des langues, formats, contrôle des traductions) ; la décision de l'étape 9 sur les pays de livraison (`.claude/MEMORY.md`).

## 1. Contexte

L'ADR 0008 (étape 14, mis en œuvre et fusionné) a traduit l'interface du front en fr, en et nl. Le 2026-12-09, l'utilisateur a décidé :

1. d'ajouter le **roumain** au même niveau que les trois autres langues (préfixe `/ro/…`, sélecteur « Română », redirection de `/`, e-mail dans la langue de la commande) ;
2. d'étendre la **livraison à la Roumanie** : FR, BE, LU, NL, **RO** (livraison toujours offerte) ;
3. de **relire lui-même** les traductions roumaines : les tests ne vérifient que la présence et la forme des clés, pas la justesse du texte.

Pourquoi un nouvel ADR plutôt qu'une réécriture de 0008 : 0008 est mis en œuvre et sa décision structurante (préfixe d'URL, interface seule, clés sémantiques, langue figée sur `Order`) ne change pas. L'étape 16 l'étend et précise trois points que le roumain met en évidence (pluriels à trois formes, diacritiques, portée réelle de `debug:translation`). Même démarche que 0009 pour 0002 : 0008 reçoit une mention « amendé par 0010 ».

Vérifications faites dans le conteneur `php` (ICU 76.1, 2026-12-09) : voir §2.4 à §2.7.

## 2. Décision

### 2.1 Langue et configuration (amende 0008 §1)

- `App\Enum\AppLocale` : `case Ro = 'ro';` **ajouté en dernier** ; `nativeName()` : `'Română'` (ă = U+0103). Ordre du sélecteur et des `hreflang` = ordre des cas : Français, English, Nederlands, Română.
- **Invariant** : `Fr` reste le **premier** cas. `Request::getPreferredLanguage()` renvoie le premier élément de la liste quand aucune langue ne correspond ; c'est lui, et non le `?? AppLocale::Fr` de `RootController`, qui fait du français le défaut.
- `framework.enabled_locales: [fr, en, nl, ro]` ; `app.locales: 'fr|en|nl|ro'`. `LanguesDeclareesTest` (déjà en place) vérifie l'égalité des trois listes.
- `translator.fallbacks: [fr]` inchangé (une clé absente en `ro` s'affiche en français : c'est le test de parité qui l'interdit).

### 2.2 Routage et sécurité : aucun changement de code

- Les routes du front (`config/routes.yaml`) et des Live Components (`config/routes/ux_live_component.yaml`) utilisent l'exigence `%app.locales%` : `/ro/…` et `/ro/_components/…` existent dès que le paramètre change.
- Les quatre motifs `access_control` (`config/packages/security.yaml`) sont écrits `^/(%app.locales%)/…` : `/ro/commande`, `/ro/paiement`, `/ro/mon-compte…` sont protégés sans modification ; les `#[IsGranted]` restent la défense en profondeur. Des tests d'accès anonymes en `ro` le prouvent (§4).
- `Order.locale` est un `VARCHAR(5)` avec `enumType` et sans contrainte `CHECK` : **aucune migration** (`doctrine:migrations:diff` doit rester vide).

### 2.3 Redirection de `/`

`RootController` est inchangé (`getPreferredLanguage(AppLocale::values())`). Comportement vérifié :

| `Accept-Language` | Redirection |
|---|---|
| `ro`, `ro-RO`, `ro-MD`, `ro-RO,en;q=0.8` | `/ro` |
| `en-US,ro;q=0.9` | `/en` (ordre de préférence du navigateur respecté) |
| `fr-BE,ro;q=0.5` | `/fr` |
| `mo`, `mo-MD`, `de-DE` | `/fr` (défaut) |

**`mo` n'est pas associé au roumain** : code ISO 639 retiré en 2008 (fusionné dans `ro`), les navigateurs actuels envoient `ro-MD`, déjà reconnu. Une table de correspondance ajouterait du code pour un cas qui n'existe plus.

### 2.4 Prix (amende 0008 §6)

- `PriceFormatter::FORMATS` reçoit `'ro' => ['.', ',', '', "\u{00A0}€"]` : **`1.234,56 €`** (point pour les milliers, virgule décimale, espace insécable U+00A0 puis `€` après le montant) ; négatif `-10,50 €` (signe devant le montant, comme en fr). Arithmétique entière inchangée ; `ro-RO`, `ro_MD` se réduisent à `ro`.
- Écart assumé avec ICU : `NumberFormatter('ro', CURRENCY)` produit `1.234,56 EUR` (CLDR roumain : code ISO pour l'euro). Les séparateurs sont alignés sur ICU ; le symbole `€` est retenu pour la cohérence avec les trois autres langues et parce que la devise reste l'euro (pas de lei). Choix à confirmer (§5).

### 2.5 Dates

Clé `format.datetime` en `ro` : `'d.m.Y, \o\r\a H:i'` → `08.12.2026, ora 14:43` (les lettres `o`, `r`, `a` sont des codes du format PHP, d'où l'échappement) ; `format.datetime_short` : `'d.m.Y H:i'`. Séparateur point et ordre jour-mois-année alignés sur ICU (`08.12.2026, 14:43`). Le texte « ora » fait partie de la relecture de l'utilisateur.

### 2.6 Pays

Noms par `Countries::getName($code, 'ro')` (filtre `country_label`, `CountryType`) : Franța, Belgia, Luxemburg, Țările de Jos, România. Les données ICU utilisent déjà la virgule souscrite (`Ț` U+021A). En fr / en / nl : Roumanie, Romania, Roemenië.

### 2.7 Catalogues, pluriels et diacritiques (amende 0008 §5)

- Nouveaux fichiers : `messages+intl-icu.ro.yaml`, `validators.ro.yaml`, `emails+intl-icu.ro.yaml` ; **mêmes clés, même ordre et mêmes commentaires de section** que le catalogue fr de référence (facilite la relecture ligne à ligne).
- Domaines fournis par Symfony, **non dupliqués** : `security.ro.xlf` (erreurs de connexion), `validators.ro.xlf` du validateur (NotBlank, Length, Country…) et du composant Form (jeton CSRF), présents dans `vendor/`. `/admin` (EasyAdmin) reste en français : aucun catalogue EasyAdmin en `ro`.
- **Pluriels** : le roumain a trois catégories ICU, `one` (1), `few` (0, 2 à 19, et 101 à 119…) et `other` (20 et plus, avec « de » : « 20 de articole »). Sans `few`, ICU retombe sur `other` (« 3 de articole », faux). Règle : **tout message `plural` du catalogue `ro` contient `one`, `few` et `other`** (aujourd'hui `catalog.count`, `cart.counter.unit`, `cart.subtotal`). Le roumain peut employer un `plural` là où le français n'en a pas (« {count} exemplaire(s) », « {minutes} minute(s) ») : le test de parité compare les noms de paramètres, pas la forme du message, et l'accepte.
- **Diacritiques à virgule souscrite** : `ș` U+0219, `ț` U+021B, `Ș` U+0218, `Ț` U+021A. Les formes à cédille (`ş` U+015F, `ţ` U+0163, `Ş` U+015E, `Ţ` U+0162) sont **interdites** dans les catalogues (contrôle automatique, §4). `ă`, `â`, `î` sont sans ambiguïté.
- Registre : vouvoiement (forme de politesse « dumneavoastră », comme « vous » et « u »), à confirmer (§5).
- Le sélecteur de langue (`base.html.twig`) a un `aria-label` écrit en dur « Langue / Language / Taal » : il devient « Langue / Language / Taal / Limbă ».

### 2.8 Contrôle des traductions (précise 0008 §8)

- `PariteCataloguesTest`, `EnumsTraduisiblesTest` et `LanguesDeclareesTest` itèrent sur `AppLocale` : ils couvrent `ro` sans modification.
- **Précision sur `debug:translation --only-missing`** (point ouvert de l'étape 14) : grâce au repli sur `fr`, il ne signale qu'un message **absent de tous les catalogues** (code de sortie 65) ; une clé absente seulement en `en`, `nl` ou `ro` passe (code 0). Il reste utile en CI contre les clés utilisées mais jamais définies ; le filet contre une clé manquante dans une langue est `PariteCataloguesTest`. La phrase de 0008 §8 « code de sortie non nul si une clé utilisée manque » se lit donc « … manque partout ».
- CI (`.github/workflows/ci.yml`) : la boucle devient `for locale in en nl ro`. `lint:translations` contrôle déjà toutes les locales activées (syntaxe ICU du `ro` comprise).

### 2.9 Livraison en Roumanie (amende la décision de l'étape 9)

- `CheckoutData::DELIVERY_COUNTRIES = ['FR', 'BE', 'LU', 'NL', 'RO']` : seule source. En découlent sans autre changement de code : la contrainte `Assert\Choice` (message `checkout.country.not_deliverable`), le `choice_filter` de `CheckoutType`, le pré-remplissage `CheckoutData::prefill()`. `ShippingAddress` ne valide que `Assert\Country` : rien à changer.
- **Code postal** : aucune validation de format par pays n'existe (seulement `NotBlank` et `Length(max: 10)`) ; le code roumain à 6 chiffres passe. **Aucune validation par pays ajoutée** dans cette étape (§5).
- Texte `checkout.address.info` mis à jour dans les **quatre** langues (« Livraison offerte en France, Belgique, Luxembourg, Pays-Bas et Roumanie. »), avec les noms de pays **identiques à ceux d'ICU** dans chaque langue, pour qu'un test puisse vérifier que le texte cite chaque pays livrable.
- Montants, livraison offerte, workflow, stock : inchangés.

## 3. Conséquences

- Code : `AppLocale`, `config/packages/translation.yaml`, `config/services.yaml`, `PriceFormatter`, `CheckoutData`, `base.html.twig`, trois catalogues `ro` (environ 227 clés : 179 `messages`, 30 `validators`, 18 `emails`), clé `checkout.address.info` en fr / en / nl, CI. Aucune migration, aucun changement de routage ni de sécurité.
- Le `worker` doit être redémarré et le cache vidé après l'ajout des catalogues (e-mails rendus dans le `worker`).
- Toute nouvelle chaîne d'interface exige désormais **quatre** traductions.
- Les tests en `ro` ne doivent pas figer le texte roumain (que l'utilisateur va corriger) : ils comparent au résultat du traducteur (`trans(clé, …, 'ro')`), ou vérifient des éléments indépendants de la relecture (format de prix, nom de pays ICU, `lang="ro"`, absence de clé brute et de texte français).
- Les noms et descriptions des produits et des catégories restent tels que saisis (« interface seule », 0008) : un visiteur `/ro` les lit en français (§5).
- Invariants inchangés : montants en centimes `int`, UUIDv7, snapshot `OrderItem`, transitions par le workflow, `Order.locale` figée à la création.

## 4. Tests

- `PriceFormatterTest` : cas `ro` (0, 5 centimes, 19,99, 1.234,56, un million, négatif) et `ro-RO` / `ro_MD`.
- `FormatsLocalisesTest` : ligne `ro` (`08.12.2026, ora 14:43` ou valeur issue du traducteur, `1.234,56 €`, `Țările de Jos`).
- Nouveau test unitaire des catalogues roumains : aucun caractère à cédille ; tout message contenant `plural` a les sous-messages `one`, `few` et `other`.
- Redirection de `/` : `ro`, `ro-RO`, `ro-MD` → `/ro` ; `en-US,ro;q=0.9` → `/en` ; `mo` → `/fr`.
- `ParcoursLanguesTest`, `LanguesFrontTest`, `ValidationCommandeTest` (langue de la commande), `EmailConfirmationLangueTest` : cas `ro` ajoutés aux fournisseurs de données (zones protégées en `ro` comprises).
- Livraison : `RO` dans `paysLivrables` ; le formulaire propose exactement les cinq pays ; le texte d'information cite chaque pays livrable dans chaque langue.

## 5. Points à confirmer par l'utilisateur (non tranchés ici)

1. Prix en roumain : `1.234,56 €` (retenu par défaut) ou `1.234,56 EUR` (format CLDR / ICU).
2. Registre : vouvoiement (retenu par défaut) ou tutoiement.
3. Format de date : `08.12.2026, ora 14:43` ou `08.12.2026, 14:43`.
4. Noms et descriptions des produits et catégories : la règle « interface seule » (0008) est **maintenue** ; une traduction du contenu (champs par langue, Gedmo/Translatable…) serait une autre étape, avec migration.
5. Validation du code postal par pays (FR 5 chiffres, BE / LU 4, NL `1234 AB`, RO 6) : non ajoutée ; possible plus tard.
6. Données de démo : une commande payée en `ro`, livrée en Roumanie, pour un client fictif supplémentaire (recommandé), ou aucune.

**Choix de l'utilisateur (2026-12-09)** :

1. Prix : **`1.234,56 €`** (symbole €, pas `EUR`).
2. Registre : **vouvoiement** (*dumneavoastră*).
3. Date : **« 08.12.2026, ora 14:43 »**.
4. Règle « interface seule » de l'ADR 0008 **maintenue** (noms et descriptions des produits et catégories en français).
5. **Pas de validation** du code postal par pays.
6. Un **client de démo roumain**, avec une commande payée en `ro` livrée à București.

En outre, les traductions roumaines ont été **relues et validées telles quelles par l'utilisateur le 2026-12-09**.

## 6. Alternatives écartées

- **Réécrire l'ADR 0008** : perdrait la trace de la décision de l'étape 14, toujours valable sur le fond.
- **`NumberFormatter` pour le seul roumain** : contraire à 0008 §6 (`float` à l'appel, sortie variable selon la version d'ICU entre la CI et Docker).
- **Associer `mo` à `ro`** : code retiré depuis 2008, non envoyé par les navigateurs actuels.
- **Laisser ICU retomber sur `other`** : grammaticalement faux en roumain pour 2 à 19.
- **Générer `checkout.address.info` à partir de `DELIVERY_COUNTRIES`** (boucle Twig + `country_label`) : ICU MessageFormat n'a pas de mise en liste (« A, B et C ») ; une phrase par langue, contrôlée par un test, est plus simple.
- **Fichier de relecture versionné** (tableau fr → ro dans `docs/`) : se désynchroniserait des catalogues ; un tableau généré à la demande, non versionné, suffit.

## Amendement du 2026-12-10 (ADR 0013)

La règle « interface seule » maintenue ici à l'étape 16 est levée par l'ADR 0013 : le contenu du catalogue (produits et catégories) est aussi traduit en roumain, relu par l'utilisateur. Diacritiques à virgule obligatoires dans ces textes aussi (`TraductionsCatalogueDemoTest`).
