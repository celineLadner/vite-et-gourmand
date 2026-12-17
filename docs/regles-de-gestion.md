# Règles de gestion

Ce document recense les règles métier implémentées et la façon dont les points ambigus de l'énoncé ont été interprétés.

## Catalogue des menus

### Vue globale

- Visible par tous, connectés ou non.
- Chaque carte affiche le titre, la description, le nombre minimum de personnes, le prix associé et un bouton « Voir le détail ».
- Seuls les menus actifs sont affichés. Un menu dont le stock est à 0 reste visible avec la mention « Épuisé », mais ne peut pas être commandé.
- Tri par prix croissant.

### Filtres (mise à jour dynamique, sans rechargement)

| Filtre de l'énoncé | Implémentation |
|---|---|
| Prix maximum | Champ « Maximum (€) » seul : menus dont le prix est inférieur ou égal. |
| Fourchette de prix | Champs « Minimum (€) » et « Maximum (€) » ensemble. Un minimum supérieur au maximum est refusé (côté client et côté serveur). |
| Thème | Liste issue de la table `themes`. |
| Régime | Liste issue de la table `diets`. |
| Nombre de personnes minimum | Le visiteur indique son nombre de convives : on affiche les menus **commandables pour ce nombre** (minimum du menu ≤ convives). |

**Prix filtré :** le prix affiché du menu, c'est-à-dire le prix pour le nombre minimum de personnes, puisque c'est celui que voit le visiteur.

**Choix d'interface :** plutôt que deux champs « prix maximum » redondants, un couple minimum/maximum couvre les deux filtres de l'énoncé.

**Mise à jour :** chaque saisie déclenche une requête à l'API, après 300 ms sans frappe. Une requête en cours est annulée (`AbortController`) si une nouvelle saisie arrive, pour que l'affichage corresponde toujours au dernier filtre. Les filtres sont conservés lorsque l'on revient d'une fiche détaillée.

### Vue détaillée

- Affiche toutes les informations du menu stockées en base : galerie d'images, description, thème, régime, prix pour le minimum de personnes et prix par personne, stock restant, délai de commande, conditions, et les plats par catégorie avec leurs allergènes.
- **Les conditions sont mises en évidence** dans un encadré coloré, placé juste au-dessus du bouton de commande, avec le délai minimum en gras. Le client ne peut pas commander sans passer devant.
- Bouton « Commander ce menu » : un visiteur non connecté sera invité à se connecter ou à créer un compte avant d'accéder à la commande.

## Comptes et authentification

### Inscription

- Champs obligatoires : nom, prénom, téléphone portable (GSM), adresse e-mail, adresse postale (adresse, code postal, ville) et mot de passe.
- Le code postal et la ville sont demandés séparément : ils serviront au calcul des frais de livraison (gratuite à Bordeaux).
- Mot de passe : **10 caractères minimum**, avec au moins une majuscule, une minuscule, un chiffre et un caractère spécial. Les règles sont affichées et cochées en direct pendant la saisie, puis revérifiées par le serveur.
- L'adresse e-mail sert d'identifiant : elle est unique et enregistrée en minuscules.
- Un compte créé depuis le site a **toujours le rôle « utilisateur »** : un employé ne peut être créé que par l'administrateur, et aucun compte administrateur ne peut être créé depuis l'application.
- Après l'inscription, un courriel de bienvenue est envoyé et l'utilisateur est connecté directement.

### Connexion

