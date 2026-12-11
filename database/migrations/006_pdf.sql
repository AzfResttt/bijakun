-- Bijakun: file PDF materi (dibaca lewat tombol "Baca materi (PDF)" di halaman video)
ALTER TABLE materi ADD COLUMN pdf_file VARCHAR(120) NULL AFTER video_url;
