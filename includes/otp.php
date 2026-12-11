<?php
/**
 * Bijakun - kode OTP via email + Cloudflare Turnstile
 *
 * Aturan OTP:
 *  - 6 digit, berlaku OTP_TTL_MIN menit, disimpan sebagai hash
 *  - maks OTP_MAX_TRIES kali salah, setelah itu harus minta kode baru
 *  - kirim ulang paling cepat OTP_RESEND_SEC detik, maks OTP_MAX_PER_HOUR email per jam per tujuan
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mailer.php';

const OTP_TTL_MIN      = 10;
const OTP_MAX_TRIES    = 5;
const OTP_RESEND_SEC   = 60;
const OTP_MAX_PER_HOUR = 5;

/**
 * Buat & kirim kode baru. Mengembalikan ['ok' => bool, 'error' => string, 'wait' => detik].
 */
function issue_code(int $uid, string $purpose): array
{
    $st = db()->prepare('SELECT
            COALESCE(SUM(created_at > NOW() - INTERVAL 1 HOUR), 0) AS last_hour,
            COALESCE(MAX(TIMESTAMPDIFF(SECOND, created_at, NOW()) < ?), 0) AS too_soon,
            ? - COALESCE(MIN(TIMESTAMPDIFF(SECOND, created_at, NOW())), ?) AS wait
        FROM email_codes WHERE user_id = ? AND purpose = ?');
    $st->execute([OTP_RESEND_SEC, OTP_RESEND_SEC, OTP_RESEND_SEC, $uid, $purpose]);
    $r = $st->fetch();
    if ((int)$r['too_soon']) {
        return ['ok' => false, 'error' => 'Tunggu ' . max(1, (int)$r['wait']) . ' detik sebelum meminta kode baru.', 'wait' => max(1, (int)$r['wait'])];
    }
    if ((int)$r['last_hour'] >= OTP_MAX_PER_HOUR) {
        return ['ok' => false, 'error' => 'Terlalu banyak permintaan kode. Coba lagi dalam 1 jam.', 'wait' => 3600];
    }

    $u = db()->prepare('SELECT name, email FROM users WHERE id = ?');
    $u->execute([$uid]);
    $user = $u->fetch();
    if (!$user) {
        return ['ok' => false, 'error' => 'Akun tidak ditemukan.', 'wait' => 0];
    }

    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    // Kode lama untuk tujuan yang sama tidak berlaku lagi
    db()->prepare('UPDATE email_codes SET used_at = NOW() WHERE user_id = ? AND purpose = ? AND used_at IS NULL')->execute([$uid, $purpose]);
    db()->prepare('INSERT INTO email_codes (user_id, purpose, code_hash, expires_at) VALUES (?, ?, ?, NOW() + INTERVAL ? MINUTE)')
        ->execute([$uid, $purpose, password_hash($code, PASSWORD_DEFAULT), OTP_TTL_MIN]);

    if (!send_code_mail($user['email'], $user['name'], $code, $purpose)) {
        return ['ok' => false, 'error' => 'Email gagal dikirim. Coba lagi sebentar lagi.', 'wait' => 0];
    }
    return ['ok' => true, 'error' => '', 'wait' => OTP_RESEND_SEC];
}

/** Cek kode. Mengembalikan null kalau benar, atau pesan error. Kode yang benar langsung hangus. */
function check_code(int $uid, string $purpose, string $code): ?string
{
    $code = preg_replace('/\D/', '', $code);
    $st = db()->prepare('SELECT id, code_hash, attempts FROM email_codes
                         WHERE user_id = ? AND purpose = ? AND used_at IS NULL AND expires_at > NOW()
                         ORDER BY id DESC LIMIT 1');
    $st->execute([$uid, $purpose]);
    $row = $st->fetch();
    if (!$row || (int)$row['attempts'] >= OTP_MAX_TRIES) {
        return 'Kode sudah kedaluwarsa atau terlalu sering salah. Minta kode baru.';
    }
    if (strlen($code) !== 6 || !password_verify($code, $row['code_hash'])) {
        db()->prepare('UPDATE email_codes SET attempts = attempts + 1 WHERE id = ?')->execute([$row['id']]);
        $left = OTP_MAX_TRIES - (int)$row['attempts'] - 1;
        return $left > 0 ? "Kode salah. Sisa $left kali percobaan." : 'Kode salah terlalu sering. Minta kode baru.';
    }
    db()->prepare('UPDATE email_codes SET used_at = NOW() WHERE id = ?')->execute([$row['id']]);
    return null;
}

/** Sisa detik sebelum boleh kirim ulang (untuk tombol hitung mundur). */
function resend_wait(int $uid, string $purpose): int
{
    $st = db()->prepare('SELECT ? - TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) FROM email_codes WHERE user_id = ? AND purpose = ?');
    $st->execute([OTP_RESEND_SEC, $uid, $purpose]);
    return max(0, (int)$st->fetchColumn());
}

/** Samarkan email untuk ditampilkan: ra***@gmail.com */
function mask_email(string $email): string
{
    [$a, $d] = array_pad(explode('@', $email, 2), 2, '');
    return mb_substr($a, 0, 2) . str_repeat('*', max(3, mb_strlen($a) - 2)) . '@' . $d;
}

/* ---------- Cloudflare Turnstile ---------- */

function turnstile_enabled(): bool
{
    return TURNSTILE_SITE_KEY !== '' && TURNSTILE_SECRET_KEY !== '';
}

/** HTML widget + script. Kosong kalau Turnstile nonaktif. */
function turnstile_widget(): string
{
    if (!turnstile_enabled()) {
        return '';
    }
    return '<div class="cf-turnstile" data-sitekey="' . htmlspecialchars(TURNSTILE_SITE_KEY, ENT_QUOTES) . '" data-language="id"></div>'
         . '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>';
}

/** Verifikasi jawaban Turnstile ke Cloudflare. True kalau lolos (atau Turnstile nonaktif). */
function turnstile_ok(): bool
{
    if (!turnstile_enabled()) {
        return true;
    }
    $token = (string)($_POST['cf-turnstile-response'] ?? '');
    if ($token === '') {
        return false;
    }
    $ctx = stream_context_create(['http' => [
        'method'  => 'POST',
        'header'  => 'Content-Type: application/x-www-form-urlencoded',
        'content' => http_build_query(['secret' => TURNSTILE_SECRET_KEY, 'response' => $token, 'remoteip' => client_ip()]),
        'timeout' => 10,
    ]]);
    $res = @file_get_contents('https://challenges.cloudflare.com/turnstile/v0/siteverify', false, $ctx);
    $data = $res ? json_decode($res, true) : null;
    return !empty($data['success']);
}

/** IP asli pengunjung (di balik Cloudflare Tunnel, REMOTE_ADDR selalu 127.0.0.1). */
function client_ip(): string
{
    if (BEHIND_PROXY && !empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        return $_SERVER['HTTP_CF_CONNECTING_IP'];
    }
    return $_SERVER['REMOTE_ADDR'] ?? '';
}
