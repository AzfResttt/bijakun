<?php
/**
 * Bijakun - cek keaslian sertifikat (publik, tanpa login): cek-sertifikat.php?kode=BJKXXXXXXXXX
 * Hanya menampilkan nama, nilai, dan tanggal terbit. Email / data lain tidak ditampilkan.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/learning.php';

$code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($_GET['kode'] ?? '')));
$cert = null;
if ($code !== '') {
    $st = db()->prepare('SELECT name, score, issued_at FROM certificates WHERE code = ?');
    $st->execute([$code]);
    $cert = $st->fetch() ?: null;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Cek Sertifikat · Bijakun</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="icon" type="image/png" href="assets/img/favicon.png">
<link rel="stylesheet" href="<?= asset('assets/css/style.css') ?>">
</head>
<body data-page="cek-sertifikat">
<main class="login">
  <div class="panel login-card verify-card">
    <a href="index.php"><img class="logo-lg" src="assets/img/logo.png" alt="Bijakun" width="325" height="360"></a>
    <h1 class="h">Cek Sertifikat</h1>
    <form method="get" class="verify-form">
      <input name="kode" value="<?= e($code) ?>" placeholder="Kode, mis. BJK7Q2M9XK4P" aria-label="Kode sertifikat" maxlength="20" autocomplete="off" required>
      <button class="btn" type="submit">Cek</button>
    </form>
    <?php if ($code !== '' && $cert): ?>
      <div class="verify-ok">
        <b>✓ Sertifikat asli</b>
        <p><strong><?= e($cert['name']) ?></strong> lulus Dasar Akuntansi di Bijakun dengan nilai Simulasi UAS
          <b><?= (int)$cert['score'] ?></b>, terbit <?= e(tanggal_id($cert['issued_at'])) ?>.</p>
      </div>
    <?php elseif ($code !== ''): ?>
      <div class="verify-bad"><b>Kode tidak ditemukan</b><p>Periksa lagi kodenya. Sertifikat Bijakun selalu diawali "BJK".</p></div>
    <?php endif; ?>
  </div>
</main>
</body>
</html>
