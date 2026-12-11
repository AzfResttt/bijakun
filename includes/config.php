<?php
/**
 * Bijakun - konfigurasi
 * Default-nya cocok untuk XAMPP (user root tanpa password).
 *
 * Di server, JANGAN ubah file ini. Ganti nilainya lewat salah satu cara berikut
 * (keduanya tidak ikut di-commit, lihat .gitignore):
 *   1. includes/config.local.php berisi define(), contoh: includes/config.local.example.php
 *   2. file .env di folder proyek (KEY=VALUE per baris), contoh: .env.example
 * Urutan: config.local.php > .env > nilai bawaan di bawah.
 */
if (is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

// .env (opsional): KEY=VALUE per baris, # untuk komentar. true/false dan angka diubah tipenya.
$bjEnv = dirname(__DIR__) . '/.env';
if (is_file($bjEnv)) {
    foreach (file($bjEnv, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $bjLine) {
        $bjLine = trim($bjLine);
        if ($bjLine === '' || $bjLine[0] === '#' || !str_contains($bjLine, '=')) {
            continue;
        }
        [$bjKey, $bjVal] = array_map('trim', explode('=', $bjLine, 2));
        if (!preg_match('/^[A-Z][A-Z0-9_]*$/', $bjKey) || defined($bjKey)) {
            continue;
        }
        if (strlen($bjVal) >= 2 && ($bjVal[0] === '"' || $bjVal[0] === "'") && $bjVal[-1] === $bjVal[0]) {
            $bjVal = substr($bjVal, 1, -1);
        } elseif (in_array(strtolower($bjVal), ['true', 'false'], true)) {
            $bjVal = strtolower($bjVal) === 'true';
        } elseif (preg_match('/^-?\d+$/', $bjVal)) {
            $bjVal = (int)$bjVal;
        }
        define($bjKey, $bjVal);
    }
    unset($bjLine, $bjKey, $bjVal);
}
unset($bjEnv);

defined('DB_HOST') || define('DB_HOST', '127.0.0.1');
defined('DB_PORT') || define('DB_PORT', 3306);
defined('DB_NAME') || define('DB_NAME', 'bijakun');
defined('DB_USER') || define('DB_USER', 'root');
defined('DB_PASS') || define('DB_PASS', '');

// Batas percobaan login sebelum akun dikunci sementara
defined('LOGIN_MAX_FAILS')    || define('LOGIN_MAX_FAILS', 5);
defined('LOGIN_LOCK_MINUTES') || define('LOGIN_LOCK_MINUTES', 10);

// true kalau web berada di balik Cloudflare Tunnel / reverse proxy (HTTPS selesai di proxy)
defined('BEHIND_PROXY') || define('BEHIND_PROXY', false);

// Email (OTP verifikasi & lupa password)
//   'log'  = tidak benar-benar mengirim; isi email ditulis ke database/mail.log (untuk XAMPP/lokal)
//   'smtp' = kirim lewat SMTP (mis. Gmail: smtp.gmail.com, port 465, App Password 16 huruf)
defined('MAIL_MODE')      || define('MAIL_MODE', 'log');
defined('SMTP_HOST')      || define('SMTP_HOST', 'smtp.gmail.com');
defined('SMTP_PORT')      || define('SMTP_PORT', 465);
defined('SMTP_USER')      || define('SMTP_USER', '');
defined('SMTP_PASS')      || define('SMTP_PASS', '');
defined('MAIL_FROM_NAME') || define('MAIL_FROM_NAME', 'Bijakun');

// Video materi yang di-upload admin
//   VIDEO_DIR    : folder penyimpanan (di server sebaiknya di luar folder web, mis. /var/lib/bijakun/videos)
//   VIDEO_XACCEL : awalan lokasi internal nginx untuk mengirim file (X-Accel-Redirect); kosong = dikirim PHP
//   VIDEO_MAX_MB : ukuran maksimal satu video
defined('VIDEO_DIR')    || define('VIDEO_DIR', __DIR__ . '/../storage/videos');
defined('VIDEO_XACCEL') || define('VIDEO_XACCEL', '');
defined('VIDEO_MAX_MB') || define('VIDEO_MAX_MB', 1024);
defined('PDF_MAX_MB')   || define('PDF_MAX_MB', 50);   // PDF materi disimpan di VIDEO_DIR juga

// Cloudflare Turnstile (anti-bot). Kosong = nonaktif.
defined('TURNSTILE_SITE_KEY')   || define('TURNSTILE_SITE_KEY', '');
defined('TURNSTILE_SECRET_KEY') || define('TURNSTILE_SECRET_KEY', '');
