<?php
/**
 * Bijakun - Sertifikat kelulusan
 * Syarat (cert_requirements): semua video materi selesai, latihan tiap materi >= CERT_MIN_SCORE,
 * Simulasi UAS >= CERT_MIN_SCORE. Setelah terbit, sertifikat bisa dicetak / disimpan PDF dari browser
 * dan dicek keasliannya oleh siapa saja lewat cek-sertifikat.php?kode=...
 */
$page = 'sertifikat'; $nav = 'statistik'; $title = 'Sertifikat';
$backTitle = 'Sertifikat'; $backHref = 'statistik.php';
include __DIR__ . '/includes/header.php';

$uid  = (int)$user['id'];
$cert = user_certificate($uid);
$req  = cert_requirements($uid);
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || BEHIND_PROXY ? 'https' : 'http';
$verifyUrl = $cert ? $scheme . '://' . $_SERVER['HTTP_HOST'] . '/cek-sertifikat.php?kode=' . $cert['code'] : '';
?>
<?php if ($cert): ?>
  <div class="cert-wrap">
    <article class="cert" aria-label="Sertifikat kelulusan">
      <img class="cert-logo" src="assets/img/logo.png" alt="Bijakun" width="325" height="360">
      <p class="cert-kicker">Sertifikat Kelulusan</p>
      <p class="cert-given">diberikan kepada</p>
      <h1 class="cert-name"><?= e($cert['name']) ?></h1>
      <p class="cert-text">telah menyelesaikan seluruh materi <b>Dasar Akuntansi</b> di Bijakun, lulus latihan setiap materi,
        dan meraih nilai <b><?= (int)$cert['score'] ?></b> pada Simulasi UAS.</p>
      <div class="cert-foot">
        <span><small>Tanggal terbit</small><b><?= e(tanggal_id($cert['issued_at'])) ?></b></span>
        <span class="cert-seal" aria-hidden="true"><?= icon('star') ?></span>
        <span><small>Kode sertifikat</small><b><?= e($cert['code']) ?></b></span>
      </div>
      <p class="cert-verify">Cek keaslian: <?= e($verifyUrl) ?></p>
    </article>
    <div class="cert-actions">
      <button class="btn" type="button" id="certPrint">Cetak / simpan PDF</button>
      <button class="btn ghost" type="button" id="certCopy" data-url="<?= e($verifyUrl) ?>">Salin link verifikasi</button>
    </div>
  </div>
<?php else: ?>
  <section class="panel cert-req">
    <span class="lock-badge"><?= icon('trophy') ?></span>
    <h1 class="h">Raih Sertifikat Bijakun</h1>
    <p class="muted">Selesaikan tiga syarat di bawah, lalu terbitkan sertifikat kelulusanmu. Sertifikat bisa dicetak dan dicek keasliannya lewat kode unik.</p>
    <ul class="req-list">
      <?php foreach ($req['items'] as [$label, $done, $detail, $link]): ?>
        <li class="<?= $done ? 'ok' : '' ?>">
          <span class="req-ic"><?= $done ? '✓' : '' ?></span>
          <span><b><?= e($label) ?></b><small><?= e($detail) ?></small></span>
          <?php if (!$done): ?><a class="mini-btn" href="<?= e($link) ?>">Kerjakan</a><?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php if (!$access['exam']): ?>
      <p class="ban-note">Simulasi UAS khusus <?= e($plans['expert'][0]) ?>. <a class="link-alt" href="langganan.php">Lihat paket</a></p>
    <?php endif; ?>
    <button class="btn" type="button" id="certIssue"<?= $req['eligible'] ? '' : ' disabled' ?>>
      <?= $req['eligible'] ? 'Terbitkan sertifikat' : 'Selesaikan semua syarat dulu' ?></button>
  </section>
<?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
