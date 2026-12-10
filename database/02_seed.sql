-- =============================================================================
-- Vite & Gourmand : données de démonstration
-- =============================================================================
-- À exécuter après 01_schema.sql.
-- Les dates des commandes sont relatives à la date d'import (CURDATE / NOW)
-- afin que la démonstration reste cohérente quel que soit le jour.
--
-- Comptes de démonstration (mots de passe à changer en production) :
--   Administrateur : jose@vite-gourmand.test      / Admin!Gourmand33
--   Employée       : julie@vite-gourmand.test     / Employe!Gourmand33
--   Utilisateurs   : marie.dupont@exemple.test    / Client!Gourmand33
--                    thomas.martin@exemple.test   / Client!Gourmand33
--   Compte désactivé (ancien employé) : paul@vite-gourmand.test
-- =============================================================================

SET NAMES utf8mb4;

-- -----------------------------------------------------------------------------
-- Rôles
-- -----------------------------------------------------------------------------
INSERT INTO roles (id, code, label) VALUES
    (1, 'user',     'Utilisateur'),
    (2, 'employee', 'Employé'),
    (3, 'admin',    'Administrateur');

-- -----------------------------------------------------------------------------
-- Utilisateurs (empreintes bcrypt générées avec password_hash)
-- -----------------------------------------------------------------------------
INSERT INTO users (id, role_id, first_name, last_name, email, phone, address, postal_code, city, password_hash, is_active) VALUES
    (1, 3, 'José',   'Martinez', 'jose@vite-gourmand.test',    '0556000001', '12 quai des Chartrons',     '33000', 'Bordeaux', '$2y$12$/MH1Cc7/VRfj.HYKnBbidekdyrykO1Q0gTpFxEFN7I0PBomy08cyq', 1),
    (2, 2, 'Julie',  'Bernard',  'julie@vite-gourmand.test',   '0556000002', '12 quai des Chartrons',     '33000', 'Bordeaux', '$2y$12$sR9QLxwSVs1yFBanPmOfbeiuKPPD7ERzCpXo0m6rRW3zJj.Z45GdO', 1),
    (3, 1, 'Marie',  'Dupont',   'marie.dupont@exemple.test',  '0612345678', '8 rue Sainte-Catherine',    '33000', 'Bordeaux', '$2y$12$uDJc1HF1weureHQlR2VWtuCyxK.280WVuxTnKE0sMGqT9dDGpEVgq', 1),
    (4, 1, 'Thomas', 'Martin',   'thomas.martin@exemple.test', '0698765432', '25 avenue de la Marne',     '33700', 'Mérignac', '$2y$12$uDJc1HF1weureHQlR2VWtuCyxK.280WVuxTnKE0sMGqT9dDGpEVgq', 1),
    (5, 2, 'Paul',   'Leroy',    'paul@vite-gourmand.test',    '0556000003', '3 place de la Bourse',      '33000', 'Bordeaux', '$2y$12$sR9QLxwSVs1yFBanPmOfbeiuKPPD7ERzCpXo0m6rRW3zJj.Z45GdO', 0);

-- -----------------------------------------------------------------------------
-- Thèmes, régimes, allergènes (les 14 allergènes réglementaires européens)
-- -----------------------------------------------------------------------------
INSERT INTO themes (id, label) VALUES
    (1, 'Classique'), (2, 'Noël'), (3, 'Pâques'), (4, 'Évènement');

INSERT INTO diets (id, label) VALUES
    (1, 'Classique'), (2, 'Végétarien'), (3, 'Vegan'), (4, 'Sans gluten');

INSERT INTO allergens (id, label) VALUES
    (1, 'Gluten'), (2, 'Crustacés'), (3, 'Œufs'), (4, 'Poissons'), (5, 'Arachides'),
    (6, 'Soja'), (7, 'Lait'), (8, 'Fruits à coque'), (9, 'Céleri'), (10, 'Moutarde'),
    (11, 'Sésame'), (12, 'Sulfites'), (13, 'Lupin'), (14, 'Mollusques');

