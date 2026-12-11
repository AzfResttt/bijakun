-- Bijakun: video Live Teaching bisa berupa file upload (selain link YouTube)
-- File disimpan di VIDEO_DIR (sama dengan video materi) dan dikirim lewat media.php?live=YYYY-MM-DD
ALTER TABLE live_sessions ADD COLUMN IF NOT EXISTS video_file VARCHAR(120) NULL AFTER video_url;
