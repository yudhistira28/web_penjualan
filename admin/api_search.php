<?php
/** admin/api_search.php - pencarian cepat (Ctrl+K): pesanan, produk, pelanggan. */
require_once __DIR__ . '/../includes/session.php';
header('Content-Type: application/json; charset=utf-8');
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') { http_response_code(403); echo '[]'; exit; }
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/helpers.php';
session_write_close();

$q = trim((string) ($_GET['q'] ?? ''));
$hasil = [];
if (mb_strlen($q) < 2) { echo '[]'; exit; }
$like = '%' . $q . '%';
$idq  = ltrim($q, '#');
$idn  = ctype_digit($idq) ? (int) $idq : 0;

$st = mysqli_prepare($koneksi, "SELECT id, customer_name, total, status FROM orders WHERE id = ? OR customer_name LIKE ? OR phone LIKE ? ORDER BY id DESC LIMIT 5");
mysqli_stmt_bind_param($st, 'iss', $idn, $like, $like);
mysqli_stmt_execute($st);
$rs = mysqli_stmt_get_result($st);
while ($r = mysqli_fetch_assoc($rs)) {
    $hasil[] = ['grup' => 'Pesanan', 'ico' => 'fa-cart-shopping', 'judul' => '#' . (int) $r['id'] . ' - ' . ($r['customer_name'] ?: 'Pelanggan'),
        'sub' => ucfirst($r['status']) . ' - Rp ' . rp($r['total']), 'href' => 'detail_order.php?id=' . (int) $r['id']];
}
mysqli_stmt_close($st);

$st = mysqli_prepare($koneksi, "SELECT id, name, price, stock FROM products WHERE name LIKE ? ORDER BY id DESC LIMIT 5");
mysqli_stmt_bind_param($st, 's', $like);
mysqli_stmt_execute($st);
$rs = mysqli_stmt_get_result($st);
while ($r = mysqli_fetch_assoc($rs)) {
    $hasil[] = ['grup' => 'Produk', 'ico' => 'fa-box-open', 'judul' => $r['name'],
        'sub' => 'Rp ' . rp($r['price']) . ' - stok ' . (int) $r['stock'], 'href' => 'kelola_produk.php?q=' . rawurlencode($r['name'])];
}
mysqli_stmt_close($st);

$st = mysqli_prepare($koneksi, "SELECT id, name, nama_lengkap, email, no_telepon FROM users WHERE role='customer' AND (name LIKE ? OR nama_lengkap LIKE ? OR email LIKE ? OR username LIKE ? OR no_telepon LIKE ?) LIMIT 5");
mysqli_stmt_bind_param($st, 'sssss', $like, $like, $like, $like, $like);
mysqli_stmt_execute($st);
$rs = mysqli_stmt_get_result($st);
while ($r = mysqli_fetch_assoc($rs)) {
    $hasil[] = ['grup' => 'Pelanggan', 'ico' => 'fa-user', 'judul' => $r['nama_lengkap'] ?: $r['name'],
        'sub' => (string) $r['email'], 'href' => 'pelanggan_terbaik.php?q=' . rawurlencode((string) ($r['email'] ?: $r['name']))];
}
mysqli_stmt_close($st);
echo json_encode($hasil);