-- -----------------------------------------------------------------------------
-- Plats (entrées 1-8, plats 9-16, desserts 17-23)
-- -----------------------------------------------------------------------------
INSERT INTO dishes (id, name, description, course) VALUES
    (1,  'Œuf parfait, crème de cèpes',                         'Œuf cuit à basse température, crème onctueuse de cèpes.',  'starter'),
    (2,  'Velouté froid de petits pois, menthe fraîche',         'Petits pois de saison et menthe du jardin.',                'starter'),
    (3,  'Houmous de betterave et pain aux graines',             'Houmous végétal coloré, pain maison aux graines.',          'starter'),
    (4,  'Terrine de légumes du marché et jeunes pousses',       'Terrine de légumes frais, salade de jeunes pousses.',       'starter'),
    (5,  'Asperges du Sud-Ouest, vinaigrette douce',             'Asperges blanches et vertes, vinaigrette à la moutarde.',   'starter'),
    (6,  'Velouté de potimarron, éclats de châtaignes',          'Velouté d''hiver, châtaignes torréfiées.',                  'starter'),
    (7,  'Foie gras mi-cuit, chutney de figues',                 'Foie gras maison, chutney de figues et brioche toastée.',   'starter'),
    (8,  'Carpaccio de légumes, agrumes et graines',             'Fines tranches de légumes croquants, agrumes et sésame.',   'starter'),
    (9,  'Suprême de volaille, jus réduit & pommes grenailles',  'Volaille fermière rôtie, jus corsé.',                       'main'),
    (10, 'Légumes rôtis, céréales anciennes & feta',             'Légumes de saison, petit épeautre et feta.',                'main'),
    (11, 'Courge rôtie, quinoa & sauce tahini',                  'Courge de saison, quinoa et sauce au sésame.',              'main'),
    (12, 'Parmentier de canard confit, salade croquante',        'Canard confit effiloché, purée maison.',                    'main'),
    (13, 'Risotto aux légumes verts et parmesan',                'Risotto crémeux, asperges, petits pois et parmesan.',       'main'),
    (14, 'Pintade fermière rôtie, farce fine & légumes glacés',  'Pintade rôtie, farce aux herbes, légumes glacés.',          'main'),
    (15, 'Dos de cabillaud, beurre blanc & légumes de saison',   'Cabillaud nacré, beurre blanc au citron.',                  'main'),
    (16, 'Curry de légumes au lait de coco, riz parfumé',        'Curry doux de légumes, riz basmati.',                       'main'),
    (17, 'Tarte fine aux poires et amandes',                     'Pâte feuilletée, poires pochées et crème d''amande.',       'dessert'),
    (18, 'Pavlova aux fruits de saison',                         'Meringue croustillante, chantilly et fruits frais.',        'dessert'),
    (19, 'Mousse au chocolat noir et aquafaba',                  'Mousse végétale au chocolat noir 70 %.',                    'dessert'),
    (20, 'Moelleux au chocolat, crème légère',                   'Cœur fondant et crème fouettée à la vanille.',              'dessert'),
    (21, 'Nid praliné aux éclats de noisette',                   'Dessert printanier praliné et noisettes torréfiées.',       'dessert'),
    (22, 'Bûche chocolat, noisette & praliné',                   'Bûche de fête chocolat noir et praliné maison.',            'dessert'),
    (23, 'Salade de fruits frais, sirop menthe-citron',          'Fruits de saison, sirop léger à la menthe.',                'dessert');

INSERT INTO dish_allergens (dish_id, allergen_id) VALUES
    (1, 3), (1, 7),
    (2, 7),
    (3, 1), (3, 11),
    (4, 3),
    (5, 10),
    (6, 7),
    (7, 1), (7, 12),
    (8, 11),
    (9, 7),
    (10, 1), (10, 7),
    (11, 11),
    (12, 7),
    (13, 7),
    (14, 1), (14, 7), (14, 9),
    (15, 4), (15, 7),
    (17, 1), (17, 3), (17, 7), (17, 8),
    (18, 3), (18, 7),
    (19, 6),
    (20, 1), (20, 3), (20, 7),
    (21, 3), (21, 7), (21, 8),
    (22, 1), (22, 3), (22, 7), (22, 8);

