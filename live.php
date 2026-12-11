<?php
/**
 * Bijakun - ruang Live Teaching (live.php?d=YYYY-MM-DD), dibuka dari kalender di todo.php
 * Satu video + komentar penonton. Keduanya khusus Premium Expert (dan admin).
 * Video diatur admin langsung di halaman ini: upload file (api/upload.php, kind 'live')
 * atau link YouTube (api/live.php, action set_video).
 */
require_once __DIR__ . '/includes/data.php';
$live = live_from_date((string)($_GET['d'] ?? ''));
if (!$live) {
    header('Location: todo.php');
    exit;
}

$page = 'live'; $nav = 'todo'; $title = 'Live Teaching · ' . $live['topic'];
$backTitle = 'Live Teaching'; $backHref = 'todo.php';
include __DIR__ . '/includes/header.php';

$canWatch = $access['live'] || $user['admin'];
$st = db()->prepare('SELECT video_url, video_file, pdf_file, duration_sec FROM live_sessions WHERE live_date = ?');
$st->execute([$live['date']]);
$sess = $st->fetch() ?: ['video_url' => null, 'video_file' => null, 'pdf_file' => null, 'duration_sec' => 0];
$videoUrl = (string)$sess['video_url'];
$yt = youtube_id($videoUrl);
$mode = $sess['video_file'] ? 'file' : ($yt ? 'youtube' : 'none');
$expertName = $plans['expert'][0];
$watch = live_watch((int)$user['id'], $live['date']);
if ($canWatch && $mode !== 'none') {
    // Titik awal penghitungan waktu tonton (dipakai api/live.php action progress)
    $_SESSION['live_beat'][$live['date']] = time();
}
$whoParts = preg_split('/\s+/', trim($live['who'])); // inisial avatar = huruf pertama kata terakhir ("Pak Budi" -> B)
$initial = mb_strtoupper(mb_substr((string)end($whoParts), 0, 1)) ?: '?';

