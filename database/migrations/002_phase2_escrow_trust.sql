-- Phase 2: escrow payments, delivery confirmation, disputes and ratings.

-- Orders gain escrow-related statuses, a buyer-side platform fee and delivery timestamps.
ALTER TABLE orders
    MODIFY status ENUM('agreed', 'paid', 'in_transit', 'delivered', 'disputed', 'settled', 'refunded', 'cancelled')
        NOT NULL DEFAULT 'agreed',
    ADD COLUMN platform_fee     DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER total_amount,
    ADD COLUMN delivered_at     DATETIME NULL AFTER delivery_address,
    ADD COLUMN auto_confirm_at  DATETIME NULL AFTER delivered_at,
    ADD KEY idx_orders_auto_confirm (status, auto_confirm_at);

-- ---------------------------------------------------------------------------
-- Payments: one escrow payment per order, held by the payment partner.
-- Agriplex never holds funds itself; these rows mirror the partner's state.
-- ---------------------------------------------------------------------------
CREATE TABLE payments (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id         INT UNSIGNED NOT NULL,
    provider         VARCHAR(30)  NOT NULL,
    provider_ref     VARCHAR(100) NOT NULL COMMENT 'Payment/order id at the payment partner',
    amount           DECIMAL(14,2) NOT NULL COMMENT 'Total charged to the buyer (goods + fee)',
    fee_amount       DECIMAL(14,2) NOT NULL DEFAULT 0,
    released_amount  DECIMAL(14,2) NOT NULL DEFAULT 0 COMMENT 'Paid out to the seller',
    refunded_amount  DECIMAL(14,2) NOT NULL DEFAULT 0 COMMENT 'Returned to the buyer',
    currency         CHAR(3) NOT NULL DEFAULT 'INR',
    status           ENUM('created', 'held', 'released', 'refunded', 'split', 'failed') NOT NULL DEFAULT 'created',
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    held_at          DATETIME NULL,
    closed_at        DATETIME NULL COMMENT 'When funds were released, refunded or split',
    UNIQUE KEY uq_payments_provider_ref (provider, provider_ref),
    KEY idx_payments_order (order_id),
    KEY idx_payments_status (status),
    CONSTRAINT fk_payments_order FOREIGN KEY (order_id) REFERENCES orders (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every event received from (or sent to) the payment partner, for audit and idempotency.
CREATE TABLE payment_events (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payment_id         INT UNSIGNED NULL,
    provider           VARCHAR(30)  NOT NULL,
    provider_event_id  VARCHAR(100) NOT NULL,
    event_type         VARCHAR(50)  NOT NULL,
    direction          ENUM('inbound', 'outbound') NOT NULL DEFAULT 'inbound',
    payload            TEXT NULL,
    processed          TINYINT(1) NOT NULL DEFAULT 0,
    note               VARCHAR(255) NULL,
    received_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_events_provider_event (provider, provider_event_id),
    KEY idx_events_payment (payment_id),
    CONSTRAINT fk_events_payment FOREIGN KEY (payment_id) REFERENCES payments (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Disputes: raised by the buyer after dispatch; resolved by an admin.
-- ---------------------------------------------------------------------------
CREATE TABLE disputes (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id         INT UNSIGNED NOT NULL,
    raised_by        INT UNSIGNED NOT NULL,
    reason           ENUM('quality', 'quantity', 'not_delivered', 'damaged', 'other') NOT NULL,
    description      TEXT NOT NULL,
    status           ENUM('open', 'resolved') NOT NULL DEFAULT 'open',
    resolution       ENUM('release', 'refund', 'partial') NULL,
    refund_amount    DECIMAL(14,2) NULL,
    resolution_note  VARCHAR(1000) NULL,
    resolved_by      INT UNSIGNED NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at      DATETIME NULL,
    KEY idx_disputes_order (order_id),
    KEY idx_disputes_status (status, created_at),
    CONSTRAINT fk_disputes_order    FOREIGN KEY (order_id)    REFERENCES orders (id),
    CONSTRAINT fk_disputes_raiser   FOREIGN KEY (raised_by)   REFERENCES users (id),
    CONSTRAINT fk_disputes_resolver FOREIGN KEY (resolved_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Messages and photo evidence on a dispute. Photos are stored outside the web root.
CREATE TABLE dispute_messages (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    dispute_id  INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NOT NULL,
    message     VARCHAR(2000) NULL,
    photo_path  VARCHAR(255) NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_dmsg_dispute (dispute_id, id),
    CONSTRAINT fk_dmsg_dispute FOREIGN KEY (dispute_id) REFERENCES disputes (id) ON DELETE CASCADE,
    CONSTRAINT fk_dmsg_user    FOREIGN KEY (user_id)    REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Ratings: each party rates the other once per completed order.
-- ---------------------------------------------------------------------------
CREATE TABLE ratings (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id    INT UNSIGNED NOT NULL,
    rater_id    INT UNSIGNED NOT NULL,
    ratee_id    INT UNSIGNED NOT NULL,
    score       TINYINT UNSIGNED NOT NULL,
    comment     VARCHAR(1000) NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ratings_order_rater (order_id, rater_id),
    KEY idx_ratings_ratee (ratee_id),
    CONSTRAINT fk_ratings_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
    CONSTRAINT fk_ratings_rater FOREIGN KEY (rater_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_ratings_ratee FOREIGN KEY (ratee_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT chk_ratings_score CHECK (score BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
