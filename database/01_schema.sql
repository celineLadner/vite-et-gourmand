-- =============================================================================
-- Vite & Gourmand : création de la structure de la base de données (MariaDB)
-- =============================================================================
-- Exécuter ce script dans une base vide encodée en utf8mb4.
-- ATTENTION : il supprime puis recrée toutes les tables (données perdues).
-- Avec Docker, il est joué automatiquement à la première création du volume.
-- =============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS login_attempts;
DROP TABLE IF EXISTS password_resets;
DROP TABLE IF EXISTS contact_messages;
DROP TABLE IF EXISTS reviews;
DROP TABLE IF EXISTS order_status_history;
DROP TABLE IF EXISTS orders;
DROP TABLE IF EXISTS dish_allergens;
DROP TABLE IF EXISTS menu_dishes;
DROP TABLE IF EXISTS menu_images;
DROP TABLE IF EXISTS menus;
DROP TABLE IF EXISTS dishes;
DROP TABLE IF EXISTS allergens;
DROP TABLE IF EXISTS diets;
DROP TABLE IF EXISTS themes;
DROP TABLE IF EXISTS opening_hours;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS roles;

SET FOREIGN_KEY_CHECKS = 1;

-- -----------------------------------------------------------------------------
-- Utilisateurs et rôles
-- -----------------------------------------------------------------------------

