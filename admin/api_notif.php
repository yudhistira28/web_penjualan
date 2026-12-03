<?php
/** admin/api_notif.php - JSON notifikasi (dipanggil berkala oleh lonceng di header). */
require_once __DIR__ . '/../includes/session.php';
header('Content-Type: application/json; charset=utf-8');
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') { http_response_code(403); echo '{}'; exit; }
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/admin_ext.php';
session_write_close();   // jangan mengunci sesi saat polling

$uid = (int) $_SESSION['user_id'];
function n1($k, $sql) { $q = mysqli_query($k, $sql); $r = $q ? mysqli_fetch_row($q) : [0]; return (int) ($r[0] ?? 0); }

$out = [
    'pending'   => n1($koneksi, "SELECT COUNT(*) FROM orders WHERE status='pending'"),
    'verif'     => n1($koneksi, "SELECT COUNT(*) FROM orders WHERE payment_status='menunggu_verifikasi' AND status<>'dibatalkan'"),
    'chat'      => n1($koneksi, "SELECT COUNT(*) FROM chats WHERE is_read='0' AND receiver_id=$uid"),
    'stok'      => n1($koneksi, "SELECT COUNT(*) FROM products WHERE stock <= COALESCE(stock_min,5)"),
    'last_order'=> n1($koneksi, "SELECT COALESCE(MAX(id),0) FROM orders"),
    'last_chat' => n1($koneksi, "SELECT COALESCE(MAX(id),0) FROM chats WHERE receiver_id=$uid"),
    'items'     => [],
];
$q = mysqli_query($koneksi, "SELECT id, customer_name, total, created_at FROM orders ORDER BY id DESC LIMIT 5");
while ($q && ($r = mysqli_fetch_assoc($q))) {
    $out['items'][] = ['t' => strtotime($r['created_at']), 'ico' => 'fa-cart-shopping',
        'judul' => 'Pesanan #' . (int) $r['id'] . ' - ' . ($r['customer_name'] ?: 'Pelanggan'),
        'sub' => 'Rp ' . rp($r['total']), 'href' => 'kelola_pesanan.php?buka=' . (int) $r['id'], 'key' => 'o' . (int) $r['id'], 'tipe' => 'o'];
}
$q = mysqli_query($koneksi, "SELECT c.id, c.message, c.created_at, u.name FROM chats c LEFT JOIN users u ON u.id=c.sender_id
                             WHERE c.receiver_id=$uid AND c.is_read='0' ORDER BY c.id DESC LIMIT 4");
while ($q && ($r = mysqli_fetch_assoc($q))) {
    $out['items'][] = ['t' => strtotime($r['created_at']), 'ico' => 'fa-comment-dots',
        'judul' => 'Chat dari ' . ($r['name'] ?: 'Pelanggan'), 'sub' => mb_strimwidth((string) $r['message'], 0, 60, '...'),
        'href' => 'support_center.php', 'key' => 'c' . (int) $r['id'], 'tipe' => 'c'];
}
$q = mysqli_query($koneksi, "SELECT r.id, r.rating, r.created_at, p.name AS produk, u.name FROM product_reviews r
                             LEFT JOIN products p ON p.id = r.product_id LEFT JOIN users u ON u.id = r.user_id
                             WHERE r.status = 'pending' ORDER BY r.id DESC LIMIT 4");
while ($q && ($r = mysqli_fetch_assoc($q))) {
    $out['items'][] = ['t' => strtotime($r['created_at']), 'ico' => 'fa-star',
        'judul' => 'Ulasan baru ' . (int) $r['rating'] . '★ - ' . ($r['name'] ?: 'Pelanggan'),
        'sub' => mb_strimwidth((string) $r['produk'], 0, 40, '...'), 'href' => 'ulasan.php', 'key' => 'r' . (int) $r['id'], 'tipe' => 'r'];
}
require_once __DIR__ . '/../includes/retur_helper.php';
ensure_returns_table($koneksi);
retur_sinkron($koneksi);
$q = mysqli_query($koneksi, "SELECT t.id, t.order_id, t.reason, t.status, t.ship_courier, t.ship_resi, t.refund_amount, o.total,
                                    COALESCE(t.updated_at, t.created_at) AS waktu, u.name
                             FROM order_returns t LEFT JOIN users u ON u.id = t.user_id LEFT JOIN orders o ON o.id = t.order_id
                             WHERE t.status IN ('menunggu', 'dikirim', 'diterima') ORDER BY waktu DESC LIMIT 6");
while ($q && ($r = mysqli_fetch_assoc($q))) {
    $nm = $r['name'] ?: 'Pelanggan';
    if ($r['status'] === 'dikirim') {
        $judul = 'Retur #' . (int) $r['order_id'] . ' dikirim - ' . $nm;
        $sub   = trim($r['ship_courier'] . ' ' . $r['ship_resi']) . ' (tunggu barang tiba)';
    } elseif ($r['status'] === 'diterima') {
        $judul = 'Retur #' . (int) $r['order_id'] . ': kembalikan dana - ' . $nm;
        $sub   = 'Rp ' . rp(retur_nominal($r, $r['total'])) . ' menunggu ditransfer';
    } else {
        $judul = 'Retur #' . (int) $r['order_id'] . ' - ' . $nm;
        $sub   = mb_strimwidth((string) $r['reason'], 0, 40, '...');
    }
    $out['items'][] = ['t' => strtotime($r['waktu']), 'ico' => 'fa-rotate-left', 'judul' => $judul, 'sub' => $sub,
        'href' => 'retur.php?tab=' . $r['status'] . '#r' . (int) $r['id'], 'key' => 'x' . (int) $r['id'] . $r['status'], 'tipe' => 'x'];
}
usort($out['items'], function ($a, $b) { return $b['t'] <=> $a['t']; });
$out['items'] = array_slice($out['items'], 0, 8);
foreach ($out['items'] as &$it) { $it['waktu'] = waktu_lalu($it['t']); unset($it['t']); }
echo json_encode($out);
