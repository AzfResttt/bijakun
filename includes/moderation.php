<?php
/**
 * Bijakun - moderasi komunitas & chat
 *  - Pengguna bisa melaporkan postingan, balasan, atau pesan chat (sekali per konten)
 *  - REPORT_HIDE_AT pelapor berbeda -> konten otomatis disembunyikan sampai admin memeriksa
 *  - Admin: hapus konten, tampilkan lagi, abaikan laporan, blokir/buka blokir pengguna
 */
require_once __DIR__ . '/db.php';

const REPORT_HIDE_AT = 3;
const REPORT_REASONS = ['Spam', 'Kasar / SARA', 'Konten tidak pantas', 'Penipuan', 'Lainnya'];

/** Nama tabel per jenis konten (whitelist, aman dipakai di SQL). */
function content_table(string $type): ?string
{
    return ['post' => 'posts', 'reply' => 'post_replies', 'chat' => 'chat_messages', 'live' => 'live_comments'][$type] ?? null;
}

/** Ambil konten: ['id','user_id','body','hidden','author','image'] atau null. */
function find_content(string $type, int $id): ?array
{
    $t = content_table($type);
    if (!$t) {
        return null;
    }
    $img = in_array($t, ['posts', 'chat_messages'], true) ? 'c.image' : 'NULL'; // hanya postingan & chat yang bisa bergambar
    $st = db()->prepare("SELECT c.id, c.user_id, c.body, c.hidden, $img AS image, u.name AS author FROM $t c JOIN users u ON u.id = c.user_id WHERE c.id = ?");
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Laporkan konten. Mengembalikan pesan untuk pengguna; melempar InvalidArgumentException kalau tidak valid. */
function report_content(array $reporter, string $type, int $id, string $reason): string
{
    $c = find_content($type, $id);
    if (!$c) {
        throw new InvalidArgumentException('Konten tidak ditemukan.');
    }
    if ((int)$c['user_id'] === (int)$reporter['id']) {
        throw new InvalidArgumentException('Kamu tidak bisa melaporkan kontenmu sendiri.');
    }
    if (!in_array($reason, REPORT_REASONS, true)) {
        $reason = 'Lainnya';
    }
    $ins = db()->prepare('INSERT IGNORE INTO reports (reporter_id, target_type, target_id, reason) VALUES (?, ?, ?, ?)');
    $ins->execute([$reporter['id'], $type, $id, $reason]);
    if ($ins->rowCount() === 0) {
        return 'Kamu sudah melaporkan konten ini. Terima kasih!';
    }

    $st = db()->prepare("SELECT COUNT(*) FROM reports WHERE target_type = ? AND target_id = ? AND status = 'open'");
    $st->execute([$type, $id]);
    $count = (int)$st->fetchColumn();

    if ($count === 1 || $count === REPORT_HIDE_AT) {
        // Beri tahu admin pada laporan pertama dan saat konten otomatis disembunyikan
        $label = ['post' => 'postingan', 'reply' => 'balasan', 'chat' => 'pesan chat', 'live' => 'komentar live'][$type];
        $msg = $count === 1
            ? "Laporan baru: $label dari {$c['author']} ($reason)."
            : ucfirst($label) . " dari {$c['author']} disembunyikan otomatis setelah $count laporan.";
        foreach (db()->query("SELECT id FROM users WHERE role = 'admin'")->fetchAll(PDO::FETCH_COLUMN) as $adminId) {
            notify((int)$adminId, $msg, 'moderasi.php');
        }
    }
    if ($count >= REPORT_HIDE_AT) {
        db()->prepare('UPDATE ' . content_table($type) . ' SET hidden = 1 WHERE id = ?')->execute([$id]);
    }
    return 'Laporan terkirim. Admin akan memeriksanya.';
}

/** Hapus konten beserta laporannya. */
function delete_content(string $type, int $id): bool
{
    $t = content_table($type);
    $c = find_content($type, $id);
    $st = db()->prepare("DELETE FROM $t WHERE id = ?");
    $st->execute([$id]);
    db()->prepare('DELETE FROM reports WHERE target_type = ? AND target_id = ?')->execute([$type, $id]);
    if ($c && $c['image']) {
        image_delete($c['image']);
    }
    if ($type === 'post') {
        // Laporan untuk balasan yang ikut terhapus (cascade) juga dibersihkan
        db()->exec("DELETE r FROM reports r LEFT JOIN post_replies p ON p.id = r.target_id WHERE r.target_type = 'reply' AND p.id IS NULL");
    }
    return $st->rowCount() > 0;
}

/** Pengguna boleh menghapus kontennya sendiri; admin boleh menghapus semuanya. */
function can_delete(array $user, string $type, int $id): bool
{
    $c = find_content($type, $id);
    return $c && ($user['admin'] || (int)$c['user_id'] === (int)$user['id']);
}
