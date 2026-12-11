<?php
/**
 * Bijakun - upload video atau PDF materi per potongan (khusus admin)
 * Cloudflare membatasi satu request maks 100 MB, jadi file dikirim per potongan UPLOAD_CHUNK byte.
 *
 *   start  (JSON)  {materi, size, name, kind?}   -> {upload, chunk}   kind: video (default) | pdf
 *                  {live, size, name, kind: 'live'}                    video Live Teaching (live = YYYY-MM-DD)
 *   chunk  (raw)   ?action=chunk&upload=..&offset=..   body = isi potongan
 *   finish (JSON)  {upload, duration}           -> file dipindah ke VIDEO_DIR & dipasang ke materi
 *   cancel (JSON)  {upload}
 */
require_once __DIR__ . '/../includes/api.php';

if (!$user['admin']) {
    respond(false, 'Khusus admin.', [], 403);
}

const UPLOAD_CHUNK = 4 * 1024 * 1024; // di bawah batas body nginx & post_max_size PHP (8 MB)

$dir = rtrim(VIDEO_DIR, '/\\');
$tmpDir = $dir . '/tmp';
if (!is_dir($tmpDir) && !@mkdir($tmpDir, 0750, true)) {
    respond(false, 'Folder video di server belum siap.', [], 500);
}

/** Data upload yang sedang berjalan (disimpan di session). */
function upload_state(string $id): array
{
    $u = $_SESSION['uploads'][$id] ?? null;
    if (!$u || !preg_match('/^[a-f0-9]{32}$/', $id)) {
        respond(false, 'Upload tidak ditemukan. Ulangi dari awal.', [], 404);
    }
    return $u;
}

