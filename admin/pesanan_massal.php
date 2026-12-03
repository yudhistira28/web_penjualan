<?php
require_once __DIR__ . '/components/boot.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok($_POST['csrf'] ?? '')) {
    $ids    = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));
    $status = $_POST['status'] ?? '';
    $kurir  = mb_substr(trim($_POST['kurir'] ?? ''), 0, 40);
    $ok = 0; $gagal = [];
    if (!$ids) {
        flash_set('err', 'Pilih minimal satu pesanan.');
    } elseif ($status === 'batal') {
        foreach ($ids as $id) {
            [$b, $m] = pesanan_batalkan($koneksi, $id, 'Dibatalkan oleh admin (massal)', ['pending', 'diproses', 'dikirim']);
            if ($b) { $ok++; } else { $gagal[] = "#$id"; }
        }
        admin_log($koneksi, 'Batalkan pesanan massal', implode(',', $ids));
        flash_set($ok ? 'ok' : 'err', "$ok pesanan dibatalkan." . ($gagal ? ' Gagal: ' . implode(', ', $gagal) : ''));
    } elseif (in_array($status, ['diproses', 'dikirim', 'selesai'], true)) {
        foreach ($ids as $id) {
            $o = pesanan_ambil($koneksi, $id);
            if (!$o) { $gagal[] = "#$id"; continue; }
            $lunas = in_array($o['payment_status'], ['lunas', 'paid'], true);
            if (in_array($status, ['diproses', 'dikirim'], true) && !is_cod($o['payment_method']) && !$lunas) { $gagal[] = "#$id (belum lunas)"; continue; }
            [$b, $m] = pesanan_ubah_status($koneksi, $id, $status, ['courier' => $kurir, 'resi' => '']);
            if ($b) { $ok++; } else { $gagal[] = "#$id"; }
        }
        admin_log($koneksi, 'Ubah status massal', "$status: " . implode(',', $ids));
        flash_set($ok ? 'ok' : 'err', "$ok pesanan diubah ke $status." . ($gagal ? ' Dilewati: ' . implode(', ', $gagal) : ''));
    } else {
        flash_set('err', 'Pilih status tujuan.');
    }
    header('Location: pesanan_massal.php?f=' . urlencode($_POST['f'] ?? 'diproses'));
    exit();
}

$page_title = 'Pesanan Massal';
include 'components/layout_top.php';
$f = $_GET['f'] ?? 'diproses';
if (!in_array($f, ['pending', 'diproses', 'dikirim', 'selesai', 'dibatalkan', 'semua'], true)) { $f = 'diproses'; }
$cari = trim($_GET['q'] ?? '');
$sql = "SELECT id, customer_name, phone, total, status, payment_status, payment_method, created_at FROM orders WHERE 1=1";
$types = ''; $par = [];
if ($f !== 'semua') { $sql .= " AND status = ?"; $types .= 's'; $par[] = $f; }
if ($cari !== '') { $sql .= " AND (customer_name LIKE ? OR phone LIKE ? OR id = ?)"; $types .= 'ssi'; $par[] = "%$cari%"; $par[] = "%$cari%"; $par[] = (int) ltrim($cari, '#'); }
$sql .= " ORDER BY id DESC LIMIT 200";
$st = mysqli_prepare($koneksi, $sql);
if ($par) { mysqli_stmt_bind_param($st, $types, ...$par); }
mysqli_stmt_execute($st);
$rows = mysqli_fetch_all(mysqli_stmt_get_result($st), MYSQLI_ASSOC);
mysqli_stmt_close($st);
$chip = ['pending' => 'chip-amber', 'diproses' => 'chip-blue', 'dikirim' => 'chip-orange', 'selesai' => 'chip-green', 'dibatalkan' => 'chip-red'];
?>
<div class="ad-head"><div><h1>Kelola pesanan massal</h1><p>Pilih banyak pesanan, lalu ubah status atau cetak label sekaligus.</p></div></div>
<form method="GET" class="toolbar">
  <select class="select" name="f" onchange="this.form.submit()">
    <?php foreach (['semua' => 'Semua status', 'pending' => 'Pending', 'diproses' => 'Diproses', 'dikirim' => 'Dikirim', 'selesai' => 'Selesai', 'dibatalkan' => 'Dibatalkan'] as $k => $v): ?>
      <option value="<?= $k ?>" <?= $f === $k ? 'selected' : '' ?>><?= $v ?></option>
    <?php endforeach; ?>
  </select>
  <input class="input" type="search" name="q" value="<?= h($cari) ?>" placeholder="Nama, telepon, atau no. pesanan">
  <button class="btn btn-ghost">Cari</button>
