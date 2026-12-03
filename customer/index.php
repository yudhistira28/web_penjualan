<?php
/**
 * customer/index.php
 * Beranda customer. Seluruh tampilan ada di includes/store_home.php
 * (dipakai bersama dengan beranda publik /index.php).
 */
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';

// CEK LOGIN CUSTOMER
// admin yang sedang "Lihat toko" juga boleh membuka beranda ini (tombol Beranda/logo dari halaman produk)
if (!isset($_SESSION['user_id']) || !in_array(($_SESSION['role'] ?? ''), ['customer', 'admin'], true)) {
    header("Location: ../auth/login.php");
    exit();
}

$ROOT = '../';
$CUST = '';
require __DIR__ . '/../includes/store_home.php';
