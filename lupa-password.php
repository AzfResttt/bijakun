<?php
/**
 * Bijakun - lupa password dengan kode OTP via email
 * Langkah 1: isi email (+ Turnstile) -> kode dikirim kalau email terdaftar
 * Langkah 2: isi kode + password baru
 * Pesan di langkah 1 selalu sama, supaya tidak bisa dipakai mengecek email mana yang terdaftar.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/learning.php';
require_once __DIR__ . '/includes/otp.php';

if (current_user()) {
    redirect('pengaturan.php');
}

$reset = $_SESSION['reset'] ?? null; // ['uid' => int|null, 'email' => string]
$step  = $reset ? 2 : 1;
$email = $reset['email'] ?? '';
$error = $info = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        $error = 'Sesi formulir kedaluwarsa. Silakan coba lagi.';
    } elseif ($action === 'request') {
        $email = trim((string)($_POST['email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Format email tidak valid.';
        } elseif (!turnstile_ok()) {
            $error = 'Verifikasi anti-bot gagal. Coba lagi.';
        } else {
            $st = db()->prepare('SELECT id FROM users WHERE email = ?');
            $st->execute([$email]);
            $uid = $st->fetchColumn();
            if ($uid) {
                issue_code((int)$uid, 'reset'); // hasil sengaja tidak ditampilkan
            }
            $_SESSION['reset'] = ['uid' => $uid ? (int)$uid : null, 'email' => $email];
            $step = 2;
            $info = 'Kalau email itu terdaftar, kode sudah dikirim. Cek kotak masuk dan folder Spam.';
        }
    } elseif ($action === 'resend' && $reset) {
        unset($_SESSION['reset']['tries']);
        if ($reset['uid']) {
            $r = issue_code($reset['uid'], 'reset');
            if (!$r['ok'] && $r['wait'] > 0 && $r['wait'] < 3600) {
                $error = $r['error'];
            }
        }
        $error = $error ?: '';
        $info  = $error ? '' : 'Kalau email itu terdaftar, kode baru sudah dikirim.';
    } elseif ($action === 'reset' && $reset) {
        $pass  = (string)($_POST['password'] ?? '');
        $pass2 = (string)($_POST['password2'] ?? '');
        if ($err = validate_password($pass)) {
            $error = $err;
        } elseif ($pass !== $pass2) {
            $error = 'Konfirmasi password tidak sama.';
        } elseif (!$reset['uid']) {
            // Email tidak terdaftar: jawab persis seperti kode salah (hitungan ikut berkurang)
            $tries = ($_SESSION['reset']['tries'] ?? 0) + 1;
            $_SESSION['reset']['tries'] = $tries;
            $left = OTP_MAX_TRIES - $tries;
            $error = $left > 0 ? "Kode salah. Sisa $left kali percobaan." : 'Kode salah terlalu sering. Minta kode baru.';
        } elseif ($err = check_code($reset['uid'], 'reset', (string)($_POST['code'] ?? ''))) {
            $error = $err;
        } else {
            // Kode benar: ganti password, buka kunci login, dan email dianggap terverifikasi
            db()->prepare('UPDATE users SET password_hash = ?, failed_logins = 0, locked_until = NULL,
                           email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?')
                ->execute([password_hash($pass, PASSWORD_DEFAULT), $reset['uid']]);
            notify($reset['uid'], 'Password akunmu baru saja diganti lewat "Lupa password". Kalau bukan kamu, segera hubungi admin.');
            unset($_SESSION['reset']);
            redirect('login.php?reset=1');
        }
    } elseif ($action === 'restart') {
        unset($_SESSION['reset']);
        redirect('lupa-password.php');
    }
}
$wait = ($step === 2 && !empty($_SESSION['reset']['uid'])) ? resend_wait($_SESSION['reset']['uid'], 'reset') : ($step === 2 ? OTP_RESEND_SEC : 0);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Lupa Password · Bijakun</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="icon" type="image/png" href="assets/img/favicon.png">
<link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
<link rel="stylesheet" href="<?= asset('assets/css/style.css') ?>">
</head>
<body data-page="lupa-password">
<main class="login">
  <div class="panel login-card">
    <img class="logo-lg" src="assets/img/logo.png" alt="Bijakun" width="325" height="360">
    <?php if ($step === 1): ?>
      <h1 class="h">Lupa password</h1>
      <p class="muted">Masukkan email akunmu. Kami akan mengirim kode untuk membuat password baru.</p>
      <form method="post" action="lupa-password.php" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="request">
        <label>Email<input name="email" type="email" value="<?= e($email) ?>" maxlength="120" autocomplete="email" required autofocus></label>
        <?= turnstile_widget() ?>
        <p class="form-msg" role="alert"><?= e($error) ?></p>
        <button class="btn" type="submit">Kirim kode</button>
      </form>
    <?php else: ?>
      <h1 class="h">Buat password baru</h1>
      <p class="muted">Kode dikirim ke <b><?= e(mask_email($email)) ?></b> kalau email itu terdaftar. Cek juga folder <b>Spam</b>.</p>
      <form method="post" action="lupa-password.php" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="reset">
        <label>Kode dari email
          <input class="otp-input" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]*" maxlength="6" placeholder="••••••" required autofocus>
        </label>
        <label>Password baru<input name="password" type="password" minlength="8" maxlength="72" placeholder="Minimal 8 karakter" autocomplete="new-password" required></label>
        <label>Ulangi password baru<input name="password2" type="password" maxlength="72" autocomplete="new-password" required></label>
        <p class="form-msg<?= $info && !$error ? ' ok' : '' ?>" role="alert"><?= e($error ?: $info) ?></p>
        <button class="btn" type="submit">Simpan password</button>
      </form>
      <form method="post" action="lupa-password.php" class="resend-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="resend">
        <button class="link-btn" type="submit" id="resendBtn" data-wait="<?= $wait ?>">Kirim ulang kode</button>
      </form>
      <form method="post" action="lupa-password.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="restart">
        <p class="muted">Salah email? <button class="link-btn" type="submit">Ganti email</button></p>
      </form>
    <?php endif; ?>
    <p class="muted"><a class="link-alt" href="login.php">Kembali ke halaman masuk</a></p>
  </div>
</main>
<script>
(() => {
  const b = document.getElementById('resendBtn'); if (!b) return; let s = +b.dataset.wait;
  const tick = () => { b.disabled = s > 0; b.textContent = s > 0 ? `Kirim ulang kode (${s})` : 'Kirim ulang kode'; if (s-- > 0) setTimeout(tick, 1000); };
  tick();
})();
</script>
</body>
</html>
