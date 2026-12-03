<?php
require_once __DIR__ . '/components/boot.php';

function ekspor_data($k, $jenis, $dari, $sampai)
{
    if ($jenis === 'stok') {
        $kepala = ['ID', 'Produk', 'Kategori', 'Harga', 'Stok', 'Batas minimum', 'Status'];
        $q = mysqli_query($k, "SELECT p.id, p.name, c.category_name, p.price, p.stock, COALESCE(p.stock_min,5) AS sm FROM products p LEFT JOIN categories c ON c.id = p.category_id ORDER BY p.name");
        $b = [];
        while ($q && ($r = mysqli_fetch_assoc($q))) {
            $b[] = [$r['id'], $r['name'], $r['category_name'], (float) $r['price'], (int) $r['stock'], (int) $r['sm'], (int) $r['stock'] <= 0 ? 'Habis' : ((int) $r['stock'] <= (int) $r['sm'] ? 'Menipis' : 'Aman')];
        }
        return ['Laporan Stok', $kepala, $b];
    }
    if ($jenis === 'pelanggan') {
        $kepala = ['ID', 'Nama', 'Email', 'Telepon', 'Jumlah pesanan', 'Total belanja', 'Terakhir belanja'];
        $q = mysqli_query($k, "SELECT u.id, COALESCE(NULLIF(u.nama_lengkap,''), u.name) AS nm, u.email, u.no_telepon, COUNT(o.id) AS jml, COALESCE(SUM(o.total),0) AS tot, MAX(o.created_at) AS terakhir
            FROM users u LEFT JOIN orders o ON o.user_id = u.id AND o.status <> 'dibatalkan' WHERE u.role = 'customer' GROUP BY u.id, nm, u.email, u.no_telepon ORDER BY tot DESC");
        $b = [];
        while ($q && ($r = mysqli_fetch_assoc($q))) { $b[] = [$r['id'], $r['nm'], $r['email'], $r['no_telepon'], (int) $r['jml'], (float) $r['tot'], $r["terakhir"]]; }
        return ['Data Pelanggan', $kepala, $b];
    }
    $kepala = ['No. Pesanan', 'Tanggal', 'Pelanggan', 'Telepon', 'Metode bayar', 'Status bayar', 'Status', 'Subtotal', 'Ongkir', 'Diskon', 'Total', 'Voucher'];
    $st = mysqli_prepare($k, "SELECT id, created_at, customer_name, phone, payment_method, payment_status, status, subtotal, shipping_cost, discount, total, voucher_code FROM orders WHERE DATE(created_at) BETWEEN ? AND ? ORDER BY id");
    mysqli_stmt_bind_param($st, 'ss', $dari, $sampai);
    mysqli_stmt_execute($st);
    $rs = mysqli_stmt_get_result($st);
    $b = [];
    while ($r = mysqli_fetch_assoc($rs)) {
        $b[] = [$r['id'], $r['created_at'], $r['customer_name'], $r['phone'], strtoupper((string) $r['payment_method']), $r['payment_status'], $r['status'], (float) $r['subtotal'], (float) $r['shipping_cost'], (float) $r['discount'], (float) $r['total'], $r['voucher_code']];
    }
    mysqli_stmt_close($st);
    return ["Laporan Penjualan ($dari s/d $sampai)", $kepala, $b];
}

$jenis  = in_array($_GET['jenis'] ?? '', ['penjualan', 'stok', 'pelanggan'], true) ? $_GET['jenis'] : 'penjualan';
$fmt    = in_array($_GET['fmt'] ?? '', ['xls', 'csv', 'pdf'], true) ? $_GET['fmt'] : '';
$dari   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['dari'] ?? '') ? $_GET['dari'] : date('Y-m-01');
$sampai = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['sampai'] ?? '') ? $_GET['sampai'] : date('Y-m-d');

