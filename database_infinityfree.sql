-- ============================================================
-- Import file ini lewat phpMyAdmin InfinityFree.
-- Jangan pakai database_fixed.sql di InfinityFree: perintah
-- CREATE DATABASE dan USE akan ditolak hosting.
-- Pilih dulu database if0_XXXXXXX_stok_mbg di panel kiri
-- phpMyAdmin, lalu tab "Import" > pilih file ini > Go.
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS stock_movements;
DROP TABLE IF EXISTS items;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS divisions;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  username VARCHAR(50) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role ENUM('admin','relawan') NOT NULL DEFAULT 'relawan',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE divisions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE categories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(30) NOT NULL UNIQUE,
  name VARCHAR(150) NOT NULL,
  category_id INT NULL,
  unit VARCHAR(30) NOT NULL DEFAULT 'pcs',
  stock DECIMAL(12,2) NOT NULL DEFAULT 0,
  min_stock DECIMAL(12,2) NOT NULL DEFAULT 5,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE stock_movements (
  id INT AUTO_INCREMENT PRIMARY KEY,
  item_id INT NOT NULL,
  user_id INT NOT NULL,
  division_id INT NULL,
  type ENUM('masuk','keluar') NOT NULL,
  quantity DECIMAL(12,2) NOT NULL,
  note VARCHAR(255) NULL,
  movement_time DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (division_id) REFERENCES divisions(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Password kedua akun: admin123
INSERT INTO users (name, username, password, role) VALUES
('Administrator','admin','$2y$10$p7937re6tMtzXtUYgRJOfukYyJ0qPjLtgXc2RdVdNCVOlDkpY0Uu6','admin'),
('Relawan Contoh','relawan','$2y$10$p7937re6tMtzXtUYgRJOfukYyJ0qPjLtgXc2RdVdNCVOlDkpY0Uu6','relawan');

INSERT INTO divisions (name) VALUES ('Dapur'),('Gudang'),('Administrasi'),('Distribusi');
INSERT INTO categories (name) VALUES ('Bahan Baku'),('Bahan Operasional');
INSERT INTO items (code,name,category_id,unit,stock,min_stock) VALUES
('BB001','Beras',1,'kg',100,20),
('BB002','Minyak Goreng',1,'liter',30,10),
('BO001','Sabun Cuci Piring',2,'botol',8,10),
('BO002','Kantong Plastik',2,'pack',25,10);
