<?php
/**
 * Bijakun - API komunitas
 * action:
 *   list    {q}                           semua postingan (Explore), terbaru di atas; q mencari isi/nama/@username
 *   upload_image (raw, octet-stream)      simpan 1 gambar -> {image}; dipakai di create
 *   create  {text, image?}
 *   delete  {post_id}                     hanya postingan sendiri
 *   like    {post_id}                     toggle
 *   reply   {post_id, text}
 *   follow  {user_id}                     toggle
 *   delete_reply {reply_id}               balasan sendiri (admin: semua)
 *   report  {type: 'post'|'reply', id, reason}
 * Konten yang disembunyikan (hidden) hanya terlihat oleh admin.
 */
require_once __DIR__ . '/../includes/api.php';
require_once __DIR__ . '/../includes/moderation.php';

$uid     = (int)$user['id'];
$isAdmin = $user['admin'];

// Pengguna yang diblokir tidak bisa menulis apa pun di komunitas
if (in_array($action, ['create', 'reply', 'upload_image'], true) && ($ban = ban_message($user))) {
    respond(false, $ban, [], 403);
}

/** Cegah spam: tolak kalau pengguna baru saja menulis di tabel ini. */
function too_fast(string $table, int $uid, int $seconds): bool
{
    $st = db()->prepare("SELECT 1 FROM $table WHERE user_id = ? AND created_at > NOW() - INTERVAL ? SECOND LIMIT 1");
    $st->execute([$uid, $seconds]);
    return (bool)$st->fetchColumn();
}

function post_owner(int $postId): ?int
{
    $st = db()->prepare('SELECT user_id FROM posts WHERE id = ?');
    $st->execute([$postId]);
    $v = $st->fetchColumn();
    return $v === false ? null : (int)$v;
}

function clean_text($v, int $max): string
{
    return mb_substr(trim(preg_replace('/\s+/u', ' ', (string)$v)), 0, $max);
}

