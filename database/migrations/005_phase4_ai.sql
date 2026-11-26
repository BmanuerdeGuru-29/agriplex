-- Phase 4: AI photo checks (produce quality grading and crop disease screening).

CREATE TABLE ai_assessments (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind                ENUM('listing', 'delivery', 'dispute', 'diagnosis') NOT NULL,
    user_id             INT UNSIGNED NULL COMMENT 'Who uploaded the photo',
    listing_id          INT UNSIGNED NULL,
    order_id            INT UNSIGNED NULL,
    delivery_event_id   INT UNSIGNED NULL,
    dispute_message_id  INT UNSIGNED NULL,
    crop                VARCHAR(80)  NULL,
    method              VARCHAR(20)  NOT NULL COMMENT 'heuristic or claude',
    model               VARCHAR(60)  NULL,
    grade               CHAR(1)      NULL,
    score               TINYINT UNSIGNED NULL,
    healthy             TINYINT(1)   NULL,
    confidence          VARCHAR(10)  NOT NULL,
    summary             VARCHAR(1000) NOT NULL,
    result_json         TEXT NOT NULL,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ai_listing (listing_id, id),
    KEY idx_ai_order (order_id, id),
    KEY idx_ai_user_kind (user_id, kind, created_at),
    CONSTRAINT fk_ai_user     FOREIGN KEY (user_id)            REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_ai_listing  FOREIGN KEY (listing_id)         REFERENCES listings (id) ON DELETE CASCADE,
    CONSTRAINT fk_ai_order    FOREIGN KEY (order_id)           REFERENCES orders (id) ON DELETE CASCADE,
    CONSTRAINT fk_ai_devent   FOREIGN KEY (delivery_event_id)  REFERENCES delivery_events (id) ON DELETE CASCADE,
    CONSTRAINT fk_ai_dmsg     FOREIGN KEY (dispute_message_id) REFERENCES dispute_messages (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