-- -----------------------------------------------------------------------------
-- Menus
-- -----------------------------------------------------------------------------
INSERT INTO menus (id, theme_id, diet_id, slug, title, description, min_people, base_price, stock, lead_days, conditions) VALUES
    (1, 1, 1, 'bord-de-garonne', 'Le Bord de Garonne',
        'Un menu généreux aux accents du Sud-Ouest, imaginé pour les grandes tablées entre amis ou en famille.',
        6, 168.00, 8, 5,
        'À commander au minimum 5 jours avant la prestation. Les plats chauds se conservent au réfrigérateur (0 à 4 °C) et se réchauffent au four avant dégustation.'),
    (2, 4, 2, 'jardin-de-saison', 'Le Jardin de saison',
        'Le meilleur des récoltes du moment, cuisiné simplement, avec soin et créativité.',
        6, 150.00, 12, 4,
        'À commander au minimum 4 jours avant la prestation. La composition peut évoluer selon les arrivages du marché. À conserver au frais.'),
    (3, 1, 3, 'escapade-vegetale', 'L''Escapade végétale',
        'Une parenthèse 100 % végétale, colorée et pleine de fraîcheur, sans aucun produit d''origine animale.',
        6, 174.00, 5, 7,
        'À commander au minimum 7 jours avant la prestation. Préparations sans produit animal, réalisées dans une cuisine qui manipule aussi des produits animaux.'),
    (4, 4, 1, 'fete-en-famille', 'La Fête en famille',
        'Une jolie fête autour de recettes conviviales, à partager sans compter.',
        8, 210.00, 4, 10,
        'À réserver 10 jours à l''avance. Merci de signaler les allergies connues au moment de la commande. Vaisselle de service prêtée : à restituer sous 10 jours ouvrés.'),
    (5, 3, 2, 'douceur-de-paques', 'La Douceur de Pâques',
        'Un menu printanier et lumineux, tout en douceur, pour se retrouver autour de la table.',
        6, 192.00, 7, 7,
        'Menu de saison proposé pendant la période de Pâques. Commande au minimum 7 jours avant la date souhaitée.'),
    (6, 2, 1, 'reveillon-bordelais', 'Le Réveillon bordelais',
        'Un grand menu de fête, raffiné et généreux, pour savourer les fêtes de fin d''année.',
        6, 288.00, 3, 14,
        'Réservation au minimum 14 jours à l''avance, dans la limite du stock disponible. Foie gras et poisson à conserver entre 0 et 4 °C et à consommer dans les 24 heures.'),
    (7, 4, 4, 'brunch-des-beaux-jours', 'Le Brunch des beaux jours',
        'Un brunch frais et gourmand, entièrement sans gluten, pour les anniversaires et les réunions entre amis.',
        10, 230.00, 6, 5,
        'À commander au minimum 5 jours avant la prestation. Recettes sans gluten préparées avec des ingrédients certifiés ; traces possibles.');

