<?php
/**
 * admin/update_status.php
 * Endpoint aksi pesanan oleh admin (dipanggil via fetch). Balasan: "SUCCESS" atau "ERROR: ...".
 *
 *  - status=diproses|dikirim|selesai|pending   (+ courier, resi untuk dikirim)   [kompatibel dengan versi lama]
 *  - aksi=bayar_ok      konfirmasi pembayaran (lunas)
 *  - aksi=bayar_tolak   tolak bukti pembayaran (+ alasan)
 *  - aksi=batal         batalkan pesanan (+ alasan), stok & voucher dikembalikan
 */
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';
require_once '../includes/helpers.php';
require_once '../includes/order_helper.php';

// hanya admin yang boleh mengubah pesanan
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit("FORBIDDEN");
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['id'])) {
    die("DATA KOSONG");
}
ensure_schema($koneksi);
require_once __DIR__ . '/../includes/admin_ext.php';

$id   = (int) $_POST['id'];
$aksi = $_POST['aksi'] ?? '';
$o    = pesanan_ambil($koneksi, $id);
if (!$o) { die("ERROR: Pesanan tidak ditemukan"); }

if ($aksi === 'bayar_ok') {
    if (in_array($o['payment_status'], ['lunas', 'paid'], true)) { die("ERROR: Pembayaran sudah lunas"); }
    mysqli_query($koneksi, "UPDATE orders SET payment_status = 'lunas', paid_at = NOW() WHERE id = $id");
    catat_tracking($koneksi, $id, $o['status'] === 'dibatalkan' ? 'dibatalkan' : $o['status'], 'Pembayaran dikonfirmasi oleh admin');
    admin_log($koneksi, 'Konfirmasi pembayaran', "pesanan #$id");
    echo "SUCCESS";
    exit();
}

if ($aksi === 'bayar_tolak') {
    $alasan = mb_substr(trim($_POST['alasan'] ?? ''), 0, 200);
    $st = mysqli_prepare($koneksi, "UPDATE orders SET payment_status = 'pending', payment_proof = NULL WHERE id = ?");
    mysqli_stmt_bind_param($st, "i", $id);
    mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
    if (!empty($o['payment_proof'])) {
        $f = dirname(__DIR__) . '/uploads/bukti/' . basename($o['payment_proof']);
        if (is_file($f)) { @unlink($f); }
    }
    catat_tracking($koneksi, $id, $o['status'], 'Bukti pembayaran ditolak' . ($alasan !== '' ? ': ' . $alasan : '') . '. Silakan unggah ulang.');
    admin_log($koneksi, 'Tolak bukti bayar', "pesanan #$id");
    echo "SUCCESS";
    exit();
}

if ($aksi === 'batal') {
    [$ok, $msg] = pesanan_batalkan($koneksi, $id, trim($_POST['alasan'] ?? '') ?: 'Dibatalkan oleh admin', ['pending', 'diproses', 'dikirim']);
    if ($ok) { admin_log($koneksi, 'Batalkan pesanan', "pesanan #$id"); }
    echo $ok ? "SUCCESS" : "ERROR: $msg";
    exit();
}

// ---- ubah status (kompatibel dengan tombol lama: id + status) ----
$status = $_POST['status'] ?? '';
if (!in_array($status, ['pending', 'diproses', 'dikirim', 'selesai'], true)) {
    die("STATUS SALAH");
}
// pembayaran non-COD wajib lunas sebelum barang diproses/dikirim
$lunas = in_array($o['payment_status'], ['lunas', 'paid'], true);
if (in_array($status, ['diproses', 'dikirim'], true) && !is_cod($o['payment_method']) && !$lunas) {
    die("ERROR: Pembayaran belum lunas. Konfirmasi pembayaran dulu.");
}
[$ok, $msg] = pesanan_ubah_status($koneksi, $id, $status, ['courier' => $_POST['courier'] ?? '', 'resi' => $_POST['resi'] ?? '']);
if ($ok) { admin_log($koneksi, 'Ubah status pesanan', "pesanan #$id -> $status"); }
echo $ok ? "SUCCESS" : "ERROR: $msg";
