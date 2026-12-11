<?php
/**
 * Bijakun - API Panel Admin Konten (khusus admin)
 * action:
 *   materi_save    {id?, name, teacher, description, is_free, published}  -> {id}
 *   materi_delete  {id}
 *   materi_move    {id, dir: -1|1}
 *   video_url      {id, url, duration}    pakai video YouTube
 *   video_remove   {id}
 *   pdf_remove     {id}
 *   question_save  {id?, materi_id, question, options[], answer_idx, explanation} -> {id}
 *   question_delete{id}
 *   question_move  {id, dir: -1|1}
 * Upload file video & PDF ada di api/upload.php.
 */
require_once __DIR__ . '/../includes/api.php';

if (!$user['admin']) {
    respond(false, 'Khusus admin.', [], 403);
}

function text_in(array $in, string $key, int $max, bool $required = true): string
{
    $v = trim(str_replace("\r\n", "\n", (string)($in[$key] ?? '')));
    if ($required && $v === '') {
        respond(false, 'Kolom "' . $key . '" wajib diisi.', ['field' => $key], 422);
    }
    if (mb_strlen($v) > $max) {
        respond(false, 'Kolom "' . $key . '" maksimal ' . $max . ' karakter.', ['field' => $key], 422);
    }
    return $v;
}

function materi_exists(int $id): bool
{
    $st = db()->prepare('SELECT 1 FROM materi WHERE id = ?');
    $st->execute([$id]);
    return (bool)$st->fetchColumn();
}

/** Hapus file lama milik materi (kalau ada). $col: video_file atau pdf_file. */
function drop_video_file(int $id, string $col = 'video_file'): void
{
    $col = $col === 'pdf_file' ? 'pdf_file' : 'video_file';
    $st = db()->prepare("SELECT $col FROM materi WHERE id = ?");
    $st->execute([$id]);
    $f = $st->fetchColumn();
    if ($f) {
        @unlink(rtrim(VIDEO_DIR, '/\\') . '/' . basename($f));
    }
}

