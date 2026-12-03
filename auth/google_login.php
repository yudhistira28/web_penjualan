<?php
/**
 * auth/google_login.php - memulai "Masuk dengan Google".
 */
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/google.php';

if (!google_aktif()) {
    // Belum dikonfigurasi: tampilkan panduan singkat (bukan error putih)
    $uri = google_redirect_uri();
    ?>
<!DOCTYPE html>
<html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login Google belum diatur</title>
<style>body{font-family:system-ui,Segoe UI,Arial,sans-serif;background:#fff5f0;margin:0;padding:40px 16px;color:#222}
.c{max-width:640px;margin:0 auto;background:#fff;border-radius:14px;padding:28px 30px;box-shadow:0 10px 40px rgba(0,0,0,.08)}
h1{font-size:20px;margin:0 0 10px}code{background:#f3f3f3;padding:3px 7px;border-radius:5px;word-break:break-all}
li{margin:7px 0;line-height:1.55}a{color:#e8281a}</style></head><body><div class="c">
<h1>Login dengan Google belum diaktifkan</h1>
<p>Tombolnya sudah terpasang, tinggal diisi kunci dari Google (gratis):</p>
<ol>
<li>Buka <a href="https://console.cloud.google.com/" target="_blank" rel="noopener">Google Cloud Console</a>, buat project, lalu atur <b>OAuth consent screen</b> (External).</li>
<li>Menu <b>Credentials &rarr; Create Credentials &rarr; OAuth client ID &rarr; Web application</b>.</li>
<li>Pada <b>Authorized redirect URIs</b> isi persis: <br><code><?= htmlspecialchars($uri, ENT_QUOTES, 'UTF-8') ?></code></li>
<li>Salin <b>Client ID</b> dan <b>Client secret</b> ke file <code>config/google.php</code>.</li>
</ol>
<p><a href="login.php">&larr; Kembali ke halaman login</a></p>
</div></body></html>
<?php
    exit;
}

$_SESSION['google_state'] = bin2hex(random_bytes(16));

$url = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
    'client_id'     => GOOGLE_CLIENT_ID,
    'redirect_uri'  => google_redirect_uri(),
    'response_type' => 'code',
    'scope'         => 'openid email profile',
    'state'         => $_SESSION['google_state'],
    'prompt'        => 'select_account',
]);
header('Location: ' . $url);
exit;
