<?php
/**
 * customer/pesanan_aksi.php
 * Aksi pelanggan pada pesanannya: batalkan, terima pesanan, unggah bukti bayar, beli lagi.
 * Hanya menerima POST + token CSRF. Selalu redirect kembali dengan pesan flash.
 */
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';
require_once 'cart_helper.php';
require_once '../includes/helpers.php';
require_once '../includes/order_helper.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}
ensure_schema($koneksi);

$uid  = (int) $_SESSION['user_id'];
$oid  = (int) ($_POST['id'] ?? 0);
$aksi = $_POST['aksi'] ?? '';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok($_POST['csrf'] ?? '')) {
    header("Location: pesanan.php");
    exit();
}

$o = pesanan_ambil($koneksi, $oid);
if (!$o || (int) $o['user_id'] !== $uid) {      // hanya pemilik pesanan
    header("Location: pesanan.php");
    exit();
}

$flash = function ($tipe, $pesan) {
    $_SESSION['flash_p'] = [$tipe, $pesan];
};
$balik = "pesanan_detail.php?id=" . $oid;

if ($aksi === 'batal') {
    $sudahBayar = in_array($o['payment_status'], ['lunas', 'paid', 'menunggu_verifikasi'], true);
    if ($sudahBayar) {
        $flash('err', 'Pembayaran sudah diterima/sedang diverifikasi. Hubungi admin lewat chat untuk pembatalan.');
    } else {
        $alasan = trim($_POST['alasan'] ?? '');
        if ($alasan === '') { $alasan = 'Dibatalkan oleh pembeli'; }
        [$ok, $msg] = pesanan_batalkan($koneksi, $oid, $alasan, ['pending']);
        $flash($ok ? 'ok' : 'err', $ok ? 'Pesanan dibatalkan. Stok dikembalikan.' : $msg);
    }
}
elseif ($aksi === 'terima') {
    if ($o['status'] === 'dikirim') {
        pesanan_ubah_status($koneksi, $oid, 'selesai');
        $flash('ok', 'Terima kasih! Pesanan ditandai selesai. Jangan lupa beri ulasan ya.');
    } else {
        $flash('err', 'Pesanan belum berstatus dikirim.');
    }
}
elseif ($aksi === 'bukti') {
    if ($o['status'] !== 'pending' || is_cod($o['payment_method']) || in_array($o['payment_status'], ['lunas', 'paid'], true)) {
        $flash('err', 'Bukti pembayaran tidak diperlukan untuk pesanan ini.');
    } else {
        $err = '';
        $nama = simpan_upload_gambar('bukti', dirname(__DIR__) . '/uploads/bukti', 'bukti' . $oid, $err);
        if ($nama === null) {
            $flash('err', $err);
        } else {
            if (!empty($o['payment_proof'])) {
                $lama = dirname(__DIR__) . '/uploads/bukti/' . basename($o['payment_proof']);
                if (is_file($lama)) { @unlink($lama); }
            }
            $st = mysqli_prepare($koneksi, "UPDATE orders SET payment_proof = ?, payment_status = 'menunggu_verifikasi' WHERE id = ?");
            mysqli_stmt_bind_param($st, "si", $nama, $oid);
            mysqli_stmt_execute($st);
            mysqli_stmt_close($st);
            catat_tracking($koneksi, $oid, 'pending', 'Bukti pembayaran diunggah, menunggu verifikasi admin');
            $flash('ok', 'Bukti pembayaran terkirim. Admin akan memverifikasinya segera.');
        }
    }
}
elseif ($aksi === 'beli_lagi') {
    $items = mysqli_fetch_all(mysqli_query($koneksi, "
        SELECT oi.product_id, oi.quantity, oi.variant_id, p.stock, pv.stok AS vstok
        FROM order_items oi
        JOIN products p ON p.id = oi.product_id
        LEFT JOIN product_variants pv ON pv.id = oi.variant_id AND oi.variant_id > 0
        WHERE oi.order_id = $oid
    "), MYSQLI_ASSOC);
    $masuk = 0; $lewat = 0;
    foreach ($items as $it) {
        $stok = (int) $it['variant_id'] > 0 ? (int) $it['vstok'] : (int) $it['stock'];
        if ($stok <= 0) { $lewat++; continue; }
        cart_add_item($koneksi, $uid, $it['product_id'], min((int) $it['quantity'], $stok), (int) $it['variant_id']);
        $masuk++;
    }
    $_SESSION['pesan_sukses'] = $masuk . ' produk dimasukkan ke keranjang' . ($lewat ? " ($lewat produk stoknya habis)" : '') . '.';
    header("Location: cart.php");
    exit();
}

header("Location: " . $balik);
exit();
