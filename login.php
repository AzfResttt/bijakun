<?php
require_once __DIR__ . '/includes/auth.php';

$next = safe_next($_GET['next'] ?? $_POST['next'] ?? '');
// Masih login: tampilkan pilihan keluar dulu, bukan dialihkan diam-diam
if ($current = current_user()) {
    $switchMode = 'login';
    require __DIR__ . '/includes/switch-account.php';
}

$email = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string)($_POST['email'] ?? ''));
    $pass  = (string)($_POST['password'] ?? '');

    if (!csrf_valid($_POST['csrf'] ?? null)) {
        $error = 'Sesi formulir kedaluwarsa. Silakan coba lagi.';
    } elseif ($email === '' || $pass === '') {
        $error = 'Email dan password wajib diisi.';
    } else {
        $res = attempt_login($email, $pass);
        if ($res['ok']) {
            login_user($res['id']);
            redirect($next);
        }
        $error = $res['error'];
    }
}
$okMsg = isset($_GET['reset']) ? 'Password baru tersimpan. Silakan masuk.' : (isset($_GET['registered']) ? 'Akun berhasil dibuat. Silakan masuk.' : '');
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Masuk · Bijakun</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="icon" type="image/png" href="assets/img/favicon.png">
<link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
<link rel="stylesheet" href="<?= asset('assets/css/style.css') ?>">
</head>
<body data-page="login">
<main class="login">
  <div class="panel login-card">
    <img class="logo-lg" src="assets/img/logo.png" alt="Bijakun" width="325" height="360">
    <h1 class="h">Masuk ke akunmu</h1>
    <form method="post" action="login.php" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="next" value="<?= e($next) ?>">
      <label>Email<input name="email" type="email" value="<?= e($email) ?>" maxlength="120" autocomplete="email" required autofocus></label>
      <label>Password<input name="password" type="password" autocomplete="current-password" required></label>
      <p class="forgot"><a class="link-alt" href="lupa-password.php">Lupa password?</a></p>
      <p class="form-msg<?= $okMsg && !$error ? ' ok' : '' ?>" role="alert"><?= e($error ?: $okMsg) ?></p>
      <button class="btn" type="submit">Masuk</button>
    </form>
    <p class="muted">Belum punya akun? <a class="link-alt" href="register.php">Daftar di sini</a></p>
  </div>
</main>
</body>
</html>
