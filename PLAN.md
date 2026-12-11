# Plan pour bien débuter

[Retour à l'accueil](README.md)

Feuille de route conseillée par Claude pour faire avancer le projet, de la stack Docker jusqu'à la préproduction.
Chaque étape indique l'agent à utiliser (voir `.claude/models.md`) et se termine par un passage de `verificateur`.

> **Méthode conseillée pour chaque étape**
> 1. Créer une branche dédiée (ex. : `feature/03-docker`) — Claude ne crée ni branche ni commit.
> 2. `/clear` avant de commencer : une étape = une conversation propre.
> 3. Pour une étape structurante, passer en mode plan (`Shift+Tab`) ou demander l'agent `architecte` avant de coder.
> 4. Terminer par `verificateur`, relire le `git diff`, puis committer soi-même.
> 5. Vérifier qu'une note a bien été ajoutée dans `documentation-dev/` et que `.claude/MEMORY.md` est à jour.

---

## Étape 0 — Décisions et préalables

Ces choix bloquent la suite du projet (modèle de données, fixtures, textes) : **à trancher avant l'étape 4**.

- [x] Choisir la **famille d'instruments** : clarinettes et pianos (instruments et matériel) — voir `README.md`.
- [x] Définir le **public cible** : passionnés de musique et collectionneurs d'instruments rares.
- [x] Lister les **langues étrangères** de la future traduction : anglais et néerlandais.
- [x] Reporter ces décisions dans `.claude/MEMORY.md` (section « Décisions ») et dans `CLAUDE.md` §1 (fait le 2026-12-01).
- [x] Ajouter un `.gitattributes` (fins de ligne LF).
- [x] Mettre à jour le « Point de reprise » de `.claude/MEMORY.md` (fait le 2026-12-01, branche `feature/01-choice-instruments`).

**Poste de dev** (voir `PREREQUIS.md`) — vérifié le 2026-12-01 :

- [x] WSL2 avec Ubuntu 22.04 (`PREREQUIS.md` recommande 24.04 ; 22.04 fonctionne, car le projet tourne dans Docker).
- [x] PHP 8.5.12 (CLI), Composer 2.11.2 et Symfony CLI 5.22.2 installés dans WSL.
- [ ] Extensions PHP `intl`, `mbstring`, `xml`, `pdo_mysql` : **absentes** du PHP CLI de WSL (seulement pour l'outillage local, le conteneur `php` aura les siennes).
- [x] Docker Desktop avec intégration WSL (Docker 29.10.1, Compose v5.8.1).
- [ ] Git : `core.autocrlf` **non défini** (à régler : `git config --global core.autocrlf input`).
- [x] Clé SSH présente (`~/.ssh/id_rsa.pub`).
- [x] Projet cloné dans `/home/webdev/...` (système de fichiers Linux).
- [x] Claude Code installé et connecté.
- [ ] Ports : `8000` et `8025` libres, mais **`8080` occupé par Apache** et **`3306` par un MariaDB local** dans WSL. Arrêter ces services (`sudo service apache2 stop`, `sudo service mariadb stop`) ou changer les ports dans `compose.yaml` avant l'étape 1.

## Étape 1 — Stack Docker de dev

**Agent :** `devops` (Sonnet)

- [x] `compose.yaml` avec les 5 services : `nginx`, `php` (8.5-fpm), `database` (MariaDB 11.4), `phpmyadmin`, `mailer` (Mailpit).
- [x] Dossier `docker/` : `Dockerfile` PHP (extensions `intl`, `pdo_mysql`, `gd`, `zip`, `opcache`, Composer ; utilisateur UID/GID 1000), configuration Nginx.
- [x] Volumes persistants pour la base, healthcheck MariaDB.
- [x] Ports : site `8000`, phpMyAdmin `8080`, Mailpit `8025`, surchargeables par variables (`NGINX_PORT`, `PHPMYADMIN_PORT`, `MAILPIT_PORT`). MariaDB n'est pas publié sur l'hôte. Sur ce poste, 8080 est pris par Apache : lancer avec `PHPMYADMIN_PORT=8081`.
- [x] Attention WSL : travailler dans le système de fichiers Linux (`/home/...`), pas dans `/mnt/c/...` (performances et droits).
- [x] Vérification : `docker compose up -d --build` puis `docker compose ps` (tous les services `healthy` / `running`) — `verificateur` OK le 2026-12-01.

## Étape 2 — Squelette Symfony 7.4 LTS

**Agent :** `dev-symfony` (Sonnet)

- [x] Générer le squelette `--webapp` **dans le conteneur `php`** (Symfony 7.4.25, Doctrine ORM 3.8, PHPUnit 13.4 ; configuration Docker des recettes Flex désactivée : `extra.symfony.docker = false`).
- [x] Configurer `.env` / `.env.local` : `DATABASE_URL` (MariaDB 11.4), `MAILER_DSN` (Mailpit).
- [x] Vérifier que `http://localhost:8000` affiche la page d'accueil Symfony.
- [x] Ne jamais committer `.env.local` ni de secrets.
- [x] Relever la contrainte `"php": ">=8.2"` de `composer.json` à `>=8.5` (fait avec l'étape 3).

## Étape 3 — Installation des bundles

**Agent :** `dev-symfony` (Sonnet)

- [x] `vich/uploader-bundle` 3.0, `liip/imagine-bundle` 2.19 (configurés à la main : recettes contrib non appliquées ; mapping `products`, filtres `product_thumb` et `product_detail`, driver `gd`)
- [x] `easycorp/easyadmin-bundle` (v5.10)
- [x] `symfony/ux-twig-component`, `symfony/ux-live-component`, `symfony/ux-turbo` (3.8)
- [x] `symfony/workflow` (7.4 ; `order_process` à configurer à l'étape 9)
- [x] En `--dev` : `doctrine/doctrine-fixtures-bundle` 4.3, `zenstruck/foundry` 2.17
- [x] Lints : `lint:container`, `lint:twig`, `lint:yaml` (via `verificateur`) — OK le 2026-12-03.

## Étape 4 — Modèle de données

**Agents :** `architecte` (Opus) → `dev-symfony` → `migrations` → `verificateur`

- [x] Faire concevoir le schéma par `architecte` (et le documenter dans `docs/architecture/database-schema.md`, ADR 0001 à 0004).
- [x] Entités : `User`, `Category`, `Product`, `Order` (table `customer_order`, adresse `ShippingAddress` embarquée), `OrderItem`. Classification : option B (enum `InstrumentFamily` + `Category`) ; champs collection : marque, année, état (`ProductCondition`).
- [x] Règles à respecter (CLAUDE.md §4.1) :
  - UUIDv7 pour `Product`, `Order`, `User` ;
  - montants en **centimes (`int`)**, jamais de `float` ;
  - `imageFilename` en `VARCHAR(255)`, jamais de BLOB ;
  - `OrderItem` = snapshot immuable (`productName`, `productImage`, `unitPriceInCents`).
- [x] Enum `App\Enum\OrderStatus` (BackedEnum).
- [x] Migrations uniquement (`make:migration` + `doctrine:migrations:migrate`), jamais de `schema:update --force` — `Version20261203103825`, appliquée.
- [x] Tests unitaires des entités (17 tests) — `verificateur` OK le 2026-12-03.
- [x] Base de test `app_test` : script d'init `docker/database/init/10-test-database.sh` (agent `devops`, étape 5).

## Étape 5 — Données de démo

**Agent :** `testeur` (Sonnet) — propriétaire des factories / stories Foundry

- [x] Factories Foundry pour chaque entité, avec des données réalistes pour la famille d'instruments choisie.
- [x] Story de démo (`AppStory` : 8 catégories, 37 produits, 5 utilisateurs, 7 commandes) + `doctrine:fixtures:load -n`.
- [x] Quelques images de démo dans `public/uploads/products/` (sources versionnées dans `src/DataFixtures/images/`, copiées par la story) — `verificateur` OK le 2026-12-03 (21 tests).

## Étape 6 — Catalogue (front public)

**Agent :** `dev-symfony` (Sonnet)

- [x] Layout Twig de base (AssetMapper, zéro Node.js).
- [x] Liste des produits (filtres, tri, pagination), page détail (URL avec UUID), miniatures LiipImagine.
- [x] Contrôleurs maigres : la logique va dans des services / repositories — `verificateur` OK le 2026-12-03 (56 tests).

## Étape 7 — Authentification

**Agents :** `dev-symfony` → `auditeur-securite` (Opus)

- [x] Inscription, connexion, déconnexion, rôles `ROLE_USER` / `ROLE_ADMIN`.
- [x] Protection CSRF, hachage des mots de passe, contrôle d'accès — audit `auditeur-securite` traité (M1-M3, F1-F4), `verificateur` OK le 2026-12-03 (94 tests).

## Étape 8 — Panier (Symfony UX Live)

**Agents :** `architecte` (si besoin) → `dev-symfony` → `testeur`

- [x] `App\Service\CartService` (session, paires `[productUuid => quantity]`).
- [x] `AddToCartButtonComponent` et `CartLiveComponent` (`#[AsLiveComponent]`), **aucun `fetch()` manuel** — plus `CartCounterComponent` dans l'en-tête.
- [x] Tests unitaires du `CartService` (et composants Live, page panier) — `verificateur` OK le 2026-12-03 (141 tests).

## Étape 9 — Commande et workflow `order_process`

**Agents :** `architecte` (Opus) → `dev-symfony` → `testeur`

- [x] `state_machine` `order_process` : `cart` → `pending_payment` → `paid` → `shipped` (+ `cancelled`, `refunded`) — ADR 0005.
- [x] Création de la commande depuis le panier, avec snapshot des `OrderItem`, dans une transaction (`CheckoutService`).
- [x] Interdiction de `$order->setStatus(...)` direct : uniquement des transitions (marking store `OrderStatusMarkingStore`, ADR 0004).
- [x] Vérifier avec `workflow:dump order_process` — `verificateur` OK le 2026-12-03 (289 tests).

## Étape 10 — Paiement factice

**Agents :** `dev-symfony` → `testeur` → `auditeur-securite`

- [x] `PaymentGatewayInterface` + implémentation factice.
- [x] `FakePaymentController` avec 3 boutons : Succès (`pay`), Échec (flash + retour checkout), Abandon (`cancelled`).
- [x] `EventSubscriber` sur `workflow.order_process.completed.pay` : décrémentation du stock + email de confirmation (visible dans Mailpit, via le service `worker`).
- [x] Tests fonctionnels des 3 scénarios — audit traité (course au paiement corrigée), `verificateur` OK le 2026-12-04 (340 tests).

## Étape 11 — Back-office EasyAdmin

**Agent :** `admin-crud` (Haiku), `dev-symfony` si logique métier

- [x] Dashboard + CRUD `Product` (upload d'image via Vich), `User`, `Order` (lecture seule + transitions de workflow).
- [x] Accès réservé à `ROLE_ADMIN`.

## Étape 12 — Qualité, sécurité et documentation

**Agents :** `testeur`, `auditeur-securite`, `redacteur-docs`

- [x] Couverture de tests sur les parties critiques (panier, commande, paiement, stock).
- [x] Audit de sécurité complet (uploads, CSRF, contrôle d'accès, secrets).
- [x] Rédiger `docs/architecture/overview.md`, `docs/devops/docker-setup.md`, ADR dans `docs/architecture/decisions/`.
- [x] Optionnel : ajouter PHPStan et PHP-CS-Fixer (à décider et noter dans `MEMORY.md`) — PHPStan niveau 6 seul.

## Étape 13 — CI et préproduction

**Agents :** `auditeur-securite` → `devops` → `verificateur`

- [x] GitHub Actions : installation, lints, migrations sur une base de test, PHPUnit à chaque push / pull request (`.github/workflows/ci.yml`, plus build de l'image prod ; à confirmer au premier push).
- [ ] Déploiement sur VPS de préproduction (`docs/devops/vps-preprod.md`) — préparé (image prod, `compose.prod.yaml`, procédure), pas de VPS pour l'instant.

## Étape 14 — Traductions (fr, en, nl)

**Agents :** `architecte` → `dev-symfony` + `testeur` → `migrations` → `devops` → `auditeur-securite` → `verificateur` (ADR 0008)

- [x] Conception : ADR 0008 (langue en préfixe d'URL, interface seule, e-mail dans la langue de la commande).
- [x] Lot 1 — Routage `/{_locale}` (front public, Live Components), `/` → langue du navigateur, `access_control`, sélecteur de langue, `hreflang` ; URL des tests passées en `/fr`.
- [x] Lot 2 — Textes français extraits en clés (`messages`, `validators`, `emails`), enums `TranslatableInterface`, flash `TranslatableMessage` : rendu français identique.
- [x] Lot 3 — Catalogues anglais et néerlandais, prix et dates localisés, pays localisés.
- [x] Lot 4 — `Order.locale` (migration) et e-mail de confirmation dans la langue de la commande.
- [x] Lot 5 — CI : `lint:translations`, `debug:translation --only-missing` (en, nl) ; tests de parité des catalogues et parcours en `en` / `nl`.
- [x] Revue `auditeur-securite` (motifs `access_control`) puis `verificateur` — 2026-12-09 : aucune faille critique, haute ni moyenne (2 basses notées dans `.claude/MEMORY.md`) ; `verificateur` OK (588 tests).

## Étape 15 — Nouveaux instruments : flûte de Pan et bucium

**Agents :** `architecte` → `dev-symfony` + `testeur` → `redacteur-docs` → `auditeur-securite` → `verificateur`

- [x] Conception : amender l'ADR 0002 et la décision de l'étape 0 (flûte de Pan et bucium **remplacent** clarinettes et pianos) ; catégories des deux familles.
- [x] Enum `InstrumentFamily` (`pan_flute`, `bucium`), libellés fr/en/nl.
- [x] Données de démo : environ 25 produits, ateliers fictifs, une photo libre par produit (`CREDITS.md`).
- [x] Tests adaptés, textes du site et documentation (`README.md`, `docs/architecture/overview.md`).

## Étape 16 — Langue roumaine (ro) et livraison en Roumanie

**Agents :** `architecte` (amendement ADR 0008) → `dev-symfony` + `testeur` → `devops` (CI) → `verificateur`

- [x] `AppLocale::Ro`, `enabled_locales`, `app.locales` ; sélecteur « Română », redirection de `/` selon Accept-Language.
- [x] Catalogues `messages`, `validators`, `emails` en roumain ; prix et dates au format roumain.
- [x] **Relecture des traductions roumaines par l'utilisateur** (`var/relecture-ro.md`) — validées telles quelles le 2026-12-09 ; `ro` ajouté aux parcours complets d'inscription et de commande.
- [x] Livraison : Roumanie (`RO`) ajoutée aux pays de livraison (FR, BE, LU, NL, RO).
- [x] CI : `ro` dans le contrôle des traductions ; parcours de test en `ro` ; test de parité.

## Étape 17 — E-mails au client : commande expédiée, remboursée, annulée

**Agents :** `architecte` → `dev-symfony` + `testeur` → `auditeur-securite` → `verificateur`

- [x] Conception (ADR 0011, accepté) : déclencheurs (événements du workflow `order_process`), envoi asynchrone par Messenger, langue de la commande.
- [x] E-mails « expédiée », « remboursée », « annulée » (HTML et texte), en fr, en, nl, ro.
- [x] Tests : un e-mail par transition, dans la langue de la commande ; aucun e-mail pour les autres transitions.
- [x] Relecture des nouvelles traductions roumaines par l'utilisateur (validées telles quelles).
- [x] Audit de sécurité : M1 (entité et hash du mot de passe sérialisés dans `messenger_messages`) corrigé par `OrderEmailView` et `User::__serialize()` ; B1 (test d'échappement) ajouté ; contexte d'`OrderMailer` contrôlé à l'exécution.

## Étape 18 — Vérification de l'adresse e-mail à l'inscription

**Agents :** `architecte` → `dev-symfony` + `testeur` → `auditeur-securite` → `verificateur`

- [x] Conception (ADR 0012, accepté le 2026-12-10) : mécanisme, effet d'un compte non vérifié, renvoi du lien, comptes existants et de démo.
- [x] Lien de vérification par e-mail (4 langues), champ en base et migration.
- [x] Tests ; audit (origine : audit étape 17, B2) : B1 et B3 corrigés (liaison à l'hôte testée, 10 renvois par jour), B2 et B4 acceptés ; roumain relu par l'utilisateur.

## Étape 19 — Nom de la boutique traduit

**Agents :** `dev-symfony` + `testeur` → `verificateur`

- [x] Nom traduit (fr « Souffle des Carpates », en « Breath of the Carpathians », nl « Adem van de Karpaten », ro « Suflul Carpaților », roumain relu par l'utilisateur) : clé `brand.name`, seule source ; site dans la langue de la page, e-mails dans la langue de l'e-mail, back-office en français.
- [x] Tests (824 OK) et vérification.

## Étape 20 — Sections « Découvrir » de l'accueil et 5 produits de plus

**Agents :** recherche de photos → `dev-symfony` + `testeur` → `verificateur`

- [x] Sections « Découvrir le bucium » et « Découvrir la flûte de Pan » : texte, photo libre créditée, lien vers le catalogue filtré, 4 langues (roumain relu par l'utilisateur).
- [x] 5 produits de démo de plus (27 au total), photos Wikimedia Commons créditées dans `CREDITS.md`.
- [x] Tests (846 OK) et vérification.

## Étape 21 — Page « Crédits photos » et pages d'erreur

**Agents :** `dev-symfony` + `testeur` → `verificateur`

- [x] Page « Crédits photos » traduite (lien dans le pied de page), source unique `config/photo_credits.yaml`.
- [x] Pages d'erreur 404 / 403 / 500 personnalisées et traduites, sans détail technique.
- [x] Tests (884 OK) et vérification ; roumain relu par l'utilisateur.

## Étape 22 — Contenu du catalogue traduit (ADR 0013)

**Agents :** `architecte` → `dev-symfony` + `migrations` + `admin-crud` → `testeur` → `verificateur`

- [x] Conception (ADR 0013), choix validés par l'utilisateur.
- [x] Textes en/nl/ro des 27 produits et 5 catégories (roumain relu par l'utilisateur).
- [x] Colonne JSON `translations`, migration, lecture sur le site, back-office, snapshot `OrderItem` dans la langue de la commande.
- [x] Tests et vérification (`verificateur` OK, 935 tests ; audit : B1 corrigé, B2 accepté).

**Fin des fonctionnalités** : code figé après l'étape 22 (décision de l'utilisateur, 2026-12-11). Reste : parcours d'achat vérifié à la main, préparation de la soutenance.

## Étape 23 — Couleur indigo de l'en-tête et du pied de page

- [x] En-tête et pied de page en bleu indigo `#2b3a55`, texte crème (choix de l'utilisateur, 2026-12-11) ; contraste vérifié.

## Plus tard

- [ ] Passerelle Stripe en mode test (composant `Webhook`), derrière `PaymentGatewayInterface`.
- [x] Expédition simulée (transition `shipped`) et remboursements (`refunded`) — boutons du back-office depuis l'étape 11 (`AdminOrderTransitions`).
- [ ] Idées écartées de l'étape 17 (2026-12-09) : remboursement par la passerelle (`PaymentGatewayInterface::refund()`), numéro de suivi et transporteur, remise en stock au remboursement (contraire à l'ADR 0006).
- [ ] Production.

---

## Conseils d'utilisation de Claude Code

- **Une étape = une branche = une conversation.** `/clear` entre deux tâches pour économiser le contexte.
- **Planifier avant de coder** pour les étapes 4, 8, 9 et 10 : mode plan ou agent `architecte`.
- **Toujours relire le `git diff`** avant de committer : Claude ne committe jamais.
- **Toutes les commandes passent par le conteneur** : `docker compose exec php ...`.
- **Ne pas inventer** ce qui n'est pas décidé (famille d'instruments, public cible) : le noter dans `MEMORY.md` dès que c'est tranché.
- **`/code-review`** avant chaque pull request, **`/context`** si une session devient lente.
