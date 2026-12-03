<?php
/**
 * auth/google_callback.php - Google mengembalikan pengguna ke sini.
 * Alur: cek state -> tukar code dengan token -> ambil email -> masuk / buat akun customer.
 */
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/google.php';

function google_gagal(string $pesan): void
{
    $_SESSION['login_error'] = $pesan;
    header('Location: login.php');
    exit;
}

if (!google_aktif()) {
    header('Location: google_login.php');
    exit;
}
if (isset($_GET['error'])) {
    google_gagal('Login dengan Google dibatalkan.');
}

$state = (string) ($_GET['state'] ?? '');
$code  = (string) ($_GET['code'] ?? '');
$cocok = isset($_SESSION['google_state']) && $state !== '' && hash_equals($_SESSION['google_state'], $state);
unset($_SESSION['google_state']);
if (!$cocok || $code === '') {
    google_gagal('Sesi login Google tidak valid. Silakan coba lagi.');
}

// 1) tukar code -> access token
[$tok, $err] = google_http('https://oauth2.googleapis.com/token', [
    'code'          => $code,
    'client_id'     => GOOGLE_CLIENT_ID,
    'client_secret' => GOOGLE_CLIENT_SECRET,
    'redirect_uri'  => google_redirect_uri(),
    'grant_type'    => 'authorization_code',
]);
if ($err || empty($tok['access_token'])) {
    google_gagal('Gagal menghubungi Google' . ($err ? ' (' . $err . ')' : '') . '. Periksa Client ID/Secret dan alamat redirect.');
}

// 2) ambil profil
[$info, $err] = google_http('https://openidconnect.googleapis.com/v1/userinfo', null, $tok['access_token']);
$email = strtolower(trim((string) ($info['email'] ?? '')));
if ($err || $email === '' || empty($info['email_verified'])) {
    google_gagal('Email Google tidak bisa diverifikasi.');
}
$nama = trim((string) ($info['name'] ?? '')) ?: strstr($email, '@', true);

// 3) cari akun berdasarkan email
$st = mysqli_prepare($koneksi, "SELECT * FROM users WHERE email = ? LIMIT 1");
mysqli_stmt_bind_param($st, "s", $email);
mysqli_stmt_execute($st);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
mysqli_stmt_close($st);

if ($user && $user['role'] !== 'customer') {
    google_gagal('Akun ini bukan akun pelanggan. Silakan masuk dengan username dan password.');
}

if (!$user) {
    // buat akun customer baru
    $dasar = preg_replace('/[^a-z0-9._]/', '', strtolower((string) strstr($email, '@', true)));
    if (strlen($dasar) < 3) $dasar = 'user';
    $username = $dasar;
    for ($i = 0; $i < 20; $i++) {
        $cek = mysqli_prepare($koneksi, "SELECT id FROM users WHERE username = ? LIMIT 1");
        mysqli_stmt_bind_param($cek, "s", $username);
        mysqli_stmt_execute($cek);
        $ada = mysqli_fetch_assoc(mysqli_stmt_get_result($cek));
        mysqli_stmt_close($cek);
        if (!$ada) break;
        $username = $dasar . random_int(100, 9999);
    }

    $hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);   // password acak (login lewat Google)
    $role = 'customer';
    $ins  = mysqli_prepare($koneksi, "INSERT INTO users (name, nama_lengkap, username, email, password, role) VALUES (?, ?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($ins, "ssssss", $nama, $nama, $username, $email, $hash, $role);
    if (!mysqli_stmt_execute($ins)) {
        google_gagal('Gagal membuat akun: ' . mysqli_error($koneksi));
    }
    $user = [
        'id' => mysqli_insert_id($koneksi), 'username' => $username, 'name' => $nama, 'role' => 'customer',
    ];
    mysqli_stmt_close($ins);
}

// 4) masuk
session_mark_login();
$_SESSION['user_id']  = $user['id'];
$_SESSION['username'] = $user['username'];
$_SESSION['name']     = $user['name'] ?? $user['username'];
$_SESSION['role']     = 'customer';
auth_remember_issue($koneksi, (int) $user['id']);   // tetap login di perangkat ini sampai 30 hari tidak dibuka

header('Location: ' . (session_last_page() ?: '../customer/index.php'));
exit;
