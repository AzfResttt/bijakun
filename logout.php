<?php
require_once __DIR__ . '/includes/auth.php';

// Logout hanya lewat POST + token CSRF, supaya tidak bisa dipicu link dari situs lain.
// 'next' boleh register.php (buat akun baru) atau login.php (default).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_valid($_POST['csrf'] ?? null)) {
    logout_user();
    redirect(($_POST['next'] ?? '') === 'register.php' ? 'register.php' : 'login.php');
}
redirect(current_user() ? 'pengaturan.php' : 'login.php');
