-- ==========================================================
-- Bijakun - skema database lengkap (instalasi baru)
-- Import lewat phpMyAdmin (tab Import) atau:
--   C:\xampp\mysql\bin\mysql.exe -u root < database\bijakun.sql
-- Sudah punya database versi lama? Jalankan file di database/migrations/ saja.
-- ==========================================================

CREATE DATABASE IF NOT EXISTS bijakun
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE bijakun;

CREATE TABLE IF NOT EXISTS users (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name             VARCHAR(60)  NOT NULL,
  email            VARCHAR(120) NOT NULL,
  password_hash    VARCHAR(255) NOT NULL,
  role             ENUM('user', 'admin') NOT NULL DEFAULT 'user',
  email_verified_at DATETIME NULL,
  banned_until     DATETIME NULL,
  xp               INT UNSIGNED NOT NULL DEFAULT 0,
  streak_days      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  last_active_date DATE NULL,
  failed_logins    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until     DATETIME NULL,
  last_login_at    DATETIME NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Progres per materi: teori (video) dan latihan soal (skor terbaik), dalam persen
CREATE TABLE IF NOT EXISTS progress (
  user_id       INT UNSIGNED NOT NULL,
  materi_id     SMALLINT UNSIGNED NOT NULL,
  theory_pct    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  practice_pct  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, materi_id),
  CONSTRAINT fk_progress_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Setiap kali kuis diselesaikan; xp_awarded dipakai untuk leaderboard mingguan/bulanan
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

-- Paket langganan (pembayaran masih simulasi)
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
  expiry_notified TINYINT(1) NOT NULL DEFAULT 0,
  KEY idx_subs_user (user_id, status),
  CONSTRAINT fk_subs_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Riwayat kenaikan progres, dipakai grafik performa di beranda
CREATE TABLE IF NOT EXISTS progress_log (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  materi_id   SMALLINT UNSIGNED NOT NULL,
  kind        ENUM('t', 'l') NOT NULL,
  pct         TINYINT UNSIGNED NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_plog_user (user_id, created_at),
  CONSTRAINT fk_plog_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS posts (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  body        VARCHAR(200) NOT NULL,
  hidden      TINYINT(1) NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_posts_user (user_id),
  CONSTRAINT fk_posts_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS post_likes (
  post_id     INT UNSIGNED NOT NULL,
  user_id     INT UNSIGNED NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (post_id, user_id),
  CONSTRAINT fk_likes_post FOREIGN KEY (post_id) REFERENCES posts (id) ON DELETE CASCADE,
  CONSTRAINT fk_likes_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS post_replies (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  post_id     INT UNSIGNED NOT NULL,
  user_id     INT UNSIGNED NOT NULL,
  body        VARCHAR(150) NOT NULL,
  hidden      TINYINT(1) NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_replies_post (post_id),
  CONSTRAINT fk_replies_post FOREIGN KEY (post_id) REFERENCES posts (id) ON DELETE CASCADE,
  CONSTRAINT fk_replies_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS follows (
  follower_id INT UNSIGNED NOT NULL,
  followee_id INT UNSIGNED NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (follower_id, followee_id),
  KEY idx_follows_followee (followee_id),
  CONSTRAINT fk_follows_follower FOREIGN KEY (follower_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_follows_followee FOREIGN KEY (followee_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Chat grup "accounting mates" (satu ruang untuk semua pengguna)
CREATE TABLE IF NOT EXISTS chat_messages (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  body        VARCHAR(300) NOT NULL,
  hidden      TINYINT(1) NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_chat_user (user_id, created_at),
  CONSTRAINT fk_chat_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  body        VARCHAR(200) NOT NULL,
  link        VARCHAR(100) NOT NULL DEFAULT '',
  is_read     TINYINT(1) NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_notif_user (user_id, id),
  CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Target harian (To Do List), berlaku untuk tanggal task_date
CREATE TABLE IF NOT EXISTS tasks (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  type        ENUM('video', 'soal') NOT NULL,
  label       VARCHAR(60) NOT NULL,
  done        TINYINT(1) NOT NULL DEFAULT 0,
  task_date   DATE NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_tasks_user (user_id, task_date),
  CONSTRAINT fk_tasks_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pengingat live teaching
CREATE TABLE IF NOT EXISTS reminders (
  user_id     INT UNSIGNED NOT NULL,
  event_date  DATE NOT NULL,
  notified    TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (user_id, event_date),
  CONSTRAINT fk_reminders_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

-- Laporan konten (satu pelapor hanya bisa melapor satu konten sekali)
CREATE TABLE IF NOT EXISTS reports (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reporter_id  INT UNSIGNED NOT NULL,
  target_type  ENUM('post', 'reply', 'chat', 'live') NOT NULL,
  target_id    INT UNSIGNED NOT NULL,
  reason       VARCHAR(60) NOT NULL,
  status       ENUM('open', 'resolved') NOT NULL DEFAULT 'open',
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_report (reporter_id, target_type, target_id),
  KEY idx_reports_target (target_type, target_id, status),
  CONSTRAINT fk_reports_user FOREIGN KEY (reporter_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Live Teaching: jadwal (dibuat admin dari kalender), video per sesi & komentar penonton
CREATE TABLE IF NOT EXISTS live_sessions (
  live_date   DATE NOT NULL PRIMARY KEY,
  teacher     VARCHAR(60)  NULL,
  topic       VARCHAR(120) NULL,
  start_time  TIME NOT NULL DEFAULT '19:00:00',
  video_url   VARCHAR(255) NULL,
  video_file  VARCHAR(120) NULL,
  pdf_file    VARCHAR(120) NULL,
  duration_sec INT UNSIGNED NOT NULL DEFAULT 0,
  updated_by  INT UNSIGNED NULL,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

-- Sertifikat kelulusan (satu per pengguna), dicek keasliannya lewat cek-sertifikat.php?kode=...
CREATE TABLE IF NOT EXISTS certificates (
  user_id    INT UNSIGNED NOT NULL PRIMARY KEY,
  code       CHAR(12) NOT NULL,
  name       VARCHAR(60) NOT NULL,
  score      TINYINT UNSIGNED NOT NULL,
  issued_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cert_code (code),
  CONSTRAINT fk_cert_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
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

-- Materi & bank soal (dikelola lewat Panel Admin Konten)
CREATE TABLE IF NOT EXISTS materi (
  id            SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  position      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  name          VARCHAR(80)  NOT NULL,
  teacher       VARCHAR(60)  NOT NULL DEFAULT '',
  description   TEXT         NOT NULL,
  video_file    VARCHAR(120) NULL,          -- nama file di VIDEO_DIR (upload)
  video_url     VARCHAR(255) NULL,          -- atau link YouTube
  pdf_file      VARCHAR(120) NULL,          -- PDF materi di VIDEO_DIR (upload)
  duration_sec  INT UNSIGNED NOT NULL DEFAULT 0,
  is_free       TINYINT(1)   NOT NULL DEFAULT 0,  -- 1 = bisa dibuka paket Free
  published     TINYINT(1)   NOT NULL DEFAULT 0,  -- 0 = draft (hanya admin)
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_materi_pos (position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS questions (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  materi_id    SMALLINT UNSIGNED NOT NULL,
  position     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  question     TEXT NOT NULL,
  options      TEXT NOT NULL,                -- JSON array 2-4 pilihan
  answer_idx   TINYINT UNSIGNED NOT NULL,    -- indeks jawaban benar (0 = A)
  explanation  TEXT NOT NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_questions_materi (materi_id, position),
  CONSTRAINT fk_questions_materi FOREIGN KEY (materi_id) REFERENCES materi (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Isi CONTOH untuk repo publik. Materi, video, dan bank soal asli Bijakun (berbayar) tidak disertakan;
-- soal di bawah ditulis khusus sebagai data demo. Isi materi sungguhan lewat Panel Admin Konten.
INSERT IGNORE INTO materi (id, position, name, teacher, description, duration_sec, is_free, published) VALUES
  (1, 1, 'Persamaan Dasar Akuntansi', 'Pengajar Contoh', '(Contoh) Mengenal hubungan aset, liabilitas, dan ekuitas lewat rumus Aset = Liabilitas + Ekuitas.', 0, 1, 1),
  (2, 2, 'Debit & Kredit', 'Pengajar Contoh', '(Contoh) Aturan sisi debit dan kredit untuk setiap kelompok akun.', 0, 1, 1),
  (3, 3, 'Jurnal Umum', 'Pengajar Contoh', '(Contoh) Mencatat transaksi secara kronologis dalam ayat jurnal.', 0, 1, 1),
  (4, 4, 'Buku Besar', 'Pengajar Contoh', '(Contoh) Memindahkan ayat jurnal ke akun-akun buku besar dan menghitung saldonya.', 0, 0, 1),
  (5, 5, 'Neraca Saldo', 'Pengajar Contoh', '(Contoh) Menguji keseimbangan total debit dan kredit dari saldo buku besar.', 0, 0, 1),
  (6, 6, 'Jurnal Penyesuaian', 'Pengajar Contoh', '(Contoh) Menyesuaikan saldo akun di akhir periode: akrual, dibayar di muka, dan penyusutan.', 0, 0, 1),
  (7, 7, 'Laporan Keuangan', 'Pengajar Contoh', '(Contoh) Menyusun laporan laba rugi, laporan perubahan ekuitas, dan neraca.', 0, 0, 1);

INSERT IGNORE INTO questions (id, materi_id, position, question, options, answer_idx, explanation) VALUES
  (1, 1, 1, 'Jika liabilitas Rp15.000.000 dan ekuitas Rp25.000.000, berapa total aset?', '["Rp10.000.000", "Rp25.000.000", "Rp40.000.000", "Rp15.000.000"]', 2, 'Aset = Liabilitas + Ekuitas = 15.000.000 + 25.000.000 = 40.000.000.'),
  (2, 1, 2, 'Pemilik menambah modal usaha berupa kas. Bagaimana pengaruhnya terhadap persamaan akuntansi?', '["Aset bertambah, ekuitas bertambah", "Aset bertambah, liabilitas bertambah", "Aset berkurang, ekuitas bertambah", "Tidak ada perubahan"]', 0, 'Kas (aset) dan modal pemilik (ekuitas) bertambah dengan jumlah yang sama, jadi persamaan tetap seimbang.'),
  (3, 2, 1, 'Saldo normal akun Pendapatan Jasa berada di sisi…', '["Debit", "Kredit", "Debit dan kredit", "Tidak ada saldo normal"]', 1, 'Pendapatan menambah ekuitas, sehingga bertambah di kredit dan bersaldo normal kredit.'),
  (4, 2, 2, 'Pembayaran beban listrik secara tunai dicatat dengan…', '["Beban Listrik (D), Kas (K)", "Kas (D), Beban Listrik (K)", "Beban Listrik (D), Utang (K)", "Kas (D), Pendapatan (K)"]', 0, 'Beban bertambah di debit, sedangkan kas berkurang di kredit.'),
  (5, 3, 1, 'Usaha membeli perlengkapan secara kredit. Akun yang dikredit adalah…', '["Kas", "Perlengkapan", "Utang Usaha", "Modal"]', 2, 'Perlengkapan didebit karena bertambah; karena belum dibayar, Utang Usaha dikredit.'),
  (6, 3, 2, 'Bagian jurnal umum yang berisi nama akun dan penjelasan singkat transaksi disebut…', '["Ref", "Keterangan", "Saldo", "Kolom kredit"]', 1, 'Kolom keterangan memuat nama akun dan penjelasan singkat transaksi.'),
  (7, 4, 1, 'Buku besar berfungsi untuk…', '["mengelompokkan transaksi per akun", "mencatat transaksi pertama kali", "menghitung pajak", "menyusun anggaran"]', 0, 'Buku besar mengumpulkan semua debit dan kredit per akun, sehingga saldo tiap akun bisa diketahui.'),
  (8, 4, 2, 'Akun Utang Usaha: kredit Rp6.000.000, debit Rp2.500.000. Saldonya…', '["Rp8.500.000 kredit", "Rp3.500.000 kredit", "Rp3.500.000 debit", "Rp6.000.000 kredit"]', 1, 'Saldo = 6.000.000 − 2.500.000 = 3.500.000, di sisi kredit karena kreditnya lebih besar.'),
  (9, 5, 1, 'Neraca saldo yang seimbang berarti…', '["tidak ada kesalahan sama sekali", "total debit sama dengan total kredit", "usaha pasti untung", "semua akun bersaldo nol"]', 1, 'Seimbang hanya berarti total debit = total kredit; beberapa jenis kesalahan tetap bisa lolos.'),
  (10, 5, 2, 'Akun berikut yang muncul di kolom kredit neraca saldo adalah…', '["Kas", "Beban Sewa", "Modal Pemilik", "Peralatan"]', 2, 'Modal pemilik bersaldo normal kredit; tiga akun lainnya bersaldo normal debit.'),
  (11, 6, 1, 'Sewa 12 bulan dibayar di muka Rp12.000.000 dan sudah berjalan 3 bulan. Beban sewa yang diakui…', '["Rp1.000.000", "Rp3.000.000", "Rp9.000.000", "Rp12.000.000"]', 1, '12.000.000 ÷ 12 × 3 bulan = 3.000.000 diakui sebagai beban sewa.'),
  (12, 6, 2, 'Pendapatan yang sudah dihasilkan tetapi kasnya belum diterima disebut…', '["Pendapatan diterima di muka", "Pendapatan akrual (piutang pendapatan)", "Utang usaha", "Prive"]', 1, 'Pendapatan akrual dicatat dengan mendebit piutang dan mengkredit pendapatan.'),
  (13, 7, 1, 'Neraca (laporan posisi keuangan) menyajikan…', '["pendapatan dan beban", "aset, liabilitas, dan ekuitas pada tanggal tertentu", "arus kas masuk saja", "daftar transaksi harian"]', 1, 'Neraca menunjukkan posisi keuangan pada satu tanggal: aset, liabilitas, dan ekuitas.'),
  (14, 7, 2, 'Beban Rp9.000.000 dan pendapatan Rp7.000.000. Hasilnya…', '["Laba Rp2.000.000", "Rugi Rp2.000.000", "Laba Rp16.000.000", "Impas"]', 1, 'Beban lebih besar dari pendapatan, jadi rugi sebesar 9.000.000 − 7.000.000 = 2.000.000.');

-- Akun demo: demo@bijakun.id / bijakun123  (hapus sebelum dipakai sungguhan)
INSERT IGNORE INTO users (name, email, email_verified_at, password_hash) VALUES
  ('Pengguna Demo', 'demo@bijakun.id', NOW(), '$2y$10$QtdAgy4YleeNvMSOm6ZChuOR4bXbrQwvY0K263u3Svq5PFpMBM5nu');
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
