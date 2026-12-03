<?php
require_once __DIR__ . '/components/boot.php';
$page_title = 'Analitik Penjualan';
$extra_head = '<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>';
include 'components/layout_top.php';

function qa($k, $sql) { $r = mysqli_query($k, $sql); return $r ? mysqli_fetch_all($r, MYSQLI_ASSOC) : []; }
require_once __DIR__ . '/../includes/retur_helper.php';
$ok = "status <> 'dibatalkan' AND NOT " . retur_sql_dikembalikan($koneksi, 'orders');   // retur yang dananya dikembalikan tidak dihitung

/* ---- seri waktu ---- */
$hari = []; for ($i = 29; $i >= 0; $i--) { $hari[date('Y-m-d', strtotime("-$i day"))] = [0, 0]; }
foreach (qa($koneksi, "SELECT DATE(created_at) d, SUM(total) t, COUNT(*) n FROM orders WHERE $ok AND created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY) GROUP BY DATE(created_at)") as $r) { if (isset($hari[$r['d']])) { $hari[$r['d']] = [(float) $r['t'], (int) $r['n']]; } }

$minggu = []; for ($i = 11; $i >= 0; $i--) { $minggu[date('o-W', strtotime("-$i week"))] = [0, 0, date('d M', strtotime('monday this week -' . $i . ' week'))]; }
foreach (qa($koneksi, "SELECT YEARWEEK(created_at,3) yw, SUM(total) t, COUNT(*) n FROM orders WHERE $ok AND created_at >= DATE_SUB(CURDATE(), INTERVAL 12 WEEK) GROUP BY YEARWEEK(created_at,3)") as $r) {
    $key = substr($r['yw'], 0, 4) . '-' . substr($r['yw'], 4, 2);
    if (isset($minggu[$key])) { $minggu[$key][0] = (float) $r['t']; $minggu[$key][1] = (int) $r['n']; }
}
$bulan = []; for ($i = 11; $i >= 0; $i--) { $bulan[date('Y-m', strtotime("first day of -$i month"))] = [0, 0]; }
foreach (qa($koneksi, "SELECT DATE_FORMAT(created_at,'%Y-%m') b, SUM(total) t, COUNT(*) n FROM orders WHERE $ok AND created_at >= DATE_SUB(DATE_FORMAT(CURDATE(),'%Y-%m-01'), INTERVAL 11 MONTH) GROUP BY b") as $r) { if (isset($bulan[$r['b']])) { $bulan[$r['b']] = [(float) $r['t'], (int) $r['n']]; } }

$seri = [
  'harian'   => ['label' => array_map(function ($d) { return date('d M', strtotime($d)); }, array_keys($hari)), 'omset' => array_column($hari, 0), 'n' => array_column($hari, 1)],
  'mingguan' => ['label' => array_column($minggu, 2), 'omset' => array_column($minggu, 0), 'n' => array_column($minggu, 1)],
  'bulanan'  => ['label' => array_map(function ($b) { return date('M Y', strtotime($b . '-01')); }, array_keys($bulan)), 'omset' => array_column($bulan, 0), 'n' => array_column($bulan, 1)],
];

/* ---- bulan ini vs bulan lalu (sampai tanggal yang sama) ---- */
$tgl = (int) date('j');
$ini  = qa($koneksi, "SELECT COALESCE(SUM(total),0) t, COUNT(*) n FROM orders WHERE $ok AND YEAR(created_at)=YEAR(CURDATE()) AND MONTH(created_at)=MONTH(CURDATE()) AND DAY(created_at)<=$tgl")[0];
$lalu = qa($koneksi, "SELECT COALESCE(SUM(total),0) t, COUNT(*) n FROM orders WHERE $ok AND DATE_FORMAT(created_at,'%Y-%m')=DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 MONTH),'%Y-%m') AND DAY(created_at)<=$tgl")[0];
function delta($a, $b) {
    if ((float) $b == 0) { return (float) $a > 0 ? ['+100%', 'up'] : ['-', '']; }
    $p = ($a - $b) / $b * 100;
    return [($p >= 0 ? '+' : '') . number_format($p, 1, ',', '.') . '%', $p >= 0 ? 'up' : 'dn'];
}
$dO = delta($ini['t'], $lalu['t']); $dN = delta($ini['n'], $lalu['n']);
$rI = $ini['n'] ? $ini['t'] / $ini['n'] : 0; $rL = $lalu['n'] ? $lalu['t'] / $lalu['n'] : 0; $dR = delta($rI, $rL);

/* ---- terlaris 30 hari ---- */
$topP = qa($koneksi, "SELECT p.name, SUM(oi.quantity) q, SUM(oi.quantity*oi.price) t FROM order_items oi JOIN orders o ON o.id=oi.order_id LEFT JOIN products p ON p.id=oi.product_id
   WHERE o.status <> 'dibatalkan' AND o.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) GROUP BY oi.product_id, p.name ORDER BY q DESC LIMIT 6");
$topK = qa($koneksi, "SELECT COALESCE(c.category_name,'Tanpa kategori') k, SUM(oi.quantity) q, SUM(oi.quantity*oi.price) t FROM order_items oi JOIN orders o ON o.id=oi.order_id LEFT JOIN products p ON p.id=oi.product_id LEFT JOIN categories c ON c.id=p.category_id
   WHERE o.status <> 'dibatalkan' AND o.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) GROUP BY k ORDER BY t DESC LIMIT 6");
