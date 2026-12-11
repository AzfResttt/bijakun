<?php
/**
 * Bijakun - Panel Admin Konten: tambah / edit satu materi, videonya, dan bank soalnya
 */
$page = 'admin-materi'; $nav = 'konten'; $title = 'Edit Materi';
$backTitle = 'Konten'; $backHref = 'admin-konten.php';
include __DIR__ . '/includes/header.php';

if (!$user['admin']) {
    echo '<div class="panel locked-panel"><h2 class="h">Halaman tidak ditemukan</h2><div class="row"><a class="btn" href="index.php">Ke beranda</a></div></div>';
    include __DIR__ . '/includes/footer.php';
    exit;
}

$id = (int)($_GET['id'] ?? 0);
$m = ['id' => 0, 'name' => '', 'teacher' => '', 'description' => '', 'is_free' => 0, 'published' => 0,
      'video_file' => null, 'video_url' => null, 'pdf_file' => null, 'duration_sec' => 0];
$questions = [];
if ($id) {
    $st = db()->prepare('SELECT * FROM materi WHERE id = ?');
    $st->execute([$id]);
    $m = $st->fetch();
    if (!$m) {
        echo '<div class="panel locked-panel"><h2 class="h">Materi tidak ditemukan</h2><div class="row"><a class="btn" href="admin-konten.php">Kembali</a></div></div>';
        include __DIR__ . '/includes/footer.php';
        exit;
    }
    $st = db()->prepare('SELECT id, question, options, answer_idx, explanation FROM questions WHERE materi_id = ? ORDER BY position, id');
    $st->execute([$id]);
    foreach ($st as $q) {
        $questions[] = ['id' => (int)$q['id'], 'q' => $q['question'], 'o' => json_decode($q['options'], true) ?: [],
                        'a' => (int)$q['answer_idx'], 'e' => $q['explanation']];
    }
}
$ytId = youtube_id($m['video_url']);
$bjExtra = ['admin' => ['materi' => (int)$m['id'], 'questions' => $questions, 'maxMb' => VIDEO_MAX_MB, 'pdfMaxMb' => PDF_MAX_MB]];
?>
<h1 class="page-title"><?= $id ? 'Edit materi' : 'Materi baru' ?></h1>

