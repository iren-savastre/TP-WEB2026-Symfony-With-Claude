# Étape 18 — Vérification de l'adresse e-mail à l'inscription

- **Date** : 2026-12-10 10:10
- **Branche** : feature/18-verification-email

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, choix soumis à l'utilisateur, retouches de l'ADR 0012, de `vps-preprod.md` et de la documentation d'architecture, rédaction de la fiche |
| architecte | opus | ADR 0012 (« Proposé ») : mécanisme, effet d'un compte non vérifié, renvoi sans énumération, comptes existants et de démo, plan en 6 lots ; 9 points tranchés par l'utilisateur |
| dev-symfony | sonnet | bundle `symfonycasts/verify-email-bundle` 1.19, colonne `email_verified_at` et migration, `EmailVerifier`, `EmailVerificationMailer`, `EmailVerificationThrottle`, `EmailVerificationController`, refus du checkout (`EmailNotVerifiedException`), gabarits et traductions fr/en/nl/ro |
| testeur | sonnet | tests unitaires, d'intégration et fonctionnels (lien altéré, périmé, d'un autre compte, émis avant un changement d'adresse, limiteurs, transaction de l'inscription, fixtures), `UserFactory::unverified()`, compte de démo `nouveau@example.com` |
| auditeur-securite | opus | audit de l'étape : B2 de l'étape 17 fermé, aucun constat critique, haut ou moyen ; 4 constats bas (B1 à B4) et un défaut d'affichage du bouton « Renvoyer » |
| dev-symfony puis testeur | sonnet | correctifs d'audit : B1 (test de liaison du lien à l'hôte), B3 (limiteur `email_verification_daily`, 10 par jour), bouton « Envoi en cours… » ; suite complète 802 tests OK |
| verificateur | opus (surclassé, haiku prévu) | **OK** : lints, migrations, PHPStan, PHPUnit 802 tests ; 7 retouches de documentation non bloquantes, faites par la session principale |

**Échecs et reprises** : la session du 2026-12-09 s'est arrêtée après les correctifs d'audit, sans mise à jour de la mémoire ; état reconstitué le 2026-12-10 à partir de l'historique des sessions.

## Fichier(s) modifié(s)

- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié
- `README.md` — modifié
- `composer.json` — modifié
- `composer.lock` — modifié
- `symfony.lock` — modifié
- `config/bundles.php` — modifié
- `config/packages/csrf.yaml` — modifié
- `config/packages/framework.yaml` — modifié
- `config/packages/security.yaml` — modifié
- `config/packages/verify_email.yaml` — créé
- `config/reference.php` — modifié (régénéré)
- `docs/architecture/database-schema.md` — modifié
- `docs/architecture/overview.md` — modifié
- `docs/architecture/decisions/0012-verification-de-l-adresse-e-mail.md` — créé
- `docs/devops/vps-preprod.md` — modifié
- `migrations/Version20261209140631.php` — créé
- `src/Controller/Admin/UserCrudController.php` — modifié
- `src/Controller/CheckoutController.php` — modifié
- `src/Controller/EmailVerificationController.php` — créé
- `src/Controller/RegistrationController.php` — modifié
- `src/Entity/User.php` — modifié
- `src/Factory/UserFactory.php` — modifié
- `src/Service/Order/CheckoutService.php` — modifié
- `src/Service/Order/Exception/EmailNotVerifiedException.php` — créé
- `src/Service/Security/EmailVerificationException.php` — créé
- `src/Service/Security/EmailVerificationMailer.php` — créé
- `src/Service/Security/EmailVerificationResult.php` — créé
- `src/Service/Security/EmailVerificationThrottle.php` — créé
- `src/Service/Security/EmailVerifier.php` — créé
- `src/Service/Security/UserRegistration.php` — modifié
- `src/Story/AppStory.php` — modifié
- `templates/account/index.html.twig` — modifié
- `templates/checkout/email_not_verified.html.twig` — créé
- `templates/email_verification/_resend_form.html.twig` — créé
- `templates/emails/email_verification.html.twig` — créé
- `templates/emails/email_verification.txt.twig` — créé
- `translations/emails+intl-icu.fr.yaml` — modifié
- `translations/emails+intl-icu.en.yaml` — modifié
- `translations/emails+intl-icu.nl.yaml` — modifié
- `translations/emails+intl-icu.ro.yaml` — modifié
- `translations/messages+intl-icu.fr.yaml` — modifié
- `translations/messages+intl-icu.en.yaml` — modifié
- `translations/messages+intl-icu.nl.yaml` — modifié
- `translations/messages+intl-icu.ro.yaml` — modifié
- `tests/Functional/Checkout/CommandeEmailNonVerifieTest.php` — créé
- `tests/Functional/Security/VerificationEmailLienTest.php` — créé
- `tests/Functional/Security/VerificationEmailRenvoiTest.php` — créé
- `tests/Integration/AppStoryTest.php` — modifié
- `tests/Integration/Order/CheckoutServiceEmailNonVerifieTest.php` — créé
- `tests/Integration/Security/EmailVerificationEnvoiTest.php` — créé
- `tests/Integration/Security/UserRegistrationTest.php` — modifié
- `tests/Support/LiensVerificationEmailTrait.php` — créé
- `tests/Unit/Entity/UserVerificationEmailTest.php` — créé
- `documentation-dev/2026-12-10_10-10_Etape-18-verification-de-l-adresse-e-mail.md` — créé

