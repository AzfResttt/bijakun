<?php
/**
 * Bijakun - API target harian & pengingat live teaching
 * action:
 *   add      {type: 'video'|'soal', label}
 *   toggle   {id, done}
 *   delete   {id}
 *   remind   {date: 'YYYY-MM-DD'}   toggle pengingat (hanya tanggal yang ada live teaching)
 * Semua aksi tugas mengembalikan daftar target hari ini.
 */
require_once __DIR__ . '/../includes/api.php';

$uid = (int)$user['id'];

switch ($action) {
    case 'add':
        $type  = ($in['type'] ?? '') === 'soal' ? 'soal' : 'video';
        $label = mb_substr(trim((string)($in['label'] ?? '')), 0, 60);
        if ($label === '') {
            respond(false, 'Isi nama targetnya dulu.', [], 422);
        }
        $st = db()->prepare('SELECT COUNT(*) FROM tasks WHERE user_id = ? AND task_date = CURDATE()');
        $st->execute([$uid]);
        if ((int)$st->fetchColumn() >= 20) {
            respond(false, 'Maksimal 20 target per hari.', [], 422);
        }
        db()->prepare('INSERT INTO tasks (user_id, type, label, task_date) VALUES (?, ?, ?, CURDATE())')
            ->execute([$uid, $type, $label]);
        respond(true, 'Target ditambahkan.', ['tasks' => today_tasks($uid)]);

    case 'toggle':
        db()->prepare('UPDATE tasks SET done = ? WHERE id = ? AND user_id = ?')
            ->execute([empty($in['done']) ? 0 : 1, (int)($in['id'] ?? 0), $uid]);
        respond(true, '', ['tasks' => today_tasks($uid)]);

    case 'delete':
        db()->prepare('DELETE FROM tasks WHERE id = ? AND user_id = ?')->execute([(int)($in['id'] ?? 0), $uid]);
        respond(true, '', ['tasks' => today_tasks($uid)]);

    case 'remind':
        $date = (string)($in['date'] ?? '');
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $mm) || !checkdate((int)$mm[2], (int)$mm[3], (int)$mm[1])) {
            respond(false, 'Tanggal tidak valid.', [], 422);
        }
        if (!live_event((int)$mm[1], (int)$mm[2], (int)$mm[3])) {
            respond(false, 'Tidak ada live teaching di tanggal ini.', [], 422);
        }
        $st = db()->prepare('SELECT ? < CURDATE()');
        $st->execute([$date]);
        if ($st->fetchColumn()) {
            respond(false, 'Live teaching ini sudah lewat.', [], 422);
        }
        $del = db()->prepare('DELETE FROM reminders WHERE user_id = ? AND event_date = ?');
        $del->execute([$uid, $date]);
        $on = $del->rowCount() === 0;
        if ($on) {
            db()->prepare('INSERT INTO reminders (user_id, event_date) VALUES (?, ?)')->execute([$uid, $date]);
        }
        respond(true, $on ? 'Pengingat diaktifkan.' : 'Pengingat dimatikan.', ['on' => $on, 'reminders' => user_reminders($uid)]);

    default:
        respond(false, 'Aksi tidak dikenal.', [], 400);
}
