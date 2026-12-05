#!/bin/sh
set -e

# Installe les dépendances PHP au premier démarrage si elles sont absentes
if [ -f composer.json ] && [ ! -f vendor/autoload.php ]; then
    echo "Installation des dépendances Composer..."
    composer install --no-interaction --prefer-dist
fi

exec docker-php-entrypoint "$@"
