# Vite & Gourmand

Application web de traiteur pour l'entreprise **Vite & Gourmand** (Bordeaux) : présentation de l'entreprise, catalogue de menus filtrable, commande en ligne, espaces utilisateur, employé et administrateur.

Projet réalisé dans le cadre de l'ECF du titre professionnel **Développeur Web et Web Mobile**.

> **Site de démonstration** : Vite & Gourmand est une entreprise fictive. Un bandeau, toujours visible en haut de chaque page, et une mention en bas de chaque courriel le rappellent : aucune commande n'est livrée ni facturée.

## Stack technique

| Couche | Technologie |
|---|---|
| Front-end | HTML5, CSS3, JavaScript (modules ES, sans framework) |
| Back-end | PHP 8.3 + PDO |
| Courriels | PHPMailer (SMTP) ; Mailpit en développement |
| Base relationnelle | MariaDB 11 |
| Base NoSQL | MongoDB 7 (statistiques) |
| Service de statistiques | Node.js 22 + pilote MongoDB officiel |
| Environnement | Docker / Docker Compose (développement) |
| Hébergement | alwaysdata (PHP, MariaDB, Node.js, SMTP) et MongoDB Atlas |

## Site en ligne

Le site est en ligne à l'adresse **https://vitegourmand-ladner.alwaysdata.net** (hébergement alwaysdata, statistiques sur MongoDB Atlas). La procédure complète (MongoDB Atlas, base, service de statistiques, HTTPS, mises à jour) est décrite dans [docs/deploiement.md](docs/deploiement.md).

En production, le mot de passe de l'administrateur n'est pas celui indiqué ci-dessous : il est communiqué séparément aux correcteurs.

## Organisation Git

- `main` : branche principale, uniquement du code testé et stable.
- `develop` : branche d'intégration.
- `feature/*` : une branche par fonctionnalité, créée depuis `develop` puis fusionnée dans `develop` par **Pull Request** une fois les tests au vert.

## Installation en local (Docker)

### Prérequis

- [Git](https://git-scm.com/)
- [Docker Desktop](https://www.docker.com/products/docker-desktop/) (sous Windows : moteur WSL 2)

### Étapes

1. Cloner le dépôt :
   ```bash
   git clone https://github.com/celineLadner/vite-et-gourmand.git
   cd vite-et-gourmand
   ```
2. Créer le fichier d'environnement à partir du modèle, puis remplacer chaque valeur `change_moi...` par un secret :
   ```bash
   cp .env.example .env
   ```
3. Construire et démarrer les conteneurs :
   ```bash
   docker compose up -d --build
   ```
   Au premier démarrage, MariaDB exécute automatiquement les scripts SQL du dossier `database/` (création des tables puis données de démonstration), et Composer installe les dépendances PHP.
4. Vérifier l'environnement : http://localhost:8080/health.php doit afficher `"database": "ok ..."`.

### Services disponibles

| Service | Adresse | Rôle |
|---|---|---|
| Application | http://localhost:8080 | Site PHP / Apache |
| Mailpit | http://localhost:8025 | Boîte de réception de test (tous les courriels envoyés) |
| phpMyAdmin | http://localhost:8081 | Administration MariaDB (identifiants du `.env`) |
| MariaDB | `localhost:3307` | Accès depuis HeidiSQL / DBeaver |
| MongoDB | `localhost:27018` | Accès depuis MongoDB Compass |

Les ports ne sont ouverts que sur `127.0.0.1` (non accessibles depuis le réseau). Le service de statistiques Node.js n'est pas publié : seule l'API PHP peut l'appeler.

### Statistiques (MongoDB)

Les statistiques de l'administrateur sont calculées dans MongoDB par le service Node.js `stats-service/`. MariaDB reste la base de référence : à chaque création, modification, changement de statut ou annulation, PHP envoie la commande (sans aucune donnée personnelle) au service, qui l'enregistre dans la collection `orders` de la base `vite_gourmand_stats`.

- Chaque appel est authentifié par le jeton `STATS_TOKEN` du `.env` (16 caractères minimum, à remplacer par une valeur aléatoire en production).
- Si le service est arrêté, les commandes fonctionnent quand même ; si la base MongoDB est vide, elle est remplie automatiquement à l'ouverture des statistiques. Le bouton « Resynchroniser les statistiques » refait une copie complète.

### Commandes utiles

```bash
docker compose ps                 # état des conteneurs
docker compose logs -f web        # journaux d'un service
docker compose down               # arrêter
docker compose down -v            # arrêter ET supprimer les données (réinitialise les bases)
```

> Après une modification des scripts SQL de `database/`, il faut `docker compose down -v` puis `docker compose up -d` pour que MariaDB les rejoue.

### Comptes de démonstration

| Rôle | Identifiant | Mot de passe |
|---|---|---|
| Administrateur | `jose@vite-gourmand.test` | `Admin!Gourmand33` |
| Employée | `julie@vite-gourmand.test` | `Employe!Gourmand33` |
| Utilisateur | `marie.dupont@exemple.test` | `Client!Gourmand33` |
| Utilisateur | `thomas.martin@exemple.test` | `Client!Gourmand33` |

Ces comptes sont créés par `database/02_seed.sql` pour la démonstration uniquement.

Tous les courriels envoyés par le site en développement (bienvenue, mot de passe oublié, formulaire de contact…) arrivent dans **Mailpit** : http://localhost:8025. Aucun courriel ne part réellement.

### Installation sans Docker (XAMPP / WAMP)

1. Créer une base `vite_gourmand` en `utf8mb4_unicode_ci`, puis exécuter dans l'ordre `database/01_schema.sql` et `database/02_seed.sql`.
2. Copier `.env.example` en `.env` et renseigner `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` et `DB_PASSWORD`, ainsi que les paramètres SMTP (`MAIL_HOST`, `MAIL_PORT`…) et `CONTACT_EMAIL`, la boîte qui reçoit les messages du formulaire de contact.
3. Exécuter `composer install`, puis faire pointer la racine du serveur web sur le dossier `public/`.

## Tests

```bash
docker compose exec web composer lint   # vérification de la syntaxe PHP
docker compose exec web composer test   # tests unitaires et d'intégration (PHPUnit)
cd stats-service; npm test              # tests du service de statistiques (Node.js)
```

Les tests sont aussi lancés automatiquement par GitHub Actions à chaque push et à chaque Pull Request. La stratégie complète est décrite dans [docs/tests.md](docs/tests.md).

## Structure du projet

```
├── public/            # Racine web (seul dossier exposé par Apache)
│   ├── api/           # Points d'entrée de l'API JSON
│   ├── assets/        # CSS, JavaScript (modules ES), polices, images
│   └── uploads/       # Photos des menus envoyées par l'équipe (hors Git, aucun script exécuté)
├── src/               # Code PHP interne (non accessible depuis le navigateur)
├── database/          # Scripts SQL : 01_schema (création) et 02_seed (données)
├── docs/              # Documentation technique
├── tests/             # Tests automatisés PHPUnit (Unit, Integration)
├── tools/             # Scripts utilitaires (lint, déploiement, changement de mot de passe)
├── .github/           # Intégration continue et modèle de Pull Request
├── stats-service/     # Service Node.js de statistiques (MongoDB)
├── docker/            # Configuration PHP et Apache des conteneurs
├── Dockerfile         # Image de l'application web
└── docker-compose.yml # Orchestration de l'environnement local
```
