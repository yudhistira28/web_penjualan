<?php
/**
 * admin/retur_invoice.php - invoice pengembalian barang (cetak) untuk admin; ?id = nomor pengajuan retur.
 */
require_once __DIR__ . '/components/boot.php';
require_once __DIR__ . '/../includes/retur_helper.php';
require_once __DIR__ . '/../includes/retur_invoice_view.php';
ensure_returns_table($koneksi);

$rid = (int) ($_GET['id'] ?? 0);
$r   = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT * FROM order_returns WHERE id = $rid LIMIT 1"));
if (!$r) { header('Location: retur.php'); exit(); }
retur_invoice_tampil($koneksi, $r, true);
