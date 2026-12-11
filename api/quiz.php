<?php
/**
 * Bijakun - API kuis. Jawaban diperiksa di server; browser tidak pernah
 * menerima kunci jawaban sebelum soal itu dijawab.
 *
 * Alur: start {materi} -> answer {materi, index, choice} (per soal, berurutan, sekali saja)
 *       -> finish {materi}
 * Status percobaan disimpan di $_SESSION['quiz'].
 *
 * XP: 10 per jawaban benar, tapi hanya selisih dari rekor terbaik sebelumnya
 * di materi itu. Mengulang kuis dengan skor sama tidak menambah XP.
 */
require_once __DIR__ . '/../includes/api.php';

$mid = (int)($in['materi'] ?? 0);
$qs  = $quiz[$mid] ?? null;
if (!$qs) {
    respond(false, 'Soal untuk materi ini belum tersedia.', [], 404);
}
$uid   = (int)$user['id'];
$total = count($qs);
$acc   = access($uid);
if (!can_practice($acc, $mid)) {
    $need = $plans[required_plan('quiz', $mid)][0];
    respond(false, "Latihan ini khusus $need ke atas.", ['locked' => true], 403);
}

/** Ambil percobaan yang sedang berjalan untuk materi ini, atau tolak. */
function running_attempt(int $mid): array
{
    $s = $_SESSION['quiz'] ?? null;
    if (!is_array($s) || $s['materi'] !== $mid) {
        respond(false, 'Sesi kuis tidak ditemukan. Kuis dimulai ulang.', ['restart' => true], 409);
    }
    return $s;
}

switch ($action) {
    case 'start':
        $_SESSION['quiz'] = ['materi' => $mid, 'answers' => []];
        respond(true, '', ['total' => $total]);

    case 'answer':
        $s = running_attempt($mid);
        $i = count($s['answers']);
        if ($i >= $total || (int)($in['index'] ?? -1) !== $i) {
            respond(false, 'Soal ini sudah dijawab.', ['restart' => true], 409);
        }
        $choice = (int)($in['choice'] ?? -1);
        if ($choice < 0 || $choice >= count($qs[$i]['o'])) {
            respond(false, 'Pilihan jawaban tidak valid.', [], 422);
        }
        $correct = $choice === $qs[$i]['a'];
        $_SESSION['quiz']['answers'][] = $correct;
        respond(true, '', [
            'correct'     => $correct,
            'answer'      => $qs[$i]['a'],
            'explanation' => $acc['explain'] ? $qs[$i]['e'] : null, // pembahasan: PRO ke atas
        ]);

    case 'finish':
        $s = running_attempt($mid);
        if (count($s['answers']) !== $total) {
            respond(false, 'Masih ada soal yang belum dijawab.', [], 409);
        }
        unset($_SESSION['quiz']); // percobaan ini tidak bisa dikirim dua kali

        $right = count(array_filter($s['answers']));
        $score = (int)round($right / $total * 100);

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('SELECT COALESCE(MAX(correct), 0) FROM quiz_attempts WHERE user_id = ? AND materi_id = ?');
            $st->execute([$uid, $mid]);
            $bestBefore = (int)$st->fetchColumn();
            $xp = max(0, $right - $bestBefore) * XP_PER_CORRECT;

            $pdo->prepare('INSERT INTO quiz_attempts (user_id, materi_id, correct, total, score, xp_awarded) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$uid, $mid, $right, $total, $score, $xp]);
            if ($xp > 0) {
                $pdo->prepare('UPDATE users SET xp = xp + ? WHERE id = ?')->execute([$xp, $uid]);
            }
            save_progress($uid, $mid, 'l', $score);
            touch_streak($uid);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            error_log('Bijakun quiz finish: ' . $ex->getMessage());
            respond(false, 'Gagal menyimpan hasil kuis. Coba lagi.', [], 500);
        }

        $st = db()->prepare('SELECT practice_pct FROM progress WHERE user_id = ? AND materi_id = ?');
        $st->execute([$uid, $mid]);
        respond(true, '', [
            'score'  => $score,
            'right'  => $right,
            'total'  => $total,
            'xp'     => $xp,
            'best'   => (int)$st->fetchColumn(),
            'stats'  => user_stats($uid),
        ]);

    default:
        respond(false, 'Aksi tidak dikenal.', [], 400);
}
