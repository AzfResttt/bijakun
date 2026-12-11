<?php
/**
 * Bijakun - kirim email lewat SMTP (tanpa library tambahan)
 * Mendukung SMTPS port 465 (Gmail). Atur di config.local.php:
 *   define('MAIL_MODE', 'smtp'); define('SMTP_USER', '...@gmail.com'); define('SMTP_PASS', 'app password');
 * Di lokal (MAIL_MODE 'log') email hanya ditulis ke database/mail.log.
 */
require_once __DIR__ . '/config.php';

/** Kirim email teks + HTML. Mengembalikan true kalau berhasil. */
function send_mail(string $to, string $subject, string $text, string $html): bool
{
    if (MAIL_MODE !== 'smtp') {
        $line = date('c') . " TO=$to SUBJECT=$subject\n$text\n-----\n";
        return file_put_contents(__DIR__ . '/../database/mail.log', $line, FILE_APPEND) !== false;
    }

    $from = SMTP_USER;
    $boundary = 'bj' . bin2hex(random_bytes(8));
    $enc = fn($s) => '=?UTF-8?B?' . base64_encode($s) . '?=';
    $headers = [
        'Date: ' . date('r'),
        'From: ' . $enc(MAIL_FROM_NAME) . " <$from>",
        "To: <$to>",
        'Subject: ' . $enc($subject),
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . (explode('@', $from)[1] ?? 'bijakun') . '>',
        'MIME-Version: 1.0',
        "Content-Type: multipart/alternative; boundary=\"$boundary\"",
    ];
    $body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
          . chunk_split(base64_encode($text))
          . "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
          . chunk_split(base64_encode($html))
          . "--$boundary--\r\n";
    $data = implode("\r\n", $headers) . "\r\n\r\n" . $body;

    $fp = @stream_socket_client('ssl://' . SMTP_HOST . ':' . SMTP_PORT, $errno, $errstr, 15);
    if (!$fp) {
        error_log("Bijakun mail: koneksi gagal $errstr");
        return false;
    }
    stream_set_timeout($fp, 15);

    // Baca balasan SMTP (bisa banyak baris "250-...") dan cek kodenya
    $expect = function (string $code) use ($fp): bool {
        $resp = '';
        while (($line = fgets($fp, 515)) !== false) {
            $resp .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        if (strncmp($resp, $code, 3) !== 0) {
            error_log('Bijakun mail: diharapkan ' . $code . ', dapat: ' . trim($resp));
            return false;
        }
        return true;
    };
    $cmd = function (string $line, string $code) use ($fp, $expect): bool {
        fwrite($fp, $line . "\r\n");
        return $expect($code);
    };

    $ok = $expect('220')
        && $cmd('EHLO bijakun', '250')
        && $cmd('AUTH LOGIN', '334')
        && $cmd(base64_encode(SMTP_USER), '334')
        && $cmd(base64_encode(SMTP_PASS), '235')
        && $cmd("MAIL FROM:<$from>", '250')
        && $cmd("RCPT TO:<$to>", '250')
        && $cmd('DATA', '354')
        // Baris yang diawali titik harus digandakan (aturan SMTP)
        && $cmd(preg_replace('/^\./m', '..', $data) . "\r\n.", '250');
    @fwrite($fp, "QUIT\r\n");
    fclose($fp);
    return $ok;
}

/** Email berisi kode OTP. $purpose: 'verify' | 'reset' */
function send_code_mail(string $to, string $name, string $code, string $purpose): bool
{
    $what = $purpose === 'verify' ? 'memverifikasi email akun Bijakun-mu' : 'mengatur ulang password akun Bijakun-mu';
    $subject = $purpose === 'verify' ? "Kode verifikasi Bijakun: $code" : "Kode reset password Bijakun: $code";
    $text = "Halo $name,\n\nGunakan kode berikut untuk $what:\n\n    $code\n\n"
          . "Kode berlaku 10 menit. Jangan berikan kode ini kepada siapa pun, termasuk yang mengaku tim Bijakun.\n"
          . "Kalau kamu tidak meminta kode ini, abaikan email ini.\n\n— Bijakun";
    $n = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
    $html = '<div style="font-family:Arial,sans-serif;max-width:480px;margin:auto;padding:24px;color:#141414">'
          . '<h2 style="color:#1d3a8a;margin:0 0 12px">bija<b>kun</b></h2>'
          . "<p>Halo $n,</p><p>Gunakan kode berikut untuk $what:</p>"
          . '<p style="font-size:32px;font-weight:bold;letter-spacing:8px;background:#fbe9a4;border-radius:12px;padding:14px;text-align:center">' . $code . '</p>'
          . '<p style="color:#555;font-size:14px">Kode berlaku <b>10 menit</b>. Jangan berikan kode ini kepada siapa pun, termasuk yang mengaku tim Bijakun.</p>'
          . '<p style="color:#888;font-size:13px">Kalau kamu tidak meminta kode ini, abaikan email ini.</p></div>';
    return send_mail($to, $subject, $text, $html);
}
