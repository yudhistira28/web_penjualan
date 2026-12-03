<?php
/**
 * customer/retur_aksi.php - tindakan pelanggan pada pengembalian barang:
 *   ajukan   : ajukan retur dari pesanan selesai (foto bukti wajib)
 *   metode   : setelah disetujui - pilih antar sendiri ke ekspedisi terdekat / dijemput kurir (bisa diubah sampai paket dipindai ekspedisi)
 *   rekening : ubah rekening / e-wallet tujuan pengembalian dana
 *   batal    : batalkan pengembalian (sebelum barang dikirim)
 */
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';
require_once '../includes/helpers.php';
require_once '../includes/order_helper.php';
require_once '../includes/produk_ext.php';
require_once '../includes/retur_helper.php';
require_once '../includes/akun_helper.php';

if (!isset($_SESSION['user_id'])) { header("Location: ../auth/login.php"); exit(); }
ensure_schema($koneksi);
ensure_returns_table($koneksi);
ensure_akun_tables($koneksi);
retur_sinkron($koneksi, true);

$uid  = (int) $_SESSION['user_id'];
$oid  = (int) ($_POST['id'] ?? 0);
$back = "retur.php?id=$oid";
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok($_POST['csrf'] ?? '')) { header("Location: pesanan.php"); exit(); }

$o = pesanan_ambil($koneksi, $oid);
if (!$o || (int) $o['user_id'] !== $uid) { header("Location: pesanan.php"); exit(); }

$flash = function ($t, $m) use ($back) { $_SESSION['retur_flash'] = [$t, $m]; header("Location: $back"); exit(); };
$aksi  = (string) ($_POST['aksi'] ?? 'ajukan');
$r     = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT * FROM order_returns WHERE order_id = $oid LIMIT 1"));

/* simpan rekening baru ke "Bank & Kartu" (hanya rekening bank, maks. 10 data) */
$simpanRek = function ($rek) use ($koneksi, $uid) {
    if (empty($_POST['rek_simpan']) || ($_POST['rek_pilih'] ?? '') !== 'baru' || !in_array($rek[0], retur_bank_list(), true)) { return; }
    $nomor = mysqli_real_escape_string($koneksi, $rek[1]);
    $bank  = mysqli_real_escape_string($koneksi, $rek[0]);
    $dupe  = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT id FROM user_banks WHERE user_id = $uid AND nomor = '$nomor' AND nama_bank = '$bank'"));
    $jml   = (int) (mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) AS n FROM user_banks WHERE user_id = $uid"))['n'] ?? 0);
    if ($dupe || $jml >= 10) { return; }
    $st = mysqli_prepare($koneksi, "INSERT INTO user_banks (user_id, jenis, nama_bank, atas_nama, nomor) VALUES (?, 'bank', ?, ?, ?)");
    mysqli_stmt_bind_param($st, 'isss', $uid, $rek[0], $rek[2], $rek[1]);
    mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
};

