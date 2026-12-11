-- ==========================================================
-- Migrasi 004: verifikasi email (OTP), lupa password, admin & moderasi
-- Jalankan SEKALI setelah 003_social.sql.
-- ==========================================================
USE bijakun;

-- Peran & status akun
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS role ENUM('user', 'admin') NOT NULL DEFAULT 'user' AFTER password_hash,
  ADD COLUMN IF NOT EXISTS banned_until DATETIME NULL AFTER role;

-- Akun yang SUDAH ada dianggap terverifikasi: kolom dibuat dengan default waktu sekarang
-- (baris lama ikut terisi), lalu default dihapus supaya pendaftar baru mulai dari NULL.
ALTER TABLE users ADD COLUMN IF NOT EXISTS email_verified_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP AFTER role;
ALTER TABLE users MODIFY COLUMN email_verified_at DATETIME NULL DEFAULT NULL;

-- Kode OTP (disimpan dalam bentuk hash)
CREATE TABLE IF NOT EXISTS email_codes (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  purpose     ENUM('verify', 'reset') NOT NULL,
  code_hash   VARCHAR(255) NOT NULL,
  attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  expires_at  DATETIME NOT NULL,
  used_at     DATETIME NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_codes_user (user_id, purpose, created_at),
  CONSTRAINT fk_codes_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Konten bisa disembunyikan (otomatis setelah 3 laporan, atau oleh admin)
ALTER TABLE posts         ADD COLUMN IF NOT EXISTS hidden TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE post_replies  ADD COLUMN IF NOT EXISTS hidden TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE chat_messages ADD COLUMN IF NOT EXISTS hidden TINYINT(1) NOT NULL DEFAULT 0;

-- Laporan konten (satu pelapor hanya bisa melapor satu konten sekali)
CREATE TABLE IF NOT EXISTS reports (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reporter_id  INT UNSIGNED NOT NULL,
  target_type  ENUM('post', 'reply', 'chat') NOT NULL,
  target_id    INT UNSIGNED NOT NULL,
  reason       VARCHAR(60) NOT NULL,
  status       ENUM('open', 'resolved') NOT NULL DEFAULT 'open',
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_report (reporter_id, target_type, target_id),
  KEY idx_reports_target (target_type, target_id, status),
  CONSTRAINT fk_reports_user FOREIGN KEY (reporter_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Jadikan admin (ganti email sesuai akun admin), contoh:
-- UPDATE users SET role = 'admin' WHERE email = 'email-admin@contoh.com';
