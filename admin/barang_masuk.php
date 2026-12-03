<?php
require_once __DIR__ . '/../includes/session.php';
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../auth/login.php?area=admin");
    exit();
}
require_once '../config/koneksi.php';
require_once '../includes/helpers.php';
require_once '../includes/order_helper.php';
ensure_schema($koneksi);

/* ---------- daftar barang (produk tanpa varian, atau per varian) ---------- */
$opsi = [];   // "pid:vid" => label
$rsP = mysqli_query($koneksi, "SELECT id, name, stock FROM products ORDER BY name ASC");
$varAll = [];
$rsV = mysqli_query($koneksi, "SELECT id, product_id, nama_rasa, stok FROM product_variants ORDER BY id ASC");
while ($v = mysqli_fetch_assoc($rsV)) { $varAll[(int) $v['product_id']][] = $v; }
while ($p = mysqli_fetch_assoc($rsP)) {
    if (!empty($varAll[(int) $p['id']])) {
        foreach ($varAll[(int) $p['id']] as $v) {
            $opsi[$p['id'] . ':' . $v['id']] = $p['name'] . ' — ' . $v['nama_rasa'] . ' (stok ' . (int) $v['stok'] . ')';
        }
    } else {
        $opsi[$p['id'] . ':0'] = $p['name'] . ' (stok ' . (int) $p['stock'] . ')';
    }
}

/* ---------- PROSES: catat barang masuk ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'masuk') {
    if (!csrf_ok($_POST['csrf'] ?? '')) {
        $_SESSION['flash'] = ['err', 'Sesi formulir kedaluwarsa, silakan ulangi.'];
        header("Location: barang_masuk.php");
        exit();
    }
    $tgl      = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['tanggal'] ?? '') ? $_POST['tanggal'] : date('Y-m-d');
    $waktu    = $tgl . ' ' . date('H:i:s');
    $supplier = mb_substr(trim($_POST['supplier'] ?? ''), 0, 120);
    $ref      = mb_substr(trim($_POST['ref'] ?? ''), 0, 60);
    $catatan  = mb_substr(trim($_POST['catatan'] ?? ''), 0, 150);

    $baris = 0; $unit = 0;
    $itemPost = (array) ($_POST['item'] ?? []);
    foreach ($itemPost as $i => $kode) {
        $qty = (int) ($_POST['qty'][$i] ?? 0);
        if ($qty <= 0 || !isset($opsi[$kode])) { continue; }
        [$pid, $vid] = array_map('intval', explode(':', $kode));
        $hb = ($_POST['harga'][$i] ?? '') !== '' ? max(0, (float) $_POST['harga'][$i]) : null;
        $ket = 'Barang masuk' . ($ref !== '' ? ' (' . $ref . ')' : '') . ($catatan !== '' ? ' - ' . $catatan : '');
        $hasil = stok_ubah($koneksi, $pid, $vid, $qty, 'masuk', 'faktur', null, $ket, $hb, $supplier !== '' ? $supplier : null, $waktu);
        if ($hasil) { $baris++; $unit += $qty; }
    }
    $_SESSION['flash'] = $baris > 0
        ? ['ok', "Barang masuk dicatat: $baris item, total $unit unit. Stok sudah bertambah."]
        : ['err', 'Tidak ada barang yang dicatat. Pilih barang dan isi jumlah lebih dari 0.'];
    header("Location: barang_masuk.php");
    exit();
}

/* ---------- PROSES: koreksi (membalik) satu catatan barang masuk ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'koreksi') {
    if (csrf_ok($_POST['csrf'] ?? '')) {
        $mid = (int) ($_POST['mid'] ?? 0);
        $m = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT * FROM stock_movements WHERE id = $mid AND tipe = 'masuk'"));
        if ($m) {
            $sudah = (int) mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) AS n FROM stock_movements WHERE ref_type = 'koreksi' AND ref_id = $mid"))['n'];
            if ($sudah) {
                $_SESSION['flash'] = ['err', 'Catatan ini sudah pernah dikoreksi.'];
            } else {
                stok_ubah($koneksi, $m['product_id'], $m['variant_id'], -(int) $m['qty'], 'penyesuaian', 'koreksi', $mid, 'Koreksi barang masuk #' . $mid);
                $_SESSION['flash'] = ['ok', 'Catatan barang masuk #' . $mid . ' dikoreksi; stok dikurangi ' . (int) $m['qty'] . ' unit.'];
            }
        }
    }
    header("Location: barang_masuk.php");
    exit();
}

/* ---------- riwayat barang masuk (filter periode) ---------- */
function tgl_ok($t, $def) { return (is_string($t) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $t)) ? $t : $def; }
$dari   = tgl_ok($_GET['dari'] ?? '', date('Y-m-01'));
$sampai = tgl_ok($_GET['sampai'] ?? '', date('Y-m-d'));
if ($dari > $sampai) { [$dari, $sampai] = [$sampai, $dari]; }
$w = "m.tipe = 'masuk' AND m.created_at >= '$dari 00:00:00' AND m.created_at <= '$sampai 23:59:59'";

