<?php
require_once __DIR__ . '/components/boot.php';

function dt_ok($v)
{
    $v = str_replace('T', ' ', trim((string) $v));
    $t = strtotime($v);
    return $t ? date('Y-m-d H:i:s', $t) : null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok($_POST['csrf'] ?? '')) {
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'pasang') {
        $ids   = array_values(array_unique(array_map('intval', (array) ($_POST['pid'] ?? []))));
        $tipe  = ($_POST['tipe'] ?? '') === 'nominal' ? 'nominal' : 'persen';
        $nilai = max(0, (float) ($_POST['nilai'] ?? 0));
        $mulai = dt_ok($_POST['mulai'] ?? '');
        $akhir = dt_ok($_POST['akhir'] ?? '');
        if (!$ids || $nilai <= 0 || !$mulai || !$akhir || $akhir <= $mulai) {
            flash_set('err', 'Pilih produk, isi potongan, dan pastikan jam selesai setelah jam mulai.');
        } else {
            $n = 0;
            $st = mysqli_prepare($koneksi, "SELECT price FROM products WHERE id = ? AND flash_state = 0");
            $up = mysqli_prepare($koneksi, "UPDATE products SET flash_price = ?, flash_start = ?, flash_end = ? WHERE id = ? AND flash_state = 0");
            foreach ($ids as $pid) {
                mysqli_stmt_bind_param($st, 'i', $pid);
                mysqli_stmt_execute($st);
                $r = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
                if (!$r) { continue; }
                $harga = (float) $r['price'];
                $fp = $tipe === 'persen' ? round($harga * (1 - min(95, $nilai) / 100), -2) : max(0, $harga - $nilai);
                if ($fp <= 0 || $fp >= $harga) { continue; }
                mysqli_stmt_bind_param($up, 'dssi', $fp, $mulai, $akhir, $pid);
                mysqli_stmt_execute($up);
                $n += mysqli_stmt_affected_rows($up) > 0 ? 1 : 0;
            }
            mysqli_stmt_close($st); mysqli_stmt_close($up);
            admin_log($koneksi, 'Pasang flash sale', "$n produk, $mulai s/d $akhir");
            flash_set('ok', "$n produk dijadwalkan flash sale.");
        }
    } elseif ($aksi === 'batal') {
        $pid = (int) ($_POST['id'] ?? 0);
        mysqli_query($koneksi, "UPDATE products SET price = flash_normal, original_price = flash_orig WHERE id = $pid AND flash_state = 1 AND flash_normal IS NOT NULL");
        mysqli_query($koneksi, "UPDATE products SET flash_state = 0, flash_price = NULL, flash_start = NULL, flash_end = NULL, flash_normal = NULL, flash_orig = NULL WHERE id = $pid");
        admin_log($koneksi, 'Batalkan flash sale', "produk #$pid");
        flash_set('ok', 'Flash sale dibatalkan, harga dikembalikan.');
    }
    header('Location: flash_sale.php');
    exit();
}

$page_title = 'Flash Sale';
include 'components/layout_top.php';
$q = trim($_GET['q'] ?? '');
$aktif = mysqli_fetch_all(mysqli_query($koneksi, "SELECT id, name, price, flash_normal, flash_price, flash_start, flash_end, flash_state FROM products WHERE flash_state = 1 OR (flash_price IS NOT NULL AND flash_end > NOW()) ORDER BY flash_start"), MYSQLI_ASSOC);
$like = '%' . $q . '%';
$st = mysqli_prepare($koneksi, "SELECT id, name, price, stock FROM products WHERE flash_state = 0 AND flash_price IS NULL AND name LIKE ? ORDER BY id DESC LIMIT 60");
mysqli_stmt_bind_param($st, 's', $like);
mysqli_stmt_execute($st);
$prods = mysqli_fetch_all(mysqli_stmt_get_result($st), MYSQLI_ASSOC);
mysqli_stmt_close($st);
?>
<div class="ad-head"><div><h1>Flash sale</h1><p>Harga coret otomatis dengan jam mulai dan selesai. Setelah waktunya habis, harga normal kembali sendiri.</p></div></div>

