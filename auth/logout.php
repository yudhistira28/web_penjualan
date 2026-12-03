<?php
// logout.php
// Keluar HANYA dari sesi yang menekan tombol Keluar.
//   - Admin    (logout.php?area=admin): hanya sesi admin (cookie SBADMIN) yang ditutup.
//   - Customer (logout.php)           : hanya sesi customer (cookie PHPSESSID) + token perangkat ini.
// Sesi lain di browser yang sama, perangkat lain, dan customer lain tidak ikut keluar.
require_once __DIR__ . '/../includes/session.php';

$sebagaiAdmin = session_area_admin();

if (!$sebagaiAdmin) {
    auth_remember_forget();      // hapus token "ingat perangkat" customer milik perangkat ini saja
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $cp = session_get_cookie_params();
    setcookie(session_name(), '', time() - 3600, $cp['path'], $cp['domain'] ?? '', $cp['secure'], $cp['httponly']);
}
session_destroy();

// customer yang masih login di browser ini tetap di dashboard-nya (index.php mengarahkan ke sana)
header("Location: ../index.php");
exit();
