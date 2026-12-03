# Image PHP-FPM de développement (CLI + FPM). Aucun Node.js : le front passe par AssetMapper.
FROM php:8.5-fpm

# UID/GID de l'utilisateur de l'hôte (WSL : 1000) pour que les fichiers créés appartiennent à l'hôte.
ARG UID=1000
ARG GID=1000

# Outils nécessaires à Composer et Symfony
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*

# Installeur d'extensions PHP (gère dépendances système et nettoyage)
COPY --from=ghcr.io/mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions intl pdo_mysql zip gd opcache

# Composer
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# Configuration PHP de dev
COPY php.ini /usr/local/etc/php/conf.d/zz-dev.ini

# Utilisateur applicatif aligné sur l'hôte
RUN (getent group ${GID} >/dev/null || groupadd -g ${GID} app) \
    && useradd -u ${UID} -g ${GID} -m -s /bin/bash app

ENV COMPOSER_HOME=/home/app/.composer
WORKDIR /var/www/html
USER app

EXPOSE 9000
