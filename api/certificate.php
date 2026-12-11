<?php
/**
 * Bijakun - API sertifikat
 * action: issue   terbitkan sertifikat kalau semua syarat terpenuhi (sekali per pengguna)
 */
require_once __DIR__ . '/../includes/api.php';

if ($action !== 'issue') {
    respond(false, 'Aksi tidak dikenal.', [], 400);
}
$cert = issue_certificate($user);
if (!$cert) {
    respond(false, 'Syarat sertifikat belum terpenuhi.', ['req' => cert_requirements((int)$user['id'])], 422);
}
respond(true, 'Selamat! Sertifikatmu sudah terbit.', ['code' => $cert['code']]);
