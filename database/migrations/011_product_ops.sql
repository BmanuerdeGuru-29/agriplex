-- Product and operations fixes from the audit: password reset by SMS code,
-- batched payouts, and a record of scheduled job runs for monitoring.

-- SMS codes can now also reset a password.
ALTER TABLE phone_codes
    MODIFY purpose ENUM('phone', 'payout', 'reset') NOT NULL;

-- Sessions started before a password change are ended.
ALTER TABLE users
    ADD COLUMN password_changed_at DATETIME NULL AFTER password_hash;

-- Payouts sent together through a mobile-money bulk payment or a bank batch.
CREATE TABLE payout_batches (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    method        VARCHAR(20)  NOT NULL,
    created_by    INT UNSIGNED NOT NULL,
    status        ENUM('exported', 'completed') NOT NULL DEFAULT 'exported',
    payout_count  INT UNSIGNED NOT NULL DEFAULT 0,
    total_amount  DECIMAL(12, 2) NOT NULL DEFAULT 0,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at  DATETIME NULL,
    completed_by  INT UNSIGNED NULL,
    CONSTRAINT fk_batches_creator   FOREIGN KEY (created_by)   REFERENCES users (id),
    CONSTRAINT fk_batches_completer FOREIGN KEY (completed_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE payouts
    ADD COLUMN batch_id INT UNSIGNED NULL AFTER approved_at,
    ADD CONSTRAINT fk_payouts_batch FOREIGN KEY (batch_id) REFERENCES payout_batches (id) ON DELETE SET NULL;

-- Last run of each scheduled job, shown on the health check.
CREATE TABLE cron_runs (
    job          VARCHAR(40)  NOT NULL PRIMARY KEY,
    started_at   DATETIME     NOT NULL,
    finished_at  DATETIME     NULL,
    ok           TINYINT(1)   NOT NULL DEFAULT 0,
    message      VARCHAR(255) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