<?php if ($aktif): ?>
<div class="panel" style="margin-bottom:18px">
  <div class="panel-h"><div><h2>Sedang berjalan &amp; terjadwal</h2></div></div>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Produk</th><th>Harga normal</th><th>Harga flash</th><th>Jadwal</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($aktif as $a): $normal = $a['flash_state'] ? $a['flash_normal'] : $a['price']; ?>
      <tr>
        <td><b><?= h($a['name']) ?></b></td>
        <td><s class="muted">Rp <?= rp($normal) ?></s></td>
        <td><b style="color:var(--primary)">Rp <?= rp($a['flash_price']) ?></b></td>
        <td style="font-size:13px"><?= h(date('d M H:i', strtotime($a['flash_start']))) ?> &ndash; <?= h(date('d M H:i', strtotime($a['flash_end']))) ?></td>
        <td><span class="chip <?= $a['flash_state'] ? 'chip-green' : 'chip-blue' ?>"><?= $a['flash_state'] ? 'Berjalan' : 'Terjadwal' ?></span></td>
        <td><form method="POST" style="margin:0" onsubmit="return confirm('Batalkan flash sale produk ini?')"><?= csrf_field() ?><input type="hidden" name="aksi" value="batal"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="btn btn-ghost btn-sm">Batalkan</button></form></td>
      </tr>
    <?php endforeach; ?></tbody></table></div>
</div>
<?php endif; ?>

<form method="GET" class="toolbar"><input class="input" type="search" name="q" value="<?= h($q) ?>" placeholder="Cari produk..."><button class="btn btn-ghost">Cari</button></form>
<form method="POST" class="panel">
  <?= csrf_field() ?><input type="hidden" name="aksi" value="pasang">
  <div class="panel-h"><div><h2>Pasang flash sale baru</h2><p>Centang produk, tentukan potongan dan jadwal.</p></div></div>
  <div class="panel-b" style="border-bottom:1px solid var(--line-2)">
    <div class="form-2" style="grid-template-columns:repeat(4,1fr)">
      <label class="field"><span>Jenis potongan</span><select class="select" name="tipe"><option value="persen">Persen (%)</option><option value="nominal">Nominal (Rp)</option></select></label>
      <label class="field"><span>Nilai potongan</span><input class="input" type="number" name="nilai" min="1" step="any" required></label>
      <label class="field"><span>Mulai</span><input class="input" type="datetime-local" name="mulai" value="<?= date('Y-m-d\TH:i') ?>" required></label>
      <label class="field"><span>Selesai</span><input class="input" type="datetime-local" name="akhir" value="<?= date('Y-m-d\TH:i', strtotime('+1 day')) ?>" required></label>
    </div>
  </div>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th style="width:44px"><input type="checkbox" onclick="document.querySelectorAll('.pc').forEach(c=>c.checked=this.checked)"></th><th>Produk</th><th>Harga</th><th class="t-center">Stok</th></tr></thead><tbody>
    <?php foreach ($prods as $p): ?>
      <tr><td><input type="checkbox" class="pc" name="pid[]" value="<?= (int) $p['id'] ?>"></td><td><?= h($p['name']) ?></td><td>Rp <?= rp($p['price']) ?></td><td class="t-center"><?= (int) $p['stock'] ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$prods): ?><tr><td colspan="4" class="t-center muted" style="padding:30px">Tidak ada produk.</td></tr><?php endif; ?></tbody></table></div>
  <div class="sticky-act"><button class="btn btn-primary"><i class="fa-solid fa-bolt"></i> Pasang flash sale</button><span class="muted" style="font-size:13px">Harga asli otomatis tampil sebagai harga coret di toko.</span></div>
</form>
<?php flash_swal(); include 'components/layout_bottom.php'; ?>
