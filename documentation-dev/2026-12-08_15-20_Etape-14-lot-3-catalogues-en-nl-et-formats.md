# Étape 14 — Lot 3 : catalogues anglais et néerlandais, prix, dates et pays localisés

- **Date** : 2026-12-08 15:20
- **Branche** : feature/14-traductions

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, relecture d'un extrait du catalogue néerlandais, rédaction de la fiche |
| dev-symfony | sonnet | Catalogues `en` et `nl` (3 domaines), `PriceFormatter`, clés de format de date, pays localisés, tests en `en` / `nl` |
| verificateur | haiku | Verdict OK |

**Échecs et reprises** : `verificateur` — premier lancement de PHPUnit sans aucune sortie (client `docker exec` bloqué, aucun processus PHPUnit dans le conteneur) ; après `docker compose restart php` et suppression de `app_test`, la relance a réussi. Même symptôme qu'au lot 2 : lié au lancement depuis Git Bash via `wsl.exe`, pas au code.

## Fichier(s) modifié(s)

- `translations/messages+intl-icu.en.yaml` — créé
- `translations/messages+intl-icu.nl.yaml` — créé
- `translations/validators.en.yaml` — créé
- `translations/validators.nl.yaml` — créé
- `translations/emails+intl-icu.en.yaml` — créé
- `translations/emails+intl-icu.nl.yaml` — créé
- `translations/messages+intl-icu.fr.yaml` — modifié
- `src/Service/Money/PriceFormatter.php` — créé
- `src/Twig/PriceExtension.php` — modifié
- `src/Twig/CountryExtension.php` — modifié
- `src/Form/CheckoutType.php` — modifié
- `templates/account/order_show.html.twig` — modifié
- `templates/account/orders.html.twig` — modifié
- `tests/Unit/Service/Money/PriceFormatterTest.php` — créé
- `tests/Unit/Twig/PriceExtensionTest.php` — modifié
- `tests/Integration/Traductions/FormatsLocalisesTest.php` — créé
- `tests/Functional/Traductions/LanguesFrontTest.php` — créé
- `tests/Functional/Cart/ComposantsLiveTest.php` — modifié
- `tests/Functional/Cart/ComposantsLiveLimitesTest.php` — modifié
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-08_15-20_Etape-14-lot-3-catalogues-en-nl-et-formats.md` — créé

## Résumé des changements

- **Catalogues `en` et `nl`** : mêmes clés et paramètres que `fr` dans `messages`, `validators` et `emails` (parité vérifiée par script) ; anglais britannique neutre (« Basket », « Postcode », « incl. VAT », « Dispatched »), néerlandais au vouvoiement (« Winkelwagen », « Bestelling afronden », « incl. btw », « Tweedehands ») ; pluriels ICU `one` / `other`, y compris là où le français écrit « minute(s) » / « exemplaire(s) ». Nom de la boutique et libellés du sélecteur de langue non traduits.
- **Prix** : `App\Service\Money\PriceFormatter` (`LocaleAwareInterface`, arithmétique entière, langue inconnue → `fr`) derrière le filtre `price` (locale facultative). fr `1 234,56 €` (U+202F pour les milliers, U+00A0 avant `€`, identique octet pour octet à l'ancien rendu), en `€1,234.56`, nl `€ 1.234,56` (U+00A0 après `€`) ; négatifs fr `-10,50 €`, en `€-10.50`, nl `€ -10,50`.
- **Dates** : clés `format.datetime` (fr `d/m/Y à H:i`, en `d/m/Y \a\t H:i`, nl `d-m-Y \o\m H:i`) et `format.datetime_short` (liste des commandes, sans « à ») ; l'e-mail ne contient pas de date.
- **Pays** : `country_label` dans la locale courante (`Countries::getName()`), `choice_translation_locale` retiré de `CheckoutType`.
- **Tests** : formateur de prix dans les trois langues, rendu Twig des formats via `LocaleSwitcher`, accueil `/fr` `/en` `/nl` (`<html lang>`, textes), prix du catalogue en `en` / `nl`, pays du checkout dans les trois langues. Les helpers de test des composants Live fixent désormais `_locale=fr` sur la requête factice (une `Request` nue vaut `en`, ce que le repli sur `fr` masquait jusqu'ici) ; aucun texte attendu modifié.

## Raison

Lot 3 de l'étape 14 (ADR 0008 §5 et §6) : rendre le front utilisable en anglais et en néerlandais, avec des prix, dates et pays au format de chaque langue, sans changer le rendu français.

## Vérification

`verificateur` : **OK** — `lint:container` dev et test ; `lint:twig` (25) ; `lint:yaml config/ translations/` (41) ; `lint:translations` (fr, en, nl) ; `debug:translation --only-missing` : 22 messages en fr, en et nl, identiques (contraintes d'entités du back-office et `_undefined` des bundles) ; PHPStan 0 erreur ; PHPUnit complet 526 tests, 1744 assertions (4 min 12 s). Rendu vérifié par curl : `/en` `€34.90`, `/nl` `€ 34,90`, `/fr/catalogue` `34,90 €`.
Non vérifié à la main : relecture complète des traductions par un locuteur natif.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » et « Points ouverts » mis à jour.

## Message de commit proposé

```
feat: catalogues en et nl, prix, dates et pays localisés (étape 14, lot 3)
```