if ($fmt !== '') {
    [$judul, $kepala, $baris] = ekspor_data($koneksi, $jenis, $dari, $sampai);
    admin_log($koneksi, 'Ekspor data', "$jenis ($fmt)");
    $berkas = $jenis . '_' . date('Ymd_His');
    if ($fmt === 'csv') { ext_csv_out($berkas . '.csv', $kepala, $baris); }
    while (ob_get_level() > 0) { ob_end_clean(); }
    $toko = setting($koneksi, 'nama_toko', 'Sport Berkah');
    $tabel = '<table border="1" cellspacing="0" cellpadding="5" style="border-collapse:collapse;font-family:Arial;font-size:12px"><thead><tr>';
    foreach ($kepala as $kp) { $tabel .= '<th style="background:#e8281a;color:#fff">' . h($kp) . '</th>'; }
    $tabel .= '</tr></thead><tbody>';
    foreach ($baris as $b) { $tabel .= '<tr>'; foreach ($b as $c) { $tabel .= '<td' . (is_float($c) ? ' align="right"' : '') . '>' . h(is_float($c) ? number_format($c, 0, ',', '.') : $c) . '</td>'; } $tabel .= '</tr>'; }
    $tabel .= '</tbody></table>';
    if ($fmt === 'xls') {
        header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $berkas . '.xls"');
        echo "\xEF\xBB\xBF<html><head><meta charset=\"UTF-8\"></head><body><h3>" . h($toko) . ' - ' . h($judul) . '</h3>' . $tabel . '</body></html>';
        exit();
    }
    // PDF: halaman siap cetak -> dialog cetak -> "Simpan sebagai PDF"
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>' . h($judul) . '</title><style>body{font-family:Arial;margin:24px}h2{margin:0}p{color:#666;margin:2px 0 14px}@media print{.np{display:none}}</style></head><body>'
       . '<div class="np" style="margin-bottom:14px"><button onclick="print()">Cetak / Simpan PDF</button></div>'
       . '<h2>' . h($toko) . '</h2><p>' . h($judul) . ' &middot; dicetak ' . date('d M Y H:i') . '</p>' . $tabel . '<script>window.onload=function(){setTimeout(print,400)}</script></body></html>';
    exit();
}

$page_title = 'Ekspor Data';
include 'components/layout_top.php';
$kartu = [
    ['penjualan', 'Laporan penjualan', 'fa-chart-line', 'Semua pesanan pada rentang tanggal.', true],
    ['stok', 'Laporan stok', 'fa-warehouse', 'Stok terkini, batas minimum, dan status.', false],
    ['pelanggan', 'Data pelanggan', 'fa-users', 'Pelanggan beserta total belanja.', false],
];
?>
<div class="ad-head"><div><h1>Ekspor data</h1><p>Unduh laporan sekali klik dalam format Excel, CSV, atau PDF.</p></div></div>
<div class="grid-3">
<?php foreach ($kartu as $c): ?>
  <form method="GET" class="panel"><input type="hidden" name="jenis" value="<?= $c[0] ?>">
    <div class="panel-b">
      <span class="kpi" style="border:0;padding:0;box-shadow:none;background:none"><span class="ico o"><i class="fa-solid <?= $c[2] ?>"></i></span><div><b style="font-size:17px"><?= $c[1] ?></b><small><?= $c[3] ?></small></div></span>
      <?php if ($c[4]): ?><div class="form-2" style="margin-top:14px"><label class="field"><span>Dari</span><input class="input" type="date" name="dari" value="<?= h($dari) ?>"></label><label class="field"><span>Sampai</span><input class="input" type="date" name="sampai" value="<?= h($sampai) ?>"></label></div><?php endif; ?>
      <div class="row-acts" style="margin-top:14px"><button class="btn btn-primary btn-sm" name="fmt" value="xls"><i class="fa-solid fa-file-excel"></i> Excel</button><button class="btn btn-ghost btn-sm" name="fmt" value="csv">CSV</button><button class="btn btn-ghost btn-sm" name="fmt" value="pdf" formtarget="_blank"><i class="fa-solid fa-file-pdf"></i> PDF</button></div>
    </div>
  </form>
<?php endforeach; ?>
</div>
<p class="muted" style="font-size:13px">Catatan: PDF dibuat lewat dialog cetak browser (pilih <b>Simpan sebagai PDF</b>). File Excel dibuka langsung di Excel / LibreOffice.</p>
<?php include 'components/layout_bottom.php'; ?>
