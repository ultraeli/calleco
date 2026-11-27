CREATE TABLE IF NOT EXISTS products (
    product_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_name VARCHAR(100) NOT NULL,
    category VARCHAR(80) NOT NULL,
    unit_price DECIMAL(10, 2) NOT NULL,
    cost_price DECIMAL(10, 2) NOT NULL,
    stock_quantity INT UNSIGNED NOT NULL DEFAULT 0,
    reorder_level INT UNSIGNED NOT NULL DEFAULT 10,
    CONSTRAINT products_unit_price_non_negative CHECK (unit_price >= 0),
    CONSTRAINT products_cost_price_non_negative CHECK (cost_price >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sales (
    sale_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sale_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    total_amount DECIMAL(10, 2) NOT NULL,
    payment_method VARCHAR(40) NOT NULL,
    CONSTRAINT sales_total_amount_non_negative CHECK (total_amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sale_items (
    sale_item_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sale_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    unit_price DECIMAL(10, 2) NOT NULL,
    CONSTRAINT sale_items_quantity_positive CHECK (quantity > 0),
    CONSTRAINT sale_items_unit_price_non_negative CHECK (unit_price >= 0),
    CONSTRAINT sale_items_sale_fk FOREIGN KEY (sale_id) REFERENCES sales (sale_id) ON DELETE CASCADE,
    CONSTRAINT sale_items_product_fk FOREIGN KEY (product_id) REFERENCES products (product_id) ON DELETE RESTRICT,
    INDEX sale_items_sale_index (sale_id),
    INDEX sale_items_product_index (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- For an existing installation, add the inventory columns once before importing menu_seed.sql:
-- ALTER TABLE products ADD COLUMN stock_quantity INT UNSIGNED NOT NULL DEFAULT 0,
-- ADD COLUMN reorder_level INT UNSIGNED NOT NULL DEFAULT 10;

-- Registration fields for existing installations:
-- ALTER TABLE users ADD COLUMN email VARCHAR(254) NULL AFTER password;
-- ALTER TABLE users ADD COLUMN birthday DATE NULL AFTER email;

-- Before enforcing registration uniqueness, resolve any existing duplicate usernames or emails.
-- ALTER TABLE users MODIFY email VARCHAR(254) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL;
-- ALTER TABLE users ADD UNIQUE KEY users_email_unique (email);
-- ALTER TABLE users ADD UNIQUE KEY users_username_unique (username);
-- Password hashes may grow when PHP changes its default hashing algorithm.
-- ALTER TABLE users MODIFY password VARCHAR(255) NOT NULL;