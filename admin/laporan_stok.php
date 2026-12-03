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

function tgl_ok($t, $def) { return (is_string($t) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $t) && strtotime($t) !== false) ? $t : $def; }
$d1 = tgl_ok($_GET['dari'] ?? '', date('Y-m-01'));
$d2 = tgl_ok($_GET['sampai'] ?? '', date('Y-m-d'));
if ($d1 > $d2) { [$d1, $d2] = [$d2, $d1]; }
$kat = (int) ($_GET['kat'] ?? 0);
$hanyaGerak = isset($_GET['gerak']);

$a = "'$d1 00:00:00'"; $b = "'$d2 23:59:59'";
$antara = "created_at >= $a AND created_at <= $b";

/* ---------- agregat mutasi per barang ---------- */
$agg = [];
$rs = mysqli_query($koneksi, "
    SELECT product_id, variant_id,
      SUM(CASE WHEN created_at >= $a THEN qty ELSE 0 END)                                   AS dari_awal,
      SUM(CASE WHEN created_at >  $b THEN qty ELSE 0 END)                                   AS setelah,
      SUM(CASE WHEN tipe IN ('masuk','awal') AND $antara THEN qty ELSE 0 END)               AS masuk,
      SUM(CASE WHEN tipe = 'keluar' AND $antara THEN -qty ELSE 0 END)                       AS keluar,
      SUM(CASE WHEN tipe = 'retur' AND $antara THEN qty ELSE 0 END)                         AS retur,
      SUM(CASE WHEN tipe = 'penyesuaian' AND $antara THEN qty ELSE 0 END)                   AS adj,
      SUM(CASE WHEN tipe = 'masuk' AND $antara AND harga_beli IS NOT NULL THEN qty * harga_beli ELSE 0 END) AS nilai_masuk
    FROM stock_movements GROUP BY product_id, variant_id
");
while ($r = mysqli_fetch_assoc($rs)) { $agg[$r['product_id'] . ':' . $r['variant_id']] = $r; }

/* ---------- daftar barang (tanpa varian, atau per varian) ---------- */
$whereKat = $kat > 0 ? "AND p.category_id = $kat" : '';
$items = mysqli_fetch_all(mysqli_query($koneksi, "
    SELECT p.id AS pid, 0 AS vid, p.name, NULL AS varian, c.category_name AS kategori, p.stock AS cur, p.price
    FROM products p LEFT JOIN categories c ON c.id = p.category_id
    WHERE p.id NOT IN (SELECT DISTINCT product_id FROM product_variants) $whereKat
    UNION ALL
    SELECT p.id, v.id, p.name, v.nama_rasa, c.category_name, v.stok, p.price
    FROM product_variants v JOIN products p ON p.id = v.product_id LEFT JOIN categories c ON c.id = p.category_id
    WHERE 1 = 1 $whereKat
    ORDER BY name ASC, varian ASC
"), MYSQLI_ASSOC);

$rows = []; $T = ['awal' => 0, 'masuk' => 0, 'keluar' => 0, 'retur' => 0, 'adj' => 0, 'akhir' => 0, 'nilai' => 0, 'nilaiMasuk' => 0];
foreach ($items as $it) {
    $g = $agg[$it['pid'] . ':' . $it['vid']] ?? ['dari_awal' => 0, 'setelah' => 0, 'masuk' => 0, 'keluar' => 0, 'retur' => 0, 'adj' => 0, 'nilai_masuk' => 0];
    $cur = (int) $it['cur'];
    $awal  = $cur - (int) $g['dari_awal'];      // stok pada awal periode
    $akhir = $cur - (int) $g['setelah'];        // stok pada akhir periode
    $gerak = ((int) $g['masuk'] || (int) $g['keluar'] || (int) $g['retur'] || (int) $g['adj']);
    if ($hanyaGerak && !$gerak) continue;
    $rows[] = $it + ['awal' => $awal, 'masuk' => (int) $g['masuk'], 'keluar' => (int) $g['keluar'], 'retur' => (int) $g['retur'], 'adj' => (int) $g['adj'], 'akhir' => $akhir, 'nilai' => $akhir * $it['price']];
    $T['awal'] += $awal; $T['masuk'] += (int) $g['masuk']; $T['keluar'] += (int) $g['keluar']; $T['retur'] += (int) $g['retur'];
    $T['adj'] += (int) $g['adj']; $T['akhir'] += $akhir; $T['nilai'] += $akhir * $it['price']; $T['nilaiMasuk'] += (float) $g['nilai_masuk'];
}

if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan_stok_' . $d1 . '_sd_' . $d2 . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Barang', 'Varian', 'Kategori', 'Stok Awal', 'Masuk', 'Terjual', 'Retur', 'Penyesuaian', 'Stok Akhir', 'Harga Jual', 'Nilai Stok Akhir']);
    foreach ($rows as $r) {
        fputcsv($out, [$r['name'], $r['varian'], $r['kategori'], $r['awal'], $r['masuk'], $r['keluar'], $r['retur'], $r['adj'], $r['akhir'], $r['price'], $r['nilai']]);
    }
    fputcsv($out, ['TOTAL', '', '', $T['awal'], $T['masuk'], $T['keluar'], $T['retur'], $T['adj'], $T['akhir'], '', $T['nilai']]);
    exit();
}

