<?php
/**
 * Bijakun - fitur tambahan: kartu live berikutnya, notifikasi jadwal live, progres menonton live,
 * paket saya (pengingat habis & riwayat), sertifikat kelulusan, indeks pencarian global.
 * Dimuat oleh learning.php.
 */

/* ---------- Live teaching: sesi berikutnya, notifikasi, progres menonton ---------- */

const LIVE_XP       = 50; // XP sekali per sesi live yang ditonton sampai selesai
const LIVE_DONE_PCT = 90; // dianggap selesai menonton mulai persentase ini

/** Sesi live yang sedang berlangsung atau paling dekat berikutnya (untuk kartu di Beranda), atau null. */
function next_live(): ?array
{
    $st = db()->query("SELECT live_date FROM live_sessions WHERE teacher IS NOT NULL AND live_date >= CURDATE()
                       ORDER BY live_date LIMIT 3");
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $date) {
        $live = live_from_date($date);
        if ($live && $live['status'] !== 'done') {
            return $live;
        }
    }
    return null;
}

/** Kabari pengguna Premium Expert aktif bahwa ada jadwal live baru. */
function notify_new_live(array $live, int $exceptUid): void
{
    if ($live['status'] === 'done') {
        return; // jadwal untuk tanggal yang sudah lewat (mis. menambah rekaman lama) tidak perlu dikabarkan
    }
    $st = db()->prepare("SELECT DISTINCT user_id FROM subscriptions
                         WHERE status = 'active' AND plan_key = 'expert' AND expires_at > NOW() AND user_id <> ?");
    $st->execute([$exceptUid]);
    $msg = "Jadwal live baru: {$live['topic']} bersama {$live['who']}, {$live['label']} pukul {$live['time']} WIB.";
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $uid) {
        notify((int)$uid, $msg, 'live.php?d=' . $live['date']);
    }
}

/** Progres menonton satu sesi live: ['pct' => 0-100, 'done' => bool, 'xp' => XP yang sudah didapat]. */
function live_watch(int $uid, string $date): array
{
    $st = db()->prepare('SELECT pct, completed_at IS NOT NULL AS done, xp_awarded FROM live_watch WHERE user_id = ? AND live_date = ?');
    $st->execute([$uid, $date]);
    $r = $st->fetch();
    return $r ? ['pct' => (int)$r['pct'], 'done' => (bool)$r['done'], 'xp' => (int)$r['xp_awarded']]
              : ['pct' => 0, 'done' => false, 'xp' => 0];
}

/* ---------- Paket saya ---------- */

const PLAN_REMIND_DAYS = 3; // kirim pengingat saat paket tinggal sekian hari

