<?php
/**
 * Bijakun - session, login, dan CSRF
 *
 * Halaman yang butuh login cukup memanggil require_login() (sudah otomatis
 * lewat includes/header.php). Data pengguna aktif: current_user().
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/social.php';

/* ---------- Session ---------- */
if (session_status() !== PHP_SESSION_ACTIVE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        // Di balik Cloudflare Tunnel, HTTPS selesai di Cloudflare; PHP hanya melihat HTTP.
        // Header ini hanya dipercaya kalau BEHIND_PROXY aktif (server tidak bisa diakses langsung).
        || (BEHIND_PROXY && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('bijakun_sess');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
}

if (!headers_sent()) {
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
}

/* ---------- Helper umum ---------- */
function e($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/** URL aset + versi dari waktu ubah file, supaya cache browser/Cloudflare ikut ganti setiap deploy. */
function asset(string $path): string
{
    $file = __DIR__ . '/../' . $path;
    return $path . (is_file($file) ? '?v=' . filemtime($file) : '');
}

function redirect(string $to): void
{
    header('Location: ' . $to);
    exit;
}

/** Hanya izinkan redirect ke halaman lokal (cegah open redirect). */
function safe_next(?string $next): string
{
    $next = (string)$next;
    return preg_match('/^[a-z_]+\.php(\?[A-Za-z0-9_=&%-]*)?$/', $next) ? $next : 'index.php';
}

/* ---------- CSRF ---------- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(?string $token): bool
{
    return is_string($token) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
}

/* ---------- Pengguna ---------- */
function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $user = null;
    if (!empty($_SESSION['uid'])) {
        $st = db()->prepare('SELECT id, name, username, email, role, created_at,
                                    email_verified_at IS NOT NULL AS verified,
                                    CASE WHEN banned_until > NOW() THEN banned_until END AS banned_until
                             FROM users WHERE id = ?');
        $st->execute([$_SESSION['uid']]);
        $user = $st->fetch() ?: null;
        if (!$user) {
            logout_user(); // akun sudah dihapus
        } else {
            $user['verified'] = (bool)$user['verified'];
            $user['admin']    = $user['role'] === 'admin';
            if ($user['username'] === null) {
                // Pengguna lama & pendaftar baru: @username dibuat otomatis dari nama
                $user['username'] = assign_username((int)$user['id'], $user['name']);
            }
        }
    }
    return $user;
}

/**
 * Wajib login. Akun yang emailnya belum diverifikasi diarahkan ke verify.php
 * (kecuali $allowUnverified, dipakai oleh verify.php sendiri).
 */
function require_login(bool $allowUnverified = false): array
{
    $user = current_user();
    if (!$user) {
        $next = basename($_SERVER['SCRIPT_NAME']);
        if (!empty($_SERVER['QUERY_STRING'])) {
            $next .= '?' . $_SERVER['QUERY_STRING'];
        }
        redirect('login.php?next=' . urlencode($next));
    }
    if (!$user['verified'] && !$allowUnverified) {
        redirect('verify.php');
    }
    return $user;
}

function require_admin(): array
{
    $user = require_login();
    if (!$user['admin']) {
        http_response_code(404);
        exit('Halaman tidak ditemukan.');
    }
    return $user;
}

/** Pesan kalau pengguna sedang diblokir dari komunitas & chat, atau null. */
function ban_message(array $user): ?string
{
    if (empty($user['banned_until'])) {
        return null;
    }
    $until = strtotime($user['banned_until']);
    return $until > strtotime('+5 years')
        ? 'Akunmu diblokir dari komunitas dan chat secara permanen.'
        : 'Akunmu diblokir dari komunitas dan chat sampai ' . date('j M Y H:i', $until) . '.';
}

function login_user(int $id): void
{
    session_regenerate_id(true); // cegah session fixation
    $_SESSION['uid'] = $id;
    unset($_SESSION['csrf']);
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/**
 * Cek email + password.
 * Mengembalikan ['ok' => true, 'user' => [...]] atau ['ok' => false, 'error' => '...'].
 */
function attempt_login(string $email, string $password): array
{
    // Sisa waktu kunci dihitung di MySQL supaya tidak terpengaruh beda zona waktu PHP vs MySQL.
    $st = db()->prepare('SELECT id, password_hash, failed_logins,
                                GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), locked_until)) AS lock_secs
                         FROM users WHERE email = ?');
    $st->execute([$email]);
    $u = $st->fetch();

    if (!$u) {
        // Tetap jalankan password_verify supaya waktu respons sama (tidak bocorkan email terdaftar)
        password_verify($password, '$2y$10$k7DI1rHxogvYWuFQxqAf0Oiutz.imVSDRE0WogISssTfmj25wILjy');
        return ['ok' => false, 'error' => 'Email atau password salah.'];
    }

    if ((int)$u['lock_secs'] > 0) {
        $min = (int)ceil($u['lock_secs'] / 60);
        return ['ok' => false, 'error' => "Terlalu banyak percobaan gagal. Coba lagi dalam $min menit."];
    }

    if (!password_verify($password, $u['password_hash'])) {
        $fails = $u['failed_logins'] + 1;
        if ($fails >= LOGIN_MAX_FAILS) {
            db()->prepare('UPDATE users SET failed_logins = 0, locked_until = DATE_ADD(NOW(), INTERVAL ? MINUTE) WHERE id = ?')
                ->execute([LOGIN_LOCK_MINUTES, $u['id']]);
            return ['ok' => false, 'error' => 'Terlalu banyak percobaan gagal. Coba lagi dalam ' . LOGIN_LOCK_MINUTES . ' menit.'];
        }
        db()->prepare('UPDATE users SET failed_logins = ? WHERE id = ?')->execute([$fails, $u['id']]);
        return ['ok' => false, 'error' => 'Email atau password salah.'];
    }

    $hash = password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)
        ? password_hash($password, PASSWORD_DEFAULT)
        : $u['password_hash'];
    db()->prepare('UPDATE users SET failed_logins = 0, locked_until = NULL, last_login_at = NOW(), password_hash = ? WHERE id = ?')
        ->execute([$hash, $u['id']]);

    return ['ok' => true, 'id' => (int)$u['id']];
}

/* ---------- Validasi ---------- */
function validate_name(string $name): ?string
{
    $len = mb_strlen($name);
    if ($len < 2 || $len > 60) {
        return 'Nama harus 2–60 karakter.';
    }
    return null;
}

function validate_password(string $pw): ?string
{
    if (strlen($pw) < 8) {
        return 'Password minimal 8 karakter.';
    }
    if (strlen($pw) > 72) {
        return 'Password maksimal 72 karakter.';
    }
    return null;
}
