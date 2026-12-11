<?php
$page = 'todo'; $nav = 'todo'; $title = 'Daftar Tugas';
include __DIR__ . '/includes/header.php';
?>
<h1 class="page-title" data-i18n="todo">Daftar Tugas</h1>

<div class="todo">
  <section class="panel targets">
    <h2 class="pill center" data-i18n="daily">Target Harian</h2>

    <div class="tprog">
      <div class="bar"><i class="fill" id="tFill"></i></div>
      <span id="tText">0 dari 0 selesai</span>
    </div>

    <ul id="taskList" class="tasks"></ul>

    <form id="taskForm" class="task-form" autocomplete="off">
      <select id="taskType" aria-label="Jenis target">
        <option value="video">Video Pembelajaran</option>
        <option value="soal">Latihan Soal</option>
      </select>
      <input id="taskText" type="text" maxlength="60" placeholder="Nama target, mis. Buku Besar" aria-label="Nama target">
      <button class="btn small" type="submit">Tambah</button>
    </form>
  </section>

  <section class="panel cal">
    <div class="card-head">
      <h2 class="h" data-i18n="calendar">Kalender</h2>
      <button class="select" id="viewToggle" type="button">Mingguan</button>
    </div>

    <div class="cal-grid-wrap">
      <div class="live">
        <h3 class="serif">Live Teaching</h3>
        <ul id="liveList"></ul>
      </div>

      <div class="calendar">
        <div class="cal-nav">
          <button type="button" id="prevM" aria-label="Bulan sebelumnya"><?= icon('back') ?></button>
          <strong id="monthLabel"></strong>
          <button type="button" id="nextM" aria-label="Bulan berikutnya" class="flip"><?= icon('back') ?></button>
        </div>
        <div class="dow" id="dow"></div>
        <div class="days" id="days"></div>
      </div>
    </div>

    <div class="day-detail" id="dayDetail" aria-live="polite"></div>
  </section>
</div>
<?php
$bjExtra = [
    'tasks'     => today_tasks((int)$user['id']),
    'reminders' => user_reminders((int)$user['id']),
    // Jadwal yang dibuat admin, 1 tahun ke belakang s/d 2 tahun ke depan
    'live'      => [
        'schedule' => live_schedule(date('Y-m-d', strtotime('-1 year')), date('Y-m-d', strtotime('+2 years'))),
        'admin'    => $user['admin'],
        'topics'   => array_values(array_column($materi, 0)),
    ],
];
include __DIR__ . '/includes/footer.php';
?>
