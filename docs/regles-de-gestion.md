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

## Prix d'une commande

- Prix par personne = prix du menu ÷ nombre minimum de personnes.
- Nombre de personnes ≥ minimum du menu (obligatoire).
- **Remise de 10 %** sur le prix du menu dès *minimum + 5* personnes.
- **Livraison** gratuite à Bordeaux. Ailleurs : 5 € + 0,59 € par kilomètre.
- Les prix sont toujours recalculés côté serveur ; ceux envoyés par le navigateur ne sont jamais utilisés.
