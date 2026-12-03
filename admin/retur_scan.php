<?php
/**
 * admin/retur_scan.php - pindai barcode invoice retur (RTR-yymmdd-0000).
 * Pemindai barcode USB bekerja seperti keyboard: klik kolom kode, pindai, otomatis Enter.
 *
 *   Diserahkan di ekspedisi / Dijemput kurir : disetujui -> dikirim
 *   Tahap ekspedisi (menuju kota tujuan, tiba di kota, disortir, kurir ditugaskan, kurir mengantar) : tetap dikirim, posisi diperbarui
 *   Tiba di toko                             : dikirim -> diterima (lanjut kembalikan dana di halaman Retur)
 * Pelanggan melihat setiap pindaian sebagai posisi paket di halaman Pengembalian.
 */
require_once __DIR__ . '/components/boot.php';
require_once __DIR__ . '/../includes/retur_helper.php';
ensure_returns_table($koneksi);
retur_sinkron($koneksi, true);

$kode = strtoupper(trim((string) ($_POST['kode'] ?? $_GET['kode'] ?? '')));
$r    = $kode !== '' ? retur_cari_kode($koneksi, $kode) : null;
$err  = ''; $ok = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok($_POST['csrf'] ?? '')) {
        $err = 'Sesi tidak valid, muat ulang halaman.';
    } elseif (!$r) {
        $err = 'Barcode "' . $kode . '" tidak dikenali. Pastikan kode berbentuk RTR-yymmdd-0000.';
    } else {
        $event = (string) ($_POST['event'] ?? '');
        $msg = retur_scan_proses($koneksi, $r, $event,
            mb_substr(trim((string) ($_POST['lokasi'] ?? '')), 0, 150),
            mb_substr(trim((string) ($_POST['catatan'] ?? '')), 0, 255));
        if ($msg !== '') { $err = $msg; }
        else {
            $ok = 'Berhasil dicatat: ' . retur_event_info($event)[0] . ' - ' . retur_nomor($r) . '.';
            $r  = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT * FROM order_returns WHERE id = " . (int) $r['id']));
            if ($event === 'tiba_toko') { $ok .= ' Lanjutkan pemeriksaan barang & pengembalian dana di halaman Retur.'; }
        }
    }
}

$items = []; $o = []; $trk = [];
if ($r) {
    $oid = (int) $r['order_id'];
    $o = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT * FROM orders WHERE id = $oid LIMIT 1")) ?: [];
    $rs = mysqli_query($koneksi, "SELECT oi.*, p.name FROM order_items oi LEFT JOIN products p ON p.id = oi.product_id WHERE oi.order_id = $oid");
    $items = $rs ? mysqli_fetch_all($rs, MYSQLI_ASSOC) : [];
    $trk = retur_tracks($koneksi, (int) $r['id']);
}
$S = $r ? (string) $r['status'] : '';
$default = 'diserahkan';
if ($S === 'disetujui') { $default = (($r['ship_method'] ?? '') === 'jemput') ? 'dijemput' : 'diserahkan'; }
if ($S === 'dikirim')   { $default = 'transit'; }

