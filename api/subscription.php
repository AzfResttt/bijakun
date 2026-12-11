<?php
/**
 * Bijakun - API langganan
 * action: subscribe {plan, months, method}
 *
 * Harga dihitung di server dari $plans (browser tidak bisa menentukan harga).
 * CATATAN: pembayaran masih SIMULASI - paket langsung aktif tanpa payment gateway.
 * Untuk produksi, simpan dulu dengan status 'pending' lalu aktifkan dari
 * callback/webhook payment gateway (Midtrans, Xendit, dll.).
 */
require_once __DIR__ . '/../includes/api.php';

if ($action !== 'subscribe') {
    respond(false, 'Aksi tidak dikenal.', [], 400);
}

$key    = (string)($in['plan'] ?? '');
$months = (int)($in['months'] ?? 0);
$method = (string)($in['method'] ?? '');

if (!isset($plans[$key])) {
    respond(false, 'Paket tidak dikenal.', [], 422);
}
if (!in_array($months, [1, 12], true)) {
    respond(false, 'Periode langganan tidak valid.', [], 422);
}
if (!in_array($method, $payMethods, true)) {
    respond(false, 'Metode pembayaran tidak valid.', [], 422);
}

$uid   = (int)$user['id'];
$price = $plans[$key][1] * ($months === 12 ? 10 : 1); // tahunan: bayar 10 bulan

$current = current_plan($uid);
if ($current && $current['key'] === $key) {
    respond(false, 'Paket ini sudah aktif.', [], 409);
}

$pdo = db();
$pdo->beginTransaction();
try {
    $pdo->prepare("UPDATE subscriptions SET status = 'replaced' WHERE user_id = ? AND status = 'active'")->execute([$uid]);
    $pdo->prepare('INSERT INTO subscriptions (user_id, plan_key, months, price, method, expires_at)
                   VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? MONTH))')
        ->execute([$uid, $key, $months, $price, $method, $months]);
    $pdo->commit();
} catch (Throwable $ex) {
    $pdo->rollBack();
    error_log('Bijakun subscribe: ' . $ex->getMessage());
    respond(false, 'Gagal mengaktifkan paket. Coba lagi.', [], 500);
}

respond(true, $plans[$key][0] . ' aktif. Terima kasih!', ['plan' => current_plan($uid)]);
