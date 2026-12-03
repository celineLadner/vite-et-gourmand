# Vite & Gourmand

Application web de traiteur pour l'entreprise **Vite & Gourmand** (Bordeaux) : présentation de l'entreprise, catalogue de menus filtrable, commande en ligne, espaces utilisateur, employé et administrateur.

Projet réalisé dans le cadre de l'ECF du titre professionnel **Développeur Web et Web Mobile**.

## Stack technique

| Couche | Technologie |
|---|---|
| Front-end | HTML5, CSS3, JavaScript (modules ES, sans framework) |
| Back-end | PHP 8.3 + PDO |
| Base relationnelle | MariaDB 11 |
| Base NoSQL | MongoDB 7 (statistiques) |
| Environnement | Docker / Docker Compose |

## Organisation Git

- `main` : branche principale, uniquement du code testé et stable.
- `develop` : branche d'intégration.
- `feature/*` : une branche par fonctionnalité, créée depuis `develop` puis fusionnée dans `develop` après test.

## Installation en local

> Section complétée au fil du projet.
