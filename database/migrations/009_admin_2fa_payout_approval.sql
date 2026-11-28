-- Two-factor login (authenticator app codes, required for admins) and
-- two-admin approval for manual payouts.

ALTER TABLE users
    ADD COLUMN totp_secret     VARCHAR(255) NULL COMMENT 'Authenticator secret, encrypted with AGRIPLEX_APP_KEY when set' AFTER password_hash,
    ADD COLUMN totp_enabled_at DATETIME NULL AFTER totp_secret,
    ADD COLUMN totp_last_step  BIGINT UNSIGNED NULL COMMENT 'Last accepted 30-second step, so a code cannot be reused' AFTER totp_enabled_at;

-- One-time recovery codes for a lost phone. Only hashes are stored.
CREATE TABLE recovery_codes (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    code_hash   VARCHAR(255) NOT NULL,
    used_at     DATETIME NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_recovery_user (user_id),
    CONSTRAINT fk_recovery_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A payout is approved by one admin and sent (reference recorded) by another.
ALTER TABLE payouts
    ADD COLUMN approved_by INT UNSIGNED NULL AFTER hold_reason,
    ADD COLUMN approved_at DATETIME NULL AFTER approved_by,
    ADD CONSTRAINT fk_payouts_approver FOREIGN KEY (approved_by) REFERENCES users (id) ON DELETE SET NULL;
