<?php
/**
 * Bijakun - contoh konfigurasi server.
 * Salin jadi includes/config.local.php lalu isi. File aslinya TIDAK boleh di-commit (ada di .gitignore).
 * Alternatif: pakai file .env (lihat .env.example). config.local.php menang kalau keduanya ada.
 */
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'bijakun');
define('DB_USER', 'bijakun');
define('DB_PASS', 'ganti-dengan-password-database');

define('BEHIND_PROXY', false);           // true kalau di balik Cloudflare Tunnel / reverse proxy

define('MAIL_MODE', 'log');              // 'smtp' untuk mengirim email OTP sungguhan
define('SMTP_USER', 'akun-pengirim@gmail.com');
define('SMTP_PASS', 'app-password-16-huruf');

define('VIDEO_DIR', __DIR__ . '/../storage/videos'); // di server sebaiknya di luar folder web
define('VIDEO_XACCEL', '');              // awalan lokasi internal nginx (X-Accel-Redirect), kosong = dikirim PHP

define('TURNSTILE_SITE_KEY', '');
define('TURNSTILE_SECRET_KEY', '');
