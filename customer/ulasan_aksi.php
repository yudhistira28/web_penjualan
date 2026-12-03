<?php
/**
 * customer/ulasan_aksi.php
 * Pelanggan menilai PRODUK dan KURIR dari halaman detail pesanan.
 * Syarat: pesanan milik sendiri dan berstatus SELESAI (hanya yang sudah membeli yang bisa menilai).
 * Ulasan masuk ke admin berstatus "pending"; baru tampil di detail produk setelah disetujui admin.
 */
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';
require_once '../includes/helpers.php';
require_once '../includes/order_helper.php';
require_once '../includes/produk_ext.php';

if (!isset($_SESSION['user_id'])) { header("Location: ../auth/login.php"); exit(); }
ensure_schema($koneksi);
ensure_produk_ext($koneksi);   // ikut memastikan tabel/kolom ulasan

$uid  = (int) $_SESSION['user_id'];
$oid  = (int) ($_POST['id'] ?? 0);
$back = (($_POST['kembali'] ?? '') === 'pesanan') ? 'pesanan.php?tab=selesai' : "pesanan_detail.php?id=$oid";

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok($_POST['csrf'] ?? '')) { header("Location: pesanan.php"); exit(); }

$o = pesanan_ambil($koneksi, $oid);
if (!$o || (int) $o['user_id'] !== $uid) { header("Location: pesanan.php"); exit(); }

$flash = function ($t, $m) use ($back) { $_SESSION['ulasan_flash'] = [$t, $m]; header("Location: $back"); exit(); };

if ($o['status'] !== 'selesai') { $flash('err', 'Penilaian hanya bisa diberikan setelah pesanan selesai.'); }

$rating   = (int) ($_POST['rating'] ?? 0);
$komentar = mb_substr(trim((string) ($_POST['comment'] ?? '')), 0, 1000);
if ($rating < 1 || $rating > 5) { $flash('err', 'Pilih jumlah bintang 1 sampai 5.'); }

$jenis = $_POST['jenis'] ?? '';

if ($jenis === 'kurir') {
    $kurir = mb_substr((string) ($o['courier'] ?? ''), 0, 60);
    $st = mysqli_prepare($koneksi, "
        INSERT INTO courier_reviews (order_id, user_id, courier, rating, comment, status)
        VALUES (?, ?, ?, ?, ?, 'pending')
        ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment), courier = VALUES(courier), status = 'pending', created_at = NOW()");
    mysqli_stmt_bind_param($st, "iisis", $oid, $uid, $kurir, $rating, $komentar);
    mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
    $flash('ok', 'Terima kasih! Penilaian kurir terkirim ke admin.');
}

if ($jenis === 'produk') {
    $pid = (int) ($_POST['product_id'] ?? 0);
    $cek = mysqli_fetch_row(mysqli_query($koneksi, "SELECT COUNT(*) FROM order_items WHERE order_id = $oid AND product_id = $pid"));
    if ((int) ($cek[0] ?? 0) < 1) { $flash('err', 'Produk ini tidak ada di pesananmu.'); }

    // batas menilai produk: 90 hari sejak pesanan selesai (ulasan lama tetap bisa diubah)
    $sudah = mysqli_fetch_row(mysqli_query($koneksi, "SELECT COUNT(*) FROM product_reviews WHERE product_id = $pid AND user_id = $uid"));
    $batas = strtotime((string) ($o['received_at'] ?: ($o['delivered_at'] ?: $o['created_at']))) + 90 * 86400;
    if ((int) ($sudah[0] ?? 0) < 1 && time() > $batas) { $flash('err', 'Batas waktu penilaian (90 hari) sudah lewat.'); }

    $pesanFoto = '';
    $foto = simpan_banyak_gambar('foto_ulasan', 'ulasan', 3, 2 * 1048576, $pesanFoto);
    if ($pesanFoto !== '') { hapus_foto_ulasan(implode(',', $foto)); $flash('err', $pesanFoto); }

    $lama   = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT photos FROM product_reviews WHERE product_id = $pid AND user_id = $uid"));
    $simpan = $foto ? implode(',', $foto) : ($lama['photos'] ?? null);
    if ($foto && $lama) { hapus_foto_ulasan($lama['photos']); }

    $st = mysqli_prepare($koneksi, "
        INSERT INTO product_reviews (product_id, user_id, rating, comment, photos, order_id, status)
        VALUES (?, ?, ?, ?, ?, ?, 'pending')
        ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment), photos = VALUES(photos), order_id = VALUES(order_id),
                                reply = NULL, replied_at = NULL, created_at = NOW(), status = 'pending'");
    mysqli_stmt_bind_param($st, "iiissi", $pid, $uid, $rating, $komentar, $simpan, $oid);
    mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
    $flash('ok', 'Terima kasih! Ulasan produk terkirim dan akan tampil setelah disetujui admin.');
}

$flash('err', 'Permintaan tidak dikenali.');