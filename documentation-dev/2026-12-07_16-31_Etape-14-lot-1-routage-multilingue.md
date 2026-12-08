# Étape 14 — Conception des traductions (ADR 0008) et lot 1 : routage multilingue

- **Date** : 2026-12-07 16:31
- **Branche** : feature/14-traductions

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Recueil des décisions utilisateur (langue en préfixe d'URL, interface seule, e-mails dans la langue du client), orchestration, rédaction de la fiche |
| architecte | opus | ADR 0008 (proposé), plan en 6 lots, étape 14 dans `PLAN.md`, 2 lignes de « Décisions » dans `MEMORY.md` |
| dev-symfony | sonnet | Lot 1 : préfixe `/{_locale}` (fr\|en\|nl), redirection de `/` selon `Accept-Language`, `access_control` préfixés, sélecteur de langue, `hreflang` ; vérifié par curl |
| testeur | sonnet | ≈ 153 URL des tests réécrites en `/fr/...` (15 fichiers), test de redirection de `/` |
| verificateur | haiku | Verdict OK |

**Échecs et reprises** : `RootController` sans `#[AsController]` → 500 sur `/` (corrigé par dev-symfony) ; nouveau test de `/` d'abord en échec (le client de test envoie `Accept-Language: en-us` par défaut, en-tête explicite ajouté).

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0008-traduction-de-l-interface-et-langue-en-prefixe-d-url.md` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `config/packages/framework.yaml` — modifié
- `config/packages/security.yaml` — modifié
- `config/packages/translation.yaml` — modifié
- `config/routes.yaml` — modifié
- `config/routes/ux_live_component.yaml` — modifié
- `config/services.yaml` — modifié
- `src/Controller/RootController.php` — créé
- `src/Enum/AppLocale.php` — créé
- `src/Twig/LocaleExtension.php` — créé
- `templates/base.html.twig` — modifié
- `tests/Functional/Account/CommandesClientTest.php` — modifié
- `tests/Functional/Admin/AdminCommandesTest.php` — modifié
- `tests/Functional/Admin/AdminStockTest.php` — modifié
- `tests/Functional/Cart/PanierPageTest.php` — modifié
- `tests/Functional/Catalog/ImagesLiipImagineTest.php` — modifié
- `tests/Functional/CatalogueTest.php` — modifié
- `tests/Functional/Checkout/ValidationCommandeTest.php` — modifié
- `tests/Functional/Payment/PaiementCsrfDoubleSubmitTest.php` — modifié
- `tests/Functional/Payment/PaiementFactifTest.php` — modifié
- `tests/Functional/Security/AccesTest.php` — modifié
- `tests/Functional/Security/AdminRememberMeTest.php` — modifié
- `tests/Functional/Security/ConnexionTest.php` — modifié
- `tests/Functional/Security/InscriptionTest.php` — modifié
- `tests/Integration/Payment/FakePaymentGatewayTest.php` — modifié
- `tests/Unit/EventSubscriber/LoginTimingEqualizerSubscriberTest.php` — modifié
- `documentation-dev/2026-12-07_16-31_Etape-14-lot-1-routage-multilingue.md` — créé

## Résumé des changements

- **ADR 0008** : langue en préfixe d'URL (chemins non traduits), `/admin` non préfixé et en français, interface seule traduite (YAML, clés sémantiques, domaines `messages+intl-icu`, `validators`, `emails+intl-icu`), enums `TranslatableInterface`, `PriceFormatter` entier par langue, `customer_order.locale` et e-mail via `TemplatedEmail::locale()` ; plan en 6 lots.
- **Routage** : `enabled_locales: [fr, en, nl]`, paramètre `app.locales`, enum `AppLocale` ; contrôleurs du front importés sous `/{_locale}` (sans défaut), Live Components sous `/{_locale}/_components` (défaut `fr`) ; `/admin`, `/media/cache`, `/_profiler`, `/_wdt`, `/_error` non préfixés ; anciennes URL → 404.
- **`/`** : 302 vers la langue préférée du navigateur (`fr` par défaut), `Vary: Accept-Language`, sans session ni cookie.
- **Sécurité** : `access_control` `^/(fr|en|nl)/commande`, `/paiement`, `/mon-compte/commandes`, `/mon-compte` (mêmes exigences qu'avant) ; login/logout par noms de route.
- **Interface** : `<html lang>`, en-tête `Content-Language`, sélecteur de langue conservant route, paramètres et query string (`data-turbo="false"`), `hreflang` x3 + `x-default`.

## Raison

Étape 14 de `PLAN.md` (traductions fr/en/nl), décisions de l'utilisateur du 2026-12-07. Le lot 1 pose le routage et aligne le contrat d'URL des tests avant le passage des textes en clés (lot 2).

## Vérification

`verificateur` : **OK** — `lint:container` dev, test et prod ; `lint:twig` (25) ; `lint:yaml` (32) ; PHPStan 0 erreur ; PHPUnit 463 tests, 1603 assertions.
Non vérifié à la main : mise à jour du panier Live dans un navigateur (couverte par les tests Live) ; sécurité du paiement testée par curl avec un UUID valide.

## Mémoire

`.claude/MEMORY.md` : « Décisions » complétées par `architecte` ; Point de reprise mis à jour à la fin de l'étape.

## Message de commit proposé

```
feat: routage multilingue fr/en/nl (préfixe /{_locale}, redirection de /, sélecteur de langue) et ADR 0008
```
