CREATE DATABASE IF NOT EXISTS kai_absensi
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE kai_absensi;

CREATE TABLE IF NOT EXISTS users (
  nim VARCHAR(15) NOT NULL PRIMARY KEY,
  nama VARCHAR(150) NOT NULL,
  divisi VARCHAR(100) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS attendance (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_nim VARCHAR(15) NOT NULL,
  attendance_date DATE NOT NULL,
  checkin TIME NULL,
  checkout TIME NULL,
  status ENUM('Hadir', 'Terlambat', 'Izin', 'Sakit') NOT NULL,
  note TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_attendance_user_date (user_nim, attendance_date),
  CONSTRAINT fk_attendance_user
    FOREIGN KEY (user_nim) REFERENCES users (nim)
    ON DELETE CASCADE
) ENGINE=InnoDB;
