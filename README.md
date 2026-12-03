# TP-WEB2026-Symfony-With-Claude

Création d'un site d'e-commerce  sur les instruments de musique.
[Aller au journal](JOURNAL.md)

## Récapitulatif Docker

### Images utilisées

| Service | Image | Lien |
|---------|-------|------|
| `nginx` | `nginx:1.27-alpine` | [Docker Hub — nginx](https://hub.docker.com/_/nginx) |
| `php` | `php:8.5-fpm` (image construite via `docker/php/Dockerfile`) | [Docker Hub — php](https://hub.docker.com/_/php) |
| `database` | `mariadb:11.4` | [Docker Hub — mariadb](https://hub.docker.com/_/mariadb) |
| `phpmyadmin` | `phpmyadmin:5` | [Docker Hub — phpmyadmin](https://hub.docker.com/_/phpmyadmin) |
| `mailer` | `axllent/mailpit:latest` | [Docker Hub — mailpit](https://hub.docker.com/r/axllent/mailpit) |
| *(build php)* | `composer:2` (copie du binaire Composer) | [Docker Hub — composer](https://hub.docker.com/_/composer) |
| *(build php)* | `ghcr.io/mlocati/php-extension-installer` (installation des extensions PHP) | [GitHub — php-extension-installer](https://github.com/mlocati/docker-php-extension-installer) |

### Interfaces de dev

| Interface | Adresse |
|-----------|---------|
| Site Symfony (via Nginx) | http://localhost:8000 |
| phpMyAdmin | http://localhost:8080 (sur ce poste : http://localhost:8081, voir ci-dessous) |
| Mailpit (emails capturés) | http://localhost:8025 |

> Les ports sont modifiables par variables : `NGINX_PORT`, `PHPMYADMIN_PORT`, `MAILPIT_PORT`. Si le port 8080 est déjà pris (par exemple par un Apache local), lancer la stack avec `PHPMYADMIN_PORT=8081`. MariaDB n'est pas exposé sur l'hôte : passer par phpMyAdmin ou par `docker compose exec database`.

### Commandes disponibles

Toutes les commandes se lancent **dans un terminal WSL**, depuis la racine du projet (`/home/webdev/TP-WEB2026-Symfony-With-Claude`).

**Docker (stack)**

| Action | Commande |
|--------|----------|
| Construire et démarrer la stack | `docker compose up -d --build` |
| Démarrer avec phpMyAdmin sur 8081 | `PHPMYADMIN_PORT=8081 docker compose up -d` |
| État des services | `docker compose ps` |
| Suivre les logs (tous / un service) | `docker compose logs -f` / `docker compose logs -f php` |
| Redémarrer un service | `docker compose restart nginx` |
| Arrêter la stack | `docker compose down` |
| Arrêter **et effacer la base** (volume) | `docker compose down -v` ⚠️ irréversible |
| Vérifier `compose.yaml` | `docker compose config -q` |

**PHP et Composer (conteneur `php`)**

| Action | Commande |
|--------|----------|
| Ouvrir un shell dans le conteneur | `docker compose exec php bash` |
| Version de PHP / extensions | `docker compose exec php php -v` / `docker compose exec php php -m` |
| Version de Composer | `docker compose exec php composer --version` |
| Installer une dépendance | `docker compose exec php composer require <paquet>` |
| Installer une dépendance de dev | `docker compose exec php composer require --dev <paquet>` |
| Installer les dépendances du projet | `docker compose exec php composer install` |

**Base de données (conteneur `database`)**

| Action | Commande |
|--------|----------|
| Client MariaDB (identifiants de dev par défaut) | `docker compose exec database mariadb -u app -papp_dev_password app` |
| Vérifier la configuration Nginx | `docker compose exec nginx nginx -t` |

**Symfony** (disponible après l'étape 2, une fois le squelette généré)

| Action | Commande |
|--------|----------|
| Liste des commandes Symfony | `docker compose exec php php bin/console list` |
| Vider le cache | `docker compose exec php php bin/console cache:clear` |
| Créer une migration | `docker compose exec php php bin/console make:migration` |
| Appliquer les migrations | `docker compose exec php php bin/console doctrine:migrations:migrate -n` |
| Charger les données de démo | `docker compose exec php php bin/console doctrine:fixtures:load -n` |
| Linters (conteneur, Twig, YAML) | `docker compose exec php php bin/console lint:container`, `lint:twig templates/`, `lint:yaml config/` |
| Graphe du workflow de commande | `docker compose exec php php bin/console workflow:dump order_process` |
| Lancer tous les tests | `docker compose exec php php bin/phpunit` |
| Lancer un seul test | `docker compose exec php php bin/phpunit tests/Chemin/VersTest.php` ou `--filter nomDeLaMethode` |

## Projet instruments de musique

Choix de la famille ou des sortes d'instruments :

Les Clarinette et Piano

## Liste des commandes claudes

- [Complètes](https://github.com/WebDevCF2m2026/Cours-Claude-Code-novembre-2026/blob/main/README.md)
- [Résumé](RESUME.md)

## Prérequis à installer

[Prérequis à installer pour le projet](PREREQUIS.md)

## Plan pour bien débuter

[Plan pour débuter](PLAN.md)

# E-Commerce Sandbox (Symfony 7.4 LTS)

**Objectif** : Présentation d'une famille d'instruments de musique Les Clarinette et Piano Ce dépôt contient une plateforme e-commerce factice (sandbox / démonstrateur technique) construite avec **Symfony 7.4 LTS**.
L'objectif est de produire un code de qualité production (architecture propre, typage strict, transactions ACID) tout en simulant les processus externes lourds (paiement, expédition, emails).

**Public cible** : Passionnés de musique et collectionneurs d'instruments rares, vente de matériel pour Clarinette et  Piano

**Langue du projet** : Ce projet se fait entièrement en français : code (commentaires, messages de validation, noms de commits), documentation, et échanges. Par contre, il sera dans un second temps mis en dans des langues étrangères :
 anglais, 
 néerlandais

**Stack** : Symfony 7.4 LTS --webapp | PHP 8.5 | MariaDB 11.4 | Docker en development | ImportMap | AssetMapper | Symfony UX.

**Stack Docker de dev** : 

En `WSL` sous Windows 11, utilisation d'images Docker

5 services : `nginx`, `php` (8.5-fpm), `database` (MariaDB 11.4), `phpmyadmin`, `mailer` (Mailpit). 
- **Langage :** PHP 8.5+ (`declare(strict_types=1);` obligatoire en haut de chaque fichier PHP).
- **ORM :** Doctrine ORM 3.x (Migrations obligatoires, aucun `doctrine:schema:update --force`).
- **Front-end :** Twig + **AssetMapper** (zéro Node.js / Webpack) + **Symfony UX** (`ux-twig-component`, `ux-live-component`, `ux-turbo`).
- **Gestion des Images :** `VichUploaderBundle` + `LiipImagineBundle` pour la génération de miniatures, stockées dans `public/uploads/products/`.
- **Back-office :** `EasyAdminBundle` 5.

**Environnements** : dev (Docker local) → préproduction (GitHub CI) | La production se fera dans un second temps.

