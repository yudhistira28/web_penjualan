<?php
/**
 * admin/retur.php - kelola pengembalian barang (retur).
 *
 * Alur admin:
 *   menunggu  -> Setujui (tetapkan nominal dana + batas kirim) / Tolak (wajib beri alasan)
 *   disetujui -> menunggu pelanggan mengirim; bisa Dibatalkan admin; bila barang sudah sampai -> "Barang diterima toko"
 *   dikirim   -> barcode sudah dipindai di ekspedisi (lihat retur_scan.php); paket dilacak; scan "tiba di toko" atau tombol "Barang diterima toko" (opsional kembalikan stok) atau Batalkan
 *   diterima  -> transfer dana ke rekening pelanggan, lalu "Dana sudah dikembalikan" (isi no. referensi) -> selesai
 * Retur yang melewati batas kirim ditutup otomatis (kedaluwarsa) oleh retur_sinkron().
 */
require_once __DIR__ . '/components/boot.php';
require_once __DIR__ . '/../includes/retur_helper.php';
ensure_returns_table($koneksi);
retur_sinkron($koneksi, true);

$tab = (string) ($_GET['tab'] ?? 'perlu');
$q   = trim((string) ($_GET['q'] ?? ''));

/* ===================== TINDAKAN (POST) ===================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['rid'])) {
    $kembali = 'retur.php?tab=' . urlencode((string) ($_POST['tab'] ?? 'perlu')) . ($q !== '' ? '&q=' . urlencode($q) : '');
    $balik = function ($tipe, $pesan) use ($kembali) { flash_set($tipe, $pesan); header('Location: ' . $kembali); exit(); };
    if (!csrf_ok($_POST['csrf'] ?? '')) { $balik('err', 'Sesi tidak valid, muat ulang halaman lalu coba lagi.'); }

    $rid  = (int) $_POST['rid'];
    $aksi = (string) ($_POST['aksi'] ?? '');
    $r = mysqli_fetch_assoc(mysqli_query($koneksi, "
        SELECT t.*, o.total AS order_total FROM order_returns t LEFT JOIN orders o ON o.id = t.order_id WHERE t.id = $rid LIMIT 1"));
    if (!$r) { $balik('err', 'Data retur tidak ditemukan.'); }
    $note = mb_substr(trim((string) ($_POST['catatan'] ?? '')), 0, 1000);
    $no   = retur_nomor($r);
    $total = (float) $r['order_total'];

    if ($aksi === 'setujui') {
        if ($r['status'] !== 'menunggu') { $balik('err', 'Pengajuan ini sudah diproses.'); }
        $nominal = (float) preg_replace('/\D+/', '', (string) ($_POST['nominal'] ?? ''));
        if ($nominal <= 0) { $nominal = $total; }
        if ($nominal > $total) { $balik('err', 'Nominal dana tidak boleh melebihi total pesanan (Rp' . rp($total) . ').'); }
        $hari = (int) ($_POST['hari_kirim'] ?? RETUR_KIRIM_HARI);
        if ($hari < 1 || $hari > 14) { $hari = RETUR_KIRIM_HARI; }
        $dl = date('Y-m-d 23:59:59', strtotime("+$hari days"));
        $st = mysqli_prepare($koneksi, "UPDATE order_returns SET status = 'disetujui', approved_at = NOW(), kirim_deadline = ?, refund_amount = ?,
                admin_note = NULLIF(?, ''), updated_at = NOW() WHERE id = ? AND status = 'menunggu'");
        mysqli_stmt_bind_param($st, 'sdsi', $dl, $nominal, $note, $rid);
        mysqli_stmt_execute($st);
        $ok = mysqli_stmt_affected_rows($st) > 0;
        mysqli_stmt_close($st);
        if (!$ok) { $balik('err', 'Pengajuan ini sudah diproses.'); }
        retur_log($koneksi, $rid, 'admin', 'disetujui', 'Pengembalian disetujui',
            'Kirim barang ke alamat toko sebelum ' . retur_tgl($dl, true) . '. Dana Rp' . rp($nominal) . ' dikembalikan setelah barang diterima dan diperiksa.' . ($note !== '' ? "\nCatatan toko: " . $note : ''));
        $balik('ok', "Retur $no disetujui. Pelanggan diminta mengirim barang sebelum " . retur_tgl($dl, true) . '.');
    }

    if ($aksi === 'tolak') {
        if ($r['status'] !== 'menunggu') { $balik('err', 'Pengajuan ini sudah diproses.'); }
        if (mb_strlen($note) < 5) { $balik('err', 'Tulis alasan penolakan (minimal 5 karakter) agar pelanggan paham.'); }
        $st = mysqli_prepare($koneksi, "UPDATE order_returns SET status = 'ditolak', cancelled_by = 'admin', closed_at = NOW(), admin_note = ?, updated_at = NOW() WHERE id = ? AND status = 'menunggu'");
        mysqli_stmt_bind_param($st, 'si', $note, $rid);
        mysqli_stmt_execute($st);
        $ok = mysqli_stmt_affected_rows($st) > 0;
        mysqli_stmt_close($st);
        if (!$ok) { $balik('err', 'Pengajuan ini sudah diproses.'); }
        retur_log($koneksi, $rid, 'admin', 'ditolak', 'Pengajuan ditolak', $note);
        $balik('ok', "Retur $no ditolak.");
    }

    if ($aksi === 'batalkan') {
        if (!in_array($r['status'], ['disetujui', 'dikirim'], true)) { $balik('err', 'Retur hanya bisa dibatalkan sebelum barang diterima toko.'); }
        if (mb_strlen($note) < 5) { $balik('err', 'Tulis alasan pembatalan (minimal 5 karakter).'); }
        $st = mysqli_prepare($koneksi, "UPDATE order_returns SET status = 'dibatalkan', cancelled_by = 'admin', closed_at = NOW(), admin_note = ?, updated_at = NOW()
                WHERE id = ? AND status IN ('disetujui', 'dikirim')");
        mysqli_stmt_bind_param($st, 'si', $note, $rid);
        mysqli_stmt_execute($st);
        $ok = mysqli_stmt_affected_rows($st) > 0;
        mysqli_stmt_close($st);
        if (!$ok) { $balik('err', 'Status retur sudah berubah, muat ulang halaman.'); }
        retur_log($koneksi, $rid, 'admin', 'dibatalkan', 'Persetujuan dibatalkan toko',
            $note . ($r['status'] === 'dikirim' ? "\nJika paket sudah terlanjur dikirim, hubungi toko lewat Chat." : ''));
        $balik('ok', "Retur $no dibatalkan.");
    }

    if ($aksi === 'terima') {
        if (!in_array($r['status'], ['disetujui', 'dikirim'], true)) { $balik('err', 'Retur ini tidak sedang menunggu kedatangan barang.'); }
        $restock = !empty($_POST['restock']) ? 1 : 0;
        $st = mysqli_prepare($koneksi, "UPDATE order_returns SET status = 'diterima', received_at = NOW(), restocked = ?, admin_note = COALESCE(NULLIF(?, ''), admin_note), updated_at = NOW()
                WHERE id = ? AND status IN ('disetujui', 'dikirim')");
        mysqli_stmt_bind_param($st, 'isi', $restock, $note, $rid);
        mysqli_stmt_execute($st);
        $ok = mysqli_stmt_affected_rows($st) > 0;
        mysqli_stmt_close($st);
        if (!$ok) { $balik('err', 'Status retur sudah berubah, muat ulang halaman.'); }
        if ($restock) {
            $rsI = mysqli_query($koneksi, "SELECT product_id, variant_id, quantity FROM order_items WHERE order_id = " . (int) $r['order_id']);
            while ($rsI && ($it = mysqli_fetch_assoc($rsI))) {
                if ((int) $it['quantity'] > 0 && (int) $it['product_id'] > 0) {
                    stok_ubah($koneksi, (int) $it['product_id'], (int) $it['variant_id'], (int) $it['quantity'], 'retur', 'retur', $rid, "Retur $no: barang kembali ke stok");
                }
            }
        }
        $nom = retur_nominal($r, $total);
        retur_log($koneksi, $rid, 'admin', 'diterima', 'Barang diterima toko',
            'Barang sudah sampai di toko dan diperiksa. Dana Rp' . rp($nom) . ' akan dikembalikan ke ' . (trim((string) $r['refund_bank']) !== '' ? retur_rekening_label($r) : 'rekening yang kamu isi')
            . ' (maksimal ' . RETUR_DANA_HARI . ' hari kerja).' . ($note !== '' ? "\nCatatan toko: " . $note : ''));
        $balik('ok', "Barang retur $no ditandai sudah diterima." . ($restock ? ' Stok barang dikembalikan.' : '') . ' Lanjutkan dengan mengembalikan dana.');
    }

    if ($aksi === 'refund') {
        if ($r['status'] !== 'diterima') { $balik('err', 'Dana hanya bisa dikembalikan setelah barang diterima toko.'); }
        if (trim((string) $r['refund_bank']) === '') { $balik('err', 'Pelanggan belum mengisi rekening / e-wallet tujuan. Minta lewat Chat.'); }
        $ref = mb_substr(trim((string) ($_POST['refund_ref'] ?? '')), 0, 100);
        if (mb_strlen($ref) < 3) { $balik('err', 'Isi nomor referensi / keterangan transfer sebagai bukti.'); }
        $st = mysqli_prepare($koneksi, "UPDATE order_returns SET status = 'selesai', refunded_at = NOW(), refund_ref = ?, closed_at = NOW(),
                admin_note = COALESCE(NULLIF(?, ''), admin_note), updated_at = NOW() WHERE id = ? AND status = 'diterima'");
        mysqli_stmt_bind_param($st, 'ssi', $ref, $note, $rid);
        mysqli_stmt_execute($st);
        $ok = mysqli_stmt_affected_rows($st) > 0;
        mysqli_stmt_close($st);
        if (!$ok) { $balik('err', 'Status retur sudah berubah, muat ulang halaman.'); }
        $nom = retur_nominal($r, $total);
        retur_log($koneksi, $rid, 'admin', 'selesai', 'Dana dikembalikan',
            'Rp' . rp($nom) . ' dikirim ke ' . retur_rekening_label($r) . '. No. referensi: ' . $ref . '.' . ($note !== '' ? "\nCatatan toko: " . $note : ''));
        $balik('ok', "Retur $no selesai. Dana Rp" . rp($nom) . ' tercatat dikembalikan.');
    }

    $balik('err', 'Tindakan tidak dikenal.');
}

/* ===================== DATA ===================== */
$hitung = [];
$rsH = mysqli_query($koneksi, "SELECT status, COUNT(*) AS n FROM order_returns GROUP BY status");
while ($rsH && ($h = mysqli_fetch_assoc($rsH))) { $hitung[$h['status']] = (int) $h['n']; }
$sum = function (array $k) use ($hitung) { $n = 0; foreach ($k as $x) { $n += $hitung[$x] ?? 0; } return $n; };

