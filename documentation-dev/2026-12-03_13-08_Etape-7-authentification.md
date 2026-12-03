# Étape 7 — Authentification et durcissement après audit

- **Date** : 2026-12-03 13:08
- **Branche** : feature/07-authentification

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | Orchestration, tri des constats d'audit, correction d'une dépréciation PHPUnit dans un test, fiche, mise à jour de `.claude/MEMORY.md` et `PLAN.md` |
| dev-symfony | sonnet | Connexion, déconnexion, inscription, mon compte, rôles, throttling, remember_me, locale `fr` ; 56 tests OK |
| testeur | sonnet | 33 cas de test de l'authentification ; bug 500 sur champs vides à l'inscription trouvé et corrigé ; 86 tests OK (2 ignorés) |
| auditeur-securite | opus | Audit en lecture seule : 0 critique, 0 élevée, 3 moyennes (M1-M3), 5 faibles (F1-F5) |
| dev-symfony | sonnet | Corrections M1, M2, F1 à F4 + tests de non-régression ; 94 tests OK |
| devops | sonnet | Correction M3 : en-têtes de sécurité nginx, masquage de `X-Powered-By` |
| verificateur | haiku | Lints, composer validate/audit, PHPUnit, routes, HTTP et en-têtes, contrôles statiques : OK, avec 2 réserves non bloquantes |

**Échecs et reprises** : aucun échec d'agent.
- Réserve de `verificateur` : 1 dépréciation PHPUnit (`with()` sans `expects()`) dans `LoginTimingEqualizerSubscriberTest`. Corrigée par la session principale ; les tests unitaires repassent sans dépréciation.
- Autre réserve de `verificateur` : l'en-tête `Server: nginx/1.27.5` reste exposé. C'est un point ouvert, voir plus bas.

## Fichier(s) modifié(s)

- `composer.json` — modifié
- `composer.lock` — modifié
- `config/reference.php` — modifié (régénéré automatiquement)
- `config/packages/security.yaml` — modifié
- `config/packages/translation.yaml` — modifié
- `config/packages/framework.yaml` — modifié
- `src/Controller/SecurityController.php` — créé
- `src/Controller/RegistrationController.php` — créé
- `src/Controller/AccountController.php` — créé
- `src/Dto/RegistrationData.php` — créé
- `src/Form/RegistrationType.php` — créé
- `src/Service/Security/UserRegistration.php` — créé
- `src/Service/Security/RegistrationThrottle.php` — créé
- `src/Service/Security/EmailAlreadyUsedException.php` — créé
- `src/EventSubscriber/LoginTimingEqualizerSubscriber.php` — créé
- `templates/base.html.twig` — modifié
- `templates/security/login.html.twig` — créé
- `templates/security/register.html.twig` — créé
- `templates/security/register_too_many.html.twig` — créé
- `templates/account/index.html.twig` — créé
- `assets/styles/app.css` — modifié
- `tests/Functional/Security/AccesTest.php` — créé
- `tests/Functional/Security/ConnexionTest.php` — créé
- `tests/Functional/Security/InscriptionTest.php` — créé
- `tests/Integration/Security/UserRegistrationTest.php` — créé
- `tests/Unit/EventSubscriber/LoginTimingEqualizerSubscriberTest.php` — créé
- `tests/Unit/Dto/RegistrationDataTest.php` — créé
- `docker/nginx/security-headers.conf` — créé
- `docker/nginx/default.conf` — modifié
- `docker/php/php.ini` — modifié
- `compose.yaml` — modifié
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

**Authentification**
- **Routes** : `app_login` GET|POST `/connexion`, `app_logout` POST `/deconnexion`, `app_register` GET|POST `/inscription`, `app_account` GET `/mon-compte`.
- **Configuration de `security.yaml`** :
  - provider entité (`email`), `form_login` avec CSRF, logout avec CSRF ;
  - `login_throttling` à 5 essais par 15 min (paquet `symfony/rate-limiter`) ;
  - `remember_me` sur 14 jours, invalidé au changement de mot de passe ou d'e-mail ;
  - `role_hierarchy` : ROLE_ADMIN hérite de ROLE_USER ;
  - `access_control` : `^/admin` pour ROLE_ADMIN, `^/mon-compte` pour ROLE_USER.
