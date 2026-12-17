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

Le service de statistiques a ses propres tests (`node:test`, sans dépendance) : `cd stats-service`, puis `npm test`. Côté PHP, les tests utilisent un faux service de statistiques (`tests/Support/FakeStatsApi.php`), y compris pour simuler une panne.

## 2. Intégration continue (GitHub Actions)

Le workflow [`.github/workflows/ci.yml`](../.github/workflows/ci.yml) s'exécute à chaque push et à chaque Pull Request vers `develop` ou `main`. Il contient trois jobs :

- **Lint et tests PHP** : PHP 8.3, avec une base MariaDB jetable fournie par un service GitHub Actions.
- **Tests du service de statistiques** : Node.js 22, `npm test` dans `stats-service/` (validation des documents, filtres et calcul des agrégats MongoDB).
- **Construction des images Docker** : vérifie que l'environnement de développement se construit toujours.

## 3. Workflow Git et Pull Requests

1. Créer une branche `feature/<nom>` depuis `develop`.
2. Développer, avec des commits atomiques et des tests.
3. Pousser la branche et ouvrir une **Pull Request vers `develop`**.
4. Fusionner uniquement si l'intégration continue est au vert et si la recette manuelle est validée.
5. À chaque jalon, ouvrir une Pull Request `develop` → `main` après une recette complète sur un environnement neuf, puis poser un tag de version.
6. Après la mise en production, dérouler les vérifications P1 à P14 de [docs/deploiement.md](deploiement.md).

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

### Authentification

Les courriels envoyés sont consultables dans Mailpit : http://localhost:8025.

| N° | Action | Résultat attendu |
|---|---|---|
| A1 | Ouvrir `#/mon-espace` sans être connecté | Redirection vers la connexion, message « Connectez-vous pour continuer » |
| A2 | Connexion avec un mauvais mot de passe | « Adresse e-mail ou mot de passe incorrect. », le champ mot de passe est vidé |
| A3 | Connexion de Marie (`marie.dupont@exemple.test`) | Retour sur « Mon espace », prénom affiché dans le menu, bouton « Déconnexion » |
| A4 | Recharger la page (F5) | Toujours connecté |
| A5 | Ouvrir `#/connexion` en étant connecté | Redirection vers « Mon espace » |
| A6 | Bouton « Déconnexion » | Retour à l'accueil, lien « Connexion » dans le menu |
| A7 | Connexion de Paul (`paul@vite-gourmand.test`, compte désactivé) | Même message qu'un mauvais mot de passe |
| A8 | 6 connexions ratées de suite pour le même e-mail | « Trop de tentatives… Réessayez dans 15 minutes. » |
| A9 | Inscription : envoyer le formulaire vide | Un message sous chaque champ, focus sur le premier champ en erreur |
| A10 | Inscription : saisir le mot de passe caractère par caractère | Les 5 règles se cochent au fur et à mesure |
| A11 | Inscription avec l'e-mail de Marie | « Un compte existe déjà avec cette adresse e-mail… » |
| A12 | Inscription complète avec un nouvel e-mail | Connecté directement, courriel « Bienvenue chez Vite & Gourmand » dans Mailpit |
| A13 | « Mot de passe oublié ? » avec un e-mail inconnu puis avec un e-mail inscrit | Même message dans les deux cas ; un seul courriel reçu, pour le compte inscrit |
| A14 | Ouvrir le lien du courriel et choisir un nouveau mot de passe | Redirection vers la connexion ; connexion possible avec le nouveau mot de passe |
| A15 | Rouvrir le même lien | « Ce lien de réinitialisation n'est plus valide… » |
| A16 | Bouton « Afficher » d'un champ mot de passe | Le mot de passe devient lisible, le bouton indique « Masquer » |

### Commande d'un menu