INSERT INTO menu_images (menu_id, url, alt, position) VALUES
    (1, 'https://images.unsplash.com/photo-1547592180-85f173990554?auto=format&fit=crop&w=900&q=80', 'Table gourmande garnie de légumes et de produits de saison', 1),
    (1, 'https://images.unsplash.com/photo-1414235077428-338989a2e8c0?auto=format&fit=crop&w=900&q=80', 'Plat raffiné dressé pour un repas convivial', 2),
    (2, 'https://images.unsplash.com/photo-1512621776951-a57141f2eefd?auto=format&fit=crop&w=900&q=80', 'Salade colorée de légumes frais, herbes et graines', 1),
    (2, 'https://images.unsplash.com/photo-1540420773420-3366772f4999?auto=format&fit=crop&w=900&q=80', 'Légumes de saison préparés avec des herbes fraîches', 2),
    (3, 'https://images.unsplash.com/photo-1540420773420-3366772f4999?auto=format&fit=crop&w=900&q=80', 'Assiette de salade fraîche aux légumes de saison', 1),
    (3, 'https://images.unsplash.com/photo-1512621776951-a57141f2eefd?auto=format&fit=crop&w=900&q=80', 'Assiette végétale de légumes et de graines', 2),
    (4, 'https://images.unsplash.com/photo-1505935428862-770b6f24f629?auto=format&fit=crop&w=900&q=80', 'Repas de fête dressé sur une table conviviale', 1),
    (4, 'https://images.unsplash.com/photo-1476224203421-9ac39bcb3327?auto=format&fit=crop&w=900&q=80', 'Préparation gourmande pour un repas festif', 2),
    (5, 'https://images.unsplash.com/photo-1476224203421-9ac39bcb3327?auto=format&fit=crop&w=900&q=80', 'Plat de saison joliment présenté avec légumes et herbes', 1),
    (5, 'https://images.unsplash.com/photo-1512621776951-a57141f2eefd?auto=format&fit=crop&w=900&q=80', 'Salade printanière et légumes frais', 2),
    (6, 'https://images.unsplash.com/photo-1414235077428-338989a2e8c0?auto=format&fit=crop&w=900&q=80', 'Dîner festif dressé dans une ambiance chaleureuse', 1),
    (6, 'https://images.unsplash.com/photo-1505935428862-770b6f24f629?auto=format&fit=crop&w=900&q=80', 'Table de fête dressée pour les convives', 2),
    (7, 'https://images.unsplash.com/photo-1533089860892-a7c6f0a88666?auto=format&fit=crop&w=900&q=80', 'Table de brunch garnie de fruits frais et de boissons', 1),
    (7, 'https://images.unsplash.com/photo-1540420773420-3366772f4999?auto=format&fit=crop&w=900&q=80', 'Assiette fraîche de légumes de saison', 2);

-- Composition des menus : plusieurs choix possibles par catégorie,
-- et un même plat peut apparaître dans plusieurs menus.
INSERT INTO menu_dishes (menu_id, dish_id, position) VALUES
    (1, 1, 1), (1, 7, 2), (1, 9, 3), (1, 15, 4), (1, 17, 5), (1, 20, 6),
    (2, 2, 1), (2, 4, 2), (2, 10, 3), (2, 13, 4), (2, 18, 5), (2, 23, 6),
    (3, 3, 1), (3, 5, 2), (3, 11, 3), (3, 16, 4), (3, 19, 5), (3, 23, 6),
    (4, 4, 1), (4, 8, 2), (4, 12, 3), (4, 9, 4), (4, 20, 5), (4, 18, 6),
    (5, 5, 1), (5, 2, 2), (5, 13, 3), (5, 21, 4), (5, 18, 5),
    (6, 6, 1), (6, 7, 2), (6, 14, 3), (6, 15, 4), (6, 22, 5), (6, 21, 6),
    (7, 8, 1), (7, 5, 2), (7, 16, 3), (7, 13, 4), (7, 23, 5), (7, 18, 6);

-- -----------------------------------------------------------------------------
-- Horaires (affichés dans le pied de page)
-- -----------------------------------------------------------------------------
INSERT INTO opening_hours (day_of_week, day_label, opens_at, closes_at, is_closed) VALUES
    (1, 'Lundi',    '09:00', '18:00', 0),
    (2, 'Mardi',    '09:00', '18:00', 0),
    (3, 'Mercredi', '09:00', '18:00', 0),
    (4, 'Jeudi',    '09:00', '18:00', 0),
    (5, 'Vendredi', '09:00', '19:00', 0),
    (6, 'Samedi',   '09:00', '13:00', 0),
    (7, 'Dimanche', NULL,    NULL,    1);

