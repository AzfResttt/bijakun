<?php
/**
 * Bijakun - landing page untuk tamu (belum login).
 * Ditampilkan oleh index.php saat belum ada sesi; pengguna yang sudah login tetap ke Beranda.
 * Semua angka harga & materi diambil dari content.php ($plans, $materi, $quiz).
 */
require_once __DIR__ . '/includes/data.php';
require_once __DIR__ . '/includes/auth.php';

$rp = fn(int $n) => number_format($n, 0, ',', '.');
$materiList = array_values(array_map(fn($id, $m) => ['id' => $id, 'name' => $m[0], 'desc' => $m[3]], array_keys($materi), $materi));
$open   = array_slice($materiList, 0, 3);   // bab yang ditampilkan jelas
$hidden = max(0, count($materiList) - 3);  // sisanya: hanya jumlahnya yang dikirim ke browser

// Satu soal contoh dari bab pertama (soal hitungan bila ada). Hanya soal ini yang kunci jawabannya ikut ke browser.
$sample = null;
if ($materiList) {
    $pool = $quiz[$materiList[0]['id']] ?? [];
    foreach ($pool as $q) {
        if (str_contains($q['q'], 'Rp')) { $sample = $q; break; }
    }
    $sample = $sample ?? ($pool[0] ?? null);
}
$minPrice = $plans ? min(array_column($plans, 1)) : 0;

/** Potong teks di batas kata (bukan di tengah kata). */
function cut_words(string $t, int $max): string
{
    if (mb_strlen($t) <= $max) {
        return $t;
    }
    $t = mb_substr($t, 0, $max);
    $sp = mb_strrpos($t, ' ');
    return rtrim(mb_substr($t, 0, $sp ?: $max), " ,.;:") . '…';
}

// Titik-titik di semester: minggu => [id bagian, nama]
$weeks = [1 => ['mulai', 'Mulai'], 3 => ['fitur', 'Fitur'], 5 => ['alur', 'Alur Belajar'], 6 => ['coba', 'Coba soal'],
          8 => ['ujian', 'UTS'], 10 => ['harga', 'Harga'], 12 => ['tentang', 'Tentang'], 14 => ['faq', 'FAQ'], 16 => ['daftar', 'UAS']];
$exam = [8 => 'UTS', 16 => 'UAS'];

