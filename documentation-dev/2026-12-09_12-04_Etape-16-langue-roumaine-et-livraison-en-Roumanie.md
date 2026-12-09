# Étape 16 : langue roumaine (ro) et livraison en Roumanie

- **Date** : 2026-12-09 12:04
- **Branche** : feature/16-roumain

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration ; choix de l'utilisateur recueillis (prix, date, registre, client de démo) ; lot 4 (boucle CI `en nl ro`) ; `CLAUDE.md` ; redémarrage du worker ; rédaction de la fiche |
| architecte | opus | ADR 0010 (amende 0008), mention d'amendement dans 0008 ; formats ICU vérifiés dans le conteneur ; plan en 4 lots ; 7 points à confirmer |
| dev-symfony | sonnet | Lot 1 : `AppLocale::Ro` (« Română », en dernier), `enabled_locales`, `app.locales`, prix ro, `RO` livrable, `aria-label` du sélecteur, `checkout.address.info` en fr/en/nl |
| dev-symfony | opus (surclassé : qualité du roumain) | Lot 2 : catalogues `ro` (179 + 30 + 18 clés), fichier de relecture `var/relecture-ro.md` ; `AppStory` : adresses belges en `BE`, cliente Ioana Popescu (commande payée en `ro`, livrée à București) |
| testeur | sonnet | Lot 3 : 8 fichiers de tests modifiés, `CatalogueRoumainTest` créé ; aucun texte roumain figé ; 671 tests verts |
| redacteur-docs | haiku | `README.md`, `docs/architecture/overview.md` (ADR 0010 dans l'index), `docs/architecture/database-schema.md`, `docs/devops/docker-setup.md` |
| auditeur-securite | opus | Aucune faille : `/ro/…` protégé, contournements en 404, redirection de `/` sans open redirect, catalogues `ro` sans HTML nouveau, pays en liste blanche |
| verificateur | haiku | OK : lints, boucle `debug:translation` de la CI (en/nl/ro × 3 domaines), PHPStan sans erreur, PHPUnit 671 tests / 4996 assertions, `.ro.yaml` en UTF-8 sans BOM |

**Échecs et reprises** : aucun. Les lots 1 et 2 ont tourné en parallèle, sur des fichiers distincts. Pendant cet intervalle, `EnumsTraduisiblesTest` a échoué en `ro`, comme prévu, en attendant les catalogues du lot 2.

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0010-langue-roumaine-et-livraison-en-roumanie.md` — créé
- `docs/architecture/decisions/0008-traduction-de-l-interface-et-langue-en-prefixe-d-url.md` — modifié
- `src/Enum/AppLocale.php` — modifié
- `config/packages/translation.yaml` — modifié
- `config/services.yaml` — modifié
- `src/Service/Money/PriceFormatter.php` — modifié
- `src/Dto/Checkout/CheckoutData.php` — modifié
- `src/Story/AppStory.php` — modifié
- `templates/base.html.twig` — modifié
- `translations/messages+intl-icu.fr.yaml` — modifié
- `translations/messages+intl-icu.en.yaml` — modifié
- `translations/messages+intl-icu.nl.yaml` — modifié
- `translations/messages+intl-icu.ro.yaml` — créé
- `translations/validators.ro.yaml` — créé
- `translations/emails+intl-icu.ro.yaml` — créé
- `tests/Unit/Service/Money/PriceFormatterTest.php` — modifié
- `tests/Unit/Traductions/CatalogueRoumainTest.php` — créé
- `tests/Integration/Traductions/FormatsLocalisesTest.php` — modifié
- `tests/Integration/Order/EmailConfirmationLangueTest.php` — modifié
- `tests/Integration/AppStoryTest.php` — modifié
- `tests/Functional/CatalogueTest.php` — modifié
- `tests/Functional/Checkout/ValidationCommandeTest.php` — modifié
- `tests/Functional/Traductions/LanguesFrontTest.php` — modifié
- `tests/Functional/Traductions/ParcoursLanguesTest.php` — modifié
- `.github/workflows/ci.yml` — modifié
- `README.md` — modifié
- `CLAUDE.md` — modifié
- `docs/architecture/overview.md` — modifié
- `docs/architecture/database-schema.md` — modifié
- `docs/devops/docker-setup.md` — modifié
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-09_12-04_Etape-16-langue-roumaine-et-livraison-en-Roumanie.md` — créé

## Résumé des changements

- **Langue `ro`** : quatrième langue du front (`/ro/…`), « Română » en dernier dans le sélecteur ; `Fr` reste le premier cas, ce qui en fait la langue par défaut de `getPreferredLanguage()`.
  - Routes, `access_control` et Live Components suivent `%app.locales%`, sans autre changement.
  - Aucune migration : `customer_order.locale` est un `VARCHAR(5)`.
- **Redirection de `/`** : `ro`, `ro-RO` et `ro-MD` mènent à `/ro`. `mo` (code retiré) mène à `/fr`.
- **Formats** (choix de l'utilisateur) :
  - prix : `1.234,56 €` ;
  - date : « 08.12.2026, ora 14:43 » ;
  - pays : noms ICU en roumain (Franța, Belgia, Luxemburg, Țările de Jos, România).
- **Catalogues roumains** : vouvoiement, `one`, `few` et `other` dans chaque pluriel, diacritiques à virgule uniquement.
  - Le roumain met au pluriel 4 messages qui ne le sont pas en français (ADR 0010 §2.7).
  - Choix de vocabulaire à relire, parmi d'autres : « Naiuri » et « Buciume » dans le menu, « Localitate », « Folosit », « Stare », « Finalizați comanda » (panier) et « Confirmați comanda » (validation).
- **Livraison en Roumanie** : `RO` ajouté à la liste blanche des pays. Le texte d'information cite les 5 pays dans les 4 langues. Pas de validation de code postal par pays (inchangé).
- **Démo** :
  - Ioana Popescu, commande payée en `ro`, livrée à București (code postal 030031, pays `RO`) ;
  - correction : les adresses de Liège et d'Anvers sont maintenant en `BE`, et non plus en `FR` par défaut.
- **CI** : la boucle `debug:translation` couvre `en nl ro`.
- **Tests** : aucun ne fige de phrase roumaine. Les textes viennent du traducteur ou des noms ICU, pour que la relecture de l'utilisateur ne casse rien.

## Raison

Choix de l'utilisateur du 2026-12-09 (étape 16 de `PLAN.md`) : une langue en accord avec les instruments des Carpates, et la Roumanie comme pays livrable.

## Vérification

- **`verificateur` : OK.**
  - `lint:container`, `lint:twig`, `lint:yaml` et `lint:translations` passent.
  - La boucle `debug:translation` de la CI ne trouve aucune clé manquante.
  - PHPStan : aucune erreur.
  - PHPUnit : **671 tests, 4996 assertions**.
- **`auditeur-securite`** : aucune faille.
- **Base de dev** : fixtures rechargées par le lot 2. `/ro`, `/ro/catalogue`, `/ro/panier`, `/ro/connexion` et `/ro/inscription` répondent 200 en roumain. Le worker a été redémarré.

## Mémoire

`.claude/MEMORY.md` mis à jour : décisions (choix de l'étape 16), point de reprise, à faire (relecture du roumain, parcours `ro` complets).

## Message de commit proposé

```
feat: langue roumaine (ro) et livraison en Roumanie (étape 16)
docs: ADR 0010, documentation et plan de l'étape 16 (roumain, livraison en Roumanie)
```
