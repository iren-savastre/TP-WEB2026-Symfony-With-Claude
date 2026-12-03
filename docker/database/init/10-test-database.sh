#!/bin/bash
# Base de test (env Symfony `test` : Doctrine ajoute le suffixe `_test` au nom de base).
# Exécuté une seule fois par l'entrypoint MariaDB, à l'initialisation d'un volume neuf.
# Pour un volume existant : voir docs/devops/docker-setup.md (commande ponctuelle root).
set -eu

DB="${MARIADB_DATABASE:?MARIADB_DATABASE non défini}"
USR="${MARIADB_USER:?MARIADB_USER non défini}"

# Le motif `<base>\_test%` couvre `<base>_test` et les suffixes ParaTest (`<base>_test1`, ...),
# sans donner de droits sur d'autres bases.
mariadb -uroot -p"${MARIADB_ROOT_PASSWORD}" <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB}_test\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON \`${DB}\\_test%\`.* TO '${USR}'@'%';
FLUSH PRIVILEGES;
SQL
