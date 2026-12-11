<?php
/**
 * Bijakun - progres belajar, XP, streak, leaderboard, langganan
 * Semua angka milik pengguna dihitung dan disimpan di server (MySQL).
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/data.php';
require_once __DIR__ . '/features.php';

const XP_PER_CORRECT  = 10;  // XP per jawaban benar (hanya untuk rekor baru per materi)
const VIDEO_MAX_SPEED = 4;   // kecepatan putar maksimum di pemutar
const VIDEO_BEAT_MAX  = 30;  // detik maksimum yang dihitung antar laporan progres video

/** Progres semua materi: [id => ['t' => teori%, 'l' => latihan%]] */
function user_progress(int $uid): array
{
    global $materi;
    $out = [];
    foreach ($materi as $id => $_) {
        $out[$id] = ['t' => 0, 'l' => 0];
    }
    $st = db()->prepare('SELECT materi_id, theory_pct, practice_pct FROM progress WHERE user_id = ?');
    $st->execute([$uid]);
    foreach ($st as $r) {
        if (isset($out[$r['materi_id']])) {
            $out[$r['materi_id']] = ['t' => (int)$r['theory_pct'], 'l' => (int)$r['practice_pct']];
        }
    }
    return $out;
}

/** XP total, streak yang masih berlaku, jumlah soal dikerjakan, live yang ditonton sampai selesai, status sertifikat. */
function user_stats(int $uid): array
{
    $st = db()->prepare(
        'SELECT xp,
                CASE WHEN last_active_date >= CURDATE() - INTERVAL 1 DAY THEN streak_days ELSE 0 END AS streak,
                (SELECT COALESCE(SUM(total), 0) FROM quiz_attempts WHERE user_id = u.id) AS answered,
                (SELECT COUNT(*) FROM live_watch WHERE user_id = u.id AND completed_at IS NOT NULL) AS live_done,
                EXISTS(SELECT 1 FROM certificates WHERE user_id = u.id) AS certified
         FROM users u WHERE id = ?'
    );
    $st->execute([$uid]);
    $r = $st->fetch() ?: ['xp' => 0, 'streak' => 0, 'answered' => 0, 'live_done' => 0, 'certified' => 0];
    return ['xp' => (int)$r['xp'], 'streak' => (int)$r['streak'], 'answered' => (int)$r['answered'],
            'liveDone' => (int)$r['live_done'], 'certified' => (bool)$r['certified']];
}

/** Catat bahwa pengguna belajar hari ini (dipanggil saat kuis selesai / video ditonton). */
function touch_streak(int $uid): void
{
    // Urutan SET penting: streak_days dihitung dulu dari last_active_date yang lama.
    db()->prepare(
        'UPDATE users SET
            streak_days = CASE
                WHEN last_active_date = CURDATE() THEN streak_days
                WHEN last_active_date = CURDATE() - INTERVAL 1 DAY THEN streak_days + 1
                ELSE 1 END,
            last_active_date = CURDATE()
         WHERE id = ?'
    )->execute([$uid]);
}

