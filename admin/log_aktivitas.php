<?php
require_once __DIR__ . '/components/boot.php';
$page_title = 'Log Aktivitas';
include 'components/layout_top.php';

$q = trim($_GET['q'] ?? '');
$u = (int) ($_GET['u'] ?? 0);
$hal = max(1, (int) ($_GET['h'] ?? 1));
$per = 40;
$where = "1=1"; $types = ''; $par = [];
if ($q !== '') { $where .= " AND (aksi LIKE ? OR detail LIKE ? OR user_name LIKE ?)"; $types .= 'sss'; array_push($par, "%$q%", "%$q%", "%$q%"); }
if ($u > 0) { $where .= " AND user_id = ?"; $types .= 'i'; $par[] = $u; }

$st = mysqli_prepare($koneksi, "SELECT COUNT(*) FROM admin_logs WHERE $where");
if ($par) { mysqli_stmt_bind_param($st, $types, ...$par); }
mysqli_stmt_execute($st);
$total = (int) mysqli_fetch_row(mysqli_stmt_get_result($st))[0];
mysqli_stmt_close($st);

$off = ($hal - 1) * $per;
$st = mysqli_prepare($koneksi, "SELECT * FROM admin_logs WHERE $where ORDER BY id DESC LIMIT $per OFFSET $off");
if ($par) { mysqli_stmt_bind_param($st, $types, ...$par); }
mysqli_stmt_execute($st);
$rows = mysqli_fetch_all(mysqli_stmt_get_result($st), MYSQLI_ASSOC);
mysqli_stmt_close($st);
$staf = mysqli_fetch_all(mysqli_query($koneksi, "SELECT DISTINCT user_id, user_name FROM admin_logs WHERE user_id IS NOT NULL ORDER BY user_name"), MYSQLI_ASSOC);
$hal_max = max(1, (int) ceil($total / $per));
?>
<div class="ad-head"><div><h1>Log aktivitas admin</h1><p>Siapa mengubah apa dan kapan. Aksi baru dari fitur tambahan tercatat otomatis.</p></div></div>
<form method="GET" class="toolbar">
  <input class="input" type="search" name="q" value="<?= h($q) ?>" placeholder="Cari aksi atau detail">
  <select class="select" name="u" onchange="this.form.submit()"><option value="0">Semua staf</option><?php foreach ($staf as $s): ?><option value="<?= (int) $s['user_id'] ?>" <?= $u === (int) $s['user_id'] ? 'selected' : '' ?>><?= h($s['user_name']) ?></option><?php endforeach; ?></select>
  <button class="btn btn-ghost">Cari</button>
</form>
<div class="panel"><div class="tbl-wrap"><table class="tbl">
  <thead><tr><th>Waktu</th><th>Staf</th><th>Aksi</th><th>Detail</th><th>IP</th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td style="white-space:nowrap;font-size:13px"><?= h(date('d M Y H:i:s', strtotime($r['created_at']))) ?></td><td><b><?= h($r['user_name']) ?></b></td><td><span class="chip chip-blue"><?= h($r['aksi']) ?></span></td><td style="font-size:13px"><?= h($r['detail']) ?></td><td class="muted" style="font-size:12px"><?= h($r['ip']) ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="5" class="t-center muted" style="padding:40px">Belum ada aktivitas tercatat.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?php if ($hal_max > 1): ?><div class="toolbar" style="justify-content:center;margin-top:16px">
  <?php if ($hal > 1): ?><a class="btn btn-ghost btn-sm" href="?q=<?= urlencode($q) ?>&u=<?= $u ?>&h=<?= $hal - 1 ?>">&laquo; Baru</a><?php endif; ?>
  <span class="muted">Halaman <?= $hal ?> / <?= $hal_max ?></span>
  <?php if ($hal < $hal_max): ?><a class="btn btn-ghost btn-sm" href="?q=<?= urlencode($q) ?>&u=<?= $u ?>&h=<?= $hal + 1 ?>">Lama &raquo;</a><?php endif; ?>
</div><?php endif; ?>
<?php include 'components/layout_bottom.php'; ?>
