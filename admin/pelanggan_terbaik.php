<?php
require_once __DIR__ . '/components/boot.php';
$page_title = 'Pelanggan Terbaik';
include 'components/layout_top.php';

$per = $_GET['p'] ?? 'semua';
$cari = trim($_GET['q'] ?? '');
$w = "o.status <> 'dibatalkan'";
if ($per === '30') { $w .= " AND o.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"; }
elseif ($per === 'tahun') { $w .= " AND YEAR(o.created_at) = YEAR(CURDATE())"; }
else { $per = 'semua'; }

$sql = "SELECT u.id, u.name, u.nama_lengkap, u.email, u.no_telepon, u.foto,
               COUNT(o.id) AS jml, COALESCE(SUM(o.total),0) AS belanja, MAX(o.created_at) AS terakhir
        FROM users u JOIN orders o ON o.user_id = u.id AND $w
        WHERE u.role = 'customer'";
$types = ''; $par = [];
if ($cari !== '') { $sql .= " AND (u.name LIKE ? OR u.nama_lengkap LIKE ? OR u.email LIKE ? OR u.username LIKE ?)"; $types = 'ssss'; $par = array_fill(0, 4, "%$cari%"); }
$sql .= " GROUP BY u.id, u.name, u.nama_lengkap, u.email, u.no_telepon, u.foto ORDER BY belanja DESC LIMIT 100";
$st = mysqli_prepare($koneksi, $sql);
if ($par) { mysqli_stmt_bind_param($st, $types, ...$par); }
mysqli_stmt_execute($st);
$rows = mysqli_fetch_all(mysqli_stmt_get_result($st), MYSQLI_ASSOC);
mysqli_stmt_close($st);
$totalB = 0; foreach ($rows as $r) { $totalB += (float) $r['belanja']; }
$medal = ['#d4a017', '#9aa0a6', '#b8733a'];
?>
<div class="ad-head"><div><h1>Pelanggan terbaik</h1><p>Pembeli dengan total belanja terbanyak (pesanan yang dibatalkan tidak dihitung).</p></div>
  <div class="acts"><a class="btn btn-ghost" href="ekspor.php?jenis=pelanggan"><i class="fa-solid fa-file-export"></i> Ekspor</a></div></div>
<form method="GET" class="toolbar">
  <select class="select" name="p" onchange="this.form.submit()"><option value="semua" <?= $per === 'semua' ? 'selected' : '' ?>>Sepanjang waktu</option><option value="tahun" <?= $per === 'tahun' ? 'selected' : '' ?>>Tahun ini</option><option value="30" <?= $per === '30' ? 'selected' : '' ?>>30 hari terakhir</option></select>
  <input class="input" type="search" name="q" value="<?= h($cari) ?>" placeholder="Cari nama / email"><button class="btn btn-ghost">Cari</button>
</form>
<div class="panel"><div class="tbl-wrap"><table class="tbl">
  <thead><tr><th style="width:60px">#</th><th>Pelanggan</th><th class="t-center">Pesanan</th><th class="t-right">Total belanja</th><th class="t-right">Rata-rata</th><th>Terakhir belanja</th><th>Kontak</th></tr></thead><tbody>
  <?php foreach ($rows as $n => $r): $nm = $r['nama_lengkap'] ?: $r['name']; ?>
    <tr>
      <td><?php if ($n < 3): ?><i class="fa-solid fa-crown" style="color:<?= $medal[$n] ?>;font-size:18px"></i><?php else: ?><b><?= $n + 1 ?></b><?php endif; ?></td>
      <td><b><?= h($nm) ?></b><div class="muted" style="font-size:12px"><?= h($r['email']) ?></div></td>
      <td class="t-center"><?= (int) $r['jml'] ?></td>
      <td class="t-right"><b>Rp <?= rp($r['belanja']) ?></b><div class="bar-h" style="margin-top:4px"><b style="width:<?= $totalB > 0 ? round($r['belanja'] / $totalB * 100) : 0 ?>%"></b></div></td>
      <td class="t-right">Rp <?= rp($r['jml'] ? $r['belanja'] / $r['jml'] : 0) ?></td>
      <td style="font-size:13px"><?= h(waktu_lalu($r['terakhir'])) ?></td>
      <td><?php $tl = tel_link($r['no_telepon']); if ($tl && strlen($tl) > 6): ?><a class="btn btn-ghost btn-sm" target="_blank" href="https://wa.me/<?= h(ltrim($tl, '+')) ?>"><i class="fa-brands fa-whatsapp"></i> Chat</a><?php else: ?><span class="muted">-</span><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="7" class="t-center muted" style="padding:40px">Belum ada data pembelian.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?php include 'components/layout_bottom.php'; ?>
