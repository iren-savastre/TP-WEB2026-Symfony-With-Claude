# 0008 — Traduction de l'interface (fr, en, nl) et langue en préfixe d'URL

- **Statut :** **Accepté le 2026-12-09** (proposé le 2026-12-07 ; étape 14, branche `feature/14-traductions`, mis en œuvre et fusionné dans `main` par la PR n° 4). **Amendé par l'ADR 0010** (2026-12-09) : ajout du roumain `ro` (pluriels `few`, diacritiques à virgule, format des prix et des dates) et précision sur la portée de `debug:translation --only-missing` (§8) ; le reste de la décision est inchangé.
- **Date :** 2026-12-07
- **Auteur :** agent `architecte`

## Contexte

L'étape 0 a retenu trois langues : français (par défaut), anglais, néerlandais. Le 2026-12-07, l'utilisateur a tranché :

1. la langue figure **en préfixe d'URL** du front public (`/fr/...`, `/en/...`, `/nl/...`) ; le back-office `/admin` reste en français, sans préfixe ;
2. seule **l'interface** est traduite (menus, boutons, formulaires, messages de validation et flash, titres, états affichés des enums) ; les noms et descriptions des produits et des catégories restent tels que saisis : **aucun changement du modèle produit** ;
3. l'**e-mail de confirmation** part dans la langue du client, mémorisée au moment de la commande, alors qu'il est envoyé de façon asynchrone (Messenger, service `worker`).

État de départ : `framework.default_locale: fr`, aucun fichier dans `translations/`, textes français écrits en dur dans les gabarits, les `FormType`, les contrôleurs (16 `addFlash`), les contraintes de validation et les méthodes `label()` des enums `OrderStatus`, `ProductCondition`, `InstrumentFamily`, `ProductSort`. Le filtre Twig `price` formate en français sans `float` ; les dates utilisent `|date('d/m/Y à H:i')`. Les tests fonctionnels appellent environ 150 URL littérales non préfixées.