$tabs = [
    'perlu'     => ['Perlu tindakan', ['menunggu', 'dikirim', 'diterima'], "t.status IN ('menunggu', 'dikirim', 'diterima')"],
    'menunggu'  => ['Menunggu persetujuan', ['menunggu'], "t.status = 'menunggu'"],
    'disetujui' => ['Menunggu dikirim', ['disetujui'], "t.status = 'disetujui'"],
    'dikirim'   => ['Dalam pengiriman', ['dikirim'], "t.status = 'dikirim'"],
    'diterima'  => ['Dana diproses', ['diterima'], "t.status = 'diterima'"],
    'selesai'   => ['Selesai', ['selesai'], "t.status = 'selesai'"],
    'tutup'     => ['Ditutup', ['ditolak', 'dibatalkan', 'kedaluwarsa'], "t.status IN ('ditolak', 'dibatalkan', 'kedaluwarsa')"],
    'semua'     => ['Semua', array_keys($hitung), '1 = 1'],
];
if (!isset($tabs[$tab])) { $tab = 'perlu'; }

$where = $tabs[$tab][2];
if ($q !== '') {
    $e = mysqli_real_escape_string($koneksi, $q);
    $idQ = (int) ltrim(preg_replace('/\D+/', '', $q), '0');
    $where .= " AND (t.order_id = $idQ OR t.id = $idQ OR o.customer_name LIKE '%$e%' OR t.ship_courier LIKE '%$e%' OR t.ship_drop LIKE '%$e%' OR u.username LIKE '%$e%')";
}
$daftar = mysqli_fetch_all(mysqli_query($koneksi, "
    SELECT t.*, o.total AS order_total, o.customer_name, o.phone, o.payment_method, u.nama_lengkap, u.name, u.username
    FROM order_returns t
    LEFT JOIN orders o ON o.id = t.order_id
    LEFT JOIN users u ON u.id = t.user_id
    WHERE $where
    ORDER BY FIELD(t.status, 'menunggu', 'dikirim', 'diterima', 'disetujui', 'selesai', 'ditolak', 'dibatalkan', 'kedaluwarsa'), t.id DESC
    LIMIT 150
"), MYSQLI_ASSOC);

$danaProses = 0.0; $danaSelesai = 0.0;
$rsD = mysqli_query($koneksi, "SELECT t.status, COALESCE(NULLIF(t.refund_amount, 0), o.total) AS nom FROM order_returns t LEFT JOIN orders o ON o.id = t.order_id WHERE t.status IN ('diterima', 'selesai')");
while ($rsD && ($d = mysqli_fetch_assoc($rsD))) { if ($d['status'] === 'diterima') { $danaProses += (float) $d['nom']; } else { $danaSelesai += (float) $d['nom']; } }

$page_title = 'Retur Barang';
include 'components/layout_top.php';
?>
<style>
.rt-kpi{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:16px}
.rt-kpi>div{padding:14px 16px;border-radius:10px;background:#fff;border:1px solid #eceef2}
.rt-kpi small{display:block;color:#6b7280;font-size:12px}
.rt-kpi b{font-size:20px}
.rt-tabs{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px}
.rt-tabs a{display:inline-flex;align-items:center;gap:7px;height:36px;padding:0 14px;border:1.5px solid #e5e7eb;border-radius:50px;background:#fff;color:#374151;font-size:13px;font-weight:500}
.rt-tabs a.on{border-color:var(--primary);background:var(--primary);color:#fff}
.rt-tabs a span{min-width:20px;height:20px;padding:0 6px;border-radius:10px;background:#eef0f4;color:#374151;font-size:11.5px;line-height:20px;text-align:center}
.rt-tabs a.on span{background:rgba(255,255,255,.25);color:#fff}
.rt-tabs a.alert span{background:var(--primary);color:#fff}
.rt-cari{display:flex;gap:8px;margin-bottom:14px}
.rt-card{margin-bottom:14px;border:1px solid #eceef2;border-radius:10px;background:#fff;overflow:hidden}
.rt-hd{display:flex;flex-wrap:wrap;align-items:center;gap:8px 18px;padding:12px 18px;background:#f8f9fb;border-bottom:1px solid #eceef2}
.rt-hd .no{font:700 14px Consolas,monospace;letter-spacing:.5px}
.rt-hd .mut{color:#6b7280;font-size:12.5px}
.rt-hd .sp{flex:1}
.rt-bd{display:grid;grid-template-columns:1.05fr 1.15fr 1.25fr;gap:0}
.rt-bd>div{padding:16px 18px;border-right:1px solid #f0f1f4;min-width:0}
.rt-bd>div:last-child{border-right:0}
.rt-bd h4{margin:0 0 8px;font-size:11.5px;letter-spacing:.8px;text-transform:uppercase;color:#6b7280}
.rt-bd p{margin:0 0 7px;font-size:13.5px}
.rt-bd small{color:#6b7280}
.rt-ph{display:flex;gap:6px;flex-wrap:wrap;margin-top:8px}
.rt-ph img{width:56px;height:56px;object-fit:cover;border-radius:6px}
.rt-mono{font-family:Consolas,monospace}
.rt-box{margin:0 0 10px;padding:10px 12px;border-radius:8px;background:#f8f9fb;font-size:13px}
.rt-box.w{background:#fff7e6}.rt-box.g{background:#ecfdf3}.rt-box.r{background:#fff1f0}
.rt-form{margin:0 0 10px}
.rt-form label{display:block;margin:0 0 4px;font-size:12px;font-weight:600;color:#374151}
.rt-form .row2{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:8px}
.rt-form .input,.rt-form .select{height:38px}
.rt-form .textarea{min-height:54px}
.rt-acts{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}
.rt-ck{display:flex;align-items:center;gap:7px;margin:6px 0;font-size:12.5px}
.rt-fold>summary{cursor:pointer;color:#b42318;font-size:13px;list-style:none}
.rt-fold>summary::-webkit-details-marker{display:none}
.rt-fold[open]>summary{margin-bottom:8px}
.rt-log{margin:0;padding:12px 18px 14px;border-top:1px solid #eceef2;background:#fcfcfd}
.rt-log summary{cursor:pointer;font-size:13px;font-weight:600;color:#374151}
.rt-log ol{margin:10px 0 0;padding:0;list-style:none}
.rt-log li{display:flex;gap:10px;padding:6px 0;border-bottom:1px dashed #eceef2;font-size:13px}
.rt-log li:last-child{border-bottom:0}
.rt-log time{flex:none;width:150px;color:#6b7280;font-size:12px}
.rt-log .oleh{display:inline-block;margin-left:6px;padding:1px 8px;border-radius:50px;background:#eef0f4;font-size:11px;color:#4b5563}
@media(max-width:1100px){.rt-bd{grid-template-columns:1fr}.rt-bd>div{border-right:0;border-bottom:1px solid #f0f1f4}.rt-kpi{grid-template-columns:1fr 1fr}}
</style>

<div class="ad-head">
  <div><h1>Retur barang</h1>
    <p style="margin:6px 0 0"><a class="btn btn-sm" href="retur_scan.php"><i class="fa-solid fa-barcode"></i> Pindai barcode paket retur</a></p>
    <p>Pengajuan pengembalian dari pelanggan (maks. <?= RETUR_HARI ?> hari setelah pesanan diterima). Alur: setujui &rarr; pelanggan kirim barang ke toko &rarr; barang diterima &rarr; dana dikembalikan. Batas kirim default <?= RETUR_KIRIM_HARI ?> hari setelah disetujui.</p></div>
</div>

<div class="rt-kpi">
  <div><small>Menunggu persetujuan</small><b><?= (int) ($hitung['menunggu'] ?? 0) ?></b></div>
  <div><small>Barang dalam perjalanan / menunggu dikirim</small><b><?= (int) ($hitung['dikirim'] ?? 0) ?> / <?= (int) ($hitung['disetujui'] ?? 0) ?></b></div>
  <div><small>Dana perlu dikembalikan</small><b>Rp<?= rp($danaProses) ?></b><small><?= (int) ($hitung['diterima'] ?? 0) ?> retur</small></div>
  <div><small>Dana sudah dikembalikan</small><b>Rp<?= rp($danaSelesai) ?></b><small><?= (int) ($hitung['selesai'] ?? 0) ?> retur</small></div>
</div>

<div class="rt-tabs">
  <?php foreach ($tabs as $k => $t): $n = $sum($t[1]); ?>
    <a href="retur.php?tab=<?= h($k) ?><?= $q !== '' ? '&q=' . urlencode($q) : '' ?>" class="<?= $tab === $k ? 'on' : '' ?><?= $k === 'perlu' && $n > 0 && $tab !== 'perlu' ? ' alert' : '' ?>"><?= h($t[0]) ?> <span><?= $n ?></span></a>
  <?php endforeach; ?>
</div>
<form method="GET" class="rt-cari">
  <input type="hidden" name="tab" value="<?= h($tab) ?>">
  <input class="input" name="q" value="<?= h($q) ?>" placeholder="Cari no. pesanan, nama pelanggan, atau ekspedisi..." style="max-width:380px">
  <button class="btn btn-sm"><i class="fa-solid fa-magnifying-glass"></i> Cari</button>
  <?php if ($q !== ''): ?><a class="btn btn-sm" href="retur.php?tab=<?= h($tab) ?>">Reset</a><?php endif; ?>
</form>

<?php foreach ($daftar as $d):
    $nm  = $d['nama_lengkap'] ?: ($d['name'] ?: ($d['customer_name'] ?: $d['username']));
    [$sl, $sc] = retur_status_label($d['status']);
    $S   = $d['status'];
    $nom = retur_nominal($d, $d['order_total']);
    $dl  = !empty($d['kirim_deadline']) ? strtotime((string) $d['kirim_deadline']) : 0;
    $logs = retur_logs($koneksi, (int) $d['id']);
?>
<div class="rt-card" id="r<?= (int) $d['id'] ?>">
  <div class="rt-hd">
    <span class="no"><?= h(retur_nomor($d)) ?></span>
    <span class="chip <?= $sc ?>"><?= h($sl) ?></span>
    <span class="mut">Pesanan <b><a href="invoice.php?id=<?= (int) $d['order_id'] ?>" style="color:var(--primary)">#<?= (int) $d['order_id'] ?></a></b> &middot; Rp<?= rp($d['order_total']) ?> &middot; <?= h($d['payment_method']) ?></span>
    <span class="sp"></span>
    <span class="mut"><b style="color:#1f2937"><?= h($nm) ?></b> &middot; <?= h($d['phone']) ?> &middot; diajukan <?= h(retur_tgl($d['created_at'], true)) ?></span>
    <?php if (in_array($S, ['disetujui', 'dikirim', 'diterima', 'selesai'], true)): ?><a class="btn btn-sm" href="retur_invoice.php?id=<?= (int) $d['id'] ?>" target="_blank"><i class="fa-solid fa-file-invoice"></i> Invoice</a><?php endif; ?>
  </div>

  <div class="rt-bd">
    <!-- 1. alasan & bukti -->
    <div>
      <h4>Alasan &amp; bukti</h4>
      <p><b><?= h($d['reason']) ?></b></p>
      <?php if (trim((string) $d['detail']) !== ''): ?><p><?= nl2br(h($d['detail'])) ?></p><?php endif; ?>
      <div class="rt-ph"><?php foreach (array_filter(explode(',', (string) $d['photos'])) as $ft): ?><a href="../uploads/retur/<?= h(rawurlencode($ft)) ?>" target="_blank"><img src="../uploads/retur/<?= h(rawurlencode($ft)) ?>" alt="Foto retur"></a><?php endforeach; ?></div>
      <?php if (trim((string) $d['admin_note']) !== ''): ?><div class="rt-box w" style="margin-top:10px"><small>Catatan terakhir toko</small><br><?= nl2br(h($d['admin_note'])) ?></div><?php endif; ?>
    </div>

    <!-- 2. pengiriman & dana -->
    <div>
      <h4>Pengiriman &amp; dana</h4>
      <?php if ($S === 'menunggu'): ?>
        <div class="rt-box w">Menunggu keputusan admin. Setelah disetujui pelanggan punya waktu untuk mengirim barang.</div>
      <?php endif; ?>
      <?php if ($S === 'disetujui'): ?>
        <div class="rt-box w"><b><?= empty($d['ship_method']) ? 'Menunggu pelanggan memilih cara pengiriman.' : 'Menunggu paket dipindai di ekspedisi.' ?></b><br>Batas: <?= h(retur_tgl($dl, true)) ?> &middot; sisa <b class="rt-cd" data-end="<?= $dl ?>">-</b><br><small>Lewat batas, retur ditutup otomatis (kedaluwarsa).</small></div>
      <?php endif; ?>
      <?php if (!empty($d['ship_method'])): $mtl = retur_metode_list()[$d['ship_method']] ?? ''; ?>
        <p><small>Cara pengiriman</small><br><b><?= h($mtl) ?></b> &middot; <?= h($d['ship_courier']) ?>
          <?php if ($d['ship_method'] === 'antar' && !empty($d['ship_drop'])): ?><br><small><?= h($d['ship_drop']) ?></small><?php endif; ?>
          <?php if ($d['ship_method'] === 'jemput'): ?><br><small><?= h($d['pickup_addr']) ?><?= !empty($d['pickup_date']) ? ' &middot; jemput ' . h(retur_tgl($d['pickup_date'])) : '' ?><?= !empty($d['pickup_note']) ? ' &middot; ' . h($d['pickup_note']) : '' ?></small><?php endif; ?></p>
      <?php endif; ?>
      <?php $trk = retur_tracks($koneksi, (int) $d['id']); if ($trk): ?>
        <p><small>Posisi paket</small><br><b><?= h(retur_posisi($d)) ?></b></p>
        <div class="rt-box" style="padding:8px 12px">
          <?php foreach (array_slice($trk, 0, 5) as $t): ?>
            <div style="padding:3px 0"><b><?= h(retur_event_info($t['event'])[0]) ?></b><?= !empty($t['lokasi']) ? ' - ' . h($t['lokasi']) : '' ?><br><small><?= h(retur_tgl($t['created_at'], true)) ?><?= !empty($t['oleh']) ? ' &middot; ' . h($t['oleh']) : '' ?></small></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <?php if (in_array($S, ['disetujui', 'dikirim'], true)): ?><p><a class="btn btn-sm" href="retur_scan.php?kode=<?= h(urlencode(retur_kode($d))) ?>"><i class="fa-solid fa-barcode"></i> Pindai paket ini</a></p><?php endif; ?>
      <?php if (!empty($d['received_at'])): ?><p><small>Barang diterima toko</small><br><?= h(retur_tgl($d['received_at'], true)) ?><?= (int) $d['restocked'] ? ' &middot; stok dikembalikan' : '' ?></p><?php endif; ?>
      <p><small>Nilai pengembalian dana</small><br><b style="font-size:16px">Rp<?= rp($nom) ?></b><?= $nom < (float) $d['order_total'] ? ' <small>(dari total Rp' . rp($d['order_total']) . ')</small>' : '' ?></p>
      <p><small>Rekening / e-wallet tujuan</small><br>
        <?php if (trim((string) $d['refund_bank']) !== ''): ?><b><?= h(retur_rekening_label($d, true)) ?></b>
        <?php elseif (in_array($S, ['disetujui', 'dikirim', 'diterima'], true)): ?><span style="color:#b45309">Belum diisi pelanggan</span>
        <?php else: ?>-<?php endif; ?></p>
      <?php if ($S === 'selesai'): ?><div class="rt-box g"><b>Dana dikembalikan</b> <?= h(retur_tgl($d['refunded_at'], true)) ?><br>Ref: <span class="rt-mono"><?= h($d['refund_ref']) ?></span></div><?php endif; ?>
      <?php if (in_array($S, ['ditolak', 'dibatalkan', 'kedaluwarsa'], true)): ?><div class="rt-box r"><?= h(retur_ringkas($d)) ?><?= !empty($d['closed_at']) ? '<br><small>' . h(retur_tgl($d['closed_at'], true)) . ($d['cancelled_by'] ? ' &middot; oleh ' . h($d['cancelled_by']) : '') . '</small>' : '' ?></div><?php endif; ?>
    </div>

    <!-- 3. tindakan -->
    <div>
      <h4>Tindakan</h4>

      <?php if ($S === 'menunggu'): ?>
        <form method="POST" class="rt-form" onsubmit="return rtCek(this, event)">
          <?= csrf_field() ?><input type="hidden" name="rid" value="<?= (int) $d['id'] ?>"><input type="hidden" name="tab" value="<?= h($tab) ?>">
          <div class="row2">
            <div><label>Dana dikembalikan (Rp)</label><input class="input" type="number" name="nominal" min="1" max="<?= (int) $d['order_total'] ?>" step="1" value="<?= (int) $nom ?>"></div>
            <div><label>Batas pelanggan kirim barang</label>
              <select class="select" name="hari_kirim"><?php foreach ([1, 2, 3, 5, 7, 14] as $hh): ?><option value="<?= $hh ?>"<?= $hh === RETUR_KIRIM_HARI ? ' selected' : '' ?>><?= $hh ?> hari</option><?php endforeach; ?></select></div>
          </div>
          <label>Catatan untuk pelanggan (wajib bila menolak)</label>
          <textarea class="textarea" name="catatan" maxlength="1000" placeholder="Mis. kemas dengan aman / alasan penolakan"></textarea>
          <div class="rt-acts">
            <button class="btn btn-primary btn-sm" name="aksi" value="setujui"><i class="fa-solid fa-check"></i> Setujui</button>
            <button class="btn btn-sm" name="aksi" value="tolak"><i class="fa-solid fa-ban"></i> Tolak</button>
          </div>
        </form>
      <?php endif; ?>

      <?php if (in_array($S, ['disetujui', 'dikirim'], true)): ?>
        <form method="POST" class="rt-form">
          <?= csrf_field() ?><input type="hidden" name="rid" value="<?= (int) $d['id'] ?>"><input type="hidden" name="tab" value="<?= h($tab) ?>">
          <input type="hidden" name="aksi" value="terima">
          <label>Catatan pemeriksaan barang (opsional)</label>
          <textarea class="textarea" name="catatan" maxlength="1000" placeholder="Kondisi barang saat tiba"></textarea>
          <label class="rt-ck"><input type="checkbox" name="restock" value="1"<?= $d['reason'] === 'Barang rusak / cacat' ? '' : ' checked' ?>> Kembalikan barang ke stok jualan</label>
          <div class="rt-acts"><button class="btn btn-primary btn-sm" onclick="return confirm('Konfirmasi barang retur sudah sampai di toko?')"><i class="fa-solid fa-box-open"></i> Barang sudah diterima toko</button></div>
        </form>
        <details class="rt-fold"><summary><i class="fa-solid fa-ban"></i> Batalkan persetujuan</summary>
          <form method="POST" class="rt-form">
            <?= csrf_field() ?><input type="hidden" name="rid" value="<?= (int) $d['id'] ?>"><input type="hidden" name="tab" value="<?= h($tab) ?>">
            <input type="hidden" name="aksi" value="batalkan">
            <label>Alasan pembatalan (tampil ke pelanggan)</label>
            <textarea class="textarea" name="catatan" maxlength="1000" required minlength="5"></textarea>
            <div class="rt-acts"><button class="btn btn-sm" onclick="return confirm('Batalkan retur ini? Pelanggan akan diberi tahu.')">Ya, batalkan retur</button></div>
          </form>
        </details>
      <?php endif; ?>

      <?php if ($S === 'diterima'): ?>
        <?php if (trim((string) $d['refund_bank']) === ''): ?>
          <div class="rt-box w"><b>Rekening tujuan belum diisi pelanggan.</b><br>Minta pelanggan mengisinya di halaman Pengembalian (lewat Chat) sebelum dana ditransfer.</div>
        <?php else: ?>
          <div class="rt-box"><small>Transfer sebesar</small><br><b style="font-size:17px">Rp<?= rp($nom) ?></b><br><small>ke</small> <b><?= h(retur_rekening_label($d, true)) ?></b></div>
          <form method="POST" class="rt-form">
            <?= csrf_field() ?><input type="hidden" name="rid" value="<?= (int) $d['id'] ?>"><input type="hidden" name="tab" value="<?= h($tab) ?>">
            <input type="hidden" name="aksi" value="refund">
            <label>No. referensi / bukti transfer (wajib)</label>
            <input class="input" name="refund_ref" maxlength="100" required placeholder="Mis. nomor referensi transfer">
            <label style="margin-top:8px">Catatan untuk pelanggan (opsional)</label>
            <textarea class="textarea" name="catatan" maxlength="1000"></textarea>
            <div class="rt-acts"><button class="btn btn-primary btn-sm" onclick="return confirm('Pastikan dana sudah ditransfer. Tandai selesai?')"><i class="fa-solid fa-money-bill-transfer"></i> Dana sudah dikembalikan</button></div>
          </form>
        <?php endif; ?>
      <?php endif; ?>

      <?php if (in_array($S, ['selesai', 'ditolak', 'dibatalkan', 'kedaluwarsa'], true)): ?>
        <p style="color:#6b7280;font-size:13px">Proses retur ini sudah ditutup.</p>
      <?php endif; ?>
    </div>
  </div>

  <details class="rt-log"><summary><i class="fa-solid fa-clock-rotate-left"></i> Riwayat (<?= count($logs) ?>)</summary>
    <ol>
      <?php foreach ($logs as $lg): ?>
        <li><time><?= h(retur_tgl($lg['created_at'], true)) ?></time>
          <div><b><?= h($lg['judul']) ?></b><span class="oleh"><?= h($lg['aktor'] === 'pelanggan' ? 'Pelanggan' : ($lg['aktor'] === 'admin' ? ('Admin' . ($lg['oleh'] ? ': ' . $lg['oleh'] : '')) : 'Sistem')) ?></span>
            <?php if (trim((string) $lg['catatan']) !== ''): ?><br><span style="color:#4b5563"><?= nl2br(h($lg['catatan'])) ?></span><?php endif; ?></div></li>
      <?php endforeach; ?>
    </ol>
  </details>
</div>
<?php endforeach; ?>

<?php if (!$daftar): ?>
  <div class="panel"><div class="panel-b" style="padding:46px;text-align:center;color:#6b7280">
    <i class="fa-solid fa-rotate-left" style="font-size:30px;color:#d1d5db"></i><br><br>
    <?= $q !== '' ? 'Tidak ada retur yang cocok dengan pencarian.' : 'Tidak ada retur pada tab ini.' ?>
  </div></div>
<?php endif; ?>

<script>
function rtCek(f, e) {
  var tombol = e.submitter ? e.submitter.value : '';
  if (tombol === 'tolak') {
    var c = f.querySelector('[name=catatan]');
    if (!c.value.trim() || c.value.trim().length < 5) { Swal.fire({icon:'warning', title:'Alasan wajib diisi', text:'Tulis alasan penolakan (minimal 5 karakter) di kolom catatan.'}); c.focus(); return false; }
    return confirm('Tolak pengajuan retur ini?');
  }
  return confirm('Setujui pengembalian ini? Pelanggan akan diminta mengirim barang ke toko.');
}
(function () {
  var cds = document.querySelectorAll('.rt-cd');
  function dua(n) { return (n < 10 ? '0' : '') + n; }
  function tik() {
    for (var i = 0; i < cds.length; i++) {
      var s = Math.floor(parseInt(cds[i].getAttribute('data-end'), 10) - Date.now() / 1000);
      if (s <= 0) { cds[i].textContent = 'waktu habis'; continue; }
      var d = Math.floor(s / 86400), j = Math.floor(s % 86400 / 3600), m = Math.floor(s % 3600 / 60);
      cds[i].textContent = (d > 0 ? d + ' hari ' : '') + dua(j) + ':' + dua(m) + ':' + dua(s % 60);
    }
  }
  if (cds.length) { tik(); setInterval(tik, 1000); }
})();
</script>
<?php flash_swal(); ?>
<?php include 'components/layout_bottom.php'; ?>
