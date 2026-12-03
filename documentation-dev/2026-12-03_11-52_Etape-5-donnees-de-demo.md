# Étape 5 — Données de démo (Foundry) et base de test

- **Date** : 2026-12-03 11:52
- **Branche** : feature/05-modele-donnees

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | Orchestration (devops et testeur en parallèle), rédaction de la fiche, mise à jour de `.claude/MEMORY.md` et `PLAN.md` |
| devops | sonnet | Base `app_test` et droits de l'utilisateur `app` : script d'init MariaDB versionné, appliqué une fois sur le volume existant ; migration en env test appliquée ; 17 tests OK |
| testeur | sonnet | Factories Foundry (5 entités), story de démo clarinettes/pianos, images de démo, chargement des fixtures, test d'intégration ; 21 tests OK |
| verificateur | haiku | Lints, `docker compose config`, `doctrine:schema:validate` (dev et test), chargement des fixtures, PHPUnit, contrôles statiques : OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `docker/database/init/10-test-database.sh` — créé
- `compose.yaml` — modifié
- `src/Factory/UserFactory.php` — créé
- `src/Factory/CategoryFactory.php` — créé
- `src/Factory/ProductFactory.php` — créé
- `src/Factory/OrderFactory.php` — créé
- `src/Factory/OrderItemFactory.php` — créé
- `src/Story/AppStory.php` — modifié
- `src/DataFixtures/AppFixtures.php` — modifié
- `src/DataFixtures/images/accessoire.jpg` — créé
- `src/DataFixtures/images/banquette.jpg` — créé
- `src/DataFixtures/images/bec-anches.jpg` — créé
- `src/DataFixtures/images/clarinette-basse.jpg` — créé
- `src/DataFixtures/images/clarinette-la.jpg` — créé
- `src/DataFixtures/images/clarinette-sib.jpg` — créé
- `src/DataFixtures/images/etui.jpg` — créé
- `src/DataFixtures/images/metronome.jpg` — créé
- `src/DataFixtures/images/piano-droit.jpg` — créé
- `src/DataFixtures/images/piano-queue.jpg` — créé
- `tests/Integration/AppStoryTest.php` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- **Base de test** : le script `docker/database/init/10-test-database.sh` lit `MARIADB_DATABASE` et `MARIADB_USER`. Il crée `<base>_test` et accorde `ALL PRIVILEGES` sur le motif `<base>\_test%` (couvre aussi les suffixes ParaTest). Il est monté sur `/docker-entrypoint-initdb.d` et ne s'exécute seul que sur un volume neuf (cas non testé). Sur un volume existant, la commande ponctuelle à lancer est `docker compose exec -T database bash /docker-entrypoint-initdb.d/10-test-database.sh`. Le conteneur `database` a été recréé sans toucher au volume.
- **Factories** (Foundry 2.17, `instantiateWith()`) :
  - `UserFactory` hashe le mot de passe et fournit `admin()`.
  - `OrderFactory` ajoute les lignes via `Order::addItem()`, qui calcule le snapshot et le total.
  - Le statut et les dates des commandes de démo sont posés par `ReflectionProperty` : l'entité n'a pas de `setStatus()` (ADR 0004). Ce contournement est réservé aux fixtures et aux tests, et documenté dans la factory.
- **Story `AppStory`** : 8 catégories, 37 produits (marques réelles, années de 1890 à 2009, états neuf/occasion/restauré, prix TTC en centimes), 5 utilisateurs et 7 commandes. Les statuts couverts : `cart`, `pending_payment`, `paid`, 2 `shipped`, `cancelled` et `refunded`, pour 13 lignes au total.
- **Images** : 10 JPEG générés avec GD, versionnés dans `src/DataFixtures/images/` et copiés par la story dans `public/uploads/products/`. Ce dossier reste ignoré par Git.
- **Comptes de démo** : `admin@example.com` (ROLE_ADMIN), `client@example.com` (ROLE_USER) et 3 autres clients, tous avec le mot de passe `password`. La connexion ne sera possible qu'à l'étape 7, car le provider et le firewall ne sont pas encore configurés.
- **Test d'intégration** `AppStoryTest` : volumes chargés, prix en `int` > 0, total de chaque commande égal à la somme des lignes, paniers sans adresse, dates des commandes expédiées.

## Raison

Fournir des données réalistes et réutilisables (factories partagées avec les tests) pour le catalogue et le back-office à venir, et débloquer les tests qui utilisent la base (`app_test` non créable jusqu'ici).

## Vérification

`verificateur` : **OK**
- `lint:container`, `lint:twig` et `lint:yaml` passent, ainsi que `docker compose config -q`.
- `doctrine:schema:validate` passe en env dev et en env test.
- `doctrine:fixtures:load -n` : 5 user, 8 category, 37 product, 7 customer_order, 13 order_item, et les 10 images sont en place.
- PHPUnit : 21 tests, 187 assertions.
- Contrôles statiques : `strict_types` présent partout, aucun `float`, aucun appel à `setStatus(`.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire » (base `app_test` et étape 5 cochées), « Points ouverts ».

## Message de commit proposé

```
feat: données de démo Foundry (clarinettes et pianos) et base de test app_test

- factories Foundry pour User, Category, Product, Order, OrderItem
- story de démo : 8 catégories, 37 produits, 5 utilisateurs, 7 commandes
- images de démo versionnées dans src/DataFixtures/images/, copiées au chargement
- script d'init MariaDB : base <base>_test et droits pour l'utilisateur applicatif
- test d'intégration de la story (invariants centimes et totaux)
```
