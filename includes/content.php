<?php
/**
 * Bijakun - konten belajar
 * Materi & bank soal ada di database (tabel `materi`, `questions`) dan dikelola lewat
 * Panel Admin Konten (admin-konten.php). File ini memuatnya ke array yang dipakai halaman lain:
 *
 *   $materi[id]     = [nama, pengajar, durasi video (detik), deskripsi]   (hanya yang tayang)
 *   $materiInfo[id] = ['video_file', 'video_url', 'pdf_file', 'is_free', 'position']
 *   $quiz[id]       = [['q', 'o' => [...], 'a' => indeks benar, 'e' => pembahasan], ...]
 *   $exams[id]      = [nama, [id materi], deskripsi]   (paket UTS/UAS, khusus Expert)
 *
 * Progres & nilai tiap pengguna ada di includes/learning.php.
 */
require_once __DIR__ . '/db.php';

$materi = [];
$materiInfo = [];
foreach (db()->query('SELECT id, name, teacher, description, video_file, video_url, pdf_file, duration_sec, is_free, position
                      FROM materi WHERE published = 1 ORDER BY position, id') as $r) {
    $id = (int)$r['id'];
    $materi[$id] = [$r['name'], $r['teacher'], (int)$r['duration_sec'], $r['description']];
    $materiInfo[$id] = [
        'video_file' => $r['video_file'],
        'video_url'  => $r['video_url'],
        'pdf_file'   => $r['pdf_file'],
        'is_free'    => (bool)$r['is_free'],
        'position'   => (int)$r['position'],
    ];
}

// Bank soal (hanya materi yang tayang). File ini dibaca server; kunci jawaban tidak dikirim ke browser.
$quiz = [];
if ($materi) {
    $ids = implode(',', array_keys($materi)); // aman: semua int
    foreach (db()->query("SELECT materi_id, question, options, answer_idx, explanation FROM questions
                          WHERE materi_id IN ($ids) ORDER BY materi_id, position, id") as $r) {
        $quiz[(int)$r['materi_id']][] = [
            'q' => $r['question'],
            'o' => json_decode($r['options'], true) ?: [],
            'a' => (int)$r['answer_idx'],
            'e' => $r['explanation'],
        ];
    }
}

// Paket Siap UTS & UAS (khusus Premium Expert): 2 soal pertama dari tiap materi.
// UTS = paruh pertama materi, UAS = semua materi. Id 9101/9102 supaya tidak bentrok dengan id materi.
const EXAM_UTS = 9101;
const EXAM_UAS = 9102;
$withQuiz = array_values(array_filter(array_keys($materi), fn($id) => !empty($quiz[$id])));
$half = array_slice($withQuiz, 0, (int)ceil(count($withQuiz) / 2));
$exams = [
    EXAM_UTS => ['Simulasi UTS', $half, 'Latihan campuran paruh pertama materi, seperti ujian tengah semester.'],
    EXAM_UAS => ['Simulasi UAS', $withQuiz, 'Latihan campuran semua materi, seperti ujian akhir semester.'],
];
foreach ($exams as $examId => [, $ids]) {
    $quiz[$examId] = [];
    foreach ($ids as $mid) {
        $quiz[$examId] = array_merge($quiz[$examId], array_slice($quiz[$mid], 0, 2));
    }
}
unset($withQuiz, $half, $examId, $ids, $mid, $id, $r);

function is_exam(int $id): bool
{
    global $exams;
    return isset($exams[$id]);
}

/** Judul kuis (nama materi atau nama paket ujian). */
function quiz_title(int $id): string
{
    global $materi, $exams;
    if (isset($materi[$id])) {
        return $materi[$id][0];
    }
    if (isset($exams[$id])) {
        return $exams[$id][0];
    }
    $st = db()->prepare('SELECT name FROM materi WHERE id = ?'); // materi draft / sudah dihapus
    $st->execute([$id]);
    return $st->fetchColumn() ?: 'Materi #' . $id;
}

/** Id video YouTube dari berbagai bentuk link, atau null. */
function youtube_id(?string $url): ?string
{
    if (!$url) {
        return null;
    }
    if (preg_match('~(?:youtu\.be/|youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/))([A-Za-z0-9_-]{11})~', $url, $m)) {
        return $m[1];
    }
    return null;
}

// Paket langganan: key => [nama, harga per bulan, fitur, level]
// Level: 0 Free, 1 Lite (semua video tanpa iklan), 2 PRO (+ semua soal & pembahasan), 3 Expert (+ UTS/UAS)
$plans = [
    'lite'   => ['Premium Lite',   15000, ['Akses bebas semua teori dan video pembelajaran tanpa iklan'], 1],
    'pro'    => ['Premium PRO',    20000, ['Semua fitur Premium Lite', 'Latihan soal lengkap dengan pembahasan'], 2],
    'expert' => ['Premium Expert', 35000, ['Semua fitur Premium PRO', 'Package Siap UTS dan UAS'], 3],
];

// Metode pembayaran yang boleh dipilih (masih simulasi, belum ada payment gateway)
$payMethods = ['GoPay', 'OVO', 'Transfer bank'];

/*
 * Jadwal live teaching diatur admin (tabel live_sessions: tanggal, pengajar, topik, jam WIB).
 * Hanya baris yang punya pengajar yang dianggap jadwal. Satu tanggal = satu sesi.
 */
const LIVE_DURATION_MIN = 120; // perkiraan lama satu sesi live (untuk status "sedang live")
const LIVE_COLORS = ['#e2706d', '#5f7b8f', '#4a90e2', '#3d5a9a', '#8a6fd1', '#3f9e8f', '#d08a3c'];

/** Warna avatar pengajar (tetap sama untuk nama yang sama). */
function live_color(string $who): string
{
    return LIVE_COLORS[crc32(mb_strtolower(trim($who))) % count(LIVE_COLORS)];
}

/** Baris live_sessions -> data jadwal untuk PHP & JS. */
function live_row(array $r): array
{
    return [
        'date'  => $r['live_date'],
        'who'   => $r['teacher'],
        'topic' => $r['topic'],
        'time'  => str_replace(':', '.', substr($r['start_time'], 0, 5)), // '19.00'
        'color' => live_color($r['teacher']),
    ];
}

/** Semua jadwal live teaching dalam rentang tanggal (YYYY-MM-DD), urut tanggal. */
function live_schedule(string $from, string $to): array
{
    $st = db()->prepare('SELECT live_date, teacher, topic, start_time FROM live_sessions
                         WHERE teacher IS NOT NULL AND live_date BETWEEN ? AND ? ORDER BY live_date');
    $st->execute([$from, $to]);
    return array_map('live_row', $st->fetchAll());
}

/** Live teaching pada tanggal tertentu, atau null. $month = 1-12. */
function live_event(int $year, int $month, int $day): ?array
{
    if (!checkdate($month, $day, $year)) {
        return null;
    }
    $st = db()->prepare('SELECT live_date, teacher, topic, start_time FROM live_sessions WHERE live_date = ? AND teacher IS NOT NULL');
    $st->execute([sprintf('%04d-%02d-%02d', $year, $month, $day)]);
    $r = $st->fetch();
    return $r ? live_row($r) : null;
}

/**
 * Live teaching dari tanggal 'YYYY-MM-DD' (dipakai live.php & api/live.php), atau null kalau
 * tanggalnya tidak valid / tidak ada jadwal. Tambahan: label (tanggal bahasa Indonesia),
 * start (unix time mulai), status: 'upcoming' | 'live' | 'done'.
 */
function live_from_date(string $date): ?array
{
    $tz = new DateTimeZone('Asia/Jakarta'); // jam jadwal dalam WIB
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $tz);
    if (!$d || $d->format('Y-m-d') !== $date) {
        return null;
    }
    $ev = live_event((int)$d->format('Y'), (int)$d->format('n'), (int)$d->format('j'));
    if (!$ev) {
        return null;
    }
    [$h, $i] = array_map('intval', explode('.', $ev['time']));
    $start = $d->setTime($h, $i)->getTimestamp();
    $now = time();

    $days   = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    $months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    return $ev + [
        'label'  => $days[(int)$d->format('w')] . ', ' . $d->format('j') . ' ' . $months[(int)$d->format('n') - 1] . ' ' . $d->format('Y'),
        'start'  => $start,
        'status' => $now < $start ? 'upcoming' : ($now < $start + LIVE_DURATION_MIN * 60 ? 'live' : 'done'),
    ];
}
