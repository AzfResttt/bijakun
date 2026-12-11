<?php
/**
 * Bijakun - kartu "kamu sedang masuk" untuk login.php & register.php.
 * Dipakai saat halaman itu dibuka padahal pengguna masih login, supaya mereka
 * bisa keluar lalu masuk/daftar dengan akun lain (bukan dialihkan diam-diam).
 *
 * Variabel yang dibutuhkan: $current (current_user()), $switchMode ('register' | 'login')
 */
require_once __DIR__ . '/otp.php'; // mask_email()
$isRegister = $switchMode === 'register';
$title = $isRegister ? 'Daftar' : 'Masuk';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $title ?> · Bijakun</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="icon" type="image/png" href="assets/img/favicon.png">
<link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
<link rel="stylesheet" href="<?= asset('assets/css/style.css') ?>">
</head>
<body data-page="switch">
<main class="login">
  <div class="panel login-card">
    <img class="logo-lg" src="assets/img/logo.png" alt="Bijakun" width="325" height="360">
    <h1 class="h">Kamu sedang masuk</h1>
    <p class="muted">Saat ini kamu masuk sebagai <b><?= e($current['name']) ?></b> (<?= e(mask_email($current['email'])) ?>).
      <?= $isRegister ? 'Untuk membuat akun baru, keluar dulu dari akun ini.' : 'Untuk masuk dengan akun lain, keluar dulu dari akun ini.' ?></p>
    <form method="post" action="logout.php" class="switch-form">
      <?= csrf_field() ?>
      <input type="hidden" name="next" value="<?= $isRegister ? 'register.php' : 'login.php' ?>">
      <button class="btn" type="submit"><?= $isRegister ? 'Keluar & buat akun baru' : 'Keluar & masuk dengan akun lain' ?></button>
    </form>
    <p class="muted"><a class="link-alt" href="<?= $current['verified'] ? 'index.php' : 'verify.php' ?>">
      <?= $current['verified'] ? 'Lanjut sebagai ' . e($current['name']) : 'Lanjutkan verifikasi email' ?></a></p>
  </div>
</main>
</body>
</html>
<?php exit;
