-- ==========================================================
-- Migrasi 011: komunitas versi 2
--  - @username per pengguna (dibuat otomatis dari nama, bisa diganti di Pengaturan)
--  - Postingan & pesan chat bisa membawa 1 gambar
--  - Chat jadi banyak ruang: grup umum (semua pengguna), grup buatan pengguna, dan chat pribadi
-- Jalankan SEKALI setelah 010_live_extra_paket_sertifikat.sql.
-- ==========================================================
USE bijakun;

ALTER TABLE users ADD COLUMN IF NOT EXISTS username VARCHAR(20) NULL AFTER name;
ALTER TABLE users ADD UNIQUE KEY IF NOT EXISTS uq_users_username (username);

ALTER TABLE posts ADD COLUMN IF NOT EXISTS image VARCHAR(80) NULL AFTER body;

-- Ruang chat. type: public = grup umum semua pengguna (id 1), group = grup buatan pengguna, dm = chat pribadi
CREATE TABLE IF NOT EXISTS conversations (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type         ENUM('public', 'group', 'dm') NOT NULL,
  name         VARCHAR(40) NULL,
  owner_id     INT UNSIGNED NULL,
  dm_key       VARCHAR(24) NULL,            -- "idKecil:idBesar", supaya satu pasangan hanya punya satu chat pribadi
  last_msg_id  INT UNSIGNED NOT NULL DEFAULT 0,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_conv_dm (dm_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS conversation_members (
  conv_id       INT UNSIGNED NOT NULL,
  user_id       INT UNSIGNED NOT NULL,
  last_read_id  INT UNSIGNED NOT NULL DEFAULT 0,
  joined_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (conv_id, user_id),
  KEY idx_cm_user (user_id),
  CONSTRAINT fk_cm_conv FOREIGN KEY (conv_id) REFERENCES conversations (id) ON DELETE CASCADE,
  CONSTRAINT fk_cm_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO conversations (id, type, name) VALUES (1, 'public', 'Grup Belajar Akuntansi');

-- Pesan lama masuk ke grup umum (id 1)
ALTER TABLE chat_messages ADD COLUMN IF NOT EXISTS conv_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id;
ALTER TABLE chat_messages ADD COLUMN IF NOT EXISTS image VARCHAR(80) NULL AFTER body;
-- 1 = baris info grup (mis. "menambahkan Sari ke grup"), ditampilkan di tengah, bukan gelembung
ALTER TABLE chat_messages ADD COLUMN IF NOT EXISTS is_system TINYINT(1) NOT NULL DEFAULT 0 AFTER image;
ALTER TABLE chat_messages ADD KEY IF NOT EXISTS idx_chat_conv (conv_id, id);
ALTER TABLE chat_messages ADD CONSTRAINT fk_chat_conv FOREIGN KEY IF NOT EXISTS (conv_id) REFERENCES conversations (id) ON DELETE CASCADE;

UPDATE conversations SET last_msg_id = (SELECT COALESCE(MAX(id), 0) FROM chat_messages WHERE conv_id = 1) WHERE id = 1;
