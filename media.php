<?php
/**
 * Bijakun - kirim file video materi / gambar komunitas (?pi=<id post>, ?ci=<id pesan chat>) (media.php?m=<id materi>) atau PDF-nya (media.php?m=<id>&f=pdf)
 * Video & PDF hanya dikirim ke pengguna yang login, terverifikasi, dan paketnya boleh membuka materi itu.
 * Admin boleh memutar video materi yang masih draft (untuk pratinjau).
 *
 * Di server (nginx), file dikirim lewat X-Accel-Redirect supaya efisien & mendukung Range.
 * Di lokal (php -S / XAMPP), PHP sendiri yang mengirim dengan dukungan Range (untuk seek).
 */
require_once __DIR__ . '/includes/data.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/learning.php';

function fail(int $code): void
{
    http_response_code($code);
    exit;
}

$user = current_user();
if (!$user || !$user['verified']) {
    fail(401);
}
// Gambar postingan (?pi=<id post>) atau pesan chat (?ci=<id pesan>)
if (isset($_GET['pi']) || isset($_GET['ci'])) {
    if (isset($_GET['pi'])) {
        $st = db()->prepare('SELECT image, hidden FROM posts WHERE id = ?');
        $st->execute([(int)$_GET['pi']]);
        $row = $st->fetch();
        $ok = $row && $row['image'] && (!$row['hidden'] || $user['admin']);
    } else {
        $st = db()->prepare('SELECT image, hidden, user_id, conv_id FROM chat_messages WHERE id = ?');
        $st->execute([(int)$_GET['ci']]);
        $row = $st->fetch();
        $ok = $row && $row['image'] && (!$row['hidden'] || $user['admin'])
            && ($user['admin'] || conv_access((int)$row['conv_id'], (int)$user['id']));
    }
    if (!$ok) {
        fail(404);
    }
    $name = basename($row['image']);
    if (!is_file(image_dir() . '/' . $name)) {
        fail(404);
    }
    session_write_close();
    $ext = pathinfo($name, PATHINFO_EXTENSION);
    header('Content-Type: ' . (['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$ext] ?? 'application/octet-stream'));
    header('Cache-Control: private, max-age=86400');
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: inline');
    if (VIDEO_XACCEL !== '') {
        header('X-Accel-Redirect: ' . rtrim(VIDEO_XACCEL, '/') . '/img/' . rawurlencode($name));
        exit;
    }
    header('Content-Length: ' . filesize(image_dir() . '/' . $name));
    readfile(image_dir() . '/' . $name);
    exit;
}

if (isset($_GET['live'])) {
    // Video / PDF Live Teaching yang di-upload admin (media.php?live=YYYY-MM-DD[&f=pdf]): khusus Premium Expert
    $live = live_from_date((string)$_GET['live']);
    if (!$live) {
        fail(404);
    }
    $isPdf = ($_GET['f'] ?? '') === 'pdf';
    $st = db()->prepare('SELECT video_file, pdf_file FROM live_sessions WHERE live_date = ?');
    $st->execute([$live['date']]);
    $r = $st->fetch() ?: [];
    $file = ($isPdf ? $r['pdf_file'] ?? null : $r['video_file'] ?? null) ?: null;
    $row = ['name' => 'Live-' . $live['topic']]; // nama file PDF saat disimpan
    if (!$file) {
        fail(404);
    }
    if (!$user['admin'] && !access((int)$user['id'])['live']) {
        fail(403);
    }
} else {
    $mid = (int)($_GET['m'] ?? 0);
    $isPdf = ($_GET['f'] ?? '') === 'pdf';
    $st = db()->prepare('SELECT name, video_file, pdf_file, published FROM materi WHERE id = ?');
    $st->execute([$mid]);
    $row = $st->fetch();
    $file = $row ? ($isPdf ? $row['pdf_file'] : $row['video_file']) : null;
    if (!$file) {
        fail(404);
    }
    $allowed = $user['admin'] || ($row['published'] && can_watch(access((int)$user['id']), $mid));
    if (!$allowed) {
        fail(403);
    }
}

$name = basename($file); // cegah path traversal
$path = rtrim(VIDEO_DIR, '/\\') . '/' . $name;
if (!is_file($path)) {
    fail(404);
}
session_write_close(); // jangan kunci session selama video dikirim
$type = $isPdf ? 'application/pdf' : (str_ends_with($name, '.webm') ? 'video/webm' : 'video/mp4');

header('Content-Type: ' . $type);
header('Cache-Control: private, max-age=3600');
header('X-Content-Type-Options: nosniff');
if ($isPdf) {
    // Nama file yang rapi saat PDF disimpan dari browser
    $nice = trim(preg_replace('/[^A-Za-z0-9]+/', '-', $row['name']), '-') ?: 'materi';
    header('Content-Disposition: inline; filename="Bijakun-' . $nice . '.pdf"');
} else {
    header('Content-Disposition: inline');
}

if (VIDEO_XACCEL !== '') {
    header('X-Accel-Redirect: ' . rtrim(VIDEO_XACCEL, '/') . '/' . rawurlencode($name));
    exit;
}

// Kirim sendiri dengan dukungan Range (bytes=start-end)
$size = filesize($path);
$start = 0;
$end = $size - 1;
header('Accept-Ranges: bytes');
if (preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'] ?? '', $m)) {
    if ($m[1] === '' && $m[2] !== '') {          // bytes=-500 (500 byte terakhir)
        $start = max(0, $size - (int)$m[2]);
    } else {
        $start = (int)$m[1];
        if ($m[2] !== '') {
            $end = min((int)$m[2], $size - 1);
        }
    }
    if ($start > $end || $start >= $size) {
        header("Content-Range: bytes */$size");
        fail(416);
    }
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$size");
}
header('Content-Length: ' . ($end - $start + 1));

$fp = fopen($path, 'rb');
fseek($fp, $start);
$left = $end - $start + 1;
while ($left > 0 && !feof($fp) && !connection_aborted()) {
    $chunk = fread($fp, min(1 << 16, $left));
    echo $chunk;
    flush();
    $left -= strlen($chunk);
}
fclose($fp);