<div class="admin-edit">
  <section class="panel">
    <h2 class="h">Detail materi</h2>
    <form id="materiForm" class="admin-form" autocomplete="off">
      <label>Judul materi<input name="name" maxlength="80" value="<?= e($m['name']) ?>" required></label>
      <label>Pengajar<input name="teacher" maxlength="60" value="<?= e($m['teacher']) ?>" placeholder="mis. Nama Pengajar"></label>
      <label>Deskripsi<textarea name="description" rows="6" maxlength="5000" placeholder="Ringkasan isi video dan apa yang dipelajari"><?= e($m['description']) ?></textarea></label>
      <div class="checks">
        <label class="check"><input type="checkbox" name="published" <?= $m['published'] ? 'checked' : '' ?>> <span><b>Tayang</b><small>Matikan untuk menyimpan sebagai draft (hanya admin yang melihat).</small></span></label>
        <label class="check"><input type="checkbox" name="is_free" <?= $m['is_free'] ? 'checked' : '' ?>> <span><b>Gratis</b><small>Video & latihan bisa dibuka paket Free. Kalau mati, khusus Premium.</small></span></label>
      </div>
      <p class="form-msg" id="materiMsg" role="alert"></p>
      <div class="row-btns">
        <button class="btn" type="submit"><?= $id ? 'Simpan perubahan' : 'Buat materi' ?></button>
        <?php if ($id && $m['published']): ?><a class="btn ghost" href="video.php?m=<?= $id ?>" target="_blank">Lihat halaman video</a><?php endif; ?>
      </div>
    </form>
  </section>

  <?php if ($id): ?>
  <section class="panel">
    <h2 class="h">Video</h2>
    <div class="video-now" id="videoNow">
      <?php if ($m['video_file']): ?>
        <video src="media.php?m=<?= $id ?>" controls preload="metadata"></video>
        <p class="muted">File upload · durasi <?= sprintf('%d:%02d', intdiv((int)$m['duration_sec'], 60), (int)$m['duration_sec'] % 60) ?></p>
      <?php elseif ($ytId): ?>
        <div class="yt-frame"><iframe src="https://www.youtube-nocookie.com/embed/<?= e($ytId) ?>" title="Pratinjau YouTube" allowfullscreen></iframe></div>
        <p class="muted">YouTube · durasi <?= sprintf('%d:%02d', intdiv((int)$m['duration_sec'], 60), (int)$m['duration_sec'] % 60) ?></p>
      <?php else: ?>
        <p class="empty">Belum ada video. Upload file atau pakai link YouTube.</p>
      <?php endif; ?>
      <?php if ($m['video_file'] || $ytId): ?><button class="mini-btn" id="videoRemove" type="button">Hapus video</button><?php endif; ?>
    </div>

    <div class="seg video-tabs" role="tablist">
      <button type="button" class="on" data-vtab="upload" role="tab">Upload file</button>
      <button type="button" data-vtab="youtube" role="tab">Link YouTube</button>
    </div>

    <div data-vpane="upload">
      <p class="muted">MP4 atau WebM, maksimal <?= VIDEO_MAX_MB ?> MB. Video yang sudah ada akan diganti.</p>
      <label class="file-pick"><input type="file" id="videoFile" accept="video/mp4,video/webm"><span>Pilih file video…</span></label>
      <div class="upload-prog" id="uploadProg" hidden>
        <div class="bar"><i class="fill" id="uploadFill"></i></div>
        <span id="uploadText">0%</span>
        <button class="mini-btn" id="uploadCancel" type="button">Batal</button>
      </div>
    </div>

    <div data-vpane="youtube" hidden>
      <p class="muted">Upload video ke YouTube (boleh <i>Unlisted</i>), lalu tempel link-nya di sini.</p>
      <form id="ytForm" class="admin-form inline">
        <input name="url" placeholder="https://youtu.be/…" value="<?= e($m['video_url'] ?? '') ?>">
        <button class="btn small" type="submit">Pakai video ini</button>
      </form>
      <div id="ytProbe" hidden></div>
    </div>
    <p class="form-msg" id="videoMsg" role="alert"></p>
  </section>

  <section class="panel">
    <h2 class="h">Materi PDF</h2>
    <div class="video-now">
      <?php if ($m['pdf_file']): ?>
        <a class="btn ghost" href="media.php?m=<?= $id ?>&amp;f=pdf" target="_blank" rel="noopener">Buka PDF sekarang</a>
        <button class="mini-btn" id="pdfRemove" type="button">Hapus PDF</button>
      <?php else: ?>
        <p class="empty">Belum ada PDF. Siswa akan melihat tombol "Baca materi (PDF)" di halaman video setelah PDF di-upload.</p>
      <?php endif; ?>
    </div>
    <p class="muted">Format PDF, maksimal <?= PDF_MAX_MB ?> MB. PDF yang sudah ada akan diganti.</p>
    <label class="file-pick"><input type="file" id="pdfFile" accept="application/pdf,.pdf"><span>Pilih file PDF…</span></label>
    <div class="upload-prog" id="pdfProg" hidden>
      <div class="bar"><i class="fill" id="pdfFill"></i></div>
      <span id="pdfText">0%</span>
    </div>
    <p class="form-msg" id="pdfMsg" role="alert"></p>
  </section>

  <section class="panel admin-questions">
    <div class="card-head"><h2 class="h">Soal latihan</h2><span class="muted" id="qCount"></span></div>
    <ol class="q-admin-list" id="qList"></ol>

    <form id="qForm" class="admin-form q-form" autocomplete="off">
      <h3 id="qFormTitle">Tambah soal</h3>
      <label>Pertanyaan<textarea name="question" rows="3" maxlength="1000" required></textarea></label>
      <fieldset class="opts-edit">
        <legend>Pilihan jawaban <small>(isi 2–4, tandai yang benar)</small></legend>
        <?php foreach (['A', 'B', 'C', 'D'] as $k => $L): ?>
          <label class="opt-row"><input type="radio" name="answer_idx" value="<?= $k ?>" aria-label="Jawaban benar <?= $L ?>"><b><?= $L ?></b><input name="opt<?= $k ?>" maxlength="300" placeholder="Pilihan <?= $L ?>"></label>
        <?php endforeach; ?>
      </fieldset>
      <label>Pembahasan <small class="muted">(tampil untuk paket PRO ke atas)</small><textarea name="explanation" rows="3" maxlength="2000"></textarea></label>
      <p class="form-msg" id="qMsg" role="alert"></p>
      <div class="row-btns">
        <button class="btn" type="submit" id="qSubmit">Tambah soal</button>
        <button class="btn ghost" type="button" id="qCancel" hidden>Batal edit</button>
      </div>
    </form>
  </section>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
