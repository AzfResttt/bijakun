-- ==========================================================
-- Migrasi 002: progres belajar, XP, streak, riwayat kuis, langganan
-- Jalankan SEKALI kalau database `bijakun` sudah ada dari versi sebelumnya
-- (phpMyAdmin > pilih database bijakun > tab Import > pilih file ini).
-- Instalasi baru cukup import database/bijakun.sql saja.
-- ==========================================================
USE bijakun;

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS xp               INT UNSIGNED NOT NULL DEFAULT 0 AFTER password_hash,
  ADD COLUMN IF NOT EXISTS streak_days      SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER xp,
  ADD COLUMN IF NOT EXISTS last_active_date DATE NULL AFTER streak_days;

CREATE TABLE IF NOT EXISTS progress (
  user_id       INT UNSIGNED NOT NULL,
  materi_id     SMALLINT UNSIGNED NOT NULL,
  theory_pct    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  practice_pct  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, materi_id),
  CONSTRAINT fk_progress_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS quiz_attempts (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id      INT UNSIGNED NOT NULL,
  materi_id    SMALLINT UNSIGNED NOT NULL,
  correct      TINYINT UNSIGNED NOT NULL,
  total        TINYINT UNSIGNED NOT NULL,
  score        TINYINT UNSIGNED NOT NULL,
  xp_awarded   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_attempts_user (user_id, materi_id),
  KEY idx_attempts_time (created_at),
  CONSTRAINT fk_attempts_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS subscriptions (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id      INT UNSIGNED NOT NULL,
  plan_key     VARCHAR(20) NOT NULL,
  months       TINYINT UNSIGNED NOT NULL,
  price        INT UNSIGNED NOT NULL,
  method       VARCHAR(30) NOT NULL,
  status       ENUM('active', 'replaced', 'cancelled') NOT NULL DEFAULT 'active',
  started_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at   DATETIME NOT NULL,
  KEY idx_subs_user (user_id, status),
  CONSTRAINT fk_subs_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
