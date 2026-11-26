-- Phase 6: paid plans, partner referrals (lenders, input suppliers), sponsored content.

-- ---------------------------------------------------------------------------
-- Paid plans
-- ---------------------------------------------------------------------------
CREATE TABLE plans (
    code               VARCHAR(30) PRIMARY KEY,
    name               VARCHAR(80) NOT NULL,
    audience           ENUM('farmer', 'buyer', 'transporter') NOT NULL,
    price_monthly      DECIMAL(10,2) NOT NULL,
    buyer_fee_percent  DECIMAL(5,2) NULL COMMENT 'Overrides payments.buyer_fee_percent for subscribed buyers',
    featured_listings  TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'How many listings a farmer can feature at once',
    saved_searches     TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'How many new-listing alerts a buyer can keep',
    reports            TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'CSV trade reports',
    description        VARCHAR(500) NOT NULL,
    active             TINYINT(1) NOT NULL DEFAULT 1,
    sort_order         TINYINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO plans (code, name, audience, price_monthly, buyer_fee_percent, featured_listings, saved_searches, reports, description, sort_order) VALUES
    ('coop_pro', 'Co-op Pro', 'farmer', 10.00, NULL, 5, 0, 1,
     'For co-operatives and larger farmers: feature up to 5 listings at the top of the marketplace and download sales reports.', 1),
    ('buyer_business', 'Buyer Business', 'buyer', 25.00, 1.00, 0, 10, 1,
     'For traders, retailers and processors: a 1% platform fee instead of 2%, alerts for new listings that match what you buy, and purchase reports.', 2);

CREATE TABLE subscriptions (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    plan_code   VARCHAR(30) NOT NULL,
    status      ENUM('pending', 'active', 'cancelled') NOT NULL DEFAULT 'pending',
    starts_at   DATETIME NULL,
    ends_at     DATETIME NULL,
    price_paid  DECIMAL(10,2) NOT NULL,
    reminded_at DATETIME NULL COMMENT 'Renewal reminder sent',
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_subs_user (user_id, status, ends_at),
    CONSTRAINT fk_subs_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_subs_plan FOREIGN KEY (plan_code) REFERENCES plans (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Payments can now be for a subscription (no order). payer_id records who paid.
ALTER TABLE payments
    DROP FOREIGN KEY fk_payments_order;
ALTER TABLE payments
    MODIFY order_id INT UNSIGNED NULL,
    MODIFY purpose ENUM('order', 'transport', 'subscription') NOT NULL DEFAULT 'order',
    ADD COLUMN subscription_id INT UNSIGNED NULL AFTER delivery_job_id,
    ADD COLUMN payer_id INT UNSIGNED NULL AFTER subscription_id,
    ADD CONSTRAINT fk_payments_order FOREIGN KEY (order_id) REFERENCES orders (id),
    ADD CONSTRAINT fk_payments_sub   FOREIGN KEY (subscription_id) REFERENCES subscriptions (id),
    ADD CONSTRAINT fk_payments_payer FOREIGN KEY (payer_id) REFERENCES users (id) ON DELETE SET NULL;

UPDATE payments p JOIN orders o ON o.id = p.order_id SET p.payer_id = o.buyer_id WHERE p.payer_id IS NULL;

-- Featured listings (Co-op Pro).
ALTER TABLE listings
    ADD COLUMN featured_until DATETIME NULL AFTER status,
    ADD KEY idx_listings_featured (featured_until);

-- New-listing alerts (Buyer Business).
CREATE TABLE saved_searches (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    crop_id     INT UNSIGNED NULL,
    province    VARCHAR(100) NULL,
    max_price   DECIMAL(12,2) NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_saved_user (user_id),
    CONSTRAINT fk_saved_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_saved_crop FOREIGN KEY (crop_id) REFERENCES crops (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Partners and referrals
-- ---------------------------------------------------------------------------
CREATE TABLE partners (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(160) NOT NULL,
    type            ENUM('lender', 'input_supplier', 'insurer') NOT NULL,
    description     VARCHAR(600) NOT NULL,
    products        VARCHAR(300) NULL COMMENT 'Lenders: e.g. input loans, invoice financing. Suppliers: seed, fertiliser, crop protection',
    website         VARCHAR(255) NULL,
    contact_email   VARCHAR(190) NULL,
    provinces       VARCHAR(500) NULL COMMENT 'Comma-separated; empty = nationwide',
    audience        ENUM('farmer', 'buyer', 'both') NOT NULL DEFAULT 'both',
    commission_note VARCHAR(255) NULL COMMENT 'Internal: agreed referral fee',
    active          TINYINT(1) NOT NULL DEFAULT 1,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_partners_type (type, active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE referrals (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    partner_id        INT UNSIGNED NOT NULL,
    user_id           INT UNSIGNED NULL,
    kind              ENUM('finance_application', 'supplier_click') NOT NULL,
    source            VARCHAR(30) NULL COMMENT 'Where the referral came from, e.g. finance, crop_doctor, article',
    product           VARCHAR(60) NULL,
    amount_requested  DECIMAL(12,2) NULL,
    purpose           VARCHAR(500) NULL,
    shared_profile    TEXT NULL COMMENT 'Track record shared with the partner, with consent (JSON)',
    consent_at        DATETIME NULL,
    status            ENUM('new', 'sent', 'contacted', 'approved', 'declined', 'withdrawn') NOT NULL DEFAULT 'new',
    commission        DECIMAL(10,2) NULL COMMENT 'Referral fee received from the partner',
    admin_note        VARCHAR(500) NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_ref_partner (partner_id, kind, status),
    KEY idx_ref_user (user_id),
    CONSTRAINT fk_ref_partner FOREIGN KEY (partner_id) REFERENCES partners (id),
    CONSTRAINT fk_ref_user    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sponsored articles from partners, always labelled.
ALTER TABLE articles
    ADD COLUMN sponsor_partner_id INT UNSIGNED NULL AFTER author_id,
    ADD CONSTRAINT fk_articles_sponsor FOREIGN KEY (sponsor_partner_id) REFERENCES partners (id) ON DELETE SET NULL;
