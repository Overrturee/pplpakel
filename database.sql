-- Database Schema & Seed untuk KosKu (Kos Modern Sudarsono)
-- Engine: MySQL / MariaDB (XAMPP)

CREATE DATABASE IF NOT EXISTS `manajemen_kos` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `manajemen_kos`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `laporan_kendala`;
DROP TABLE IF EXISTS `kamar_kos`;
DROP TABLE IF EXISTS `penyewa`;
DROP TABLE IF EXISTS `user`;

SET FOREIGN_KEY_CHECKS = 1;

-- 1. Tabel Admin (user)
CREATE TABLE `user` (
    `id_user` INT AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `nama_lengkap` VARCHAR(100) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed Admin Default (admin / admin123, bcrypt cost=10)
INSERT INTO `user` (`username`, `password`, `nama_lengkap`) VALUES
('admin', '$2y$10$P7cx6GaezC4PC1Qx1lakZOUIDTFQZPo1md.Tgjkk9OlKSFHz4Dm0O', 'Pengelola KosKu');

-- 2. Tabel Penyewa (Penghuni)
CREATE TABLE `penyewa` (
    `id_penghuni` INT AUTO_INCREMENT PRIMARY KEY,
    `nama_lengkap` VARCHAR(100) NOT NULL,
    `no_hp` VARCHAR(20) NOT NULL,
    `jenis_kelamin` ENUM('pria', 'wanita') NOT NULL,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel Kamar Kos (20 Unit Tetap: A01-A10 Pria, B01-B10 Wanita)
CREATE TABLE `kamar_kos` (
    `id_kamar` INT AUTO_INCREMENT PRIMARY KEY,
    `nomor_kamar` VARCHAR(10) NOT NULL UNIQUE,
    `zona_gender` ENUM('pria', 'wanita') NOT NULL,
    `status` ENUM('kosong', 'terisi') NOT NULL DEFAULT 'kosong',
    `id_penghuni` INT NULL DEFAULT NULL,
    `nama_penghuni` VARCHAR(100) NULL DEFAULT NULL,
    `no_hp_penghuni` VARCHAR(20) NULL DEFAULT NULL,
    `tipe_sewa` ENUM('bulanan', 'tahunan') NULL DEFAULT NULL,
    `harga` INT NOT NULL DEFAULT 0,
    `tgl_masuk` DATE NULL DEFAULT NULL,
    `tgl_keluar` DATE NULL DEFAULT NULL,
    `status_bayar` ENUM('pending', 'lunas') NOT NULL DEFAULT 'pending',
    CONSTRAINT `fk_kamar_penyewa` FOREIGN KEY (`id_penghuni`) REFERENCES `penyewa` (`id_penghuni`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed 20 Kamar Tetap (BR-01 & KD-01)
INSERT INTO `kamar_kos` (`nomor_kamar`, `zona_gender`, `status`) VALUES
('A01', 'pria', 'kosong'),
('A02', 'pria', 'kosong'),
('A03', 'pria', 'kosong'),
('A04', 'pria', 'kosong'),
('A05', 'pria', 'kosong'),
('A06', 'pria', 'kosong'),
('A07', 'pria', 'kosong'),
('A08', 'pria', 'kosong'),
('A09', 'pria', 'kosong'),
('A10', 'pria', 'kosong'),
('B01', 'wanita', 'kosong'),
('B02', 'wanita', 'kosong'),
('B03', 'wanita', 'kosong'),
('B04', 'wanita', 'kosong'),
('B05', 'wanita', 'kosong'),
('B06', 'wanita', 'kosong'),
('B07', 'wanita', 'kosong'),
('B08', 'wanita', 'kosong'),
('B09', 'wanita', 'kosong'),
('B10', 'wanita', 'kosong');

-- 4. Tabel Laporan Kendala Fasilitas (UC-06 & UC-07)
CREATE TABLE `laporan_kendala` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `id_penghuni` INT NOT NULL,
    `no_kamar` VARCHAR(10) NOT NULL,
    `jenis_kendala` VARCHAR(255) NOT NULL,
    `deskripsi` TEXT NULL,
    `status_laporan` ENUM('Menunggu Penanganan', 'Sedang Dikerjakan Teknisi', 'Selesai Diperbaiki') NOT NULL DEFAULT 'Menunggu Penanganan',
    `tanggal_lapor` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_kendala_penyewa` FOREIGN KEY (`id_penghuni`) REFERENCES `penyewa` (`id_penghuni`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_kendala_kamar` FOREIGN KEY (`no_kamar`) REFERENCES `kamar_kos` (`nomor_kamar`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
