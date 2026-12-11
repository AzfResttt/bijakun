<?php
/**
 * Bijakun - API moderasi (khusus admin)
 * action:
 *   delete   {type, id}                 hapus konten + laporannya
 *   unhide   {type, id}                 tampilkan lagi + tutup laporannya
 *   dismiss  {type, id}                 abaikan laporan (konten tetap seperti sekarang)
 *   ban      {user_id, days}            days: 1 | 7 | 0 (permanen)
 *   unban    {user_id}
 */
require_once __DIR__ . '/../includes/api.php';
require_once __DIR__ . '/../includes/moderation.php';

if (!$user['admin']) {
    respond(false, 'Khusus admin.', [], 403);
}

$type = (string)($in['type'] ?? '');
$id   = (int)($in['id'] ?? 0);

switch ($action) {
    case 'delete':
        if (!content_table($type) || !find_content($type, $id)) {
            respond(false, 'Konten tidak ditemukan (mungkin sudah dihapus).', [], 404);
        }
        delete_content($type, $id);
        respond(true, 'Konten dihapus.');

    case 'unhide':
    case 'dismiss':
        $t = content_table($type);
        if (!$t) {
            respond(false, 'Jenis konten tidak valid.', [], 422);
        }
        if ($action === 'unhide') {
            db()->prepare("UPDATE $t SET hidden = 0 WHERE id = ?")->execute([$id]);
        }
        db()->prepare("UPDATE reports SET status = 'resolved' WHERE target_type = ? AND target_id = ?")->execute([$type, $id]);
        respond(true, $action === 'unhide' ? 'Konten ditampilkan lagi.' : 'Laporan diabaikan.');

    case 'ban':
        $target = (int)($in['user_id'] ?? 0);
        $days   = (int)($in['days'] ?? 0);
        if ($target === (int)$user['id']) {
            respond(false, 'Kamu tidak bisa memblokir dirimu sendiri.', [], 422);
        }
        if (!in_array($days, [0, 1, 7], true)) {
            respond(false, 'Durasi blokir tidak valid.', [], 422);
        }
        $st = db()->prepare("UPDATE users SET banned_until = IF(? = 0, '2099-12-31 23:59:59', NOW() + INTERVAL ? DAY) WHERE id = ? AND role <> 'admin'");
        $st->execute([$days, $days, $target]);
        if (!$st->rowCount()) {
            respond(false, 'Pengguna tidak ditemukan atau admin.', [], 404);
        }
        notify($target, $days === 0
            ? 'Akunmu diblokir dari komunitas dan chat karena melanggar aturan.'
            : "Akunmu diblokir dari komunitas dan chat selama $days hari karena melanggar aturan.");
        respond(true, 'Pengguna diblokir.');

    case 'unban':
        db()->prepare('UPDATE users SET banned_until = NULL WHERE id = ?')->execute([(int)($in['user_id'] ?? 0)]);
        notify((int)($in['user_id'] ?? 0), 'Blokir akunmu di komunitas dan chat sudah dibuka.');
        respond(true, 'Blokir dibuka.');

    default:
        respond(false, 'Aksi tidak dikenal.', [], 400);
}
