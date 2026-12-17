#!/bin/sh
# Mise à jour du site en production (à lancer en SSH sur le serveur, depuis la racine du projet) :
#   sh tools/deploy.sh
# Récupère la dernière version de la branche main, installe les dépendances de production
# puis vérifie la syntaxe PHP. Le service de statistiques est ensuite à redémarrer depuis
# l'administration alwaysdata (Avancé > Services) si stats-service/ a changé.
set -eu

cd "$(dirname "$0")/.."

if [ ! -f .env ]; then
    echo "Fichier .env absent : copiez .env.example en .env et renseignez les valeurs de production." >&2
    exit 1
fi

echo "> Récupération de la branche main"
git fetch --quiet origin
git checkout --quiet main
git pull --ff-only --quiet origin main

echo "> Dépendances PHP (sans les outils de développement)"
composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet

echo "> Dépendances du service de statistiques"
(cd stats-service && npm ci --omit=dev --no-audit --no-fund --silent)

echo "> Vérification de la syntaxe PHP"
php tools/lint.php

echo "Version en ligne : $(git log -1 --format='%h %s')"
echo "Pensez à redémarrer le service de statistiques s'il a été modifié."