/** Riwayat kuis terbaru: [['ts' => ms, 'topic' => ..., 'score' => ...], ...] */
function quiz_history(int $uid, int $limit = 6): array
{
    global $materi;
    $st = db()->prepare('SELECT materi_id, score, UNIX_TIMESTAMP(created_at) AS ts FROM quiz_attempts
                         WHERE user_id = ? ORDER BY id DESC LIMIT ' . max(1, $limit));
    $st->execute([$uid]);
    $out = [];
    foreach ($st as $r) {
        $out[] = [
            'ts'    => (int)$r['ts'] * 1000,
            'topic' => quiz_title((int)$r['materi_id']),
            'score' => (int)$r['score'],
        ];
    }
    return $out;
}

/** Simpan progres baru (nilai tertinggi) + catat di progress_log untuk grafik. $kind: 't' teori, 'l' latihan. */
function save_progress(int $uid, int $mid, string $kind, int $pct): void
{
    $col = $kind === 't' ? 'theory_pct' : 'practice_pct';
    db()->prepare("INSERT INTO progress (user_id, materi_id, $col) VALUES (?, ?, ?)
                   ON DUPLICATE KEY UPDATE $col = GREATEST($col, VALUES($col))")
        ->execute([$uid, $mid, $pct]);
    db()->prepare('INSERT INTO progress_log (user_id, materi_id, kind, pct) VALUES (?, ?, ?, ?)')
        ->execute([$uid, $mid, $kind, $pct]);
}

/**
 * Data grafik performa: rata-rata progres teori & latihan semua materi
 * pada akhir tiap hari (7 hari terakhir) dan akhir tiap minggu (4 minggu terakhir).
 */
function chart_data(int $uid): array
{
    global $materi;
    $n = count($materi);

    // Batas hari diambil dari MySQL supaya tidak terpengaruh zona waktu PHP
    $t = db()->query('SELECT UNIX_TIMESTAMP(CURDATE() + INTERVAL 1 DAY) AS e, DAYOFWEEK(CURDATE()) AS d')->fetch();
    $todayEnd = (int)$t['e'];
    $dow = (int)$t['d'] - 1; // 0 = Minggu

    $st = db()->prepare('SELECT materi_id, kind, pct, UNIX_TIMESTAMP(created_at) AS ts FROM progress_log
                         WHERE user_id = ? ORDER BY created_at');
    $st->execute([$uid]);
    $logs = $st->fetchAll();

    $at = function (int $end) use ($logs, $materi, $n): array {
        $best = ['t' => [], 'l' => []];
        foreach ($logs as $r) {
            if ((int)$r['ts'] >= $end) {
                break;
            }
            if (isset($materi[$r['materi_id']])) {
                $m = (int)$r['materi_id'];
                $best[$r['kind']][$m] = max($best[$r['kind']][$m] ?? 0, (int)$r['pct']);
            }
        }
        return [(int)round(array_sum($best['t']) / $n), (int)round(array_sum($best['l']) / $n)];
    };

    $days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    $weekly = ['labels' => [], 'teori' => [], 'latihan' => []];
    for ($k = 6; $k >= 0; $k--) {
        [$tv, $lv] = $at($todayEnd - $k * 86400);
        $weekly['labels'][]  = $k === 0 ? 'Hari ini' : $days[(($dow - $k) % 7 + 7) % 7];
        $weekly['teori'][]   = $tv;
        $weekly['latihan'][] = $lv;
    }
    $monthly = ['labels' => ['3 mgg lalu', '2 mgg lalu', 'Minggu lalu', 'Minggu ini'], 'teori' => [], 'latihan' => []];
    for ($k = 3; $k >= 0; $k--) {
        [$tv, $lv] = $at($todayEnd - $k * 7 * 86400);
        $monthly['teori'][]   = $tv;
        $monthly['latihan'][] = $lv;
    }
    return ['weekly' => $weekly, 'monthly' => $monthly];
}

/* ---------- Hak akses paket ---------- */

/** Fitur yang boleh dipakai pengguna sesuai paket aktifnya. */
function access(int $uid): array
{
    static $cache = [];
    if (!isset($cache[$uid])) {
        global $plans;
        $p  = current_plan($uid);
        $lv = $p ? (int)($plans[$p['key']][3] ?? 0) : 0;
        $cache[$uid] = [
            'level'    => $lv,
            'ads'      => $lv < 1,  // Free: ada iklan
            'videoAll' => $lv >= 1, // Lite+: semua video
            'quizAll'  => $lv >= 2, // PRO+: semua latihan soal
            'explain'  => $lv >= 2, // PRO+: pembahasan soal
            'exam'     => $lv >= 3, // Expert: paket UTS & UAS
            'live'     => $lv >= 3, // Expert: video Live Teaching
        ];
    }
    return $cache[$uid];
}

/** Materi yang ditandai gratis di Panel Admin Konten bisa dibuka paket Free. */
function is_free_materi(int $mid): bool
{
    global $materiInfo;
    return !empty($materiInfo[$mid]['is_free']);
}

function can_watch(array $acc, int $mid): bool
{
    return $acc['videoAll'] || is_free_materi($mid);
}

function can_practice(array $acc, int $mid): bool
{
    return is_exam($mid) ? $acc['exam'] : ($acc['quizAll'] || is_free_materi($mid));
}

/** Nama paket minimum untuk membuka fitur ('lite' | 'pro' | 'expert'). */
function required_plan(string $kind, int $mid): string
{
    if ($kind === 'video') {
        return 'lite';
    }
    return is_exam($mid) ? 'expert' : 'pro';
}

/** HTML panel "konten terkunci" dengan ajakan upgrade. */
function locked_panel(string $title, string $planKey, string $backHref): string
{
    global $plans;
    $name = $plans[$planKey][0];
    return '<div class="panel locked-panel">'
         . '<span class="lock-badge">' . icon('lock') . '</span>'
         . '<h2 class="h">' . e($title) . '</h2>'
         . '<p>Konten ini tersedia mulai paket <b>' . e($name) . '</b>. Upgrade untuk membuka semua materi dan latihan.</p>'
         . '<div class="row"><a class="btn ghost" href="' . e($backHref) . '">Kembali</a>'
         . '<a class="btn" href="langganan.php">Lihat paket ' . e($name) . '</a></div></div>';
}

/* ---------- Notifikasi ---------- */

function notify(int $uid, string $body, string $link = ''): void
{
    db()->prepare('INSERT INTO notifications (user_id, body, link) VALUES (?, ?, ?)')
        ->execute([$uid, mb_substr($body, 0, 200), $link]);
}

function notifications(int $uid, int $limit = 15): array
{
    $st = db()->prepare('SELECT id, body, link, is_read, UNIX_TIMESTAMP(created_at) AS ts FROM notifications
                         WHERE user_id = ? ORDER BY id DESC LIMIT ' . max(1, $limit));
    $st->execute([$uid]);
    return array_map(fn($r) => [
        'id'   => (int)$r['id'],
        't'    => $r['body'],
        'link' => $r['link'],
        'read' => (bool)$r['is_read'],
        'ts'   => (int)$r['ts'] * 1000,
    ], $st->fetchAll());
}

/** Kirim notifikasi untuk pengingat live teaching hari ini / besok (sekali per pengingat). */
function sync_reminder_notifications(int $uid): void
{
    $st = db()->prepare('SELECT event_date, YEAR(event_date) y, MONTH(event_date) m, DAY(event_date) d,
                                event_date = CURDATE() AS today
                         FROM reminders WHERE user_id = ? AND notified = 0
                           AND event_date BETWEEN CURDATE() AND CURDATE() + INTERVAL 1 DAY');
    $st->execute([$uid]);
    foreach ($st->fetchAll() as $r) {
        $ev = live_event((int)$r['y'], (int)$r['m'], (int)$r['d']);
        if ($ev) {
            $when = $r['today'] ? 'hari ini' : 'besok';
            notify($uid, "Live teaching {$ev['topic']} bersama {$ev['who']} dimulai $when pukul {$ev['time']} WIB.", 'live.php?d=' . $r['event_date']);
        }
        db()->prepare('UPDATE reminders SET notified = 1 WHERE user_id = ? AND event_date = ?')->execute([$uid, $r['event_date']]);
    }
}

/* ---------- Target harian & pengingat ---------- */

function today_tasks(int $uid): array
{
    $st = db()->prepare('SELECT id, type, label, done FROM tasks WHERE user_id = ? AND task_date = CURDATE() ORDER BY id');
    $st->execute([$uid]);
    return array_map(fn($r) => ['id' => (int)$r['id'], 'type' => $r['type'], 's' => $r['label'], 'done' => (bool)$r['done']], $st->fetchAll());
}

/** Daftar tanggal (Y-n-j, sama dengan format kunci di app.js) yang punya pengingat. */
function user_reminders(int $uid): array
{
    $st = db()->prepare("SELECT DATE_FORMAT(event_date, '%Y-%c-%e') FROM reminders WHERE user_id = ? AND event_date >= CURDATE() - INTERVAL 31 DAY");
    $st->execute([$uid]);
    return $st->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Leaderboard. $period: 'week' (minggu ini, mulai Senin), 'month' (bulan ini), 'all'.
 * Mengembalikan 5 teratas + baris pengguna sendiri kalau di luar 5 besar.
 */
function leaderboard(string $period, int $uid, int $limit = 5): array
{
    $streak = 'CASE WHEN u.last_active_date >= CURDATE() - INTERVAL 1 DAY THEN u.streak_days ELSE 0 END';
    if ($period === 'all') {
        $sql = "SELECT u.id, u.name, u.xp AS score, $streak AS streak FROM users u";
    } else {
        $from = $period === 'week'
            ? 'CURDATE() - INTERVAL WEEKDAY(CURDATE()) DAY'
            : "DATE_FORMAT(CURDATE(), '%Y-%m-01')";
        $sql = "SELECT u.id, u.name, COALESCE(SUM(a.xp_awarded), 0) AS score, $streak AS streak
                FROM users u LEFT JOIN quiz_attempts a ON a.user_id = u.id AND a.created_at >= $from
                GROUP BY u.id";
    }
    $rows = db()->query($sql . ' ORDER BY score DESC, u.id ASC')->fetchAll();

    $out = [];
    $mine = null;
    foreach ($rows as $i => $r) {
        $row = ['rank' => $i + 1, 'name' => $r['name'], 'xp' => (int)$r['score'], 'streak' => (int)$r['streak'], 'me' => (int)$r['id'] === $uid];
        if ($i < $limit) {
            $out[] = $row;
        } elseif ($row['me']) {
            $mine = $row;
        }
    }
    if ($mine) {
        $out[] = $mine;
    }
    return $out;
}

/** Paket aktif pengguna, atau null kalau masih Free. */
function current_plan(int $uid): ?array
{
    global $plans;
    $st = db()->prepare("SELECT plan_key, months, method, price, started_at, expires_at FROM subscriptions
                         WHERE user_id = ? AND status = 'active' AND expires_at > NOW()
                         ORDER BY id DESC LIMIT 1");
    $st->execute([$uid]);
    $r = $st->fetch();
    if (!$r || !isset($plans[$r['plan_key']])) {
        return null;
    }
    return [
        'key'     => $r['plan_key'],
        'name'    => $plans[$r['plan_key']][0],
        'months'  => (int)$r['months'],
        'via'     => $r['method'],
        'price'   => (int)$r['price'],
        'expires' => $r['expires_at'],
    ];
}

/**
 * Data yang dikirim ke JavaScript (window.BJ). Halaman bisa menambah data
 * khusus lewat variabel $bjExtra sebelum include footer
 * (mis. latihan.php mengirim soal tanpa kunci jawaban).
 */
function bj_payload(array $user, array $extra = []): string
{
    global $materi, $plans;
    $uid = (int)$user['id'];

    $m = [];
    foreach ($materi as $id => $row) {
        $m[$id] = ['id' => $id, 'name' => $row[0], 'teacher' => $row[1], 'dur' => $row[2]];
    }

    $data = [
        'user'          => ['id' => $uid, 'name' => $user['name'], 'username' => $user['username'] ?? ''],
        'csrf'          => csrf_token(),
        'materi'        => $m,
        'order'         => array_keys($materi), // urutan materi (objek JS selalu urut id)
        'progress'      => user_progress($uid),
        'stats'         => user_stats($uid),
        'plan'          => current_plan($uid),
        'access'        => access($uid),
        'plans'         => $plans,
        'notifications' => notifications($uid),
        'search'        => search_index(),
    ] + $extra;

    return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}
