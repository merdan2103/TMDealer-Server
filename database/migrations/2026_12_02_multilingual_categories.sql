-- TMDealer multilingual product categories
-- Existing category IDs, slugs and product references are preserved.
CREATE TABLE IF NOT EXISTS category_translations (
    category_id BIGINT(20) UNSIGNED NOT NULL,
    language_code CHAR(2) NOT NULL,
    category_name VARCHAR(200) NOT NULL,
    description TEXT DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (category_id, language_code),
    CONSTRAINT fk_category_translations_category
        FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed translations for the four standard categories when they exist.
INSERT INTO category_translations (category_id, language_code, category_name)
SELECT id, 'en', category_name FROM categories
WHERE LOWER(category_name) IN ('consumer goods','food and beverages','industrial products','textiles and clothing')
ON DUPLICATE KEY UPDATE category_name=VALUES(category_name);

INSERT INTO category_translations (category_id, language_code, category_name)
SELECT id, 'ru',
    CASE LOWER(category_name)
        WHEN 'consumer goods' THEN 'Потребительские товары'
        WHEN 'food and beverages' THEN 'Продукты питания и напитки'
        WHEN 'industrial products' THEN 'Промышленная продукция'
        WHEN 'textiles and clothing' THEN 'Текстиль и одежда'
    END
FROM categories
WHERE LOWER(category_name) IN ('consumer goods','food and beverages','industrial products','textiles and clothing')
ON DUPLICATE KEY UPDATE category_name=VALUES(category_name);

INSERT INTO category_translations (category_id, language_code, category_name)
SELECT id, 'tk',
    CASE LOWER(category_name)
        WHEN 'consumer goods' THEN 'Sarp ediş harytlary'
        WHEN 'food and beverages' THEN 'Azyk önümleri we içgiler'
        WHEN 'industrial products' THEN 'Senagat önümleri'
        WHEN 'textiles and clothing' THEN 'Dokma önümleri we geýimler'
    END
FROM categories
WHERE LOWER(category_name) IN ('consumer goods','food and beverages','industrial products','textiles and clothing')
ON DUPLICATE KEY UPDATE category_name=VALUES(category_name);
