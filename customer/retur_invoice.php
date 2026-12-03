<?php
/**
 * customer/retur_invoice.php - invoice pengembalian barang (cetak) milik pelanggan.
 * Dibuka dari halaman Pengembalian setelah disetujui toko.
 */
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';
require_once '../includes/helpers.php';
require_once '../includes/order_helper.php';
require_once '../includes/retur_helper.php';
require_once '../includes/retur_invoice_view.php';
if (!isset($_SESSION['user_id'])) { header("Location: ../auth/login.php"); exit(); }
ensure_schema($koneksi);
ensure_returns_table($koneksi);
retur_sinkron($koneksi);

$uid = (int) $_SESSION['user_id'];
$oid = (int) ($_GET['id'] ?? 0);
$r   = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT * FROM order_returns WHERE order_id = $oid AND user_id = $uid LIMIT 1"));
if (!$r) { header("Location: pesanan.php?tab=retur"); exit(); }
retur_invoice_tampil($koneksi, $r, false);