- Connexion par adresse e-mail et mot de passe, commune aux trois rôles (utilisateur, employé, administrateur).
- Un compte désactivé ne peut plus se connecter, et une session déjà ouverte perd immédiatement ses droits.
- Le même message est affiché pour un e-mail inconnu, un mauvais mot de passe ou un compte désactivé : on ne peut pas deviner quels comptes existent.
- Après **5 échecs en 15 minutes** pour un même e-mail (ou 20 depuis une même adresse IP), la connexion est bloquée pendant 15 minutes.
- Déconnexion automatique après **2 heures d'inactivité**.
- Après connexion, l'utilisateur revient sur la page qu'il voulait consulter (ex. la commande d'un menu).

### Mot de passe oublié

- Le lien de réinitialisation est envoyé par e-mail. Il est valable **60 minutes** et ne sert qu'**une seule fois**.
- La réponse affichée est identique que l'adresse corresponde à un compte ou non.
- Au plus 3 demandes par heure et par compte, pour éviter d'inonder une boîte mail.
- Le nouveau mot de passe respecte les mêmes règles qu'à l'inscription. Une fois changé, tous les liens encore ouverts pour ce compte sont invalidés.

## Commande d'un menu

### Accès

- Seul un client connecté (rôle « utilisateur ») peut commander. Un visiteur qui clique sur « Commander ce menu » est envoyé vers la connexion, puis ramené sur la commande avec le menu présélectionné.
- Les employés et l'administrateur gèrent les commandes mais n'en passent pas depuis leur compte.

### Informations demandées

1. **Coordonnées** : nom, prénom, e-mail et GSM, préremplis depuis le compte et modifiables pour cette commande.
2. **Prestation** : adresse de livraison (préremplie avec l'adresse du compte), date, heure souhaitée et précisions facultatives sur le lieu (étage, code, salle…).
3. **Menu** : présélectionné quand on vient d'une fiche menu, sinon choisi dans la liste. Les menus épuisés ne peuvent pas être choisis.
4. **Nombre de personnes** : au moins le minimum du menu.

Avant de valider, le client doit cocher la case confirmant qu'il a lu les conditions du menu et les CGV. Ces conditions sont rappelées dans un encadré, avec la première date de livraison possible.

### Contrôles

- **Délai** : la date de livraison doit respecter le délai du menu (ex. 14 jours pour le Réveillon bordelais). La première date possible est indiquée au client.
- **Créneau de livraison** *(interprétation)* : entre 8 h et 21 h, au plus un an à l'avance.
- **Zone de livraison** *(interprétation)* : jusqu'à 100 km de Bordeaux. Au-delà, le client est invité à nous contacter.
- **Stock** : chaque commande consomme une unité du stock du menu (« il reste 5 commandes possibles »). Le stock est verrouillé pendant l'enregistrement : deux clients ne peuvent pas obtenir la dernière unité en même temps.

### Prix

- Prix par personne = prix du menu ÷ nombre minimum de personnes.
- **Remise de 10 %** sur le prix du menu dès *minimum + 5* personnes. Elle ne s'applique pas aux frais de livraison.
- **Livraison** gratuite à Bordeaux. Ailleurs : 5 € + 0,59 € par kilomètre parcouru.
- La distance est la **distance routière** depuis nos cuisines (12 quai des Chartrons). Elle est calculée par le serveur avec les services publics de l'IGN (Géoplateforme : géocodage de l'adresse, puis itinéraire le plus court). Le client ne saisit jamais la distance : il ne peut donc pas la modifier pour payer moins. « Bordeaux » correspond au code INSEE de la commune (33063), et non au texte saisi.
- Le détail du prix (menu, remise, livraison, total) se met à jour pendant la saisie. Le serveur recalcule tout à la validation, en centimes pour éviter les erreurs d'arrondi. Les montants envoyés par le navigateur ne sont jamais utilisés.
- Les prix et les coordonnées sont **copiés dans la commande** : une modification ultérieure du menu ou du profil ne la change pas.

### Après la validation

- La commande reçoit un numéro lisible (`VG-<année>-<numéro>`) et le statut « en attente ». Ce premier état est enregistré dans l'historique avec sa date et son heure.
- Un courriel de confirmation reprend le menu, la date, l'adresse et le détail du prix.

## Espace utilisateur

### Mes commandes

- Le client voit toutes ses commandes, de la plus récente à la plus ancienne, avec leur statut, la date de livraison, le nombre de personnes et le total.
- Le détail d'une commande reprend la prestation, les coordonnées, le prix (menu, remise, livraison) et, une fois la commande acceptée, le **suivi** : chaque état avec sa date et son heure, et la note éventuelle de l'équipe.
- Un client ne peut consulter que ses propres commandes. Pour une commande qui ne lui appartient pas, la réponse est la même que pour une commande inexistante.
- Quand du matériel doit être restitué, un encadré rappelle la règle des 10 jours ouvrés et des 600 € de frais.

### Modification et annulation

- Possibles **tant que la commande est « en attente »**, c'est-à-dire tant qu'aucun employé ne l'a acceptée. Le serveur revérifie le statut au moment de l'enregistrement, au cas où un employé l'aurait acceptée entre-temps.
- **Tout est modifiable sauf le menu** : coordonnées, adresse, date, heure, précisions et nombre de personnes. Le prix et la distance sont recalculés.
- Le délai du menu ne s'applique qu'à une **nouvelle** date *(interprétation)* : un client peut corriger son téléphone à l'approche de la prestation sans être bloqué.
- L'annulation demande une confirmation. Elle est enregistrée dans l'historique, le menu redevient disponible (stock + 1) et un courriel confirme l'annulation.

### Avis

- Possible une fois la commande **terminée**, une seule fois par commande : une note de 1 à 5 et un commentaire de 10 à 1 000 caractères.
- L'avis reste « en attente » jusqu'à sa validation par un employé. Seuls les avis validés apparaissent sur la page d'accueil, avec le prénom et l'initiale du nom.

### Mes informations

- Le client modifie ses nom, prénom, téléphone, e-mail et adresse. L'e-mail doit rester unique.
- Les nouvelles informations préremplissent les prochaines commandes. Les commandes déjà passées gardent les coordonnées d'origine.
- Le changement de mot de passe exige le mot de passe actuel et respecte la même politique qu'à l'inscription. L'identifiant de session est renouvelé après le changement.

## Contact

- Le formulaire est accessible à tous, sans compte. Il demande l'**adresse e-mail** du visiteur, un **titre** (5 à 150 caractères) et un **message** (20 à 2 000 caractères, retours à la ligne conservés). Si le visiteur est connecté, son adresse e-mail est préremplie.
- Le message est envoyé **par e-mail à l'entreprise** (adresse `CONTACT_EMAIL`). Le bouton « Répondre » de la messagerie écrit directement au visiteur. Le message est ensuite conservé en base (1 an, voir les mentions légales).
- Si l'e-mail ne peut pas partir, rien n'est enregistré et le visiteur est invité à réessayer ou à appeler.
- **Protection contre les abus** *(interprétation)* :
  - 5 messages au plus par heure depuis une même adresse IP ;
  - un champ piège, invisible pour les visiteurs, écarte les robots sans le leur signaler ;
  - aucun accusé de réception n'est envoyé à l'adresse saisie : le formulaire ne peut pas servir à écrire à des inconnus.

## Espace employé

Accessible aux employés et à l'administrateur (l'administrateur peut tout ce que peut un employé). « Mon espace » affiche les outils de gestion et le nombre de commandes à valider et d'avis à modérer.

