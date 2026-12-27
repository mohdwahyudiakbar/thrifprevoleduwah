-- Run once on databases created by the original Uwah&Co API.
ALTER TABLE members
    MODIFY COLUMN provider ENUM('email', 'phone', 'google', 'facebook', 'whatsapp', 'telegram') NOT NULL;

ALTER TABLE products
    ADD COLUMN brand VARCHAR(120) NOT NULL DEFAULT '' AFTER title,
    ADD COLUMN tag_size VARCHAR(40) NOT NULL DEFAULT '' AFTER condition_grade,
    ADD COLUMN length_cm DECIMAL(7, 2) NULL AFTER tag_size,
    ADD COLUMN width_cm DECIMAL(7, 2) NULL AFTER length_cm,
    ADD COLUMN notes TEXT NULL AFTER width_cm,
    ADD COLUMN status ENUM('available', 'sold') NOT NULL DEFAULT 'available' AFTER stock;

UPDATE products
SET status = IF(stock > 0, 'available', 'sold');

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
