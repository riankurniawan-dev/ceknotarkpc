-- RK PhoneCare Service Status Database Schema
-- Compatible with MySQL 8.0+ / MariaDB 10.4+

CREATE DATABASE IF NOT EXISTS `rk_phonecare`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `rk_phonecare`;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `inventory_movements`;
DROP TABLE IF EXISTS `inventory_items`;
DROP TABLE IF EXISTS `service_notes`;
DROP TABLE IF EXISTS `service_timeline`;
DROP TABLE IF EXISTS `service_orders`;
DROP TABLE IF EXISTS `technicians`;
DROP TABLE IF EXISTS `customers`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `settings`;

SET FOREIGN_KEY_CHECKS = 1;

-- 1. Admin & Staff Users
CREATE TABLE `users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(50) NOT NULL,
    `password` VARCHAR(255) NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `role` ENUM('admin', 'kasir', 'staff') NOT NULL DEFAULT 'admin',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Customers
CREATE TABLE `customers` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(120) NOT NULL,
    `phone` VARCHAR(30) NOT NULL,
    `address` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_customers_phone` (`phone`),
    KEY `idx_customers_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Technicians
CREATE TABLE `technicians` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(120) NOT NULL,
    `phone` VARCHAR(30) NOT NULL,
    `skills` VARCHAR(180) NOT NULL,
    `status` ENUM('Aktif', 'Nonaktif') NOT NULL DEFAULT 'Aktif',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_technicians_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Service Orders (Nota Service)
CREATE TABLE `service_orders` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `invoice_number` VARCHAR(32) NOT NULL,
    `customer_id` INT UNSIGNED NOT NULL,
    `technician_id` INT UNSIGNED NULL DEFAULT NULL,

    `device_brand` VARCHAR(80) NOT NULL,
    `device_model` VARCHAR(100) NOT NULL,
    `imei` VARCHAR(40) NULL DEFAULT NULL,
    `device_color` VARCHAR(50) NULL DEFAULT NULL,
    `device_accessories` VARCHAR(180) NULL DEFAULT NULL,
    `device_condition` VARCHAR(180) NULL DEFAULT NULL,

    `service_category` VARCHAR(60) NOT NULL DEFAULT 'Hardware',
    `complaint` TEXT NOT NULL,
    `diagnosis` TEXT NULL DEFAULT NULL,

    `estimated_cost` DECIMAL(12,2) NULL DEFAULT NULL,
    `final_cost` DECIMAL(12,2) NULL DEFAULT NULL,
    `cost_confirmed` TINYINT(1) NOT NULL DEFAULT 0,

    `service_status` ENUM(
        'Menunggu Diagnosa',
        'Sedang Diagnosa',
        'Menunggu Konfirmasi',
        'Menunggu Sparepart',
        'Sedang Dikerjakan',
        'Testing',
        'Selesai',
        'Siap Diambil',
        'Sudah Diambil',
        'Dibatalkan'
    ) NOT NULL DEFAULT 'Menunggu Diagnosa',

    `payment_status` ENUM(
        'Belum Dibayar',
        'DP',
        'Sebagian',
        'Lunas'
    ) NOT NULL DEFAULT 'Belum Dibayar',
    `payment_method` VARCHAR(30) NOT NULL DEFAULT 'Tunai',
    `paid_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,

    `received_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `estimated_completed_at` DATE NULL DEFAULT NULL,
    `completed_at` DATETIME NULL DEFAULT NULL,
    `picked_up_at` DATETIME NULL DEFAULT NULL,

    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_orders_invoice` (`invoice_number`),
    KEY `idx_orders_customer` (`customer_id`),
    KEY `idx_orders_technician` (`technician_id`),
    KEY `idx_orders_status` (`service_status`),
    KEY `idx_orders_payment` (`payment_status`),
    KEY `idx_orders_imei` (`imei`),
    KEY `idx_orders_device` (`device_brand`, `device_model`),
    KEY `idx_orders_received` (`received_at`),

    CONSTRAINT `fk_orders_customer`
        FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_orders_technician`
        FOREIGN KEY (`technician_id`) REFERENCES `technicians` (`id`)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Service Timeline
CREATE TABLE `service_timeline` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `service_order_id` INT UNSIGNED NOT NULL,
    `status` VARCHAR(60) NOT NULL,
    `description` VARCHAR(255) NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_timeline_order` (`service_order_id`, `created_at`),
    CONSTRAINT `fk_timeline_order`
        FOREIGN KEY (`service_order_id`) REFERENCES `service_orders` (`id`)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Service Notes (Catatan Teknisi)
CREATE TABLE `service_notes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `service_order_id` INT UNSIGNED NOT NULL,
    `note` TEXT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_notes_order` (`service_order_id`),
    CONSTRAINT `fk_notes_order`
        FOREIGN KEY (`service_order_id`) REFERENCES `service_orders` (`id`)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. System Settings
