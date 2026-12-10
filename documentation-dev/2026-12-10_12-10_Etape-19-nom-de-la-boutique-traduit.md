# Étape 19 — Nom de la boutique traduit

- **Date** : 2026-12-10 12:10
- **Branche** : feature/19-nom-boutique-traduit

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, noms validés par l'utilisateur (roumain compris), note d'amendement de l'ADR 0011, rédaction de la fiche |
| dev-symfony | opus (surclassé, sonnet prévu) | clé `brand.name` traduite dans les 4 catalogues, source unique ; `app.shop_name` et la globale Twig `shop_name` supprimés ; gabarits, flash de bienvenue et deux mailers branchés sur `brand.name` ; README, vue d'ensemble, note d'amendement de l'ADR 0009 |
| testeur | opus (surclassé, sonnet prévu) | `NomBoutiqueTraduitTest` créé ; tests des e-mails et des mailers adaptés (expéditeur, objet, contexte, rendu après sérialisation comme dans le worker) ; 824 tests OK |
| verificateur | opus (surclassé, haiku prévu) | **OK** : lints, `debug:translation` par langue et par domaine, PHPUnit 824 tests, PHPStan ; 2 remarques non bloquantes (amendement de l'ADR 0011 complété ; redémarrer le worker après fusion) |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `config/services.yaml` — modifié
- `config/packages/twig.yaml` — modifié
- `src/Controller/RegistrationController.php` — modifié
- `src/Service/Order/OrderMailer.php` — modifié
- `src/Service/Security/EmailVerificationMailer.php` — modifié
- `templates/base.html.twig` — modifié
- `templates/home/index.html.twig` — modifié
- `translations/messages+intl-icu.fr.yaml` — modifié
- `translations/messages+intl-icu.en.yaml` — modifié
- `translations/messages+intl-icu.nl.yaml` — modifié
- `translations/messages+intl-icu.ro.yaml` — modifié
- `tests/Functional/Traductions/NomBoutiqueTraduitTest.php` — créé
- `tests/Functional/Traductions/LanguesFrontTest.php` — modifié
- `tests/Integration/Order/EmailsSuiviLangueTest.php` — modifié
- `tests/Integration/Security/EmailVerificationEnvoiTest.php` — modifié
- `tests/Unit/EventSubscriber/OrderPaidSubscriberTest.php` — modifié
- `tests/Unit/EventSubscriber/OrderStatusEmailSubscriberTest.php` — modifié
- `tests/Unit/Service/Order/OrderMailerTest.php` — modifié
- `README.md` — modifié
- `docs/architecture/overview.md` — modifié
- `docs/architecture/decisions/0009-familles-flute-de-pan-et-bucium.md` — modifié (note d'amendement)
- `docs/architecture/decisions/0011-e-mails-de-suivi-de-commande.md` — modifié (note d'amendement)
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-10_12-10_Etape-19-nom-de-la-boutique-traduit.md` — créé

## Résumé des changements

- Nom traduit : fr « Souffle des Carpates », en « Breath of the Carpathians », nl « Adem van de Karpaten », ro « Suflul Carpaților » (ț à virgule), dans la clé `brand.name` du domaine `messages`, seule source.
- Site : en-tête, `<title>`, pied de page, accueil et flash de bienvenue dans la langue de la page.
- E-mails : `OrderMailer` (langue de la commande) et `EmailVerificationMailer` (langue de la requête) traduisent le nom à la construction ; la même chaîne sert à l'expéditeur `From`, à l'objet et au contexte `shopName` (scalaire, ADR 0011).
- Back-office : reste en français (testé).

## Raison

Choix de l'utilisateur (2026-12-09) : une boutique multilingue doit présenter son nom dans la langue du visiteur ; roumain validé le 2026-12-10.

## Vérification

`verificateur` : **OK** (2026-12-10). `lint:container`, `lint:twig`, `lint:yaml`, `lint:translations`, `debug:translation --only-missing` (en, nl, ro × messages, validators, emails), PHPUnit **824 tests, 7926 assertions**, PHPStan sans erreur. Après fusion : `docker compose restart worker` (constructeurs des mailers modifiés).

## Mémoire

`.claude/MEMORY.md` : « Point de reprise », « À faire » (tâche cochée), « Décisions » (nom traduit, source `brand.name`).

## Message de commit proposé

```
feat: nom de la boutique traduit sur le site et dans les e-mails (fr, en, nl, ro) ; back-office en français
```