/* ================= AJUKAN ================= */
if ($aksi === 'ajukan') {
    if ($r)               { $flash('err', 'Retur untuk pesanan ini sudah pernah diajukan.'); }
    if (!retur_boleh($o)) { $flash('err', 'Retur hanya bisa diajukan untuk pesanan selesai, maksimal ' . RETUR_HARI . ' hari setelah diterima.'); }

    $alasan = (string) ($_POST['alasan'] ?? '');
    if (!in_array($alasan, retur_alasan_list(), true)) { $flash('err', 'Pilih alasan retur.'); }
    $detail = mb_substr(trim((string) ($_POST['detail'] ?? '')), 0, 1000);

    $pesanFoto = '';
    $foto = simpan_banyak_gambar('foto_retur', 'retur', 3, 2 * 1048576, $pesanFoto);
    if ($pesanFoto !== '') { foreach ($foto as $f) { @unlink(dirname(__DIR__) . '/uploads/retur/' . basename($f)); } $flash('err', $pesanFoto); }
    if (!$foto) { $flash('err', 'Sertakan minimal 1 foto barang sebagai bukti.'); }

    $fotoStr = implode(',', $foto);
    $nominal = (float) $o['total'];
    $st = mysqli_prepare($koneksi, "INSERT INTO order_returns (order_id, user_id, reason, detail, photos, refund_amount) VALUES (?, ?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($st, 'iisssd', $oid, $uid, $alasan, $detail, $fotoStr, $nominal);
    mysqli_stmt_execute($st);
    $rid = (int) mysqli_stmt_insert_id($st);
    mysqli_stmt_close($st);
    retur_log($koneksi, $rid, 'pelanggan', 'menunggu', 'Pengajuan pengembalian dikirim',
        'Alasan: ' . $alasan . ($detail !== '' ? ' - ' . $detail : '') . '. Menunggu pemeriksaan toko.', (string) ($o['customer_name'] ?? ''));
    $flash('ok', 'Pengajuan pengembalian terkirim. Toko akan memeriksa foto buktimu dan memberi kabar di halaman ini.');
}

/* ===== tindakan lain butuh pengajuan yang sudah ada ===== */
if (!$r) { $flash('err', 'Pengajuan pengembalian tidak ditemukan.'); }
$rid = (int) $r['id'];

/* ================= BATAL ================= */
if ($aksi === 'batal') {
    if (!in_array($r['status'], ['menunggu', 'disetujui'], true)) {
        $flash('err', 'Pengembalian tidak bisa dibatalkan lagi karena sudah ' . ($r['status'] === 'dikirim' ? 'dipindai ekspedisi dan dalam perjalanan ke toko. Hubungi toko lewat Chat bila ingin membatalkan.' : 'diproses.'));
    }
    $cat = mb_substr(trim((string) ($_POST['alasan_batal'] ?? '')), 0, 300);
    mysqli_query($koneksi, "UPDATE order_returns SET status = 'dibatalkan', cancelled_by = 'pelanggan', closed_at = NOW(), updated_at = NOW()
                            WHERE id = $rid AND status IN ('menunggu', 'disetujui')");
    if (mysqli_affected_rows($koneksi) > 0) {
        retur_log($koneksi, $rid, 'pelanggan', 'dibatalkan', 'Pengembalian dibatalkan pelanggan', $cat !== '' ? $cat : 'Dibatalkan oleh pelanggan.', (string) ($o['customer_name'] ?? ''));
    }
    $flash('ok', 'Pengembalian dibatalkan.');
}

/* ================= REKENING ================= */
if ($aksi === 'rekening') {
    if (!in_array($r['status'], ['disetujui', 'dikirim', 'diterima'], true)) { $flash('err', 'Rekening tidak bisa diubah pada status ini.'); }
    $err = '';
    $rek = retur_baca_rekening($koneksi, $uid, $_POST, $err);
    if (!$rek) { $flash('err', $err); }
    $simpanRek($rek);
    $st = mysqli_prepare($koneksi, "UPDATE order_returns SET refund_bank = ?, refund_rek = ?, refund_nama = ?, updated_at = NOW() WHERE id = ? AND status IN ('disetujui', 'dikirim', 'diterima')");
    mysqli_stmt_bind_param($st, 'sssi', $rek[0], $rek[1], $rek[2], $rid);
    mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
    retur_log($koneksi, $rid, 'pelanggan', $r['status'], 'Tujuan pengembalian dana diperbarui', $rek[0] . ' ' . retur_masker($rek[1]) . ' a.n. ' . $rek[2], (string) ($o['customer_name'] ?? ''));
    $flash('ok', 'Rekening tujuan pengembalian dana disimpan.');
}

/* ================= CARA PENGIRIMAN (antar sendiri / dijemput kurir) ================= */
if ($aksi === 'metode') {
    if ($r['status'] !== 'disetujui') { $flash('err', 'Cara pengiriman hanya bisa dipilih atau diubah sebelum paket dipindai di ekspedisi.'); }
    if (!empty($r['kirim_deadline']) && strtotime((string) $r['kirim_deadline']) < time()) { $flash('err', 'Batas pengiriman sudah terlewat.'); }

    $metode = (string) ($_POST['metode'] ?? '');
    if (!isset(retur_metode_list()[$metode])) { $flash('err', 'Pilih cara pengiriman: antar sendiri atau dijemput kurir.'); }
    $kurir = (string) ($_POST['kurir'] ?? '');
    if (!in_array($kurir, retur_kurir_list(), true)) { $flash('err', 'Pilih ekspedisi yang kamu pakai.'); }

    $drop = ''; $addr = ''; $tgl = ''; $cat = '';
    if ($metode === 'antar') {
        $drop = mb_substr(trim((string) ($_POST['drop'] ?? '')), 0, 255);
        if (mb_strlen($drop) < 5) { $flash('err', 'Tulis lokasi ekspedisi terdekat tempat kamu akan menyerahkan paket (nama cabang / alamat singkat).'); }
        $ringkas = $kurir . ' - ' . $drop;
    } else {
        $addr = mb_substr(trim((string) ($_POST['alamat'] ?? '')), 0, 500);
        if (mb_strlen($addr) < 10) { $flash('err', 'Tulis alamat penjemputan paket dengan lengkap.'); }
        $tgl = (string) ($_POST['tanggal'] ?? '');
        $ts  = strtotime($tgl);
        $batasTs = !empty($r['kirim_deadline']) ? strtotime(date('Y-m-d', strtotime((string) $r['kirim_deadline']))) : 0;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl) || !$ts || $ts < strtotime(date('Y-m-d')) || ($batasTs && $ts > $batasTs)) {
            $flash('err', 'Pilih tanggal penjemputan antara hari ini sampai batas kirim.');
        }
        $cat = mb_substr(trim((string) ($_POST['catatan'] ?? '')), 0, 255);
        $ringkas = $kurir . ' - dijemput ' . retur_tgl($tgl) . ' di ' . $addr;
    }

    $st = mysqli_prepare($koneksi, "UPDATE order_returns SET ship_method = ?, ship_courier = ?, ship_drop = NULLIF(?, ''), pickup_addr = NULLIF(?, ''),
            pickup_date = NULLIF(?, ''), pickup_note = NULLIF(?, ''), method_at = NOW(), updated_at = NOW() WHERE id = ? AND status = 'disetujui'");
    mysqli_stmt_bind_param($st, 'ssssssi', $metode, $kurir, $drop, $addr, $tgl, $cat, $rid);
    mysqli_stmt_execute($st);
    $ok = mysqli_stmt_affected_rows($st) >= 0 && !mysqli_stmt_errno($st);
    mysqli_stmt_close($st);
    if (!$ok) { $flash('err', 'Gagal menyimpan, muat ulang halaman lalu coba lagi.'); }

    $ubah = !empty($r['ship_method']);
    retur_log($koneksi, $rid, 'pelanggan', 'disetujui', $ubah ? 'Cara pengiriman diperbarui' : 'Cara pengiriman dipilih',
        ($metode === 'antar' ? 'Antar sendiri. ' : 'Dijemput kurir. ') . $ringkas . '. Cetak invoice berbarcode dan tempelkan di paket.', (string) ($o['customer_name'] ?? ''));
    retur_track_add($koneksi, $rid, 'metode', $metode === 'antar' ? $drop : 'Penjemputan ' . retur_tgl($tgl), $kurir, (string) ($o['customer_name'] ?? ''));
    $flash('ok', $metode === 'antar'
        ? 'Tersimpan. Cetak invoice berbarcode, tempelkan di paket, lalu serahkan ke ' . $kurir . ' - petugas akan memindai barcodenya.'
        : 'Tersimpan. Siapkan paket dengan invoice berbarcode di luarnya; kurir akan menjemput dan memindai barcodenya.');
}

$flash('err', 'Tindakan tidak dikenal.');
