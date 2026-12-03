<?php
/**
 * admin/cetak_label.php  — Label pengiriman + barcode (gaya resi Shopee)
 *
 *   cetak_label.php?id=8            -> 1 label
 *   cetak_label.php?id=8,9,12       -> beberapa label sekaligus
 *   cetak_label.php?id=8&auto=1     -> langsung buka dialog cetak
 *
 * Nama kolom/tabel dideteksi otomatis, jadi tidak perlu mengubah skema database.
 */
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/helpers.php';

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Akses ditolak.');
}

/* ====== ISI DATA PENGIRIM (TOKO) ====== */
$TOKO = [
    'nama'   => 'SportBerkah',
    'alamat' => 'Isi alamat toko di sini',
    'hp'     => '08xx-xxxx-xxxx',
    'logo'   => '../assets/img/logo.jpg',
];

/* ====== helper DB ====== */
if (!function_exists('q_all')) {
    function q_all($k, $sql) { $r = mysqli_query($k, $sql); return $r ? mysqli_fetch_all($r, MYSQLI_ASSOC) : []; }
}
if (!function_exists('q_cols')) {
    function q_cols($k, $t) { $o = []; foreach (q_all($k, "SHOW COLUMNS FROM `$t`") as $c) $o[] = $c['Field']; return $o; }
}
if (!function_exists('q_tables')) {
    function q_tables($k) { $o = []; foreach (q_all($k, 'SHOW TABLES') as $r) $o[] = array_values($r)[0]; return $o; }
}
function pick($cols, $cands) { foreach ($cands as $c) if (in_array($c, $cols, true)) return $c; return null; }
function rp($n) { return 'Rp ' . number_format((float) $n, 0, ',', '.'); }
function tgl_lengkap($d) { $t = strtotime((string) $d); return $t ? date('d/m/Y H:i', $t) : '-'; }

/* ====== Code 128 (subset B) -> SVG ====== */
function code128_svg($text, $height = 70)
{
    static $P = ['212222','222122','222221','121223','121322','131222','122213','122312','132212','221213','221312','231212','112232','122132','122231','113222','123122','123221','223211','221132','221231','213212','223112','312131','311222','321122','321221','312212','322112','322211','212123','212321','232121','111323','131123','131321','112313','132113','132311','211313','231113','231311','112133','112331','132131','113123','113321','133121','313121','211331','231131','213113','213311','213131','311123','311321','331121','312113','312311','332111','314111','221411','431111','111224','111422','121124','121421','141122','141221','112214','112412','122114','122411','142112','142211','241211','221114','413111','241112','134111','111242','121142','121241','114212','124112','124211','411212','421112','421211','212141','214121','412121','111143','111341','131141','114113','114311','411113','411311','113141','114131','311141','411131','211412','211214','211232','2331112'];
    $codes = [104]; $sum = 104; $i = 1;
    foreach (str_split($text) as $ch) {
        $v = ord($ch) - 32;
        if ($v < 0 || $v > 94) $v = 0;
        $codes[] = $v; $sum += $v * $i++;
    }
    $codes[] = $sum % 103; $codes[] = 106;
    $x = 10; $rects = '';
    foreach ($codes as $c) {
        $bar = true;
        foreach (str_split($P[$c]) as $w) {
            if ($bar) $rects .= '<rect x="' . $x . '" y="0" width="' . $w . '" height="100"/>';
            $x += (int) $w; $bar = !$bar;
        }
    }
    $total = $x + 10;
    return '<svg class="bc" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $total . ' 100" preserveAspectRatio="none" style="height:' . (int) $height . 'px" shape-rendering="crispEdges"><rect width="' . $total . '" height="100" fill="#fff"/><g fill="#000">' . $rects . '</g></svg>';
}

/* ====== deteksi skema ====== */
$oc = q_cols($koneksi, 'orders');
$uc = q_cols($koneksi, 'users');
$tabs = q_tables($koneksi);
$tItems = pick($tabs, ['order_items', 'detail_orders', 'detail_order', 'order_detail', 'order_details', 'orders_items', 'item_orders']);
$tProd  = pick($tabs, ['products', 'produk', 'barang', 'produks']);
$ic = $tItems ? q_cols($koneksi, $tItems) : [];
$pc = $tProd ? q_cols($koneksi, $tProd) : [];

