-- ============================================================
-- Wayfare — Full MySQL Database Setup
-- Run this file once in phpMyAdmin or MySQL CLI to create the
-- database, tables, and seed data.
-- ============================================================

CREATE DATABASE IF NOT EXISTS `wayfare`
  DEFAULT CHARACTER SET utf8mb4
  DEFAULT COLLATE utf8mb4_unicode_ci;

USE `wayfare`;

-- ============================================================
-- 1. USERS — sign-up / sign-in (password hashed with PHP)
-- ============================================================
CREATE TABLE IF NOT EXISTS `users` (
  `id`            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `name`          VARCHAR(120)  NOT NULL,
  `email`         VARCHAR(255)  NOT NULL,
  `role`          ENUM('user','admin') NOT NULL DEFAULT 'user',
  `password_hash` VARCHAR(255)  NOT NULL,
  `created_at`    TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 2. PASSWORD_RESETS — reset tokens for forgot password flow
-- ============================================================
CREATE TABLE IF NOT EXISTS `password_resets` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email`      VARCHAR(255) NOT NULL,
  `token`      VARCHAR(64)  NOT NULL,
  `expires_at` DATETIME     NOT NULL,
  `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_password_resets_token` (`token`),
  KEY `idx_password_resets_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 3. ROUTES — bus / train / flight schedules displayed on the
--    home page ("Popular routes") and search results page.
-- ============================================================
CREATE TABLE IF NOT EXISTS `routes` (
  `id`        INT UNSIGNED    NOT NULL AUTO_INCREMENT,
  `type`      ENUM('bus','train','flight') NOT NULL,
  `from_city` VARCHAR(100)    NOT NULL,
  `to_city`   VARCHAR(100)    NOT NULL,
  `operator`  VARCHAR(150)    NOT NULL DEFAULT '',
  `price`     DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
  `duration`  VARCHAR(50)     NOT NULL DEFAULT '',
  `departs`   VARCHAR(50)     NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `idx_routes_type_cities` (`type`, `from_city`, `to_city`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 4. BOOKINGS — created when a signed-in user books transport
-- ============================================================
CREATE TABLE IF NOT EXISTS `bookings` (
  `id`                   INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `user_id`              INT UNSIGNED  NOT NULL,
  `route_id`             INT UNSIGNED  NOT NULL,
  `travel_date`          DATE          DEFAULT NULL,
  `passengers`           VARCHAR(30)   NOT NULL DEFAULT '1 passenger',
  `seat_numbers`         VARCHAR(100)  DEFAULT NULL,
  `travel_class`         VARCHAR(50)   NOT NULL DEFAULT 'Economy',
  `total_price`          DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `payment_method`       VARCHAR(50)   NOT NULL DEFAULT 'Credit / Debit Card',
  `status`               ENUM('confirmed','cancelled') NOT NULL DEFAULT 'confirmed',
  `cancellation_fee`     DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `refund_amount`        DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `cancelled_at`         DATETIME      DEFAULT NULL,
  `cancelled_view_count` INT UNSIGNED  NOT NULL DEFAULT 0,
  `booked_at`            TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_bookings_user` (`user_id`),
  FOREIGN KEY (`user_id`)  REFERENCES `users`(`id`)  ON DELETE CASCADE,
  FOREIGN KEY (`route_id`) REFERENCES `routes`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 5. EVENTS — concerts, sports, festivals & shows
-- ============================================================
CREATE TABLE IF NOT EXISTS `events` (
  `id`          INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `title`       VARCHAR(255)  NOT NULL,
  `description` TEXT          NOT NULL,
  `venue`       VARCHAR(255)  NOT NULL,
  `city`        VARCHAR(100)  NOT NULL,
  `event_date`  DATE          NOT NULL,
  `event_time`  VARCHAR(50)   NOT NULL,
  `image`       VARCHAR(255)  NOT NULL,
  `category`    VARCHAR(100)  NOT NULL DEFAULT 'Concerts',
  `status`      ENUM('active','upcoming','sold_out','cancelled') NOT NULL DEFAULT 'active',
  `created_at`  TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_events_city_category` (`city`, `category`, `event_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 6. EVENT_TICKETS — ticket tiers, prices and inventory
-- ============================================================
CREATE TABLE IF NOT EXISTS `event_tickets` (
  `id`                 INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `event_id`           INT UNSIGNED  NOT NULL,
  `ticket_type`        VARCHAR(100)  NOT NULL,
  `price`              DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `total_quantity`     INT UNSIGNED  NOT NULL DEFAULT 100,
  `available_quantity` INT UNSIGNED  NOT NULL DEFAULT 100,
  `created_at`         TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_event_tickets_event` (`event_id`),
  FOREIGN KEY (`event_id`) REFERENCES `events`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 7. EVENT_BOOKINGS — event ticket purchase records
-- ============================================================
CREATE TABLE IF NOT EXISTS `event_bookings` (
  `id`                   INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `user_id`              INT UNSIGNED  NOT NULL,
  `event_id`             INT UNSIGNED  NOT NULL,
  `ticket_id`            INT UNSIGNED  NOT NULL,
  `quantity`             INT UNSIGNED  NOT NULL DEFAULT 1,
  `total_price`          DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `payment_method`       VARCHAR(50)   NOT NULL DEFAULT 'Credit / Debit Card',
  `status`               ENUM('confirmed','cancelled') NOT NULL DEFAULT 'confirmed',
  `cancellation_fee`     DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `refund_amount`        DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `cancelled_at`         DATETIME      DEFAULT NULL,
  `cancelled_view_count` INT UNSIGNED  NOT NULL DEFAULT 0,
  `booking_code`         VARCHAR(32)   NOT NULL,
  `booked_at`            TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_event_bookings_user` (`user_id`),
  FOREIGN KEY (`user_id`)   REFERENCES `users`(`id`)         ON DELETE CASCADE,
  FOREIGN KEY (`event_id`)  REFERENCES `events`(`id`)        ON DELETE CASCADE,
  FOREIGN KEY (`ticket_id`) REFERENCES `event_tickets`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 8. NEWSLETTER_SUBSCRIBERS — homepage newsletter form
-- ============================================================
CREATE TABLE IF NOT EXISTS `newsletter_subscribers` (
  `id`            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `email`         VARCHAR(255)  NOT NULL,
  `subscribed_at` TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_newsletter_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 9. PARTNERS — partner application form
-- ============================================================
CREATE TABLE IF NOT EXISTS `partners` (
  `id`              INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `business_name`   VARCHAR(200)  NOT NULL,
  `contact_person`  VARCHAR(150)  NOT NULL,
  `email`           VARCHAR(255)  NOT NULL,
  `service_type`    VARCHAR(80)   NOT NULL DEFAULT 'Bus operator',
  `message`         TEXT          NOT NULL,
  `status`          ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `submitted_at`    TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 10. ATTRACTIONS — tourist spots and cultural landmarks
-- ============================================================
CREATE TABLE IF NOT EXISTS `attractions` (
  `id`           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `name`         VARCHAR(255)  NOT NULL,
  `city`         VARCHAR(100)  NOT NULL,
  `province`     VARCHAR(100)  NOT NULL DEFAULT 'Punjab',
  `description`  TEXT          NOT NULL,
  `image`        VARCHAR(255)  NOT NULL DEFAULT 'images.jpg',
  `location`     VARCHAR(255)  NOT NULL DEFAULT '',
  `opening_time` VARCHAR(50)   NOT NULL DEFAULT '09:00 AM',
  `closing_time` VARCHAR(50)   NOT NULL DEFAULT '06:00 PM',
  `category`     VARCHAR(100)  NOT NULL DEFAULT 'Historical',
  `entry_price`  DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `status`       ENUM('active','upcoming','maintenance','inactive') NOT NULL DEFAULT 'active',
  `created_at`   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_attractions_city` (`city`),
  KEY `idx_attractions_cat` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 11. GUIDES — certified local tour guides
-- ============================================================
CREATE TABLE IF NOT EXISTS `guides` (
  `id`               INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `name`             VARCHAR(150)  NOT NULL,
  `profile_image`    VARCHAR(255)  NOT NULL DEFAULT 'folk.jpg',
  `city`             VARCHAR(100)  NOT NULL,
  `languages`        VARCHAR(255)  NOT NULL DEFAULT 'English, Urdu',
  `experience_years` INT UNSIGNED  NOT NULL DEFAULT 3,
  `description`      TEXT          NOT NULL,
  `price`            DECIMAL(10,2) NOT NULL DEFAULT 2500.00,
  `availability`     ENUM('Available','Unavailable','Booked') NOT NULL DEFAULT 'Available',
  `status`           ENUM('Available','Unavailable','Suspended') NOT NULL DEFAULT 'Available',
  `created_at`       TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_guides_city` (`city`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 12. GUIDE_BOOKINGS — guide reservation records
-- ============================================================
CREATE TABLE IF NOT EXISTS `guide_bookings` (
  `id`            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `booking_id`    INT UNSIGNED  DEFAULT NULL,
  `user_id`       INT UNSIGNED  NOT NULL,
  `attraction_id` INT UNSIGNED  DEFAULT NULL,
  `guide_id`      INT UNSIGNED  NOT NULL,
  `guide_fee`     DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `booking_date`  DATE          NOT NULL,
  `duration`      VARCHAR(50)   NOT NULL DEFAULT 'Full Day (8 Hours)',
  `status`        ENUM('confirmed','cancelled','completed') NOT NULL DEFAULT 'confirmed',
  `created_at`    TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_guide_b_user` (`user_id`),
  KEY `idx_guide_b_guide` (`guide_id`),
  FOREIGN KEY (`user_id`)  REFERENCES `users`(`id`)  ON DELETE CASCADE,
  FOREIGN KEY (`guide_id`) REFERENCES `guides`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 13. PAYMENTS — secure transactions ledger
-- ============================================================
CREATE TABLE IF NOT EXISTS `payments` (
  `id`                    INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `booking_id`            INT UNSIGNED  DEFAULT NULL,
  `booking_type`          ENUM('transport','event','guide') NOT NULL DEFAULT 'transport',
  `user_id`               INT UNSIGNED  NOT NULL,
  `amount`                DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `base_amount`           DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `guide_fee`             DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `payment_method`        VARCHAR(50)   NOT NULL DEFAULT 'Card',
  `transaction_reference` VARCHAR(64)   NOT NULL,
  `card_masked`           VARCHAR(20)   DEFAULT NULL,
  `easypaisa_number`      VARCHAR(20)   DEFAULT NULL,
  `account_reference`     VARCHAR(100)  DEFAULT NULL,
  `payment_status`        ENUM('Successful','Pending','Failed','Refunded') NOT NULL DEFAULT 'Successful',
  `created_at`            TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_payments_user` (`user_id`),
  KEY `idx_payments_ref` (`transaction_reference`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 14. NEWSLETTERS — marketing campaigns & broadcasts
-- ============================================================
CREATE TABLE IF NOT EXISTS `newsletters` (
  `id`              INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `subject`         VARCHAR(255)  NOT NULL,
  `title`           VARCHAR(255)  NOT NULL,
  `content`         TEXT          NOT NULL,
  `image_path`      VARCHAR(255)  DEFAULT NULL,
  `status`          ENUM('draft','sent') NOT NULL DEFAULT 'draft',
  `recipient_count` INT UNSIGNED  NOT NULL DEFAULT 0,
  `sent_at`         DATETIME      DEFAULT NULL,
  `created_at`      TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- SEED DATA — Routes, Users, Events & Event Tickets
-- ============================================================

-- Reset routes table on re-import to avoid duplicates
SET FOREIGN_KEY_CHECKS = 0;
DELETE FROM `routes`;
ALTER TABLE `routes` AUTO_INCREMENT = 1;
SET FOREIGN_KEY_CHECKS = 1;

-- ── BUS ROUTES ──────────────────────────────────────────────
INSERT INTO `routes` (`type`, `from_city`, `to_city`, `operator`, `price`, `duration`, `departs`) VALUES
('bus', 'Lahore',     'Islamabad',  'Daewoo Express',       1500.00, '4 h 30 min', '06:00 AM'),
('bus', 'Lahore',     'Islamabad',  'Faisal Movers',        1200.00, '5 h',        '07:30 AM'),
('bus', 'Lahore',     'Islamabad',  'Skyways',              1350.00, '4 h 45 min', '09:00 AM'),
('bus', 'Lahore',     'Multan',     'Daewoo Express',       1800.00, '5 h 15 min', '08:00 AM'),
('bus', 'Lahore',     'Multan',     'Bilal Travels',        1400.00, '6 h',        '10:00 AM'),
('bus', 'Lahore',     'Karachi',    'Daewoo Express',       4500.00, '18 h',       '05:00 PM'),
('bus', 'Lahore',     'Faisalabad', 'Faisal Movers',        800.00,  '3 h',        '07:00 AM'),
('bus', 'Islamabad',  'Lahore',     'Daewoo Express',       1500.00, '4 h 30 min', '06:30 AM'),
('bus', 'Islamabad',  'Lahore',     'Skyways',              1350.00, '4 h 45 min', '08:00 AM'),
('bus', 'Islamabad',  'Peshawar',   'Daewoo Express',       900.00,  '2 h 30 min', '07:00 AM'),
('bus', 'Islamabad',  'Peshawar',   'New Khan Roadways',    700.00,  '3 h',        '09:00 AM'),
('bus', 'Karachi',    'Lahore',     'Daewoo Express',       4500.00, '18 h',       '04:00 PM'),
('bus', 'Karachi',    'Hyderabad',  'Daewoo Express',       800.00,  '2 h 30 min', '06:00 AM'),
('bus', 'Multan',     'Lahore',     'Daewoo Express',       1800.00, '5 h 15 min', '07:00 AM'),
('bus', 'Peshawar',   'Islamabad',  'Daewoo Express',       900.00,  '2 h 30 min', '06:00 AM'),

-- ── Generic fallback buses ──────────────────────────────────
('bus', 'Generic',    'Generic',    'Standard Express',      1200.00, '4 h',        '08:00 AM'),
('bus', 'Generic',    'Generic',    'Economy Coach',          900.00, '5 h',        '10:00 AM'),
('bus', 'Generic',    'Generic',    'Premium Liner',         1800.00, '3 h 30 min', '06:00 AM'),

-- ── TRAIN ROUTES ────────────────────────────────────────────
('train', 'Lahore',     'Islamabad',  'Pakistan Railways - Green Line',   800.00,  '4 h 10 min', '06:15 AM'),
('train', 'Lahore',     'Islamabad',  'Pakistan Railways - Business',    1400.00,  '4 h',        '08:00 AM'),
('train', 'Lahore',     'Karachi',    'Pakistan Railways - Karakoram',   3200.00,  '18 h',       '03:00 PM'),
('train', 'Lahore',     'Karachi',    'Pakistan Railways - Tezgam',      2200.00,  '22 h',       '05:00 PM'),
('train', 'Lahore',     'Multan',     'Pakistan Railways - Shalimar',    1100.00,  '5 h 30 min', '07:00 AM'),
('train', 'Lahore',     'Faisalabad', 'Pakistan Railways - Intercity',    500.00,  '2 h 30 min', '09:00 AM'),
('train', 'Islamabad',  'Lahore',     'Pakistan Railways - Green Line',   800.00,  '4 h 10 min', '07:00 AM'),
('train', 'Islamabad',  'Karachi',    'Pakistan Railways - Karakoram',   3500.00,  '22 h',       '02:30 PM'),
('train', 'Islamabad',  'Peshawar',   'Pakistan Railways - Intercity',    400.00,  '2 h',        '06:30 AM'),
('train', 'Karachi',    'Lahore',     'Pakistan Railways - Karakoram',   3200.00,  '18 h',       '04:00 PM'),
('train', 'Karachi',    'Quetta',     'Pakistan Railways - Bolan Mail',  1800.00,  '12 h',       '10:00 PM'),

-- ── Generic fallback trains ─────────────────────────────────
('train', 'Generic',    'Generic',    'Standard Class',        600.00, '5 h',        '07:00 AM'),
('train', 'Generic',    'Generic',    'Business Class',       1200.00, '4 h 30 min', '09:30 AM'),
('train', 'Generic',    'Generic',    'Economy Sleeper',       900.00, '6 h',        '10:00 PM'),

-- ── FLIGHT ROUTES ───────────────────────────────────────────
('flight', 'Lahore',     'Islamabad',  'PIA - PK-302',        9999.00,  '1 h 5 min',  '07:00 AM'),
('flight', 'Lahore',     'Islamabad',  'Airblue - PA-201',   11500.00,  '1 h',         '09:30 AM'),
('flight', 'Lahore',     'Islamabad',  'Serene Air - ER-501', 12500.00,  '1 h 10 min', '01:00 PM'),
('flight', 'Lahore',     'Islamabad',  'Fly Jinnah - 9P-801',  8999.00,  '1 h 5 min',  '05:30 PM'),
('flight', 'Lahore',     'Karachi',    'PIA - PK-308',       14500.00,  '1 h 50 min',  '06:00 AM'),
('flight', 'Lahore',     'Karachi',    'Airblue - PA-411',   16000.00,  '1 h 45 min',  '10:00 AM'),
('flight', 'Lahore',     'Karachi',    'Serene Air - ER-503', 13800.00,  '1 h 55 min',  '02:00 PM'),
('flight', 'Lahore',     'Karachi',    'Fly Jinnah - 9P-841', 12999.00,  '1 h 50 min',  '07:00 PM'),
('flight', 'Lahore',     'Quetta',     'PIA - PK-322',       11500.00,  '1 h 20 min',  '08:30 AM'),
('flight', 'Lahore',     'Peshawar',   'PIA - PK-390',        9500.00,  '1 h 15 min',  '11:00 AM'),

('flight', 'Islamabad',  'Lahore',     'PIA - PK-301',        9999.00,  '1 h 5 min',  '08:00 AM'),
('flight', 'Islamabad',  'Lahore',     'Airblue - PA-202',   11500.00,  '1 h',         '11:30 AM'),
('flight', 'Islamabad',  'Lahore',     'Serene Air - ER-502', 12500.00,  '1 h 10 min', '03:30 PM'),
('flight', 'Islamabad',  'Karachi',    'PIA - PK-310',       15000.00,  '2 h',         '07:30 AM'),
('flight', 'Islamabad',  'Karachi',    'Serene Air - ER-601', 14200.00,  '2 h',         '12:00 PM'),
('flight', 'Islamabad',  'Karachi',    'Airblue - PA-205',   15800.00,  '2 h',         '04:30 PM'),
('flight', 'Islamabad',  'Karachi',    'Fly Jinnah - 9P-601', 13200.00,  '2 h',         '08:00 PM'),
('flight', 'Islamabad',  'Quetta',     'PIA - PK-330',       12000.00,  '1 h 30 min',  '06:30 AM'),
('flight', 'Islamabad',  'Peshawar',   'PIA - PK-350',        6500.00,  '45 min',      '09:00 AM'),

('flight', 'Karachi',    'Lahore',     'PIA - PK-309',       14500.00,  '1 h 50 min',  '06:30 AM'),
('flight', 'Karachi',    'Lahore',     'Airblue - PA-412',   16000.00,  '1 h 45 min',  '01:00 PM'),
('flight', 'Karachi',    'Lahore',     'Serene Air - ER-504', 13800.00,  '1 h 55 min',  '05:30 PM'),
('flight', 'Karachi',    'Lahore',     'Fly Jinnah - 9P-842', 12999.00,  '1 h 50 min',  '09:00 PM'),
('flight', 'Karachi',    'Islamabad',  'Airblue - PA-101',   15500.00,  '2 h',         '09:00 AM'),
('flight', 'Karachi',    'Islamabad',  'PIA - PK-311',       15000.00,  '2 h',         '02:00 PM'),
('flight', 'Karachi',    'Islamabad',  'Serene Air - ER-602', 14200.00,  '2 h',         '06:30 PM'),
('flight', 'Karachi',    'Quetta',     'PIA - PK-340',        8500.00,  '1 h 15 min',  '07:00 AM'),
('flight', 'Karachi',    'Peshawar',   'PIA - PK-352',       16500.00,  '2 h 10 min',  '10:00 AM'),
('flight', 'Karachi',    'Multan',     'PIA - PK-332',        9800.00,  '1 h 20 min',  '08:00 AM'),

('flight', 'Generic',    'Generic',    'PIA - PK-701',        9999.00, '1 h 30 min', '08:00 AM'),
('flight', 'Generic',    'Generic',    'Serene Air - ER-802', 13500.00, '1 h 30 min', '02:00 PM'),
('flight', 'Generic',    'Generic',    'Airblue - PA-305',   11500.00, '1 h 20 min', '10:00 AM'),
('flight', 'Generic',    'Generic',    'Fly Jinnah - 9P-401',  7500.00, '2 h',        '06:00 AM');

-- ── Users (demo customer & admin) ─────────────────────────
INSERT IGNORE INTO `users` (`name`, `email`, `role`, `password_hash`) VALUES
('Demo User', 'demo@wayfare.pk', 'user', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
('Wayfare Administrator', 'admin@wayfare.pk', 'admin', '$2y$10$2HhM/Ew4vYJ0eK9gL8x97uK4jX6S4N1lQ9i1P3w9L6z6W7T4F5q2a');


-- ── EVENTS & EVENT TICKETS SEED DATA ────────────────────────
SET FOREIGN_KEY_CHECKS = 0;
DELETE FROM `event_tickets`;
DELETE FROM `events`;
ALTER TABLE `events` AUTO_INCREMENT = 1;
ALTER TABLE `event_tickets` AUTO_INCREMENT = 1;
SET FOREIGN_KEY_CHECKS = 1;

INSERT INTO `events` (`id`, `title`, `description`, `venue`, `city`, `event_date`, `event_time`, `image`, `category`, `status`) VALUES
(1, 'Atif Aslam Grand Live Concert', 'Experience the music maestro Atif Aslam live with an orchestra performing his all-time biggest hits, soulful Sufi renditions, and brand-new chartbusters.', 'Alhamra Open Air Complex, Gaddafi Stadium', 'Lahore', '2026-10-15', '08:00 PM', 'images.jpg', 'Concerts', 'active'),
(2, 'PSL Championship Grand Final 2026', 'Witness the pinnacle of T20 cricket under floodlights. Top international stars battle for the coveted championship trophy in an electrifying atmosphere.', 'Gaddafi Stadium', 'Lahore', '2026-11-05', '07:30 PM', 'images.jpg', 'Sports', 'active'),
(3, 'Lahore International Sufi & Folk Music Night', 'A mystical evening celebrating centuries of Sufi poetry, Qawwali, and indigenous folk melodies featuring renowned Qawwals and instrumentalists.', 'Lahore Fort Quadrangle', 'Lahore', '2026-09-28', '07:00 PM', 'images.jpg', 'Concerts', 'active'),
(4, 'Karachi Mega Food & Music Carnival', 'The ultimate weekend extravaganza featuring over 120 culinary stalls, live artisan food showcases, chef masterclasses, and headline live pop concerts.', 'Beach View Park, Clifton', 'Karachi', '2026-10-22', '04:00 PM', 'images.jpg', 'Festivals', 'active'),
(5, 'Strings Reunion & Rock Symphony', 'The legendary rock band Strings returns with a 40-piece symphony orchestra for an unforgettable, high-energy rock night in the capital.', 'Jinnah Convention Centre', 'Islamabad', '2026-11-12', '08:30 PM', 'images.jpg', 'Concerts', 'active'),
(6, 'National Marathon & Fitness Expo 2026', 'Run through the picturesque Margalla hills in the annual 21K Half Marathon and 10K Fun Run, complete with medals, hydration points, and wellness booths.', 'F-9 Park (Fatima Jinnah Park)', 'Islamabad', '2026-10-04', '06:30 AM', 'images.jpg', 'Sports', 'active'),
(7, 'Pakistan Tech & Future AI Summit', 'Connect with 2,500+ developers, tech founders, VC investors, and global AI leaders discussing future tech trends, startups, and innovation.', 'Karachi Expo Centre', 'Karachi', '2026-11-20', '09:00 AM', 'images.jpg', 'Conference', 'active'),
(8, 'Anwar Maqsood Classic Comedy & Theatre', 'A witty, thought-provoking satirical play written by the legendary Anwar Maqsood, starring top stage artists in a laugh-out-loud theatrical masterpiece.', 'Arts Council of Pakistan', 'Karachi', '2026-10-18', '07:30 PM', 'images.jpg', 'Theatre', 'active');

INSERT INTO `event_tickets` (`event_id`, `ticket_type`, `price`, `total_quantity`, `available_quantity`) VALUES
(1, 'General Admission', 2500.00, 500, 380),
(1, 'VIP Golden Circle', 6000.00, 150, 95),
(1, 'VVIP Front Row & Backstage Pass', 15000.00, 40, 18),

(2, 'General Stand', 1500.00, 800, 420),
(2, 'Premium Enclosure', 4500.00, 300, 110),
(2, 'VIP Executive Gallery', 12000.00, 60, 24),

(3, 'Standard Pass', 1200.00, 300, 210),
(3, 'Royal Diwan Seating', 3500.00, 80, 45),

(4, 'Day 1 Entry Pass', 800.00, 1000, 750),
(4, 'Weekend All-Access Pass', 1800.00, 500, 310),
(4, 'VIP Foodie Lounge Pass', 4000.00, 100, 62),

(5, 'Silver Tier', 2000.00, 400, 280),
(5, 'Gold Fan Pit', 5000.00, 150, 88),
(5, 'Platinum VIP', 10000.00, 50, 22),

(6, '10K Fun Run Registration', 1000.00, 600, 430),
(6, '21K Half Marathon Pro Pass', 2000.00, 300, 190),

(7, 'Attendee Pass', 3000.00, 500, 320),
(7, 'VIP All-Access & Networking Dinner', 12000.00, 100, 48),

(8, 'Balcony View', 1500.00, 200, 130),
(8, 'Hall Premium Seats', 3500.00, 120, 65);


-- ── ATTRACTIONS SEED DATA ────────────────────────────────────
SET FOREIGN_KEY_CHECKS = 0;
DELETE FROM `attractions`;
ALTER TABLE `attractions` AUTO_INCREMENT = 1;
SET FOREIGN_KEY_CHECKS = 1;

INSERT INTO `attractions` (`id`, `name`, `city`, `province`, `description`, `image`, `location`, `opening_time`, `closing_time`, `category`, `entry_price`, `latitude`, `longitude`, `status`) VALUES
(1, 'Badshahi Mosque & Lahore Fort', 'Lahore', 'Punjab', 'One of the most iconic Mughal monuments built in 1673 by Emperor Aurangzeb, featuring grand red sandstone architecture and stunning marble domes.', 'images.jpg', 'Walled City, Lahore', '08:00 AM', '08:00 PM', 'Historical', 100.00, 31.5880000, 74.3107000, 'active'),
(2, 'Faisal Mosque & Margalla Viewpoint', 'Islamabad', 'Federal', 'The iconic national mosque of Pakistan nestled at the foot of Margalla Hills, renowned for its contemporary Bedouin tent-inspired design.', 'images.jpg', 'Shah Faisal Ave, E-8, Islamabad', '06:00 AM', '09:00 PM', 'Religious', 0.00, 33.7294000, 73.0372000, 'active'),
(3, 'Mazar-e-Quaid (Jinnah Mausoleum)', 'Karachi', 'Sindh', 'The grand white marble tomb and national resting place of the founder of Pakistan, Quaid-e-Azam Muhammad Ali Jinnah.', 'images.jpg', 'M.A Jinnah Road, Karachi', '09:00 AM', '06:00 PM', 'Historical', 50.00, 24.8752000, 67.0424000, 'active'),
(4, 'Baltit Fort & Karimabad Heritage', 'Hunza', 'Gilgit-Baltistan', 'An ancient 700-year-old fort perched above Karimabad offering sweeping panoramic views of Rakaposhi and Ultar Sar peaks.', 'images.jpg', 'Karimabad, Hunza Valley', '09:00 AM', '05:30 PM', 'Cultural', 500.00, 36.3167000, 74.6582000, 'active'),
(5, 'Shangrila Resort & Lower Kachura Lake', 'Skardu', 'Gilgit-Baltistan', 'The famous Heaven on Earth resort located around the emerald waters of Lower Kachura Lake surrounded by dramatic Karakoram peaks.', 'images.jpg', 'Kachura, Skardu', '08:00 AM', '07:00 PM', 'Nature', 300.00, 35.3361000, 75.5610000, 'active'),
(6, 'Patriata Chairlift & Cloud Valley', 'Murree', 'Punjab', 'The highest point in Murree featuring scenic cable car and chairlift rides gliding through dense pine forests and clouds.', 'images.jpg', 'New Murree, Patriata', '09:00 AM', '06:00 PM', 'Adventure', 800.00, 33.9072000, 73.3903000, 'active');

-- ── GUIDES SEED DATA ─────────────────────────────────────────
SET FOREIGN_KEY_CHECKS = 0;
DELETE FROM `guides`;
ALTER TABLE `guides` AUTO_INCREMENT = 1;
SET FOREIGN_KEY_CHECKS = 1;

INSERT INTO `guides` (`id`, `name`, `profile_image`, `city`, `languages`, `experience_years`, `description`, `price`, `availability`, `status`) VALUES
(1, 'Ahmad Raza', 'folk.jpg', 'Lahore', 'English, Urdu, Punjabi', 7, 'Specialist in Old Walled City heritage walks, Mughal culinary trails, and Lahore Fort history.', 3500.00, 'Available', 'Available'),
(2, 'Zainab Bibi', 'folk.jpg', 'Islamabad', 'English, Urdu', 5, 'Certified eco-guide for Margalla trail hikes, Rawal Lake bird watching, and Islamabad city sights.', 3000.00, 'Available', 'Available'),
(3, 'Tariq Mehmood', 'folk.jpg', 'Karachi', 'English, Urdu, Sindhi', 8, 'Expert in Karachi architectural heritage, sea excursions, Clifton coastline, and National Museum tours.', 4000.00, 'Available', 'Available'),
(4, 'Karim Baig', 'folk.jpg', 'Hunza', 'English, Urdu, Shina, Wakhi', 10, 'Veteran high-altitude mountain trekking and cultural heritage guide in Hunza and Nagar valleys.', 5000.00, 'Available', 'Available'),
(5, 'Ghulam Ali', 'folk.jpg', 'Skardu', 'English, Urdu, Balti', 9, 'Experienced guide for Deosai Plains expeditions, Shangrila Lake tours, and Katpana Cold Desert trips.', 4500.00, 'Available', 'Available'),
(6, 'Mohammad Usman', 'folk.jpg', 'Murree', 'English, Urdu, Potohari', 4, 'Friendly local guide for Patriata chairlift, Mall Road walking tours, and scenic pine forest treks.', 2500.00, 'Available', 'Available');
