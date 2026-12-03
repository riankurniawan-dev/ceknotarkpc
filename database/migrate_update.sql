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