-- -----------------------------------------------------------------------------
-- Commandes de démonstration (un exemple de chaque statut)
-- Règles de prix : prix par personne = base_price / min_people ;
-- remise de 10 % dès min_people + 5 ; livraison hors Bordeaux = 5 € + 0,59 €/km.
-- -----------------------------------------------------------------------------
INSERT INTO orders (id, order_number, user_id, menu_id, status,
    customer_first_name, customer_last_name, customer_email, customer_phone,
    delivery_address, delivery_postal_code, delivery_city, delivery_date, delivery_time, distance_km,
    people_count, menu_price, discount_amount, delivery_fee, total_price, equipment_loan,
    cancellation_reason, cancellation_contact, cancelled_by, created_at) VALUES
    -- Terminées (avec avis)
    (1, 'VG-2026-0001', 4, 2, 'completed', 'Thomas', 'Martin', 'thomas.martin@exemple.test', '0698765432',
        '25 avenue de la Marne', '33700', 'Mérignac', CURDATE() - INTERVAL 50 DAY, '12:00', 12.0,
        6, 150.00, 0.00, 12.08, 162.08, 0, NULL, NULL, NULL, NOW() - INTERVAL 60 DAY),
    (2, 'VG-2026-0002', 3, 1, 'completed', 'Marie', 'Dupont', 'marie.dupont@exemple.test', '0612345678',
        '8 rue Sainte-Catherine', '33000', 'Bordeaux', CURDATE() - INTERVAL 40 DAY, '19:30', 0.0,
        6, 168.00, 0.00, 0.00, 168.00, 0, NULL, NULL, NULL, NOW() - INTERVAL 48 DAY),
    (3, 'VG-2026-0003', 4, 6, 'completed', 'Thomas', 'Martin', 'thomas.martin@exemple.test', '0698765432',
        '25 avenue de la Marne', '33700', 'Mérignac', CURDATE() - INTERVAL 25 DAY, '20:00', 12.0,
        12, 576.00, 57.60, 12.08, 530.48, 1, NULL, NULL, NULL, NOW() - INTERVAL 45 DAY),
    (4, 'VG-2026-0004', 3, 3, 'completed', 'Marie', 'Dupont', 'marie.dupont@exemple.test', '0612345678',
        '8 rue Sainte-Catherine', '33000', 'Bordeaux', CURDATE() - INTERVAL 10 DAY, '12:30', 0.0,
        8, 232.00, 0.00, 0.00, 232.00, 0, NULL, NULL, NULL, NOW() - INTERVAL 20 DAY),
    -- En attente du retour de matériel
    (5, 'VG-2026-0005', 4, 4, 'awaiting_equipment', 'Thomas', 'Martin', 'thomas.martin@exemple.test', '0698765432',
        '25 avenue de la Marne', '33700', 'Mérignac', CURDATE() - INTERVAL 3 DAY, '12:00', 12.0,
        10, 262.50, 0.00, 12.08, 274.58, 1, NULL, NULL, NULL, NOW() - INTERVAL 15 DAY),
    -- En préparation
    (6, 'VG-2026-0006', 3, 7, 'preparing', 'Marie', 'Dupont', 'marie.dupont@exemple.test', '0612345678',
        '8 rue Sainte-Catherine', '33000', 'Bordeaux', CURDATE() + INTERVAL 1 DAY, '11:00', 0.0,
        15, 345.00, 34.50, 0.00, 310.50, 0, NULL, NULL, NULL, NOW() - INTERVAL 8 DAY),
    -- Acceptée
    (7, 'VG-2026-0007', 3, 2, 'accepted', 'Marie', 'Dupont', 'marie.dupont@exemple.test', '0612345678',
        '8 rue Sainte-Catherine', '33000', 'Bordeaux', CURDATE() + INTERVAL 8 DAY, '19:00', 0.0,
        6, 150.00, 0.00, 0.00, 150.00, 0, NULL, NULL, NULL, NOW() - INTERVAL 2 DAY),
    -- En attente de validation (modifiable / annulable par le client)
    (8, 'VG-2026-0008', 4, 5, 'pending', 'Thomas', 'Martin', 'thomas.martin@exemple.test', '0698765432',
        '14 avenue Jean Jaurès', '33600', 'Pessac', CURDATE() + INTERVAL 12 DAY, '12:30', 9.0,
        6, 192.00, 0.00, 10.31, 202.31, 0, NULL, NULL, NULL, NOW() - INTERVAL 1 DAY),
    -- Annulée par l'équipe après contact téléphonique
    (9, 'VG-2026-0009', 3, 6, 'cancelled', 'Marie', 'Dupont', 'marie.dupont@exemple.test', '0612345678',
        '8 rue Sainte-Catherine', '33000', 'Bordeaux', CURDATE() + INTERVAL 20 DAY, '20:00', 0.0,
        6, 288.00, 0.00, 0.00, 288.00, 0,
        'Date indisponible : la cliente a préféré annuler plutôt que décaler la prestation.', 'phone', 2,
        NOW() - INTERVAL 4 DAY),
    -- Terminée sans avis (le client peut encore donner son avis)
    (10, 'VG-2026-0010', 4, 7, 'completed', 'Thomas', 'Martin', 'thomas.martin@exemple.test', '0698765432',
        '25 avenue de la Marne', '33700', 'Mérignac', CURDATE() - INTERVAL 5 DAY, '11:00', 12.0,
        10, 230.00, 0.00, 12.08, 242.08, 0, NULL, NULL, NULL, NOW() - INTERVAL 12 DAY);