$page_title = 'Pindai Retur';
include 'components/layout_top.php';
?>
<style>
.sc-wrap{max-width:760px}
.sc-card{margin-bottom:14px;padding:18px 20px;border:1px solid #eceef2;border-radius:10px;background:#fff}
.sc-kode{width:100%;height:54px;padding:0 16px;border:2px solid #1c1f26;border-radius:10px;font:700 22px Consolas,monospace;letter-spacing:2px;text-transform:uppercase}
.sc-opt{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin:12px 0}
.sc-opt label{display:flex;align-items:center;gap:8px;padding:10px 12px;border:1.5px solid #e5e7eb;border-radius:8px;cursor:pointer;font-size:13.5px}
.sc-opt input:checked + span{font-weight:700;color:var(--primary)}
.sc-msg{padding:12px 14px;border-radius:8px;margin-bottom:12px;font-size:14px}
.sc-msg.ok{background:#ecfdf3;border:1px solid #b7ebcb;color:#15803d}
.sc-msg.err{background:#fff1f0;border:1px solid #ffc9c4;color:#b42318}
.sc-kv{margin:0 0 6px;font-size:13.5px}.sc-kv small{color:#6b7280;display:block}
.sc-tl{margin:8px 0 0;padding:0;list-style:none}
.sc-tl li{padding:6px 0;border-bottom:1px dashed #eceef2;font-size:13px}
@media(max-width:700px){.sc-opt{grid-template-columns:1fr}}
</style>

<div class="ad-head">
  <div><h1>Pindai paket retur</h1>
    <p>Pindai barcode pada invoice retur di ekspedisi, saat kurir menjemput, atau saat paket tiba di toko. <a href="retur.php" style="color:var(--primary)">&larr; Kembali ke Retur</a></p></div>
</div>

<div class="sc-wrap">
  <?php if ($ok !== ''): ?><div class="sc-msg ok"><?= h($ok) ?></div><?php endif; ?>
  <?php if ($err !== ''): ?><div class="sc-msg err"><?= h($err) ?></div><?php endif; ?>

  <form method="POST" class="sc-card" id="scForm">
    <?= csrf_field() ?>
    <label for="kode" style="font-weight:600;font-size:13px">Barcode / nomor retur</label>
    <input class="sc-kode" id="kode" name="kode" value="<?= h($kode) ?>" placeholder="RTR-261203-0001" autocomplete="off" autofocus>

    <div class="sc-opt">
      <?php foreach (['diserahkan' => 'Diserahkan di ekspedisi', 'dijemput' => 'Dijemput kurir', 'transit' => 'Menuju kota tujuan', 'tiba_kota' => 'Tiba di kota tujuan', 'disortir' => 'Disortir di gudang ekspedisi', 'kurir_tugas' => 'Ditugaskan ke kurir pengantar', 'menuju' => 'Kurir mengantar ke toko', 'tiba_toko' => 'Tiba di toko (selesai)'] as $ev => $lb): ?>
        <label><input type="radio" name="event" value="<?= h($ev) ?>"<?= $default === $ev ? ' checked' : '' ?>> <span><?= h($lb) ?></span></label>
      <?php endforeach; ?>
    </div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
      <label style="font-size:12.5px;font-weight:600">Lokasi / gerai (opsional)
        <input class="input" name="lokasi" maxlength="150" placeholder="Mis. JNE Gejayan / Hub Yogyakarta"></label>
      <label style="font-size:12.5px;font-weight:600">Catatan (opsional)
        <input class="input" name="catatan" maxlength="255"></label>
    </div>
    <button class="btn btn-primary" style="margin-top:12px" type="submit"><i class="fa-solid fa-barcode"></i> Catat pindaian</button>
  </form>

  <?php if ($r): [$sl, $sc] = retur_status_label($S); ?>
  <div class="sc-card">
    <div style="display:flex;flex-wrap:wrap;gap:8px 14px;align-items:center;margin-bottom:10px">
      <b style="font:700 16px Consolas,monospace"><?= h(retur_nomor($r)) ?></b>
      <span class="chip <?= $sc ?>"><?= h($sl) ?></span>
    </div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px 20px">
      <p class="sc-kv"><small>Pelanggan</small><b><?= h($o['customer_name'] ?? '-') ?></b> &middot; <?= h($o['phone'] ?? '') ?></p>
      <p class="sc-kv"><small>Cara pengiriman</small><b><?= h(!empty($r['ship_method']) ? (retur_metode_list()[$r['ship_method']] ?? '-') : 'Belum dipilih pelanggan') ?></b><?= !empty($r['ship_courier']) ? ' &middot; ' . h($r['ship_courier']) : '' ?></p>
    </div>
    <p class="sc-kv"><small>Barang</small><?php foreach ($items as $it): ?><?= h($it['name'] ?: 'Produk dihapus') ?> &times; <?= (int) $it['quantity'] ?><br><?php endforeach; ?></p>
    <?php if ($trk): ?>
      <p class="sc-kv" style="margin-top:10px"><small>Riwayat pindaian</small></p>
      <ul class="sc-tl"><?php foreach ($trk as $t): ?>
        <li><b><?= h(retur_event_info($t['event'])[0]) ?></b><?= !empty($t['lokasi']) ? ' - ' . h($t['lokasi']) : '' ?><br><small style="color:#6b7280"><?= h(retur_tgl($t['created_at'], true)) ?><?= !empty($t['oleh']) ? ' &middot; ' . h($t['oleh']) : '' ?></small></li>
      <?php endforeach; ?></ul>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>
<script>
(function(){
  var k = document.getElementById('kode'), f = document.getElementById('scForm');
  if (!k) { return; }
  // pemindai mengirim Enter di akhir: tampilkan data retur dulu (GET), bukan langsung mencatat
  k.addEventListener('keydown', function(e){
    if (e.key === 'Enter') {
      e.preventDefault();
      var v = k.value.trim();
      if (v) { location.href = 'retur_scan.php?kode=' + encodeURIComponent(v); }
    }
  });
  k.focus(); k.select();
})();
</script>
<?php include 'components/layout_bottom.php'; ?>
