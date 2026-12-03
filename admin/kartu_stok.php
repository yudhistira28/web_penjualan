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

$pid = (int) ($_GET['pid'] ?? 0);
$vid = (int) ($_GET['vid'] ?? 0);
$p = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT p.*, c.category_name FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE p.id = $pid"));
if (!$p) {
    header("Location: laporan_stok.php");
    exit();
}
$varian = null;
if ($vid > 0) {
    $varian = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT * FROM product_variants WHERE id = $vid AND product_id = $pid"));
    if (!$varian) { $vid = 0; }
}
$stokNow = $varian ? (int) $varian['stok'] : (int) $p['stock'];

function tgl_ok($t, $def) { return (is_string($t) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $t)) ? $t : $def; }
$dari   = tgl_ok($_GET['dari'] ?? '', '2000-01-01');
$sampai = tgl_ok($_GET['sampai'] ?? '', date('Y-m-d'));
$semuaWaktu = !isset($_GET['dari']);

$rows = mysqli_fetch_all(mysqli_query($koneksi, "
    SELECT m.*, u.name AS petugas FROM stock_movements m
    LEFT JOIN users u ON u.id = m.user_id
    WHERE m.product_id = $pid AND m.variant_id = $vid
      AND m.created_at >= '$dari 00:00:00' AND m.created_at <= '$sampai 23:59:59'
    ORDER BY m.created_at DESC, m.id DESC
"), MYSQLI_ASSOC);

$sum = ['masuk' => 0, 'keluar' => 0, 'retur' => 0, 'adj' => 0, 'awal' => 0];
foreach ($rows as $r) {
    $q = (int) $r['qty'];
    if ($r['tipe'] === 'masuk') $sum['masuk'] += $q;
    elseif ($r['tipe'] === 'awal') $sum['awal'] += $q;
    elseif ($r['tipe'] === 'keluar') $sum['keluar'] += -$q;
    elseif ($r['tipe'] === 'retur') $sum['retur'] += $q;
    else $sum['adj'] += $q;
}
$tipeInfo = [
    'awal'        => ['Stok awal',    'chip-blue',   'fa-flag'],
    'masuk'       => ['Barang masuk', 'chip-green',  'fa-truck-ramp-box'],
    'keluar'      => ['Terjual',      'chip-orange', 'fa-cart-shopping'],
    'retur'       => ['Retur/batal',  'chip-amber',  'fa-rotate-left'],
    'penyesuaian' => ['Penyesuaian',  '',            'fa-sliders'],
];

if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="kartu_stok_' . $pid . '_' . $vid . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Waktu', 'Jenis', 'Jumlah', 'Stok Sebelum', 'Stok Sesudah', 'Keterangan', 'Petugas']);
    foreach (array_reverse($rows) as $r) {
        fputcsv($out, [$r['created_at'], $tipeInfo[$r['tipe']][0], $r['qty'], $r['stok_sebelum'], $r['stok_sesudah'], $r['catatan'], $r['petugas']]);
    }
    exit();
}

$page_title = 'Kartu Stok';
include 'components/layout_top.php';
$qs = 'pid=' . $pid . '&vid=' . $vid;
?>
<div class="ad-head">
  <div><h1>Kartu stok</h1><p>Seluruh mutasi stok satu barang: masuk, terjual, retur, dan penyesuaian.</p></div>
  <div class="acts no-print">
    <a href="laporan_stok.php" class="btn"><i class="fa-solid fa-arrow-left"></i> Laporan stok</a>
    <a href="?<?= $qs ?>&export=1" class="btn"><i class="fa-solid fa-file-csv"></i> Ekspor</a>
    <button type="button" class="btn" onclick="window.print()"><i class="fa-solid fa-print"></i> Cetak</button>
  </div>
</div>

<div class="panel" style="margin-bottom:18px">
  <div class="panel-b" style="display:flex;align-items:center;gap:18px;flex-wrap:wrap">
    <img class="pimg" style="width:72px;height:72px" src="<?= h(img_url('../', $p['image'])) ?>" alt="" onerror="this.onerror=null;this.src='../uploads/no-image.png'">
    <div style="flex:1;min-width:220px">
      <div style="font-family:var(--font-d);font-size:22px;font-weight:700"><?= h($p['name']) ?></div>
      <div class="muted"><?= h($p['category_name'] ?: 'Tanpa kategori') ?><?= $varian ? ' &bull; Varian: <b>' . h($varian['nama_rasa']) . '</b>' : '' ?> &bull; Harga Rp <?= rp($p['price']) ?></div>
    </div>
    <div style="text-align:right"><div class="muted" style="font-size:12px">Stok saat ini</div><div style="font-family:var(--font-d);font-size:38px;font-weight:900;color:<?= $stokNow <= 0 ? 'var(--red)' : ($stokNow < 5 ? 'var(--secondary)' : 'var(--primary)') ?>;line-height:1"><?= $stokNow ?></div></div>
  </div>
</div>

<div class="kpi-grid" style="grid-template-columns:repeat(5,minmax(0,1fr))">
  <div class="kpi"><span class="ico b"><i class="fa-solid fa-flag"></i></span><div><span>Stok awal</span><b><?= $sum['awal'] ?></b></div></div>
  <div class="kpi"><span class="ico g"><i class="fa-solid fa-truck-ramp-box"></i></span><div><span>Barang masuk</span><b>+<?= $sum['masuk'] ?></b></div></div>
  <div class="kpi"><span class="ico o"><i class="fa-solid fa-cart-shopping"></i></span><div><span>Terjual</span><b>-<?= $sum['keluar'] ?></b></div></div>
  <div class="kpi"><span class="ico a"><i class="fa-solid fa-rotate-left"></i></span><div><span>Retur / batal</span><b>+<?= $sum['retur'] ?></b></div></div>
  <div class="kpi"><span class="ico b"><i class="fa-solid fa-sliders"></i></span><div><span>Penyesuaian</span><b><?= $sum['adj'] > 0 ? '+' : '' ?><?= $sum['adj'] ?></b></div></div>
</div>

<div class="panel">
  <div class="panel-h"><div><h2>Mutasi stok</h2><p><?= count($rows) ?> catatan<?= $semuaWaktu ? ' (seluruh waktu)' : '' ?></p></div>
    <form method="GET" class="rowx no-print" style="gap:8px">
      <input type="hidden" name="pid" value="<?= $pid ?>"><input type="hidden" name="vid" value="<?= $vid ?>">
      <input class="input" type="date" name="dari" value="<?= $semuaWaktu ? '' : h($dari) ?>" style="height:40px;width:auto" aria-label="Dari">
      <span class="muted">s/d</span>
      <input class="input" type="date" name="sampai" value="<?= h($sampai) ?>" style="height:40px;width:auto" aria-label="Sampai">
      <button class="btn btn-sm" type="submit">Terapkan</button>
      <?php if (!$semuaWaktu): ?><a class="btn btn-ghost btn-sm" href="?<?= $qs ?>">Semua</a><?php endif; ?>
    </form>
  </div>
  <div class="tbl-wrap">
    <table class="tbl">
      <thead><tr><th>Waktu</th><th>Jenis</th><th class="t-center">Jumlah</th><th class="t-center">Stok sebelum</th><th class="t-center">Stok sesudah</th><th>Keterangan</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): [$tl, $tc, $ti] = $tipeInfo[$r['tipe']]; $q = (int) $r['qty']; ?>
        <tr>
          <td><b><?= h(date('d M Y', strtotime($r['created_at']))) ?></b><div class="muted" style="font-size:12px"><?= h(date('H:i', strtotime($r['created_at']))) ?><?= $r['petugas'] ? ' &bull; ' . h($r['petugas']) : '' ?></div></td>
          <td><span class="chip <?= $tc ?>"><i class="fa-solid <?= $ti ?>"></i> <?= h($tl) ?></span></td>
          <td class="t-center"><b style="color:<?= $q >= 0 ? 'var(--green)' : 'var(--red)' ?>"><?= $q > 0 ? '+' : '' ?><?= $q ?></b></td>
          <td class="t-center muted"><?= (int) $r['stok_sebelum'] ?></td>
          <td class="t-center"><b><?= (int) $r['stok_sesudah'] ?></b></td>
          <td style="max-width:360px"><?= h($r['catatan']) ?>
            <?php if ($r['ref_type'] === 'order' && $r['ref_id']): ?> <a href="invoice.php?id=<?= (int) $r['ref_id'] ?>" target="_blank" style="color:var(--primary);font-weight:600">Lihat pesanan #<?= (int) $r['ref_id'] ?></a><?php endif; ?>
            <?php if ($r['supplier']): ?><div class="muted" style="font-size:12px">Supplier: <?= h($r['supplier']) ?><?= $r['harga_beli'] !== null ? ' &bull; Rp ' . rp($r['harga_beli']) . '/unit' : '' ?></div><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="6" class="t-center muted" style="padding:40px">Belum ada mutasi stok pada periode ini.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php include 'components/layout_bottom.php'; ?>
