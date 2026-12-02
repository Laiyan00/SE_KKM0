-- ==========================================================================
-- Kantin Kopi Mahasiswa (KKM0) — skema & data awal
-- Database: menu_kkm0
-- Impor melalui phpMyAdmin atau: mysql -u root < menu_kkm0.sql
-- ==========================================================================

CREATE DATABASE IF NOT EXISTS `menu_kkm0`
    DEFAULT CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `menu_kkm0`;

-- --------------------------------------------------------------------------
-- Tabel menu
-- --------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `menu_kopi` (
    `id_menu`      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `kode_menu`    VARCHAR(20) NOT NULL,
    `nama_menu`    VARCHAR(100) NOT NULL,
    `harga`        INT UNSIGNED NOT NULL,
    `tersedia_ice` TINYINT(1) NOT NULL DEFAULT 1,
    `tersedia_hot` TINYINT(1) NOT NULL DEFAULT 1,
    `file_gambar`  VARCHAR(255) NOT NULL DEFAULT 'kopi-1.jpg',
    PRIMARY KEY (`id_menu`),
    UNIQUE KEY `uniq_kode_menu` (`kode_menu`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------------------------
-- Tabel pesanan (header transaksi)
-- --------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `pesanan` (
    `id_pesanan`     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `kode_pesanan`   VARCHAR(30) NOT NULL,
    `nama_pemesan`   VARCHAR(100) NOT NULL,
    `no_wa`          VARCHAR(20) NOT NULL,
    `tipe_pesanan`   ENUM('Dine-in','Take Away') NOT NULL,
    `no_meja`        VARCHAR(10) DEFAULT NULL,
    `metode_bayar`   ENUM('Tunai','QRIS') NOT NULL,
    `total_harga`    INT UNSIGNED NOT NULL DEFAULT 0,
    `status_pesanan` ENUM('Menunggu','Diproses','Selesai','Dibatalkan') NOT NULL DEFAULT 'Menunggu',
    `tanggal_pesan`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id_pesanan`),
    UNIQUE KEY `uniq_kode_pesanan` (`kode_pesanan`),
    KEY `idx_tanggal_pesan` (`tanggal_pesan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------------------------
-- Tabel detail pesanan
-- --------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `detail_pesanan` (
    `id_detail`   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `id_pesanan`  INT UNSIGNED NOT NULL,
    `id_menu`     INT UNSIGNED NOT NULL,
    `varian_suhu` ENUM('Ice','Hot') NOT NULL,
    `catatan`     VARCHAR(120) DEFAULT NULL,
    `jumlah`      INT UNSIGNED NOT NULL,
    `subtotal`    INT UNSIGNED NOT NULL,
    PRIMARY KEY (`id_detail`),
    KEY `idx_detail_pesanan` (`id_pesanan`),
    KEY `idx_detail_menu` (`id_menu`),
    CONSTRAINT `fk_detail_pesanan`
        FOREIGN KEY (`id_pesanan`) REFERENCES `pesanan` (`id_pesanan`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_detail_menu`
        FOREIGN KEY (`id_menu`) REFERENCES `menu_kopi` (`id_menu`)
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------------------------
-- 15 menu kopi KKM0
-- --------------------------------------------------------------------------
INSERT INTO `menu_kopi`
    (`id_menu`, `kode_menu`, `nama_menu`, `harga`, `tersedia_ice`, `tersedia_hot`, `file_gambar`)
VALUES
    (1,  'KKM-01', 'Espresso',              10000, 0, 1, 'kopi-1.jpg'),
    (2,  'KKM-02', 'Americano',             12000, 1, 1, 'kopi-1.jpg'),
    (3,  'KKM-03', 'Kopi Susu Gula Aren',   15000, 1, 1, 'kopi-1.jpg'),
    (4,  'KKM-04', 'Cafe Latte',            16000, 1, 1, 'kopi-1.jpg'),
    (5,  'KKM-05', 'Cappuccino',            16000, 1, 1, 'kopi-1.jpg'),
    (6,  'KKM-06', 'Mocha Latte',           18000, 1, 1, 'kopi-1.jpg'),
    (7,  'KKM-07', 'Caramel Macchiato',     19000, 1, 1, 'kopi-1.jpg'),
    (8,  'KKM-08', 'Vanilla Latte',         18000, 1, 1, 'kopi-1.jpg'),
    (9,  'KKM-09', 'Hazelnut Latte',        18000, 1, 1, 'kopi-1.jpg'),
    (10, 'KKM-10', 'Matcha Latte',          18000, 1, 1, 'kopi-1.jpg'),
    (11, 'KKM-11', 'Chocolate',             16000, 1, 1, 'kopi-1.jpg'),
    (12, 'KKM-12', 'Thai Tea',              14000, 1, 0, 'kopi-1.jpg'),
    (13, 'KKM-13', 'Lemon Tea',             12000, 1, 0, 'kopi-1.jpg'),
    (14, 'KKM-14', 'Kopi Tubruk',            9000, 0, 1, 'kopi-1.jpg'),
    (15, 'KKM-15', 'Es Kopi Susu',          14000, 1, 0, 'kopi-1.jpg')
ON DUPLICATE KEY UPDATE
    `nama_menu`    = VALUES(`nama_menu`),
    `harga`        = VALUES(`harga`),
    `tersedia_ice` = VALUES(`tersedia_ice`),
    `tersedia_hot` = VALUES(`tersedia_hot`),
    `file_gambar`  = VALUES(`file_gambar`);
