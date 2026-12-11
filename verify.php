<?php
/**
 * Bijakun - verifikasi email dengan kode OTP (setelah daftar)
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/learning.php';
require_once __DIR__ . '/includes/otp.php';

$user = require_login(true);
if ($user['verified']) {
    redirect('index.php');
}
$uid = (int)$user['id'];

$error = $_SESSION['verify_flash'] ?? '';
$info  = '';
unset($_SESSION['verify_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        $error = 'Sesi formulir kedaluwarsa. Silakan coba lagi.';
    } elseif (($_POST['action'] ?? '') === 'resend') {
        $r = issue_code($uid, 'verify');
        $r['ok'] ? $info = 'Kode baru sudah dikirim.' : $error = $r['error'];
    } else {
        $err = check_code($uid, 'verify', (string)($_POST['code'] ?? ''));
        if ($err === null) {
            db()->prepare('UPDATE users SET email_verified_at = NOW() WHERE id = ?')->execute([$uid]);
            notify($uid, 'Selamat datang di Bijakun, ' . $user['name'] . '! Mulai dari video Persamaan Dasar Akuntansi.', 'video.php?m=1');
            redirect('index.php');
        }
        $error = $err;
    }
}
$wait = resend_wait($uid, 'verify');
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Verifikasi Email · Bijakun</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="icon" type="image/png" href="assets/img/favicon.png">
<link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
<link rel="stylesheet" href="<?= asset('assets/css/style.css') ?>">
</head>
<body data-page="verify">
<main class="login">
  <div class="panel login-card">
    <img class="logo-lg" src="assets/img/logo.png" alt="Bijakun" width="325" height="360">
    <h1 class="h">Cek emailmu</h1>
    <p class="muted">Kami mengirim kode 6 digit ke <b><?= e(mask_email($user['email'])) ?></b>.
      Tidak ada di kotak masuk? Cek folder <b>Spam</b>.</p>

    <form method="post" action="verify.php" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="verify">
      <label>Kode verifikasi
        <input class="otp-input" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]*" maxlength="6" placeholder="••••••" required autofocus>
      </label>
      <p class="form-msg<?= $info && !$error ? ' ok' : '' ?>" role="alert"><?= e($error ?: $info) ?></p>
      <button class="btn" type="submit">Verifikasi</button>
    </form>

    <form method="post" action="verify.php" class="resend-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="resend">
      <button class="link-btn" type="submit" id="resendBtn" data-wait="<?= $wait ?>">Kirim ulang kode</button>
    </form>

    <form method="post" action="logout.php">
      <?= csrf_field() ?>
      <input type="hidden" name="next" value="register.php">
      <p class="muted">Salah email? <button class="link-btn" type="submit">Keluar dan daftar ulang</button></p>
    </form>
  </div>
</main>
<script>
// Hitung mundur tombol "Kirim ulang kode"
(() => {
  const b = document.getElementById('resendBtn'); let s = +b.dataset.wait;
  const tick = () => { b.disabled = s > 0; b.textContent = s > 0 ? `Kirim ulang kode (${s})` : 'Kirim ulang kode'; if (s-- > 0) setTimeout(tick, 1000); };
  tick();
})();
</script>
</body>
</html>
