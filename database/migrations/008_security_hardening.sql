-- Security hardening: login throttling, phone/payout verification, seller
-- verification, payout holds, an admin audit log and a reminder before
-- automatic payment release.

-- Failed and successful logins, by account identifier and by IP address.
-- Kept in the database so clearing cookies does not reset the counter.
CREATE TABLE login_attempts (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    identifier  VARCHAR(190) NOT NULL COMMENT 'Lower-case email or normalised phone',
    ip          VARCHAR(45)  NOT NULL,
    succeeded   TINYINT(1)   NOT NULL DEFAULT 0,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_login_identifier (identifier, created_at),
    KEY idx_login_ip (ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE users
    ADD COLUMN phone_verified_at  DATETIME NULL COMMENT 'Login phone confirmed by SMS code (or by a field agent in person)' AFTER login_phone,
    ADD COLUMN payout_verified_at DATETIME NULL COMMENT 'Mobile wallet confirmed by SMS code, or bank details checked by staff' AFTER payout_name,
    ADD COLUMN payout_changed_at  DATETIME NULL COMMENT 'Payouts are held for 24 hours after a change' AFTER payout_verified_at,
    ADD COLUMN verified_at        DATETIME NULL COMMENT 'Identity checked by Agriplex staff' AFTER status,
    ADD COLUMN verified_by        INT UNSIGNED NULL AFTER verified_at,
    ADD COLUMN verification_note  VARCHAR(255) NULL AFTER verified_by;

-- Existing login phones and payout details were set before codes existed: keep them working.
UPDATE users SET phone_verified_at = created_at WHERE login_phone IS NOT NULL;
UPDATE users SET payout_verified_at = created_at WHERE payout_account IS NOT NULL;

-- One-time SMS codes. Only a hash of the code is stored.
CREATE TABLE phone_codes (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    purpose     ENUM('phone', 'payout') NOT NULL,
    target      VARCHAR(20)  NOT NULL COMMENT 'Normalised 07XXXXXXXX the code was sent to',
    code_hash   VARCHAR(255) NOT NULL,
    attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
    expires_at  DATETIME NOT NULL,
    used_at     DATETIME NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_phone_codes_user (user_id, purpose, created_at),
    CONSTRAINT fk_phone_codes_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Why a payout was not sent automatically (recent change, unverified wallet...).
ALTER TABLE payouts
    ADD COLUMN hold_reason VARCHAR(255) NULL AFTER note;

-- Every sensitive admin action, for accountability.
CREATE TABLE admin_actions (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admin_id     INT UNSIGNED NOT NULL,
    action       VARCHAR(60)  NOT NULL,
    target_type  VARCHAR(30)  NOT NULL,
    target_id    INT UNSIGNED NULL,
    detail       VARCHAR(500) NULL,
    ip           VARCHAR(45)  NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_admin_actions_created (created_at),
    KEY idx_admin_actions_target (target_type, target_id),
    CONSTRAINT fk_admin_actions_admin FOREIGN KEY (admin_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Buyers get a reminder at least 12 hours before money is released automatically.
ALTER TABLE orders
    ADD COLUMN confirm_reminded_at DATETIME NULL AFTER auto_confirm_at;
