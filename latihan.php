<?php
require_once __DIR__ . '/includes/data.php';
$mid = isset($_GET['m']) ? (int)$_GET['m'] : 1;
if (!isset($materi[$mid]) && !is_exam($mid)) { $mid = (int)array_key_first($materi); }
if (!$mid) { header('Location: belajar.php'); exit; }
$quizName = quiz_title($mid);

$page = 'latihan'; $nav = 'belajar'; $title = $quizName;
$backTitle = is_exam($mid) ? 'Paket UTS & UAS' : 'Latihan Soal'; $backHref = 'belajar.php';
include __DIR__ . '/includes/header.php';

$canPractice = can_practice($access, $mid);
if ($canPractice) {
    // Soal dikirim TANPA kunci jawaban & pembahasan; pemeriksaan di api/quiz.php
    $bjExtra = ['quiz' => [$mid => array_map(fn($x) => ['q' => $x['q'], 'o' => $x['o']], $quiz[$mid] ?? [])]];
}
?>
<?php if (!$canPractice): ?>
  <?= locked_panel($quizName, required_plan('quiz', $mid), 'belajar.php') ?>
<?php else: ?>
<div class="panel quiz" data-materi="<?= $mid ?>" id="quiz">
  <div class="quiz-top">
    <div class="chip"><?= e($quizName) ?></div>
    <div class="chip num" id="qNum">1.</div>
  </div>

  <div id="quizBody">
    <div class="q-box" id="qText"></div>
    <div class="options" id="options" role="radiogroup" aria-label="Pilihan jawaban"></div>

    <div class="feedback" id="feedback" hidden></div>

    <div class="quiz-actions">
      <div class="dots" id="dots" aria-hidden="true"></div>
      <button class="btn ghost" id="checkBtn" type="button" disabled>Periksa jawaban</button>
      <button class="btn" id="nextBtn" type="button" hidden>Soal berikutnya</button>
    </div>
  </div>

  <div id="result" class="result" hidden></div>
</div>
<?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
