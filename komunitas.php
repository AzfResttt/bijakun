<?php
$page = 'komunitas'; $nav = 'komunitas'; $title = 'Komunitas'; $immersive = true;
include __DIR__ . '/includes/header.php';
$tab = ($_GET['tab'] ?? '') === 'messages' ? 'messages' : 'explore';
$unread = unread_total((int)$user['id']);
?>
<div class="cm" id="cm" data-tab="<?= $tab ?>">
  <header class="cm-head">
    <a class="avatar person" href="pengaturan.php" aria-label="Profil kamu"><?= icon('user') ?></a>
    <h1>Komunitas Akuntansi</h1>
    <button class="round-btn" id="searchToggle" type="button" aria-label="Cari" aria-expanded="false"><?= icon('search') ?></button>
  </header>

  <label class="search cm-search" id="cmSearch" hidden>
    <input type="search" id="cmFilter" placeholder="Cari postingan, nama, atau @username" aria-label="Cari">
    <?= icon('search') ?>
  </label>

  <nav class="cm-tabs" role="tablist">
    <button role="tab" type="button" data-tab="explore" aria-selected="<?= $tab === 'explore' ? 'true' : 'false' ?>">Explore</button>
    <button role="tab" type="button" data-tab="messages" aria-selected="<?= $tab === 'messages' ? 'true' : 'false' ?>">Messages<span class="count" id="unreadBadge"<?= $unread ? '' : ' hidden' ?>><?= $unread > 99 ? '99+' : $unread ?></span></button>
  </nav>

  <main class="cm-body">
    <section class="cm-pane" data-pane="explore" role="tabpanel">
      <?php if ($ban = ban_message($user)): ?><p class="ban-note"><?= e($ban) ?></p><?php endif; ?>
      <div id="feed" class="feed"><p class="empty">Memuat postingan…</p></div>
    </section>
    <section class="cm-pane" data-pane="messages" role="tabpanel">
      <ul class="conv-list" id="convList"><li class="empty">Memuat chat…</li></ul>
    </section>
  </main>

  <footer class="cm-bar">
    <?= dock_menu_button() ?>
    <form class="composer" id="composer" data-pane="explore" autocomplete="off">
      <label class="attach" aria-label="Tambah gambar"><input type="file" id="postImage" accept="image/*"><?= icon('image') ?></label>
      <span class="thumb" id="postThumb" hidden><img alt="Pratinjau gambar"><button type="button" id="thumbRemove" aria-label="Hapus gambar"><?= icon('close') ?></button></span>
      <input id="postText" type="text" maxlength="200" placeholder="Bagikan cerita atau pertanyaan akuntansimu…" aria-label="Tulis postingan">
      <button class="btn small" type="submit" aria-label="Posting"><?= icon('send') ?><span>Posting</span></button>
    </form>
    <div class="cm-bar-mid" data-pane="messages">
      <strong>Chats</strong>
      <button class="btn small" id="newChat" type="button"><?= icon('plus') ?>Chat baru</button>
    </div>
    <?= dock_bell() ?>
  </footer>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
