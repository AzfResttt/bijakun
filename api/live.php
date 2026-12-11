<?php
/**
 * Bijakun - API ruang Live Teaching (live.php)
 * action:
 *   list      {date, after, from}  komentar dengan id > after (after = 0: 100 terakhir). Dipanggil berkala.
 *                                  'alive' = id komentar yang masih tampil sejak 'from' (seperti chat.php)
 *   send      {date, text}
 *   delete    {id}                 komentar sendiri (admin: semua)
 *   report    {id, reason}
 *   set_video {date, url}          khusus admin; pasang link YouTube, url kosong = hapus video
 *                                  (upload file video lewat api/upload.php kind 'live')
 *   schedule_save   {date, teacher, topic, time}   khusus admin; tambah / ubah jadwal
 *   schedule_delete {date}                         khusus admin; hapus jadwal + video + komentar
 *   progress  {date, pct, dur}     progres menonton (Expert); selesai >= LIVE_DONE_PCT -> +LIVE_XP sekali
 *   pdf_remove {date}              khusus admin; lepas PDF materi sesi (upload lewat api/upload.php kind 'livepdf')
 * Semua aksi komentar khusus Premium Expert & admin, sama seperti videonya.
 */
require_once __DIR__ . '/../includes/api.php';
require_once __DIR__ . '/../includes/moderation.php';

$uid     = (int)$user['id'];
$isAdmin = $user['admin'];

// Video & komentar live sama-sama khusus Premium Expert (admin selalu boleh)
if (in_array($action, ['list', 'send', 'report'], true) && !$isAdmin && !access($uid)['live']) {
    respond(false, 'Komentar live teaching khusus Premium Expert.', [], 403);
}

/** Tanggal jadwal dari input, atau berhenti dengan 404. */
function live_date_in(array $in): string
{
    $live = live_from_date((string)($in['date'] ?? ''));
    if (!$live) {
        respond(false, 'Jadwal live teaching tidak ditemukan.', [], 404);
    }
    return $live['date'];
}

