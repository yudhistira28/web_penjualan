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

/* ===== UPDATE STOK (AJAX): dicatat sebagai penyesuaian (produk biasa atau varian) ===== */
if (isset($_POST['set_stok'])) {
    $id  = (int) $_POST['id'];
    $vid = (int) ($_POST['vid'] ?? 0);
    $val = max(0, (int) $_POST['stok']);
    if ($vid > 0) {
        $lama = (int) (mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT stok FROM product_variants WHERE id = $vid AND product_id = $id"))['stok'] ?? 0);
    } else {
        $lama = (int) (mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT stock FROM products WHERE id = $id"))['stock'] ?? 0);
    }
    if ($val !== $lama) {
        stok_ubah($koneksi, $id, $vid, $val - $lama, 'penyesuaian', 'manual', null, 'Penyesuaian cepat dari halaman Inventori');
    }
    header('Content-Type: application/json');
    echo json_encode(['ok' => true, 'stok' => $val]);
    exit();
}

/* ===== DATA INVENTORI: produk tanpa varian + tiap varian (stok varian yang dipakai saat checkout) ===== */
$items = mysqli_fetch_all(mysqli_query($koneksi, "
    SELECT p.id AS pid, 0 AS vid, p.name, NULL AS varian, c.category_name, p.image, p.price, p.stock AS cur
    FROM products p LEFT JOIN categories c ON c.id = p.category_id
    WHERE p.id NOT IN (SELECT DISTINCT product_id FROM product_variants)
    UNION ALL
    SELECT p.id, v.id, p.name, v.nama_rasa, c.category_name, p.image, p.price, v.stok
    FROM product_variants v JOIN products p ON p.id = v.product_id LEFT JOIN categories c ON c.id = p.category_id
    ORDER BY cur ASC, name ASC
"), MYSQLI_ASSOC);

/* total terjual (bersih setelah retur/batal) per produk/varian dari riwayat stok */
$terjual = [];
$rs = mysqli_query($koneksi, "
    SELECT product_id, variant_id,
           SUM(CASE WHEN tipe = 'keluar' THEN -qty ELSE 0 END) AS keluar,
           SUM(CASE WHEN tipe = 'retur'  THEN  qty ELSE 0 END) AS retur,
           SUM(CASE WHEN tipe = 'keluar' AND DATE(created_at) = CURDATE() THEN -qty ELSE 0 END) AS hari_ini
    FROM stock_movements GROUP BY product_id, variant_id
");
while ($r = mysqli_fetch_assoc($rs)) {
    $terjual[$r['product_id'] . ':' . $r['variant_id']] = ['net' => max(0, (int) $r['keluar'] - (int) $r['retur']), 'hari' => (int) $r['hari_ini']];
}

$filter = $_GET['f'] ?? 'semua';
$rows = [];
$ring = ['total' => 0, 'unit' => 0, 'nilai' => 0, 'habis' => 0, 'menipis' => 0, 'terjual' => 0];
foreach ($items as $it) {
    $s = (int) $it['cur'];
    $t = $terjual[$it['pid'] . ':' . $it['vid']] ?? ['net' => 0, 'hari' => 0];
    $it['terjual'] = $t['net']; $it['hari'] = $t['hari'];
    $ring['total']++; $ring['unit'] += $s; $ring['nilai'] += $s * (float) $it['price']; $ring['terjual'] += $t['net'];
    if ($s <= 0) $ring['habis']++;
    elseif ($s < 5) $ring['menipis']++;
    if ($filter === 'menipis' && !($s > 0 && $s < 5)) continue;
    if ($filter === 'habis' && $s > 0) continue;
    $rows[] = $it;
}

/* ===== EKSPOR CSV ===== */
if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="inventori_' . date('Ymd') . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID', 'Produk', 'Varian', 'Kategori', 'Harga', 'Stok', 'Terjual', 'Nilai Stok']);
    foreach ($rows as $r) {
        fputcsv($out, [$r['pid'], $r['name'], $r['varian'], $r['category_name'], $r['price'], $r['cur'], $r['terjual'], $r['price'] * $r['cur']]);
    }
    exit();
}

$page_title = 'Inventori';
include 'components/layout_top.php';

?>
<div class="ad-head">
  <div><h1>Inventori</h1><p>Pantau stok, ubah jumlah dengan cepat, dan ekspor data persediaan.</p></div>
  <div class="acts"><a href="?export=1&f=<?= h($filter) ?>" class="btn"><i class="fa-solid fa-file-csv"></i> Ekspor CSV</a></div>
</div>

<div class="kpi-grid" style="grid-template-columns:repeat(auto-fit,minmax(200px,1fr))">
  <div class="kpi"><span class="ico o"><i class="fa-solid fa-boxes-stacked"></i></span><div><span>Total produk</span><b><?= (int) $ring['total'] ?></b><small><?= number_format((int) $ring['unit']) ?> unit di gudang</small></div></div>
  <div class="kpi"><span class="ico g"><i class="fa-solid fa-sack-dollar"></i></span><div><span>Nilai persediaan</span><b>Rp <?= rp($ring['nilai']) ?></b><small>Stok x harga jual</small></div></div>
  <div class="kpi"><span class="ico o"><i class="fa-solid fa-cart-shopping"></i></span><div><span>Total terjual</span><b><?= number_format((int) $ring['terjual']) ?></b><small>Unit keluar lewat pesanan</small></div></div>
  <div class="kpi"><span class="ico a"><i class="fa-solid fa-triangle-exclamation"></i></span><div><span>Stok menipis</span><b><?= (int) $ring['menipis'] ?></b><small>Kurang dari 5 unit</small></div></div>
  <div class="kpi"><span class="ico b"><i class="fa-solid fa-ban"></i></span><div><span>Stok habis</span><b><?= (int) $ring['habis'] ?></b><small>Perlu restok</small></div></div>
</div>

<div class="rowx between" style="margin-bottom:16px;flex-wrap:wrap">
  <div class="seg">
    <a href="?f=semua" class="<?= $filter === 'semua' ? 'on' : '' ?>">Semua</a>
    <a href="?f=menipis" class="<?= $filter === 'menipis' ? 'on' : '' ?>">Menipis</a>
    <a href="?f=habis" class="<?= $filter === 'habis' ? 'on' : '' ?>">Habis</a>
  </div>
  <div class="tb" style="padding:0;border:0"><div class="search"><i class="fa-solid fa-magnifying-glass"></i><input class="input" id="cari" type="search" placeholder="Cari produk..."></div></div>
</div>

<div class="panel">
  <div class="tbl-wrap">
    <table class="tbl" id="tbl">
      <thead><tr><th>Produk</th><th>Kategori</th><th class="t-right">Harga</th><th class="t-center">Terjual</th><th class="t-center">Stok</th><th class="t-right">Nilai stok</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): $s = (int) $r['cur']; ?>
        <tr data-cari="<?= h(strtolower($r['name'] . ' ' . $r['varian'] . ' ' . $r['category_name'])) ?>">
          <td><div class="pbox"><img class="pimg" src="<?= h(img_url('../', $r['image'])) ?>" alt="" onerror="this.onerror=null;this.src='../uploads/no-image.png'"><div><b><?= h($r['name']) ?></b><small><?= $r['varian'] ? 'Varian: ' . h($r['varian']) . ' &middot; ' : '' ?>ID #<?= (int) $r['pid'] ?></small></div></div></td>
          <td><span class="chip"><?= h($r['category_name'] ?: 'Lainnya') ?></span></td>
          <td class="t-right">Rp <?= rp($r['price']) ?></td>
          <td class="t-center">
            <b><?= (int) $r['terjual'] ?></b>
            <?php if ($r['hari'] > 0): ?><br><span class="chip chip-orange" title="Terjual hari ini">-<?= (int) $r['hari'] ?> hari ini</span><?php endif; ?>
          </td>
          <td class="t-center">
            <div class="stok-in" data-id="<?= (int) $r['pid'] ?>" data-vid="<?= (int) $r['vid'] ?>">
              <button type="button" onclick="ubah(this,-1)" aria-label="Kurangi"><i class="fa-solid fa-minus"></i></button>
              <input type="number" min="0" value="<?= $s ?>" onchange="simpan(this)">
              <button type="button" onclick="ubah(this,1)" aria-label="Tambah"><i class="fa-solid fa-plus"></i></button>
            </div>
            <?php if ($s <= 0): ?><div><span class="chip chip-red">Habis</span></div>
            <?php elseif ($s < 5): ?><div><span class="chip chip-amber">Menipis</span></div><?php endif; ?>
          </td>
          <td class="t-right"><b class="nilai" data-harga="<?= (float) $r['price'] ?>">Rp <?= rp($r['price'] * $s) ?></b></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="6" class="t-center muted" style="padding:40px">Tidak ada produk pada filter ini.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
function rp(n){ return 'Rp ' + Math.round(n).toLocaleString('id-ID'); }
function ubah(btn, d){
  var inp = btn.parentNode.querySelector('input');
  inp.value = Math.max(0, (parseInt(inp.value) || 0) + d);
  simpan(inp);
}
function simpan(inp){
  var box = inp.parentNode, id = box.dataset.id, vid = box.dataset.vid || 0, v = Math.max(0, parseInt(inp.value) || 0);
  inp.value = v;
  fetch('inventori.php', {method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:'set_stok=1&id=' + id + '&vid=' + vid + '&stok=' + v})
    .then(function(r){ return r.json(); })
    .then(function(){
      var n = box.closest('tr').querySelector('.nilai');
      n.textContent = rp(v * parseFloat(n.dataset.harga));
      box.style.boxShadow = '0 0 0 3px rgba(45,106,79,.35)';
      setTimeout(function(){ box.style.boxShadow = ''; }, 700);
    })
    .catch(function(){ Swal.fire({icon:'error', title:'Gagal menyimpan stok'}); });
}
(function(){
  var c = document.getElementById('cari'), rows = document.querySelectorAll('#tbl tbody tr[data-cari]');
  c.addEventListener('input', function(){ var q = c.value.trim().toLowerCase(); rows.forEach(function(r){ r.style.display = r.dataset.cari.indexOf(q) !== -1 ? '' : 'none'; }); });
})();
</script>
<?php include 'components/layout_bottom.php'; ?>