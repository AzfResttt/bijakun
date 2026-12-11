<?php
require_once __DIR__ . '/includes/data.php';
$mid = isset($_GET['m']) ? (int)$_GET['m'] : 1;
if (!isset($materi[$mid])) { $mid = (int)array_key_first($materi); }
if (!$mid) { header('Location: belajar.php'); exit; }
$m = $materi[$mid];

$page = 'video'; $nav = 'belajar'; $title = $m[0];
$backTitle = 'Video'; $backHref = 'belajar.php';
include __DIR__ . '/includes/header.php';

$canWatch = can_watch($access, $mid);
if ($canWatch) {
    // Titik awal penghitungan waktu tonton (dipakai api/progress.php)
    $_SESSION['video_beat'][$mid] = time();
}
?>
<?php if (!$canWatch): ?>
  <?= locked_panel($m[0], required_plan('video', $mid), 'belajar.php') ?>
<?php else: ?>
<div class="panel video-panel" data-materi="<?= $mid ?>">
  <aside class="video-info">
    <div class="chip big"><?= e($m[1]) ?></div>
    <div class="chip topic"><span class="fold"><?= icon('folder') ?></span><span><?= e($m[0]) ?></span></div>
    <div class="desc"><?= nl2br(e($m[3])) ?></div>
    <?php if ($materiInfo[$mid]['pdf_file']): ?>
      <a class="btn pdf-btn" href="media.php?m=<?= $mid ?>&amp;f=pdf" target="_blank" rel="noopener"><?= icon('book') ?>Baca materi (PDF)</a>
    <?php endif; ?>
  </aside>

  <section class="player">
    <?php if ($access['ads']): ?>
      <a class="ad-banner" href="langganan.php">
        <small>Iklan</small>
        <span>Belajar tanpa iklan dan buka semua materi dengan <b>Premium</b>, mulai Rp<?= number_format(min(array_column($plans, 1)), 0, ',', '.') ?>/bulan.</span>
      </a>
    <?php endif; ?>
    <?php
      // Sumber video diatur admin di Panel Konten: file upload, YouTube, atau belum ada
      $info = $materiInfo[$mid];
      $yt = youtube_id($info['video_url']);
      $mode = $info['video_file'] ? 'file' : ($yt ? 'youtube' : 'none');
    ?>
    <div class="screen real" id="screen" data-mode="<?= $mode ?>" data-yt="<?= e($yt ?? '') ?>">
      <?php if ($mode === 'file'): ?>
        <video id="vid" src="media.php?m=<?= $mid ?>" controls preload="metadata" playsinline controlslist="nodownload" disablepictureinpicture></video>
      <?php elseif ($mode === 'youtube'): ?>
        <div id="ytPlayer"></div>
      <?php else: ?>
        <div class="no-video">
          <span class="fold"><?= icon('play') ?></span>
          <b>Video segera hadir</b>
          <span>Video untuk materi ini sedang disiapkan. Sementara itu, baca ringkasannya dan coba latihan soalnya.</span>
        </div>
      <?php endif; ?>
    </div>

    <?php if ($mode !== 'none'): ?>
    <div class="watch-prog">
      <span>Progres menonton</span>
      <div class="bar"><i class="fill" id="watchFill"></i></div>
      <b id="watchPct">0%</b>
    </div>
    <?php endif; ?>

    <div class="after" id="after" hidden>
      <span>Video selesai. Uji pemahamanmu sekarang.</span>
      <a class="btn" href="latihan.php?m=<?= $mid ?>">Kerjakan latihan soal</a>
    </div>
  </section>
</div>
<?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