?>
<div class="ad-head"><div><h1>Analitik penjualan</h1><p>Grafik harian, mingguan, bulanan, perbandingan dengan bulan lalu, serta produk dan kategori terlaris.</p></div>
  <div class="acts"><a class="btn btn-ghost" href="ekspor.php"><i class="fa-solid fa-file-export"></i> Ekspor</a></div></div>

<div class="grid-3">
  <div class="kpi"><span class="ico g"><i class="fa-solid fa-sack-dollar"></i></span><div><span>Omset bulan ini (s.d. tgl <?= $tgl ?>)</span><b>Rp <?= rp($ini['t']) ?></b><small>Bulan lalu: Rp <?= rp($lalu['t']) ?> <span class="delta <?= $dO[1] ?>"><?= $dO[0] ?></span></small></div></div>
  <div class="kpi"><span class="ico b"><i class="fa-solid fa-cart-shopping"></i></span><div><span>Pesanan</span><b><?= (int) $ini['n'] ?></b><small>Bulan lalu: <?= (int) $lalu['n'] ?> <span class="delta <?= $dN[1] ?>"><?= $dN[0] ?></span></small></div></div>
  <div class="kpi"><span class="ico a"><i class="fa-solid fa-receipt"></i></span><div><span>Rata-rata per pesanan</span><b>Rp <?= rp($rI) ?></b><small>Bulan lalu: Rp <?= rp($rL) ?> <span class="delta <?= $dR[1] ?>"><?= $dR[0] ?></span></small></div></div>
</div>

<div class="panel" style="margin-bottom:16px">
  <div class="panel-h"><div><h2>Tren penjualan</h2><p>Pesanan yang dibatalkan tidak dihitung</p></div>
    <div class="seg" id="seg"><button type="button" class="on" data-s="harian">Harian</button><button type="button" data-s="mingguan">Mingguan</button><button type="button" data-s="bulanan">Bulanan</button></div></div>
  <div class="panel-b"><div class="chart-box"><canvas id="cv"></canvas></div></div>
</div>

<div class="grid-2b">
  <div class="panel"><div class="panel-h"><div><h2>Produk terlaris</h2><p>30 hari terakhir</p></div></div><div class="panel-b">
    <?php $mx = 1; foreach ($topP as $t) { $mx = max($mx, (int) $t['q']); } foreach ($topP as $n => $t): ?>
      <div class="stock-row" style="gap:12px"><b style="width:22px"><?= $n + 1 ?></b><div style="flex:1;min-width:0"><div class="ellipsis nm"><?= h($t['name']) ?></div><div class="bar-h" style="margin-top:5px"><b style="width:<?= round($t['q'] / $mx * 100) ?>%"></b></div></div><div class="t-right"><b><?= (int) $t['q'] ?> pcs</b><div class="muted" style="font-size:12px">Rp <?= rp($t['t']) ?></div></div></div>
    <?php endforeach; if (!$topP): ?><p class="muted t-center" style="padding:20px">Belum ada penjualan.</p><?php endif; ?></div></div>
  <div class="panel"><div class="panel-h"><div><h2>Kategori terlaris</h2><p>30 hari terakhir</p></div></div><div class="panel-b">
    <?php $mk = 1; foreach ($topK as $t) { $mk = max($mk, (float) $t['t']); } foreach ($topK as $n => $t): ?>
      <div class="stock-row" style="gap:12px"><b style="width:22px"><?= $n + 1 ?></b><div style="flex:1;min-width:0"><div class="ellipsis nm"><?= h($t['k']) ?></div><div class="bar-h" style="margin-top:5px"><b style="width:<?= round($t['t'] / $mk * 100) ?>%"></b></div></div><div class="t-right"><b>Rp <?= rp($t['t']) ?></b><div class="muted" style="font-size:12px"><?= (int) $t['q'] ?> pcs</div></div></div>
    <?php endforeach; if (!$topK): ?><p class="muted t-center" style="padding:20px">Belum ada penjualan.</p><?php endif; ?></div></div>
</div>
<script>
var S=<?= json_encode($seri) ?>, ch=null;
function gambar(k){
  var d=S[k], ctx=document.getElementById('cv').getContext('2d');
  var g=ctx.createLinearGradient(0,0,0,300);g.addColorStop(0,'rgba(232,40,26,.28)');g.addColorStop(1,'rgba(232,40,26,0)');
  if(ch)ch.destroy();
  ch=new Chart(ctx,{type:'line',data:{labels:d.label,datasets:[
    {label:'Omset (Rp)',data:d.omset,borderColor:'#e8281a',backgroundColor:g,fill:true,tension:.35,borderWidth:3,pointRadius:3,yAxisID:'y'},
    {label:'Pesanan',data:d.n,borderColor:'#2457e6',borderDash:[5,4],tension:.35,borderWidth:2,pointRadius:2,yAxisID:'y2'}]},
    options:{responsive:true,maintainAspectRatio:false,interaction:{mode:'index',intersect:false},
      scales:{y:{grid:{color:'rgba(128,128,128,.15)'}},y2:{position:'right',grid:{display:false},ticks:{precision:0}},x:{grid:{display:false}}},
      plugins:{legend:{position:'bottom',labels:{usePointStyle:true}}}}});
}
gambar('harian');
document.querySelectorAll('#seg button').forEach(function(b){b.onclick=function(){document.querySelectorAll('#seg button').forEach(function(x){x.classList.remove('on')});b.classList.add('on');gambar(b.dataset.s)}});
</script>
<?php include 'components/layout_bottom.php'; ?>
