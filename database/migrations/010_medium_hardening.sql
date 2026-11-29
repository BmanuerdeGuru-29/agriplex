-- Medium-risk fixes from the security audit: unpaid orders expire, general
-- rate limits, and AI photo checks run from a queue instead of inside page
-- requests.

-- Unpaid orders are cancelled (and their stock returned) after this time.
ALTER TABLE orders
    ADD COLUMN pay_by DATETIME NULL COMMENT 'Unpaid (agreed) orders are cancelled after this' AFTER platform_fee,
    ADD COLUMN pay_reminded_at DATETIME NULL AFTER pay_by,
    ADD KEY idx_orders_pay_by (status, pay_by);

-- Orders already waiting for payment get the normal window from now.
UPDATE orders SET pay_by = NOW() + INTERVAL 48 HOUR WHERE status = 'agreed';

-- Counters for rate limits on actions (registrations, offers, listings,
-- messages, AI checks, SMS). Old rows are pruned daily.
CREATE TABLE rate_events (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    action      VARCHAR(40)  NOT NULL,
    subject     VARCHAR(100) NOT NULL COMMENT 'user:<id>, ip:<address> or global',
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_rate (action, subject, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- AI photo checks waiting for cron/ai_worker.php.
CREATE TABLE ai_jobs (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind             ENUM('grade', 'diagnose') NOT NULL,
    assessment_kind  VARCHAR(20)  NOT NULL COMMENT 'listing, delivery, dispute or diagnosis',
    photo_area       VARCHAR(20)  NOT NULL COMMENT 'Which storage folder: listing, delivery, dispute or doctor',
    photo            VARCHAR(80)  NOT NULL,
    crop             VARCHAR(80)  NULL,
    user_id          INT UNSIGNED NULL,
    links            VARCHAR(255) NULL COMMENT 'JSON: listing_id, order_id, delivery_event_id, dispute_message_id',
    status           ENUM('queued', 'running', 'done', 'failed') NOT NULL DEFAULT 'queued',
    attempts         TINYINT UNSIGNED NOT NULL DEFAULT 0,
    error            VARCHAR(255) NULL,
    assessment_id    INT UNSIGNED NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    started_at       DATETIME NULL,
    finished_at      DATETIME NULL,
    KEY idx_ai_jobs_status (status, id),
    KEY idx_ai_jobs_user (user_id, kind, created_at),
    CONSTRAINT fk_ai_jobs_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE outbound_messages ADD KEY idx_outbound_user (user_id, created_at);
