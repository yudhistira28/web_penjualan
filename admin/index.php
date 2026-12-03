<?php
$page_title = 'Dashboard';
$extra_head = '<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>';
include 'components/layout_top.php';
require_once __DIR__ . '/../includes/retur_helper.php';
// pesanan yang dananya sudah dikembalikan lewat retur tidak dihitung sebagai pendapatan
$nr  = 'NOT ' . retur_sql_dikembalikan($koneksi, 'orders');
$nro = 'NOT ' . retur_sql_dikembalikan($koneksi, 'o');

/* ========================= STATISTIK ========================= */
$totalProduk     = (int) mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) AS total FROM products"))['total'];
$totalOrder      = (int) mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) AS total FROM orders WHERE status <> 'dibatalkan'"))['total'];
$totalPendapatan = (float) (mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT SUM(total) AS total FROM orders WHERE status <> 'dibatalkan' AND $nr"))['total'] ?? 0);
$totalUser       = (int) mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) AS total FROM users WHERE role='customer'"))['total'];

$bulanIni = date('Y-m');
$pendapatanBulan = (float) (mysqli_fetch_assoc(mysqli_query($koneksi, "
    SELECT SUM(total) AS total FROM orders WHERE status <> 'dibatalkan' AND $nr AND DATE_FORMAT(created_at,'%Y-%m')='$bulanIni'
"))['total'] ?? 0);

/* STATUS */
function hitung_status($koneksi, $s)
{
    return (int) mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) AS n FROM orders WHERE status='$s'"))['n'];
}
$pending  = hitung_status($koneksi, 'pending');
$diproses = hitung_status($koneksi, 'diproses');
$dikirim  = hitung_status($koneksi, 'dikirim');
$selesai  = hitung_status($koneksi, 'selesai');

/* PENDAPATAN BULANAN (satu query) */
$pendapatanBulanan = array_fill(0, 12, 0);
$rsBln = mysqli_query($koneksi, "
    SELECT MONTH(created_at) AS m, SUM(total) AS t
    FROM orders WHERE status <> 'dibatalkan' AND $nr AND YEAR(created_at) = YEAR(CURDATE())
    GROUP BY MONTH(created_at)
");
while ($b = mysqli_fetch_assoc($rsBln)) {
    $pendapatanBulanan[(int) $b['m'] - 1] = (float) $b['t'];
}

/* RINGKAS HARI INI + EKSTRA */
ensure_reviews_table($koneksi);
$hariIni = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) AS n, COALESCE(SUM(total),0) AS t FROM orders WHERE status <> 'dibatalkan' AND $nr AND DATE(created_at) = CURDATE()"));
$stokHabis = (int) mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) AS n FROM products WHERE stock <= 0"))['n'];
$rt = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COALESCE(AVG(rating),0) AS a, COUNT(*) AS n FROM product_reviews WHERE status = 'tampil'"));
$topProduk = mysqli_fetch_all(mysqli_query($koneksi, "
    SELECT p.name, p.image, SUM(oi.quantity) AS qty
    FROM order_items oi JOIN orders o ON o.id = oi.order_id LEFT JOIN products p ON p.id = oi.product_id
    WHERE o.status <> 'pending'
    GROUP BY oi.product_id, p.name, p.image ORDER BY qty DESC LIMIT 5
"), MYSQLI_ASSOC);
$maksQty = 1; foreach ($topProduk as $t) { $maksQty = max($maksQty, (int) $t['qty']); }
$ulasanBaru = mysqli_fetch_all(mysqli_query($koneksi, "
    SELECT r.rating, r.comment, r.created_at, p.name AS produk, u.nama_lengkap, u.name, u.username
    FROM product_reviews r LEFT JOIN products p ON p.id = r.product_id LEFT JOIN users u ON u.id = r.user_id
    ORDER BY r.id DESC LIMIT 4
"), MYSQLI_ASSOC);

/* PERLU TINDAKAN */
$perluVerif = (int) mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) AS n FROM orders WHERE payment_status = 'menunggu_verifikasi' AND status <> 'dibatalkan'"))['n'];
$perluKirim = (int) mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) AS n FROM orders WHERE status = 'diproses'"))['n'];
$belumBayar = (int) mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) AS n FROM orders WHERE status = 'pending' AND payment_status = 'pending' AND UPPER(payment_method) NOT LIKE 'COD%'"))['n'];
$stokMenipisN = (int) mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) AS n FROM products WHERE stock > 0 AND stock <= COALESCE(stock_min,5)"))['n'];

/* PERBANDINGAN BULAN LALU (sampai tanggal yang sama) + PELANGGAN TERBAIK */
$tglHariIni = (int) date('j');
$cmpIni  = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COALESCE(SUM(total),0) AS t FROM orders WHERE status <> 'dibatalkan' AND $nr AND YEAR(created_at)=YEAR(CURDATE()) AND MONTH(created_at)=MONTH(CURDATE()) AND DAY(created_at)<=$tglHariIni"));
$cmpLalu = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COALESCE(SUM(total),0) AS t FROM orders WHERE status <> 'dibatalkan' AND $nr AND DATE_FORMAT(created_at,'%Y-%m')=DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 MONTH),'%Y-%m') AND DAY(created_at)<=$tglHariIni"));
$cmpPct  = (float) $cmpLalu['t'] > 0 ? (($cmpIni['t'] - $cmpLalu['t']) / $cmpLalu['t'] * 100) : null;
$pelTop  = mysqli_fetch_all(mysqli_query($koneksi, "SELECT COALESCE(NULLIF(u.nama_lengkap,''), u.name) AS nm, COUNT(o.id) AS jml, SUM(o.total) AS belanja FROM orders o JOIN users u ON u.id=o.user_id WHERE o.status <> 'dibatalkan' AND $nro GROUP BY u.id, nm ORDER BY belanja DESC LIMIT 5"), MYSQLI_ASSOC);

