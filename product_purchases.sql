-- Buyer purchase confirmation: one buyer confirmation per QR code.
-- The product_codes row is locked by the API before insert, serializing
-- purchase confirmation against Retail Seller sale registration.

CREATE TABLE IF NOT EXISTS product_purchases (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_code_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NOT NULL,
    buyer_user_id BIGINT UNSIGNED NOT NULL,
    code_value VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    purchased_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_product_purchases_code (product_code_id),
    KEY idx_product_purchases_buyer_date (buyer_user_id, purchased_at),
    KEY idx_product_purchases_product (product_id),
    CONSTRAINT fk_product_purchases_code FOREIGN KEY (product_code_id)
        REFERENCES product_codes(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_product_purchases_product FOREIGN KEY (product_id)
        REFERENCES products(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_product_purchases_buyer FOREIGN KEY (buyer_user_id)
        REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
