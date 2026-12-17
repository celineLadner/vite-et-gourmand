# Base de données relationnelle

SGBD : **MariaDB 11.4** (moteur InnoDB, encodage `utf8mb4`).

- [`database/01_schema.sql`](../database/01_schema.sql) : création des tables, clés et contraintes.
- [`database/02_seed.sql`](../database/02_seed.sql) : données de démonstration (comptes, menus, commandes, avis).

## Modèle physique

```mermaid
erDiagram
    roles ||--o{ users : "possède"
    users ||--o{ orders : "passe"
    users |o--o{ orders : "annule"
    users ||--o{ reviews : "rédige"
    users |o--o{ reviews : "modère"
    users |o--o{ order_status_history : "change le statut"
    users ||--o{ password_resets : "demande"
    themes ||--o{ menus : "classe"
    diets ||--o{ menus : "adapte"
    menus ||--o{ menu_images : "illustré par"
    menus ||--o{ menu_dishes : "propose"
    dishes ||--o{ menu_dishes : "figure dans"
    dishes ||--o{ dish_allergens : "contient"
    allergens ||--o{ dish_allergens : "présent dans"
    menus ||--o{ orders : "commandé dans"
    orders ||--o{ order_status_history : "suivi par"
    orders ||--o| reviews : "évaluée par"

    roles {
        tinyint id PK
        varchar code UK
        varchar label
    }
    users {
        int id PK
        tinyint role_id FK
        varchar first_name
        varchar last_name
        varchar email UK
        varchar phone
        varchar address
        varchar postal_code
        varchar city
        varchar country
        varchar password_hash
        bool is_active
        datetime created_at
        datetime updated_at
    }
    themes {
        smallint id PK
        varchar label UK
    }
    diets {
        smallint id PK
        varchar label UK
    }
    menus {
        int id PK
        smallint theme_id FK
        smallint diet_id FK
        varchar slug UK
        varchar title
        text description
        smallint min_people
        decimal base_price
        smallint stock
        smallint lead_days
        text conditions
        bool is_active
        datetime created_at
        datetime updated_at
    }
    menu_images {
        int id PK
        int menu_id FK
        varchar url
        varchar alt
        smallint position
    }
    dishes {
        int id PK
        varchar name UK
        varchar description
        enum course
        bool is_active
        datetime created_at
        datetime updated_at
    }
    menu_dishes {
        int menu_id PK, FK
        int dish_id PK, FK
        smallint position
    }
    allergens {
        smallint id PK
        varchar label UK
    }
    dish_allergens {
        int dish_id PK, FK
        smallint allergen_id PK, FK
    }
    orders {
        int id PK
        varchar order_number UK
        int user_id FK
        int menu_id FK
        enum status
        varchar customer_first_name
        varchar customer_last_name
        varchar customer_email
        varchar customer_phone
        varchar delivery_address
        varchar delivery_postal_code
        varchar delivery_city
        date delivery_date
        time delivery_time
        decimal distance_km
        smallint people_count
        decimal menu_price
        decimal discount_amount
        decimal delivery_fee
        decimal total_price
        bool equipment_loan
        text customer_notes
        varchar cancellation_reason
        enum cancellation_contact
        int cancelled_by FK
        datetime created_at
        datetime updated_at
    }
    order_status_history {
        int id PK
        int order_id FK
        enum status
        int changed_by FK
        varchar note
        datetime changed_at
    }
    reviews {
        int id PK
        int order_id FK, UK
        int user_id FK
        tinyint rating
        text comment
        enum status
        int moderated_by FK
        datetime moderated_at
        datetime created_at
    }
    opening_hours {
        tinyint day_of_week PK
        varchar day_label
        time opens_at
        time closes_at
        bool is_closed
    }
    contact_messages {
        int id PK
        varchar email
        varchar title
        text message
        datetime created_at
    }
    password_resets {
        int id PK
        int user_id FK
        char token_hash UK
        datetime expires_at
        datetime used_at
        datetime created_at
    }
    login_attempts {
        int id PK
        varchar email
        varchar ip_address
        datetime attempted_at
    }
```

## Améliorations par rapport au MCD de l'énoncé

| MCD de l'énoncé | Choix retenu | Justification |
|---|---|---|
| `menu.regime` en texte **et** relation `adapte` vers `regime` | Clé étrangère `menus.diet_id` uniquement | Supprime la redondance : une seule source de vérité, pas d'incohérence possible. |
| `plat.photo` en `BLOB` | Table `menu_images` (URL + texte alternatif + ordre) | L'énoncé demande une **galerie** par menu. Stocker des binaires en base alourdit les sauvegardes et les requêtes ; le texte alternatif est requis par le RGAA. |
| Aucun type de plat | `dishes.course` (entrée / plat / dessert) | L'énoncé impose de distinguer entrées, plats et desserts. |
| `commande.statut` sans historique | Table `order_status_history` | Le client doit voir **chaque état avec sa date et son heure**. |
| Avis rattaché uniquement à l'utilisateur | `reviews.order_id` unique | Un avis n'est possible que sur une commande terminée, et une seule fois par commande. |
| Commande sans annulation détaillée | `cancellation_reason`, `cancellation_contact`, `cancelled_by` | L'employé doit renseigner le motif et le mode de contact (GSM ou mail). |
| Prix de la commande seulement | `menu_price`, `discount_amount`, `delivery_fee`, `total_price` | Détail du prix exigé avant validation ; **instantané** qui ne change pas si le menu est modifié ensuite. |
| Coordonnées du client lues dans `utilisateur` | Copie dans la commande | La commande reste exacte même si le client modifie son profil. |
| `role` 1,1 sans contrainte de désactivation | `users.is_active` | L'administrateur doit pouvoir rendre un compte employé inutilisable sans perdre l'historique. |
| `horaire.jour` en texte | `opening_hours.day_of_week` (1 à 7) | Tri fiable du lundi au dimanche, contrainte `CHECK`. |
| — | `password_resets` | Jeton de réinitialisation stocké **haché** (SHA-256), à durée de vie limitée et à usage unique. |
| — | `login_attempts` | Limitation des tentatives de connexion (protection contre la force brute). |
| — | `contact_messages` | Conservation des demandes de contact en plus de l'envoi par mail. |

## Intégrité des données

- **Clés étrangères** avec des règles adaptées :
  - `RESTRICT` empêche de supprimer un menu déjà commandé ou un utilisateur qui a des commandes.
  - `CASCADE` supprime les images et la composition d'un menu avec lui.
  - `SET NULL` conserve l'historique quand l'auteur d'un changement est supprimé.
- **Contraintes `CHECK`** : note entre 1 et 5, prix positifs, nombre de personnes ≥ 1, horaires cohérents.
- **Index** sur les colonnes utilisées par les filtres (thème, régime, prix, statut, date de livraison).
- **Suppression logique** (`is_active`) pour les menus, plats et comptes : l'historique des commandes est préservé.
- Les montants utilisent `DECIMAL(10,2)` : pas d'erreur d'arrondi, contrairement à `FLOAT`/`DOUBLE`.
