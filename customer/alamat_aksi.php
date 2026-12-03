<?php
/**
 * customer/alamat_aksi.php
 * Buku alamat: simpan (tambah/ubah), hapus, jadikan utama. POST + CSRF, lalu redirect ke profil tab alamat.
 */
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';
require_once '../includes/helpers.php';
require_once '../includes/order_helper.php';

if (!isset($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok($_POST['csrf'] ?? '')) {
    header("Location: alamat.php");
    exit();
}
ensure_schema($koneksi);
$uid  = (int) $_SESSION['user_id'];
$aksi = $_POST['aksi'] ?? '';
$id   = (int) ($_POST['id'] ?? 0);
$_SESSION['flash_a'] = null;

if ($aksi === 'simpan') {
    $label = mb_substr(trim($_POST['label'] ?? ''), 0, 40);
    $nama  = mb_substr(trim($_POST['nama'] ?? ''), 0, 150);
    $telp  = trim($_POST['telepon'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');
    $digit = preg_replace('/\D+/', '', $telp);
    if ($nama === '' || $alamat === '' || strlen($digit) < 8 || strlen($digit) > 15) {
        $_SESSION['flash_a'] = ['err', 'Nama, nomor HP (8-15 angka), dan alamat wajib diisi dengan benar.'];
    } else {
        $jml = (int) mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) AS n FROM user_addresses WHERE user_id = $uid"))['n'];
        if ($id > 0) {
            $st = mysqli_prepare($koneksi, "UPDATE user_addresses SET label = ?, nama = ?, telepon = ?, alamat = ? WHERE id = ? AND user_id = ?");
            mysqli_stmt_bind_param($st, "ssssii", $label, $nama, $telp, $alamat, $id, $uid);
        } else {
            $def = $jml === 0 ? 1 : 0;
            $st = mysqli_prepare($koneksi, "INSERT INTO user_addresses (user_id, label, nama, telepon, alamat, is_default) VALUES (?, ?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($st, "issssi", $uid, $label, $nama, $telp, $alamat, $def);
        }
        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
        $_SESSION['flash_a'] = ['ok', $id > 0 ? 'Alamat diperbarui.' : 'Alamat ditambahkan.'];
    }
}
elseif ($aksi === 'hapus') {
    mysqli_query($koneksi, "DELETE FROM user_addresses WHERE id = $id AND user_id = $uid");
    // pastikan selalu ada alamat utama
    $punya = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT id FROM user_addresses WHERE user_id = $uid AND is_default = 1 LIMIT 1"));
    if (!$punya) {
        mysqli_query($koneksi, "UPDATE user_addresses SET is_default = 1 WHERE user_id = $uid ORDER BY id DESC LIMIT 1");
    }
    $_SESSION['flash_a'] = ['ok', 'Alamat dihapus.'];
}
elseif ($aksi === 'utama') {
    $ada = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT id FROM user_addresses WHERE id = $id AND user_id = $uid"));
    if ($ada) {
        mysqli_query($koneksi, "UPDATE user_addresses SET is_default = 0 WHERE user_id = $uid");
        mysqli_query($koneksi, "UPDATE user_addresses SET is_default = 1 WHERE id = $id AND user_id = $uid");
        $_SESSION['flash_a'] = ['ok', 'Alamat utama diubah.'];
    }
}
header("Location: alamat.php");
exit();
