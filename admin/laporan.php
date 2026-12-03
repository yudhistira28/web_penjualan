<?php
require_once __DIR__ . '/../includes/session.php';
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../auth/login.php?area=admin");
    exit();
}
require_once '../config/koneksi.php';
require_once '../includes/helpers.php';
require_once '../includes/retur_helper.php';

/* ===== PARAMETER (tanggal divalidasi ketat sebelum masuk query) ===== */
function tgl_valid($t, $default)
{
    return (is_string($t) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $t) && strtotime($t) !== false) ? $t : $default;
}
$dari   = tgl_valid($_GET['dari'] ?? '', date('Y-m-01'));
$sampai = tgl_valid($_GET['sampai'] ?? '', date('Y-m-d'));
if ($dari > $sampai) { $tmp = $dari; $dari = $sampai; $sampai = $tmp; }
$status = $_GET['status'] ?? 'semua';
if (!in_array($status, ['semua', 'pending', 'diproses', 'dikirim', 'selesai', 'dibatalkan'])) { $status = 'semua'; }

$w = "o.created_at >= '$dari 00:00:00' AND o.created_at <= '$sampai 23:59:59'";
if ($status !== 'semua') { $w .= " AND o.status = '$status'"; }
else { $w .= " AND o.status <> 'dibatalkan'"; }   // omset tidak menghitung pesanan batal
$w .= ' AND NOT ' . retur_sql_dikembalikan($koneksi, 'o');   // ...dan pesanan yang dananya sudah dikembalikan lewat retur

/* ===== EKSPOR CSV ===== */
if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan_' . $dari . '_sd_' . $sampai . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['No. Order', 'Tanggal', 'Pelanggan', 'No HP', 'Metode Bayar', 'Status', 'Total']);
    $q = mysqli_query($koneksi, "SELECT o.* FROM orders o WHERE $w ORDER BY o.id ASC");
    $sum = 0;
    while ($r = mysqli_fetch_assoc($q)) {
        fputcsv($out, [$r['id'], $r['created_at'], $r['customer_name'], $r['phone'], $r['payment_method'], $r['status'], $r['total']]);
        $sum += $r['total'];
    }
    fputcsv($out, ['', '', '', '', '', 'TOTAL', $sum]);
    exit();
}

$page_title = 'Laporan Penjualan';
$extra_head = '<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>';
include 'components/layout_top.php';