CREATE TABLE roles (
    id    TINYINT UNSIGNED NOT NULL,
    code  VARCHAR(30)      NOT NULL COMMENT 'Identifiant technique utilisé par le code',
    label VARCHAR(50)      NOT NULL COMMENT 'Libellé affiché',
    PRIMARY KEY (id),
    UNIQUE KEY uq_roles_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
    id            INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    role_id       TINYINT UNSIGNED NOT NULL,
    first_name    VARCHAR(100)     NOT NULL,
    last_name     VARCHAR(100)     NOT NULL,
    email         VARCHAR(254)     NOT NULL COMMENT 'Sert d''identifiant de connexion',
    phone         VARCHAR(20)      NOT NULL,
    address       VARCHAR(255)     NOT NULL,
    postal_code   VARCHAR(10)      NOT NULL,
    city          VARCHAR(100)     NOT NULL,
    country       VARCHAR(60)      NOT NULL DEFAULT 'France',
    password_hash VARCHAR(255)     NOT NULL COMMENT 'Empreinte bcrypt/argon2 (password_hash)',
    is_active     TINYINT(1)       NOT NULL DEFAULT 1 COMMENT '0 = compte désactivé (ex. départ d''un employé)',
    created_at    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_role (role_id, is_active),
    CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles (id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Catalogue : thèmes, régimes, menus, plats, allergènes
-- -----------------------------------------------------------------------------

CREATE TABLE themes (
    id    SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    label VARCHAR(50)       NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_themes_label (label)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE diets (
    id    SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    label VARCHAR(50)       NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_diets_label (label)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE menus (
    id          INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    theme_id    SMALLINT UNSIGNED NOT NULL,
    diet_id     SMALLINT UNSIGNED NOT NULL,
    slug        VARCHAR(120)      NOT NULL COMMENT 'Identifiant lisible utilisé dans les URL',
    title       VARCHAR(150)      NOT NULL,
    description TEXT              NOT NULL,
    min_people  SMALLINT UNSIGNED NOT NULL,
    base_price  DECIMAL(10,2)     NOT NULL COMMENT 'Prix TTC pour le nombre minimum de personnes',
    stock       SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Nombre de commandes encore possibles',
    lead_days   SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Délai minimum de commande (jours)',
    conditions  TEXT              NOT NULL COMMENT 'Conditions à mettre en évidence (délai, conservation...)',
    is_active   TINYINT(1)        NOT NULL DEFAULT 1,
    created_at  DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_menus_slug (slug),
    KEY idx_menus_filters (is_active, theme_id, diet_id, base_price),
    CONSTRAINT fk_menus_theme FOREIGN KEY (theme_id) REFERENCES themes (id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_menus_diet FOREIGN KEY (diet_id) REFERENCES diets (id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_menus_min_people CHECK (min_people >= 1),
    CONSTRAINT chk_menus_price CHECK (base_price >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Galerie d'images d'un menu (plusieurs images ordonnées)
CREATE TABLE menu_images (
    id       INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    menu_id  INT UNSIGNED      NOT NULL,
    url      VARCHAR(500)      NOT NULL,
    alt      VARCHAR(255)      NOT NULL COMMENT 'Texte alternatif (accessibilité RGAA)',
    position SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    KEY idx_menu_images_menu (menu_id, position),
    CONSTRAINT fk_menu_images_menu FOREIGN KEY (menu_id) REFERENCES menus (id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE dishes (
    id          INT UNSIGNED                       NOT NULL AUTO_INCREMENT,
    name        VARCHAR(150)                       NOT NULL,
    description VARCHAR(255)                       NULL,
    course      ENUM('starter', 'main', 'dessert') NOT NULL COMMENT 'Entrée, plat ou dessert',
    is_active   TINYINT(1)                         NOT NULL DEFAULT 1,
    created_at  DATETIME                           NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME                           NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_dishes_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Association N-N : un plat peut figurer dans plusieurs menus
CREATE TABLE menu_dishes (
    menu_id  INT UNSIGNED      NOT NULL,
    dish_id  INT UNSIGNED      NOT NULL,
    position SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (menu_id, dish_id),
    KEY idx_menu_dishes_dish (dish_id),
    CONSTRAINT fk_menu_dishes_menu FOREIGN KEY (menu_id) REFERENCES menus (id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_menu_dishes_dish FOREIGN KEY (dish_id) REFERENCES dishes (id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE allergens (
    id    SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    label VARCHAR(60)       NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_allergens_label (label)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Association N-N : un plat peut contenir plusieurs allergènes
CREATE TABLE dish_allergens (
    dish_id     INT UNSIGNED      NOT NULL,
    allergen_id SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (dish_id, allergen_id),
    KEY idx_dish_allergens_allergen (allergen_id),
    CONSTRAINT fk_dish_allergens_dish FOREIGN KEY (dish_id) REFERENCES dishes (id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_dish_allergens_allergen FOREIGN KEY (allergen_id) REFERENCES allergens (id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Commandes
-- -----------------------------------------------------------------------------

CREATE TABLE orders (
    id                   INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    order_number         VARCHAR(20)       NOT NULL COMMENT 'Numéro lisible, ex. VG-2026-0001',
    user_id              INT UNSIGNED      NOT NULL,
    menu_id              INT UNSIGNED      NOT NULL,
    status               ENUM('pending', 'accepted', 'preparing', 'delivering', 'delivered',
                              'awaiting_equipment', 'completed', 'cancelled')
                                           NOT NULL DEFAULT 'pending',
    -- Instantané des coordonnées du client au moment de la commande
    customer_first_name  VARCHAR(100)      NOT NULL,
    customer_last_name   VARCHAR(100)      NOT NULL,
    customer_email       VARCHAR(254)      NOT NULL,
    customer_phone       VARCHAR(20)       NOT NULL,
    -- Prestation
    delivery_address     VARCHAR(255)      NOT NULL,
    delivery_postal_code VARCHAR(10)       NOT NULL,
    delivery_city        VARCHAR(100)      NOT NULL,
    delivery_date        DATE              NOT NULL,
    delivery_time        TIME              NOT NULL,
    distance_km          DECIMAL(6,1)      NOT NULL DEFAULT 0 COMMENT 'Distance depuis Bordeaux (0 si Bordeaux)',
    people_count         SMALLINT UNSIGNED NOT NULL,
    -- Instantané des prix, recalculés côté serveur
    menu_price           DECIMAL(10,2)     NOT NULL COMMENT 'Prix du menu avant remise',
    discount_amount      DECIMAL(10,2)     NOT NULL DEFAULT 0 COMMENT 'Remise de 10 % si min + 5 personnes',
    delivery_fee         DECIMAL(10,2)     NOT NULL DEFAULT 0 COMMENT '5 € + 0,59 €/km hors Bordeaux',
    total_price          DECIMAL(10,2)     NOT NULL,
    equipment_loan       TINYINT(1)        NOT NULL DEFAULT 0 COMMENT 'Matériel prêté au client',
    customer_notes       TEXT              NULL,
    -- Annulation (par le client ou par l'équipe après contact)
    cancellation_reason  VARCHAR(500)      NULL,
    cancellation_contact ENUM('phone', 'email') NULL COMMENT 'Mode de contact utilisé avant annulation',
    cancelled_by         INT UNSIGNED      NULL,
    created_at           DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_orders_number (order_number),
    KEY idx_orders_user (user_id, created_at),
    KEY idx_orders_status (status, delivery_date),
    KEY idx_orders_menu (menu_id, delivery_date),
    CONSTRAINT fk_orders_user FOREIGN KEY (user_id) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_orders_menu FOREIGN KEY (menu_id) REFERENCES menus (id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_orders_cancelled_by FOREIGN KEY (cancelled_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT chk_orders_people CHECK (people_count >= 1),
    CONSTRAINT chk_orders_prices CHECK (menu_price >= 0 AND discount_amount >= 0
                                        AND delivery_fee >= 0 AND total_price >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Suivi daté de chaque changement de statut (affiché au client)
CREATE TABLE order_status_history (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id   INT UNSIGNED NOT NULL,
    status     ENUM('pending', 'accepted', 'preparing', 'delivering', 'delivered',
                    'awaiting_equipment', 'completed', 'cancelled') NOT NULL,
    changed_by INT UNSIGNED NULL COMMENT 'Utilisateur à l''origine du changement',
    note       VARCHAR(500) NULL,
    changed_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_history_order (order_id, changed_at),
    CONSTRAINT fk_history_order FOREIGN KEY (order_id) REFERENCES orders (id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_history_user FOREIGN KEY (changed_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Avis : un seul avis par commande terminée, publié après modération
CREATE TABLE reviews (
    id           INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    order_id     INT UNSIGNED     NOT NULL,
    user_id      INT UNSIGNED     NOT NULL,
    rating       TINYINT UNSIGNED NOT NULL,
    comment      TEXT             NOT NULL,
    status       ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    moderated_by INT UNSIGNED     NULL,
    moderated_at DATETIME         NULL,
    created_at   DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_reviews_order (order_id),
    KEY idx_reviews_status (status, created_at),
    CONSTRAINT fk_reviews_order FOREIGN KEY (order_id) REFERENCES orders (id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_reviews_user FOREIGN KEY (user_id) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_reviews_moderator FOREIGN KEY (moderated_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT chk_reviews_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Informations de l'entreprise et contact
-- -----------------------------------------------------------------------------

-- Horaires d'ouverture (1 = lundi ... 7 = dimanche)
CREATE TABLE opening_hours (
    day_of_week TINYINT UNSIGNED NOT NULL,
    day_label   VARCHAR(10)      NOT NULL,
    opens_at    TIME             NULL,
    closes_at   TIME             NULL,
    is_closed   TINYINT(1)       NOT NULL DEFAULT 0,
    PRIMARY KEY (day_of_week),
    CONSTRAINT chk_hours_day CHECK (day_of_week BETWEEN 1 AND 7),
    CONSTRAINT chk_hours_range CHECK (is_closed = 1 OR (opens_at IS NOT NULL AND closes_at > opens_at))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE contact_messages (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    email      VARCHAR(254) NOT NULL,
    title      VARCHAR(150) NOT NULL,
    message    TEXT         NOT NULL,
    ip_address VARCHAR(45)  NULL,  -- limitation des envois répétés (anti-abus)
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_contact_date (created_at),
    KEY idx_contact_ip (ip_address, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Sécurité
-- -----------------------------------------------------------------------------

-- Jetons de réinitialisation de mot de passe : seule l'empreinte SHA-256 est stockée
CREATE TABLE password_resets (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED NOT NULL,
    token_hash CHAR(64)     NOT NULL,
    expires_at DATETIME     NOT NULL,
    used_at    DATETIME     NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_password_resets_token (token_hash),
    KEY idx_password_resets_user (user_id, created_at),
    CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tentatives de connexion échouées (limitation des attaques par force brute)
CREATE TABLE login_attempts (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    email        VARCHAR(254) NOT NULL,
    ip_address   VARCHAR(45)  NOT NULL,
    attempted_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_login_attempts_email (email, attempted_at),
    KEY idx_login_attempts_ip (ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