/** Tukar posisi baris dengan tetangganya. $scope membatasi (mis. soal dalam satu materi). */
function move_row(string $table, int $id, int $dir, string $scopeCol = '', int $scopeVal = 0): void
{
    $where = $scopeCol ? "WHERE $scopeCol = " . (int)$scopeVal : '';
    $ids = db()->query("SELECT id FROM $table $where ORDER BY position, id")->fetchAll(PDO::FETCH_COLUMN);
    $ids = array_map('intval', $ids);
    $i = array_search($id, $ids, true);
    $j = $i === false ? false : $i + ($dir < 0 ? -1 : 1);
    if ($i === false || $j < 0 || $j >= count($ids)) {
        return;
    }
    [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
    $up = db()->prepare("UPDATE $table SET position = ? WHERE id = ?");
    foreach ($ids as $pos => $rid) {
        $up->execute([$pos + 1, $rid]);
    }
}

$id = (int)($in['id'] ?? 0);

switch ($action) {
    case 'materi_save':
        $name    = text_in($in, 'name', 80);
        $teacher = text_in($in, 'teacher', 60, false);
        $desc    = text_in($in, 'description', 5000, false);
        $free    = empty($in['is_free']) ? 0 : 1;
        $pub     = empty($in['published']) ? 0 : 1;
        if ($id) {
            if (!materi_exists($id)) {
                respond(false, 'Materi tidak ditemukan.', [], 404);
            }
            db()->prepare('UPDATE materi SET name = ?, teacher = ?, description = ?, is_free = ?, published = ? WHERE id = ?')
                ->execute([$name, $teacher, $desc, $free, $pub, $id]);
            respond(true, 'Materi disimpan.', ['id' => $id]);
        }
        $pos = (int)db()->query('SELECT COALESCE(MAX(position), 0) + 1 FROM materi')->fetchColumn();
        db()->prepare('INSERT INTO materi (position, name, teacher, description, is_free, published) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$pos, $name, $teacher, $desc, $free, $pub]);
        respond(true, 'Materi dibuat.', ['id' => (int)db()->lastInsertId()]);

    case 'materi_delete':
        if (!materi_exists($id)) {
            respond(false, 'Materi tidak ditemukan.', [], 404);
        }
        drop_video_file($id);
        drop_video_file($id, 'pdf_file');
        db()->prepare('DELETE FROM materi WHERE id = ?')->execute([$id]); // soal ikut terhapus (cascade)
        respond(true, 'Materi dihapus.');

    case 'materi_move':
        move_row('materi', $id, (int)($in['dir'] ?? 1));
        respond(true);

    case 'video_url':
        if (!materi_exists($id)) {
            respond(false, 'Materi tidak ditemukan.', [], 404);
        }
        $url = trim((string)($in['url'] ?? ''));
        if (!youtube_id($url)) {
            respond(false, 'Link YouTube tidak dikenali. Contoh: https://youtu.be/xxxxxxxxxxx', ['field' => 'url'], 422);
        }
        $dur = max(0, min(36000, (int)($in['duration'] ?? 0)));
        drop_video_file($id);
        db()->prepare('UPDATE materi SET video_url = ?, video_file = NULL, duration_sec = ? WHERE id = ?')
            ->execute([$url, $dur, $id]);
        respond(true, 'Video YouTube disimpan.');

    case 'video_remove':
        drop_video_file($id);
        db()->prepare('UPDATE materi SET video_url = NULL, video_file = NULL, duration_sec = 0 WHERE id = ?')->execute([$id]);
        respond(true, 'Video dihapus dari materi.');

    case 'pdf_remove':
        drop_video_file($id, 'pdf_file');
        db()->prepare('UPDATE materi SET pdf_file = NULL WHERE id = ?')->execute([$id]);
        respond(true, 'PDF dihapus dari materi.');

    case 'question_save':
        $mid = (int)($in['materi_id'] ?? 0);
        $q   = text_in($in, 'question', 1000);
        $exp = text_in($in, 'explanation', 2000, false);
        $opts = array_values(array_filter(array_map(fn($o) => trim((string)$o), (array)($in['options'] ?? [])), fn($o) => $o !== ''));
        if (count($opts) < 2 || count($opts) > 4) {
            respond(false, 'Isi 2 sampai 4 pilihan jawaban.', ['field' => 'options'], 422);
        }
        foreach ($opts as $o) {
            if (mb_strlen($o) > 300) {
                respond(false, 'Setiap pilihan maksimal 300 karakter.', ['field' => 'options'], 422);
            }
        }
        $ans = (int)($in['answer_idx'] ?? -1);
        if ($ans < 0 || $ans >= count($opts)) {
            respond(false, 'Pilih jawaban yang benar.', ['field' => 'answer_idx'], 422);
        }
        $json = json_encode($opts, JSON_UNESCAPED_UNICODE);
        if ($id) {
            $st = db()->prepare('UPDATE questions SET question = ?, options = ?, answer_idx = ?, explanation = ? WHERE id = ?');
            $st->execute([$q, $json, $ans, $exp, $id]);
            respond(true, 'Soal disimpan.', ['id' => $id]);
        }
        if (!materi_exists($mid)) {
            respond(false, 'Materi tidak ditemukan.', [], 404);
        }
        $st = db()->prepare('SELECT COALESCE(MAX(position), 0) + 1 FROM questions WHERE materi_id = ?');
        $st->execute([$mid]);
        db()->prepare('INSERT INTO questions (materi_id, position, question, options, answer_idx, explanation) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$mid, (int)$st->fetchColumn(), $q, $json, $ans, $exp]);
        respond(true, 'Soal ditambahkan.', ['id' => (int)db()->lastInsertId()]);

    case 'question_delete':
        db()->prepare('DELETE FROM questions WHERE id = ?')->execute([$id]);
        respond(true, 'Soal dihapus.');

    case 'question_move':
        $st = db()->prepare('SELECT materi_id FROM questions WHERE id = ?');
        $st->execute([$id]);
        if ($mid = (int)$st->fetchColumn()) {
            move_row('questions', $id, (int)($in['dir'] ?? 1), 'materi_id', $mid);
        }
        respond(true);

    default:
        respond(false, 'Aksi tidak dikenal.', [], 400);
}