$badge = ['upcoming' => 'Akan datang', 'live' => 'Sedang live', 'done' => 'Rekaman'][$live['status']];
?>
<div class="live-room" data-date="<?= e($live['date']) ?>">
  <section class="panel live-stage">
    <div class="live-head">
      <span class="live-badge is-<?= e($live['status']) ?>"><?= $badge ?></span>
      <h1 class="h"><?= e($live['topic']) ?></h1>
      <p class="live-meta">
        <span class="av" style="background:<?= e($live['color']) ?>"><?= e($initial) ?></span>
        <span>bersama <b><?= e($live['who']) ?></b><br><small><?= e($live['label']) ?> · <?= e($live['time']) ?> WIB</small></span>
      </p>
      <?php if ($canWatch && $sess['pdf_file']): ?>
        <a class="btn ghost small live-pdf" href="media.php?live=<?= e($live['date']) ?>&amp;f=pdf" target="_blank" rel="noopener"><?= icon('book') ?>Materi sesi (PDF)</a>
      <?php endif; ?>
    </div>

    <div class="screen real live-screen<?= $canWatch && $mode !== 'none' ? '' : ' is-empty' ?>" id="liveScreen"
         data-mode="<?= $canWatch ? $mode : 'none' ?>" data-yt="<?= $canWatch ? e($yt ?? '') : '' ?>" data-dur="<?= (int)$sess['duration_sec'] ?>">
      <?php if (!$canWatch): ?>
        <div class="no-video live-lock">
          <span class="fold"><?= icon('lock') ?></span>
          <b>Khusus <?= e($expertName) ?></b>
          <span>Video live teaching, rekaman, dan ruang komentarnya hanya terbuka untuk paket <?= e($expertName) ?>.</span>
          <a class="btn small" href="langganan.php">Lihat paket <?= e($expertName) ?></a>
        </div>
      <?php elseif ($mode === 'file'): ?>
        <video id="liveVid" src="media.php?live=<?= e($live['date']) ?>" controls preload="metadata" playsinline controlslist="nodownload" disablepictureinpicture></video>
      <?php elseif ($mode === 'youtube'): ?>
        <div id="ytPlayer" title="<?= e('Live teaching: ' . $live['topic']) ?>"></div>
      <?php else: ?>
        <div class="no-video">
          <span class="fold"><?= icon('play') ?></span>
          <?php if ($live['status'] === 'done'): ?>
            <b>Rekaman belum tersedia</b>
            <span>Rekaman sesi ini sedang disiapkan. Cek lagi nanti, ya.</span>
          <?php else: ?>
            <b><?= $live['status'] === 'live' ? 'Siaran segera dimulai' : 'Live belum dimulai' ?></b>
            <span>Sesi dimulai <?= e($live['label']) ?> pukul <?= e($live['time']) ?> WIB. Videonya akan muncul di sini.</span>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>

    <?php if ($canWatch && $mode !== 'none'): ?>
      <div class="watch-prog live-watch" data-pct="<?= $watch['pct'] ?>" data-done="<?= $watch['done'] ? 1 : 0 ?>">
        <span>Progres menonton</span>
        <div class="bar"><i class="fill" id="lwFill" style="width:<?= $watch['pct'] ?>%"></i></div>
        <b id="lwPct"><?= $watch['pct'] ?>%</b>
        <small class="muted" id="lwNote"><?= $watch['done'] ? '✓ Selesai · +' . LIVE_XP . ' XP didapat' : 'Tonton sampai ' . LIVE_DONE_PCT . '% untuk +' . LIVE_XP . ' XP' ?></small>
      </div>
    <?php endif; ?>

    <?php if ($user['admin']): ?>
      <div class="live-admin" id="liveAdmin" data-max-mb="<?= (int)VIDEO_MAX_MB ?>" data-pdf-max-mb="<?= (int)PDF_MAX_MB ?>">
        <div class="live-admin-head">
          <b>Video sesi ini</b> <small class="muted">khusus admin ·
            <?= $mode === 'file' ? 'file upload' : ($mode === 'youtube' ? 'YouTube' : 'belum ada') ?></small>
          <?php if ($mode !== 'none'): ?><button class="mini-btn" type="button" id="liveVideoRemove">Hapus video</button><?php endif; ?>
        </div>
        <div class="seg video-tabs" role="tablist">
          <button type="button" class="<?= $mode === 'youtube' ? '' : 'on' ?>" data-ltab="upload" role="tab">Upload file</button>
          <button type="button" class="<?= $mode === 'youtube' ? 'on' : '' ?>" data-ltab="youtube" role="tab">Link YouTube</button>
          <button type="button" data-ltab="pdf" role="tab">PDF materi</button>
        </div>
        <div data-lpane="pdf" hidden>
          <p class="muted">PDF slide / ringkasan sesi, maksimal <?= (int)PDF_MAX_MB ?> MB. Hanya bisa dibuka pengguna <?= e($expertName) ?>.
            <?php if ($sess['pdf_file']): ?><br>Sudah ada PDF · <a class="link-alt" href="media.php?live=<?= e($live['date']) ?>&amp;f=pdf" target="_blank" rel="noopener">lihat</a>
              <button class="mini-btn" type="button" id="livePdfRemove">Hapus PDF</button><?php endif; ?></p>
          <label class="file-pick"><input type="file" id="livePdf" accept="application/pdf,.pdf"><span>Pilih file PDF…</span></label>
        </div>
        <div data-lpane="upload"<?= $mode === 'youtube' ? ' hidden' : '' ?>>
          <p class="muted">MP4 atau WebM, maksimal <?= (int)VIDEO_MAX_MB ?> MB. Video yang sudah ada akan diganti.</p>
          <label class="file-pick"><input type="file" id="liveFile" accept="video/mp4,video/webm"><span>Pilih file video…</span></label>
          <div class="upload-prog" id="liveProg" hidden>
            <div class="bar"><i class="fill" id="liveFill"></i></div>
            <span id="liveProgText">0%</span>
            <button class="mini-btn" id="liveCancel" type="button">Batal</button>
          </div>
        </div>
        <form data-lpane="youtube" id="liveVideoForm" class="row" autocomplete="off"<?= $mode === 'youtube' ? '' : ' hidden' ?>>
          <input id="liveUrl" type="url" maxlength="255" placeholder="https://youtube.com/live/..." aria-label="Link YouTube" value="<?= e($videoUrl) ?>">
          <button class="btn small" type="submit">Simpan</button>
        </form>
      </div>
    <?php endif; ?>
  </section>

  <section class="panel live-comments" aria-label="Komentar">
    <div class="card-head">
      <h2 class="h">Komentar</h2>
      <span class="muted" id="lcCount"></span>
    </div>
    <?php if (!$canWatch): ?>
      <div class="lc-locked">
        <span class="lock-badge"><?= icon('lock') ?></span>
        <p>Ruang komentar khusus <b><?= e($expertName) ?></b>. Upgrade untuk menonton dan berdiskusi bersama pengajar.</p>
        <a class="btn small" href="langganan.php">Upgrade sekarang</a>
      </div>
    <?php else: ?>
      <?php if ($ban = ban_message($user)): ?><p class="ban-note"><?= e($ban) ?></p><?php endif; ?>
      <div class="lc-list" id="lcList" aria-live="polite"><p class="empty">Memuat komentar…</p></div>
      <form class="chat-input" id="lcForm" autocomplete="off">
        <input id="lcText" type="text" placeholder="Tulis komentar…" aria-label="Tulis komentar" maxlength="300">
        <button class="send" type="submit" aria-label="Kirim komentar"><?= icon('send') ?></button>
      </form>
    <?php endif; ?>
  </section>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
