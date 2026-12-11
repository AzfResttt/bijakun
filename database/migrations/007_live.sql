-- Bijakun: ruang Live Teaching (live.php)
--  - live_sessions : link YouTube (siaran langsung / rekaman) per tanggal jadwal, diisi admin
--  - live_comments : komentar penonton per tanggal jadwal
--  - komentar live bisa dilaporkan seperti postingan & chat

CREATE TABLE IF NOT EXISTS live_sessions (
  live_date   DATE NOT NULL PRIMARY KEY,
  video_url   VARCHAR(255) NULL,
  updated_by  INT UNSIGNED NULL,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS live_comments (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  live_date   DATE NOT NULL,
  user_id     INT UNSIGNED NOT NULL,
  body        VARCHAR(300) NOT NULL,
  hidden      TINYINT(1) NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_live_comments_date (live_date, id),
  KEY idx_live_comments_user (user_id, created_at),
  CONSTRAINT fk_live_comments_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE reports MODIFY target_type ENUM('post', 'reply', 'chat', 'live') NOT NULL;
