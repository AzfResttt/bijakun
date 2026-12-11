<?php
$page = 'langganan'; $nav = 'dashboard'; $title = 'Paket Langganan';
include __DIR__ . '/includes/header.php';
?>
<section class="pricing-wrap">
  <div class="pricing-head">
    <div class="pricing-title">
      <h2 class="h">Pilih Paket Premium</h2>
      <p class="muted">Paket tahunan cukup bayar 10 bulan.</p>
    </div>
    <div class="switch" role="group" aria-label="Periode tagihan">
      <button type="button" class="on" data-period="1">Bulanan</button>
      <button type="button" data-period="12">Tahunan <small>hemat 2 bulan</small></button>
    </div>
  </div>

  <div class="pricing">
    <?php foreach ($plans as $key => [$name, $price, $features]): ?>
      <article class="tier<?= $key === 'pro' ? ' popular' : '' ?>" data-plan="<?= $key ?>" data-price="<?= $price ?>">
        <?php if ($key === 'pro'): ?><span class="tier-badge">Paling populer</span><?php endif; ?>
        <h3 class="serif"><small>Premium</small><?= htmlspecialchars(trim(str_replace('Premium', '', $name))) ?></h3>
        <ul>
          <?php foreach ($features as $f): ?><li><?= htmlspecialchars($f) ?></li><?php endforeach; ?>
        </ul>
        <div class="price"><span class="cur">Rp</span><strong class="serif" data-amount><?= number_format($price, 0, ',', '.') ?></strong><span data-unit>/ bulan</span></div>
        <button class="btn" type="button" data-choose="<?= $key ?>">Pilih paket</button>
        <span class="active-tag" hidden>Paket aktif</span>
      </article>
    <?php endforeach; ?>
  </div>
</section>
<?php
$bjExtra = ['payMethods' => $payMethods];
include __DIR__ . '/includes/footer.php';
?>
