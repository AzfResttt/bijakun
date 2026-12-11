-- Bijakun: PDF & durasi sesi live, progres/XP menonton live, pengingat paket habis, sertifikat

-- PDF materi per sesi live + durasi video (untuk membatasi kenaikan progres menonton)
ALTER TABLE live_sessions
  ADD COLUMN IF NOT EXISTS pdf_file     VARCHAR(120) NULL AFTER video_file,
  ADD COLUMN IF NOT EXISTS duration_sec INT UNSIGNED NOT NULL DEFAULT 0 AFTER pdf_file;

-- Progres menonton video live per pengguna (XP diberikan sekali saat selesai)
CREATE TABLE IF NOT EXISTS live_watch (
  user_id       INT UNSIGNED NOT NULL,
  live_date     DATE NOT NULL,
  pct           TINYINT UNSIGNED NOT NULL DEFAULT 0,
  xp_awarded    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  completed_at  DATETIME NULL,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, live_date),
  CONSTRAINT fk_live_watch_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pengingat "paket hampir habis" cukup dikirim sekali per langganan
ALTER TABLE subscriptions ADD COLUMN IF NOT EXISTS expiry_notified TINYINT(1) NOT NULL DEFAULT 0;

-- Sertifikat kelulusan (satu per pengguna). Kode dipakai untuk cek keaslian di cek-sertifikat.php
CREATE TABLE IF NOT EXISTS certificates (
  user_id    INT UNSIGNED NOT NULL PRIMARY KEY,
  code       CHAR(12) NOT NULL,
  name       VARCHAR(60) NOT NULL,
  score      TINYINT UNSIGNED NOT NULL,
  issued_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cert_code (code),
  CONSTRAINT fk_cert_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
