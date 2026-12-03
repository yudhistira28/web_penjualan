<?php
/**
 * index.php  —  Beranda publik (pengunjung)
 * Seluruh tampilan ada di includes/store_home.php.
 */
require_once __DIR__ . '/includes/session.php';
require_once 'config/koneksi.php';

// Admin langsung diarahkan ke dashboard, kecuali sedang "Lihat toko" dari dashboard (?lihat=1, atau datang dari halaman /admin/).
// Izin lihat toko berlaku 30 menit sejak halaman toko terakhir dibuka, supaya klik kategori/produk tidak memantul ke dashboard.
if (isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'admin') {
    // dibuka dengan ?lihat=1, atau lewat klik dari halaman /admin/ (referrer), atau klik dari halaman situs sendiri (Sec-Fetch-Site)
    $dariKlik = isset($_GET['lihat'])
        || strpos((string) ($_SERVER['HTTP_REFERER'] ?? ''), '/admin/') !== false
        || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'same-origin';
    if ($dariKlik) { $_SESSION['admin_lihat_toko'] = time() + 1800; }
    if ((int) ($_SESSION['admin_lihat_toko'] ?? 0) > time()) {
        $_SESSION['admin_lihat_toko'] = time() + 1800;
    } else {
        header("Location: admin/index.php");
        exit();
    }
}

// Customer yang masih login (belum 30 hari tidak membuka toko) -> selalu ke Dashboard-nya sendiri.
// Bila link dibuka langsung (ketik / bookmark / dibagikan) video intro diputar dulu di Dashboard;
// bila datang dari klik di dalam toko, langsung ke Dashboard tanpa video.
if (isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'customer') {
    $refHost  = strtolower((string) parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST));
    $hostIni  = strtolower(preg_replace('/:\\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
    $dariLuar = ($refHost === '' || $refHost !== $hostIni);
    $tujuan   = session_last_page() ?: (app_base_url() . 'customer/index.php');
    if ($dariLuar && strpos($tujuan, '?') === false) { $tujuan .= '?intro=1'; }
    header("Location: " . $tujuan);
    exit();
}

$ROOT = '';
$CUST = 'customer/';
$body_prepend = __DIR__ . '/includes/intro_splash.php';   // video intro (hapus baris ini untuk menonaktifkan)
require __DIR__ . '/includes/store_home.php';