<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/learning.php';
require_once __DIR__ . '/includes/otp.php';

// Masih login: tampilkan pilihan keluar dulu, bukan dialihkan diam-diam
if ($current = current_user()) {
    $switchMode = 'register';
    require __DIR__ . '/includes/switch-account.php';
}

$name = $email = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name  = trim((string)($_POST['name'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $pass  = (string)($_POST['password'] ?? '');
    $pass2 = (string)($_POST['password2'] ?? '');

    if (!csrf_valid($_POST['csrf'] ?? null)) {
        $error = 'Sesi formulir kedaluwarsa. Silakan coba lagi.';
    } elseif ($err = validate_name($name)) {
        $error = $err;
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) {
        $error = 'Format email tidak valid.';
    } elseif ($err = validate_password($pass)) {
        $error = $err;
    } elseif ($pass !== $pass2) {
        $error = 'Konfirmasi password tidak sama.';
    } elseif (!turnstile_ok()) {
        $error = 'Verifikasi anti-bot gagal. Coba lagi.';
    } else {
        // Pendaftaran yang tidak diverifikasi dalam 24 jam dihapus, supaya emailnya bisa dipakai lagi
        db()->exec('DELETE FROM users WHERE email_verified_at IS NULL AND created_at < NOW() - INTERVAL 1 DAY');
        // Email yang pendaftarannya belum diverifikasi boleh langsung didaftarkan ulang
        // (mis. setelah "Keluar dan daftar ulang"); akun itu belum punya data apa pun.
        db()->prepare('DELETE FROM users WHERE email = ? AND email_verified_at IS NULL')->execute([$email]);
        try {
            db()->prepare('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)')
                ->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT)]);
            $newId = (int)db()->lastInsertId();
            login_user($newId);
            $sent = issue_code($newId, 'verify');
            $_SESSION['verify_flash'] = $sent['ok'] ? '' : $sent['error'];
            redirect('verify.php');
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') { // email sudah terdaftar (UNIQUE)
                $error = 'Email ini sudah terdaftar. Silakan masuk.';
            } else {
                error_log('Bijakun register: ' . $ex->getMessage());
                $error = 'Gagal membuat akun. Coba lagi nanti.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Daftar · Bijakun</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="icon" type="image/png" href="assets/img/favicon.png">
<link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
<link rel="stylesheet" href="<?= asset('assets/css/style.css') ?>">
</head>
<body data-page="register">
<main class="login">
  <div class="panel login-card">
    <img class="logo-lg" src="assets/img/logo.png" alt="Bijakun" width="325" height="360">
    <h1 class="h">Buat akun baru</h1>
    <form method="post" action="register.php" novalidate>
      <?= csrf_field() ?>
      <label>Nama<input name="name" type="text" value="<?= e($name) ?>" maxlength="60" autocomplete="name" required autofocus></label>
      <label>Email<input name="email" type="email" value="<?= e($email) ?>" maxlength="120" autocomplete="email" required></label>
      <label>Password<input name="password" type="password" minlength="8" maxlength="72" placeholder="Minimal 8 karakter" autocomplete="new-password" required></label>
      <label>Ulangi password<input name="password2" type="password" maxlength="72" autocomplete="new-password" required></label>
      <?= turnstile_widget() ?>
      <p class="form-msg" role="alert"><?= e($error) ?></p>
      <button class="btn" type="submit">Daftar</button>
    </form>
    <p class="muted">Sudah punya akun? <a class="link-alt" href="login.php">Masuk</a></p>
  </div>
</main>
</body>
</html>
