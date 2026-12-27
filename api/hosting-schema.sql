-- Hosting import: create/select the target database in your hosting panel/phpMyAdmin first.
-- InfinityFree: use the MySQL hostname, database name, and username exactly as shown in the panel.
-- Do not use localhost for DB_HOST; DB_PORT defaults to 3306.
-- Run only for a new, empty database. Existing installations must use the migration files.

CREATE TABLE IF NOT EXISTS members (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(150) NOT NULL,
    provider ENUM('email', 'phone', 'google', 'facebook', 'whatsapp', 'telegram') NOT NULL,
    provider_handle VARCHAR(190) NOT NULL,
    email VARCHAR(190) NULL,
    phone VARCHAR(32) NULL,
    shipping_address TEXT NULL,
    role ENUM('member', 'admin') NOT NULL DEFAULT 'member',
    password_hash VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_members_provider_handle (provider, provider_handle),
    UNIQUE KEY uq_members_email (email),
    UNIQUE KEY uq_members_phone (phone)
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS products (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sku VARCHAR(40) NOT NULL,
    title VARCHAR(190) NOT NULL,
    brand VARCHAR(120) NOT NULL DEFAULT '',
    category VARCHAR(60) NOT NULL DEFAULT 'Preloved',
    condition_grade VARCHAR(20) NOT NULL DEFAULT 'Preloved Good',
    tag_size VARCHAR(40) NOT NULL DEFAULT '',
    length_cm DECIMAL(7, 2) NULL,
    width_cm DECIMAL(7, 2) NULL,
    notes TEXT NULL,
    price DECIMAL(12, 2) NOT NULL,
    stock INT UNSIGNED NOT NULL DEFAULT 1,
    status ENUM('available', 'sold') NOT NULL DEFAULT 'available',
    cod_eligible TINYINT(1) NOT NULL DEFAULT 1,
    cod_max_price DECIMAL(12, 2) NOT NULL DEFAULT 500000,
    photo_path VARCHAR(255) NULL,
    is_archived TINYINT(1) NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_products_sku (sku),
    KEY idx_products_available (is_archived, status, id)
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orders (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_code VARCHAR(32) NOT NULL,
    member_id BIGINT UNSIGNED NULL,
    payment_method VARCHAR(40) NOT NULL,
    total_amount DECIMAL(12, 2) NOT NULL,
    status ENUM('pending', 'paid', 'cancelled') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_orders_order_code (order_code),
    KEY idx_orders_member (member_id),
    CONSTRAINT fk_orders_member FOREIGN KEY (member_id) REFERENCES members (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NOT NULL,
    qty INT UNSIGNED NOT NULL,
    unit_price DECIMAL(12, 2) NOT NULL,
    PRIMARY KEY (id),
    KEY idx_order_items_order (order_id),
    KEY idx_order_items_product (product_id),
    CONSTRAINT fk_order_items_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
    CONSTRAINT fk_order_items_product FOREIGN KEY (product_id) REFERENCES products (id)
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO members (full_name, provider, provider_handle, email, role, password_hash)
VALUES (
    'Administrator',
    'email',
    'mohdwahyudiakbarr@gmail.com',
    'mohdwahyudiakbarr@gmail.com',
    'admin',
    NULL
)
ON DUPLICATE KEY UPDATE role = 'admin';

INSERT IGNORE INTO products
    (id, sku, title, brand, category, condition_grade, tag_size, length_cm, width_cm, notes, price, stock, status)
VALUES
    (1, 'UWAH-SEED-001', 'Carhartt Detroit Work Jacket Olive Vintage', 'Carhartt', 'jaket', '9.0', 'L', 68, 60, 'Sedikit fade alami di bagian lengan. Zipper aman lancar.', 450000, 1, 'available'),
    (2, 'UWAH-SEED-002', 'Kemeja Flanel Uniqlo Kotak Warm Tone', 'Uniqlo', 'kemeja', '9.5', 'M', 72, 54, 'Tidak ada minus, warna masih sangat pekat seperti baru.', 125000, 1, 'available'),
    (3, 'UWAH-SEED-003', 'Celana Levi''s 501 Original Wash', 'Levi''s', 'denim', '8.5', '32', 102, 41, 'Jejak pemakaian wajar di ujung kaki bawah, tidak sobek.', 280000, 1, 'available'),
    (4, 'UWAH-SEED-004', 'Cardigan Knit Cream Oversized 90s', 'Vintage Unbranded', 'jaket', '9.0', 'XL', 70, 62, 'Kancing lengkap, tidak berbulu parah.', 165000, 1, 'available'),
    (5, 'UWAH-SEED-005', 'Converse Chuck 70 Low Parchment', 'Converse', 'sepatu', '8.5', '42', NULL, NULL, 'Kotor pemakaian wajar di midsole, sudah dicuci bersih. No box.', 340000, 1, 'available');