$ring = mysqli_fetch_assoc(mysqli_query($koneksi, "
    SELECT COUNT(*) AS n, COALESCE(SUM(o.total),0) AS omset, COALESCE(AVG(o.total),0) AS rata
    FROM orders o WHERE $w
"));
$item = (int) mysqli_fetch_assoc(mysqli_query($koneksi, "
    SELECT COALESCE(SUM(oi.quantity),0) AS n FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE $w
"))['n'];
$pelanggan = (int) mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(DISTINCT o.user_id) AS n FROM orders o WHERE $w"))['n'];

// penjualan harian (isi hari kosong dengan 0)
$harian = [];
$rs = mysqli_query($koneksi, "SELECT DATE(o.created_at) AS d, COUNT(*) AS n, SUM(o.total) AS t FROM orders o WHERE $w GROUP BY DATE(o.created_at)");
while ($r = mysqli_fetch_assoc($rs)) { $harian[$r['d']] = $r; }
$label = []; $dataOmset = []; $dataJml = [];
$cur = strtotime($dari); $end = strtotime($sampai); $guard = 0;
while ($cur <= $end && $guard++ < 400) {
    $d = date('Y-m-d', $cur);
    $label[] = date('d M', $cur);
    $dataOmset[] = isset($harian[$d]) ? (float) $harian[$d]['t'] : 0;
    $dataJml[]   = isset($harian[$d]) ? (int) $harian[$d]['n'] : 0;
    $cur = strtotime('+1 day', $cur);
}

$perStatus = mysqli_fetch_all(mysqli_query($koneksi, "SELECT o.status, COUNT(*) AS n, SUM(o.total) AS t FROM orders o WHERE $w GROUP BY o.status ORDER BY n DESC"), MYSQLI_ASSOC);
$perBayar  = mysqli_fetch_all(mysqli_query($koneksi, "
    SELECT TRIM(SUBSTRING_INDEX(o.payment_method, ' - ', 1)) AS m, COUNT(*) AS n, SUM(o.total) AS t
    FROM orders o WHERE $w GROUP BY m ORDER BY t DESC
"), MYSQLI_ASSOC);
$topProduk = mysqli_fetch_all(mysqli_query($koneksi, "
    SELECT p.name, p.image, SUM(oi.quantity) AS qty, SUM(oi.quantity * oi.price) AS omset
    FROM order_items oi JOIN orders o ON o.id = oi.order_id LEFT JOIN products p ON p.id = oi.product_id
    WHERE $w GROUP BY oi.product_id, p.name, p.image ORDER BY qty DESC LIMIT 8
"), MYSQLI_ASSOC);
$maksQty = 1; foreach ($topProduk as $t) { $maksQty = max($maksQty, (int) $t['qty']); }
$chip = ['pending' => 'chip-amber', 'diproses' => 'chip-blue', 'dikirim' => 'chip-orange', 'selesai' => 'chip-green', 'dibatalkan' => 'chip-red'];
$qs = http_build_query(['dari' => $dari, 'sampai' => $sampai, 'status' => $status]);
?>
<div class="ad-head">
  <div><h1>Laporan penjualan</h1><p>Periode <?= h(date('d M Y', strtotime($dari))) ?> &ndash; <?= h(date('d M Y', strtotime($sampai))) ?><?= $status !== 'semua' ? ' &bull; status ' . h($status) : '' ?></p></div>
  <div class="acts no-print">
    <button type="button" class="btn" onclick="window.print()"><i class="fa-solid fa-print"></i> Cetak</button>
    <a href="?<?= h($qs) ?>&export=1" class="btn btn-primary"><i class="fa-solid fa-file-csv"></i> Ekspor CSV</a>
  </div>
</div>

<form method="GET" class="panel no-print" style="margin-bottom:20px">
  <div class="panel-b filters">
    <label class="field"><span>Dari tanggal</span><input class="input" type="date" name="dari" value="<?= h($dari) ?>"></label>
    <label class="field"><span>Sampai tanggal</span><input class="input" type="date" name="sampai" value="<?= h($sampai) ?>"></label>
    <label class="field"><span>Status</span>
      <select class="select" name="status">
        <?php foreach (['semua' => 'Semua status', 'pending' => 'Pending', 'diproses' => 'Diproses', 'dikirim' => 'Dikirim', 'selesai' => 'Selesai', 'dibatalkan' => 'Dibatalkan'] as $k => $v): ?>
          <option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $v ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-filter"></i> Terapkan</button>
    <div class="seg">
      <a href="?dari=<?= date('Y-m-d') ?>&sampai=<?= date('Y-m-d') ?>">Hari ini</a>
      <a href="?dari=<?= date('Y-m-d', strtotime('-6 days')) ?>&sampai=<?= date('Y-m-d') ?>">7 hari</a>
      <a href="?dari=<?= date('Y-m-01') ?>&sampai=<?= date('Y-m-d') ?>">Bulan ini</a>
      <a href="?dari=<?= date('Y-01-01') ?>&sampai=<?= date('Y-m-d') ?>">Tahun ini</a>
    </div>
  </div>
</form>

<div class="kpi-grid" style="grid-template-columns:repeat(4,minmax(0,1fr))">
  <div class="kpi"><span class="ico g"><i class="fa-solid fa-sack-dollar"></i></span><div><span>Omset</span><b>Rp <?= rp($ring['omset']) ?></b><small>Total nilai pesanan</small></div></div>
  <div class="kpi"><span class="ico o"><i class="fa-solid fa-receipt"></i></span><div><span>Pesanan</span><b><?= (int) $ring['n'] ?></b><small><?= $pelanggan ?> pelanggan</small></div></div>
  <div class="kpi"><span class="ico b"><i class="fa-solid fa-box"></i></span><div><span>Item terjual</span><b><?= number_format($item) ?></b><small>Unit produk</small></div></div>
  <div class="kpi"><span class="ico a"><i class="fa-solid fa-chart-simple"></i></span><div><span>Rata-rata pesanan</span><b>Rp <?= rp($ring['rata']) ?></b><small>Per transaksi</small></div></div>
</div>

<div class="panel" style="margin-bottom:16px">
  <div class="panel-h"><div><h2>Grafik penjualan harian</h2><p>Omset per hari pada periode terpilih</p></div></div>
  <div class="panel-b"><div class="chart-box"><canvas id="cHarian"></canvas></div></div>
</div>

<div class="grid-2b">
  <div class="panel">
    <div class="panel-h"><div><h2>Produk terlaris</h2><p>Berdasarkan jumlah terjual</p></div></div>
    <div class="panel-b">
      <?php foreach ($topProduk as $n => $t): ?>
        <div class="stock-row" style="gap:14px">
          <span style="font-family:var(--font-d);font-size:22px;font-weight:900;color:var(--secondary);width:28px"><?= $n + 1 ?></span>
          <img class="pimg" style="width:44px;height:44px" src="<?= h(img_url('../', $t['image'])) ?>" alt="" onerror="this.onerror=null;this.src='../uploads/no-image.png'">
          <div style="flex:1;min-width:0"><div class="nm ellipsis"><?= h($t['name']) ?></div><div class="bar-h" style="margin-top:6px"><b style="width:<?= round($t['qty'] / $maksQty * 100) ?>%"></b></div></div>
          <div style="text-align:right"><b><?= (int) $t['qty'] ?> pcs</b><div class="hint" style="margin:0">Rp <?= rp($t['omset']) ?></div></div>
        </div>
      <?php endforeach; ?>
      <?php if (!$topProduk): ?><p class="muted" style="padding:24px 0;text-align:center">Belum ada penjualan pada periode ini.</p><?php endif; ?>
    </div>
  </div>

  <div style="display:grid;gap:16px;align-content:start">
    <div class="panel">
      <div class="panel-h"><div><h2>Per status</h2></div></div>
      <div class="panel-b flush tbl-wrap"><table class="tbl"><tbody>
        <?php foreach ($perStatus as $r): ?>
          <tr><td><span class="chip <?= $chip[$r['status']] ?? '' ?>"><?= h(ucfirst($r['status'])) ?></span></td><td class="t-center"><?= (int) $r['n'] ?> pesanan</td><td class="t-right"><b>Rp <?= rp($r['t']) ?></b></td></tr>
        <?php endforeach; ?>
        <?php if (!$perStatus): ?><tr><td class="muted t-center" style="padding:24px">Tidak ada data</td></tr><?php endif; ?>
      </tbody></table></div>
    </div>
    <div class="panel">
      <div class="panel-h"><div><h2>Metode pembayaran</h2></div></div>
      <div class="panel-b flush tbl-wrap"><table class="tbl"><tbody>
        <?php foreach ($perBayar as $r): ?>
          <tr><td><b><?= h($r['m']) ?></b></td><td class="t-center"><?= (int) $r['n'] ?>x</td><td class="t-right"><b>Rp <?= rp($r['t']) ?></b></td></tr>
        <?php endforeach; ?>
        <?php if (!$perBayar): ?><tr><td class="muted t-center" style="padding:24px">Tidak ada data</td></tr><?php endif; ?>
      </tbody></table></div>
    </div>
  </div>
</div>

<script>
Chart.defaults.color = '#8c8c8c';
Chart.defaults.font.family = 'Poppins';
var ctx = document.getElementById('cHarian').getContext('2d');
var g = ctx.createLinearGradient(0, 0, 0, 300);
g.addColorStop(0, 'rgba(232,40,26,.30)'); g.addColorStop(1, 'rgba(232,40,26,0)');
new Chart(ctx, {
  type: 'line',
  data: { labels: <?= json_encode($label) ?>, datasets: [{
    label: 'Omset (Rp)', data: <?= json_encode($dataOmset) ?>, borderColor: '#e8281a', borderWidth: 3, backgroundColor: g, fill: true, tension: .35,
    pointBackgroundColor: '#fff', pointBorderColor: '#e8281a', pointBorderWidth: 2, pointRadius: 3, pointHoverRadius: 6
  }]},
  options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false },
    tooltip: { callbacks: { label: function(c){ return 'Rp ' + Math.round(c.parsed.y).toLocaleString('id-ID'); } } } },
    scales: { x: { grid: { display: false }, ticks: { maxTicksLimit: 14 } }, y: { grid: { color: 'rgba(0,0,0,.06)' }, beginAtZero: true } } }
});
</script>
<?php include 'components/layout_bottom.php'; ?>