## Résumé des changements

- À l'inscription, un e-mail de vérification part dans la langue de la requête (sans prénom, contexte en scalaires seulement), avec un lien signé valable 24 h.
- Le lien n'est accepté que si l'on est connecté au compte concerné ; il ne connecte jamais personne et répond par une redirection avec `Referrer-Policy: no-referrer`. Il est invalide si l'adresse a changé entre-temps ou s'il est rejoué sur un autre hôte.
- Un compte non vérifié peut se connecter mais ne peut pas commander (page `checkout/email_not_verified`, 403, et `EmailNotVerifiedException` dans `CheckoutService`).
- Renvoi du lien depuis « Mon compte » seulement (POST, CSRF stateless), limité à 3 par heure et 10 par jour par compte ; un refus d'un limiteur ne consomme pas l'autre.
- La migration ajoute `email_verified_at` et marque vérifiés les comptes existants ; compte de démo non vérifié `nouveau@example.com`.
- Audit : B1 et B3 corrigés, B2 (jeton dans les journaux en cas d'erreur) et B4 (un e-mail par inscription) acceptés ; `TRUSTED_HOSTS` exact exigé dans `vps-preprod.md`.
- ADR 0012 accepté ; schéma de base, vue d'ensemble, README et PLAN mis à jour.

## Raison

Fermer le constat B2 de l'audit de l'étape 17 : sans vérification, un compte créé avec l'adresse d'un tiers faisait envoyer à ce tiers les e-mails de commande.

## Vérification

`verificateur` : **OK** (2026-12-10). `lint:container`, `lint:twig`, `lint:yaml`, `lint:translations`, `debug:translation --only-missing` (en, nl, ro), `composer validate --strict`, migrations 3/3 et `schema:validate`, migration et fixtures rejouées sur une base jetable, PHPStan niveau 6 sans erreur, PHPUnit **802 tests, 7703 assertions**. Les 7 retouches de documentation qu'il a relevées sont faites (sans effet sur le code, hors ordre d'un `use` dans `EmailVerificationMailer`).

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » (étape 18), « Décisions » (choix de l'étape 18, roumain validé), « Points ouverts » (ligne sur l'absence de vérification d'e-mail corrigée).

## Message de commit proposé

```
feat: vérification de l'adresse e-mail à l'inscription (étape 18, ADR 0012) ; commande refusée tant que l'adresse n'est pas vérifiée
```
