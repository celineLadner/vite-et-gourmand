# Charte graphique

## Identité

Ambiance chaleureuse et artisanale : un vert profond évoque le produit frais et le sérieux de la maison, un orange terre cuite rappelle la cuisine et la convivialité, et un fond crème adoucit l'ensemble.

## Palette de couleurs

| Rôle | Variable CSS | Couleur | Usage |
|---|---|---|---|
| Fond principal | `--color-cream` | `#f7f4ed` | Arrière-plan des pages |
| Fond des cartes | `--color-paper` | `#fffefa` | Cartes, formulaires |
| Texte | `--color-ink` | `#25372e` | Texte courant |
| Texte secondaire | `--color-muted` | `#5c645c` | Légendes, informations annexes |
| Vert principal | `--color-green` | `#354c3b` | Boutons, bandeau, liens actifs |
| Vert foncé | `--color-green-dark` | `#283b2f` | Titres, pied de page |
| Vert pâle | `--color-green-pale` | `#e9ede4` | Sections alternées |
| Orange décoratif | `--color-accent` | `#d77a4a` | Pictogrammes et ornements uniquement |
| Orange texte | `--color-accent-text` | `#a8532a` | Surtitres, étoiles, texte d'accent |
| Orange bouton | `--color-accent-button` | `#b35a2e` | Bouton d'action principal |
| Orange pâle | `--color-accent-pale` | `#f7e8dd` | Encadrés d'information |
| Orange soutenu | `--color-accent-strong` | `#93471f` | Texte orange posé sur l'orange pâle (conditions, allergènes, statuts) |
| Contour des champs | `--color-field-border` | `#7d847b` | Bordure des champs de formulaire |

## Accessibilité des couleurs (RGAA, critère 3.2)

Le RGAA impose un contraste minimal de **4,5:1** pour le texte courant. Chaque combinaison a été mesurée selon la formule de luminance relative du WCAG 2.1 :

| Combinaison | Contraste | Conforme |
|---|---|---|
| Texte `#25372e` sur fond crème | 11,49:1 | ✅ |
| Texte secondaire `#5c645c` sur fond crème | 5,57:1 | ✅ |
| Orange texte `#a8532a` sur fond crème | 4,86:1 | ✅ |
| Blanc sur bouton vert `#354c3b` | 9,34:1 | ✅ |
| Blanc sur bouton orange `#b35a2e` | 4,75:1 | ✅ |
| Crème sur pied de page `#283b2f` | 10,88:1 | ✅ |
| Orange soutenu `#93471f` sur orange pâle | 5,55:1 | ✅ |

La première version de la maquette utilisait un gris `#6e766e` (4,27:1), un orange `#d77a4a` pour du texte (2,82:1) et pour un bouton à texte blanc (3,10:1). Ces trois couleurs ont été assombries en conservant leur teinte. L'orange d'origine est réservé aux éléments décoratifs, qui ne sont pas soumis à ce seuil.

Un second contrôle a relevé l'orange texte `#a8532a` sur l'orange pâle à 4,46:1, juste sous le seuil : les textes posés sur ce fond utilisent désormais `#93471f`, la même teinte assombrie.

Les composants d'interface doivent atteindre **3:1** avec leur environnement (RGAA, critère 3.3). Le contour des champs `#b9b5a8` ne donnait que 2,05:1 sur fond blanc ; il est remplacé par `#7d847b` (3,85:1).

## Typographie

| Usage | Police | Graisses |
|---|---|---|
| Titres | **Playfair Display** (serif, élégante, évoque la gastronomie) | 400 à 900, italique |
| Texte courant | **DM Sans** (sans-serif, très lisible à l'écran) | 100 à 1000 |

Les deux polices sont sous licence libre SIL Open Font License. Elles sont **hébergées sur notre serveur** (format woff2, polices variables, sous-ensemble latin) et non chargées depuis Google Fonts. Ce choix évite de transmettre l'adresse IP des visiteurs à un tiers : un tribunal allemand a jugé ce transfert contraire au RGPD (LG München, 20 janvier 2022). Il supprime aussi une dépendance externe et simplifie la politique de sécurité du contenu (CSP).

Tailles fluides avec `clamp()` : le titre principal varie de 2,1 rem sur mobile à 3,6 rem sur grand écran.

## Composants

- **Boutons** : forme de pilule, hauteur minimale de 48 px (cible tactile confortable), en trois variantes : vert (principal), orange (action mise en avant) et contour.
- **Cartes** : fond `--color-paper`, coins arrondis de 18 px, ombre douce.
- **Focus clavier** : contour orange de 3 px toujours visible.

## Responsive

Conception **mobile d'abord**. Deux points de rupture :

- 760 px : grilles de 2 ou 3 colonnes, pied de page en 3 colonnes ;
- 900 px : navigation horizontale (menu repliable en dessous).