$sql = "
    SELECT m.*, p.name AS produk, v.nama_rasa AS varian, u.name AS petugas,
           (SELECT COUNT(*) FROM stock_movements k WHERE k.ref_type = 'koreksi' AND k.ref_id = m.id) AS dikoreksi
    FROM stock_movements m
    LEFT JOIN products p ON p.id = m.product_id
    LEFT JOIN product_variants v ON v.id = m.variant_id AND m.variant_id > 0
    LEFT JOIN users u ON u.id = m.user_id
    WHERE $w ORDER BY m.created_at DESC, m.id DESC";

if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="barang_masuk_' . $dari . '_sd_' . $sampai . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Tanggal', 'Produk', 'Varian', 'Jumlah', 'Harga Beli', 'Nilai', 'Supplier', 'Keterangan', 'Stok Sebelum', 'Stok Sesudah']);
    $q = mysqli_query($koneksi, $sql);
    while ($r = mysqli_fetch_assoc($q)) {
        fputcsv($out, [$r['created_at'], $r['produk'], $r['varian'], $r['qty'], $r['harga_beli'], $r['harga_beli'] !== null ? $r['harga_beli'] * $r['qty'] : '', $r['supplier'], $r['catatan'], $r['stok_sebelum'], $r['stok_sesudah']]);
    }
    exit();
}

$riwayat = mysqli_fetch_all(mysqli_query($koneksi, $sql), MYSQLI_ASSOC);
$totUnit = 0; $totNilai = 0;
foreach ($riwayat as $r) {
    if ($r['dikoreksi']) continue;
    $totUnit += (int) $r['qty'];
    if ($r['harga_beli'] !== null) $totNilai += $r['harga_beli'] * $r['qty'];
}
$menipis = (int) mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) AS n FROM products WHERE stock > 0 AND stock < 5"))['n'];
$habis   = (int) mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) AS n FROM products WHERE stock <= 0"))['n'];
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$page_title = 'Barang Masuk';
include 'components/layout_top.php';
?>
<div class="ad-head">
  <div><h1>Barang masuk</h1><p>Catat penerimaan stok dari supplier. Stok bertambah otomatis dan tercatat di laporan stok.</p></div>
  <div class="acts no-print">
    <a href="laporan_stok.php" class="btn"><i class="fa-solid fa-clipboard-list"></i> Laporan stok</a>
    <a href="?dari=<?= h($dari) ?>&sampai=<?= h($sampai) ?>&export=1" class="btn"><i class="fa-solid fa-file-csv"></i> Ekspor</a>
  </div>
</div>

<div class="kpi-grid" style="grid-template-columns:repeat(4,minmax(0,1fr))">
  <div class="kpi"><span class="ico g"><i class="fa-solid fa-truck-ramp-box"></i></span><div><span>Unit masuk (periode)</span><b><?= number_format($totUnit) ?></b><small><?= count($riwayat) ?> catatan</small></div></div>
  <div class="kpi"><span class="ico o"><i class="fa-solid fa-sack-dollar"></i></span><div><span>Nilai pembelian</span><b>Rp <?= rp($totNilai) ?></b><small>Dari harga beli yang diisi</small></div></div>
  <div class="kpi"><span class="ico a"><i class="fa-solid fa-triangle-exclamation"></i></span><div><span>Stok menipis</span><b><?= $menipis ?></b><small><a href="inventori.php?f=menipis" style="color:var(--primary);font-weight:600">Lihat produk</a></small></div></div>
  <div class="kpi"><span class="ico b"><i class="fa-solid fa-ban"></i></span><div><span>Stok habis</span><b><?= $habis ?></b><small><a href="inventori.php?f=habis" style="color:var(--primary);font-weight:600">Perlu restok</a></small></div></div>
