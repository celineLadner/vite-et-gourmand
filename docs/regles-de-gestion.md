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
