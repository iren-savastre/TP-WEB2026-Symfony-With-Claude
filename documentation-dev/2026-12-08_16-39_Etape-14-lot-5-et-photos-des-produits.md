# Étape 14 — Lot 5 (parité des catalogues, parcours en / nl, CI des traductions) et photos des produits de démonstration

- **Date** : 2026-12-08 16:39
- **Branche** : feature/14-traductions

Deux actions menées en parallèle sur des fichiers distincts, regroupées ici (même horodatage) mais à commiter séparément : **A. Lot 5** puis **B. Photos des produits**.

# A. Lot 5

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration ; correction d'un commentaire CI ; vérification finale (lints, `debug:translation`, PHPStan, PHPUnit complet) ; rédaction de la fiche |
| testeur | sonnet | Test de parité des catalogues, test des langues déclarées, enums étendus à fr/en/nl, 14 parcours en `en` / `nl` ; contraintes du back-office passées en clés `validators` |
| devops | sonnet | Étape CI « Contrôle des traductions », `lint:yaml translations/`, documentation |

**Échecs et reprises** : run complet de l'agent : 1 échec (`AppStoryTest`, image absente pour la housse), causé par la tâche « photos » menée en parallèle et corrigé dans celle-ci (voir la fiche des photos). Le commentaire CI attribuait à tort le domaine `_undefined` à KnpPaginator (absent du projet) : corrigé par la session principale. `verificateur` non lancé séparément : vérification complète faite par la session principale (voir plus bas).

## Fichier(s) modifié(s)

