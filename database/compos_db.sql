SET NAMES utf8mb4;
SET time_zone = '+07:00';
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS `compos_db`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `compos_db`;

DROP TABLE IF EXISTS `transaction_details`;
DROP TABLE IF EXISTS `transactions`;
DROP TABLE IF EXISTS `menus`;
DROP TABLE IF EXISTS `metode_pembayaran`;
DROP TABLE IF EXISTS `kategori`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `role`;

CREATE TABLE `role` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `nama_role` VARCHAR(30) NOT NULL,
    `deskripsi` VARCHAR(150) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_role_nama` (`nama_role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `users` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `role_id` INT NOT NULL,
    `username` VARCHAR(50) NOT NULL,
    `password` VARCHAR(255) NOT NULL,
    `nama_lengkap` VARCHAR(100) NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_username` (`username`),
    KEY `idx_users_role_id` (`role_id`),
    CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `role` (`id`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `kategori` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `nama_kategori` VARCHAR(50) NOT NULL,
    `is_minuman` TINYINT(1) NOT NULL DEFAULT 1,
    `deskripsi` VARCHAR(150) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_kategori_nama` (`nama_kategori`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `metode_pembayaran` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `nama_metode` VARCHAR(50) NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_metode_nama` (`nama_metode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `menus` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `kode_menu` VARCHAR(20) NOT NULL,
    `kategori_id` INT NOT NULL,
    `nama_menu` VARCHAR(100) NOT NULL,
    `harga` DECIMAL(12,2) NOT NULL,
    `harga_large` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `stok` INT NOT NULL DEFAULT 0,
    `tersedia` TINYINT(1) NOT NULL DEFAULT 1,
    `deskripsi` VARCHAR(255) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_menus_kode` (`kode_menu`),
    KEY `idx_menus_kategori_nama` (`kategori_id`, `nama_menu`),
    KEY `idx_menus_nama` (`nama_menu`),
    CONSTRAINT `fk_menus_kategori` FOREIGN KEY (`kategori_id`) REFERENCES `kategori` (`id`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `transactions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `kode_transaksi` VARCHAR(35) NOT NULL,
    `user_id` INT NOT NULL,
    `metode_pembayaran_id` INT NOT NULL,
    `nama_pelanggan` VARCHAR(100) NOT NULL DEFAULT 'Pelanggan Umum',
    `total_item` INT NOT NULL DEFAULT 0,
    `total_harga` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `jumlah_bayar` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `kembalian` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `status_pesanan` VARCHAR(30) NOT NULL DEFAULT 'Diproses',
    `catatan` VARCHAR(255) NULL,
    `tanggal_transaksi` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_transactions_kode` (`kode_transaksi`),
    KEY `idx_transactions_tanggal_id` (`tanggal_transaksi`, `id`),
    KEY `idx_transactions_metode_tanggal` (`metode_pembayaran_id`, `tanggal_transaksi`, `id`),
    KEY `idx_transactions_user_tanggal` (`user_id`, `tanggal_transaksi`),
    KEY `idx_transactions_status_tanggal` (`status_pesanan`, `tanggal_transaksi`),
    CONSTRAINT `fk_transactions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_transactions_metode` FOREIGN KEY (`metode_pembayaran_id`) REFERENCES `metode_pembayaran` (`id`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `transaction_details` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `transaction_id` BIGINT UNSIGNED NOT NULL,
    `menu_id` INT NOT NULL,
    `nama_menu_snapshot` VARCHAR(100) NOT NULL,
    `ukuran` VARCHAR(20) NOT NULL DEFAULT 'Regular',
    `suhu` VARCHAR(20) NOT NULL DEFAULT 'Ice',
    `harga_satuan` DECIMAL(12,2) NOT NULL,
    `qty` INT NOT NULL,
    `subtotal` DECIMAL(15,2) NOT NULL,
    `catatan_item` VARCHAR(150) NULL,
    PRIMARY KEY (`id`),
    KEY `idx_td_transaction_id` (`transaction_id`),
    KEY `idx_td_menu_id` (`menu_id`),
    CONSTRAINT `fk_td_transaction` FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `fk_td_menu` FOREIGN KEY (`menu_id`) REFERENCES `menus` (`id`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `role` (`id`, `nama_role`, `deskripsi`) VALUES
(1, 'kasir', 'Kasir POS Frontliner'),
(2, 'barista', 'Barista & Kitchen Display'),
(3, 'manager', 'Store Manager & Laporan');

INSERT INTO `users` (`id`, `role_id`, `username`, `password`, `nama_lengkap`, `is_active`) VALUES
(1, 1, 'kasir', '$2y$10$BGvO.S3bKBaXuYZ.Ie3wDe69Vi/1Na7Qxuzdhxh7ZoJ97nHIdZJEm', 'Neza Shendio Nugraha', 1),
(2, 2, 'barista', '$2y$10$l/4mlVUvH2HjjOf6myKV7ua4vktCMsps2EA36rpEf1VLMEw1LEeGy', 'Yasy''fa Syaidul Al Mubin', 1),
(3, 3, 'manager', '$2y$10$9NEHgzJngsjEmQwvKDsefOsRER2hIfvyZrF6b5Wcr1uiBv7Mh2uqW', 'Naufal Nur Adli Hidayat', 1);

INSERT INTO `kategori` (`id`, `nama_kategori`, `is_minuman`, `deskripsi`) VALUES
(1, 'Coffee', 1, 'Minuman berbasis espresso dan kopi susu khas'),
(2, 'Non-Coffee', 1, 'Cokelat, teh Thailand, dan minuman susu tanpa kopi'),
(3, 'Freezy', 1, 'Minuman es blended segar'),
(4, 'Food', 0, 'Roti dan makanan pendamping');

INSERT INTO `metode_pembayaran` (`id`, `nama_metode`, `is_active`) VALUES
(1, 'Tunai', 1),
(2, 'QRIS', 1);

INSERT INTO `menus` (`id`, `kode_menu`, `kategori_id`, `nama_menu`, `harga`, `harga_large`, `stok`, `tersedia`, `deskripsi`) VALUES
(1, 'KK-CF-001', 1, 'Kopi Kenangan Mantan', 18000.00, 24000.00, 50, 1, 'Espresso house blend berpadu susu segar dan gula aren khas Kopi Kenangan.'),
(2, 'KK-CF-002', 1, 'Americano', 15000.00, 18000.00, 45, 1, 'Espresso arabika pilihan diseduh air mineral seimbang tanpa gula.'),
(3, 'KK-CF-003', 1, 'Caramel Macchiato', 28000.00, 38000.00, 30, 1, 'Susu steamed lembut, espresso, dan sirup karamel manis gurih.'),
(4, 'KK-CF-004', 1, 'Dua Shot Iced Shaken', 24000.00, 30000.00, 35, 1, 'Double shot espresso dikocok dingin bersama susu creamy.'),
(5, 'KK-CF-005', 1, 'Kopi Susu Black Aren', 20000.00, 26000.00, 40, 1, 'Espresso signature dengan ekstrak gula aren hitam dan krimer lembut.'),
(6, 'KK-NC-001', 2, 'Thai Tea', 18000.00, 22000.00, 40, 1, 'Teh Thailand seduh klasik berpadu susu evaporasi manis.'),
(7, 'KK-NC-002', 2, 'Milo Dinosaurus', 20000.00, 27000.00, 35, 1, 'Susu cokelat malt Milo dingin dengan taburan bubuk Milo melimpah.'),
(8, 'KK-NC-003', 2, 'Dutch Chocolate', 26000.00, 36000.00, 25, 1, 'Cokelat Belanda pekat bertekstur lembut untuk pecinta non-kopi.'),
(9, 'KK-FZ-001', 3, 'Freezy Kopi Kenangan Mantan', 28000.00, 34000.00, 20, 1, 'Versi ice blended segar dari Kopi Kenangan Mantan dengan whipped cream.'),
(10, 'KK-FZ-002', 3, 'Freezy Mocha Chip', 30000.00, 36000.00, 20, 1, 'Es blender cokelat-kopi renyah dengan taburan choco chip.'),
(11, 'KK-FD-001', 4, 'Roti Cokelat Klasik', 9000.00, 0.00, 30, 1, 'Roti lembut panggang dengan isian cokelat lumer.'),
(12, 'KK-FD-002', 4, 'Kenangan Toast Wagyu Sapi', 21000.00, 0.00, 15, 1, 'Roti panggang renyah isi daging wagyu sapi gurih dan saus spesial.');

INSERT INTO `transactions` (
    `id`, `kode_transaksi`, `user_id`, `metode_pembayaran_id`, `nama_pelanggan`,
    `total_item`, `total_harga`, `jumlah_bayar`, `kembalian`,
    `status_pesanan`, `catatan`, `tanggal_transaksi`
) VALUES
(1, 'TRX-20261205-001', 1, 1, 'Pelanggan Umum', 3, 45000.00, 50000.00, 5000.00, 'Selesai', NULL, '2026-12-05 09:15:20'),
(2, 'TRX-20261205-002', 1, 2, 'Pelanggan Umum', 2, 56000.00, 56000.00, 0.00, 'Siap Diambil', NULL, '2026-12-05 09:42:10'),
(3, 'TRX-20261205-003', 1, 1, 'Pelanggan Umum', 1, 30000.00, 50000.00, 20000.00, 'Diproses', NULL, '2026-12-05 10:05:45');

INSERT INTO `transaction_details` (
    `transaction_id`, `menu_id`, `nama_menu_snapshot`, `ukuran`, `suhu`, `harga_satuan`, `qty`, `subtotal`, `catatan_item`
) VALUES
(1, 1, 'Kopi Kenangan Mantan', 'Regular', 'Ice', 18000.00, 2, 36000.00, NULL),
(1, 11, 'Roti Cokelat Klasik', 'Standard', '-', 9000.00, 1, 9000.00, NULL),
(2, 3, 'Caramel Macchiato', 'Large', 'Ice', 38000.00, 1, 38000.00, NULL),
(2, 6, 'Thai Tea', 'Regular', 'Hot', 18000.00, 1, 18000.00, NULL),
(3, 4, 'Dua Shot Iced Shaken', 'Large', 'Ice', 30000.00, 1, 30000.00, NULL);

SET FOREIGN_KEY_CHECKS = 1;