INSERT INTO order_status_history (order_id, status, changed_by, note, changed_at) VALUES
    (1, 'pending',            4, NULL, NOW() - INTERVAL 60 DAY),
    (1, 'accepted',           2, NULL, NOW() - INTERVAL 59 DAY),
    (1, 'preparing',          2, NULL, NOW() - INTERVAL 51 DAY),
    (1, 'delivering',         2, NULL, NOW() - INTERVAL 50 DAY - INTERVAL 2 HOUR),
    (1, 'delivered',          2, NULL, NOW() - INTERVAL 50 DAY),
    (1, 'completed',          2, NULL, NOW() - INTERVAL 50 DAY + INTERVAL 1 HOUR),
    (2, 'pending',            3, NULL, NOW() - INTERVAL 48 DAY),
    (2, 'accepted',           2, NULL, NOW() - INTERVAL 47 DAY),
    (2, 'preparing',          2, NULL, NOW() - INTERVAL 41 DAY),
    (2, 'delivering',         2, NULL, NOW() - INTERVAL 40 DAY - INTERVAL 2 HOUR),
    (2, 'delivered',          2, NULL, NOW() - INTERVAL 40 DAY),
    (2, 'completed',          2, NULL, NOW() - INTERVAL 40 DAY + INTERVAL 1 HOUR),
    (3, 'pending',            4, NULL, NOW() - INTERVAL 45 DAY),
    (3, 'accepted',           1, NULL, NOW() - INTERVAL 44 DAY),
    (3, 'preparing',          2, NULL, NOW() - INTERVAL 26 DAY),
    (3, 'delivering',         2, NULL, NOW() - INTERVAL 25 DAY - INTERVAL 2 HOUR),
    (3, 'delivered',          2, NULL, NOW() - INTERVAL 25 DAY),
    (3, 'awaiting_equipment', 2, 'Vaisselle de service prêtée.', NOW() - INTERVAL 25 DAY + INTERVAL 1 HOUR),
    (3, 'completed',          2, 'Matériel restitué complet.', NOW() - INTERVAL 20 DAY),
    (4, 'pending',            3, NULL, NOW() - INTERVAL 20 DAY),
    (4, 'accepted',           2, NULL, NOW() - INTERVAL 19 DAY),
    (4, 'preparing',          2, NULL, NOW() - INTERVAL 11 DAY),
    (4, 'delivering',         2, NULL, NOW() - INTERVAL 10 DAY - INTERVAL 2 HOUR),
    (4, 'delivered',          2, NULL, NOW() - INTERVAL 10 DAY),
    (4, 'completed',          2, NULL, NOW() - INTERVAL 10 DAY + INTERVAL 1 HOUR),
    (5, 'pending',            4, NULL, NOW() - INTERVAL 15 DAY),
    (5, 'accepted',           2, NULL, NOW() - INTERVAL 14 DAY),
    (5, 'preparing',          2, NULL, NOW() - INTERVAL 4 DAY),
    (5, 'delivering',         2, NULL, NOW() - INTERVAL 3 DAY - INTERVAL 2 HOUR),
    (5, 'delivered',          2, NULL, NOW() - INTERVAL 3 DAY),
    (5, 'awaiting_equipment', 2, 'Vaisselle et réchauds prêtés.', NOW() - INTERVAL 3 DAY + INTERVAL 1 HOUR),
    (6, 'pending',            3, NULL, NOW() - INTERVAL 8 DAY),
    (6, 'accepted',           2, NULL, NOW() - INTERVAL 7 DAY),
    (6, 'preparing',          2, NULL, NOW() - INTERVAL 3 HOUR),
    (7, 'pending',            3, NULL, NOW() - INTERVAL 2 DAY),
    (7, 'accepted',           2, NULL, NOW() - INTERVAL 1 DAY),
    (8, 'pending',            4, NULL, NOW() - INTERVAL 1 DAY),
    (9, 'pending',            3, NULL, NOW() - INTERVAL 4 DAY),
    (9, 'cancelled',          2, 'Contact téléphonique avec la cliente avant annulation.', NOW() - INTERVAL 3 DAY),
    (10, 'pending',           4, NULL, NOW() - INTERVAL 12 DAY),
    (10, 'accepted',          2, NULL, NOW() - INTERVAL 11 DAY),
    (10, 'preparing',         2, NULL, NOW() - INTERVAL 6 DAY),
    (10, 'delivering',        2, NULL, NOW() - INTERVAL 5 DAY - INTERVAL 2 HOUR),
    (10, 'delivered',         2, NULL, NOW() - INTERVAL 5 DAY),
    (10, 'completed',         2, NULL, NOW() - INTERVAL 5 DAY + INTERVAL 1 HOUR);