- `tests/Unit/Traductions/PariteCataloguesTest.php` — créé
- `tests/Integration/Traductions/LanguesDeclareesTest.php` — créé
- `tests/Functional/Traductions/ParcoursLanguesTest.php` — créé
- `tests/Unit/Enum/EnumsTraduisiblesTest.php` — modifié
- `src/Entity/User.php` — modifié
- `src/Entity/Category.php` — modifié
- `src/Entity/Product.php` — modifié
- `src/Dto/Admin/StockAdjustmentData.php` — modifié
- `translations/validators.fr.yaml` — modifié
- `translations/validators.en.yaml` — modifié
- `translations/validators.nl.yaml` — modifié
- `.github/workflows/ci.yml` — modifié
- `docs/devops/docker-setup.md` — modifié
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-08_16-39_Etape-14-lot-5-et-photos-des-produits.md` — créé

## Résumé des changements

- **Parité** (`PariteCataloguesTest`) : pour `messages+intl-icu`, `emails+intl-icu` et `validators`, mêmes clés en fr, en et nl (YAML aplatis), aucune valeur vide, mêmes paramètres (`{param}` ICU, pluriels compris ; `{{ param }}` pour `validators`). Vérifié par mutation (clé retirée du néerlandais, paramètre renommé : le test échoue).
- **Langues** (`LanguesDeclareesTest`) : `AppLocale` = `kernel.enabled_locales` = `app.locales`. **Enums** : chaque cas des 4 enums traduisibles contrôlé dans les trois langues.
- **Parcours** (`ParcoursLanguesTest`, 14 cas) : `access_control` dans les trois langues (anonyme redirigé vers `/{locale}/connexion`), inscription en `en` / `nl` (erreurs traduites), checkout invalide puis valide (`Order.locale`, flash et page de paiement traduits), paiement réussi.
- **Back-office** : les contraintes de `User`, `Category`, `Product` et `StockAdjustmentData` passent en clés `validators` (16 clés par langue ; `User` réutilise les clés `registration.*`) ; textes français inchangés.
- **CI** : `lint:yaml config/ translations/`, nouvelle étape « Contrôle des traductions » (`lint:translations`, puis `debug:translation en|nl --only-missing` sur les domaines `messages`, `validators`, `emails` ; les 8 messages `_undefined` viennent des gabarits d'EasyAdmin). Documentation dans `docs/devops/docker-setup.md` (`docs/devops/github-actions.md` n'existe pas).
- **Nuance** : `debug:translation --only-missing` sort en code 65 si un message n'existe dans aucun catalogue, mais le repli sur `fr` masque une clé absente seulement en `en` ou `nl` (code 0) : le vrai filet est le test de parité, comme le dit l'ADR 0008 §8 (sa phrase sur le code de sortie mérite une précision).

## Raison

Lot 5 de l'étape 14 (ADR 0008 §8) : empêcher qu'une chaîne d'interface soit ajoutée sans ses trois traductions, et couvrir les parcours dans une autre langue que le français.

## Vérification

Session principale (avec les modifications de la fiche des photos dans le même arbre) : `lint:container`, `lint:twig`, `lint:yaml config/ translations/`, `lint:translations` OK ; `debug:translation en|nl --only-missing` × 3 domaines : code 0 ; PHPStan 0 erreur ; PHPUnit complet **OK — 588 tests, 3996 assertions**, aucune notice ni dépréciation.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » et « Points ouverts » mis à jour.

## Message de commit proposé

```
test: parité des catalogues, parcours en/nl et contrôle des traductions en CI (étape 14, lot 5)
```

# B. Photos des produits de démonstration

Demande de l'utilisateur : remplacer les 10 images factices (fond brun + texte, générées par GD) par de vraies photos, **une photo différente par produit**.

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Cadrage (licences libres, crédits), vérification visuelle sur planches contact, remplacements, recadrage et mise au format 1200 × 800, adaptation d'`AppStory` et des tests, crédits contrôlés fichier par fichier, rechargement des fixtures |
| general-purpose | sonnet | Recherche sur Wikimedia Commons (API, User-Agent générique) : 35 photos sur 37 téléchargées et vérifiées, avec auteur, licence et page |

**Échecs et reprises** : deux photos presque identiques (même étui bordeaux) → la clarinette en la Buffet R13 reçoit une autre photo (Auckland Museum) ; la clarinette basse Buffet Prestige, introuvable par l'agent (HTTP 429), reprend la moitié gauche d'un montage déjà téléchargé ; la banquette réglable est recadrée sans les passants. Le fichier de métadonnées de l'agent contenait plusieurs entrées par produit : les crédits ont été établis en associant chaque photo finale à sa source par la taille exacte du fichier téléchargé. Aucune photo libre de housse de piano : produit laissé sans photo. `AppStoryTest` exigeait une image pour chaque produit : test réécrit.

## Fichier(s) modifié(s)

- `src/DataFixtures/images/anches-vandoren-rue-lepic.jpg` — créé
- `src/DataFixtures/images/anches-vandoren-v12.jpg` — créé
- `src/DataFixtures/images/banquette-concert-double.jpg` — créé
- `src/DataFixtures/images/banquette-reglable.jpg` — créé
- `src/DataFixtures/images/bec-selmer-vintage.jpg` — créé
- `src/DataFixtures/images/bec-vandoren-b45.jpg` — créé
- `src/DataFixtures/images/chiffon-microfibre.jpg` — créé
- `src/DataFixtures/images/clarinette-basse-buffet-prestige.jpg` — créé
- `src/DataFixtures/images/clarinette-basse-selmer-privilege.jpg` — créé
- `src/DataFixtures/images/clarinette-basse-yamaha-ycl221.jpg` — créé
- `src/DataFixtures/images/clarinette-buffet-e11.jpg` — créé
- `src/DataFixtures/images/clarinette-buffet-r13.jpg` — créé
- `src/DataFixtures/images/clarinette-buffet-tosca.jpg` — créé
- `src/DataFixtures/images/clarinette-la-buffet-r13.jpg` — créé
- `src/DataFixtures/images/clarinette-la-selmer-privilege.jpg` — créé
- `src/DataFixtures/images/clarinette-leblanc-symphonie.jpg` — créé
- `src/DataFixtures/images/clarinette-selmer-series10.jpg` — créé
- `src/DataFixtures/images/clarinette-selmer-vintage-1962.jpg` — créé
- `src/DataFixtures/images/clarinette-yamaha-ycl255.jpg` — créé
- `src/DataFixtures/images/etui-clarinette-basse.jpg` — créé
- `src/DataFixtures/images/etui-clarinette-double.jpg` — créé
- `src/DataFixtures/images/graisse-liege.jpg` — créé
- `src/DataFixtures/images/ligature-bg-argentee.jpg` — créé
- `src/DataFixtures/images/metronome-korg-numerique.jpg` — créé
- `src/DataFixtures/images/metronome-seth-thomas-1950.jpg` — créé
- `src/DataFixtures/images/metronome-wittner-acajou.jpg` — créé
- `src/DataFixtures/images/piano-droit-bechstein-116.jpg` — créé
- `src/DataFixtures/images/piano-droit-erard-1890.jpg` — créé
- `src/DataFixtures/images/piano-droit-pleyel-p118.jpg` — créé
- `src/DataFixtures/images/piano-droit-schimmel.jpg` — créé
- `src/DataFixtures/images/piano-droit-yamaha-u1.jpg` — créé
- `src/DataFixtures/images/piano-queue-bechstein-a190.jpg` — créé
- `src/DataFixtures/images/piano-queue-pleyel-1935.jpg` — créé
- `src/DataFixtures/images/piano-queue-steinway-b.jpg` — créé
- `src/DataFixtures/images/piano-queue-steinway-m-1927.jpg` — créé
- `src/DataFixtures/images/piano-queue-yamaha-c3x.jpg` — créé
- `src/DataFixtures/images/CREDITS.md` — créé
- `src/DataFixtures/images/accessoire.jpg` — supprimé
- `src/DataFixtures/images/banquette.jpg` — supprimé
- `src/DataFixtures/images/bec-anches.jpg` — supprimé
- `src/DataFixtures/images/clarinette-basse.jpg` — supprimé
- `src/DataFixtures/images/clarinette-la.jpg` — supprimé
- `src/DataFixtures/images/clarinette-sib.jpg` — supprimé
- `src/DataFixtures/images/etui.jpg` — supprimé
- `src/DataFixtures/images/metronome.jpg` — supprimé
- `src/DataFixtures/images/piano-droit.jpg` — supprimé
- `src/DataFixtures/images/piano-queue.jpg` — supprimé
- `src/Story/AppStory.php` — modifié
- `tests/Integration/AppStoryTest.php` — modifié
- `tests/Functional/Catalog/ImagesLiipImagineTest.php` — modifié

## Résumé des changements

- **36 photos** de Wikimedia Commons (domaine public, CC0, CC BY, CC BY-SA), une par produit, jamais la même deux fois ; JPEG 1200 × 800 (3:2), environ 110 Ko chacune (3,9 Mo au total) ; clarinettes photographiées à la verticale pivotées de 90° ; photos trop étroites ou carrées complétées par la couleur du bord (fond uni) ou un fond flou.
- **`CREDITS.md`** : fichier source, lien vers sa page Commons, auteur et licence pour chaque photo ; modifications et recadrages décrits (obligation des licences CC BY et CC BY-SA).
- **`AppStory`** : chaque produit pointe vers sa photo ; la housse de piano à queue n'a pas d'image (`null`, le site affiche « Pas de photo ») ; type du catalogue en `?string`.
- **Tests** : `AppStoryTest` vérifie maintenant que chaque produit a sa propre image, présente dans les sources versionnées, jamais partagée, sauf la liste explicite des produits sans photo ; `ImagesLiipImagineTest` utilise `clarinette-la-buffet-r13.jpg`.
- Fixtures de dev rechargées ; anciennes images factices retirées de `public/uploads/products/` (dossier ignoré par Git) et cache LiipImagine vidé ; miniature générée vérifiée (200, image/jpeg).

## Raison

Demande de l'utilisateur : un catalogue de démonstration crédible, avec une vraie photo différente pour chaque produit. Licences libres obligatoires, car le dépôt GitHub est public.

## Vérification

Même vérification complète que la partie A (même arbre de travail) : PHPUnit **588 tests, 3996 assertions, OK** ; lints et PHPStan OK.
Non fait : page « Crédits photos » sur le site (à prévoir si le site devient public) ; photos à la marque et au modèle exacts (beaucoup sont de la bonne marque mais d'un autre modèle, ou génériques).

## Message de commit proposé

```
feat: une vraie photo par produit de démonstration (Wikimedia Commons, licences libres, crédits)
```
