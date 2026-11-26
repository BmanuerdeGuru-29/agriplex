-- Phase 5: field agents, local languages, notifications, learning content.

-- Field agents, phone login, language and notification preferences.
ALTER TABLE users
    MODIFY role ENUM('farmer', 'buyer', 'transporter', 'admin', 'agent') NOT NULL,
    MODIFY email VARCHAR(190) NULL COMMENT 'Optional for farmers registered by an agent',
    ADD COLUMN login_phone     VARCHAR(10) NULL COMMENT 'Normalised 07XXXXXXXX, used to log in with a phone number' AFTER phone,
    ADD COLUMN agent_id        INT UNSIGNED NULL COMMENT 'Field agent who registered and supports this farmer' AFTER status,
    ADD COLUMN language        ENUM('en', 'sn', 'nd') NOT NULL DEFAULT 'en' AFTER agent_id,
    ADD COLUMN notify_sms      TINYINT(1) NOT NULL DEFAULT 1 AFTER language,
    ADD COLUMN notify_whatsapp TINYINT(1) NOT NULL DEFAULT 0 AFTER notify_sms,
    ADD UNIQUE KEY uq_users_login_phone (login_phone),
    ADD KEY idx_users_agent (agent_id),
    ADD CONSTRAINT fk_users_agent FOREIGN KEY (agent_id) REFERENCES users (id) ON DELETE SET NULL;

-- Phone login for existing accounts with a valid, unique Zimbabwean mobile number.
UPDATE users u
JOIN (
    SELECT MIN(id) AS id, CONCAT('0', RIGHT(REPLACE(REPLACE(phone, ' ', ''), '+', ''), 9)) AS p
    FROM users
    WHERE REPLACE(REPLACE(phone, ' ', ''), '+', '') REGEXP '^(0|263)7[1-8][0-9]{7}$'
    GROUP BY p HAVING COUNT(*) = 1
) x ON x.id = u.id
SET u.login_phone = x.p;

-- When an agent works on a farmer's account in assisted mode.
CREATE TABLE agent_sessions (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    agent_id    INT UNSIGNED NOT NULL,
    farmer_id   INT UNSIGNED NOT NULL,
    started_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ended_at    DATETIME NULL,
    KEY idx_asess_agent (agent_id, started_at),
    KEY idx_asess_farmer (farmer_id, started_at),
    CONSTRAINT fk_asess_agent  FOREIGN KEY (agent_id)  REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_asess_farmer FOREIGN KEY (farmer_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Who actually listed the produce (an agent listing for a farmer).
ALTER TABLE listings
    ADD COLUMN created_by INT UNSIGNED NULL AFTER seller_id,
    ADD CONSTRAINT fk_listings_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL;

-- In-app notifications, plus an SMS/WhatsApp delivery queue.
CREATE TABLE notifications (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id       INT UNSIGNED NOT NULL,
    event         VARCHAR(40) NOT NULL,
    message       VARCHAR(500) NOT NULL,
    link          VARCHAR(255) NULL,
    read_at       DATETIME NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_notif_user (user_id, read_at, id),
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE outbound_messages (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    notification_id  INT UNSIGNED NULL,
    user_id          INT UNSIGNED NOT NULL,
    channel          ENUM('sms', 'whatsapp') NOT NULL,
    to_number        VARCHAR(20) NOT NULL COMMENT 'E.164, e.g. +263771234567',
    body             VARCHAR(500) NOT NULL,
    status           ENUM('queued', 'sent', 'failed') NOT NULL DEFAULT 'queued',
    attempts         TINYINT UNSIGNED NOT NULL DEFAULT 0,
    provider         VARCHAR(20) NULL,
    provider_ref     VARCHAR(100) NULL,
    error            VARCHAR(255) NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sent_at          DATETIME NULL,
    KEY idx_outbound_status (status, id),
    CONSTRAINT fk_outbound_notif FOREIGN KEY (notification_id) REFERENCES notifications (id) ON DELETE SET NULL,
    CONSTRAINT fk_outbound_user  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Free farming advice articles.
CREATE TABLE articles (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug          VARCHAR(120) NOT NULL,
    title         VARCHAR(200) NOT NULL,
    category      ENUM('growing', 'pests', 'post_harvest', 'selling', 'news') NOT NULL,
    language      ENUM('en', 'sn', 'nd') NOT NULL DEFAULT 'en',
    summary       VARCHAR(300) NOT NULL,
    body          TEXT NOT NULL,
    author_id     INT UNSIGNED NULL,
    status        ENUM('draft', 'published') NOT NULL DEFAULT 'draft',
    published_at  DATETIME NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_articles_slug (slug),
    KEY idx_articles_pub (status, language, published_at),
    CONSTRAINT fk_articles_author FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
