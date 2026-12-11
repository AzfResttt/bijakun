<?php
/**
 * Bijakun - API notifikasi
 * action: read {id} | read_all
 */
require_once __DIR__ . '/../includes/api.php';

$uid = (int)$user['id'];

switch ($action) {
    case 'read':
        db()->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?')
            ->execute([(int)($in['id'] ?? 0), $uid]);
        respond(true);

    case 'read_all':
        db()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?')->execute([$uid]);
        respond(true);

    default:
        respond(false, 'Aksi tidak dikenal.', [], 400);
}