### Commandes

- **Filtres** : par statut et par client (nom, prénom, e-mail ou numéro de commande). La liste se met à jour pendant la saisie, sans rechargement. Les commandes à traiter apparaissent en premier, par date de livraison ; les commandes terminées et annulées ensuite.
- **Cycle de vie** : chaque commande avance d'un état à la fois, sans saut d'étape. L'employé peut joindre une note, visible par le client dans son suivi.

| État actuel | État suivant possible |
|---|---|
| En attente de validation | Acceptée |
| Acceptée | En préparation |
| En préparation | En cours de livraison |
| En cours de livraison | Livrée |
| Livrée | En attente du retour de matériel (si du matériel a été prêté) ou Terminée |
| En attente du retour de matériel | Terminée (matériel restitué) |

- **Courriels automatiques** :
  - « en attente du retour de matériel » : le client est prévenu qu'il doit restituer le matériel sous **10 jours ouvrés**, sinon **600 €** de frais lui seront facturés (conditions générales de vente) ;
  - « terminée » : le client est invité à donner son avis depuis sa commande.
- Chaque changement est daté dans l'historique, avec son auteur. Le client voit les dates et les notes, mais pas le nom de l'employé.
- Si deux employés agissent en même temps sur une commande, le second reçoit un message lui demandant de recharger la page (le statut est revérifié sous verrou).

### Modification et annulation par l'équipe

- Possibles uniquement **après avoir contacté le client** : l'employé indique le **mode de contact** (téléphone ou e-mail) et le **motif** (10 à 500 caractères).
- Possibles tant que la commande n'est **pas partie en livraison** (en attente, acceptée ou en préparation) *(interprétation)*.
- **Modification** : tout est modifiable sauf le menu. Le délai de commande du menu n'est pas imposé, puisque la date a été convenue avec le client. Le prix et la distance sont recalculés. Le motif est tracé dans l'historique et le client reçoit le nouveau récapitulatif par e-mail.
- **Annulation** : le motif et le mode de contact sont enregistrés, le menu redevient disponible (stock + 1) et le client reçoit le motif par e-mail.

### Menus

