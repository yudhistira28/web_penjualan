<?php
/**
 * customer/add_to_cart.php
 * Handler tambah ke keranjang (dipakai tombol keranjang di kartu produk).
 * Tidak punya tampilan sendiri: setelah diproses langsung redirect.
 */
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';
require_once 'cart_helper.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$id = (int) ($_GET['id'] ?? 0);

// Akses langsung lewat URL (bukan POST) -> arahkan ke halaman detail
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !(isset($_POST['add']) || isset($_POST['buy_now']))) {
    header("Location: " . ($id ? "detail.php?id=$id" : "index.php"));
    exit();
}

$produk = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT * FROM products WHERE id = $id"));
if (!$produk) {
    $_SESSION['pesan_gagal'] = 'Produk tidak ditemukan.';
    header("Location: index.php");
    exit();
}

$qty = max(1, (int) ($_POST['qty'] ?? 1));

// Produk bervarian harus memilih varian di halaman detail
$cekVarian = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) AS n FROM product_variants WHERE product_id = $id"));
if ((int) ($cekVarian['n'] ?? 0) > 0) {
    header("Location: detail.php?id=$id");
    exit();
}

if ($qty > (int) $produk['stock']) {
    $_SESSION['pesan_gagal'] = 'Stok tidak mencukupi untuk "' . $produk['name'] . '".';
    header("Location: index.php");
    exit();
}

cart_add_item($koneksi, $_SESSION['user_id'], $produk['id'], $qty);

if (isset($_POST['buy_now'])) {
    cart_pilih_produk($koneksi, $_SESSION['user_id'], $produk['id']);
}

header("Location: " . (isset($_POST['buy_now']) ? "checkout.php" : "cart.php"));
exit();