Composants disponibles sans nouvelle dépendance : `symfony/translation`, `symfony/intl` (noms de pays localisés), `TemplatedEmail::locale()` et `LocaleSwitcher` (Twig Bridge 7.4 : `BodyRenderer` rend le gabarit dans la locale portée par l'e-mail, et `LocaleSwitcher` positionne aussi `\Locale::getDefault()`, les services `kernel.locale_aware` et le paramètre `_locale` du contexte du routeur).

## Décision

### 1. Langues et configuration

- Enum `App\Enum\AppLocale: string` (`Fr = 'fr'`, `En = 'en'`, `Nl = 'nl'`) : **seule liste de référence** côté PHP.
- `framework.enabled_locales: [fr, en, nl]`, `default_locale: fr`, `translator.fallbacks: [fr]`, `set_content_language_from_locale: true`.
- Paramètre `app.locales: 'fr|en|nl'` (exigence de route et motifs `access_control`). Un test vérifie que `AppLocale::cases()`, `enabled_locales` et `app.locales` coïncident.
- **`set_locale_from_accept_language` reste désactivé** : il changerait la langue de `/admin` et des routes techniques selon le navigateur (EasyAdmin a ses propres traductions).

### 2. Routage

- **Préfixe `/{_locale}`** (exigence `%app.locales%`) sur toutes les routes du front public, importées depuis `src/Controller/` en excluant `src/Controller/Admin/`. Pas de valeur par défaut pour `_locale` sur ces routes (sinon `path('app_home', {_locale: 'fr'})` générerait `/`, variable finale égale au défaut omise). Option `trailing_slash_on_root: false` : l'accueil est `/fr`, `/en`, `/nl`.
- **Chemins non traduits** : `/en/catalogue`, `/nl/panier`, `/en/mon-compte`. Les noms de route ne changent pas, ce qui permet de traduire les chemins plus tard (routes localisées) sans toucher aux gabarits.
- **`/`** (route `app_root`, non préfixée, déclarée avant l'import préfixé) : redirection **302** vers `app_home` dans la langue choisie par `Request::getPreferredLanguage(['fr', 'en', 'nl'])` (Accept-Language, `fr` si aucune ne correspond), avec `Vary: Accept-Language`. Pas de cookie ni de session (le pare-feu est `lazy` ; aucune session ouverte pour un visiteur anonyme).
- **Préfixées** (pages affichées) : accueil, catalogue, fiche produit, panier, connexion, inscription, déconnexion (POST), mon compte, commandes, checkout, paiement factice, **et les Live Components** (`/{_locale}/_components`, avec `defaults: {_locale: fr}` sans risque car la variable n'est pas en fin de chemin) : sans préfixe, les re-rendus du panier repasseraient en français.
- **Non préfixées** : `/admin` (EasyAdmin, français), `/media/cache` (LiipImagine), `/_profiler`, `/_wdt`, `/_error`, `/uploads/products` et `/healthz` (servis par nginx), futur webhook Stripe.
- Les anciennes URL sans préfixe répondent **404** (site non public : aucune redirection héritée).
- Contexte du routeur : dans une requête, `LocaleListener` fournit `_locale` (y compris sous `/admin`, où le lien « Retour au site » mène à `/fr`) ; hors requête, seul `LocaleSwitcher` le fournit. Toute génération d'URL du front hors requête doit donc passer par `LocaleSwitcher::runWithLocale()`.

### 3. Sécurité

- Motifs `access_control` réécrits : `^/(%app.locales%)/commande`, `^/(%app.locales%)/paiement`, `^/(%app.locales%)/mon-compte/commandes`, `^/(%app.locales%)/mon-compte` ; `^/admin` inchangé.
- Défense en profondeur : chaque contrôleur protégé porte son `#[IsGranted]` (déjà le cas de `CheckoutController`, `FakePaymentController`, `AccountOrderController`, `AccountController`) ; une erreur de motif ne doit pas ouvrir l'accès.
- `form_login` et `logout` gardent les noms de route (`app_login`, `app_logout`, `app_home`) : redirections générées dans la langue courante. Le CSRF stateless (cookie de double-submit, contrôleur Stimulus `csrf-protection`) ne dépend pas du chemin.

### 4. Sélecteur de langue et `hreflang`

- Extension Twig `App\Twig\LocaleExtension` : URL de la page courante dans une autre langue (route et paramètres de route courants, chaîne de requête conservée, `_locale` remplacé) ; repli sur `app_home` si la route courante n'a pas de `_locale` (page d'erreur).
- Sélecteur dans `base.html.twig` : liens libellés dans leur propre langue (« Français », « English », « Nederlands », non traduits), attributs `hreflang` et `lang`, `aria-current` sur la langue active, `data-turbo="false"` (rechargement complet, pour que `<html lang>` soit mis à jour).
- `<html lang="{{ app.request.locale }}">` ; `<link rel="alternate" hreflang="…">` absolus pour les trois langues et `x-default` vers `/`.

### 5. Fichiers et clés de traduction

- **YAML** (comme le reste de la configuration) dans `translations/`, **clés sémantiques** en anglais `snake_case` hiérarchisées (`nav.catalog`, `catalog.filter.family`, `enum.order_status.paid`, `flash.payment.accepted`, `format.datetime`). Le catalogue **français est la référence** et doit être complet (il sert aussi au back-office).
- Domaines :
  - `messages+intl-icu.{fr,en,nl}.yaml` : interface, formulaires, flash, enums, formats ; paramètres ICU (`{reference}`, pluriels) ;
  - `validators.{fr,en,nl}.yaml` : messages des contraintes, **sans** ICU (les contraintes utilisent `{{ compared_value }}`, incompatible avec la syntaxe ICU) ;
  - `emails+intl-icu.{fr,en,nl}.yaml` : objet et corps des e-mails ;
  - `security` : traductions fournies par Symfony (erreurs de connexion), non dupliquées.
- **Enums affichées** (`OrderStatus`, `ProductCondition`, `InstrumentFamily`, `ProductSort`) : implémentent `Symfony\Contracts\Translation\TranslatableInterface` (clé `enum.<enum>.<valeur>`) ; les méthodes `label()` sont **supprimées** (une seule source de vérité) et leurs usages (EasyAdmin, `OrderTransitions`) passent par le traducteur (locale `fr` sous `/admin`).
- **Flash du front** : `TranslatableMessage` (clé + paramètres), affichés par `{{ message|trans }}`. Les exceptions métier dont le message est montré au client exposent une clé et des paramètres ; le contrôleur construit le `TranslatableMessage` (une exception n'est jamais stockée en session). Les flash du back-office restent des chaînes françaises.
- Formulaires : libellés en clés (`label: 'checkout.field.city'`) ; noms de pays de `CheckoutType` dans la langue de la requête (`choice_translation_locale` supprimé).
- Les URL et leurs paramètres ne sont pas traduits (`?famille=bucium`, `?tri=prix-croissant`).

### 6. Formats localisés

- **Prix** : service `App\Service\Money\PriceFormatter` (`LocaleAwareInterface`, donc suivi par `LocaleSwitcher`), utilisé par le filtre `price` (signature inchangée : `int` en centimes, locale facultative). **Arithmétique entière uniquement** (`intdiv`, `%`), séparateurs et position du symbole décrits par locale (fr `1 234,56 €`, en `€1,234.56`, nl `€ 1.234,56`).
- **Dates** : `|date('format.datetime'|trans)` avec un format PHP par langue dans `messages` (aucune nouvelle dépendance).

### 7. Langue de la commande et e-mail

- `Order` reçoit une colonne **`locale`** : `VARCHAR(5) NOT NULL DEFAULT 'fr'`, `enumType: AppLocale`, défaut `fr` déclaré dans le mapping (`options: ['default' => 'fr']`) pour que `doctrine:schema:validate` reste vert. Les commandes existantes deviennent `fr`.
- Valeur fixée **une fois, à la création** : paramètre du constructeur `Order::__construct(AppLocale $locale = AppLocale::Fr)`, sans setter (comme le reste de l'instantané de commande, ADR 0003). `CheckoutService::placeOrder()` reçoit la locale explicitement ; `CheckoutController` la tire de la requête (`AppLocale::tryFrom($request->getLocale()) ?? AppLocale::Fr`).
- **Pas de langue préférée sur `User`** pour l'instant : aucun e-mail hors commande n'existe. Ajout simple plus tard si besoin (réinitialisation de mot de passe, etc.).
- `OrderPaidSubscriber` : `TemplatedEmail::locale($order->getLocale()->value)` ; l'objet est traduit par `TranslatorInterface::trans('order_confirmation.subject', […], 'emails', $locale)`. La locale voyage **dans le `TemplatedEmail` sérialisé** (champ `locale` de `SendEmailMessage`) : aucun message Messenger propre. Où que le rendu ait lieu (requête de paiement ou `worker`), `BodyRenderer` l'exécute via `LocaleSwitcher::runWithLocale()` : textes, prix, dates et liens (`/nl/mon-compte/commandes/…`) sont dans la langue de la commande, même si le client a changé de langue entre le checkout et le paiement.
- Les futurs e-mails liés à la commande (expédition, remboursement) réutiliseront `Order::getLocale()`.
- **Note (étape 17, ADR 0011 §3 et §8)** : l'e-mail est désormais construit par `OrderMailer` (même locale, même objet, même rendu). Le contexte du `TemplatedEmail` ne contient plus l'entité `Order` mais une vue en valeurs simples `OrderEmailView` : l'e-mail est sérialisé non rendu dans `messenger_messages`, et l'entité y copiait le graphe Doctrine chargé, hash du mot de passe compris (audit de sécurité de l'étape 17, M1). Règle : aucune entité dans le contexte d'un e-mail mis en file.

### 8. Contrôle des traductions

- Test PHPUnit de **parité des catalogues** (filet principal) : pour chaque domaine, mêmes clés en fr, en et nl, aucune valeur vide, mêmes paramètres ICU ; chaque cas des enums traduisibles a sa clé dans les trois langues (les clés dynamiques échappent à l'extraction).
- CI : `lint:yaml translations/`, `lint:translations` (syntaxe ICU), puis `debug:translation en --only-missing` et `debug:translation nl --only-missing` (code de sortie non nul si une clé utilisée manque ; comportement à valider à la mise en place).
- `translation:extract --dump-messages fr` sert au contrôle, **jamais `--force`** sur les fichiers maintenus à la main (réécriture complète, commentaires perdus).

## Conséquences

- Toutes les URL du front changent : les tests fonctionnels sont réécrits avec le préfixe `/fr` (URL littérales conservées, car elles testent le contrat d'URL) dans le **même lot** que le routage ; des tests en `en` et `nl` s'y ajoutent.
- L'extraction des textes français vers des clés se fait d'abord **à rendu français identique** : les tests existants (en français) servent de filet de non-régression avant l'ajout de l'anglais et du néerlandais.
- Une migration (`customer_order.locale`), sans effet sur l'instantané produit.
- `/admin` reste en français par construction (pas de préfixe, pas de détection Accept-Language).
- Coût de maintenance : toute nouvelle chaîne d'interface exige trois traductions (garde-fou : test de parité et CI).
- Risques : motifs `access_control` (atténué par `#[IsGranted]` et des tests d'accès dans chaque langue) ; génération d'URL du front hors requête sans `_locale` (atténué par `LocaleSwitcher`) ; helper de test des Live Components (atténué par le défaut `_locale: fr` de leur import).
- Alternatives écartées :
  - **chemins traduits** (`/en/catalog`, `/nl/winkelwagen`, routes localisées `name.fr`/`name.en`) : motifs `access_control` à multiplier par langue, plus de risques et de tests, gain limité pour une boutique de démonstration ; reste possible plus tard sans changer les noms de route ;
  - **langue en session ou en cookie sans préfixe** : URL non partageables, pas de `hreflang`, cache HTTP ambigu ; écarté par l'utilisateur ;
  - **détection Accept-Language globale** (`set_locale_from_accept_language`) : traduirait `/admin` et les routes techniques selon le navigateur ;
  - **clés = texte source français** : toute retouche du français casse l'anglais et le néerlandais sans erreur visible (le repli masque l'absence) ;
  - **XLIFF** : plus verbeux, sans outil de traduction externe prévu ; YAML est cohérent avec la configuration ;
  - **`format_currency` / `format_datetime` (`twig/intl-extra`)** : nouvelle dépendance, `float` à l'appel, et sortie ICU variable selon la version (CI Ubuntu et image Docker), donc tests fragiles ;
  - **langue préférée sur `User`** à la place de `Order` : la langue d'achat doit rester figée avec la commande ; `User` sans usage actuel ;
  - **message Messenger propre portant la locale** : redondant avec `TemplatedEmail::locale()`, déjà sérialisé.

## Amendement du 2026-12-10 (ADR 0013)

La règle « seule l'interface est traduite » (§ Contexte, point 2) est levée pour le **contenu du catalogue** : noms et descriptions des produits, noms des catégories, traduits en en, nl, ro dans une colonne JSON `translations` (français dans les colonnes existantes, repli sur le français). Les chemins d'URL restent non traduits ; le filtre `?categorie=` garde le slug français. Les marques ne sont pas traduites. Voir l'ADR 0013.
