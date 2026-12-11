<?php
/**
 * Bijakun - API progres video
 * action: video {materi, pct}
 *
 * Server membatasi kenaikan progres sesuai waktu yang benar-benar berlalu sejak
 * laporan terakhir (maks VIDEO_BEAT_MAX detik x kecepatan putar maksimum),
 * sehingga progres 100% tidak bisa didapat hanya dengan menggeser ke ujung
 * atau memanggil API langsung.
 */
require_once __DIR__ . '/../includes/api.php';

if ($action !== 'video') {
    respond(false, 'Aksi tidak dikenal.', [], 400);
}

$mid = (int)($in['materi'] ?? 0);
if (!isset($materi[$mid])) {
    respond(false, 'Materi tidak ditemukan.', [], 404);
}
$uid = (int)$user['id'];
if (!can_watch(access($uid), $mid)) {
    respond(false, 'Video ini khusus Premium.', ['locked' => true], 403);
}
$dur = max(1, (int)$materi[$mid][2]);
$req = max(0, min(100, (int)($in['pct'] ?? 0)));

// Waktu laporan terakhir, di-set saat video.php dibuka dan di setiap laporan
$last = $_SESSION['video_beat'][$mid] ?? null;
if (!$last) {
    respond(false, 'Buka halaman video terlebih dahulu.', [], 409);
}
$now = time();
$elapsed = min(VIDEO_BEAT_MAX, max(0, $now - $last));
$_SESSION['video_beat'][$mid] = $now;

$cur = user_progress($uid)[$mid]['t'];
$maxGain = $elapsed * VIDEO_MAX_SPEED / $dur * 100 + 1; // +1% toleransi pembulatan
$new = (int)min($req, floor($cur + $maxGain));

if ($new > $cur) {
    save_progress($uid, $mid, 't', $new);
    touch_streak($uid);
    $cur = $new;
}
respond(true, '', ['t' => $cur]);