$C = [
    'total'  => pick($oc, ['total_bayar', 'total_harga', 'grand_total', 'total', 'total_amount']),
    'tgl'    => pick($oc, ['created_at', 'tanggal', 'tgl_order', 'tanggal_order', 'order_date']),
    'bayar'  => pick($oc, ['metode_pembayaran', 'metode_bayar', 'pembayaran', 'payment_method', 'payment', 'metode']),
    'alamat' => pick($oc, ['alamat_pengiriman', 'alamat_kirim', 'alamat', 'shipping_address', 'address']),
    'hp'     => pick($oc, ['no_hp', 'telepon', 'no_telp', 'phone', 'hp']),
    'nama'   => pick($oc, ['nama_penerima', 'penerima', 'nama', 'nama_lengkap', 'name']),
    'resi'   => pick($oc, ['no_resi', 'resi', 'kode_resi', 'tracking_number']),
    'kurir'  => pick($oc, ['kurir', 'ekspedisi', 'jasa_kirim', 'courier']),
    'ongkir' => pick($oc, ['ongkir', 'biaya_kirim', 'shipping_cost']),
    'catatan'=> pick($oc, ['catatan', 'note', 'notes', 'keterangan']),
];
$IC = [
    'order' => pick($ic, ['order_id', 'id_order', 'orders_id']),
    'pid'   => pick($ic, ['product_id', 'produk_id', 'id_produk', 'barang_id']),
    'nama'  => pick($ic, ['nama_produk', 'nama_barang', 'product_name', 'nama', 'name']),
    'qty'   => pick($ic, ['qty', 'jumlah', 'quantity']),
    'harga' => pick($ic, ['harga', 'price', 'harga_satuan']),
    'var'   => pick($ic, ['ukuran', 'size', 'varian', 'variant', 'warna']),
    'berat' => pick($ic, ['berat', 'weight']),
];
$PC = [
    'nama'  => pick($pc, ['nama_produk', 'nama_barang', 'nama', 'name', 'product_name']),
    'berat' => pick($pc, ['berat', 'weight']),
    'sku'   => pick($pc, ['sku', 'kode', 'kode_produk']),
];

