<?php
require_once __DIR__ . '/data.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/learning.php';

// Semua halaman yang memakai header ini wajib login.
$user = require_login();
sync_reminder_notifications((int)$user['id']);
sync_plan_expiry_notification((int)$user['id']);
$access = access((int)$user['id']);

/*
 * Variabel yang di-set oleh tiap halaman sebelum include header:
 *   $page      : id halaman (dipakai JS, contoh 'dashboard')
 *   $nav       : menu sidebar yang aktif
 *   $title     : judul tab browser
 *   $backTitle : (opsional) tampilkan tombol kembali + judul, menggantikan sapaan
 *   $backHref  : (opsional) tujuan tombol kembali
 *   $immersive : (opsional) layar penuh tanpa topbar & menu samping (Komunitas, Chat).
 *                Menu samping muncul lewat tombol ⋮ (dock_menu_button()), lonceng lewat dock_bell().
 */
$nav       = $nav ?? 'dashboard';
$title     = $title ?? 'Bijakun';
$backTitle = $backTitle ?? null;
$backHref  = $backHref ?? 'index.php';
$immersive = $immersive ?? false;

/** Tombol ⋮ yang membuka menu utama (mode layar penuh). */
function dock_menu_button(): string
{
    return '<button class="dock-btn dock-menu" id="railToggle" type="button" aria-label="Buka menu" aria-expanded="false" aria-controls="sideRail">' . icon('dots') . '</button>';
}

/** Lonceng notifikasi + panelnya (mode layar penuh). Id sama dengan topbar biasa, dipakai initHeader(). */
function dock_bell(): string
{
    return '<div class="dock-bell"><button class="dock-btn" id="bellBtn" type="button" aria-label="Notifikasi" aria-expanded="false">' . icon('bell') . '<span class="badge" id="bellBadge" hidden></span></button>'
         . '<div class="notif" id="notifPanel" hidden><div class="notif-head"><strong>Notifikasi</strong><button type="button" id="notifRead">Tandai dibaca</button></div><ul id="notifList"></ul></div></div>';
}

$menu = [
    'dashboard'  => ['index.php',      'home',  'Beranda'],
    'komunitas'  => ['komunitas.php',  'chat',  'Komunitas'],
    'belajar'    => ['belajar.php',    'book',  'Belajar'],
    'statistik'  => ['statistik.php',  'chart', 'Statistik'],
    'todo'       => ['todo.php',       'list',  'Daftar Tugas'],
    'pengaturan' => ['pengaturan.php', 'gear',  'Pengaturan'],
];
if ($user['admin']) {
    $menu['konten']   = ['admin-konten.php', 'folder', 'Konten'];
    $menu['moderasi'] = ['moderasi.php', 'shield', 'Moderasi'];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($title) ?> · Bijakun</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="icon" type="image/png" href="assets/img/favicon.png">
<link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
<link rel="stylesheet" href="<?= asset('assets/css/style.css') ?>">
</head>
<body data-page="<?= htmlspecialchars($page ?? 'dashboard') ?>"<?= $immersive ? ' class="immersive"' : '' ?>>

<div class="shell">
  <aside class="side" id="sideRail">
    <a class="logo" href="index.php" aria-label="Bijakun - beranda">
      <img src="assets/img/logo.png" alt="Bijakun" width="325" height="360">
    </a>
    <nav class="rail" aria-label="Menu utama">
      <?php foreach ($menu as $key => [$href, $ic, $label]): ?>
        <a href="<?= $href ?>" class="<?= $nav === $key ? 'on' : '' ?>" title="<?= $label ?>" aria-label="<?= $label ?>"<?= $nav === $key ? ' aria-current="page"' : '' ?>><?= icon($ic) ?></a>
      <?php endforeach; ?>
    </nav>
  </aside>

  <div class="main">
    <?php if (!$immersive): ?>
    <header class="topbar">
      <?php if ($backTitle): ?>
        <a class="pill back-pill" href="<?= $backHref ?>"><span class="back-dot"><?= icon('back') ?></span><?= htmlspecialchars($backTitle) ?></a>
      <?php else: ?>
        <div class="greet"><small data-i18n="welcome">Selamat datang kembali,</small><strong id="userName"><?= e($user['name']) ?></strong></div>
      <?php endif; ?>

      <div class="actions">
        <button class="icon-btn" id="searchBtn" type="button" aria-label="Cari (tekan /)" title="Cari (tekan /)"><?= icon('search') ?></button>
        <button class="icon-btn" id="bellBtn" aria-label="Notifikasi" aria-expanded="false"><?= icon('bell') ?><span class="badge" id="bellBadge" hidden></span></button>
        <a class="icon-btn" href="pengaturan.php" aria-label="Profil"><?= icon('user') ?></a>
        <div class="notif" id="notifPanel" hidden>
          <div class="notif-head"><strong>Notifikasi</strong><button type="button" id="notifRead">Tandai dibaca</button></div>
          <ul id="notifList"></ul>
        </div>
      </div>
    </header>
    <?php endif; ?>
