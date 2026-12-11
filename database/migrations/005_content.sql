-- ==========================================================
-- Migrasi 005: materi & bank soal di database (dikelola lewat Panel Admin Konten)
-- Jalankan SEKALI setelah 004_security.sql.
-- ==========================================================
USE bijakun;

CREATE TABLE IF NOT EXISTS materi (
  id            SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  position      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  name          VARCHAR(80)  NOT NULL,
  teacher       VARCHAR(60)  NOT NULL DEFAULT '',
  description   TEXT         NOT NULL,
  video_file    VARCHAR(120) NULL,          -- nama file di VIDEO_DIR (upload)
  video_url     VARCHAR(255) NULL,          -- atau link YouTube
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

-- Paket UTS/UAS pindah dari id 101/102 ke 9101/9102 supaya tidak bentrok dengan id materi baru
UPDATE quiz_attempts SET materi_id = materi_id + 9000 WHERE materi_id IN (101, 102);
UPDATE progress      SET materi_id = materi_id + 9000 WHERE materi_id IN (101, 102);
UPDATE progress_log  SET materi_id = materi_id + 9000 WHERE materi_id IN (101, 102);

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
