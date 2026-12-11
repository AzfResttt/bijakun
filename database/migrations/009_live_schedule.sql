-- Bijakun: jadwal Live Teaching diatur admin (menggantikan aturan tetap tanggal 3/10/15/22 di content.php)
-- Baris live_sessions tanpa pengajar (teacher NULL) tidak dianggap jadwal.
-- Setelah migrasi ini, buat jadwal dari kalender di halaman Daftar Tugas (login sebagai admin).
ALTER TABLE live_sessions
  ADD COLUMN IF NOT EXISTS teacher    VARCHAR(60)  NULL AFTER live_date,
  ADD COLUMN IF NOT EXISTS topic      VARCHAR(120) NULL AFTER teacher,
  ADD COLUMN IF NOT EXISTS start_time TIME NOT NULL DEFAULT '19:00:00' AFTER topic;
