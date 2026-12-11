<?php
require_once __DIR__ . '/includes/auth.php';
$me = require_login();
$conv = conv_access((int)($_GET['c'] ?? PUBLIC_CONV), (int)$me['id']);
$page = 'chat'; $nav = 'komunitas'; $title = $conv ? $conv['title'] : 'Chat'; $immersive = true;
include __DIR__ . '/includes/header.php';
if ($conv) {
    $sub = match ($conv['type']) {
        'public' => 'Grup umum · semua pengguna',
        'dm'     => $conv['peer'] ? '@' . $conv['peer']['username'] : 'Chat pribadi',
        default  => 'Grup',
    };
}
?>
<?php if (!$conv): ?>
<div class="cv">
  <header class="cv-head">
    <a class="round-btn" href="komunitas.php?tab=messages" aria-label="Kembali ke daftar chat"><?= icon('back') ?></a>
    <h1>Chat tidak ditemukan</h1>
  </header>
  <p class="empty cv-missing">Chat ini sudah dihapus, atau kamu bukan anggotanya lagi.</p>
</div>
<?php else: ?>
<div class="cv" id="cv" data-conv="<?= $conv['id'] ?>" data-type="<?= e($conv['type']) ?>">
  <header class="cv-head">
    <a class="round-btn" href="komunitas.php?tab=messages" aria-label="Kembali ke daftar chat"><?= icon('back') ?></a>
    <h1><span id="convTitle"><?= e($conv['title']) ?></span><small id="convSub"><?= e($sub) ?></small></h1>
    <?php if ($conv['type'] !== 'dm'): ?>
    <div class="cv-menu">
      <button class="dock-btn dock-menu" id="convMenuBtn" type="button" aria-label="Menu grup" aria-expanded="false" aria-controls="convMenu"><?= icon('dots') ?></button>
      <div class="cv-menu-list" id="convMenu" hidden>
        <button class="dock-btn" id="membersBtn" type="button" aria-label="Anggota grup" title="Anggota grup"><?= icon('users') ?></button>
        <?php if ($conv['type'] === 'group'): ?>
        <button class="dock-btn" id="leaveBtn" type="button" aria-label="Keluar dari grup" title="Keluar dari grup"><?= icon('leave') ?></button>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
  </header>

  <?php if ($ban = ban_message($user)): ?><p class="ban-note"><?= e($ban) ?></p><?php endif; ?>
  <div class="messages" id="messages" aria-live="polite"><p class="empty">Memuat pesan…</p></div>

  <form class="cv-input" id="chatForm" autocomplete="off">
    <label class="cv-tool" aria-label="Kirim gambar" title="Kirim gambar"><input type="file" id="chatImage" accept="image/*"><?= icon('plus') ?></label>
    <div class="emoji-wrap">
      <button type="button" class="cv-tool" id="emojiBtn" aria-label="Pilih emoji" aria-expanded="false"><?= icon('smile') ?></button>
      <div class="emoji" id="emojiPanel" hidden>
        <?php foreach (['😀','😂','🥲','🤔','👍','🔥','📒','💰','✅','😭'] as $em): ?><button type="button"><?= $em ?></button><?php endforeach; ?>
      </div>
    </div>
    <div class="cv-field">
      <span class="thumb" id="chatThumb" hidden><img alt="Pratinjau gambar"><button type="button" id="chatThumbRemove" aria-label="Hapus gambar"><?= icon('close') ?></button></span>
      <input id="msg" type="text" placeholder="Tulis pesan…" aria-label="Tulis pesan" maxlength="300">
      <button class="send" type="submit" aria-label="Kirim"><?= icon('send') ?></button>
    </div>
  </form>
</div>
<?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