switch ($action) {
    case 'list':
        $q    = clean_text($in['q'] ?? '', 60);
        $like = '%' . addcslashes(ltrim($q, '@'), '%_\\') . '%';

        $where = $isAdmin ? [] : ['p.hidden = 0'];
        $args  = [$uid, $uid];
        if ($q !== '') {
            $where[] = '(p.body LIKE ? OR u.name LIKE ? OR u.username LIKE ?)';
            array_push($args, $like, $like, $like);
        }
        $sql = 'SELECT p.id, p.body, p.image, p.hidden, UNIX_TIMESTAMP(p.created_at) AS ts, u.id AS uid, u.name, u.username,
                       (SELECT COUNT(*) FROM post_likes l WHERE l.post_id = p.id) AS likes,
                       EXISTS (SELECT 1 FROM post_likes l WHERE l.post_id = p.id AND l.user_id = ?) AS liked,
                       EXISTS (SELECT 1 FROM follows f WHERE f.follower_id = ? AND f.followee_id = u.id) AS following
                FROM posts p JOIN users u ON u.id = p.user_id'
             . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
             . ' ORDER BY p.id DESC LIMIT 50';
        $st = db()->prepare($sql);
        $st->execute($args);
        $posts = [];
        foreach ($st as $r) {
            $posts[(int)$r['id']] = [
                'id'        => (int)$r['id'],
                'uid'       => (int)$r['uid'],
                'name'      => $r['name'],
                'user'      => $r['username'],
                'text'      => $r['body'],
                'image'     => $r['image'] ? 'media.php?pi=' . (int)$r['id'] : null,
                'ts'        => (int)$r['ts'] * 1000,
                'likes'     => (int)$r['likes'],
                'liked'     => (bool)$r['liked'],
                'following' => (bool)$r['following'],
                'mine'      => (int)$r['uid'] === $uid,
                'hidden'    => (bool)$r['hidden'],
                'replies'   => [],
            ];
        }
        if ($posts) {
            $ids = implode(',', array_keys($posts)); // aman: semua int
            $rs = db()->query("SELECT r.id, r.post_id, r.body, r.hidden, r.user_id, u.name FROM post_replies r JOIN users u ON u.id = r.user_id
                               WHERE r.post_id IN ($ids)" . ($isAdmin ? '' : ' AND r.hidden = 0') . ' ORDER BY r.id');
            foreach ($rs as $r) {
                $posts[(int)$r['post_id']]['replies'][] = [
                    'id' => (int)$r['id'], 'n' => $r['name'], 't' => $r['body'],
                    'mine' => (int)$r['user_id'] === $uid, 'hidden' => (bool)$r['hidden'],
                ];
            }
        }
        respond(true, '', ['posts' => array_values($posts), 'admin' => $isAdmin, 'reasons' => REPORT_REASONS,
                           'unread' => unread_total($uid)]);

    case 'upload_image':
        $r = image_save_upload();
        if (!$r['ok']) {
            respond(false, $r['error'], [], 422);
        }
        respond(true, '', ['image' => $r['name']]);

    case 'create':
        $text = clean_text($in['text'] ?? '', 200);
        $hasImage = !empty($in['image']);
        if ($text === '' && !$hasImage) {
            respond(false, 'Tulis sesuatu dulu ya.', [], 422);
        }
        if (too_fast('posts', $uid, 10)) {
            respond(false, 'Tunggu sebentar sebelum memposting lagi.', [], 429);
        }
        $image = $hasImage ? image_claim((string)$in['image']) : null;
        if ($hasImage && !$image) {
            respond(false, 'Gambar tidak ditemukan. Pilih ulang gambarnya.', [], 422);
        }
        db()->prepare('INSERT INTO posts (user_id, body, image) VALUES (?, ?, ?)')->execute([$uid, $text, $image]);
        respond(true, 'Postingan terkirim.');

    case 'delete':
        $pid = (int)($in['post_id'] ?? 0);
        if (!can_delete($user, 'post', $pid)) {
            respond(false, 'Postingan tidak ditemukan.', [], 404);
        }
        delete_content('post', $pid);
        respond(true, 'Postingan dihapus.');

    case 'delete_reply':
        $rid = (int)($in['reply_id'] ?? 0);
        if (!can_delete($user, 'reply', $rid)) {
            respond(false, 'Balasan tidak ditemukan.', [], 404);
        }
        delete_content('reply', $rid);
        respond(true, 'Balasan dihapus.');

    case 'report':
        $type = ($in['type'] ?? '') === 'reply' ? 'reply' : 'post';
        try {
            respond(true, report_content($user, $type, (int)($in['id'] ?? 0), (string)($in['reason'] ?? '')));
        } catch (InvalidArgumentException $ex) {
            respond(false, $ex->getMessage(), [], 422);
        }

    case 'like':
        $pid = (int)($in['post_id'] ?? 0);
        if (post_owner($pid) === null) {
            respond(false, 'Postingan tidak ditemukan.', [], 404);
        }
        $del = db()->prepare('DELETE FROM post_likes WHERE post_id = ? AND user_id = ?');
        $del->execute([$pid, $uid]);
        $liked = $del->rowCount() === 0;
        if ($liked) {
            db()->prepare('INSERT IGNORE INTO post_likes (post_id, user_id) VALUES (?, ?)')->execute([$pid, $uid]);
        }
        $st = db()->prepare('SELECT COUNT(*) FROM post_likes WHERE post_id = ?');
        $st->execute([$pid]);
        respond(true, '', ['liked' => $liked, 'likes' => (int)$st->fetchColumn()]);

    case 'reply':
        $pid  = (int)($in['post_id'] ?? 0);
        $text = clean_text($in['text'] ?? '', 150);
        $owner = post_owner($pid);
        if ($owner === null) {
            respond(false, 'Postingan tidak ditemukan.', [], 404);
        }
        if ($text === '') {
            respond(false, 'Balasan masih kosong.', [], 422);
        }
        if (too_fast('post_replies', $uid, 3)) {
            respond(false, 'Tunggu sebentar sebelum membalas lagi.', [], 429);
        }
        db()->prepare('INSERT INTO post_replies (post_id, user_id, body) VALUES (?, ?, ?)')->execute([$pid, $uid, $text]);
        if ($owner !== $uid) {
            notify($owner, $user['name'] . ' membalas postinganmu: "' . mb_substr($text, 0, 60) . '"', 'komunitas.php');
        }
        respond(true, 'Balasan terkirim.');

    case 'follow':
        $target = (int)($in['user_id'] ?? 0);
        if ($target === $uid) {
            respond(false, 'Kamu tidak bisa mengikuti diri sendiri.', [], 422);
        }
        $st = db()->prepare('SELECT 1 FROM users WHERE id = ?');
        $st->execute([$target]);
        if (!$st->fetchColumn()) {
            respond(false, 'Pengguna tidak ditemukan.', [], 404);
        }
        $del = db()->prepare('DELETE FROM follows WHERE follower_id = ? AND followee_id = ?');
        $del->execute([$uid, $target]);
        $following = $del->rowCount() === 0;
        if ($following) {
            db()->prepare('INSERT IGNORE INTO follows (follower_id, followee_id) VALUES (?, ?)')->execute([$uid, $target]);
            notify($target, $user['name'] . ' mulai mengikutimu.', 'komunitas.php');
        }
        respond(true, $following ? 'Kamu mengikuti pengguna ini.' : 'Berhenti mengikuti.', ['following' => $following]);

    default:
        respond(false, 'Aksi tidak dikenal.', [], 400);
}