- **Inscription** : `RegistrationType`, DTO `RegistrationData` et service `UserRegistration`.
  - Mot de passe de 12 caractères minimum, vérifié par `NotCompromisedPassword` (désactivé en test).
  - ROLE_USER forcé, connexion automatique et message de bienvenue.
  - Pas de vérification d'e-mail.
- **CSRF** : mode stateless du squelette, avec le contrôleur Stimulus `csrf-protection`. La déconnexion se fait par un formulaire POST dans l'en-tête.
- **Locale** : `default_locale` passe de `en` à `fr`.

**Corrections de l'audit**
- **M1** : l'abonné `LoginTimingEqualizerSubscriber` calcule un hachage factice quand l'utilisateur est inconnu. Le hash factice est mémorisé dans `cache.app`.
  - Avant : 0,045 s pour un e-mail inconnu, 0,45 s pour un e-mail connu.
  - Après : environ 0,44 s dans les deux cas.
- **M2** : le limiteur `registration` accepte 10 envois par heure et par IP. Au-delà, l'inscription répond 429 avec `Retry-After` et une page en français. Le message « compte déjà existant » est conservé, et le risque d'énumération est accepté tant qu'il n'y a pas de vérification d'e-mail.
- **M3** : nginx envoie `X-Frame-Options DENY`, `nosniff`, `Referrer-Policy`, une CSP `frame-ancestors 'none'` et une `Permissions-Policy`. `X-Powered-By` est masqué (`expose_php = Off` et `fastcgi_hide_header`).
- **F1** : la déconnexion n'accepte plus que POST (GET répond 405).
- **F2** : `#[IsGranted('ROLE_USER')]` est posé sur `AccountController`.
- **F3** : l'e-mail est normalisé dans le DTO. Un doublon SQL donne une erreur de formulaire (422) au lieu d'une erreur 500.
- **F4** : `form_errors(form)` est affiché dans l'inscription.

**Bug corrigé par `testeur`**
- Un champ vide à l'inscription donnait une erreur 500 (`null` affecté à une propriété `string`).
- Correction : `empty_data` dans le formulaire et un hook `set` dans le DTO.

## Raison

Module « Comptes » du cahier des charges : inscription, connexion, déconnexion et rôles, avec mots de passe hachés et CSRF. C'est un prérequis de la commande, qui est réservée aux clients connectés.

## Vérification

`verificateur` : **OK**
- `lint:container`, `lint:twig` (9 fichiers) et `lint:yaml` passent.
- `docker compose config`, `composer validate` et `composer audit` (aucune vulnérabilité) passent.
- PHPUnit : 94 tests, 429 assertions, 2 ignorés. Ce sont les tests `/admin`, qui attendent l'étape 11.
- HTTP :
  - les en-têtes de sécurité sont présents et `X-Powered-By` est absent ;
  - `/mon-compte` en anonyme répond 302 vers `/connexion` ;
  - `GET /deconnexion` répond 405.

La dépréciation PHPUnit relevée a été corrigée ensuite ; les tests unitaires repassent (29 tests OK).

**Complément** : à la demande de l'utilisateur, la session principale a remis dans `config/packages/security.yaml` les commentaires d'origine du squelette, que `dev-symfony` avait supprimés. Aucune valeur n'a changé. `verificateur` (haiku) donne **OK** :
- `lint:yaml` et `lint:container` passent ;
- `debug:config security` est conforme ;
- `git diff HEAD` ne montre aucune perte de commentaire, hormis les deux règles d'exemple remplacées par les règles actives ;
- `tests/Functional/Security` : 31 tests, 2 ignorés.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire », « Points ouverts ».

## Message de commit proposé

```
feat: authentification (connexion, inscription, mon compte) et durcissement après audit

- security.yaml : provider entité, form_login + CSRF, logout POST, throttling, remember_me, rôles
- inscription : DTO + formulaire + service UserRegistration, limite 10/h/IP
- temps de réponse constant à la connexion (hachage factice si e-mail inconnu)
- en-têtes de sécurité nginx, X-Powered-By masqué
- locale par défaut fr ; tests fonctionnels, intégration et unitaires (94 tests)
```
