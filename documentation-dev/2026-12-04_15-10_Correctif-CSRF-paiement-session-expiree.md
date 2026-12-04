# Correctif : « Votre session de paiement a expiré » à chaque paiement

- **Date** : 2026-12-04 15:10
- **Branche** : feature/11-back-office

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | Diagnostic (log `dev.log`, lecture de `SameOriginCsrfTokenManager`), correctif d'une ligne dans le gabarit, contre-épreuve (tests en échec sans le correctif), fiche |
| testeur | sonnet | 2 fichiers de tests de non-régression (scénario de session marquée « double-submit » + garde-fou sur les gabarits) — OK (26 tests ciblés) |
| verificateur | haiku | Cache, lints, PHPUnit complet — OK |

**Échecs et reprises** : aucun. Diagnostic fait par la session principale plutôt que par `debogueur` (cause trouvée directement dans le journal).

## Fichier(s) modifié(s)

- `templates/payment/fake_gateway.html.twig` — modifié
- `tests/Functional/Payment/PaiementCsrfDoubleSubmitTest.php` — créé
- `tests/Functional/Security/JetonsCsrfStatelessGabaritsTest.php` — créé
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Cause : le jeton `fake_payment` est stateless (`config/packages/csrf.yaml`). La connexion valide son jeton par double-submit (cookie + champ, script `csrf_protection_controller.js`), ce que Symfony mémorise en session ; ensuite, il refuse le repli sur l'en-tête Origin (protection anti-rétrogradation). Le champ `_token` du formulaire de paiement ne portait pas `data-controller="csrf-protection"`, seul moyen pour le script de le repérer (sinon `name="_csrf_token"`) : aucun double-submit → refus → flash « session expirée ». Journal : « CSRF validation failed: double-submit info was used in a previous request but is now missing ».
- Correctif : `data-controller="csrf-protection"` ajouté sur l'input hidden du jeton, avec commentaire Twig.
- Tests : rendu de l'attribut sur les 3 formulaires ; scénario fidèle (session marquée par un premier double-submit, puis paiement avec double-submit → `paid`, sans double-submit → message d'expiration, commande `pending_payment`) ; garde-fou qui parcourt `templates/` pour tout jeton de `stateless_token_ids`.
- Les tests fonctionnels ne voyaient pas le bug : le client de test n'exécute pas de JavaScript et ne marque donc jamais la session.

## Raison

Bug bloquant signalé par l'utilisateur : aucun paiement simulé n'aboutissait depuis le navigateur.

## Vérification

Contre-épreuve : sans le correctif, 2 tests échouent. `verificateur` : **OK** — lints (container, 24 Twig, 32 YAML) ; `bin/phpunit` : 364 tests, 1384 assertions, 0 échec, 0 ignoré.

## Mémoire

`.claude/MEMORY.md` : piège CSRF stateless ajouté aux Points ouverts (ligne « CSRF stateless »).

## Message de commit proposé

```
fix: paiement simulé refusé (« session expirée ») faute de double-submit CSRF, avec tests de non-régression
```
