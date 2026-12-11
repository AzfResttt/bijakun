<?php
/**
 * Bijakun - API akun
 * action: update_name {name} | update_username {username} | change_password {old, new, new2}
 */
require_once __DIR__ . '/../includes/api.php';

switch ($action) {
    case 'update_name':
        $name = trim((string)($in['name'] ?? ''));
        if ($err = validate_name($name)) {
            respond(false, $err, [], 422);
        }
        db()->prepare('UPDATE users SET name = ? WHERE id = ?')->execute([$name, $user['id']]);
        respond(true, 'Nama disimpan.', ['name' => $name]);

    case 'update_username':
        $u = strtolower(ltrim(trim((string)($in['username'] ?? '')), '@'));
        if ($err = username_error($u)) {
            respond(false, $err, [], 422);
        }
        if ($u === $user['username']) {
            respond(true, 'Username tidak berubah.', ['username' => $u]);
        }
        if (username_taken($u, (int)$user['id'])) {
            respond(false, 'Username @' . $u . ' sudah dipakai orang lain.', [], 409);
        }
        try {
            db()->prepare('UPDATE users SET username = ? WHERE id = ?')->execute([$u, $user['id']]);
        } catch (PDOException $ex) {
            respond(false, 'Username @' . $u . ' sudah dipakai orang lain.', [], 409);
        }
        respond(true, 'Username disimpan.', ['username' => $u]);

    case 'change_password':
        $old  = (string)($in['old'] ?? '');
        $new  = (string)($in['new'] ?? '');
        $new2 = (string)($in['new2'] ?? '');

        $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
        $st->execute([$user['id']]);
        if (!password_verify($old, (string)$st->fetchColumn())) {
            respond(false, 'Password lama tidak cocok.', [], 422);
        }
        if ($err = validate_password($new)) {
            respond(false, $err, [], 422);
        }
        if ($new !== $new2) {
            respond(false, 'Konfirmasi password tidak sama.', [], 422);
        }
        if ($new === $old) {
            respond(false, 'Password baru harus berbeda dari password lama.', [], 422);
        }
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($new, PASSWORD_DEFAULT), $user['id']]);
        session_regenerate_id(true);
        respond(true, 'Password berhasil diganti.');

    default:
        respond(false, 'Aksi tidak dikenal.', [], 400);
}