/* ORDER TERBARU */
$orderTerbaru = mysqli_query($koneksi, "
    SELECT o.*, u.name FROM orders o
    LEFT JOIN users u ON o.user_id = u.id
    ORDER BY o.id DESC LIMIT 5
");

/* STOK MENIPIS */
$produkStokMenipis = mysqli_query($koneksi, "SELECT * FROM products WHERE stock <= COALESCE(stock_min,5) ORDER BY stock ASC LIMIT 10");

$chipStatus = ['pending' => 'chip-amber', 'diproses' => 'chip-blue', 'dikirim' => 'chip-orange', 'selesai' => 'chip-green'];
?>
<div class="ad-head">
  <div>
    <h1>Dashboard</h1>
    <p>Ikhtisar performa toko: penjualan, inventaris, dan aktivitas pelanggan terkini.</p>
  </div>
  <div class="acts">
    <a href="kelola_produk.php" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Tambah produk</a>
  </div>
</div>

<?php if (($_GET['akses'] ?? '') === 'ditolak'): ?>
<div class="panel" style="margin-bottom:16px;border-left:5px solid var(--red)"><div class="panel-b"><b>Akses ditolak.</b> Peran Anda tidak boleh membuka halaman tadi.</div></div>
<?php endif; ?>
<?php if ($stokMenipisN + $stokHabis > 0): ?>
<div class="panel" style="margin-bottom:16px;background:var(--red-soft);border-left:5px solid var(--red)">
  <div class="panel-b" style="display:flex;align-items:center;gap:14px;flex-wrap:wrap">
    <i class="fa-solid fa-triangle-exclamation" style="font-size:26px;color:var(--red)"></i>
    <div style="flex:1;min-width:200px"><b><?= $stokMenipisN ?> produk stok menipis<?= $stokHabis ? ' &middot; ' . $stokHabis . ' habis' : '' ?></b><div class="muted" style="font-size:13px">Segera restok agar tidak kehilangan penjualan.</div></div>
    <a href="stok_menipis.php" class="btn btn-primary btn-sm"><i class="fa-solid fa-plus"></i> Tambah stok</a>
  </div>
</div>
<?php endif; ?>
<div class="kpi-grid">
  <div class="kpi"><span class="ico o"><i class="fa-solid fa-box-open"></i></span><div><span>Produk</span><b><?= number_format($totalProduk) ?></b><small>Item terdaftar</small></div></div>
  <div class="kpi"><span class="ico b"><i class="fa-solid fa-cart-shopping"></i></span><div><span>Pesanan</span><b><?= number_format($totalOrder) ?></b><small>Transaksi masuk</small></div></div>
  <div class="kpi"><span class="ico g"><i class="fa-solid fa-sack-dollar"></i></span><div><span>Total omset</span><b>Rp <?= rp($totalPendapatan) ?></b><small>Akumulasi keseluruhan</small></div></div>
  <div class="kpi"><span class="ico a"><i class="fa-solid fa-users"></i></span><div><span>Pelanggan</span><b><?= number_format($totalUser) ?></b><small>User terdaftar</small></div></div>
  <div class="kpi"><span class="ico o"><i class="fa-solid fa-calendar-check"></i></span><div><span>Bulan ini</span><b>Rp <?= rp($pendapatanBulan) ?></b><small><?php if ($cmpPct === null): ?>Belum ada pembanding<?php else: ?><span class="delta <?= $cmpPct >= 0 ? 'up' : 'dn' ?>"><?= ($cmpPct >= 0 ? '+' : '') . number_format($cmpPct, 1, ',', '.') ?>%</span> vs bulan lalu<?php endif; ?></small></div></div>
</div>

<div class="stat-strip">
  <div class="stat-cell" style="border-left-color:#D98A00"><div><span>Pending</span><b><?= $pending ?></b></div><i class="fa-solid fa-clock" style="color:#D98A00;font-size:22px"></i></div>
  <div class="stat-cell" style="border-left-color:var(--blue)"><div><span>Dikemas</span><b><?= $diproses ?></b></div><i class="fa-solid fa-box" style="color:var(--blue);font-size:22px"></i></div>
  <div class="stat-cell" style="border-left-color:var(--primary)"><div><span>Dikirim</span><b><?= $dikirim ?></b></div><i class="fa-solid fa-truck-fast" style="color:var(--ink);font-size:22px"></i></div>
  <div class="stat-cell" style="border-left-color:var(--green)"><div><span>Selesai</span><b><?= $selesai ?></b></div><i class="fa-solid fa-circle-check" style="color:var(--green);font-size:22px"></i></div>
</div>

<div class="mini-grid">
  <a class="kpi" href="orders.php?bayar=verif"><span class="ico b"><i class="fa-solid fa-receipt"></i></span><div><span>Perlu verifikasi bayar</span><b><?= $perluVerif ?> pesanan</b><small>Bukti transfer menunggu</small></div></a>
  <a class="kpi" href="kelola_pesanan.php"><span class="ico o"><i class="fa-solid fa-truck-fast"></i></span><div><span>Siap dikirim</span><b><?= $perluKirim ?> pesanan</b><small><?= $belumBayar ?> belum dibayar</small></div></a>
  <a class="kpi" href="laporan_stok.php"><span class="ico a"><i class="fa-solid fa-triangle-exclamation"></i></span><div><span>Stok menipis</span><b><?= $stokMenipisN ?> produk</b><small>Lihat laporan stok</small></div></a>
  <div class="kpi"><span class="ico o"><i class="fa-solid fa-sun"></i></span><div><span>Hari ini</span><b><?= (int) $hariIni['n'] ?> pesanan</b><small>Rp <?= rp($hariIni['t']) ?></small></div></div>
  <div class="kpi"><span class="ico b"><i class="fa-solid fa-ban"></i></span><div><span>Stok habis</span><b><?= $stokHabis ?> produk</b><small><a href="inventori.php?f=habis" style="color:var(--primary);font-weight:600">Lihat inventori</a></small></div></div>
  <div class="kpi"><span class="ico a"><i class="fa-solid fa-star"></i></span><div><span>Rating toko</span><b><?= number_format((float) $rt['a'], 1) ?> / 5</b><small><?= (int) $rt['n'] ?> ulasan</small></div></div>
  <div class="kpi"><span class="ico g"><i class="fa-solid fa-chart-line"></i></span><div><span>Laporan</span><b>Lengkap</b><small><a href="laporan.php" style="color:var(--primary);font-weight:600">Buka laporan penjualan</a></small></div></div>
</div>

<div class="grid-2">
  <div class="panel">
    <div class="panel-h"><div><h2>Tren pendapatan</h2><p>Omset penjualan tahun <?= date('Y') ?></p></div></div>
    <div class="panel-b"><div class="chart-box"><canvas id="chartPendapatan"></canvas></div></div>
  </div>
  <div class="panel">
    <div class="panel-h"><div><h2>Distribusi status</h2><p>Rasio pesanan</p></div></div>
    <div class="panel-b"><div class="chart-box"><canvas id="chartStatus"></canvas></div></div>
  </div>
</div>

<div class="grid-2b">
  <div class="panel">
    <div class="panel-h"><div><h2>Transaksi terbaru</h2><p>5 pesanan paling akhir masuk</p></div><a href="orders.php" class="btn btn-ghost btn-sm">Lihat semua</a></div>
    <div class="panel-b flush tbl-wrap">
      <table class="tbl">
        <thead><tr><th>ID</th><th>Pelanggan</th><th>Status</th><th class="t-right">Total</th></tr></thead>
        <tbody>
        <?php while ($o = mysqli_fetch_assoc($orderTerbaru)): ?>
          <tr>
            <td><b>#<?= (int) $o['id'] ?></b></td>
            <td><?= h($o['name']) ?></td>
            <td><span class="chip <?= $chipStatus[$o['status']] ?? '' ?>"><?= h(ucfirst($o['status'])) ?></span></td>
            <td class="t-right"><b>Rp <?= rp($o['total']) ?></b></td>
          </tr>
        <?php endwhile; ?>
        <?php if ($totalOrder == 0): ?><tr><td colspan="4" class="t-center muted" style="padding:30px">Belum ada transaksi</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="panel">
    <div class="panel-h"><div><h2>Stok kritis</h2><p>Ambang batas &lt; 5 unit</p></div></div>
    <div class="panel-b">
      <?php while ($p = mysqli_fetch_assoc($produkStokMenipis)): ?>
        <div class="stock-row">
          <div><div class="nm"><?= h($p['name']) ?></div><div class="hint">Perlu diisi ulang</div></div>
          <span class="chip chip-red"><?= (int) $p['stock'] ?> unit</span>
        </div>
      <?php endwhile; ?>
      <?php if (mysqli_num_rows($produkStokMenipis) == 0): ?>
        <div class="empty" style="padding:30px 0"><div class="empty-ico" style="width:60px;height:60px;font-size:24px"><i class="fa-solid fa-check"></i></div><p style="margin:0">Semua stok produk aman dan mencukupi</p></div>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="grid-2b" style="margin-top:16px">
  <div class="panel">
    <div class="panel-h"><div><h2>Produk terlaris</h2><p>Dari pesanan yang sudah diproses</p></div><a href="laporan.php" class="btn btn-ghost btn-sm">Laporan</a></div>
    <div class="panel-b">
      <?php foreach ($topProduk as $n => $t): ?>
        <div class="stock-row" style="gap:14px">
          <span style="font-family:var(--font-d);font-size:22px;font-weight:900;color:var(--secondary);width:26px"><?= $n + 1 ?></span>
          <img class="pimg" style="width:42px;height:42px" src="<?= h(img_url('../', $t['image'])) ?>" alt="" onerror="this.onerror=null;this.src='../uploads/no-image.png'">
          <div style="flex:1;min-width:0"><div class="ellipsis nm"><?= h($t['name']) ?></div><div class="bar-h" style="margin-top:6px"><b style="width:<?= round($t['qty'] / $maksQty * 100) ?>%"></b></div></div>
          <b><?= (int) $t['qty'] ?> pcs</b>
        </div>
      <?php endforeach; ?>
      <?php if (!$topProduk): ?><p class="muted" style="text-align:center;padding:24px 0">Belum ada penjualan.</p><?php endif; ?>
    </div>
  </div>
  <div class="panel">
    <div class="panel-h"><div><h2>Ulasan terbaru</h2><p>Suara pembeli</p></div><a href="ulasan.php" class="btn btn-ghost btn-sm">Semua</a></div>
    <div class="panel-b">
      <ul class="act-feed">
        <?php foreach ($ulasanBaru as $u): $nm = $u['nama_lengkap'] ?: ($u['name'] ?: $u['username']); ?>
          <li><i class="fa-solid fa-star"></i><div><b><?= h($nm) ?></b> &bull; <?= stars_html($u['rating']) ?><small><?= h($u['produk']) ?></small><?= trim((string) $u['comment']) !== '' ? '<div style="margin-top:2px">' . h(mb_strimwidth($u['comment'], 0, 90, '...')) . '</div>' : '' ?></div></li>
        <?php endforeach; ?>
        <?php if (!$ulasanBaru): ?><li style="justify-content:center;color:var(--ink-3)">Belum ada ulasan.</li><?php endif; ?>
      </ul>
    </div>
  </div>
</div>

<div class="panel" style="margin-top:16px">
  <div class="panel-h"><div><h2>Pelanggan terbaik</h2><p>Total belanja terbanyak</p></div><a href="pelanggan_terbaik.php" class="btn btn-ghost btn-sm">Lihat semua</a></div>
  <div class="panel-b">
    <?php foreach ($pelTop as $n => $pt): ?>
      <div class="stock-row"><div><div class="nm"><?= ($n === 0 ? '<i class="fa-solid fa-crown" style="color:#d4a017"></i> ' : '') . h($pt['nm']) ?></div><div class="hint"><?= (int) $pt['jml'] ?> pesanan</div></div><b>Rp <?= rp($pt['belanja']) ?></b></div>
    <?php endforeach; ?>
    <?php if (!$pelTop): ?><p class="muted t-center" style="padding:20px">Belum ada pembelian.</p><?php endif; ?>
  </div>
</div>

<script>
Chart.defaults.color = '#8c8c8c';
Chart.defaults.font.family = 'Poppins';

var ctx = document.getElementById('chartPendapatan').getContext('2d');
var grad = ctx.createLinearGradient(0, 0, 0, 300);
grad.addColorStop(0, 'rgba(232,40,26,0.28)');
grad.addColorStop(1, 'rgba(232,40,26,0)');
new Chart(ctx, {
  type: 'line',
  data: {
    labels: ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'],
    datasets: [{
      label: 'Pendapatan (Rp)',
      data: [<?= implode(',', $pendapatanBulanan) ?>],
      borderColor: '#e8281a', borderWidth: 3, backgroundColor: grad, fill: true, tension: 0.4,
      pointBackgroundColor: '#fff', pointBorderColor: '#e8281a', pointBorderWidth: 2, pointRadius: 3.5, pointHoverRadius: 6
    }]
  },
  options: {
    responsive: true, maintainAspectRatio: false,
    plugins: { legend: { display: false } },
    scales: {
      x: { grid: { display: false }, ticks: { color: '#999', font: { size: 11 } } },
      y: { grid: { color: 'rgba(0,0,0,0.06)' }, ticks: { color: '#999', font: { size: 11 } } }
    }
  }
});

new Chart(document.getElementById('chartStatus').getContext('2d'), {
  type: 'doughnut',
  data: {
    labels: ['Pending','Dikemas','Dikirim','Selesai'],
    datasets: [{ data: [<?= $pending ?>, <?= $diproses ?>, <?= $dikirim ?>, <?= $selesai ?>],
      backgroundColor: ['#f6a623','#2457e6','#e8281a','#2d6a4f'], borderWidth: 3, borderColor: '#ffffff', hoverOffset: 8 }]
  },
  options: {
    responsive: true, maintainAspectRatio: false, cutout: '72%',
    plugins: { legend: { position: 'bottom', labels: { padding: 16, usePointStyle: true, pointStyle: 'circle', font: { size: 12 } } } }
  }
});
</script>
<?php include 'components/layout_bottom.php'; ?>
