-- Phase 3: transport marketplace.
-- Buyers post delivery jobs for paid orders, transporters bid, the buyer accepts
-- a bid and pays the transport fee (held like the goods payment), and the
-- transporter is paid after delivery is confirmed. No prepayment of drivers.

-- Transporter vehicle and coverage details.
CREATE TABLE transporter_profiles (
    user_id            INT UNSIGNED PRIMARY KEY,
    vehicle_type       ENUM('pickup', 'truck_small', 'truck_medium', 'truck_large', 'refrigerated', 'other') NOT NULL,
    capacity_kg        INT UNSIGNED NOT NULL,
    refrigerated       TINYINT(1) NOT NULL DEFAULT 0,
    plate_number       VARCHAR(20)  NULL,
    service_provinces  VARCHAR(500) NOT NULL COMMENT 'Comma-separated list of provinces served',
    updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_tprof_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE delivery_jobs (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id            INT UNSIGNED NOT NULL,
    posted_by           INT UNSIGNED NOT NULL,
    pickup_district     VARCHAR(100) NOT NULL,
    pickup_province     VARCHAR(100) NOT NULL,
    dropoff_address     VARCHAR(500) NOT NULL,
    dropoff_province    VARCHAR(100) NOT NULL,
    cargo               VARCHAR(255) NOT NULL,
    weight_kg           INT UNSIGNED NOT NULL,
    needs_refrigeration TINYINT(1) NOT NULL DEFAULT 0,
    pickup_date         DATE NOT NULL,
    notes               VARCHAR(1000) NULL,
    status              ENUM('open', 'awaiting_payment', 'assigned', 'picked_up', 'delivered', 'completed', 'cancelled') NOT NULL DEFAULT 'open',
    accepted_bid_id     INT UNSIGNED NULL,
    transporter_id      INT UNSIGNED NULL,
    transport_fee       DECIMAL(14,2) NULL COMMENT 'Accepted bid: what the transporter receives',
    platform_margin     DECIMAL(14,2) NULL COMMENT 'Agriplex margin charged to the buyer on top',
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    picked_up_at        DATETIME NULL,
    delivered_at        DATETIME NULL,
    closed_at           DATETIME NULL,
    KEY idx_jobs_status (status, pickup_province),
    KEY idx_jobs_order (order_id),
    KEY idx_jobs_transporter (transporter_id, status),
    CONSTRAINT fk_jobs_order       FOREIGN KEY (order_id)       REFERENCES orders (id),
    CONSTRAINT fk_jobs_poster      FOREIGN KEY (posted_by)      REFERENCES users (id),
    CONSTRAINT fk_jobs_transporter FOREIGN KEY (transporter_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE delivery_bids (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    job_id          INT UNSIGNED NOT NULL,
    transporter_id  INT UNSIGNED NOT NULL,
    amount          DECIMAL(14,2) NOT NULL,
    pickup_eta      DATE NOT NULL,
    message         VARCHAR(1000) NULL,
    status          ENUM('active', 'accepted', 'rejected', 'withdrawn') NOT NULL DEFAULT 'active',
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_bids_job_transporter (job_id, transporter_id),
    KEY idx_bids_transporter (transporter_id, status),
    CONSTRAINT fk_bids_job         FOREIGN KEY (job_id)         REFERENCES delivery_jobs (id) ON DELETE CASCADE,
    CONSTRAINT fk_bids_transporter FOREIGN KEY (transporter_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE delivery_jobs
    ADD CONSTRAINT fk_jobs_bid FOREIGN KEY (accepted_bid_id) REFERENCES delivery_bids (id);

-- Trip timeline with optional photos (proof of pickup / delivery). Photos are private.
CREATE TABLE delivery_events (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    job_id      INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NULL,
    status      VARCHAR(30) NOT NULL,
    note        VARCHAR(500) NULL,
    photo_path  VARCHAR(255) NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_devents_job (job_id, id),
    CONSTRAINT fk_devents_job  FOREIGN KEY (job_id)  REFERENCES delivery_jobs (id) ON DELETE CASCADE,
    CONSTRAINT fk_devents_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Payments can now be for goods ('order') or for a delivery job ('transport').
ALTER TABLE payments
    ADD COLUMN purpose          ENUM('order', 'transport') NOT NULL DEFAULT 'order' AFTER order_id,
    ADD COLUMN delivery_job_id  INT UNSIGNED NULL AFTER purpose,
    ADD KEY idx_payments_job (delivery_job_id),
    ADD CONSTRAINT fk_payments_job FOREIGN KEY (delivery_job_id) REFERENCES delivery_jobs (id);

ALTER TABLE payouts
    MODIFY type ENUM('seller_payout', 'buyer_refund', 'transporter_payout') NOT NULL;

-- Ratings: a buyer can now rate both the seller and the transporter on one order.
ALTER TABLE ratings
    ADD COLUMN delivery_job_id INT UNSIGNED NULL AFTER order_id,
    ADD UNIQUE KEY uq_ratings_order_rater_ratee (order_id, rater_id, ratee_id),
    DROP INDEX uq_ratings_order_rater;
