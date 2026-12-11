<?php
// Tamu (belum login) melihat landing page; pengguna yang sudah login tetap ke Beranda.
require_once __DIR__ . '/includes/auth.php';
if (!current_user()) {
    require __DIR__ . '/landing.php';
    exit;
}

$page = 'dashboard'; $nav = 'dashboard'; $title = 'Beranda';
include __DIR__ . '/includes/header.php';
$next = next_live();
?>
<?php if ($next):
  $isLive = $next['status'] === 'live';
  $days = (int)round((strtotime($next['date']) - strtotime(date('Y-m-d'))) / 86400);
  $when = $isLive ? 'Sedang berlangsung' : ($days === 0 ? 'Hari ini' : ($days === 1 ? 'Besok' : "$days hari lagi")); ?>
<a class="panel next-live<?= $isLive ? ' is-on' : '' ?>" href="live.php?d=<?= e($next['date']) ?>">
  <span class="nl-av" style="background:<?= e($next['color']) ?>"><?= icon('play') ?></span>
  <span class="nl-body">
    <small><?= $isLive ? '● Live sekarang' : 'Live teaching berikutnya' ?> · <b><?= e($when) ?></b></small>
    <strong><?= e($next['topic']) ?></strong>
    <span><?= e($next['who']) ?> · <?= e($next['label']) ?>, <?= e($next['time']) ?> WIB</span>
  </span>
  <span class="nl-cta">
    <?php if (!$access['live'] && !$user['admin']): ?><small class="nl-lock"><?= icon('lock') ?> Premium Expert</small><?php endif; ?>
    <span class="btn small"><?= $isLive ? 'Gabung sekarang' : 'Lihat sesi' ?></span>
  </span>
</a>
<?php endif; ?>
<div class="dash">
  <section class="panel feature">
    <h2 class="pill" data-i18n="featured">Fitur Pilihan</h2>

    <a class="plan plan-free" href="langganan.php" aria-label="Lihat paket langganan">
      <h3 class="serif" style="color:var(--indigo)">Free</h3>
      <ul>
        <li>Teori dan video pembelajaran dasar dengan iklan</li>
        <li>Latihan soal terbatas</li>
      </ul>
    </a>

    <a class="plan plan-premium" href="langganan.php" aria-label="Upgrade ke Premium">
      <h3 class="serif" style="color:var(--orange)">Premium</h3>
      <ul>
        <li>Akses bebas semua teori dan video pembelajaran tanpa iklan</li>
        <li>Latihan soal lengkap dengan pembahasan</li>
        <li>Package Siap UTS dan UAS</li>
      </ul>
      <?php $myPlan = current_plan((int)$user['id']); ?>
      <span class="plan-cta"><?= $myPlan ? 'Paket kamu: ' . e($myPlan['name']) : 'Lihat paket Premium' ?></span>
    </a>
  </section>

  <section class="panel chart-card">
    <div class="card-head">
      <h2 class="h" data-i18n="performance">Grafik Performa</h2>
      <select id="range" class="select" aria-label="Rentang waktu">
        <option value="weekly">Mingguan</option>
        <option value="monthly">Bulanan</option>
      </select>
    </div>
    <div class="legend"><span><i style="background:#bcd6f7"></i>Teori</span><span><i style="background:#f6dc74"></i>Latihan Soal</span></div>
    <div id="chart" class="chart"></div>
  </section>

  <section class="panel practice">
    <h2 class="h" data-i18n="practice">Latihan Soal</h2>
    <?php foreach (array_slice($materi, 0, 3, true) as $id => $m): ?>
      <a class="item" href="latihan.php?m=<?= $id ?>" data-prog="<?= $id ?>:l">
        <span class="fold"><?= icon('folder') ?></span>
        <span class="grow"><span class="name"><?= htmlspecialchars($m[0]) ?></span><span class="bar"><i class="fill"></i></span></span>
        <b class="pct">0%</b>
      </a>
    <?php endforeach; ?>
  </section>

  <section class="panel board">
    <h2 class="h" data-i18n="leaderboard">Peringkat</h2>
    <ol class="pixel-board">
      <?php
        $medals = ['gold', 'silver', 'bronze'];
        $top = array_filter(leaderboard('all', (int)$user['id'], 3), fn($r) => $r['rank'] <= 3);
        foreach ($top as $r):
      ?>
        <li class="<?= $medals[$r['rank'] - 1] ?>"><?= icon('trophy') ?><span><?= e($r['name']) ?><?= $r['me'] ? ' (kamu)' : '' ?></span><b><?= number_format($r['xp'], 0, ',', '.') ?> XP</b></li>
      <?php endforeach; ?>
    </ol>
    <a class="link-more" href="statistik.php">Lihat semua peringkat</a>
  </section>
</div>
<?php
$bjExtra = ['chart' => chart_data((int)$user['id'])];
include __DIR__ . '/includes/footer.php';
?>
