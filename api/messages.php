<?php
/**
 * Bijakun - API tab Messages: daftar chat, chat pribadi, dan grup
 * action:
 *   list          {}                          daftar ruang chat + total belum dibaca
 *   find_users    {q}                         cari pengguna lewat nama / @username (maks 8)
 *   open_dm       {username}                  buka (atau buat) chat pribadi -> {conv}
 *   create_group  {name, members: [username]} buat grup baru -> {conv}
 *   members       {conv}                      anggota grup
 *   add_member    {conv, username}            tambah anggota (semua anggota boleh menambah)
 *   rename        {conv, name}                ganti nama grup (khusus pembuat grup)
 *   leave         {conv}                      keluar dari grup
 */
require_once __DIR__ . '/../includes/api.php';

$uid = (int)$user['id'];

if (in_array($action, ['open_dm', 'create_group', 'add_member'], true) && ($ban = ban_message($user))) {
    respond(false, $ban, [], 403);
}

function group_name(array $in): string
{
    $name = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($in['name'] ?? ''))), 0, 40);
    if (mb_strlen($name) < 2) {
        respond(false, 'Nama grup minimal 2 karakter.', ['field' => 'name'], 422);
    }
    return $name;
}

/** Grup buatan pengguna yang $uid jadi anggotanya; berhenti kalau tidak. */
function need_group(array $in, int $uid): array
{
    $c = conv_access((int)($in['conv'] ?? 0), $uid);
    if (!$c) {
        respond(false, 'Grup tidak ditemukan.', [], 404);
    }
    if ($c['type'] !== 'group') {
        respond(false, $c['type'] === 'public' ? 'Grup umum berisi semua pengguna.' : 'Ini chat pribadi, bukan grup.', [], 422);
    }
    return $c;
}

function member_count(int $convId): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM conversation_members WHERE conv_id = ?');
    $st->execute([$convId]);
    return (int)$st->fetchColumn();
}

/** Pesan sistem kecil di grup, mis. "Budi menambahkan Sari". Disimpan sebagai pesan biasa dari pelakunya. */
function system_line(int $convId, int $uid, string $text): void
{
    db()->prepare('INSERT INTO chat_messages (conv_id, user_id, body, is_system) VALUES (?, ?, ?, 1)')->execute([$convId, $uid, $text]);
    $id = (int)db()->lastInsertId();
    db()->prepare('UPDATE conversations SET last_msg_id = ? WHERE id = ?')->execute([$id, $convId]);
    mark_read($convId, $uid, $id);
}

