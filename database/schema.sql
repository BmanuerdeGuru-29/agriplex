-- Agriplex base database schema (Phase 1: core marketplace)
-- MySQL 5.7+ / MariaDB 10.3+, InnoDB, utf8mb4
--
-- Later phases are applied on top of this by database/migrate.php from
-- database/migrations/*.sql. install.php runs both.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- Tables added by later migrations (dropped here so a reinstall is clean)
DROP TABLE IF EXISTS schema_migrations;
DROP TABLE IF EXISTS ai_jobs;
DROP TABLE IF EXISTS cron_runs;
DROP TABLE IF EXISTS payout_batches;
DROP TABLE IF EXISTS rate_events;
DROP TABLE IF EXISTS recovery_codes;
DROP TABLE IF EXISTS admin_actions;
DROP TABLE IF EXISTS phone_codes;
DROP TABLE IF EXISTS login_attempts;
DROP TABLE IF EXISTS ai_assessments;
DROP TABLE IF EXISTS referrals;
DROP TABLE IF EXISTS saved_searches;
DROP TABLE IF EXISTS subscriptions;
DROP TABLE IF EXISTS plans;
DROP TABLE IF EXISTS partners;
DROP TABLE IF EXISTS outbound_messages;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS agent_sessions;
DROP TABLE IF EXISTS articles;
DROP TABLE IF EXISTS payouts;
DROP TABLE IF EXISTS delivery_events;
DROP TABLE IF EXISTS delivery_bids;
DROP TABLE IF EXISTS transporter_profiles;
DROP TABLE IF EXISTS ratings;
DROP TABLE IF EXISTS dispute_messages;
DROP TABLE IF EXISTS disputes;
DROP TABLE IF EXISTS payment_events;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS delivery_jobs;

DROP TABLE IF EXISTS order_status_history;
DROP TABLE IF EXISTS orders;
DROP TABLE IF EXISTS negotiation_offers;
DROP TABLE IF EXISTS negotiations;
DROP TABLE IF EXISTS listings;
DROP TABLE IF EXISTS crops;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------------
-- Users: farmers / FPOs, buyers, transporters and admins
-- ---------------------------------------------------------------------------
CREATE TABLE users (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    role            ENUM('farmer', 'buyer', 'transporter', 'admin') NOT NULL,
    name            VARCHAR(120)  NOT NULL,
    organization    VARCHAR(160)  NULL COMMENT 'FPO, company or business name',
    email           VARCHAR(190)  NOT NULL,
    phone           VARCHAR(20)   NULL,
    password_hash   VARCHAR(255)  NOT NULL,
    district        VARCHAR(100)  NULL,
    state           VARCHAR(100)  NULL,
    status          ENUM('active', 'suspended') NOT NULL DEFAULT 'active',
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_login_at   DATETIME NULL,
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Crops: reference list used for listing categories and search filters
-- ---------------------------------------------------------------------------
CREATE TABLE crops (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(80) NOT NULL,
    category    ENUM('vegetable', 'fruit', 'grain', 'pulse', 'oilseed', 'spice', 'other') NOT NULL,
    UNIQUE KEY uq_crops_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Listings: produce offered by farmers / FPOs
-- ---------------------------------------------------------------------------
CREATE TABLE listings (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    seller_id           INT UNSIGNED NOT NULL,
    crop_id             INT UNSIGNED NOT NULL,
    title               VARCHAR(160) NOT NULL,
    description         TEXT NULL,
    unit                ENUM('kg', 'quintal', 'tonne', 'crate', 'dozen') NOT NULL DEFAULT 'kg',
    quantity_total      DECIMAL(12,2) NOT NULL,
    quantity_available  DECIMAL(12,2) NOT NULL,
    min_order_qty       DECIMAL(12,2) NOT NULL DEFAULT 1,
    price_per_unit      DECIMAL(12,2) NOT NULL,
    quality_grade       ENUM('A', 'B', 'C', 'ungraded') NOT NULL DEFAULT 'ungraded',
    district            VARCHAR(100) NOT NULL,
    state               VARCHAR(100) NOT NULL,
    harvest_date        DATE NULL,
    available_until     DATE NULL,
    photo_path          VARCHAR(255) NULL,
    status              ENUM('active', 'paused', 'sold_out', 'closed') NOT NULL DEFAULT 'active',
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_listings_status_created (status, created_at),
    KEY idx_listings_crop (crop_id),
    KEY idx_listings_state (state),
    KEY idx_listings_seller (seller_id),
    FULLTEXT KEY ft_listings_text (title, description),
    CONSTRAINT fk_listings_seller FOREIGN KEY (seller_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_listings_crop   FOREIGN KEY (crop_id)   REFERENCES crops (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Negotiations: one thread per buyer per listing; offers go back and forth
-- ---------------------------------------------------------------------------
CREATE TABLE negotiations (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    listing_id  INT UNSIGNED NOT NULL,
    buyer_id    INT UNSIGNED NOT NULL,
    seller_id   INT UNSIGNED NOT NULL,
    status      ENUM('open', 'accepted', 'rejected', 'cancelled') NOT NULL DEFAULT 'open',
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_neg_buyer (buyer_id, status),
    KEY idx_neg_seller (seller_id, status),
    KEY idx_neg_listing (listing_id),
    CONSTRAINT fk_neg_listing FOREIGN KEY (listing_id) REFERENCES listings (id) ON DELETE CASCADE,
    CONSTRAINT fk_neg_buyer   FOREIGN KEY (buyer_id)   REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_neg_seller  FOREIGN KEY (seller_id)  REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE negotiation_offers (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    negotiation_id  INT UNSIGNED NOT NULL,
    from_user_id    INT UNSIGNED NOT NULL,
    price_per_unit  DECIMAL(12,2) NOT NULL,
    quantity        DECIMAL(12,2) NOT NULL,
    quality_grade   ENUM('A', 'B', 'C', 'ungraded') NOT NULL,
    message         VARCHAR(1000) NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_offers_neg (negotiation_id, id),
    CONSTRAINT fk_offers_neg  FOREIGN KEY (negotiation_id) REFERENCES negotiations (id) ON DELETE CASCADE,
    CONSTRAINT fk_offers_user FOREIGN KEY (from_user_id)   REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Orders: created when an offer is accepted
-- Lifecycle: agreed -> paid -> in_transit -> delivered -> settled (or cancelled)
-- ---------------------------------------------------------------------------
CREATE TABLE orders (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    negotiation_id    INT UNSIGNED NOT NULL,
    listing_id        INT UNSIGNED NOT NULL,
    buyer_id          INT UNSIGNED NOT NULL,
    seller_id         INT UNSIGNED NOT NULL,
    quantity          DECIMAL(12,2) NOT NULL,
    unit              ENUM('kg', 'quintal', 'tonne', 'crate', 'dozen') NOT NULL,
    price_per_unit    DECIMAL(12,2) NOT NULL,
    quality_grade     ENUM('A', 'B', 'C', 'ungraded') NOT NULL,
    total_amount      DECIMAL(14,2) NOT NULL,
    delivery_address  VARCHAR(500) NULL,
    status            ENUM('agreed', 'paid', 'in_transit', 'delivered', 'settled', 'cancelled') NOT NULL DEFAULT 'agreed',
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_orders_negotiation (negotiation_id),
    KEY idx_orders_buyer (buyer_id, status),
    KEY idx_orders_seller (seller_id, status),
    KEY idx_orders_status (status),
    CONSTRAINT fk_orders_neg     FOREIGN KEY (negotiation_id) REFERENCES negotiations (id),
    CONSTRAINT fk_orders_listing FOREIGN KEY (listing_id)     REFERENCES listings (id),
    CONSTRAINT fk_orders_buyer   FOREIGN KEY (buyer_id)       REFERENCES users (id),
    CONSTRAINT fk_orders_seller  FOREIGN KEY (seller_id)      REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_status_history (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id     INT UNSIGNED NOT NULL,
    from_status  VARCHAR(20) NULL,
    to_status    VARCHAR(20) NOT NULL,
    changed_by   INT UNSIGNED NULL,
    note         VARCHAR(500) NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_history_order (order_id, id),
    CONSTRAINT fk_history_order FOREIGN KEY (order_id)   REFERENCES orders (id) ON DELETE CASCADE,
    CONSTRAINT fk_history_user  FOREIGN KEY (changed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Reference data
-- ---------------------------------------------------------------------------
INSERT INTO crops (name, category) VALUES
    ('Tomato', 'vegetable'), ('Onion', 'vegetable'), ('Potato', 'vegetable'),
    ('Cabbage', 'vegetable'), ('Cauliflower', 'vegetable'), ('Okra', 'vegetable'),
    ('Brinjal', 'vegetable'), ('Green Chilli', 'vegetable'),
    ('Mango', 'fruit'), ('Banana', 'fruit'), ('Grapes', 'fruit'), ('Pomegranate', 'fruit'),
    ('Wheat', 'grain'), ('Rice (Paddy)', 'grain'), ('Maize', 'grain'), ('Millet', 'grain'),
    ('Chickpea', 'pulse'), ('Pigeon Pea (Tur)', 'pulse'), ('Green Gram (Moong)', 'pulse'),
    ('Soybean', 'oilseed'), ('Groundnut', 'oilseed'), ('Mustard', 'oilseed'),
    ('Turmeric', 'spice'), ('Cumin', 'spice'), ('Red Chilli (Dry)', 'spice'),
    ('Other', 'other');
