<?php
$page = 'pengaturan'; $nav = 'pengaturan'; $title = 'Pengaturan';
include __DIR__ . '/includes/header.php';
?>
<div class="settings">
  <div class="avatar-xl" aria-hidden="true"><?= icon('user') ?></div>
  <label class="username">
    <span class="sr">Nama tampilan</span>
    <input id="usernameInput" type="text" maxlength="60" placeholder="nama kamu" autocomplete="off" value="<?= e($user['name']) ?>">
  </label>
  <label class="handle-edit">
    <span class="sr">Username</span>
    <span aria-hidden="true">@</span><input id="handleInput" type="text" maxlength="20" autocomplete="off" autocapitalize="none" spellcheck="false" value="<?= e($user['username']) ?>" aria-describedby="handleHelp">
  </label>
  <p class="muted handle-help" id="handleHelp">Username dipakai teman untuk mengirim pesan dan menambahkanmu ke grup.</p>
  <p class="muted" style="text-align:center;margin:6px 0 0"><?= e($user['email']) ?></p>

  <h2 class="h left" style="margin-top:22px">Detail Profil</h2>

  <div class="acc" id="acc">
    <div class="acc-item" data-acc="password">
      <button type="button" class="acc-btn" aria-expanded="false"><span data-i18n="password">Ganti Password</span></button>
      <div class="acc-body" hidden>
        <form id="pwForm" autocomplete="off">
          <input type="password" id="pwOld" placeholder="Password lama" aria-label="Password lama" autocomplete="current-password">
          <input type="password" id="pwNew" placeholder="Password baru (min. 8 karakter)" aria-label="Password baru" autocomplete="new-password" maxlength="72">
          <input type="password" id="pwNew2" placeholder="Ulangi password baru" aria-label="Ulangi password baru" autocomplete="new-password" maxlength="72">
          <p class="form-msg" id="pwMsg" role="alert"></p>
          <button class="btn small" type="submit">Simpan password</button>
        </form>
      </div>
    </div>

    <div class="acc-item" data-acc="language">
      <button type="button" class="acc-btn" aria-expanded="false"><span data-i18n="language">Bahasa</span></button>
      <div class="acc-body" hidden>
        <div class="seg" id="langSeg">
          <button type="button" data-lang="id">Bahasa Indonesia</button>
          <button type="button" data-lang="en">English</button>
        </div>
      </div>
    </div>

    <div class="acc-item" data-acc="sub">
      <button type="button" class="acc-btn" aria-expanded="false"><span data-i18n="subscription">Langganan Saya</span></button>
      <div class="acc-body" hidden>
        <?php $plan = current_plan((int)$user['id']); ?>
        <p id="subText"><?php if ($plan): ?>
          Kamu memakai <b><?= e($plan['name']) ?></b> (<?= $plan['months'] === 12 ? 'tahunan' : 'bulanan' ?>), dibayar via <?= e($plan['via']) ?>.
          Berlaku sampai <?= e(date('j M Y', strtotime($plan['expires']))) ?>.
        <?php else: ?>Kamu memakai paket Free.<?php endif; ?></p>
        <a class="btn small" href="paket.php">Detail paket & riwayat</a>
        <a class="btn ghost small" href="langganan.php">Lihat semua paket</a>
      </div>
    </div>

    <div class="acc-item" data-acc="help">
      <button type="button" class="acc-btn" aria-expanded="false"><span data-i18n="help">Bantuan</span></button>
      <div class="acc-body" hidden>
        <details><summary>Bagaimana cara mengganti paket?</summary><p>Buka menu my subscription, lalu pilih paket yang kamu mau.</p></details>
        <details><summary>Progres belajarku tidak muncul</summary><p>Progres tersimpan di akunmu. Pastikan kamu masuk dengan akun yang sama, lalu muat ulang halaman.</p></details>
        <details><summary>Bagaimana menghubungi tim?</summary><p>Kirim email ke halo@bijakun.id atau tanya di chat komunitas.</p></details>
      </div>
    </div>

    <div class="acc-item" data-acc="logout">
      <button type="button" class="acc-btn danger" id="logoutBtn"><span data-i18n="logout">Keluar</span></button>
      <form id="logoutForm" method="post" action="logout.php" hidden><?= csrf_field() ?></form>
    </div>
  </div>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
