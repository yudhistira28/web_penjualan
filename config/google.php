<?php
/**
 * config/google.php
 * Pengaturan "Masuk dengan Google" (OAuth 2.0).
 *
 * CARA MENGISI (gratis, sekali saja):
 *  1. Buka https://console.cloud.google.com/  -> buat project baru.
 *  2. APIs & Services -> OAuth consent screen -> External -> isi nama aplikasi & email -> Save.
 *     (selama masih "Testing", tambahkan email Google yang mau dipakai login di "Test users")
 *  3. APIs & Services -> Credentials -> Create Credentials -> OAuth client ID -> Web application.
 *  4. Di "Authorized redirect URIs" isi PERSIS alamat yang tampil di halaman
 *     auth/google_login.php (contoh lokal: http://localhost:8081/sport_olahraga/auth/google_callback.php).
 *  5. Salin Client ID & Client secret ke dua baris di bawah ini.
 */
if (!defined('GOOGLE_CLIENT_ID'))     define('GOOGLE_CLIENT_ID', '');
if (!defined('GOOGLE_CLIENT_SECRET')) define('GOOGLE_CLIENT_SECRET', '');

function google_aktif(): bool
{
    return GOOGLE_CLIENT_ID !== '' && GOOGLE_CLIENT_SECRET !== '';
}

// Alamat callback otomatis mengikuti host & folder proyek (localhost maupun hosting)
function google_redirect_uri(): string
{
    $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
              || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $folder = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/auth/x.php')), '/');
    return ($https ? 'https://' : 'http://') . $host . $folder . '/google_callback.php';
}

// Panggilan HTTP ke Google. Hasil: [array|null, pesan_error|null]
function google_http(string $url, ?array $post = null, ?string $bearer = null): array
{
    $headers = ['Accept: application/json'];
    if ($bearer) $headers[] = 'Authorization: Bearer ' . $bearer;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        if ($post !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
        }
        $res = curl_exec($ch);
        if ($res === false) return [null, curl_error($ch)];
        return [json_decode($res, true), null];
    }

    $opts = ['http' => ['method' => $post !== null ? 'POST' : 'GET', 'timeout' => 15, 'ignore_errors' => true,
        'header' => implode("\r\n", $headers) . ($post !== null ? "\r\nContent-Type: application/x-www-form-urlencoded" : '')]];
    if ($post !== null) $opts['http']['content'] = http_build_query($post);
    $res = @file_get_contents($url, false, stream_context_create($opts));
    if ($res === false) return [null, 'Tidak bisa terhubung ke Google'];
    return [json_decode($res, true), null];
}
