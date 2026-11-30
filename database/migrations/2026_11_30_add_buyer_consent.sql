-- Run once on the TMDealer database before deploying the updated sell API.
-- Keeps existing sales anonymous by default; no historical buyer data is inferred.
ALTER TABLE product_sales
    ADD COLUMN buyer_consent TINYINT(1) NOT NULL DEFAULT 0 AFTER buyer_phone;

-- Historical rows predate explicit consent tracking. Do not retain buyer PII
-- when there is no recorded evidence that the buyer consented.
UPDATE product_sales
SET buyer_name = NULL,
    buyer_phone = NULL
WHERE buyer_consent = 0;


-- Store customer-confirmed purchases separately from seller-registered sales.
-- A product QR code can be linked to only one customer purchase.
CREATE TABLE IF NOT EXISTS product_purchases (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    product_code_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NOT NULL,
    purchased_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_product_purchases_code (product_code_id),
    KEY idx_product_purchases_user_date (user_id, purchased_at),
    KEY idx_product_purchases_product (product_id),
    CONSTRAINT fk_product_purchases_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_product_purchases_code FOREIGN KEY (product_code_id) REFERENCES product_codes(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_product_purchases_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