-- -----------------------------------------------------------------------------
-- Avis (seuls les avis « approved » sont publiés sur la page d'accueil)
-- -----------------------------------------------------------------------------
INSERT INTO reviews (order_id, user_id, rating, comment, status, moderated_by, moderated_at, created_at) VALUES
    (1, 4, 5, 'Des légumes délicieux et une présentation superbe. Nos invités ont adoré, livraison à l''heure !',
        'approved', 2, NOW() - INTERVAL 48 DAY, NOW() - INTERVAL 49 DAY),
    (2, 3, 5, 'Un repas généreux et savoureux, exactement comme chez Julie et José depuis des années. Merci !',
        'approved', 2, NOW() - INTERVAL 38 DAY, NOW() - INTERVAL 39 DAY),
    (3, 4, 4, 'Réveillon parfait, le foie gras était excellent. Petit bémol sur le délai de livraison.',
        'approved', 1, NOW() - INTERVAL 18 DAY, NOW() - INTERVAL 19 DAY),
    (4, 3, 5, 'Menu vegan bluffant, même les plus sceptiques de la famille se sont resservis.',
        'pending', NULL, NULL, NOW() - INTERVAL 9 DAY);

-- -----------------------------------------------------------------------------
-- Message de contact
-- -----------------------------------------------------------------------------
INSERT INTO contact_messages (email, title, message, created_at) VALUES
    ('claire.petit@exemple.test', 'Mariage en juin', 'Bonjour, proposez-vous des menus pour 80 personnes ? Merci.', NOW() - INTERVAL 5 DAY);
