<?php
/**
 * Bijakun - bootstrap untuk semua file di api/
 * Setelah file ini di-require, tersedia:
 *   $user   : pengguna yang login (array)
 *   $in     : body JSON (array)
 *   $action : $in['action']
 *   respond($ok, $message, $extra = [], $httpCode = 200)
 */
define('BJ_API', true);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/learning.php';

header('Content-Type: application/json; charset=utf-8');

function respond(bool $ok, string $message = '', array $extra = [], int $code = 200): void
{
    http_response_code($code);
    echo json_encode(['ok' => $ok, 'message' => $message] + $extra, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(false, 'Metode tidak diizinkan.', [], 405);
}
$user = current_user();
if (!$user) {
    respond(false, 'Sesi berakhir. Silakan masuk lagi.', [], 401);
}
if (!$user['verified']) {
    respond(false, 'Verifikasi email dulu sebelum memakai fitur ini.', [], 403);
}
if (!csrf_valid($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    respond(false, 'Token keamanan tidak valid. Muat ulang halaman.', [], 403);
}

// Body biasa = JSON. Body mentah (application/octet-stream, mis. potongan video) membawa
// parameter lewat query string dan isinya dibaca sendiri oleh endpoint dari php://input.
if (str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/octet-stream')) {
    $in = $_GET;
} else {
    $in = json_decode(file_get_contents('php://input'), true);
    if (!is_array($in)) {
        respond(false, 'Data tidak valid.', [], 400);
    }
}
$action = (string)($in['action'] ?? '');