</form>
<form method="POST" id="fm" class="panel">
  <?= csrf_field() ?><input type="hidden" name="f" value="<?= h($f) ?>">
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th style="width:44px"><input type="checkbox" id="all"></th><th>Pesanan</th><th>Pelanggan</th><th>Pembayaran</th><th>Status</th><th class="t-right">Total</th></tr></thead><tbody>
    <?php foreach ($rows as $o): ?>
      <tr>
        <td><input type="checkbox" class="pc" name="ids[]" value="<?= (int) $o['id'] ?>"></td>
        <td><a href="detail_order.php?id=<?= (int) $o['id'] ?>"><b>#<?= (int) $o['id'] ?></b></a><div class="muted" style="font-size:12px"><?= h(date('d M Y H:i', strtotime($o['created_at']))) ?></div></td>
        <td><?= h($o['customer_name']) ?><div class="muted" style="font-size:12px"><?= h($o['phone']) ?></div></td>
        <td><?= h(strtoupper((string) $o['payment_method'])) ?><div class="muted" style="font-size:12px"><?= h($o['payment_status']) ?></div></td>
        <td><span class="chip <?= $chip[$o['status']] ?? '' ?>"><?= h(ucfirst($o['status'])) ?></span></td>
        <td class="t-right"><b>Rp <?= rp($o['total']) ?></b></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="t-center muted" style="padding:40px">Tidak ada pesanan.</td></tr><?php endif; ?>
  </tbody></table></div>
  <div class="sticky-act">
    <b id="cnt">0 dipilih</b>
    <select class="select" name="status" style="height:40px"><option value="">Ubah status ke...</option><option value="diproses">Diproses</option><option value="dikirim">Dikirim</option><option value="selesai">Selesai</option><option value="batal">Batalkan pesanan</option></select>
    <input class="input" name="kurir" placeholder="Kurir (untuk Dikirim)" style="height:40px;width:170px">
    <button type="submit" class="btn btn-primary" id="go">Terapkan</button>
    <button type="button" class="btn btn-ghost" id="lbl"><i class="fa-solid fa-print"></i> Cetak label</button>
  </div>
</form>
<script>
var cs=function(){return [].slice.call(document.querySelectorAll('.pc:checked'))};
function upd(){document.getElementById('cnt').textContent=cs().length+' dipilih'}
document.getElementById('all').onclick=function(){var v=this.checked;document.querySelectorAll('.pc').forEach(function(c){c.checked=v});upd()};
document.querySelectorAll('.pc').forEach(function(c){c.onchange=upd});
document.getElementById('lbl').onclick=function(){var ids=cs().map(function(c){return c.value});if(!ids.length){Swal.fire('Pilih pesanan dulu');return}window.open('cetak_label.php?id='+ids.join(',')+'&auto=1','_blank')};
document.getElementById('fm').onsubmit=function(e){var s=this.status.value;if(!cs().length){e.preventDefault();Swal.fire('Pilih pesanan dulu');return}if(!s){e.preventDefault();Swal.fire('Pilih status tujuan');return}
 if(s==='batal'&&!confirm('Batalkan '+cs().length+' pesanan? Stok akan dikembalikan.')){e.preventDefault()}};
</script>
<?php flash_swal(); include 'components/layout_bottom.php'; ?>
