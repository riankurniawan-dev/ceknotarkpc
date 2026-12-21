-- Safe Incremental Migration Script (Tanpa DROP TABLE / Tanpa Hapus Data Lama)
-- Kompatibel dengan MySQL 8.0+ dan MariaDB 10.4+

USE `rk_phonecare`;

-- 1. Pastikan enum role pada tabel users mendukung role 'kasir'
ALTER TABLE `users`
    MODIFY COLUMN `role` ENUM('admin', 'kasir', 'staff') NOT NULL DEFAULT 'admin';

-- 2. Tambahkan kolom payment_method jika belum ada
SET @has_pm := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'service_orders'
      AND COLUMN_NAME = 'payment_method'
);
SET @sql_pm := IF(
    @has_pm = 0,
    "ALTER TABLE `service_orders` ADD COLUMN `payment_method` VARCHAR(30) NOT NULL DEFAULT 'Tunai' AFTER `payment_status`",
    'SELECT 1'
);
PREPARE stmt_pm FROM @sql_pm;
EXECUTE stmt_pm;
DEALLOCATE PREPARE stmt_pm;

-- 3. Tambahkan kolom paid_amount jika belum ada
SET @has_pa := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'service_orders'
      AND COLUMN_NAME = 'paid_amount'
);
SET @sql_pa := IF(
    @has_pa = 0,
    "ALTER TABLE `service_orders` ADD COLUMN `paid_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `payment_method`",
    'SELECT 1'
);
PREPARE stmt_pa FROM @sql_pa;
EXECUTE stmt_pa;
DEALLOCATE PREPARE stmt_pa;

-- 4. Tambahkan akun kasir default jika username 'kasir' belum terdaftar
INSERT IGNORE INTO `users` (`username`, `password`, `name`, `role`) VALUES
('kasir', '$2y$10$pY3p7xk3fzwjLimrtdKMSucNvClX8GhQ6hL24yfsjAMG7Kg6goe5e', 'Kasir RK PhoneCare', 'kasir');

-- 5. Tabel inventori stok (aman dijalankan ulang)
CREATE TABLE IF NOT EXISTS `inventory_items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `category` ENUM('Aksesori', 'Komponen') NOT NULL,
    `name` VARCHAR(120) NOT NULL,
    `device_series` VARCHAR(160) NULL DEFAULT NULL,
    `variant` VARCHAR(160) NULL DEFAULT NULL,
    `unit` VARCHAR(30) NOT NULL DEFAULT 'pcs',
    `price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `stock_quantity` INT UNSIGNED NOT NULL DEFAULT 0,
    `minimum_stock` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_inventory_category_name` (`category`, `name`),
    KEY `idx_inventory_stock` (`stock_quantity`, `minimum_stock`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Tambahkan kolom katalog untuk instalasi inventori versi sebelumnya
SET @has_inventory_series := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'inventory_items'
      AND COLUMN_NAME = 'device_series'
);
SET @sql_inventory_series := IF(
    @has_inventory_series = 0,
    "ALTER TABLE `inventory_items` ADD COLUMN `device_series` VARCHAR(160) NULL DEFAULT NULL AFTER `name`",
    'SELECT 1'
);
PREPARE stmt_inventory_series FROM @sql_inventory_series;
EXECUTE stmt_inventory_series;
DEALLOCATE PREPARE stmt_inventory_series;

SET @has_inventory_price := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'inventory_items'
      AND COLUMN_NAME = 'price'
);
SET @sql_inventory_price := IF(
    @has_inventory_price = 0,
    "ALTER TABLE `inventory_items` ADD COLUMN `price` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `unit`",
    'SELECT 1'
);
PREPARE stmt_inventory_price FROM @sql_inventory_price;
EXECUTE stmt_inventory_price;
DEALLOCATE PREPARE stmt_inventory_price;

CREATE TABLE IF NOT EXISTS `inventory_movements` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `inventory_item_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NULL DEFAULT NULL,
    `movement_type` ENUM('Masuk', 'Keluar') NOT NULL,
    `quantity` INT UNSIGNED NOT NULL,
    `stock_before` INT UNSIGNED NOT NULL,
    `stock_after` INT UNSIGNED NOT NULL,
    `note` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_inventory_movement_item_date` (`inventory_item_id`, `created_at`),
    KEY `idx_inventory_movement_user` (`user_id`),
    CONSTRAINT `fk_inventory_movement_item`
        FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory_items` (`id`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_inventory_movement_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