switch ($action) {
    case 'list':
        respond(true, '', ['convs' => conversations_for($uid), 'unread' => unread_total($uid)]);

    case 'find_users':
        $q = trim(ltrim(trim((string)($in['q'] ?? '')), '@'));
        if (mb_strlen($q) < 2) {
            respond(true, '', ['users' => []]);
        }
        $like = '%' . addcslashes(mb_substr($q, 0, 40), '%_\\') . '%';
        $st = db()->prepare('SELECT name, username FROM users
                             WHERE id <> ? AND email_verified_at IS NOT NULL AND username IS NOT NULL AND (username LIKE ? OR name LIKE ?)
                             ORDER BY (username = ?) DESC, name LIMIT 8');
        $st->execute([$uid, $like, $like, strtolower($q)]);
        respond(true, '', ['users' => $st->fetchAll()]);

    case 'open_dm':
        $peer = user_by_username((string)($in['username'] ?? ''));
        if (!$peer) {
            respond(false, 'Username tidak ditemukan.', ['field' => 'username'], 404);
        }
        if ((int)$peer['id'] === $uid) {
            respond(false, 'Itu username kamu sendiri.', ['field' => 'username'], 422);
        }
        $key = min($uid, (int)$peer['id']) . ':' . max($uid, (int)$peer['id']);
        $st = db()->prepare('SELECT id FROM conversations WHERE dm_key = ?');
        $st->execute([$key]);
        $cid = (int)$st->fetchColumn();
        if (!$cid) {
            try {
                db()->prepare("INSERT INTO conversations (type, dm_key) VALUES ('dm', ?)")->execute([$key]);
                $cid = (int)db()->lastInsertId();
            } catch (PDOException $ex) { // dibuat bersamaan oleh orang satunya
                $st->execute([$key]);
                $cid = (int)$st->fetchColumn();
            }
        }
        // Dua-duanya selalu jadi anggota (mis. setelah salah satu akun pernah dihapus lalu dibuat lagi)
        $ins = db()->prepare('INSERT IGNORE INTO conversation_members (conv_id, user_id) VALUES (?, ?)');
        $ins->execute([$cid, $uid]);
        $ins->execute([$cid, (int)$peer['id']]);
        respond(true, '', ['conv' => $cid]);

    case 'create_group':
        $name = group_name($in);
        $st = db()->prepare("SELECT COUNT(*) FROM conversations WHERE owner_id = ? AND created_at > NOW() - INTERVAL 1 HOUR");
        $st->execute([$uid]);
        if ((int)$st->fetchColumn() >= 5) {
            respond(false, 'Kamu sudah membuat banyak grup. Coba lagi nanti.', [], 429);
        }
        $members = [];
        foreach (array_slice((array)($in['members'] ?? []), 0, GROUP_MAX_MEMBERS - 1) as $u) {
            $p = user_by_username((string)$u);
            if (!$p) {
                respond(false, 'Username @' . ltrim((string)$u, '@') . ' tidak ditemukan.', [], 404);
            }
            if ((int)$p['id'] !== $uid) {
                $members[(int)$p['id']] = $p['name'];
            }
        }
        db()->prepare("INSERT INTO conversations (type, name, owner_id) VALUES ('group', ?, ?)")->execute([$name, $uid]);
        $cid = (int)db()->lastInsertId();
        $ins = db()->prepare('INSERT IGNORE INTO conversation_members (conv_id, user_id) VALUES (?, ?)');
        $ins->execute([$cid, $uid]);
        foreach (array_keys($members) as $mid) {
            $ins->execute([$cid, $mid]);
            notify($mid, $user['name'] . ' menambahkanmu ke grup "' . $name . '".', 'chat.php?c=' . $cid);
        }
        system_line($cid, $uid, 'membuat grup "' . $name . '"');
        respond(true, 'Grup dibuat.', ['conv' => $cid]);

    case 'members':
        $c = conv_access((int)($in['conv'] ?? 0), $uid);
        if (!$c) {
            respond(false, 'Chat tidak ditemukan.', [], 404);
        }
        if ($c['type'] === 'public') {
            respond(true, '', ['members' => [], 'public' => true, 'count' => (int)db()->query('SELECT COUNT(*) FROM users WHERE email_verified_at IS NOT NULL')->fetchColumn()]);
        }
        $st = db()->prepare('SELECT u.name, u.username, u.id = ? AS me, u.id = c.owner_id AS owner
                             FROM conversation_members m JOIN users u ON u.id = m.user_id JOIN conversations c ON c.id = m.conv_id
                             WHERE m.conv_id = ? ORDER BY owner DESC, u.name');
        $st->execute([$uid, $c['id']]);
        $list = array_map(fn($r) => ['name' => $r['name'], 'username' => $r['username'], 'me' => (bool)$r['me'], 'owner' => (bool)$r['owner']], $st->fetchAll());
        respond(true, '', ['members' => $list, 'owner' => (int)$c['owner_id'] === $uid, 'type' => $c['type']]);

    case 'add_member':
        $c = need_group($in, $uid);
        $p = user_by_username((string)($in['username'] ?? ''));
        if (!$p) {
            respond(false, 'Username tidak ditemukan.', ['field' => 'username'], 404);
        }
        if (member_count($c['id']) >= GROUP_MAX_MEMBERS) {
            respond(false, 'Grup sudah penuh (maks ' . GROUP_MAX_MEMBERS . ' anggota).', [], 422);
        }
        $ins = db()->prepare('INSERT IGNORE INTO conversation_members (conv_id, user_id, last_read_id) VALUES (?, ?, ?)');
        $ins->execute([$c['id'], (int)$p['id'], (int)$c['last_msg_id']]);
        if ($ins->rowCount() === 0) {
            respond(false, $p['name'] . ' sudah ada di grup ini.', [], 409);
        }
        notify((int)$p['id'], $user['name'] . ' menambahkanmu ke grup "' . $c['name'] . '".', 'chat.php?c=' . $c['id']);
        system_line($c['id'], $uid, 'menambahkan ' . $p['name'] . ' ke grup');
        respond(true, $p['name'] . ' ditambahkan ke grup.');

    case 'rename':
        $c = need_group($in, $uid);
        if ((int)$c['owner_id'] !== $uid) {
            respond(false, 'Hanya pembuat grup yang bisa mengganti nama.', [], 403);
        }
        $name = group_name($in);
        db()->prepare('UPDATE conversations SET name = ? WHERE id = ?')->execute([$name, $c['id']]);
        system_line($c['id'], $uid, 'mengganti nama grup jadi "' . $name . '"');
        respond(true, 'Nama grup diganti.', ['name' => $name]);

    case 'leave':
        $c = need_group($in, $uid);
        system_line($c['id'], $uid, 'keluar dari grup');
        db()->prepare('DELETE FROM conversation_members WHERE conv_id = ? AND user_id = ?')->execute([$c['id'], $uid]);
        if (member_count($c['id']) === 0) {
            // Grup kosong dihapus beserta pesan & gambarnya
            $imgs = db()->prepare('SELECT image FROM chat_messages WHERE conv_id = ? AND image IS NOT NULL');
            $imgs->execute([$c['id']]);
            foreach ($imgs->fetchAll(PDO::FETCH_COLUMN) as $img) {
                image_delete($img);
            }
            db()->prepare("DELETE FROM reports WHERE target_type = 'chat' AND target_id IN (SELECT id FROM chat_messages WHERE conv_id = ?)")->execute([$c['id']]);
            db()->prepare('DELETE FROM conversations WHERE id = ?')->execute([$c['id']]);
        } elseif ((int)$c['owner_id'] === $uid) {
            // Pembuat keluar: anggota paling lama jadi pengelola baru
            db()->prepare('UPDATE conversations SET owner_id = (SELECT user_id FROM conversation_members WHERE conv_id = ? ORDER BY joined_at, user_id LIMIT 1) WHERE id = ?')
                ->execute([$c['id'], $c['id']]);
        }
        respond(true, 'Kamu keluar dari grup.');

    default:
        respond(false, 'Aksi tidak dikenal.', [], 400);
}
