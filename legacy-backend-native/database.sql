-- database.sql - Struktur database FocusFlow (Manajemen Jadwal)
--
-- Cara memakai (pilih salah satu):
--   1. phpMyAdmin (http://localhost/phpmyadmin) -> tab "SQL" -> paste isi file ini -> Go.
--   2. Command line:  mysql -u root < backend/database.sql
--
-- Isi database ini:
--   users     : data pengguna (setiap pengguna punya data masing-masing)
--   tasks     : tugas milik seorang pengguna      (foreign key ke users.id)
--   schedules : jadwal milik seorang pengguna     (foreign key ke users.id)
-- Bila user dihapus, tugas dan jadwal miliknya ikut terhapus (ON DELETE CASCADE).

CREATE DATABASE IF NOT EXISTS focusflow
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE focusflow;

-- Hapus tabel lama (urutan anak dulu supaya tidak bentrok foreign key).
DROP TABLE IF EXISTS tasks;
DROP TABLE IF EXISTS schedules;
DROP TABLE IF EXISTS focus_sessions;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS notes;
DROP TABLE IF EXISTS users;

-- ============================================================
-- Tabel users: satu baris = satu pengguna
-- ============================================================
CREATE TABLE users (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name          VARCHAR(100) NOT NULL,
    email         VARCHAR(100) NOT NULL,
    password_hash VARCHAR(255) NOT NULL, -- kata sandi tersimpan sebagai hash, bukan teks asli
    category      ENUM('Pelajar', 'Mahasiswa', 'Adult') NOT NULL DEFAULT 'Pelajar',
    photo_path    VARCHAR(255) NULL, -- nama file foto profil (folder frontend/uploads/profiles)
    daily_focus_target_minutes INT NOT NULL DEFAULT 120, -- target fokus harian (menit) untuk statistik Pomodoro
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE = InnoDB;

-- ============================================================
-- Tabel tasks: tugas milik seorang pengguna
-- priority mengikuti pilihan di halaman Tugas (Santai/Sedang/Penting).
-- status tugas: Pending (belum dikerjakan), In Progress (sedang berjalan),
-- Completed (selesai). due_date adalah deadline tugas (boleh kosong).
-- category memakai daftar yang sama dengan jadwal (Pelajaran/Kegiatan/Tugas/Pribadi/Lainnya).
-- reminder_minutes: pengingat muncul sekian menit sebelum deadline (NULL = tidak ada).
-- recurrence_*: pengulangan tugas. series_id menghubungkan semua tugas
-- dalam satu rangkaian berulang (id tugas pertama pada rangkaian itu).
-- ============================================================
CREATE TABLE tasks (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id             INT UNSIGNED NOT NULL,
    name                VARCHAR(255) NOT NULL,
    category            VARCHAR(100) NULL,
    description         TEXT NULL,
    priority            ENUM('Santai', 'Sedang', 'Penting') NOT NULL DEFAULT 'Sedang',
    due_date            DATE NULL,
    status              ENUM('Pending', 'In Progress', 'Completed') NOT NULL DEFAULT 'Pending',
    reminder_minutes    INT NULL,
    recurrence_type     ENUM('none', 'daily', 'weekly', 'monthly', 'custom') NOT NULL DEFAULT 'none',
    recurrence_interval INT NULL, -- hanya untuk pengulangan kustom (jumlah hari)
    recurrence_end_date DATE NULL, -- tanggal terakhir pengulangan dibuat
    series_id           INT UNSIGNED NULL,
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_tasks_user_status (user_id, status),
    INDEX idx_tasks_series (series_id),
    CONSTRAINT fk_tasks_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE = InnoDB;

-- ============================================================
-- Tabel schedules: jadwal kegiatan milik seorang pengguna
-- ============================================================
CREATE TABLE schedules (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id        INT UNSIGNED NOT NULL,
    title          VARCHAR(255) NOT NULL,
    category       VARCHAR(100) NULL, -- contoh: Pelajaran, Kegiatan, Pribadi, Tugas, Lainnya
    description    TEXT NULL,
    schedule_date  DATE NOT NULL,
    schedule_time  TIME NULL,
    reminder_minutes INT NULL, -- pengingat muncul sekian menit sebelum jadwal (NULL = tidak ada)
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_schedules_user_date (user_id, schedule_date),
    CONSTRAINT fk_schedules_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE = InnoDB;

-- ============================================================
-- Data contoh: 2 pengguna, masing-masing punya tugas dan jadwal sendiri.
-- Kata sandi demo kedua akun: demo123 (hanya untuk belajar/coba-coba).
-- ============================================================
INSERT INTO users (id, name, email, password_hash, category) VALUES
    (1, 'Andi', 'andi@contoh.id', '$2y$10$.5oQoT/w4r7DvGKth/uxDOjFjzW7ofyEORqcLpowUvPAXYhpu4WUy', 'Pelajar'),
    (2, 'Budi', 'budi@contoh.id', '$2y$10$.5oQoT/w4r7DvGKth/uxDOjFjzW7ofyEORqcLpowUvPAXYhpu4WUy', 'Mahasiswa');

INSERT INTO tasks (user_id, name, category, priority, due_date, status, reminder_minutes) VALUES
    (1, 'Mengerjakan PR Matematika', 'Pelajaran', 'Penting', DATE_ADD(CURDATE(), INTERVAL 1 DAY), 'Pending', 1440),
    (1, 'Membaca materi ujian', 'Pelajaran', 'Sedang', DATE_ADD(CURDATE(), INTERVAL 3 DAY), 'In Progress', 1440),
    (2, 'Menyelesaikan laporan praktikum', 'Tugas', 'Penting', DATE_ADD(CURDATE(), INTERVAL 2 DAY), 'Pending', 60);

INSERT INTO schedules (user_id, title, category, schedule_date, schedule_time, reminder_minutes) VALUES
    (1, 'Belajar kelompok', 'Pelajaran', DATE_ADD(CURDATE(), INTERVAL 1 DAY), '16:00:00', 60),
    (2, 'Kuliah pagi', 'Kegiatan', DATE_ADD(CURDATE(), INTERVAL 1 DAY), '08:00:00', 60);

-- ============================================================
-- Tabel focus_sessions: catatan sesi Mode Fokus milik pengguna.
-- Dipakai laporan mingguan untuk menghitung total waktu fokus.
-- ============================================================
CREATE TABLE focus_sessions (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id      INT UNSIGNED NOT NULL,
    minutes      INT UNSIGNED NOT NULL,
    session_date DATE NOT NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_focus_user_date (user_id, session_date),
    CONSTRAINT fk_focus_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE = InnoDB;

INSERT INTO focus_sessions (user_id, minutes, session_date) VALUES
    (1, 25, CURDATE()),
    (1, 50, DATE_SUB(CURDATE(), INTERVAL 1 DAY)),
    (2, 25, CURDATE());

-- ============================================================
-- Tabel notifications: riwayat pemberitahuan milik pengguna.
-- Dibuat oleh backend/api/notifications.php (sinkron dari tugas & jadwal)
-- dengan dedupe_key unik per pengguna agar pengingat yang sama tidak ganda.
-- Hapus memakai is_deleted (soft delete) supaya sinkron berikutnya tidak
-- menghidupkan lagi notifikasi yang sudah dihapus pengguna.
-- ============================================================
CREATE TABLE notifications (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id        INT UNSIGNED NOT NULL,
    type           ENUM('deadline', 'schedule', 'overdue') NOT NULL,
    title          VARCHAR(255) NOT NULL,
    message        VARCHAR(500) NOT NULL,
    related_type   ENUM('task', 'schedule') NOT NULL,
    related_id     INT UNSIGNED NOT NULL,
    scheduled_for  DATETIME NOT NULL,
    dedupe_key     VARCHAR(191) NOT NULL,
    is_read        TINYINT(1) NOT NULL DEFAULT 0,
    is_deleted     TINYINT(1) NOT NULL DEFAULT 0,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_notif_user_time (user_id, is_deleted, scheduled_for),
    UNIQUE KEY uq_notif_dedupe (user_id, dedupe_key),
    CONSTRAINT fk_notif_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE = InnoDB;

-- ============================================================
-- Tabel notes: catatan milik seorang pengguna (sebelumnya hanya
-- di localStorage). Dipakai halaman Catatan dan ikut dalam backup.
-- ============================================================
CREATE TABLE notes (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED NOT NULL,
    title      VARCHAR(255) NULL,
    content    TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_notes_user_created (user_id, created_at),
    CONSTRAINT fk_notes_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE = InnoDB;

INSERT INTO notes (user_id, title, content) VALUES
    (1, 'Ide proyek PRAKERIN', 'Buat jadwal belajar mingguan dan target fokus 120 menit sehari.'),
    (1, 'Ringkasan bab 3', 'Catat rumus penting lalu buat 5 soal latihan.'),
    (2, 'Persiapan praktikum', 'Bawa laptop dan kabel data cadangan.');