/* ---------- grafik harian: masuk vs terjual ---------- */
$harian = [];
$rs = mysqli_query($koneksi, "
    SELECT DATE(created_at) AS d,
      SUM(CASE WHEN tipe IN ('masuk','awal') THEN qty ELSE 0 END) AS masuk,
      SUM(CASE WHEN tipe = 'keluar' THEN -qty ELSE 0 END) AS keluar
    FROM stock_movements WHERE $antara GROUP BY DATE(created_at)
");
while ($r = mysqli_fetch_assoc($rs)) { $harian[$r['d']] = $r; }
$lab = []; $dm = []; $dk = [];
for ($t = strtotime($d1), $g = 0; $t <= strtotime($d2) && $g < 400; $t = strtotime('+1 day', $t), $g++) {
    $k = date('Y-m-d', $t);
    $lab[] = date('d M', $t);
    $dm[] = (int) ($harian[$k]['masuk'] ?? 0);
    $dk[] = (int) ($harian[$k]['keluar'] ?? 0);
}

$kategori = mysqli_fetch_all(mysqli_query($koneksi, "SELECT id, category_name FROM categories ORDER BY category_name"), MYSQLI_ASSOC);
$page_title = 'Laporan Stok';
$extra_head = '<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>';
include 'components/layout_top.php';
$qs = http_build_query(['dari' => $d1, 'sampai' => $d2, 'kat' => $kat] + ($hanyaGerak ? ['gerak' => 1] : []));
?>
<div class="ad-head">
  <div><h1>Laporan stok</h1><p>Periode <?= h(date('d M Y', strtotime($d1))) ?> &ndash; <?= h(date('d M Y', strtotime($d2))) ?>: stok awal, barang masuk, terjual, retur, penyesuaian, dan stok akhir.</p></div>
  <div class="acts no-print">
    <a href="barang_masuk.php" class="btn btn-primary"><i class="fa-solid fa-truck-ramp-box"></i> Barang masuk</a>
    <button type="button" class="btn" onclick="window.print()"><i class="fa-solid fa-print"></i> Cetak</button>
    <a href="?<?= h($qs) ?>&export=1" class="btn"><i class="fa-solid fa-file-csv"></i> Ekspor CSV</a>
  </div>
</div>

<form method="GET" class="panel no-print" style="margin-bottom:20px">
  <div class="panel-b filters">
    <label class="field"><span>Dari tanggal</span><input class="input" type="date" name="dari" value="<?= h($d1) ?>"></label>
    <label class="field"><span>Sampai tanggal</span><input class="input" type="date" name="sampai" value="<?= h($d2) ?>"></label>
    <label class="field"><span>Kategori</span>
      <select class="select" name="kat"><option value="0">Semua kategori</option>
        <?php foreach ($kategori as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $kat === (int) $c['id'] ? 'selected' : '' ?>><?= h($c['category_name']) ?></option><?php endforeach; ?>
      </select></label>
    <label class="ckrow" style="margin-bottom:8px"><input type="checkbox" name="gerak" value="1" <?= $hanyaGerak ? 'checked' : '' ?>> Hanya yang bergerak</label>
    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-filter"></i> Terapkan</button>
    <div class="seg">
      <a href="?dari=<?= date('Y-m-d') ?>&sampai=<?= date('Y-m-d') ?>">Hari ini</a>
      <a href="?dari=<?= date('Y-m-d', strtotime('-6 days')) ?>&sampai=<?= date('Y-m-d') ?>">7 hari</a>
      <a href="?dari=<?= date('Y-m-01') ?>&sampai=<?= date('Y-m-d') ?>">Bulan ini</a>
      <a href="?dari=<?= date('Y-01-01') ?>&sampai=<?= date('Y-m-d') ?>">Tahun ini</a>
    </div>
  </div>
</form>

<div class="kpi-grid" style="grid-template-columns:repeat(5,minmax(0,1fr))">
  <div class="kpi"><span class="ico b"><i class="fa-solid fa-flag"></i></span><div><span>Stok awal</span><b><?= number_format($T['awal']) ?></b><small>Unit di awal periode</small></div></div>
  <div class="kpi"><span class="ico g"><i class="fa-solid fa-truck-ramp-box"></i></span><div><span>Barang masuk</span><b>+<?= number_format($T['masuk']) ?></b><small>Rp <?= rp($T['nilaiMasuk']) ?> pembelian</small></div></div>
  <div class="kpi"><span class="ico o"><i class="fa-solid fa-cart-shopping"></i></span><div><span>Terjual</span><b>-<?= number_format($T['keluar']) ?></b><small>Stok berkurang otomatis</small></div></div>
  <div class="kpi"><span class="ico a"><i class="fa-solid fa-boxes-stacked"></i></span><div><span>Stok akhir</span><b><?= number_format($T['akhir']) ?></b><small>Retur <?= $T['retur'] ?> &bull; Penyesuaian <?= $T['adj'] > 0 ? '+' : '' ?><?= $T['adj'] ?></small></div></div>
  <div class="kpi"><span class="ico g"><i class="fa-solid fa-sack-dollar"></i></span><div><span>Nilai stok akhir</span><b>Rp <?= rp($T['nilai']) ?></b><small>Stok x harga jual</small></div></div>
</div>

<div class="panel no-print" style="margin-bottom:16px">
  <div class="panel-h"><div><h2>Barang masuk vs terjual</h2><p>Jumlah unit per hari</p></div></div>
  <div class="panel-b"><div class="chart-box" style="height:260px"><canvas id="cStok"></canvas></div></div>
</div>

<div class="panel">
  <div class="tb no-print"><div class="search"><i class="fa-solid fa-magnifying-glass"></i><input class="input" id="cari" type="search" placeholder="Cari barang..."></div><span class="muted"><?= count($rows) ?> barang</span></div>
  <div class="tbl-wrap">
    <table class="tbl" id="tbl">
      <thead><tr><th>Barang</th><th>Kategori</th><th class="t-center">Stok awal</th><th class="t-center">Masuk</th><th class="t-center">Terjual</th><th class="t-center">Retur</th><th class="t-center">Penyesuaian</th><th class="t-center">Stok akhir</th><th class="t-right">Nilai akhir</th><th class="t-center no-print">Kartu</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr data-cari="<?= h(strtolower($r['name'] . ' ' . $r['varian'] . ' ' . $r['kategori'])) ?>">
          <td><b><?= h($r['name']) ?></b><?= $r['varian'] ? '<div class="muted" style="font-size:12px">Varian: ' . h($r['varian']) . '</div>' : '' ?></td>
          <td><span class="chip"><?= h($r['kategori'] ?: 'Lainnya') ?></span></td>
          <td class="t-center"><?= (int) $r['awal'] ?></td>
          <td class="t-center"><?= $r['masuk'] ? '<b style="color:var(--green)">+' . $r['masuk'] . '</b>' : '<span class="muted">0</span>' ?></td>
          <td class="t-center"><?= $r['keluar'] ? '<b style="color:var(--primary)">-' . $r['keluar'] . '</b>' : '<span class="muted">0</span>' ?></td>
          <td class="t-center"><?= $r['retur'] ? '+' . $r['retur'] : '<span class="muted">0</span>' ?></td>
          <td class="t-center"><?= $r['adj'] ? ($r['adj'] > 0 ? '+' : '') . $r['adj'] : '<span class="muted">0</span>' ?></td>
          <td class="t-center"><span class="chip <?= $r['akhir'] <= 0 ? 'chip-red' : ($r['akhir'] < 5 ? 'chip-amber' : 'chip-green') ?>"><?= (int) $r['akhir'] ?></span></td>
          <td class="t-right">Rp <?= rp($r['nilai']) ?></td>
          <td class="no-print"><div class="row-acts"><a class="btn btn-ghost btn-sm" href="kartu_stok.php?pid=<?= (int) $r['pid'] ?>&vid=<?= (int) $r['vid'] ?>"><i class="fa-solid fa-list-ol"></i></a></div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="10" class="t-center muted" style="padding:40px">Tidak ada data pada filter ini.</td></tr><?php endif; ?>
      </tbody>
      <?php if ($rows): ?>
      <tfoot><tr style="background:var(--cream);font-weight:700"><td colspan="2">Total</td><td class="t-center"><?= number_format($T['awal']) ?></td><td class="t-center">+<?= number_format($T['masuk']) ?></td><td class="t-center">-<?= number_format($T['keluar']) ?></td><td class="t-center"><?= $T['retur'] ?></td><td class="t-center"><?= $T['adj'] ?></td><td class="t-center"><?= number_format($T['akhir']) ?></td><td class="t-right">Rp <?= rp($T['nilai']) ?></td><td class="no-print"></td></tr></tfoot>
      <?php endif; ?>
    </table>
  </div>
</div>
<p class="hint" style="margin-top:12px">Stok awal = stok pada awal periode, dihitung dari saldo saat ini dikurangi mutasi sejak tanggal itu. Pencatatan stok dimulai sejak fitur ini diaktifkan; stok produk saat itu tercatat sebagai saldo awal.</p>

<script>
Chart.defaults.color = '#8c8c8c'; Chart.defaults.font.family = 'Poppins';
new Chart(document.getElementById('cStok'), {
  type: 'bar',
  data: { labels: <?= json_encode($lab) ?>, datasets: [
    { label: 'Barang masuk', data: <?= json_encode($dm) ?>, backgroundColor: '#2d6a4f', borderRadius: 6 },
    { label: 'Terjual', data: <?= json_encode($dk) ?>, backgroundColor: '#e8281a', borderRadius: 6 }
  ]},
  options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { usePointStyle: true } } },
    scales: { x: { grid: { display: false }, ticks: { maxTicksLimit: 14 } }, y: { beginAtZero: true, grid: { color: 'rgba(0,0,0,.06)' } } } }
});
(function(){
  var c = document.getElementById('cari'), rows = document.querySelectorAll('#tbl tbody tr[data-cari]');
  c.addEventListener('input', function(){ var q = c.value.trim().toLowerCase(); rows.forEach(function(r){ r.style.display = r.dataset.cari.indexOf(q) !== -1 ? '' : 'none'; }); });
})();
</script>
<?php include 'components/layout_bottom.php'; ?>
