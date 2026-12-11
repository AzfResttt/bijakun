<?php
/**
 * Bijakun - Panel Admin Konten: daftar semua materi (termasuk draft)
 */
$page = 'admin-konten'; $nav = 'konten'; $title = 'Konten';
include __DIR__ . '/includes/header.php';

if (!$user['admin']) {
    echo '<div class="panel locked-panel"><h2 class="h">Halaman tidak ditemukan</h2><div class="row"><a class="btn" href="index.php">Ke beranda</a></div></div>';
    include __DIR__ . '/includes/footer.php';
    exit;
}

$rows = db()->query('SELECT m.id, m.name, m.teacher, m.video_file, m.video_url, m.duration_sec, m.is_free, m.published,
                            (SELECT COUNT(*) FROM questions q WHERE q.materi_id = m.id) AS soal
                     FROM materi m ORDER BY m.position, m.id')->fetchAll();
$fmt = fn($s) => $s ? sprintf('%d:%02d', intdiv($s, 60), $s % 60) : '';
?>
<h1 class="page-title">Konten</h1>

<section class="panel admin-panel">
  <div class="card-head">
    <div>
      <h2 class="h">Materi</h2>
      <p class="muted">Urutan di sini = urutan di halaman Belajar. Materi <b>Draft</b> hanya terlihat oleh admin.</p>
    </div>
    <a class="btn" href="admin-materi.php">+ Tambah materi</a>
  </div>

  <?php if (!$rows): ?><p class="empty">Belum ada materi. Tambahkan yang pertama.</p><?php endif; ?>
  <ol class="admin-list">
    <?php foreach ($rows as $i => $r): ?>
      <li data-id="<?= (int)$r['id'] ?>">
        <span class="order-btns">
          <button class="mini-btn" data-move="-1" type="button" aria-label="Naikkan" <?= $i === 0 ? 'disabled' : '' ?>>▲</button>
          <button class="mini-btn" data-move="1" type="button" aria-label="Turunkan" <?= $i === count($rows) - 1 ? 'disabled' : '' ?>>▼</button>
        </span>
        <span class="admin-main">
          <b><?= e($r['name']) ?></b>
          <small><?= e($r['teacher'] ?: 'Tanpa pengajar') ?> · <?= (int)$r['soal'] ?> soal ·
            <?php if ($r['video_file']): ?>Video upload <?= $fmt((int)$r['duration_sec']) ?>
            <?php elseif ($r['video_url']): ?>YouTube <?= $fmt((int)$r['duration_sec']) ?>
            <?php else: ?><span class="warn-text">Belum ada video</span><?php endif; ?></small>
        </span>
        <span class="badges">
          <span class="badge-pill <?= $r['published'] ? 'ok' : 'draft' ?>"><?= $r['published'] ? 'Tayang' : 'Draft' ?></span>
          <span class="badge-pill <?= $r['is_free'] ? 'free' : 'prem' ?>"><?= $r['is_free'] ? 'Gratis' : 'Premium' ?></span>
        </span>
        <span class="admin-acts">
          <a class="btn ghost small" href="admin-materi.php?id=<?= (int)$r['id'] ?>">Edit</a>
          <button class="mini-btn" data-del type="button">Hapus</button>
        </span>
      </li>
    <?php endforeach; ?>
  </ol>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
