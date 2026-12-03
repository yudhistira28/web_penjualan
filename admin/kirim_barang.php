<?php
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';

if (($_SESSION['role'] ?? '') != 'admin') {
    exit("No access");
}

$id = (int) ($_POST['order_id'] ?? 0);

/* UPDATE STATUS */
mysqli_query($koneksi, "UPDATE orders SET status='dikirim' WHERE id='$id'");

/* TRACKING */
mysqli_query($koneksi, "INSERT INTO order_tracking(order_id,status,note) VALUES('$id','dikirim','Barang sudah dikirim oleh admin')");

echo "Barang berhasil dikirim";