switch ($action) {
    case 'list':
        $date    = live_date_in($in);
        $after   = max(0, (int)($in['after'] ?? 0));
        $visible = $isAdmin ? '' : ' AND c.hidden = 0';
        $st = db()->prepare("SELECT c.id, c.body, c.hidden, UNIX_TIMESTAMP(c.created_at) AS ts, u.id AS uid, u.name
                             FROM live_comments c JOIN users u ON u.id = c.user_id
                             WHERE c.live_date = ? AND c.id > ? $visible ORDER BY c.id DESC LIMIT 100");
        $st->execute([$date, $after]);
        $rows = array_reverse(array_map(fn($r) => [
            'id'     => (int)$r['id'],
            'who'    => $r['name'],
            'me'     => (int)$r['uid'] === $uid,
            't'      => $r['body'],
            'ts'     => (int)$r['ts'] * 1000,
            'hidden' => (bool)$r['hidden'],
        ], $st->fetchAll()));
        $alive = null;
        if (($from = (int)($in['from'] ?? 0)) > 0) {
            $a = db()->prepare("SELECT c.id FROM live_comments c WHERE c.live_date = ? AND c.id >= ? $visible");
            $a->execute([$date, $from]);
            $alive = array_map('intval', $a->fetchAll(PDO::FETCH_COLUMN));
        }
        $n = db()->prepare("SELECT COUNT(*) FROM live_comments c WHERE c.live_date = ? $visible");
        $n->execute([$date]);
        respond(true, '', ['comments' => $rows, 'alive' => $alive, 'total' => (int)$n->fetchColumn(),
                           'admin' => $isAdmin, 'reasons' => REPORT_REASONS]);

    case 'send':
        if ($ban = ban_message($user)) {
            respond(false, $ban, [], 403);
        }
        $date = live_date_in($in);
        $text = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($in['text'] ?? ''))), 0, 300);
        if ($text === '') {
            respond(false, 'Komentar masih kosong.', [], 422);
        }
        $st = db()->prepare('SELECT COUNT(*) FROM live_comments WHERE user_id = ? AND created_at > NOW() - INTERVAL 10 SECOND');
        $st->execute([$uid]);
        if ((int)$st->fetchColumn() >= 3) {
            respond(false, 'Terlalu cepat. Tunggu beberapa detik.', [], 429);
        }
        db()->prepare('INSERT INTO live_comments (live_date, user_id, body) VALUES (?, ?, ?)')->execute([$date, $uid, $text]);
        respond(true, '', ['id' => (int)db()->lastInsertId()]);

    case 'delete':
        $id = (int)($in['id'] ?? 0);
        if (!can_delete($user, 'live', $id)) {
            respond(false, 'Komentar tidak ditemukan.', [], 404);
        }
        delete_content('live', $id);
        respond(true, 'Komentar dihapus.');

    case 'report':
        try {
            respond(true, report_content($user, 'live', (int)($in['id'] ?? 0), (string)($in['reason'] ?? '')));
        } catch (InvalidArgumentException $ex) {
            respond(false, $ex->getMessage(), [], 422);
        }

    case 'set_video':
        if (!$isAdmin) {
            respond(false, 'Khusus admin.', [], 403);
        }
        $date = live_date_in($in);
        $url  = trim((string)($in['url'] ?? ''));
        if ($url !== '' && (mb_strlen($url) > 255 || !youtube_id($url))) {
            respond(false, 'Masukkan link YouTube yang valid (youtube.com/watch, youtu.be, atau youtube.com/live).', [], 422);
        }
        // Satu sesi hanya punya satu video: file upload lama dihapus saat diganti link / dihapus
        $st = db()->prepare('SELECT video_file FROM live_sessions WHERE live_date = ?');
        $st->execute([$date]);
        if ($old = $st->fetchColumn()) {
            @unlink(rtrim(VIDEO_DIR, '/\\') . '/' . basename($old));
        }
        // Durasi video (detik) dibaca browser admin lewat YouTube IFrame API; 0 = tidak diketahui
        $dur = $url === '' ? 0 : max(0, min(36000, (int)($in['duration'] ?? 0)));
        db()->prepare('INSERT INTO live_sessions (live_date, video_url, video_file, duration_sec, updated_by) VALUES (?, ?, NULL, ?, ?)
                       ON DUPLICATE KEY UPDATE video_url = VALUES(video_url), video_file = NULL,
                                               duration_sec = VALUES(duration_sec), updated_by = VALUES(updated_by)')
            ->execute([$date, $url === '' ? null : $url, $dur, $uid]);
        respond(true, $url === '' ? 'Video dihapus dari sesi ini.' : 'Video live teaching disimpan.');

    case 'progress':
        // Progres menonton video live. Kenaikan dibatasi waktu yang benar-benar berlalu (seperti api/progress.php),
        // jadi 100% tidak bisa didapat dengan menggeser ke ujung atau memanggil API langsung.
        $date = live_date_in($in);
        if (!$isAdmin && !access($uid)['live']) {
            respond(false, 'Video live teaching khusus Premium Expert.', [], 403);
        }
        $last = $_SESSION['live_beat'][$date] ?? null;
        if (!$last) {
            respond(false, 'Buka halaman live terlebih dahulu.', [], 409);
        }
        $st = db()->prepare('SELECT duration_sec FROM live_sessions WHERE live_date = ?');
        $st->execute([$date]);
        $dur = (int)$st->fetchColumn();
        if ($dur <= 0) {
            // Durasi belum tersimpan (mis. video lama): pakai durasi dari pemutar, minimal 5 menit
            $dur = max(300, min(36000, (int)($in['dur'] ?? 0)));
        }
        $now = time();
        $elapsed = min(VIDEO_BEAT_MAX, max(0, $now - $last));
        $_SESSION['live_beat'][$date] = $now;

        $w = live_watch($uid, $date);
        $req = max(0, min(100, (int)($in['pct'] ?? 0)));
        $new = (int)min($req, floor($w['pct'] + $elapsed * VIDEO_MAX_SPEED / $dur * 100 + 1));
        $gotXp = 0;
        if ($new > $w['pct']) {
            $done = !$w['done'] && $new >= LIVE_DONE_PCT;
            $gotXp = $done ? LIVE_XP : 0;
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $pdo->prepare('INSERT INTO live_watch (user_id, live_date, pct) VALUES (?, ?, ?)
                               ON DUPLICATE KEY UPDATE pct = GREATEST(pct, VALUES(pct))')->execute([$uid, $date, $new]);
                if ($done) {
                    $pdo->prepare('UPDATE live_watch SET completed_at = NOW(), xp_awarded = ? WHERE user_id = ? AND live_date = ? AND completed_at IS NULL')
                        ->execute([LIVE_XP, $uid, $date]);
                    $pdo->prepare('UPDATE users SET xp = xp + ? WHERE id = ?')->execute([LIVE_XP, $uid]);
                }
                $pdo->commit();
            } catch (Throwable $ex) {
                $pdo->rollBack();
                error_log('Bijakun live progress: ' . $ex->getMessage());
                respond(false, 'Gagal menyimpan progres.', [], 500);
            }
            touch_streak($uid);
        }
        respond(true, '', ['watch' => live_watch($uid, $date), 'xp' => $gotXp]);

    case 'pdf_remove':
        if (!$isAdmin) {
            respond(false, 'Khusus admin.', [], 403);
        }
        $date = live_date_in($in);
        $st = db()->prepare('SELECT pdf_file FROM live_sessions WHERE live_date = ?');
        $st->execute([$date]);
        if ($old = $st->fetchColumn()) {
            @unlink(rtrim(VIDEO_DIR, '/\\') . '/' . basename($old));
        }
        db()->prepare('UPDATE live_sessions SET pdf_file = NULL WHERE live_date = ?')->execute([$date]);
        respond(true, 'PDF sesi ini dihapus.');

    case 'schedule_save':
        // Tambah / ubah jadwal pada satu tanggal (satu tanggal = satu sesi)
        if (!$isAdmin) {
            respond(false, 'Khusus admin.', [], 403);
        }
        $date = (string)($in['date'] ?? '');
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) {
            respond(false, 'Tanggal tidak valid.', [], 422);
        }
        $teacher = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($in['teacher'] ?? ''))), 0, 60);
        $topic   = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($in['topic'] ?? ''))), 0, 120);
        $time    = (string)($in['time'] ?? '');
        if (mb_strlen($teacher) < 2) {
            respond(false, 'Isi nama pengajar.', [], 422);
        }
        if (mb_strlen($topic) < 2) {
            respond(false, 'Isi topik live teaching.', [], 422);
        }
        if (!preg_match('/^([01]\d|2[0-3])[:.]([0-5]\d)$/', $time, $tm)) {
            respond(false, 'Jam tidak valid (contoh 19:00).', [], 422);
        }
        $isNew = !live_from_date($date); // belum ada jadwal di tanggal ini -> kabari pengguna Expert
        db()->prepare('INSERT INTO live_sessions (live_date, teacher, topic, start_time, updated_by) VALUES (?, ?, ?, ?, ?)
                       ON DUPLICATE KEY UPDATE teacher = VALUES(teacher), topic = VALUES(topic),
                                               start_time = VALUES(start_time), updated_by = VALUES(updated_by)')
            ->execute([$date, $teacher, $topic, "$tm[1]:$tm[2]:00", $uid]);
        if ($isNew && ($live = live_from_date($date))) {
            notify_new_live($live, $uid);
        }
        respond(true, $isNew ? 'Jadwal ditambahkan. Pengguna Expert sudah dikabari.' : 'Jadwal disimpan.',['schedule' => live_schedule(date('Y-m-d', strtotime('-1 year')), date('Y-m-d', strtotime('+2 years')))]);

    case 'schedule_delete':
        // Hapus jadwal beserta video, komentar (dan laporannya), serta pengingat pengguna
        if (!$isAdmin) {
            respond(false, 'Khusus admin.', [], 403);
        }
        $date = live_date_in($in);
        $pdo = db();
        $st = $pdo->prepare('SELECT video_file, pdf_file FROM live_sessions WHERE live_date = ?');
        $st->execute([$date]);
        $files = array_filter($st->fetch(PDO::FETCH_NUM) ?: []);
        $pdo->beginTransaction();
        try {
            $pdo->prepare("DELETE r FROM reports r JOIN live_comments c ON c.id = r.target_id
                           WHERE r.target_type = 'live' AND c.live_date = ?")->execute([$date]);
            $pdo->prepare('DELETE FROM live_comments WHERE live_date = ?')->execute([$date]);
            $pdo->prepare('DELETE FROM reminders WHERE event_date = ?')->execute([$date]);
            $pdo->prepare('DELETE FROM live_sessions WHERE live_date = ?')->execute([$date]);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            error_log('Bijakun schedule_delete: ' . $ex->getMessage());
            respond(false, 'Gagal menghapus jadwal. Coba lagi.', [], 500);
        }
        foreach ($files as $file) {
            @unlink(rtrim(VIDEO_DIR, '/\\') . '/' . basename($file));
        }
        respond(true, 'Jadwal dihapus.', ['schedule' => live_schedule(date('Y-m-d', strtotime('-1 year')), date('Y-m-d', strtotime('+2 years')))]);

    default:
        respond(false, 'Aksi tidak dikenal.', [], 400);
}
