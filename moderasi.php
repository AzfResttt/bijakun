<?php
/**
 * Bijakun - halaman moderasi (khusus admin)
 */
$page = 'moderasi'; $nav = 'moderasi'; $title = 'Moderasi';
include __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/moderation.php';

if (!$user['admin']) {
    echo '<div class="panel locked-panel"><h2 class="h">Halaman tidak ditemukan</h2><div class="row"><a class="btn" href="index.php">Ke beranda</a></div></div>';
    include __DIR__ . '/includes/footer.php';
    exit;
}

$labels = ['post' => 'Postingan', 'reply' => 'Balasan', 'chat' => 'Pesan chat', 'live' => 'Komentar live'];
$open = db()->query("SELECT target_type, target_id, COUNT(*) AS n, GROUP_CONCAT(DISTINCT reason SEPARATOR ', ') AS reasons,
                            MAX(created_at) AS last_at
                     FROM reports WHERE status = 'open'
                     GROUP BY target_type, target_id ORDER BY last_at DESC LIMIT 100")->fetchAll();
$banned = db()->query("SELECT id, name, email, banned_until FROM users WHERE banned_until > NOW() ORDER BY banned_until")->fetchAll();
?>
<h1 class="page-title">Moderasi</h1>

<div class="mod">
  <section class="panel">
    <div class="card-head"><h2 class="h">Laporan terbuka</h2><span class="muted"><?= count($open) ?> konten</span></div>
    <?php if (!$open): ?>
      <p class="empty">Tidak ada laporan. Komunitas aman 👍</p>
    <?php endif; ?>
    <?php foreach ($open as $r):
      $c = find_content($r['target_type'], (int)$r['target_id']); ?>
      <article class="mod-item" data-type="<?= e($r['target_type']) ?>" data-id="<?= (int)$r['target_id'] ?>" data-uid="<?= $c ? (int)$c['user_id'] : 0 ?>">
        <div class="mod-meta">
          <b><?= $labels[$r['target_type']] ?></b>
          <?php if ($c): ?>dari <b><?= e($c['author']) ?></b><?php endif; ?>
          · <?= (int)$r['n'] ?> laporan (<?= e($r['reasons']) ?>)
          <?php if ($c && $c['hidden']): ?><span class="tag-hidden">Disembunyikan</span><?php endif; ?>
        </div>
        <?php if ($c): ?>
          <blockquote class="mod-body"><?= nl2br(e($c['body'])) ?>
            <?php if ($c['image']): $src = 'media.php?' . ($r['target_type'] === 'post' ? 'pi' : 'ci') . '=' . (int)$r['target_id']; ?>
              <a class="mod-img" href="<?= $src ?>" target="_blank" rel="noopener"><img src="<?= $src ?>" alt="Gambar yang dilaporkan" loading="lazy"></a>
            <?php endif; ?>
          </blockquote>
          <div class="mod-acts">
            <button class="btn small" data-mod="delete" type="button">Hapus konten</button>
            <?php if ($c['hidden']): ?>
              <button class="btn ghost small" data-mod="unhide" type="button">Tampilkan lagi</button>
            <?php else: ?>
              <button class="btn ghost small" data-mod="dismiss" type="button">Abaikan laporan</button>
            <?php endif; ?>
            <span class="mod-ban">Blokir penulis:
              <button class="mini-btn" data-ban="1" type="button">1 hari</button>
              <button class="mini-btn" data-ban="7" type="button">7 hari</button>
              <button class="mini-btn" data-ban="0" type="button">Permanen</button>
            </span>
          </div>
        <?php else: ?>
          <p class="muted">Konten sudah dihapus.</p>
          <div class="mod-acts"><button class="btn ghost small" data-mod="dismiss" type="button">Tutup laporan</button></div>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
  </section>

  <section class="panel">
    <div class="card-head"><h2 class="h">Pengguna diblokir</h2></div>
    <?php if (!$banned): ?><p class="empty">Tidak ada pengguna yang diblokir.</p><?php endif; ?>
    <ul class="mod-banned">
      <?php foreach ($banned as $b): ?>
        <li data-uid="<?= (int)$b['id'] ?>">
          <span><b><?= e($b['name']) ?></b><small><?= e($b['email']) ?> · <?= strtotime($b['banned_until']) > strtotime('+5 years') ? 'permanen' : 'sampai ' . e(date('j M Y H:i', strtotime($b['banned_until']))) ?></small></span>
          <button class="btn ghost small" data-unban type="button">Buka blokir</button>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
