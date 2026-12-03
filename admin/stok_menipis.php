<?php
require_once __DIR__ . '/components/boot.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok($_POST['csrf'] ?? '')) {
    $aksi = $_POST['aksi'] ?? '';
    $pid  = (int) ($_POST['id'] ?? 0);
    if ($aksi === 'tambah') {
        $qty = (int) ($_POST['qty'] ?? 0);
        $r = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT stock, name, (SELECT COUNT(*) FROM product_variants v WHERE v.product_id = products.id) AS nv FROM products WHERE id = $pid"));
        if (!$r || $qty < 1 || $qty > 100000) {
            flash_set('err', 'Jumlah tidak valid.');
        } elseif ((int) $r['nv'] > 0) {
            flash_set('err', 'Produk ini punya varian. Tambah stok lewat menu Barang Masuk.');
        } else {
            $sebelum = (int) $r['stock']; $sesudah = $sebelum + $qty; $uid = (int) $_SESSION['user_id'];
            mysqli_query($koneksi, "UPDATE products SET stock = stock + $qty WHERE id = $pid");
            $st = mysqli_prepare($koneksi, "INSERT INTO stock_movements (product_id, variant_id, tipe, qty, stok_sebelum, stok_sesudah, ref_type, catatan, user_id) VALUES (?,0,'masuk',?,?,?, 'admin','Tambah cepat dari Stok Menipis',?)");
            mysqli_stmt_bind_param($st, 'iiiii', $pid, $qty, $sebelum, $sesudah, $uid);
            mysqli_stmt_execute($st); mysqli_stmt_close($st);
            admin_log($koneksi, 'Tambah stok', $r['name'] . " +$qty ($sebelum -> $sesudah)");
            flash_set('ok', "Stok {$r['name']} bertambah $qty.");
        }
    } elseif ($aksi === 'batas') {
        $m = max(0, min(100000, (int) ($_POST['min'] ?? 5)));
        mysqli_query($koneksi, "UPDATE products SET stock_min = $m WHERE id = $pid");
        admin_log($koneksi, 'Ubah batas stok', "produk #$pid = $m");
        flash_set('ok', 'Batas stok minimum disimpan.');
    }
    header('Location: stok_menipis.php');
    exit();
}

$page_title = 'Stok Menipis';
include 'components/layout_top.php';
$rows = mysqli_fetch_all(mysqli_query($koneksi, "SELECT id, name, image, stock, stock_min, price FROM products WHERE stock <= stock_min ORDER BY stock ASC, name LIMIT 200"), MYSQLI_ASSOC);
$habis = 0; foreach ($rows as $r) { if ((int) $r['stock'] <= 0) { $habis++; } }
?>
<div class="ad-head"><div><h1>Stok menipis</h1><p>Produk yang stoknya sudah mencapai batas minimum. Tambah stok dengan satu klik.</p></div></div>

<div class="grid-3">
  <div class="kpi" style="background:var(--red-soft)"><span class="ico o"><i class="fa-solid fa-triangle-exclamation"></i></span><div><span>Perlu restok</span><b><?= count($rows) ?> produk</b></div></div>
  <div class="kpi"><span class="ico a"><i class="fa-solid fa-ban"></i></span><div><span>Sudah habis</span><b><?= $habis ?> produk</b></div></div>
  <div class="kpi"><span class="ico b"><i class="fa-solid fa-truck-ramp-box"></i></span><div><span>Restok banyak</span><b><a href="barang_masuk.php" style="color:var(--primary)">Barang masuk</a></b></div></div>
</div>

<div class="panel"><div class="tbl-wrap"><table class="tbl">
  <thead><tr><th>Produk</th><th class="t-center">Stok</th><th class="t-center">Batas min.</th><th>Tambah stok</th></tr></thead><tbody>
  <?php foreach ($rows as $p): ?>
    <tr>
      <td><div style="display:flex;gap:12px;align-items:center"><img class="pimg" style="width:42px;height:42px" src="<?= h(img_url('../', $p['image'])) ?>" alt="" onerror="this.onerror=null;this.src='../uploads/no-image.png'"><b><?= h($p['name']) ?></b></div></td>
      <td class="t-center"><span class="chip <?= (int) $p['stock'] <= 0 ? 'chip-red' : 'chip-amber' ?>"><?= (int) $p['stock'] ?></span></td>
      <td class="t-center"><form method="POST" style="margin:0;display:inline-flex;gap:6px"><?= csrf_field() ?><input type="hidden" name="aksi" value="batas"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><input class="input" type="number" name="min" value="<?= (int) $p['stock_min'] ?>" min="0" style="width:74px;height:34px"><button class="btn btn-ghost btn-sm" title="Simpan batas"><i class="fa-solid fa-check"></i></button></form></td>
      <td><form method="POST" style="margin:0;display:flex;gap:6px"><?= csrf_field() ?><input type="hidden" name="aksi" value="tambah"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><input class="input" type="number" name="qty" placeholder="Jumlah" min="1" required style="width:100px;height:34px"><button class="btn btn-primary btn-sm"><i class="fa-solid fa-plus"></i> Tambah</button></form></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="4" class="t-center muted" style="padding:40px">Semua stok aman.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?php flash_swal(); include 'components/layout_bottom.php'; ?>
