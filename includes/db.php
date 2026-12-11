<?php
/**
 * Bijakun - koneksi database (PDO)
 * Pakai: $stmt = db()->prepare('SELECT ... WHERE id = ?'); $stmt->execute([$id]);
 * Selalu pakai prepared statement, jangan menyambung input pengguna ke SQL.
 */
require_once __DIR__ . '/config.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo) {
        return $pdo;
    }
    try {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
    } catch (PDOException $e) {
        error_log('Bijakun DB: ' . $e->getMessage());
        http_response_code(503);
        if (defined('BJ_API')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => 'Database tidak bisa dihubungi.']);
        } else {
            echo '<!DOCTYPE html><meta charset="utf-8"><title>Database belum siap</title>'
               . '<div style="font-family:sans-serif;max-width:560px;margin:60px auto;line-height:1.5">'
               . '<h1>Database belum siap</h1>'
               . '<p>Pastikan <b>MySQL</b> sudah di-Start di XAMPP Control Panel, lalu import '
               . '<code>database/bijakun.sql</code> lewat phpMyAdmin.</p>'
               . '<p>Kalau user/password MySQL berbeda, ubah <code>includes/config.php</code>.</p></div>';
        }
        exit;
    }
    return $pdo;
}