</div>

<form method="POST" class="panel no-print" style="margin-bottom:20px">
  <?= csrf_field() ?>
  <input type="hidden" name="aksi" value="masuk">
  <div class="panel-h"><div><h2>Catat barang masuk</h2><p>Bisa banyak barang sekaligus dalam satu penerimaan.</p></div></div>
  <div class="panel-b">
    <div class="set-grid" style="grid-template-columns:repeat(4,minmax(0,1fr))">
      <label class="field"><span>Tanggal masuk</span><input class="input" type="date" name="tanggal" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></label>
      <label class="field"><span>Supplier</span><input class="input" type="text" name="supplier" maxlength="120" placeholder="Nama supplier (opsional)"></label>
      <label class="field"><span>No. faktur / referensi</span><input class="input" type="text" name="ref" maxlength="60" placeholder="mis. INV-2026-001"></label>
      <label class="field"><span>Catatan</span><input class="input" type="text" name="catatan" maxlength="150" placeholder="opsional"></label>
    </div>

    <div class="bm-head"><span>Barang</span><span>Jumlah masuk</span><span>Harga beli / unit (Rp)</span><span></span></div>
    <div id="baris"></div>
    <button type="button" class="btn btn-sm" onclick="tambahBaris()"><i class="fa-solid fa-plus"></i> Tambah baris barang</button>

    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-top:20px;padding-top:18px;border-top:1px dashed var(--line)">
      <div class="muted">Total unit: <b id="totUnit" style="color:var(--dark)">0</b> &bull; Perkiraan nilai: <b id="totNilai" style="color:var(--dark)">Rp 0</b></div>
      <button type="submit" class="btn btn-primary btn-lg"><i class="fa-solid fa-check"></i> Simpan barang masuk</button>
    </div>
  </div>
</form>

<div class="panel">
  <div class="panel-h"><div><h2>Riwayat barang masuk</h2><p>Periode <?= h(date('d M Y', strtotime($dari))) ?> &ndash; <?= h(date('d M Y', strtotime($sampai))) ?></p></div>
    <form method="GET" class="rowx no-print" style="gap:8px">
      <input class="input" type="date" name="dari" value="<?= h($dari) ?>" style="height:40px;width:auto" aria-label="Dari">
      <span class="muted">s/d</span>
      <input class="input" type="date" name="sampai" value="<?= h($sampai) ?>" style="height:40px;width:auto" aria-label="Sampai">
      <button class="btn btn-sm" type="submit">Terapkan</button>
    </form>
  </div>
  <div class="tbl-wrap">
    <table class="tbl">
      <thead><tr><th>Tanggal</th><th>Barang</th><th class="t-center">Jumlah</th><th class="t-right">Harga beli</th><th class="t-right">Nilai</th><th>Supplier / keterangan</th><th class="t-center">Stok</th><th class="t-center no-print">Aksi</th></tr></thead>
      <tbody>
      <?php foreach ($riwayat as $r): ?>
        <tr style="<?= $r['dikoreksi'] ? 'opacity:.5' : '' ?>">
          <td><b><?= h(date('d M Y', strtotime($r['created_at']))) ?></b><div class="muted" style="font-size:12px"><?= h(date('H:i', strtotime($r['created_at']))) ?><?= $r['petugas'] ? ' &bull; ' . h($r['petugas']) : '' ?></div></td>
          <td><b><?= h($r['produk'] ?: 'Produk dihapus') ?></b><?= $r['varian'] ? '<div class="muted" style="font-size:12px">Varian: ' . h($r['varian']) . '</div>' : '' ?></td>
          <td class="t-center"><span class="chip chip-green">+<?= (int) $r['qty'] ?></span><?= $r['dikoreksi'] ? '<div class="hint" style="margin:2px 0 0">dikoreksi</div>' : '' ?></td>
          <td class="t-right"><?= $r['harga_beli'] !== null ? 'Rp ' . rp($r['harga_beli']) : '<span class="muted">-</span>' ?></td>
          <td class="t-right"><b><?= $r['harga_beli'] !== null ? 'Rp ' . rp($r['harga_beli'] * $r['qty']) : '-' ?></b></td>
          <td style="max-width:260px"><?= $r['supplier'] ? '<b>' . h($r['supplier']) . '</b><br>' : '' ?><span class="muted" style="font-size:12.5px"><?= h($r['catatan']) ?></span></td>
          <td class="t-center"><span class="muted"><?= (int) $r['stok_sebelum'] ?> &rarr;</span> <b><?= (int) $r['stok_sesudah'] ?></b></td>
          <td class="no-print"><div class="row-acts">
            <a class="btn btn-ghost btn-sm" href="kartu_stok.php?pid=<?= (int) $r['product_id'] ?>&vid=<?= (int) $r['variant_id'] ?>" title="Kartu stok"><i class="fa-solid fa-list-ol"></i></a>
            <?php if (!$r['dikoreksi']): ?>
              <form method="POST" onsubmit="return confirm('Koreksi catatan ini? Stok akan dikurangi <?= (int) $r['qty'] ?> unit.')" style="margin:0">
                <?= csrf_field() ?><input type="hidden" name="aksi" value="koreksi"><input type="hidden" name="mid" value="<?= (int) $r['id'] ?>">
                <button class="btn btn-danger btn-sm" title="Koreksi / batalkan catatan ini"><i class="fa-solid fa-rotate-left"></i></button>
              </form>
            <?php endif; ?>
          </div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$riwayat): ?><tr><td colspan="8" class="t-center muted" style="padding:40px">Belum ada barang masuk pada periode ini.</td></tr><?php endif; ?>
      </tbody>
      <?php if ($riwayat): ?>
      <tfoot><tr style="background:var(--cream);font-weight:700"><td colspan="2">Total</td><td class="t-center">+<?= number_format($totUnit) ?></td><td></td><td class="t-right">Rp <?= rp($totNilai) ?></td><td colspan="3"></td></tr></tfoot>
      <?php endif; ?>
    </table>
  </div>
