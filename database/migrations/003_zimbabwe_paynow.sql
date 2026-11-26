-- Zimbabwe market (USD) and Paynow payments with manual payouts.

-- Units used in Zimbabwean produce trade (bags/pockets, buckets).
ALTER TABLE listings MODIFY unit ENUM('kg', 'quintal', 'tonne', 'crate', 'dozen', 'bag', 'bucket') NOT NULL DEFAULT 'kg';
ALTER TABLE orders   MODIFY unit ENUM('kg', 'quintal', 'tonne', 'crate', 'dozen', 'bag', 'bucket') NOT NULL;

-- Where a user receives payouts (sellers) and refunds (buyers).
ALTER TABLE users
    ADD COLUMN payout_method  ENUM('ecocash', 'onemoney', 'innbucks', 'bank') NULL AFTER state,
    ADD COLUMN payout_account VARCHAR(100) NULL COMMENT 'Mobile number or bank account number' AFTER payout_method,
    ADD COLUMN payout_name    VARCHAR(160) NULL COMMENT 'Registered account holder name; bank name and branch for bank' AFTER payout_account;

-- Payment method and gateway tracking details.
ALTER TABLE payments
    MODIFY currency CHAR(3) NOT NULL DEFAULT 'USD',
    ADD COLUMN method           VARCHAR(20)  NOT NULL DEFAULT 'web' AFTER provider_ref,
    ADD COLUMN phone            VARCHAR(20)  NULL AFTER method,
    ADD COLUMN poll_url         VARCHAR(500) NULL AFTER phone,
    ADD COLUMN provider_txn_ref VARCHAR(100) NULL COMMENT 'Gateway transaction id, e.g. Paynow reference' AFTER poll_url,
    ADD COLUMN last_status      VARCHAR(40)  NULL COMMENT 'Last raw status reported by the gateway' AFTER provider_txn_ref;

-- ---------------------------------------------------------------------------
-- Payouts: money owed out of collected funds, to a seller (release) or back to
-- a buyer (refund). Paynow has no public payout API, so payouts are queued for
-- an admin to send (EcoCash/OneMoney/bank) and then confirmed with a reference.
-- The sandbox gateway completes them automatically.
-- ---------------------------------------------------------------------------
CREATE TABLE payouts (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payment_id         INT UNSIGNED NOT NULL,
    order_id           INT UNSIGNED NOT NULL,
    recipient_id       INT UNSIGNED NOT NULL,
    type               ENUM('seller_payout', 'buyer_refund') NOT NULL,
    amount             DECIMAL(14,2) NOT NULL,
    currency           CHAR(3) NOT NULL DEFAULT 'USD',
    method             VARCHAR(20)  NULL,
    destination        VARCHAR(255) NULL COMMENT 'Snapshot of the recipient payout details at creation',
    status             ENUM('pending', 'paid', 'failed') NOT NULL DEFAULT 'pending',
    reference          VARCHAR(100) NULL COMMENT 'Transfer reference once sent',
    note               VARCHAR(500) NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at       DATETIME NULL,
    completed_by       INT UNSIGNED NULL,
    KEY idx_payouts_status (status, created_at),
    KEY idx_payouts_recipient (recipient_id),
    KEY idx_payouts_order (order_id),
    CONSTRAINT fk_payouts_payment   FOREIGN KEY (payment_id)   REFERENCES payments (id),
    CONSTRAINT fk_payouts_order     FOREIGN KEY (order_id)     REFERENCES orders (id),
    CONSTRAINT fk_payouts_recipient FOREIGN KEY (recipient_id) REFERENCES users (id),
    CONSTRAINT fk_payouts_admin     FOREIGN KEY (completed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Crops commonly traded in Zimbabwe. Existing crops stay if listings use them.
INSERT IGNORE INTO crops (name, category) VALUES
    ('Rape (Covo)', 'vegetable'), ('Butternut', 'vegetable'), ('Carrots', 'vegetable'),
    ('Green Mealies', 'vegetable'), ('Sweet Potato', 'vegetable'), ('Green Pepper', 'vegetable'),
    ('Avocado', 'fruit'), ('Oranges', 'fruit'), ('Bananas', 'fruit'), ('Mangoes', 'fruit'),
    ('Macadamia', 'other'), ('Sorghum', 'grain'), ('Soya Beans', 'oilseed'),
    ('Sugar Beans', 'pulse'), ('Cowpeas', 'pulse'), ('Sunflower', 'oilseed'),
    ('Paprika', 'spice'), ('Chillies', 'spice');

DELETE FROM crops
WHERE name IN ('Okra', 'Brinjal', 'Green Chilli', 'Pomegranate', 'Rice (Paddy)', 'Millet', 'Chickpea',
               'Pigeon Pea (Tur)', 'Green Gram (Moong)', 'Mustard', 'Turmeric', 'Cumin', 'Red Chilli (Dry)',
               'Mango', 'Banana', 'Grapes', 'Soybean')
  AND id NOT IN (SELECT crop_id FROM (SELECT DISTINCT crop_id FROM listings) AS used);