- Un menu a un titre, une description, un thème, un régime, un nombre minimum de personnes, un prix pour ce nombre, un stock, un délai de commande, des conditions et une galerie de photos.
- Il propose **au moins une entrée, un plat et un dessert** *(interprétation)*. Un même plat peut figurer dans plusieurs menus.
- L'adresse de la fiche (`#/menu/<identifiant>`) est créée à partir du titre et **ne change plus** ensuite, pour que les liens déjà partagés restent valables.
- Un menu peut être **retiré de la carte** : il n'est plus visible ni commandable, mais reste dans l'espace de gestion.
- Un menu **déjà commandé ne peut pas être supprimé** : il est conservé pour l'historique des commandes et les statistiques. Un menu jamais commandé peut être supprimé.
- Modifier le prix ou le nombre minimum ne change pas les commandes déjà passées : leurs prix ont été enregistrés au moment de la commande.

### Photos

- 1 à 8 photos par menu ; la première est la photo principale, affichée sur la carte.
- Chaque photo a une **description** (5 à 255 caractères), lue aux personnes aveugles ou malvoyantes.
- Formats JPEG, PNG ou WebP, 3 Mo au maximum. Le type est vérifié à partir du contenu du fichier ; le fichier est renommé avec un nom aléatoire et le dossier `public/uploads/` n'exécute aucun script.
- Une photo retirée d'un menu est supprimée du serveur si plus aucun menu ne l'utilise.

### Plats

- Un plat a un nom (unique), une description facultative, une catégorie (entrée, plat ou dessert) et ses allergènes, choisis parmi les 14 allergènes réglementaires.
- Modifier un plat modifie tous les menus qui le proposent.
- Un plat **encore proposé dans un menu ne peut pas être supprimé** : il faut d'abord le retirer des menus concernés.

### Horaires

- Pour chaque jour : fermé, ou ouvert avec une heure d'ouverture antérieure à l'heure de fermeture.
- Les horaires sont affichés dans le pied de page de toutes les pages.

### Avis

- L'employé **valide** un avis pour le publier sur la page d'accueil, ou le **refuse**.
- Une décision peut être revue : un avis publié peut être retiré du site.
- L'équipe voit le nom complet du client et la commande concernée ; sur le site, seuls le prénom et l'initiale du nom sont publiés.

## Espace administrateur

Réservé à l'administrateur (José). Il dispose aussi de tous les outils de l'espace employé.

### Comptes employés

- L'administrateur crée un compte employé avec le nom, le prénom, l'**adresse e-mail (identifiant)** et un **mot de passe**, qui respecte la même politique qu'à l'inscription.
- L'employé reçoit un e-mail l'informant de la création de son compte, **sans le mot de passe** : l'administrateur le lui communique de vive voix.
- Le rôle « employé » est imposé par le serveur : **aucun compte administrateur ne peut être créé depuis l'application**.
- Un compte peut être **désactivé** (départ de l'employé) : il ne peut plus se connecter, ses demandes de réinitialisation de mot de passe en cours sont supprimées, et s'il était connecté son accès est coupé à la requête suivante. Le compte n'est pas supprimé : son nom reste dans l'historique des commandes. Il peut être réactivé.

### Statistiques

- Les données viennent de la **base NoSQL (MongoDB)**. Chaque création, modification, changement de statut ou annulation de commande y est recopié par le service de statistiques. MariaDB reste la référence : si la base MongoDB est vide, elle est remplie automatiquement à l'ouverture de la page ; le bouton « Resynchroniser » en refait une copie complète.
- Seuls les éléments utiles aux statistiques sont recopiés (menu, statut, nombre de personnes, montants, date) : **aucune donnée personnelle** du client.
- **Graphique** : nombre de commandes par menu, comparées sous forme de barres, avec un tableau détaillé.
- **Chiffre d'affaires par menu** = prix du menu après remise, **hors frais de livraison** *(interprétation)* ; les frais de livraison et le total encaissé sont affichés à part.
- Les commandes **annulées** ne sont comptées ni dans le nombre de commandes ni dans le chiffre d'affaires ; leur nombre est indiqué à part.
- **Filtres** : par menu et par période (depuis le début, 30 derniers jours, année en cours, année dernière ou dates choisies). La période porte sur la **date de la commande** *(interprétation)*. La date de fin ne peut pas précéder la date de début.
- Si le service de statistiques est indisponible, la page l'indique ; les commandes continuent de fonctionner et seront recopiées lors de la prochaine resynchronisation.