/** Kirim notifikasi sekali saat paket aktif tinggal PLAN_REMIND_DAYS hari atau kurang. */
function sync_plan_expiry_notification(int $uid): void
{
    global $plans;
    $st = db()->prepare("SELECT id, plan_key, expires_at FROM subscriptions
                         WHERE user_id = ? AND status = 'active' AND expiry_notified = 0
                           AND expires_at > NOW() AND expires_at <= NOW() + INTERVAL ? DAY
                         ORDER BY id DESC LIMIT 1");
    $st->execute([$uid, PLAN_REMIND_DAYS]);
    if ($r = $st->fetch()) {
        $name = $plans[$r['plan_key']][0] ?? 'Premium';
        notify($uid, "Paket $name kamu berakhir " . date('j M Y', strtotime($r['expires_at'])) . '. Perpanjang supaya akses tidak terputus.', 'paket.php');
        db()->prepare('UPDATE subscriptions SET expiry_notified = 1 WHERE id = ?')->execute([$r['id']]);
    }
}

/** Riwayat langganan, terbaru dulu. */
function subscription_history(int $uid): array
{
    global $plans;
    $st = db()->prepare('SELECT plan_key, months, price, method, status, started_at, expires_at FROM subscriptions
                         WHERE user_id = ? ORDER BY id DESC LIMIT 50');
    $st->execute([$uid]);
    return array_map(fn($r) => [
        'name'    => $plans[$r['plan_key']][0] ?? $r['plan_key'],
        'months'  => (int)$r['months'],
        'price'   => (int)$r['price'],
        'method'  => $r['method'],
        // 'active' yang sudah lewat masa berlakunya ditampilkan sebagai berakhir
        'status'  => $r['status'] === 'active' && strtotime($r['expires_at']) <= time() ? 'expired' : $r['status'],
        'started' => $r['started_at'],
        'expires' => $r['expires_at'],
    ], $st->fetchAll());
}

/* ---------- Sertifikat ---------- */

const CERT_MIN_SCORE = 70; // nilai minimum latihan tiap materi & Simulasi UAS

/**
 * Syarat sertifikat + statusnya:
 *   items: [[judul, selesai?, keterangan, link], ...], eligible: bool, score: nilai Simulasi UAS terbaik
 */
function cert_requirements(int $uid): array
{
    global $materi;
    $p = user_progress($uid);
    $n = count($materi);
    $videos = count(array_filter($p, fn($x) => $x['t'] >= 100));
    $quizOk = count(array_filter($p, fn($x) => $x['l'] >= CERT_MIN_SCORE));
    $st = db()->prepare('SELECT COALESCE(MAX(score), 0) FROM quiz_attempts WHERE user_id = ? AND materi_id = ?');
    $st->execute([$uid, EXAM_UAS]);
    $uas = (int)$st->fetchColumn();

    $items = [
        ['Tonton semua video materi', $n > 0 && $videos === $n, "$videos dari $n video selesai", 'belajar.php'],
        ['Latihan tiap materi minimal ' . CERT_MIN_SCORE, $n > 0 && $quizOk === $n, "$quizOk dari $n materi lulus", 'belajar.php'],
        ['Simulasi UAS minimal ' . CERT_MIN_SCORE, $uas >= CERT_MIN_SCORE, $uas ? "Nilai terbaik $uas" : 'Belum dikerjakan', 'latihan.php?m=' . EXAM_UAS],
    ];
    return ['items' => $items, 'eligible' => !in_array(false, array_column($items, 1), true), 'score' => $uas];
}

function user_certificate(int $uid): ?array
{
    $st = db()->prepare('SELECT code, name, score, issued_at FROM certificates WHERE user_id = ?');
    $st->execute([$uid]);
    return $st->fetch() ?: null;
}

/** Terbitkan sertifikat kalau syarat terpenuhi (sekali saja). Mengembalikan sertifikat atau null. */
function issue_certificate(array $user): ?array
{
    $uid = (int)$user['id'];
    if ($c = user_certificate($uid)) {
        return $c;
    }
    $req = cert_requirements($uid);
    if (!$req['eligible']) {
        return null;
    }
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // tanpa huruf/angka yang mirip (O/0, I/1)
    for ($try = 0; $try < 5; $try++) {
        $code = 'BJK';
        for ($i = 0; $i < 9; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $ins = db()->prepare('INSERT IGNORE INTO certificates (user_id, code, name, score) VALUES (?, ?, ?, ?)');
        $ins->execute([$uid, $code, $user['name'], $req['score']]);
        if ($ins->rowCount()) {
            notify($uid, 'Selamat! Sertifikat kelulusan Bijakun kamu sudah terbit.', 'sertifikat.php');
            break;
        }
    }
    return user_certificate($uid);
}

/** Tanggal bahasa Indonesia, mis. "29 November 2026". */
function tanggal_id(string $datetime): string
{
    $months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $t = strtotime($datetime);
    return date('j', $t) . ' ' . $months[(int)date('n', $t) - 1] . ' ' . date('Y', $t);
}

/* ---------- Pencarian global (tombol cari di bilah atas) ---------- */

/** Indeks pencarian ringan untuk app.js: paket ujian & jadwal live (materi sudah ada di BJ.materi). */
function search_index(): array
{
    global $exams;
    $ex = [];
    foreach ($exams as $id => [$name, , $desc]) {
        $ex[] = ['id' => $id, 'name' => $name, 'desc' => $desc];
    }
    $live = array_map(fn($l) => ['date' => $l['date'], 'topic' => $l['topic'], 'who' => $l['who'], 'time' => $l['time']],
        live_schedule(date('Y-m-d', strtotime('-6 months')), date('Y-m-d', strtotime('+6 months'))));
    return ['exams' => $ex, 'live' => $live];
}
