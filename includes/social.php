<?php
/**
 * Bijakun - komunitas v2: @username, ruang chat (grup umum, grup, chat pribadi), dan gambar.
 *
 *   username_error($u)          pesan kesalahan atau null
 *   assign_username($id, $name) buat @username unik dari nama lalu simpan
 *   conv_access($convId, $uid)  data ruang chat kalau pengguna anggotanya, atau null
 *   conversations_for($uid)     daftar ruang chat untuk tab Messages (+ jumlah belum dibaca)
 *   unread_total($uid)          total pesan belum dibaca (badge tab Messages)
 *   image_save_upload()         simpan gambar dari body request (octet-stream) -> nama file
 *   image_claim($name)          pakai gambar yang barusan di-upload pengguna ini
 */
require_once __DIR__ . '/db.php';

const PUBLIC_CONV = 1;          // grup umum "Grup Belajar Akuntansi", semua pengguna otomatis anggota
const GROUP_MAX_MEMBERS = 50;
const IMAGE_MAX_BYTES = 3 * 1024 * 1024; // gambar sudah dikecilkan di browser; batas ini hanya pengaman

/** Aturan @username: 3-20 karakter, huruf kecil, angka, titik, atau garis bawah. */
function username_error(string $u): ?string
{
    if (!preg_match('/^[a-z0-9._]{3,20}$/', $u)) {
        return 'Username 3–20 karakter: huruf kecil, angka, titik, atau garis bawah.';
    }
    if (preg_match('/^[._]|[._]$|\.\./', $u)) {
        return 'Username tidak boleh diawali/diakhiri titik atau garis bawah.';
    }
    if (in_array($u, ['admin', 'bijakun', 'all', 'semua', 'moderator', 'support'], true)) {
        return 'Username ini tidak bisa dipakai.';
    }
    return null;
}

function username_taken(string $u, int $exceptId = 0): bool
{
    $st = db()->prepare('SELECT 1 FROM users WHERE username = ? AND id <> ?');
    $st->execute([$u, $exceptId]);
    return (bool)$st->fetchColumn();
}

/** Buat @username dari nama (mis. "Budi Santoso" -> budisantoso, budisantoso2, ...) lalu simpan. */
function assign_username(int $id, string $name): string
{
    $base = strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: '');
    $base = substr(preg_replace('/[^a-z0-9]+/', '', $base), 0, 16);
    if (strlen($base) < 3 || username_error($base)) {
        $base = 'pejuang' . substr($base, 0, 9);
    }
    for ($n = 1; $n < 1000; $n++) {
        $u = $n === 1 ? $base : $base . $n;
        if (username_taken($u)) {
            continue;
        }
        try {
            db()->prepare('UPDATE users SET username = ? WHERE id = ? AND username IS NULL')->execute([$u, $id]);
        } catch (PDOException $ex) {
            continue; // diambil pengguna lain di saat yang sama
        }
        $st = db()->prepare('SELECT username FROM users WHERE id = ?');
        $st->execute([$id]);
        return (string)$st->fetchColumn();
    }
    throw new RuntimeException('Tidak bisa membuat username.');
}

/** Cari pengguna dari @username (boleh dengan atau tanpa @). */
function user_by_username(string $u): ?array
{
    $st = db()->prepare('SELECT id, name, username FROM users WHERE username = ? AND email_verified_at IS NOT NULL');
    $st->execute([strtolower(ltrim(trim($u), '@'))]);
    return $st->fetch() ?: null;
}

