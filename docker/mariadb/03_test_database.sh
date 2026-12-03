#!/bin/bash
# Crée la base dédiée aux tests automatisés (<DB_NAME>_test) et donne les droits
# à l'utilisateur applicatif. Les tests y rechargent eux-mêmes le schéma.
set -e
mariadb --protocol=socket -uroot -p"${MARIADB_ROOT_PASSWORD}" <<SQL
CREATE DATABASE IF NOT EXISTS \`${MARIADB_DATABASE}_test\`
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON \`${MARIADB_DATABASE}_test\`.* TO '${MARIADB_USER}'@'%';
FLUSH PRIVILEGES;
SQL