| N° | Action | Résultat attendu |
|---|---|---|
| O1 | Déconnecté, « Commander ce menu » sur Le Bord de Garonne | Page de connexion ; après connexion de Thomas, retour sur la commande avec le menu présélectionné |
| O2 | Observer le formulaire | Nom, prénom, e-mail, GSM et adresse préremplis ; conditions du menu encadrées avec la première date possible |
| O3 | Adresse de Thomas (Mérignac) | Livraison « 7,71 € (4,6 km) » dans le récapitulatif |
| O4 | Adresse « 8 rue Sainte-Catherine, 33000 Bordeaux » | Livraison « Offerte (Bordeaux) » |
| O5 | Adresse inexistante (« 999 rue qui n'existe pas ») | Message « Nous ne trouvons pas cette adresse… » sous le champ |
| O6 | 10 personnes, puis 11 personnes | À 10 : « Plus que 1 personne pour bénéficier de 10 % de remise » ; à 11 : ligne « Remise de 10 % » |
| O7 | Nombre de personnes inférieur au minimum | Avertissement dans le récapitulatif, envoi refusé |
| O8 | Valider sans date, heure ni case cochée | Un message sous chaque champ manquant, focus sur le premier |
| O9 | Choisir Le Réveillon bordelais | Délai de 14 jours : la première date possible est mise à jour |
| O10 | Heure 22:00 | « Nous livrons entre 8 h et 21 h. » |
| O11 | Commande complète | Confirmation avec le numéro `VG-…` et le total, focus sur le message |
| O12 | Mailpit | Courriel « Confirmation de votre commande VG-… » avec le détail du prix |
| O13 | phpMyAdmin : table `menus` | Stock du menu diminué de 1 ; `order_status_history` contient l'état « pending » |
| O14 | Connecté en tant que Julie (employée), ouvrir `#/commande` | Redirection vers « Mon espace » |

### Espace utilisateur

Compte de test : Thomas (`thomas.martin@exemple.test`).

| N° | Action | Résultat attendu |
|---|---|---|
| U1 | « Mon espace » | 5 commandes, la plus récente en premier, chacune avec son statut |
| U2 | Commande VG-2026-0008 (en attente) | Boutons « Modifier » et « Annuler » ; le suivi n'est pas encore disponible |
| U3 | « Modifier la commande » | Formulaire prérempli, menu affiché mais non modifiable |
| U4 | Passer à 11 personnes et enregistrer | Retour au détail : remise de 10 % appliquée, total recalculé |
| U5 | « Annuler la commande » puis « Non, la conserver » | Rien ne change |
| U6 | « Annuler la commande » puis « Oui » | Statut « Annulée », boutons disparus ; courriel d'annulation dans Mailpit |
| U7 | Commande VG-2026-0005 | Suivi complet avec dates et heures, encadré « Matériel à restituer », aucun bouton de modification |
| U8 | Commande VG-2026-0010 (terminée) : envoyer l'avis vide | Erreurs sous la note et le commentaire, focus sur la note |
| U9 | Choisir 4 étoiles (clavier : flèches) et écrire un commentaire | Avis affiché « En attente de validation par notre équipe » |
| U10 | Commande VG-2026-0003 | Avis existant affiché, « Publié sur le site » |
| U11 | Ouvrir `#/mon-espace/commande/2` (commande de Marie) | « Cette commande est introuvable. » |
| U12 | « Modifier mes informations » : changer le téléphone | « Vos informations ont été enregistrées. » |
| U13 | Mettre l'e-mail de Marie | « Cette adresse e-mail est déjà utilisée par un autre compte. » |
| U14 | Changer le mot de passe avec un mot de passe actuel faux | « Le mot de passe actuel est incorrect. » |

### Contact

| N° | Action | Résultat attendu |
|---|---|---|
| CT1 | Menu « Contact » (non connecté) | Formulaire et coordonnées ; « Contact » signalé comme page en cours |
| CT2 | « Envoyer le message » sans rien remplir | 3 erreurs sous les champs, focus sur l'adresse e-mail |
| CT3 | Message de 10 caractères | « Votre message doit contenir au moins 20 caractères. » ; le compteur indique « 10 caractères saisis. » |
| CT4 | Remplir correctement (message sur plusieurs lignes) et envoyer | « Merci, votre message a bien été envoyé… », formulaire vidé |
| CT5 | Mailpit | E-mail « Contact : <titre> » adressé à `contact@vite-gourmand.test`, retours à la ligne conservés ; « Répondre » écrit au visiteur |
| CT6 | phpMyAdmin, table `contact_messages` | Le message est enregistré |
| CT7 | Envoyer d'autres messages dans l'heure | Le 6e message de l'heure est refusé : « Vous avez déjà envoyé plusieurs messages… » |
| CT8 | Connecté en Marie : « Contact » | Adresse e-mail préremplie |
| CT9 | Mobile (375 px) | Formulaire puis coordonnées, sans défilement horizontal |

### Espace employé

Compte de test : Julie (`julie@vite-gourmand.test`).

| N° | Action | Résultat attendu |
|---|---|---|
| E1 | « Mon espace » | 5 outils de gestion ; « 1 à valider » sur Commandes et « 1 à modérer » sur Avis clients |
| E2 | Commandes : statut « Terminée », puis client « dupont » | 5 puis 2 commandes, sans rechargement ; les filtres apparaissent dans l'adresse |
| E3 | « Effacer les filtres » | Les 10 commandes, celles à traiter en premier |
| E4 | VG-2026-0008 : ajouter une note puis « Accepter la commande » | Statut « Acceptée » ; dans l'historique : date, « par Julie Bernard » et la note |
| E5 | Connecté en Thomas : suivi de VG-2026-0008 | Étape « Acceptée » avec la note, sans le nom de l'employée |
| E6 | VG-2026-0007 : « Annuler la commande », puis « Confirmer » sans rien remplir | Erreurs sous le mode de contact et le motif, focus sur le mode de contact |
| E7 | Choisir « Par téléphone », écrire un motif, confirmer | Statut « Annulée », motif affiché ; e-mail avec le motif dans Mailpit |
| E8 | VG-2026-0006 : « Modifier la commande » | Formulaire prérempli, délai du menu non imposé, pas de case CGV, étape 5 « Contact avec le client » |
| E9 | Passer à 20 personnes, mode « Par e-mail », motif, enregistrer | Retour au détail, total recalculé ; e-mail « Modification de votre commande » dans Mailpit |
| E10 | VG-2026-0005 (matériel prêté) : « Terminer la commande » | Statut « Terminée » ; e-mail « Votre avis sur la commande » avec le lien vers la commande |
| E11 | VG-2026-0006 : « Partir en livraison », « Marquer comme livrée », puis « Matériel prêté : attendre son retour » | Une seule étape à la fois ; e-mail rappelant les 10 jours ouvrés et les 600 € |
| E12 | Plats : « Nouveau plat » sans rien remplir, puis nom, catégorie et allergène | Erreurs, puis plat créé, « Proposé dans aucun menu », bouton « Supprimer » |
| E13 | Plats : bouton « Supprimer » d'un plat utilisé | Absent : le plat est dans un menu |
| E14 | Menus : « Nouveau menu », envoyer sans rien remplir | 11 erreurs, focus sur le titre |
| E15 | Ajouter un faux fichier image (texte renommé en `.png`) | « Seules les images JPEG, PNG ou WebP sont acceptées. » |
| E16 | Ajouter une vraie photo, ne pas la décrire, envoyer | Erreur sur la description de la photo, focus dessus |
| E17 | Compléter (entrée, plat, dessert cochés, photo décrite) et créer | Menu dans la liste ; « Voir » ouvre sa fiche publique avec la photo |
| E18 | « Supprimer » ce nouveau menu, puis « Oui, supprimer » | Menu supprimé (le bouton est absent pour les menus déjà commandés) |
| E19 | Modifier « Le Réveillon bordelais » : décocher « Proposé sur la carte » | Le menu disparaît de la carte publique, reste dans la gestion avec « Retiré de la carte » |
| E20 | Horaires : mardi 18:00 – 09:00 | « L'heure de fermeture doit être après l'heure d'ouverture. » |
| E21 | Mardi 08:30 – 18:00, samedi « Fermé », enregistrer | « Les horaires ont été enregistrés. » ; pied de page mis à jour aussitôt |
| E22 | Avis clients : « Valider et publier » l'avis de Marie | « Aucun avis en attente » ; l'avis apparaît sur la page d'accueil |
| E23 | Onglet « Publiés » : « Retirer du site » | L'avis passe dans « Refusés » et disparaît de l'accueil |
| E24 | Connecté en Thomas : ouvrir `#/gestion/commandes` | Redirection vers « Mon espace » (l'API répond 403) |
| E25 | Mobile (375 px) : commandes, formulaire de menu, horaires | Aucun défilement horizontal de la page ; le tableau défile dans son cadre |

### Espace administrateur

Compte de test : José (`jose@vite-gourmand.test`), sur un environnement neuf (`docker compose down -v`, la base MongoDB est alors vide).

| N° | Action | Résultat attendu |
|---|---|---|
| A1 | « Mon espace » | « Statistiques » et « Comptes employés » en tête, puis les 5 outils de l'espace employé |
| A2 | « Comptes employés » | Julie « Actif », Paul « Désactivé » |
| A3 | « Créer le compte » sans rien remplir | 4 erreurs sous les champs, focus sur le nom |
| A4 | Léa Moreau, `julie@vite-gourmand.test`, mot de passe valide confirmé | « Cette adresse e-mail est déjà utilisée par un autre compte. » |
| A5 | Remplacer par `lea.moreau@vite-gourmand.test`, créer | Message de succès, Léa « Actif » dans la liste |
| A6 | Mailpit | E-mail « Votre compte employé Vite & Gourmand » avec l'identifiant et un lien de connexion, **sans le mot de passe** |
| A7 | Se connecter en Léa | Accès à l'espace de gestion (5 outils), pas aux outils d'administration |
| A8 | En José : « Désactiver » Léa, puis « Oui, désactiver » | Statut « Désactivé » ; Léa ne peut plus se connecter (« Adresse e-mail ou mot de passe incorrect. ») |
| A9 | « Réactiver » Léa | Statut « Actif », la connexion fonctionne de nouveau |
| A10 | Le formulaire ne propose pas de rôle | Seuls des comptes employé peuvent être créés (aucun compte administrateur) |
| A11 | « Statistiques » (base MongoDB vide) | Les commandes sont recopiées automatiquement : 9 commandes, hors 1 annulée ; 2 213,40 € de chiffre d'affaires des menus |
| A12 | Graphique | Une barre par menu, triées par nombre de commandes ; au survol, nombre de commandes et chiffre d'affaires |
| A13 | Menu « Le Brunch des beaux jours » | Une seule barre et une seule ligne au tableau, sans rechargement de la page |
| A14 | Période « 30 derniers jours », puis « L'année dernière » | Chiffres recalculés ; « Aucune commande sur cette période. » pour l'année dernière |
| A15 | Dates personnalisées : début après la fin | « La date de fin doit être postérieure à la date de début. » |
| A16 | Passer une commande en Thomas, revenir aux statistiques | La commande est comptée tout de suite (copie dans MongoDB à chaque changement) |
| A17 | « Resynchroniser les statistiques » | « 11 commandes recopiées dans la base de statistiques. » (nombre de commandes en base) |
| A18 | MongoDB Compass (`localhost:27018`), base `vite_gourmand_stats` | Collection `orders` : montants, menu, statut et date, **aucune donnée personnelle** |
| A19 | `docker compose stop stats`, puis « Statistiques » | « Les statistiques sont momentanément indisponibles… » ; passer une commande fonctionne toujours. Relancer avec `docker compose start stats` |
| A20 | Connecté en Julie : ouvrir `#/administration/statistiques` | Redirection vers « Mon espace » (l'API répond 403) |
| A21 | Mobile (375 px) : statistiques et comptes employés | Libellés au-dessus des barres, aucun défilement horizontal de la page |

<!-- Les parcours fonctionnels (visiteur, utilisateur, employé, administrateur)
     sont ajoutés au fil des fonctionnalités. -->
