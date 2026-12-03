<?php
/**
 * customer/index.php
 * Beranda customer (Dashboard). Seluruh tampilan ada di includes/store_home.php
 * (dipakai bersama dengan beranda publik /index.php).
 *
 * Aturan masuk:
 *  - Dibuka langsung lewat link (ketik / bookmark / dibagikan) -> video intro dulu, lalu Dashboard.
 *  - Dibuka lewat klik di dalam toko (logo/Beranda)           -> langsung Dashboard, tanpa video.
 *  - Orang yang BELUM login / sesinya berbeda                  -> diarahkan ke Landing (bukan ke Dashboard orang lain).
 *    (Dashboard dibaca dari sesi browser masing-masing, jadi tidak mungkin tertukar antar customer.)
 */
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';

// Belum login -> Landing (video intro lalu beranda pengunjung)
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php?intro=1");
    exit();
}

// Login tetapi bukan customer/admin -> halaman login
// admin yang sedang "Lihat toko" juga boleh membuka beranda ini (tombol Beranda/logo dari halaman produk)
if (!in_array(($_SESSION['role'] ?? ''), ['customer', 'admin'], true)) {
    header("Location: ../auth/login.php");
    exit();
}

$ROOT = '../';
$CUST = '';
$body_prepend = __DIR__ . '/../includes/intro_splash.php';   // video intro (hanya diputar bila dibuka langsung lewat link)
require __DIR__ . '/../includes/store_home.php';