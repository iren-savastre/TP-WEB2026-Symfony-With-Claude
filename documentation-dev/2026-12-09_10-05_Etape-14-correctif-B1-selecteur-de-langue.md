# Étape 14 : correctif B1, le sélecteur de langue ignore les paramètres réservés

- **Date** : 2026-12-09 10:05
- **Branche** : feature/14-traductions

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Correctif et test (point B1 de l'audit `auditeur-securite` du 2026-12-09), vérification complète, rédaction de la fiche |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `src/Twig/LocaleExtension.php` — modifié
- `tests/Functional/Traductions/LanguesFrontTest.php` — modifié
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié
- `documentation-dev/2026-12-09_10-05_Etape-14-correctif-B1-selecteur-de-langue.md` — créé

## Résumé des changements

- `locale_url()` ne recopie plus les clés de la query string commençant par `_`. Ce sont les paramètres réservés du routeur, `_fragment` notamment. Les autres paramètres (`famille`, `tri`, `page`…) sont conservés.
- Nouveau test `testLeSelecteurDeLangueGardeLaQueryStringSansLesParametresReserves`. Il appelle `/fr/catalogue?famille=piano&_fragment=piege&_locale=nl` et vérifie :
  - le lien du sélecteur : `/en/catalogue?famille=piano` ;
  - le lien `hreflang="nl"` : `http://localhost/nl/catalogue?famille=piano`.
- Le test échoue sans le correctif (`/en/catalogue?famille=piano#piege`) et passe avec.
- `PLAN.md` : ajout de l'étape 15 (changement d'instruments, choix de l'utilisateur).

## Raison

Point B1 de l'audit (gravité basse) : un lien piégé ajoutait une ancre arbitraire aux liens du sélecteur et aux balises `hreflang`. L'utilisateur a demandé de le corriger avant la pull request. B2 (`|raw` dans l'e-mail) reste ouvert.

## Vérification

Session principale (même périmètre que `verificateur`) :
- PHPStan : aucune erreur ;
- PHPUnit complet : **OK (589 tests, 4001 assertions)**.

## Mémoire

`.claude/MEMORY.md` : point de reprise, B1 noté corrigé, décision sur les instruments.

## Message de commit proposé

```
fix: le sélecteur de langue ne recopie plus les paramètres réservés de la query string (audit étape 14, B1)
```