</div>

<template id="tplBaris">
  <div class="bm-row">
    <select class="select it" name="item[]"><option value="">— Pilih barang —</option>
      <?php foreach ($opsi as $kode => $label): ?><option value="<?= h($kode) ?>"><?= h($label) ?></option><?php endforeach; ?>
    </select>
    <input class="input qt" type="number" name="qty[]" min="0" value="" placeholder="0">
    <input class="input hg" type="number" name="harga[]" min="0" step="any" value="" placeholder="opsional">
    <button type="button" class="btn btn-danger btn-sm" onclick="hapusBaris(this)" aria-label="Hapus baris"><i class="fa-solid fa-xmark"></i></button>
  </div>
</template>

<script>
function rp(n){ return 'Rp ' + Math.round(n).toLocaleString('id-ID'); }
function tambahBaris(){
  var t = document.getElementById('tplBaris').content.cloneNode(true);
  document.getElementById('baris').appendChild(t);
  hitung();
}
function hapusBaris(b){
  var box = document.getElementById('baris');
  if (box.children.length <= 1) { var r = b.closest('.bm-row'); r.querySelectorAll('input').forEach(function(i){ i.value = ''; }); r.querySelector('select').value = ''; hitung(); return; }
  b.closest('.bm-row').remove(); hitung();
}
function hitung(){
  var u = 0, n = 0;
  document.querySelectorAll('.bm-row').forEach(function(r){
    var q = parseInt(r.querySelector('.qt').value) || 0, h = parseFloat(r.querySelector('.hg').value) || 0;
    u += q; n += q * h;
  });
  document.getElementById('totUnit').textContent = u.toLocaleString('id-ID');
  document.getElementById('totNilai').textContent = rp(n);
}
document.addEventListener('input', function(e){ if (e.target.closest && e.target.closest('.bm-row')) hitung(); });
tambahBaris();
<?php if ($flash): ?>Swal.fire({icon:<?= json_encode($flash[0] === 'ok' ? 'success' : 'error') ?>, title:<?= json_encode($flash[0] === 'ok' ? 'Berhasil' : 'Gagal') ?>, text:<?= json_encode($flash[1]) ?>, timer:2600, showConfirmButton:false});<?php endif; ?>
</script>
<?php include 'components/layout_bottom.php'; ?>
