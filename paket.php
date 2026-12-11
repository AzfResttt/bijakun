<?php
/**
 * Bijakun - Paket Saya: paket aktif, sisa masa berlaku, fitur yang terbuka, riwayat langganan.
 * Pengingat "paket hampir habis" dikirim otomatis lewat notifikasi (sync_plan_expiry_notification).
 */
$page = 'paket'; $nav = 'pengaturan'; $title = 'Paket Saya';
$backTitle = 'Paket Saya'; $backHref = 'pengaturan.php';
include __DIR__ . '/includes/header.php';

$uid  = (int)$user['id'];
$plan = current_plan($uid);
$hist = subscription_history($uid);
$statusLabel = ['active' => 'Aktif', 'replaced' => 'Diganti', 'cancelled' => 'Dibatalkan', 'expired' => 'Berakhir'];

// Fitur per level paket (urutan sama dengan $plans di content.php)
$features = [
    ['Semua video materi tanpa iklan', 1],
    ['Latihan soal lengkap + pembahasan', 2],
    ['Paket Siap UTS & UAS', 3],
    ['Live Teaching: video, PDF & komentar', 3],
    ['Sertifikat kelulusan', 3],
];
$level = $access['level'];
?>
<div class="paket">
  <section class="panel paket-now">
    <?php if ($plan):
      $start = strtotime($hist[0]['started'] ?? 'now');
      $end   = strtotime($plan['expires']);
      $left  = max(0, (int)ceil(($end - time()) / 86400));
      $used  = $end > $start ? min(100, max(0, (int)round((time() - $start) / ($end - $start) * 100))) : 100;
      $soon  = $left <= PLAN_REMIND_DAYS; ?>
      <span class="live-badge <?= $soon ? 'is-live' : '' ?>"><?= $soon ? 'Segera berakhir' : 'Aktif' ?></span>
      <h1 class="h"><?= e($plan['name']) ?></h1>
      <p class="muted"><?= $plan['months'] === 12 ? 'Tahunan' : 'Bulanan' ?> · Rp<?= number_format($plan['price'], 0, ',', '.') ?> · via <?= e($plan['via']) ?></p>
      <div class="paket-left">
        <strong><?= $left ?></strong><span>hari lagi<br><small>berlaku sampai <?= e(tanggal_id($plan['expires'])) ?></small></span>
      </div>
      <div class="bar paket-bar"><i class="fill" style="width:<?= 100 - $used ?>%"></i></div>
      <div class="row">
        <a class="btn" href="langganan.php"><?= $soon ? 'Perpanjang sekarang' : 'Ganti / perpanjang paket' ?></a>
      </div>
    <?php else: ?>
      <span class="live-badge is-done">Free</span>
      <h1 class="h">Kamu memakai paket Free</h1>
      <p class="muted">Upgrade untuk membuka semua video, latihan lengkap, Live Teaching, dan sertifikat.</p>
      <div class="row"><a class="btn" href="langganan.php">Lihat paket Premium</a></div>
    <?php endif; ?>
  </section>

  <section class="panel paket-feat">
    <h2 class="h">Yang terbuka untukmu</h2>
    <ul class="feat-list">
      <?php foreach ($features as [$label, $need]): $ok = $level >= $need; ?>
        <li class="<?= $ok ? 'ok' : 'no' ?>"><span><?= $ok ? '✓' : icon('lock') ?></span><?= e($label) ?>
          <?php if (!$ok): ?><small><?= e(array_values($plans)[$need - 1][0]) ?></small><?php endif; ?></li>
      <?php endforeach; ?>
    </ul>
  </section>

  <section class="panel paket-hist">
    <div class="card-head"><h2 class="h">Riwayat langganan</h2><span class="muted"><?= count($hist) ?> transaksi</span></div>
    <?php if (!$hist): ?>
      <p class="empty">Belum ada riwayat langganan.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="hist">
          <thead><tr><th>Tanggal</th><th>Paket</th><th>Periode</th><th>Harga</th><th>Metode</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach ($hist as $h): ?>
              <tr>
                <td><?= e(date('j M Y', strtotime($h['started']))) ?></td>
                <td><?= e($h['name']) ?></td>
                <td><?= $h['months'] === 12 ? '1 tahun' : '1 bulan' ?></td>
                <td>Rp<?= number_format($h['price'], 0, ',', '.') ?></td>
                <td><?= e($h['method']) ?></td>
                <td><span class="st st-<?= e($h['status']) ?>"><?= e($statusLabel[$h['status']] ?? $h['status']) ?></span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <p class="muted small-note">Pembayaran masih simulasi (belum terhubung payment gateway).</p>
    <?php endif; ?>
  </section>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
