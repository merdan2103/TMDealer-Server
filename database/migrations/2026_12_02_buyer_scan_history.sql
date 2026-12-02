-- Buyer product verification history.
-- Stores only the authenticated user's own verification attempts.
CREATE TABLE IF NOT EXISTS scan_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NULL,
    code_value VARCHAR(255) NOT NULL,
    result VARCHAR(20) NOT NULL,
    scanned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_scan_history_user_scanned (user_id, scanned_at, id),
    KEY idx_scan_history_product (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