function week_chip(int $w): string
{
    return '<span class="wk" aria-hidden="true">M' . $w . '</span>';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Bijakun · Belajar akuntansi sampai siap UTS &amp; UAS</title>
<meta name="description" content="Bijakun: belajar akuntansi bab demi bab dengan materi, video, dan latihan soal berpembahasan, sampai simulasi UTS dan UAS. Mulai gratis.">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="icon" type="image/png" href="assets/img/favicon.png">
<link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
<link rel="stylesheet" href="<?= asset('assets/css/landing.css') ?>">
</head>
<body>
<a class="skip" href="#mulai">Lewati ke konten</a>

<header class="nav" id="nav">
  <div class="nav-in">
    <a class="brand" href="./" aria-label="Bijakun, ke atas halaman"><img src="assets/img/logo-mark.png" alt="" width="187" height="256"><span>bija<b>kun</b></span></a>
    <nav class="links" aria-label="Bagian halaman">
      <a href="#fitur">Fitur</a><a href="#alur">Alur Belajar</a><a href="#harga">Harga</a><a href="#tentang">Tentang</a><a href="#faq">FAQ</a>
    </nav>
    <div class="nav-act">
      <a class="in" href="login.php">Masuk</a>
      <a class="cta sm" href="register.php">Daftar gratis</a>
    </div>
  </div>
  <!-- Rel semester: penanda bergeser mengikuti bagian yang sedang dibaca -->
  <div class="rail" id="rail">
    <ol class="rail-ticks">
      <li class="rail-dot" id="railDot" aria-hidden="true"></li>
      <?php for ($w = 1; $w <= 16; $w++): $sec = $weeks[$w] ?? null; ?>
        <li class="<?= isset($exam[$w]) ? 'ex' : '' ?>" data-week="<?= $w ?>"><?php if ($sec): ?><a href="#<?= $sec[0] ?>" aria-label="Minggu <?= $w ?>: <?= $sec[1] ?>"></a><?php endif; ?></li>
      <?php endfor; ?>
    </ol>
    <p class="rail-now" aria-live="polite"><b id="railWeek">Minggu 1</b> <span id="railName">Mulai</span></p>
  </div>
</header>

<main>
  <!-- Minggu 1: pembuka -->
  <section class="hero" id="mulai" data-week="1" data-name="Mulai">
    <div class="hero-copy">
      <h1>Siap UTS sejak <em>Minggu&nbsp;1.</em></h1>
      <p class="lead">Belajar akuntansi bab demi bab: materi, video, dan latihan soal dengan pembahasan, sampai simulasi UTS dan UAS.</p>
      <div class="hero-act">
        <a class="cta lg" href="register.php">Daftar gratis</a>
        <a class="text-link" href="#coba">Coba 1 soal dulu</a>
      </div>
    </div>

    <div class="semester" aria-label="Satu semester bersama Bijakun">
      <ol class="weeks">
        <?php for ($w = 1; $w <= 16; $w++): $sec = $weeks[$w] ?? null; $cls = isset($exam[$w]) ? 'ex' : ($w === 1 ? 'now' : (($w > 3 && $w < 8) || ($w > 11 && $w < 16) ? 'y' : '')); ?>
          <li class="w <?= $cls ?>">
            <?php if ($sec): ?><a href="#<?= $sec[0] ?>" title="Minggu <?= $w ?>: <?= $sec[1] ?>"><?= $exam[$w] ?? $w ?></a><?php else: ?><span><?= $w ?></span><?php endif; ?>
          </li>
        <?php endfor; ?>
      </ol>
      <div class="semester-notes">
        <span class="you"><?= icon('flag') ?>Kamu di sini</span>
        <span>Minggu 8 dan 16: simulasi UTS &amp; UAS</span>
      </div>
    </div>
  </section>

  <!-- Minggu 3: fitur -->
  <section class="sec feat" id="fitur" data-week="3" data-name="Fitur">
    <h2><?= week_chip(3) ?>Semua yang kamu pakai tiap minggu</h2>
    <div class="feat-grid">
      <article class="f f-main">
        <h3><?= icon('play') ?>Materi &amp; video per bab</h3>
        <p>Setiap bab punya penjelasan teori dan video, disusun berurutan dari persamaan dasar sampai laporan keuangan.</p>
        <div class="demo" aria-label="Contoh tampilan daftar materi">
          <?php foreach ($open as $i => $m): ?>
            <div class="demo-row"><span class="demo-ic"><?= icon('play') ?></span><span class="demo-name"><?= e($m['name']) ?></span><span class="demo-bar"><i style="width:<?= [80, 45, 10][$i] ?>%"></i></span><b><?= [80, 45, 10][$i] ?>%</b></div>
          <?php endforeach; ?>
          <small class="demo-note">Contoh di bagian ini hanya ilustrasi tampilan</small>
        </div>
      </article>
      <article class="f f-quiz">
        <h3><?= icon('exam') ?>Latihan soal + pembahasan</h3>
        <p>Jawabanmu dinilai langsung, dan setiap soal punya pembahasan supaya kamu tahu kenapa jawabannya begitu.</p>
        <div class="art art-answer" aria-label="Contoh jawaban benar"><span class="art-k">C</span>Kas (D), Modal Pemilik (K)<span class="art-ok"><?= icon('shield') ?>Benar</span></div>
      </article>
      <article class="f f-stat">
        <h3><?= icon('chart') ?>Statistik progres</h3>
        <p>Lihat penguasaan tiap materi, materi terkuat, dan yang perlu diulang.</p>
        <div class="art art-stat" aria-label="Contoh statistik">
          <span><b>Terkuat</b>Debit &amp; Kredit<i>82%</i></span>
          <span class="weak"><b>Perlu diulang</b>Jurnal Umum<i>40%</i></span>
        </div>
      </article>
      <article class="f f-com">
        <h3><?= icon('chat') ?>Komunitas &amp; chat grup</h3>
        <p>Tanya soal yang bikin bingung dan diskusi dengan sesama pejuang akuntansi.</p>
        <div class="art art-chat" aria-label="Contoh pesan"><span class="bub">Kenapa prive dicatat di debit?</span><span class="bub me">Karena prive mengurangi ekuitas.</span></div>
      </article>
      <article class="f f-todo">
        <h3><?= icon('list') ?>Target harian &amp; pengingat</h3>
        <p>Susun daftar tugas belajar dan kalender live teaching supaya ritmemu terjaga.</p>
        <div class="art art-todo" aria-label="Contoh target harian"><span class="chk on"></span><s>Tonton video Jurnal Umum</s><span class="chk"></span><span>Kerjakan 10 soal Buku Besar</span></div>
      </article>
    </div>
  </section>

  <!-- Minggu 5: alur belajar (teaser) -->
  <section class="sec alur" id="alur" data-week="5" data-name="Alur Belajar">
    <h2><?= week_chip(5) ?>Alur belajarmu, bab demi bab</h2>
    <ol class="path">
      <?php foreach ($open as $i => $m): ?>
        <li class="step">
          <span class="step-n"><?= $i + 1 ?></span>
          <div><h3><?= e($m['name']) ?></h3><p><?= e(cut_words($m['desc'], 150)) ?></p></div>
        </li>
      <?php endforeach; ?>
      <?php for ($k = 0; $k < $hidden; $k++): ?>
        <li class="step ghost" aria-hidden="true" style="--k:<?= $k ?>"><span class="step-n"><?= icon('lock') ?></span><div><i class="bar-a"></i><i class="bar-b"></i></div></li>
      <?php endfor; ?>
    </ol>
    <?php if ($hidden): ?>
    <div class="unlock">
      <p><b><?= $hidden ?> bab lagi</b> menunggumu, sampai kamu bisa menyusun laporan keuangan sendiri.</p>
      <a class="cta" href="register.php">Daftar gratis untuk buka semua materi</a>
    </div>
    <?php endif; ?>
  </section>

  <!-- Minggu 6: contoh soal interaktif -->
  <?php if ($sample): ?>
  <section class="sec coba" id="coba" data-week="6" data-name="Coba soal">
    <h2><?= week_chip(6) ?>Coba satu soal, sekarang juga</h2>
    <div class="quiz" id="quiz" data-answer="<?= (int)$sample['a'] ?>">
      <p class="q"><?= e($sample['q']) ?></p>
      <div class="opts" role="group" aria-label="Pilihan jawaban">
        <?php foreach ($sample['o'] as $i => $o): ?>
          <button type="button" class="opt" data-i="<?= $i ?>"><span class="opt-k"><?= chr(65 + $i) ?></span><?= e($o) ?></button>
        <?php endforeach; ?>
      </div>
      <p class="q-from">Soal dari bab <?= e($materiList[0]['name']) ?></p>
      <div class="explain" id="explain" hidden>
        <p class="verdict" id="verdict"></p>
        <p><?= e($sample['e']) ?></p>
        <div class="explain-act"><a class="cta" href="register.php">Daftar untuk lanjut ke soal berikutnya</a><button type="button" class="text-link" id="retry">Ulangi</button></div>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- Minggu 8: UTS -->
  <section class="sec ujian" id="ujian" data-week="8" data-name="UTS">
    <div class="ujian-in">
      <span class="exam-badge">UTS</span>
      <div>
        <h2>Minggu 8 tidak lagi menakutkan</h2>
        <p>Paket Siap UTS &amp; UAS berisi simulasi soal campuran: UTS dari paruh pertama materi, UAS dari semua materi. Tersedia di paket Premium Expert.</p>
        <a class="ujian-link" href="#harga">Lihat paket Expert</a>
      </div>
      <span class="exam-badge alt">UAS</span>
    </div>
  </section>

  <!-- Minggu 10: harga -->
  <section class="sec harga" id="harga" data-week="10" data-name="Harga">
    <div class="harga-head">
      <h2><?= week_chip(10) ?>Mulai gratis, naik kapan pun siap</h2>
      <div class="switch" role="group" aria-label="Periode tagihan">
        <button type="button" class="on" data-period="1" aria-pressed="true">Bulanan</button>
        <button type="button" data-period="12" aria-pressed="false">Tahunan <small>bayar 10 bulan</small></button>
      </div>
    </div>
    <div class="tiers">
      <article class="tier free">
        <h3>Free</h3>
        <p class="price"><span class="cur">Rp</span><strong>0</strong><span class="per">selamanya</span></p>
        <ul><li>Teori dan video pembelajaran dasar dengan iklan</li><li>Latihan soal terbatas</li></ul>
        <a class="cta ghost" href="register.php">Daftar gratis</a>
      </article>
      <?php foreach ($plans as $key => [$name, $price, $features]): ?>
        <article class="tier<?= $key === 'pro' ? ' pop' : '' ?>">
          <?php if ($key === 'pro'): ?><span class="pop-tag">Termasuk pembahasan soal</span><?php endif; ?>
          <h3><?= e($name) ?></h3>
          <p class="price"><span class="cur">Rp</span><strong data-base="<?= $price ?>"><?= $rp($price) ?></strong><span class="per" data-per>/ bulan</span></p>
          <ul><?php foreach ($features as $f): ?><li><?= e($f) ?></li><?php endforeach; ?></ul>
          <a class="cta<?= $key === 'pro' ? '' : ' ghost' ?>" href="register.php">Pilih <?= e(trim(str_replace('Premium', '', $name))) ?></a>
        </article>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- Minggu 12: tentang -->
  <section class="sec tentang" id="tentang" data-week="12" data-name="Tentang">
    <h2><?= week_chip(12) ?>Tentang Bijakun</h2>
    <div class="about">
      <div class="story">
        <span class="draft">Draf</span>
        <p class="big">Bijakun lahir dari satu pengalaman yang sama: akuntansi terasa sulit bukan karena rumit, tapi karena dipelajari terburu-buru menjelang ujian.</p>
        <p>Kami menyusun materi dalam urutan yang jelas, menambahkan latihan dengan pembahasan di setiap soal, dan menyediakan simulasi ujian, supaya belajar bisa dimulai dari minggu pertama, bukan malam sebelum UTS.</p>
      </div>
      <div class="vm">
        <div class="vm-card"><span class="draft">Draf</span><h3>Visi</h3><p>Menjadi teman belajar akuntansi yang membuat setiap pejuang akuntansi paham, bukan sekadar hafal.</p></div>
        <div class="vm-card"><span class="draft">Draf</span><h3>Misi</h3><ul><li>Menyajikan materi akuntansi yang berurutan dan mudah diikuti.</li><li>Memberi latihan dengan pembahasan di setiap soal.</li><li>Menjaga harga tetap terjangkau untuk semua pejuang akuntansi.</li></ul></div>
        <a class="contact" href="mailto:bijakunproject@gmail.com"><?= icon('send') ?><span><b>Hubungi kami</b>bijakunproject@gmail.com</span></a>
      </div>
    </div>
  </section>

  <!-- Minggu 14: FAQ -->
  <section class="sec faq" id="faq" data-week="14" data-name="FAQ">
    <h2><?= week_chip(14) ?>Pertanyaan yang sering muncul</h2>
    <div class="faq-list">
      <details><summary>Apakah Bijakun gratis?</summary><p>Ya. Akun Free bisa langsung dipakai untuk teori dan video dasar (dengan iklan) serta latihan soal terbatas. Paket Premium mulai Rp<?= $rp($minPrice) ?> per bulan untuk membuka semuanya.</p></details>
      <details><summary>Bagaimana cara membayar paket Premium?</summary><p>Bijakun masih dalam tahap prototype, jadi pembayaran saat ini berupa simulasi dengan pilihan GoPay, OVO, dan transfer bank. Paket tahunan cukup bayar 10 bulan.</p></details>
      <details><summary>Cocok untuk siapa?</summary><p>Untuk semua pejuang akuntansi, baik yang baru mulai, ingin mengulang dasar, maupun sedang bersiap menghadapi ujian seperti UTS dan UAS.</p></details>
      <details><summary>Apa isi paket Siap UTS &amp; UAS?</summary><p>Simulasi soal campuran seperti ujian sungguhan: Simulasi UTS dari paruh pertama materi dan Simulasi UAS dari semua materi. Paket ini ada di Premium Expert.</p></details>
      <details><summary>Bisa dipakai di HP?</summary><p>Bisa. Bijakun berjalan di browser HP maupun laptop, tanpa perlu memasang aplikasi.</p></details>
      <details><summary>Kenapa harus verifikasi email saat daftar?</summary><p>Kode OTP dikirim ke emailmu untuk memastikan akun benar milikmu. Email yang sama dipakai bila kamu lupa password.</p></details>
    </div>
  </section>

  <!-- Minggu 16: penutup -->
  <section class="close" id="daftar" data-week="16" data-name="UAS">
    <h2>Minggu 1 dimulai hari ini.</h2>
    <p>Buat akun gratis, kerjakan bab pertama, dan lihat progresmu bergerak sampai UAS.</p>
    <div class="close-act"><a class="cta lg" href="register.php">Daftar gratis</a><a class="text-link" href="login.php">Sudah punya akun? Masuk</a></div>
  </section>
</main>

<footer class="foot">
  <div class="foot-in">
    <a class="brand" href="./"><img src="assets/img/logo-mark.png" alt="" width="187" height="256"><span>bija<b>kun</b></span></a>
    <nav aria-label="Tautan bawah"><a href="#fitur">Fitur</a><a href="#harga">Harga</a><a href="#faq">FAQ</a><a href="mailto:bijakunproject@gmail.com">Kontak</a></nav>
    <p>© <?= date('Y') ?> Bijakun. Prototype layanan belajar akuntansi.</p>
  </div>
</footer>

<script src="<?= asset('assets/js/landing.js') ?>" defer></script>
</body>
</html>
