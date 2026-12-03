<?php
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';

if (($_SESSION['role'] ?? '') != 'admin') {
    http_response_code(403);
    exit();
}

$id = (int) ($_GET['id'] ?? 0);

function hitung($koneksi, $id, $status)
{
    $q = mysqli_query($koneksi, "SELECT COUNT(*) as t FROM orders WHERE user_id=$id AND status='$status'");
    return (int) mysqli_fetch_assoc($q)['t'];
}

header('Content-Type: application/json');
echo json_encode([
    "pending"  => hitung($koneksi, $id, 'pending'),
    "diproses" => hitung($koneksi, $id, 'diproses'),
    "dikirim"  => hitung($koneksi, $id, 'dikirim'),
    "selesai"  => hitung($koneksi, $id, 'selesai'),
]);
