<?php
/**
 * Bijakun - API pesan di satu ruang chat (grup umum, grup, atau chat pribadi)
 * Semua aksi butuh {conv}; pengguna harus anggota ruang itu.
 * action:
 *   list   {conv, after, from}  pesan dengan id > after (after = 0: 100 pesan terakhir). Dipanggil berkala (polling).
 *                               'alive' = id pesan yang masih tampil sejak id 'from', supaya pesan yang
 *                               dihapus/disembunyikan ikut hilang dari layar orang lain.
 *                               Pesan yang diambil otomatis ditandai sudah dibaca.
 *   upload_image (raw, octet-stream, ?conv=)  simpan 1 gambar -> {image}
 *   send   {conv, text, image?}
 *   delete {id}           pesan sendiri (admin: semua)
 *   report {id, reason}
 */
require_once __DIR__ . '/../includes/api.php';
require_once __DIR__ . '/../includes/moderation.php';

$uid     = (int)$user['id'];
$isAdmin = $user['admin'];
$visible = $isAdmin ? '' : ' AND m.hidden = 0';

/** Ruang chat dari input; berhenti dengan 404 kalau bukan anggota. */
function need_conv(array $in, int $uid): array
{
    $c = conv_access((int)($in['conv'] ?? PUBLIC_CONV), $uid);
    if (!$c) {
        respond(false, 'Chat tidak ditemukan atau kamu bukan anggotanya.', [], 404);
    }
    return $c;
}

switch ($action) {
    case 'list':
        $conv  = need_conv($in, $uid);
        $after = max(0, (int)($in['after'] ?? 0));
        $st = db()->prepare("SELECT m.id, m.body, m.image, m.is_system, m.hidden, UNIX_TIMESTAMP(m.created_at) AS ts, u.id AS uid, u.name, u.username
                             FROM chat_messages m JOIN users u ON u.id = m.user_id
                             WHERE m.conv_id = ? AND m.id > ? $visible ORDER BY m.id DESC LIMIT 100");
        $st->execute([$conv['id'], $after]);
        $msgs = array_reverse(array_map(fn($r) => [
            'id'     => (int)$r['id'],
            'who'    => $r['name'],
            'user'   => $r['username'],
            'me'     => (int)$r['uid'] === $uid,
            't'      => $r['body'],
            'img'    => $r['image'] ? 'media.php?ci=' . (int)$r['id'] : null,
            'ts'     => (int)$r['ts'] * 1000,
            'hidden' => (bool)$r['hidden'],
            'sys'    => (bool)$r['is_system'],
        ], $st->fetchAll()));
        $alive = null;
        if (($from = (int)($in['from'] ?? 0)) > 0) {
            $a = db()->prepare("SELECT m.id FROM chat_messages m WHERE m.conv_id = ? AND m.id >= ? $visible");
            $a->execute([$conv['id'], $from]);
            $alive = array_map('intval', $a->fetchAll(PDO::FETCH_COLUMN));
        }
        if ($msgs) {
            mark_read($conv['id'], $uid, end($msgs)['id']);
        }
        respond(true, '', ['messages' => $msgs, 'alive' => $alive, 'admin' => $isAdmin, 'reasons' => REPORT_REASONS]);

    case 'upload_image':
        if ($ban = ban_message($user)) {
            respond(false, $ban, [], 403);
        }
        need_conv($in, $uid);
        $r = image_save_upload();
        if (!$r['ok']) {
            respond(false, $r['error'], [], 422);
        }
        respond(true, '', ['image' => $r['name']]);

    case 'send':
        if ($ban = ban_message($user)) {
            respond(false, $ban, [], 403);
        }
        $conv = need_conv($in, $uid);
        $text = mb_substr(trim((string)($in['text'] ?? '')), 0, 300);
        $hasImage = !empty($in['image']);
        if ($text === '' && !$hasImage) {
            respond(false, 'Pesan masih kosong.', [], 422);
        }
        $st = db()->prepare('SELECT COUNT(*) FROM chat_messages WHERE user_id = ? AND created_at > NOW() - INTERVAL 10 SECOND');
        $st->execute([$uid]);
        if ((int)$st->fetchColumn() >= 5) {
            respond(false, 'Terlalu cepat. Tunggu beberapa detik.', [], 429);
        }
        $image = $hasImage ? image_claim((string)$in['image']) : null;
        if ($hasImage && !$image) {
            respond(false, 'Gambar tidak ditemukan. Pilih ulang gambarnya.', [], 422);
        }
        db()->prepare('INSERT INTO chat_messages (conv_id, user_id, body, image) VALUES (?, ?, ?, ?)')
            ->execute([$conv['id'], $uid, $text, $image]);
        $id = (int)db()->lastInsertId();
        db()->prepare('UPDATE conversations SET last_msg_id = ? WHERE id = ?')->execute([$id, $conv['id']]);
        mark_read($conv['id'], $uid, $id);
        respond(true, '', ['id' => $id]);

    case 'delete':
        $id = (int)($in['id'] ?? 0);
        if (!can_delete($user, 'chat', $id)) {
            respond(false, 'Pesan tidak ditemukan.', [], 404);
        }
        delete_content('chat', $id);
        respond(true, 'Pesan dihapus.');

    case 'report':
        $id = (int)($in['id'] ?? 0);
        $st = db()->prepare('SELECT conv_id FROM chat_messages WHERE id = ?');
        $st->execute([$id]);
        $cid = $st->fetchColumn();
        if ($cid === false || !conv_access((int)$cid, $uid)) {
            respond(false, 'Pesan tidak ditemukan.', [], 404);
        }
        try {
            respond(true, report_content($user, 'chat', $id, (string)($in['reason'] ?? '')));
        } catch (InvalidArgumentException $ex) {
            respond(false, $ex->getMessage(), [], 422);
        }

    default:
        respond(false, 'Aksi tidak dikenal.', [], 400);
}