switch ($action) {
    case 'start':
        $mid  = (int)($in['materi'] ?? 0);
        $size = (int)($in['size'] ?? 0);
        $ext  = strtolower(pathinfo((string)($in['name'] ?? ''), PATHINFO_EXTENSION));
        $kind = in_array($in['kind'] ?? '', ['pdf', 'live', 'livepdf'], true) ? $in['kind'] : 'video';
        $liveDate = null;
        if ($kind === 'live' || $kind === 'livepdf') {
            // Video / PDF Live Teaching: dipasang ke tanggal jadwal, bukan ke materi
            $live = live_from_date((string)($in['live'] ?? ''));
            if (!$live) {
                respond(false, 'Jadwal live teaching tidak ditemukan.', [], 404);
            }
            $liveDate = $live['date'];
        } else {
            $st = db()->prepare('SELECT 1 FROM materi WHERE id = ?');
            $st->execute([$mid]);
            if (!$st->fetchColumn()) {
                respond(false, 'Materi tidak ditemukan.', [], 404);
            }
        }
        if ($kind === 'pdf' || $kind === 'livepdf') {
            if ($ext !== 'pdf') {
                respond(false, 'File materi harus berformat PDF.', [], 422);
            }
            if ($size <= 0 || $size > PDF_MAX_MB * 1024 * 1024) {
                respond(false, 'Ukuran PDF maksimal ' . PDF_MAX_MB . ' MB.', [], 422);
            }
        } else {
            if (!in_array($ext, ['mp4', 'webm'], true)) {
                respond(false, 'Format video harus MP4 atau WebM.', [], 422);
            }
            if ($size <= 0 || $size > VIDEO_MAX_MB * 1024 * 1024) {
                respond(false, 'Ukuran video maksimal ' . VIDEO_MAX_MB . ' MB.', [], 422);
            }
        }
        $free = @disk_free_space($dir);
        if ($free !== false && $free < $size + 1024 * 1024 * 1024) {
            respond(false, 'Ruang penyimpanan server tidak cukup.', [], 507);
        }
        // Bersihkan sisa upload lama (> 1 hari) yang tidak selesai
        foreach (glob($tmpDir . '/*.part') ?: [] as $old) {
            if (filemtime($old) < time() - 86400) {
                @unlink($old);
            }
        }
        $id = bin2hex(random_bytes(16));
        touch("$tmpDir/$id.part");
        $_SESSION['uploads'][$id] = ['materi' => $mid, 'live' => $liveDate, 'size' => $size, 'ext' => $ext, 'kind' => $kind, 'got' => 0];
        respond(true, '', ['upload' => $id, 'chunk' => UPLOAD_CHUNK]);

    case 'chunk':
        $id = (string)($in['upload'] ?? '');
        $u = upload_state($id);
        $offset = (int)($in['offset'] ?? -1);
        if ($offset !== $u['got']) {
            respond(false, 'Urutan potongan tidak cocok.', ['got' => $u['got']], 409);
        }
        $data = file_get_contents('php://input');
        $len = strlen($data);
        if ($len === 0 || $len > UPLOAD_CHUNK || $u['got'] + $len > $u['size']) {
            respond(false, 'Potongan tidak valid.', [], 422);
        }
        if (file_put_contents("$tmpDir/$id.part", $data, FILE_APPEND) !== $len) {
            respond(false, 'Gagal menulis file di server.', [], 500);
        }
        $_SESSION['uploads'][$id]['got'] = $u['got'] + $len;
        respond(true, '', ['got' => $u['got'] + $len]);

    case 'finish':
        $id = (string)($in['upload'] ?? '');
        $u = upload_state($id);
        $part = "$tmpDir/$id.part";
        if ($u['got'] !== $u['size'] || filesize($part) !== $u['size']) {
            respond(false, 'File belum lengkap.', [], 409);
        }
        // Cek isi file benar-benar video/PDF (bukan file lain yang diganti namanya)
        $head = file_get_contents($part, false, null, 0, 12);
        $isMp4  = substr($head, 4, 4) === 'ftyp';
        $isWebm = substr($head, 0, 4) === "\x1A\x45\xDF\xA3";
        $isPdf  = substr($head, 0, 5) === '%PDF-';
        if (($u['ext'] === 'mp4' && !$isMp4) || ($u['ext'] === 'webm' && !$isWebm) || ($u['ext'] === 'pdf' && !$isPdf)) {
            @unlink($part);
            unset($_SESSION['uploads'][$id]);
            respond(false, 'Isi file bukan ' . ($u['ext'] === 'pdf' ? 'PDF' : 'video ' . strtoupper($u['ext'])) . ' yang valid.', [], 422);
        }
        $kind = $u['kind'] ?? 'video';
        $isLive = $kind === 'live' || $kind === 'livepdf';
        $final = ($isLive ? 'live-' . str_replace('-', '', $u['live']) : 'm' . $u['materi'])
               . '-' . bin2hex(random_bytes(6)) . '.' . $u['ext'];
        if (!rename($part, "$dir/$final")) {
            respond(false, 'Gagal menyimpan file.', [], 500);
        }
        @chmod("$dir/$final", 0640);
        if ($kind === 'livepdf') {
            // Ganti PDF materi sesi live ini (file lama dihapus)
            $st = db()->prepare('SELECT pdf_file FROM live_sessions WHERE live_date = ?');
            $st->execute([$u['live']]);
            if ($old = $st->fetchColumn()) {
                @unlink("$dir/" . basename($old));
            }
            db()->prepare('UPDATE live_sessions SET pdf_file = ?, updated_by = ? WHERE live_date = ?')
                ->execute([$final, $user['id'], $u['live']]);
            unset($_SESSION['uploads'][$id]);
            respond(true, 'PDF materi sesi berhasil di-upload.', ['file' => $final]);
        }
        if ($kind === 'live') {
            // Ganti video live tanggal ini (file lama dihapus, link YouTube dilepas)
            $st = db()->prepare('SELECT video_file FROM live_sessions WHERE live_date = ?');
            $st->execute([$u['live']]);
            if ($old = $st->fetchColumn()) {
                @unlink("$dir/" . basename($old));
            }
            $dur = max(0, min(36000, (int)($in['duration'] ?? 0)));
            db()->prepare('INSERT INTO live_sessions (live_date, video_url, video_file, duration_sec, updated_by) VALUES (?, NULL, ?, ?, ?)
                           ON DUPLICATE KEY UPDATE video_url = NULL, video_file = VALUES(video_file),
                                                   duration_sec = VALUES(duration_sec), updated_by = VALUES(updated_by)')
                ->execute([$u['live'], $final, $dur, $user['id']]);
            unset($_SESSION['uploads'][$id]);
            respond(true, 'Video live teaching berhasil di-upload.', ['file' => $final]);
        }
        if (($u['kind'] ?? 'video') === 'pdf') {
            $st = db()->prepare('SELECT pdf_file FROM materi WHERE id = ?');
            $st->execute([$u['materi']]);
            if ($old = $st->fetchColumn()) {
                @unlink("$dir/" . basename($old));
            }
            db()->prepare('UPDATE materi SET pdf_file = ? WHERE id = ?')->execute([$final, $u['materi']]);
            unset($_SESSION['uploads'][$id]);
            respond(true, 'PDF materi berhasil di-upload.', ['file' => $final]);
        }
        // Hapus video lama materi ini
        $st = db()->prepare('SELECT video_file FROM materi WHERE id = ?');
        $st->execute([$u['materi']]);
        if ($old = $st->fetchColumn()) {
            @unlink("$dir/" . basename($old));
        }
        $dur = max(0, min(36000, (int)($in['duration'] ?? 0)));
        db()->prepare('UPDATE materi SET video_file = ?, video_url = NULL, duration_sec = ? WHERE id = ?')
            ->execute([$final, $dur, $u['materi']]);
        unset($_SESSION['uploads'][$id]);
        respond(true, 'Video berhasil di-upload.', ['file' => $final]);

    case 'cancel':
        $id = (string)($in['upload'] ?? '');
        if (preg_match('/^[a-f0-9]{32}$/', $id)) {
            @unlink("$tmpDir/$id.part");
            unset($_SESSION['uploads'][$id]);
        }
        respond(true);

    default:
        respond(false, 'Aksi tidak dikenal.', [], 400);
}
