# Stratégie de test

## 1. Tests automatisés (PHPUnit)

| Suite | Dossier | Contenu |
|---|---|---|
| `Unit` | `tests/Unit` | Règles métier pures, sans base de données (rapides). |
| `Integration` | `tests/Integration` | Requêtes et contraintes sur une vraie base MariaDB. |

Les tests d'intégration utilisent une **base dédiée** (`<DB_NAME>_test`), jamais la base de développement. Elle est rechargée depuis `database/01_schema.sql` et `database/02_seed.sql` au début de chaque classe de test. Chaque test s'exécute dans une transaction annulée à la fin : les tests sont isolés et l'ordre d'exécution n'a pas d'importance.

```bash
docker compose exec web composer lint               # syntaxe PHP
docker compose exec web composer test               # tous les tests
docker compose exec web composer test:unit          # tests unitaires uniquement
docker compose exec web composer test -- --testdox  # affichage lisible
```

## 2. Intégration continue (GitHub Actions)

Le workflow [`.github/workflows/ci.yml`](../.github/workflows/ci.yml) s'exécute à chaque push et à chaque Pull Request vers `develop` ou `main`. Il contient deux jobs :

- **Lint et tests PHP** : PHP 8.3, avec une base MariaDB jetable fournie par un service GitHub Actions.
- **Construction des images Docker** : vérifie que l'environnement de développement se construit toujours.

## 3. Workflow Git et Pull Requests

1. Créer une branche `feature/<nom>` depuis `develop`.
2. Développer, avec des commits atomiques et des tests.
3. Pousser la branche et ouvrir une **Pull Request vers `develop`**.
4. Fusionner uniquement si l'intégration continue est au vert et si la recette manuelle est validée.
5. À chaque jalon, ouvrir une Pull Request `develop` → `main` après une recette complète sur un environnement neuf, puis poser un tag de version.

Les branches `main` et `develop` sont protégées sur GitHub : pas de push direct, Pull Request et CI au vert obligatoires.

## 4. Recette manuelle

Avant chaque fusion vers `main`, repartir d'un environnement neuf :

```bash
docker compose down -v
docker compose up -d --build
```

### Environnement et base de données

| # | Vérification | Résultat attendu |
|---|---|---|
| E1 | http://localhost:8080/health.php | `"database": "ok ..."` et `"menus": 7` |
| E2 | http://localhost:8081 (phpMyAdmin) | 17 tables dans `vite_gourmand` |
| E3 | http://localhost:8025 | Interface Mailpit accessible |
| E4 | `docker compose exec web composer test` | Tous les tests au vert |

### Interface générale (navigateur, mobile et ordinateur)

| # | Vérification | Résultat attendu |
|---|---|---|
| I1 | Ouvrir http://localhost:8080 | Accueil : présentation, équipe, 3 avis validés |
| I2 | Pied de page | Horaires du lundi au dimanche (dimanche : « Fermé »), liens Mentions légales et CGV |
| I3 | Cliquer sur « Mentions légales » puis « CGV » | Pages affichées sans rechargement, titre d'onglet mis à jour |
| I4 | Saisir une adresse inexistante (`#/abc`) | Page « introuvable » avec lien de retour |
| I5 | Largeur mobile (outils de développement, 390 px) | Menu repliable « Menu », pas de défilement horizontal |
| I6 | Ouvrir le menu mobile puis touche Échap | Menu refermé, focus sur le bouton |
| I7 | Touche Tab au chargement | Premier élément : « Aller au contenu » |
| I8 | Console du navigateur (F12) | Aucune erreur, y compris de politique de sécurité (CSP) |

### Catalogue des menus

| # | Vérification | Résultat attendu |
|---|---|---|
| C1 | Menu « Nos menus » | 7 menus : titre, description, minimum de personnes, prix, bouton « Voir le détail » |
| C2 | Maximum = 170 | 2 menus, sans rechargement de page |
| C3 | Minimum = 160 et maximum = 170 | 1 menu (Le Bord de Garonne) |
| C4 | Minimum = 300 et maximum = 170 | Message d'erreur sous les champs de prix |
| C5 | Thème « Noël » | Le Réveillon bordelais |
| C6 | Régime « Végétarien » | Le Jardin de saison, La Douceur de Pâques |
| C7 | Convives = 7 | 5 menus (Fête en famille et Brunch exclus) |
| C8 | Bouton « Réinitialiser les filtres » | 7 menus |
| C9 | « Voir le détail » d'un menu | Galerie, plats par catégorie avec allergènes, conditions encadrées, bouton « Commander » |
| C10 | Clic sur une miniature de la galerie | L'image principale change |
| C11 | Retour au catalogue | Les filtres saisis sont conservés |
| C12 | Adresse `#/menu/inexistant` | Message « Ce menu n'existe pas » |

<!-- Les parcours fonctionnels (visiteur, utilisateur, employé, administrateur)
     sont ajoutés au fil des fonctionnalités. -->
