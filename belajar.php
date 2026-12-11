<?php
$page = 'belajar'; $nav = 'belajar'; $title = 'Belajar';
include __DIR__ . '/includes/header.php';

$lists = [
    ['Latihan Soal',    'l', 'latihan.php', 'yellow', 'exam'],
    ['Materi & Video',  't', 'video.php',   'blue',   'play'],
];
?>
<div class="two">
  <?php foreach ($lists as [$heading, $type, $href, $tone, $ic]): ?>
  <section class="panel list-panel" data-list>
    <h2 class="pill center"><?= $heading ?></h2>
    <label class="search">
      <input type="search" placeholder="Cari materi…" aria-label="Cari <?= $heading ?>" data-filter>
      <?= icon('search') ?>
    </label>
    <div class="items">
      <?php foreach ($materi as $id => $m):
        $locked = $type === 't' ? !can_watch($access, $id) : !can_practice($access, $id); ?>
        <a class="item <?= $tone ?><?= $locked ? ' locked' : '' ?>" href="<?= $href ?>?m=<?= $id ?>" data-name="<?= e(mb_strtolower($m[0])) ?>" data-prog="<?= $id ?>:<?= $type ?>">
          <span class="fold"><?= icon($locked ? 'lock' : $ic) ?></span>
          <span class="grow"><span class="name"><?= e($m[0]) ?></span><?php if ($locked): ?><small class="lock-note">Buka dengan paket Premium</small><?php else: ?><span class="bar"><i class="fill"></i></span><?php endif; ?></span>
          <?php if ($locked): ?><b class="tag-premium">Premium</b><?php else: ?><b class="pct">0%</b><?php endif; ?>
        </a>
      <?php endforeach; ?>
      <p class="empty" hidden>Tidak ada materi yang cocok. Coba kata kunci lain.</p>
    </div>
  </section>
  <?php endforeach; ?>
</div>

<section class="panel exams">
  <div class="card-head">
    <h2 class="h"><?= icon('exam') ?> Paket Siap UTS & UAS</h2>
    <?php if (!$access['exam']): ?><a class="btn small" href="langganan.php">Khusus Premium Expert</a><?php endif; ?>
  </div>
  <div class="exam-grid">
    <?php foreach ($exams as $id => [$name, $ids, $desc]): ?>
      <a class="exam-card<?= $access['exam'] ? '' : ' locked' ?>" href="latihan.php?m=<?= $id ?>" data-prog-exam="<?= $id ?>">
        <span class="fold"><?= icon($access['exam'] ? 'exam' : 'lock') ?></span>
        <span><b><?= e($name) ?></b><small><?= e($desc) ?> <?= count($ids) * 2 ?> soal.</small></span>
      </a>
    <?php endforeach; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