/** Semua pengguna otomatis anggota grup umum; mulai dari pesan terbaru supaya tidak ada ratusan "belum dibaca". */
function ensure_public_member(int $uid): void
{
    db()->prepare('INSERT IGNORE INTO conversation_members (conv_id, user_id, last_read_id)
                   SELECT id, ?, last_msg_id FROM conversations WHERE id = ?')->execute([$uid, PUBLIC_CONV]);
}

/** Data ruang chat (+ nama yang ditampilkan) kalau $uid anggotanya; null kalau tidak. */
function conv_access(int $convId, int $uid): ?array
{
    if ($convId === PUBLIC_CONV) {
        ensure_public_member($uid);
    }
    $st = db()->prepare('SELECT c.id, c.type, c.name, c.owner_id, c.last_msg_id, m.last_read_id
                         FROM conversations c JOIN conversation_members m ON m.conv_id = c.id AND m.user_id = ?
                         WHERE c.id = ?');
    $st->execute([$uid, $convId]);
    $c = $st->fetch();
    if (!$c) {
        return null;
    }
    $c['id'] = (int)$c['id'];
    $c['title'] = $c['name'];
    $c['peer'] = null;
    if ($c['type'] === 'dm') {
        $st = db()->prepare('SELECT u.id, u.name, u.username FROM conversation_members m JOIN users u ON u.id = m.user_id
                             WHERE m.conv_id = ? AND m.user_id <> ? LIMIT 1');
        $st->execute([$convId, $uid]);
        $peer = $st->fetch();
        $c['peer'] = $peer ?: null;
        $c['title'] = $peer ? $peer['name'] : 'Pengguna terhapus';
    }
    return $c;
}

/** Daftar ruang chat pengguna, terbaru di atas. */
function conversations_for(int $uid): array
{
    ensure_public_member($uid);
    $st = db()->prepare(
        "SELECT c.id, c.type, c.name, c.last_msg_id, m.last_read_id,
                lm.body AS last_body, lm.image AS last_image, lm.is_system AS last_sys, lm.user_id AS last_uid, UNIX_TIMESTAMP(lm.created_at) AS last_ts,
                lu.name AS last_name,
                (SELECT u.name FROM conversation_members o JOIN users u ON u.id = o.user_id
                  WHERE o.conv_id = c.id AND o.user_id <> ? LIMIT 1) AS peer_name,
                (SELECT COUNT(*) FROM chat_messages x
                  WHERE x.conv_id = c.id AND x.id > m.last_read_id AND x.user_id <> ? AND x.hidden = 0) AS unread
         FROM conversation_members m
         JOIN conversations c ON c.id = m.conv_id
         LEFT JOIN chat_messages lm ON lm.id = c.last_msg_id
         LEFT JOIN users lu ON lu.id = lm.user_id
         WHERE m.user_id = ?
         ORDER BY GREATEST(COALESCE(UNIX_TIMESTAMP(lm.created_at), 0), UNIX_TIMESTAMP(c.created_at)) DESC"
    );
    $st->execute([$uid, $uid, $uid]);
    $out = [];
    foreach ($st as $r) {
        $isDm = $r['type'] === 'dm';
        $preview = '';
        if ($r['last_uid'] !== null) {
            $text = $r['last_body'] !== '' ? $r['last_body'] : ($r['last_image'] ? '📷 Foto' : '');
            $who = (int)$r['last_uid'] === $uid ? 'Kamu' : $r['last_name'];
            $preview = $r['last_sys'] ? $who . ' ' . $text
                : ($isDm && (int)$r['last_uid'] !== $uid ? $text : $who . ': ' . $text);
        }
        $out[] = [
            'id'      => (int)$r['id'],
            'type'    => $r['type'],
            'title'   => $isDm ? ($r['peer_name'] ?? 'Pengguna terhapus') : $r['name'],
            'preview' => $preview,
            'ts'      => $r['last_ts'] ? (int)$r['last_ts'] * 1000 : null,
            'unread'  => (int)$r['unread'],
        ];
    }
    return $out;
}

function unread_total(int $uid): int
{
    ensure_public_member($uid);
    $st = db()->prepare('SELECT COUNT(*) FROM conversation_members m
                         JOIN chat_messages x ON x.conv_id = m.conv_id AND x.id > m.last_read_id AND x.user_id <> m.user_id AND x.hidden = 0
                         WHERE m.user_id = ?');
    $st->execute([$uid]);
    return (int)$st->fetchColumn();
}

/** Tandai pesan sampai $msgId sudah dibaca. */
function mark_read(int $convId, int $uid, int $msgId): void
{
    db()->prepare('UPDATE conversation_members SET last_read_id = GREATEST(last_read_id, ?) WHERE conv_id = ? AND user_id = ?')
        ->execute([$msgId, $convId, $uid]);
}

/* ---------------- Gambar (postingan & chat) ---------------- */

function image_dir(): string
{
    return rtrim(VIDEO_DIR, '/\\') . '/img';
}

/**
 * Simpan gambar dari body request mentah. Hanya JPEG/PNG/WebP yang benar-benar gambar.
 * File disimpan sebagai "pending-..." sampai dipakai di postingan/pesan (image_claim).
 */
function image_save_upload(): array
{
    $data = file_get_contents('php://input', false, null, 0, IMAGE_MAX_BYTES + 1);
    if ($data === false || $data === '') {
        return ['ok' => false, 'error' => 'Gambar kosong.'];
    }
    if (strlen($data) > IMAGE_MAX_BYTES) {
        return ['ok' => false, 'error' => 'Gambar terlalu besar (maks 3 MB).'];
    }
    $info = @getimagesizefromstring($data);
    $ext = $info ? ([IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2]] ?? null) : null;
    if (!$ext || $info[0] < 1 || $info[1] < 1 || $info[0] > 8000 || $info[1] > 8000) {
        return ['ok' => false, 'error' => 'File harus berupa gambar JPG, PNG, atau WebP.'];
    }
    $dir = image_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0750, true)) {
        return ['ok' => false, 'error' => 'Folder gambar di server belum siap.'];
    }
    // Bersihkan gambar yang di-upload tapi tidak jadi dipakai (> 1 hari)
    foreach (glob($dir . '/pending-*') ?: [] as $old) {
        if (filemtime($old) < time() - 86400) {
            @unlink($old);
        }
    }
    $name = bin2hex(random_bytes(12)) . '.' . $ext;
    if (file_put_contents("$dir/pending-$name", $data) !== strlen($data)) {
        return ['ok' => false, 'error' => 'Gagal menyimpan gambar.'];
    }
    @chmod("$dir/pending-$name", 0640);
    $_SESSION['img_pending'][$name] = time();
    return ['ok' => true, 'name' => $name, 'w' => $info[0], 'h' => $info[1]];
}

/** Pakai gambar yang di-upload pengguna ini di sesi yang sama. Mengembalikan nama file final atau null. */
function image_claim(?string $name): ?string
{
    if (!$name || !preg_match('/^[a-f0-9]{24}\.(jpg|png|webp)$/', $name) || empty($_SESSION['img_pending'][$name])) {
        return null;
    }
    unset($_SESSION['img_pending'][$name]);
    $dir = image_dir();
    return @rename("$dir/pending-$name", "$dir/$name") ? $name : null;
}

function image_delete(?string $name): void
{
    if ($name) {
        @unlink(image_dir() . '/' . basename($name));
    }
}
