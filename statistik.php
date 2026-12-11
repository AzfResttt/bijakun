<?php
$page = 'statistik'; $nav = 'statistik'; $title = 'Statistik';
include __DIR__ . '/includes/header.php';
?>
<div class="stats">
  <section class="panel lb">
    <div class="card-head">
      <h2 class="h"><?= icon('trophy', 'gold-ic') ?> Peringkat</h2>
      <div class="seg" role="tablist" aria-label="Periode">
        <button role="tab" class="on" data-period="week">Minggu ini</button>
        <button role="tab" data-period="month">Bulan ini</button>
        <button role="tab" data-period="all">Semua</button>
      </div>
    </div>
    <ol id="lbList" class="lb-list"></ol>

    <div class="sub">
      <div class="card-head"><h3>Pencapaian</h3><span class="muted" id="achCount"></span></div>
      <div class="ach" id="ach"></div>
    </div>

    <?php $myCert = user_certificate((int)$user['id']); ?>
    <a class="sub cert-teaser<?= $myCert ? ' got' : '' ?>" href="sertifikat.php">
      <span class="em" aria-hidden="true">🎓</span>
      <span><b><?= $myCert ? 'Sertifikat kamu sudah terbit' : 'Sertifikat Kelulusan' ?></b>
        <small><?= $myCert ? 'Kode ' . e($myCert['code']) . ' · lihat & cetak' : 'Selesaikan semua materi & Simulasi UAS untuk meraihnya' ?></small></span>
      <span class="btn small"><?= $myCert ? 'Lihat' : 'Cek syarat' ?></span>
    </a>

    <div class="sub">
      <div class="card-head"><h3>Riwayat Kuis</h3></div>
      <table class="hist">
        <thead><tr><th>Tanggal</th><th>Topik</th><th>Skor</th><th>Status</th></tr></thead>
        <tbody id="hist"></tbody>
      </table>
    </div>
  </section>

  <section class="panel perf">
    <div class="card-head"><h2 class="h"><?= icon('chart', 'blue-ic') ?> Grafik Performa</h2></div>

    <div class="perf-grid">
      <div class="donut" aria-label="Skor keseluruhan">
        <svg viewBox="0 0 120 120"><circle cx="60" cy="60" r="52" class="d-bg"/><circle cx="60" cy="60" r="52" class="d-fg" id="dFg" transform="rotate(-90 60 60)"/></svg>
        <div class="d-txt"><strong id="dPct">0%</strong><span>Keseluruhan</span><em id="dLabel">Baik</em></div>
      </div>
      <div class="master">
        <h3>Penguasaan Materi</h3>
        <div id="master"></div>
      </div>
    </div>

    <div class="cards2">
      <div class="mini good"><b>Materi Terkuat</b><div><span id="strongName"></span><em id="strongPct"></em></div><p id="strongTxt"></p></div>
      <div class="mini warn"><b>Perlu Ditingkatkan</b><div><span id="weakName"></span><em id="weakPct"></em></div><p id="weakTxt"></p></div>
    </div>

    <div class="reco">
      <div><b>Rekomendasi Belajar</b><p>Fokus pada materi yang masih lemah agar progres belajarmu makin maksimal.</p></div>
      <a class="btn" id="recoBtn" href="belajar.php">Lihat rekomendasi</a>
    </div>

    <div class="tip">
      <b>Tips Hari Ini</b>
      <p id="tipText"></p>
      <button class="btn ghost small" id="tipNext" type="button">Tips lain</button>
    </div>
  </section>
</div>
<?php
$uid = (int)$user['id'];
$bjExtra = [
    'leaderboard' => [
        'week'  => leaderboard('week', $uid),
        'month' => leaderboard('month', $uid),
        'all'   => leaderboard('all', $uid),
    ],
    'history' => quiz_history($uid),
];
include __DIR__ . '/includes/footer.php';
?>
