<?php
/**
 * includes/retur_invoice_view.php
 * Invoice / surat pengembalian barang (cetak). Dibuka pelanggan (customer/retur_invoice.php, hanya miliknya)
 * dan admin (admin/retur_invoice.php, semua). Berisi alamat toko tujuan, data pengirim, daftar barang,
 * batas kirim, nilai pengembalian dana, dan petunjuk pengiriman.
 *
 * @param mysqli $k
 * @param array  $r        baris order_returns
 * @param bool   $admin    true = tampil lengkap (nomor rekening penuh)
 */
if (!function_exists('retur_invoice_tampil')) {
    function retur_invoice_tampil($k, $r, $admin = false)
    {
        $oid = (int) $r['order_id'];
        $o   = mysqli_fetch_assoc(mysqli_query($k, "SELECT * FROM orders WHERE id = $oid LIMIT 1")) ?: [];
        $rs  = mysqli_query($k, "SELECT oi.*, p.name FROM order_items oi LEFT JOIN products p ON p.id = oi.product_id WHERE oi.order_id = $oid");
        $items = $rs ? mysqli_fetch_all($rs, MYSQLI_ASSOC) : [];
        $toko  = retur_toko($k);
        $no    = retur_nomor($r);
        $nominal = retur_nominal($r, $o['total'] ?? 0);
        $status  = (string) $r['status'];
        [$sl]    = retur_status_label($status);

        // tanda air untuk invoice yang tidak berlaku
        $tanda = '';
        if (in_array($status, ['ditolak', 'dibatalkan', 'kedaluwarsa'], true)) { $tanda = strtoupper($status === 'ditolak' ? 'Ditolak' : ($status === 'dibatalkan' ? 'Dibatalkan' : 'Kedaluwarsa')); }
        elseif ($status === 'selesai') { $tanda = 'SELESAI'; }
        $belum = $status === 'menunggu';
        $jumlahBarang = 0;
        foreach ($items as $it) { $jumlahBarang += (int) $it['quantity']; }
        $alamatPengirim = trim((string) ($o['address'] ?? ''));
        ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Invoice Pengembalian <?= h($no) ?></title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#eceff3;color:#1c1f26;font:13.5px/1.5 "Segoe UI",Roboto,Arial,sans-serif}
.bar{display:flex;justify-content:center;gap:10px;padding:14px}
.bar a,.bar button{display:inline-flex;align-items:center;gap:6px;height:38px;padding:0 18px;border:0;border-radius:6px;background:#e8281a;color:#fff;font:600 13.5px inherit;font-family:inherit;text-decoration:none;cursor:pointer}
.bar a.g{background:#fff;color:#333;border:1px solid #d5d9e0}
.page{position:relative;max-width:794px;margin:0 auto 30px;padding:34px 38px 30px;background:#fff;box-shadow:0 4px 24px rgba(0,0,0,.1);overflow:hidden}
.mark{position:absolute;left:50%;top:44%;transform:translate(-50%,-50%) rotate(-24deg);padding:6px 34px;border:6px solid rgba(200,30,30,.18);border-radius:12px;color:rgba(200,30,30,.18);font-size:64px;font-weight:800;letter-spacing:6px;pointer-events:none;white-space:nowrap}
.mark.ok{border-color:rgba(22,163,74,.2);color:rgba(22,163,74,.2)}
.hd{display:flex;justify-content:space-between;gap:20px;padding-bottom:16px;border-bottom:3px solid #e8281a}
.hd h1{margin:0;font-size:22px;letter-spacing:.3px}
.hd small{display:block;color:#6b7280}
.hd .rt{text-align:right}
.hd .rt b.t{display:block;font-size:15px;letter-spacing:.6px;color:#e8281a}
.hd .rt .no{font:700 18px/1.3 Consolas,monospace}
.dl{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin:18px 0}
.box{padding:12px 14px;border:1px solid #e3e6ec;border-radius:8px}
.box h4{margin:0 0 6px;font-size:11px;letter-spacing:.9px;text-transform:uppercase;color:#6b7280}
.box b{font-size:14.5px}
.box p{margin:3px 0 0}
.tujuan{border:2px solid #1c1f26}
.kode{display:grid;grid-template-columns:1fr 1fr;gap:18px;align-items:center;margin:4px 0 16px}
.kode .bc{padding:6px 10px;border:1px solid #e3e6ec;border-radius:8px;text-align:center}
.kode .bc span{display:block;margin-top:2px;font:600 12px Consolas,monospace;letter-spacing:2px}
.batas{padding:10px 14px;border-radius:8px;background:#fff4e5;border:1px solid #ffd6a0}
.batas b{display:block;font-size:15px;color:#b45309}
table{width:100%;border-collapse:collapse;margin:6px 0 14px}
th{padding:8px 10px;background:#f3f4f7;text-align:left;font-size:11.5px;letter-spacing:.5px;text-transform:uppercase;color:#4b5563}
td{padding:9px 10px;border-bottom:1px solid #eceef2;vertical-align:top}
.r{text-align:right}.c{text-align:center}
.sum{display:grid;grid-template-columns:1.2fr 1fr;gap:14px;margin-bottom:16px}
.dana{padding:12px 14px;border-radius:8px;background:#ecfdf3;border:1px solid #b7ebcb}
.dana .nom{display:block;margin:2px 0 4px;font-size:22px;font-weight:800;color:#15803d}
ol{margin:6px 0 0;padding-left:20px}
ol li{margin:3px 0}
.ft{display:flex;justify-content:space-between;gap:16px;margin-top:18px;padding-top:12px;border-top:2px dashed #b9bec9;color:#6b7280;font-size:12px}
.peringatan{margin-top:14px;padding:10px 14px;border-radius:8px;background:#fff1f0;border:1px solid #ffc9c4;color:#b42318}
@media print{body{background:#fff}.bar{display:none}.page{margin:0;box-shadow:none;max-width:none;padding:16px 20px}}
</style>
</head>
<body>
<div class="bar">
  <button type="button" onclick="window.print()">&#128424; Cetak invoice</button>
  <a class="g" href="<?= $admin ? 'retur.php' : 'retur.php?id=' . $oid ?>">&larr; Kembali</a>
</div>
<div class="page">
  <?php if ($tanda): ?><div class="mark<?= $status === 'selesai' ? ' ok' : '' ?>"><?= h($tanda) ?></div><?php endif; ?>

  <div class="hd">
    <div>
      <h1><?= h($toko['nama']) ?></h1>
      <small>Bagian Pengembalian Barang (Retur)</small>
    </div>
    <div class="rt">
      <b class="t">INVOICE PENGEMBALIAN BARANG</b>
      <span class="no"><?= h($no) ?></span>
      <small>Pesanan #<?= $oid ?> &middot; diajukan <?= h(retur_tgl($r['created_at'])) ?></small>
    </div>
  </div>

  <?php if ($belum): ?>
    <div class="peringatan" style="margin:16px 0"><b>Belum bisa dipakai.</b> Pengajuan masih menunggu persetujuan toko. Invoice ini berlaku setelah pengembalian disetujui.</div>
  <?php endif; ?>

  <div class="dl">
    <div class="box tujuan">
      <h4>Kirim barang ke (alamat toko)</h4>
      <b><?= h($toko['nama']) ?></b>
      <p>UP: Bagian Retur - <?= h($no) ?><br><?= h($toko['alamat']) ?><br>Telp: <?= h($toko['telepon']) ?><?= $toko['jam'] !== '' ? '<br>' . h($toko['jam']) : '' ?></p>
    </div>
    <div class="box">
      <h4>Pengirim (pelanggan)</h4>
      <b><?= h($o['customer_name'] ?? '-') ?></b>
      <p>Telp: <?= h($o['phone'] ?? '-') ?><?= $alamatPengirim !== '' ? '<br>' . nl2br(h($alamatPengirim)) : '' ?></p>
    </div>
  </div>

  <div class="kode">
    <div class="bc"><?= retur_code128_svg(retur_kode($r), 70) ?><span><?= h($no) ?></span><small style="display:block;color:#6b7280;margin-top:2px">Barcode milik toko - dipindai di ekspedisi</small></div>
    <div class="batas">
      <small>Batas menyerahkan paket ke ekspedisi</small>
      <b><?= !empty($r['kirim_deadline']) ? h(retur_tgl($r['kirim_deadline'], true)) : '-' ?></b>
      <small>Status: <?= h($sl) ?></small>
      <?php $mt = !empty($r['ship_method']) ? (retur_metode_list()[$r['ship_method']] ?? '') : ''; ?>
      <?php if ($mt !== ''): ?><small style="display:block;margin-top:4px"><b>Cara kirim:</b> <?= h($mt) ?><?= !empty($r['ship_courier']) ? ' &middot; ' . h($r['ship_courier']) : '' ?><?= ($r['ship_method'] === 'antar' && !empty($r['ship_drop'])) ? '<br>' . h($r['ship_drop']) : '' ?><?= ($r['ship_method'] === 'jemput' && !empty($r['pickup_date'])) ? '<br>Jemput ' . h(retur_tgl($r['pickup_date'])) : '' ?></small><?php endif; ?>
    </div>
  </div>

  <table>
    <thead><tr><th style="width:34px">No</th><th>Barang</th><th class="c" style="width:60px">Jml</th><th class="r" style="width:110px">Harga</th><th class="r" style="width:120px">Subtotal</th></tr></thead>
    <tbody>
    <?php foreach ($items as $i => $it): ?>
      <tr>
        <td class="c"><?= $i + 1 ?></td>
        <td><b><?= h($it['name'] ?: 'Produk sudah dihapus') ?></b><?php if (!empty($it['variant_name'])): ?><br><small>Variasi: <?= h($it['variant_name']) ?></small><?php endif; ?></td>
        <td class="c"><?= (int) $it['quantity'] ?></td>
        <td class="r">Rp<?= rp($it['price']) ?></td>
        <td class="r">Rp<?= rp((float) $it['price'] * (int) $it['quantity']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr><td colspan="2" class="r"><b>Total barang dikembalikan</b></td><td class="c"><b><?= $jumlahBarang ?></b></td><td colspan="2"></td></tr></tfoot>
  </table>

  <div class="sum">
    <div class="box">
      <h4>Alasan pengembalian</h4>
      <b><?= h($r['reason']) ?></b>
      <?php if (trim((string) $r['detail']) !== ''): ?><p><?= h($r['detail']) ?></p><?php endif; ?>
    </div>
    <div class="dana">
      <small>Pengembalian dana</small>
      <span class="nom">Rp<?= rp($nominal) ?></span>
      <small>Sebesar total pesanan, dikembalikan <?= RETUR_DANA_HARI ?> hari kerja setelah barang diterima &amp; diperiksa toko.</small>
      <?php if (trim((string) ($r['refund_bank'] ?? '')) !== ''): ?>
        <p style="margin:8px 0 0"><b>Tujuan:</b> <?= h(retur_rekening_label($r, $admin)) ?></p>
      <?php else: ?>
        <p style="margin:8px 0 0;color:#b45309"><b>Tujuan dana belum diisi.</b> Isi rekening / e-wallet di halaman Pengembalian.</p>
      <?php endif; ?>
    </div>
  </div>

  <div class="box">
    <h4>Petunjuk pengiriman</h4>
    <ol>
      <li>Kemas barang <b>lengkap</b> (beserta kotak, label, dan aksesoris bawaan) dengan aman agar tidak rusak di perjalanan.</li>
      <li>Cetak invoice ini dan <b>tempelkan di bagian luar paket</b> sehingga barcode <b><?= h($no) ?></b> terlihat jelas.</li>
      <li>Pilih cara kirim di halaman Pengembalian: <b>antar sendiri</b> ke ekspedisi terdekat, atau <b>dijemput kurir</b> di alamatmu, sebelum <b><?= !empty($r['kirim_deadline']) ? h(retur_tgl($r['kirim_deadline'], true)) : 'batas waktu' ?></b>.</li>
      <li>Petugas ekspedisi / kurir <b>memindai barcode</b> ini. Setelah itu kamu dan toko bisa melacak posisi paket di halaman Pengembalian.</li>
      <li>Setelah paket tiba di toko (barcode dipindai) dan diperiksa, dana <b>Rp<?= rp($nominal) ?></b> dikembalikan ke rekening / e-wallet pilihanmu.</li>
    </ol>
  </div>

  <?php if (in_array($status, ['disetujui', 'dikirim'], true) && !$admin): ?>
    <div class="peringatan">Pengembalian otomatis <b>kedaluwarsa</b> bila barcode paket belum dipindai di ekspedisi sebelum batas waktu di atas.</div>
  <?php endif; ?>

  <div class="ft">
    <span><?= h($toko['nama']) ?> &middot; <?= h($toko['telepon']) ?><?= $toko['email'] !== '' ? ' &middot; ' . h($toko['email']) : '' ?></span>
    <span>Dicetak <?= h(retur_tgl(time(), true)) ?></span>
  </div>
</div>
</body>
</html>
<?php
    }
}