CREATE TABLE `settings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `setting_key` VARCHAR(60) NOT NULL,
    `setting_value` TEXT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_settings_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Inventory Items & Stock Movement History
CREATE TABLE `inventory_items` (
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

CREATE TABLE `inventory_movements` (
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

-- ============================================================
-- SEED DATA
-- ============================================================

-- Default Accounts:
--   Admin : username = admin, password = admin123
--   Kasir : username = kasir, password = kasir123
INSERT INTO `users` (`username`, `password`, `name`, `role`) VALUES
('admin', '$2y$10$KqvjzqCQwZGKd4.AcxmA8uOb8XDGFSqstOVwp7Wxjnx/WOe5wh8Ky', 'Administrator RK', 'admin'),
('kasir', '$2y$10$pY3p7xk3fzwjLimrtdKMSucNvClX8GhQ6hL24yfsjAMG7Kg6goe5e', 'Kasir RK PhoneCare', 'kasir');

-- Default Settings
INSERT INTO `settings` (`setting_key`, `setting_value`) VALUES
('shop_name', 'RK PHONECARE'),
('shop_tagline', 'SERVICE HP • SOLUSI TEPAT, CEPAT & PROFESIONAL'),
('whatsapp_number', '6282396024774'),
('shop_address', 'Jl. Ahmad Yani No. 45, Makassar'),
('operating_hours', 'Senin - Sabtu • 09:00 - 21:00 WITA'),
('invoice_prefix', 'RKPC');

-- Technicians
INSERT INTO `technicians` (`name`, `phone`, `skills`, `status`) VALUES
('Rian', '082396024774', 'Software & Hardware', 'Aktif'),
('Fajar Pratama', '081342119088', 'Microsoldering & IC Power', 'Aktif'),
('Dimas Saputra', '085299874321', 'LCD, Baterai & Konektor', 'Aktif');

-- Customers
INSERT INTO `customers` (`name`, `phone`, `address`) VALUES
('Rian Kurniawan', '082396024774', 'Jl. Toddopuli Raya No. 12'),
('Siti Rahmawati', '081244556677', 'Jl. Pettarani Blok B4'),
('Budi Santoso', '085399112233', 'Perumahan BTP Blok M'),
('Nadia Putri', '087811223344', 'Jl. Perintis Kemerdekaan KM 9');

-- Service Orders
INSERT INTO `service_orders` (
    `id`, `invoice_number`, `customer_id`, `technician_id`,
    `device_brand`, `device_model`, `imei`, `device_color`, `device_accessories`, `device_condition`,
    `service_category`, `complaint`, `diagnosis`,
    `estimated_cost`, `final_cost`, `cost_confirmed`,
    `service_status`, `payment_status`, `payment_method`, `paid_amount`,
    `received_at`, `estimated_completed_at`, `completed_at`, `picked_up_at`
) VALUES
(
    1, 'RKPC-SM1001', 1, 1,
    'Samsung', 'Galaxy A52', '354812091234561', 'Awesome Black', 'Unit HP + Softcase', 'Layar retak, frame mulus, unit menyala',
    'Hardware', 'LCD rusak / layar pecah', 'Panel OLED pecah akibat benturan, touch tidak merespons sebagian.',
    450000.00, 450000.00, 1,
    'Sedang Dikerjakan', 'DP', 'Tunai', 150000.00,
    '2026-12-03 09:20:00', '2026-12-05', NULL, NULL
),
(
    2, 'RKPC-AP1001', 2, 2,
    'Apple', 'iPhone 13', '359102938475612', 'Midnight', 'Unit HP saja', 'Mati total, tidak ada bekas air',
    'Microsoldering', 'HP mati mendadak setelah dicas semalaman', 'Short jalur VBUS pada IC charging.',
    850000.00, 850000.00, 1,
    'Testing', 'Belum Dibayar', 'Tunai', 0.00,
    '2026-12-02 11:00:00', '2026-12-04', NULL, NULL
),
(
    3, 'RKPC-MI1001', 3, 3,
    'Xiaomi', 'Redmi Note 12', '864523019827364', 'Ice Blue', 'Unit HP + SIM Tray', 'Baterai kembung mendorong backdoor',
    'Hardware', 'Baterai cepat habis dan menggelembung', 'Sel baterai drop, perlu penggantian baterai original.',
    250000.00, 250000.00, 1,
    'Siap Diambil', 'Lunas', 'QRIS', 250000.00,
    '2026-12-01 14:15:00', '2026-12-02', '2026-12-02 16:40:00', NULL
),
(
    4, 'RKPC-OP1001', 4, 1,
    'OPPO', 'Reno 8 5G', '861234098765432', 'Shimmer Gold', 'Unit HP + Dus', 'Bootloop logo OPPO',
    'Software', 'HP restart terus di logo', 'Menunggu pengecekan partisi sistem dan kondisi eMMC/UFS.',
    NULL, NULL, 0,
    'Menunggu Diagnosa', 'Belum Dibayar', 'Tunai', 0.00,
    '2026-12-03 15:10:00', '2026-12-05', NULL, NULL
),
(
    5, 'RKPC-VI1001', 1, 3,
    'Vivo', 'V27e', '867788990011223', 'Glory Black', 'Unit HP saja', 'Konektor charger longgar',
    'Hardware', 'Pengisian daya putus-putus', 'Flexibel papan cas mengalami korosi pada pin Type-C.',
    180000.00, 180000.00, 1,
    'Sudah Diambil', 'Lunas', 'Transfer Bank', 180000.00,
    '2026-11-28 10:00:00', '2026-11-29', '2026-11-29 14:00:00', '2026-11-29 17:30:00'
);

ALTER TABLE `service_orders` AUTO_INCREMENT = 6;

-- Timeline for RKPC-SM1001
INSERT INTO `service_timeline` (`service_order_id`, `status`, `description`, `created_at`) VALUES
(1, 'Unit Diterima', 'Unit Samsung Galaxy A52 diterima di counter RK PhoneCare.', '2026-12-03 09:20:00'),
(1, 'Sedang Diagnosa', 'Pengecekan kondisi LCD, fleksibel konektor, dan mesin utama.', '2026-12-03 10:15:00'),
(1, 'Sedang Dikerjakan', 'LCD mengalami kerusakan. Unit sedang dalam proses penggantian LCD.', '2026-12-03 13:30:00');

-- Timeline for RKPC-AP1001
INSERT INTO `service_timeline` (`service_order_id`, `status`, `description`, `created_at`) VALUES
(2, 'Unit Diterima', 'Unit iPhone 13 diterima untuk pengecekan mati total.', '2026-12-02 11:00:00'),
(2, 'Sedang Diagnosa', 'Pengukuran arus power supply dan jalur VBUS.', '2026-12-02 13:45:00'),
(2, 'Menunggu Konfirmasi', 'Konfirmasi biaya perbaikan IC charging kepada pelanggan.', '2026-12-02 15:00:00'),
(2, 'Sedang Dikerjakan', 'Penggantian komponen IC charging dan pembersihan PCB.', '2026-12-03 10:00:00'),
(2, 'Testing', 'Unit sudah menyala normal. Sedang uji pengisian daya dan kestabilan.', '2026-12-03 14:20:00');

-- Timeline for RKPC-MI1001
INSERT INTO `service_timeline` (`service_order_id`, `status`, `description`, `created_at`) VALUES
(3, 'Unit Diterima', 'Unit Xiaomi Redmi Note 12 diterima.', '2026-12-01 14:15:00'),
(3, 'Sedang Dikerjakan', 'Penggantian baterai baru dan perapihan backdoor.', '2026-12-02 11:00:00'),
(3, 'Selesai', 'Pengujian daya tahan baterai dan pengisian cepat selesai.', '2026-12-02 16:40:00'),
(3, 'Siap Diambil', 'Unit siap diambil di counter RK PhoneCare.', '2026-12-02 16:45:00');

-- Timeline for RKPC-OP1001
INSERT INTO `service_timeline` (`service_order_id`, `status`, `description`, `created_at`) VALUES
(4, 'Menunggu Diagnosa', 'Unit OPPO Reno 8 5G masuk antrean diagnosa software.', '2026-12-03 15:10:00');

-- Timeline for RKPC-VI1001
INSERT INTO `service_timeline` (`service_order_id`, `status`, `description`, `created_at`) VALUES
(5, 'Unit Diterima', 'Unit Vivo V27e diterima.', '2026-11-28 10:00:00'),
(5, 'Sedang Dikerjakan', 'Penggantian papan konektor cas Type-C.', '2026-11-29 11:30:00'),
(5, 'Selesai', 'Fast charging berfungsi normal.', '2026-11-29 14:00:00'),
(5, 'Sudah Diambil', 'Unit telah diambil oleh pelanggan.', '2026-11-29 17:30:00');

-- Service Notes
INSERT INTO `service_notes` (`service_order_id`, `note`, `created_at`, `updated_at`) VALUES
(1, 'LCD mengalami kerusakan. Unit sedang dalam proses penggantian LCD.', '2026-12-03 13:30:00', '2026-12-03 13:30:00'),
(2, 'Penggantian IC charging berhasil. Sedang dilakukan burn-in test selama 3 jam sebelum dinyatakan selesai.', '2026-12-03 14:20:00', '2026-12-03 14:20:00'),
(3, 'Baterai baru terpasang rapi, kesehatan baterai 100%, garansi part 30 hari.', '2026-12-02 16:45:00', '2026-12-02 16:45:00'),
(4, 'Unit baru masuk. Teknisi akan menghubungi jika sudah ada hasil diagnosa.', '2026-12-03 15:10:00', '2026-12-03 15:10:00'),
(5, 'Garansi servis konektor cas berlaku 14 hari.', '2026-11-29 17:30:00', '2026-11-29 17:30:00');