/* ====== ambil order ====== */
$ids = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) ($_GET['id'] ?? ''))))));
$ids = array_slice($ids, 0, 100);
$orders = [];
if ($ids) {
    $in = implode(',', $ids);
    $uHp = pick($uc, ['no_hp', 'telepon', 'no_telp', 'phone', 'hp']);
    $uAl = pick($uc, ['alamat', 'address']);
    $rows = q_all($koneksi, "SELECT o.*, u.username AS u_username, u.name AS u_name, u.nama_lengkap AS u_nama_lengkap, "
        . ($uHp ? "u.`$uHp`" : "NULL") . " AS u_hp, "
        . ($uAl ? "u.`$uAl`" : "NULL") . " AS u_alamat"
        . " FROM orders o LEFT JOIN users u ON u.id = o.user_id WHERE o.id IN ($in) ORDER BY o.id");
    foreach ($rows as $r) {
        $items = [];
        $berat = 0;
        if ($tItems && $IC['order']) {
            foreach (q_all($koneksi, "SELECT * FROM `$tItems` WHERE `{$IC['order']}` = " . (int) $r['id']) as $it) {
                $nm = $IC['nama'] ? $it[$IC['nama']] : null;
                $sku = null; $bw = $IC['berat'] ? (float) $it[$IC['berat']] : 0;
                if ((!$nm || !$bw || $PC['sku']) && $IC['pid'] && $tProd && $it[$IC['pid']]) {
                    $p = q_all($koneksi, "SELECT * FROM `$tProd` WHERE id = " . (int) $it[$IC['pid']] . ' LIMIT 1');
                    if ($p) {
                        if (!$nm && $PC['nama']) $nm = $p[0][$PC['nama']];
                        if (!$bw && $PC['berat']) $bw = (float) $p[0][$PC['berat']];
                        if ($PC['sku']) $sku = $p[0][$PC['sku']];
                    }
                }
                $q = $IC['qty'] ? max(1, (int) $it[$IC['qty']]) : 1;
                $berat += $bw * $q;
                $items[] = ['nama' => $nm ?: 'Produk', 'qty' => $q, 'var' => $IC['var'] ? $it[$IC['var']] : '', 'sku' => $sku,
                            'harga' => $IC['harga'] ? $it[$IC['harga']] : null];
            }
        }
        $r['_items'] = $items; $r['_berat'] = $berat;
        $orders[] = $r;
    }
}
?>
<!DOCTYPE html>
<html lang="id"><head><meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Cetak Label Pengiriman</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#e9e4df;font-family:Arial,Helvetica,sans-serif;color:#000}
.bar{position:sticky;top:0;z-index:5;display:flex;gap:10px;align-items:center;flex-wrap:wrap;padding:12px 18px;background:#17120f;color:#fff}
.bar b{margin-right:auto;font-size:15px}
.bar button,.bar select,.bar a{font:600 13px Arial;padding:9px 16px;border-radius:999px;border:0;cursor:pointer;text-decoration:none}
.bar .go{background:#e2231a;color:#fff}.bar select{background:#fff}.bar a{background:#3a322d;color:#fff}
.sheet{display:flex;flex-wrap:wrap;gap:18px;justify-content:center;padding:22px}
.lbl{width:100mm;min-height:150mm;background:#fff;border:1.5px solid #000;padding:3.5mm;display:flex;flex-direction:column;gap:2.2mm;font-size:10.5px;line-height:1.35;page-break-after:always;break-after:page}
.lbl .head{display:flex;align-items:center;gap:8px;border-bottom:2px solid #000;padding-bottom:2mm}
.lbl .head img{width:32px;height:32px;object-fit:cover;border-radius:50%}
.lbl .head .tk{font:900 17px Arial}.lbl .head small{display:block;font-size:9px;color:#333}
.lbl .head .cod{margin-left:auto;text-align:center;border:2px solid #000;padding:3px 10px;font:900 15px Arial;letter-spacing:.5px}
.lbl .head .cod.non{font-size:11px;border-style:dashed}
.lbl .bcwrap{text-align:center}
.lbl .bc{width:100%;display:block}
.lbl .resi{font:700 15px "Courier New",monospace;letter-spacing:3px;margin-top:1px}
.lbl .two{display:grid;grid-template-columns:1fr 1fr;gap:3mm}
.lbl .box{border:1px solid #000;padding:2mm 2.4mm}
.lbl .box h4{margin:0 0 2px;font-size:9px;letter-spacing:.8px;text-transform:uppercase;background:#000;color:#fff;display:inline-block;padding:1px 6px}
.lbl .box .n{font:700 13px Arial}.lbl .box p{margin:1px 0}
.lbl .pen{border:2px solid #000;padding:2.4mm 2.8mm}
.lbl .pen h4{margin:0 0 3px}.lbl .pen .n{font:900 16px Arial}
.lbl .pen .al{font:600 12.5px Arial;margin:3px 0}
.lbl table{width:100%;border-collapse:collapse}
.lbl th{font-size:9px;text-align:left;text-transform:uppercase;border-bottom:1.5px solid #000;padding:2px 0}
.lbl td{padding:2.5px 0;border-bottom:1px dashed #888;vertical-align:top}
.lbl td.q,.lbl th.q{text-align:center;width:11mm}
.lbl .meta{display:flex;justify-content:space-between;font-size:9.5px;border-top:2px solid #000;padding-top:2mm;margin-top:auto}
.lbl .note{font-size:10px;border:1px dashed #000;padding:2px 5px}
@page{size:100mm 150mm;margin:0}
@media print{
  body{background:#fff}.bar{display:none}.sheet{display:block;padding:0}
  .lbl{border:0;width:100mm;min-height:150mm;height:150mm;margin:0;overflow:hidden}
  body.a4 .sheet{display:flex;flex-wrap:wrap;gap:0}
  body.a4 .lbl{border:1px dashed #999;height:auto;min-height:0;page-break-after:auto;break-after:auto;break-inside:avoid;margin:0 0 2mm 2mm}
}
body.a4 .lbl{min-height:0}
</style></head>
<body<?= isset($_GET['a4']) ? ' class="a4"' : '' ?>>
<div class="bar">
  <b>Label pengiriman · <?= count($orders) ?> pesanan</b>
  <select id="fmt"><option value="th">Thermal 100×150 mm</option><option value="a4">A4 (beberapa label per lembar)</option></select>
  <button class="go" onclick="window.print()">Cetak</button>
  <a href="#" onclick="window.close();return false">Tutup</a>
</div>
<div class="sheet">
<?php if (!$orders): ?>
  <div style="background:#fff;padding:30px;border-radius:14px">Pesanan tidak ditemukan. Contoh: <code>cetak_label.php?id=8</code></div>
<?php endif; ?>
<?php foreach ($orders as $o):
    $nama   = ($C['nama'] && $o[$C['nama']]) ? $o[$C['nama']] : ($o['u_nama_lengkap'] ?: ($o['u_name'] ?: $o['u_username']));
    $hp     = ($C['hp'] && $o[$C['hp']]) ? $o[$C['hp']] : $o['u_hp'];
    $alamat = ($C['alamat'] && $o[$C['alamat']]) ? $o[$C['alamat']] : $o['u_alamat'];
    $total  = $C['total'] ? (float) $o[$C['total']] : null;
    $bayar  = $C['bayar'] ? (string) $o[$C['bayar']] : '';
    $isCod  = (bool) preg_match('/cod|tunai|bayar.?ditempat|cash/i', $bayar);
    $resi   = ($C['resi'] && $o[$C['resi']]) ? $o[$C['resi']] : 'SB' . str_pad((string) $o['id'], 8, '0', STR_PAD_LEFT);
    $kurir  = $C['kurir'] ? $o[$C['kurir']] : '';
    $cat    = $C['catatan'] ? trim((string) $o[$C['catatan']]) : '';
    $qtyAll = array_sum(array_column($o['_items'], 'qty'));
?>
  <div class="lbl">
    <div class="head">
      <?php if (!empty($TOKO['logo'])): ?><img src="<?= h($TOKO['logo']) ?>" alt="" onerror="this.style.display='none'"><?php endif; ?>
      <div><div class="tk"><?= h($TOKO['nama']) ?></div><small><?= h($kurir ?: 'Pengiriman Reguler') ?></small></div>
      <?php if ($isCod): ?><div class="cod">COD<br><span style="font-size:12px"><?= h(rp($total)) ?></span></div>
      <?php else: ?><div class="cod non">NON-COD<br>SUDAH BAYAR</div><?php endif; ?>
    </div>

    <div class="bcwrap"><?= code128_svg($resi, 64) ?><div class="resi"><?= h($resi) ?></div></div>

    <div class="pen">
      <h4>Penerima</h4>
      <div class="n"><?= h($nama) ?></div>
      <div><b><?= h($hp ?: '-') ?></b></div>
      <div class="al"><?= nl2br(h($alamat ?: 'Alamat belum diisi')) ?></div>
    </div>

    <div class="box">
      <h4>Pengirim</h4>
      <div class="n" style="font-size:11.5px"><?= h($TOKO['nama']) ?> · <?= h($TOKO['hp']) ?></div>
      <p><?= h($TOKO['alamat']) ?></p>
    </div>

    <table>
      <tr><th>Produk</th><th class="q">Qty</th></tr>
      <?php foreach ($o['_items'] as $it): ?>
        <tr><td><?= h($it['nama']) ?><?= $it['var'] ? ' <i>(' . h($it['var']) . ')</i>' : '' ?><?= $it['sku'] ? '<br><small>SKU: ' . h($it['sku']) . '</small>' : '' ?></td><td class="q"><?= (int) $it['qty'] ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$o['_items']): ?><tr><td colspan="2"><i>Rincian barang tidak ditemukan</i></td></tr><?php endif; ?>
    </table>
    <?php if ($cat): ?><div class="note"><b>Catatan:</b> <?= h($cat) ?></div><?php endif; ?>

    <div class="meta">
      <div>Order #<?= (int) $o['id'] ?><br><?= h(tgl_lengkap($C['tgl'] ? $o[$C['tgl']] : '')) ?></div>
      <div style="text-align:center">Jumlah barang<br><b style="font-size:13px"><?= (int) $qtyAll ?> pcs</b></div>
      <div style="text-align:right"><?= $o['_berat'] > 0 ? 'Berat<br><b style="font-size:13px">' . h(rtrim(rtrim(number_format($o['_berat'], 2, ',', '.'), '0'), ',')) . '</b>' : 'Pembayaran<br><b>' . h($bayar ?: '-') . '</b>' ?></div>
    </div>
  </div>
<?php endforeach; ?>
</div>
<script>
var f=document.getElementById('fmt');
f.addEventListener('change',function(){
  document.body.classList.toggle('a4',f.value==='a4');
  var s=document.getElementById('pgsz')||document.head.appendChild(Object.assign(document.createElement('style'),{id:'pgsz'}));
  s.textContent = f.value==='a4' ? '@page{size:A4;margin:8mm}' : '@page{size:100mm 150mm;margin:0}';
});
if(<?= isset($_GET['auto']) ? 'true' : 'false' ?>) window.addEventListener('load',function(){setTimeout(function(){window.print()},500)});
</script>
</body></html>
