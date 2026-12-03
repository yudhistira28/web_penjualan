<?php
require_once __DIR__ . '/components/boot.php';

/* Template CSV */
if (isset($_GET['template'])) {
    ext_csv_out('template_produk.csv', ['nama', 'harga', 'stok', 'kategori', 'deskripsi', 'harga_coret'],
        [['Contoh Raket Badminton', 1000000, 50, 'Raket', 'Raket ringan untuk pemula', 1200000]]);
}

function csv_baca($path)
{
    $isi = file_get_contents($path);
    if ($isi === false) { return []; }
    $isi = preg_replace('/^\xEF\xBB\xBF/', '', $isi);
    $baris = preg_split('/\r\n|\n|\r/', $isi);
    $delim = (substr_count($baris[0] ?? '', ';') >= substr_count($baris[0] ?? '', ',')) ? ';' : ',';
    $out = [];
    foreach ($baris as $b) {
        if (trim($b) === '') { continue; }
        $out[] = str_getcsv($b, $delim);
    }
    return $out;
}

$hasil = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok($_POST['csrf'] ?? '')) {
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'preview' && !empty($_FILES['csv']['tmp_name']) && is_uploaded_file($_FILES['csv']['tmp_name'])) {
        if ($_FILES['csv']['size'] > 2 * 1024 * 1024) {
            flash_set('err', 'File maksimal 2 MB.');
        } else {
            $data = csv_baca($_FILES['csv']['tmp_name']);
            $kepala = array_map(function ($x) { return strtolower(trim($x)); }, array_shift($data) ?: []);
            $idx = array_flip($kepala);
            if (!isset($idx['nama'], $idx['harga'])) {
                flash_set('err', 'Kolom wajib: nama dan harga. Unduh template untuk contoh.');
            } else {
                $kat = [];
                $qk = mysqli_query($koneksi, "SELECT id, category_name FROM categories");
                while ($qk && ($r = mysqli_fetch_assoc($qk))) { $kat[mb_strtolower($r['category_name'])] = (int) $r['id']; $kat[(string) $r['id']] = (int) $r['id']; }
                $ok = []; $err = [];
                foreach (array_slice($data, 0, 1000) as $n => $c) {
                    $no = $n + 2;
                    $nama = trim($c[$idx['nama']] ?? '');
                    $harga = (float) preg_replace('/[^\d.]/', '', str_replace(',', '.', (string) ($c[$idx['harga']] ?? '0')));
                    $stok = isset($idx['stok']) ? max(0, (int) ($c[$idx['stok']] ?? 0)) : 0;
                    $kn = mb_strtolower(trim((string) (isset($idx['kategori']) ? ($c[$idx['kategori']] ?? '') : '')));
                    $kid = $kat[$kn] ?? null;
                    $desk = isset($idx['deskripsi']) ? trim((string) ($c[$idx['deskripsi']] ?? '')) : '';
                    $coret = isset($idx['harga_coret']) ? (float) preg_replace('/[^\d.]/', '', (string) ($c[$idx['harga_coret']] ?? '0')) : 0;
                    if ($nama === '' || $harga <= 0) { $err[] = "Baris $no: nama/harga kosong."; continue; }
                    if ($kn !== '' && $kid === null) { $err[] = "Baris $no ($nama): kategori \"$kn\" tidak ditemukan, diisi kosong."; }
                    $ok[] = ['nama' => mb_substr($nama, 0, 150), 'harga' => $harga, 'stok' => $stok, 'kid' => $kid, 'desk' => $desk, 'coret' => $coret > $harga ? $coret : 0];
                }
                $_SESSION['impor_rows'] = $ok;
                $hasil = ['ok' => $ok, 'err' => $err];
            }
        }
    } elseif ($aksi === 'impor') {
        $rows = $_SESSION['impor_rows'] ?? [];
        unset($_SESSION['impor_rows']);
        $n = 0;
        $uid = (int) $_SESSION['user_id'];
        $st = mysqli_prepare($koneksi, "INSERT INTO products (name, price, stock, category_id, description, original_price) VALUES (?,?,?,?,?,?)");
        foreach ($rows as $r) {
            $coret = $r['coret'] > 0 ? $r['coret'] : null;
            $desk = $r['desk'] !== '' ? $r['desk'] : null;
            mysqli_stmt_bind_param($st, 'sdiisd', $r['nama'], $r['harga'], $r['stok'], $r['kid'], $desk, $coret);
            if (mysqli_stmt_execute($st)) {
                $n++;
                $pid = mysqli_insert_id($koneksi);
                if ($r['stok'] > 0) {
                    $sm = mysqli_prepare($koneksi, "INSERT INTO stock_movements (product_id, variant_id, tipe, qty, stok_sebelum, stok_sesudah, ref_type, catatan, user_id) VALUES (?,0,'awal',?,0,?,'impor','Impor CSV',?)");
                    mysqli_stmt_bind_param($sm, 'iiii', $pid, $r['stok'], $r['stok'], $uid);
                    mysqli_stmt_execute($sm); mysqli_stmt_close($sm);
                }
            }
        }
        mysqli_stmt_close($st);
        admin_log($koneksi, 'Impor produk CSV', "$n produk");
        flash_set($n ? 'ok' : 'err', "$n produk berhasil diimpor. Foto bisa ditambahkan dari menu Produk.");
        header('Location: impor_produk.php');
        exit();
    }
}

$page_title = 'Impor Produk (CSV)';
include 'components/layout_top.php';
?>
<div class="ad-head"><div><h1>Impor produk dari CSV</h1><p>Tambah banyak produk sekaligus. Foto produk ditambahkan belakangan lewat menu Produk.</p></div>
  <div class="acts"><a class="btn btn-ghost" href="?template=1"><i class="fa-solid fa-download"></i> Unduh template</a></div></div>

<?php if ($hasil === null): ?>
<form method="POST" enctype="multipart/form-data" class="panel"><?= csrf_field() ?><input type="hidden" name="aksi" value="preview">
  <div class="panel-b">
    <div class="drop" id="drop"><i class="fa-solid fa-file-csv" style="font-size:34px;color:var(--primary)"></i>
      <p style="margin:10px 0">Pilih file CSV (pemisah <b>;</b> atau <b>,</b>). Kolom: <b>nama, harga, stok, kategori, deskripsi, harga_coret</b></p>
      <input type="file" name="csv" accept=".csv,text/csv" required></div>
    <div style="margin-top:16px"><button class="btn btn-primary"><i class="fa-solid fa-eye"></i> Periksa dulu</button></div>
  </div>
</form>
<?php else: ?>
<div class="panel" style="margin-bottom:16px"><div class="panel-h"><div><h2><?= count($hasil['ok']) ?> baris siap diimpor</h2><p><?= count($hasil['err']) ?> catatan</p></div>
  <?php if ($hasil['ok']): ?><form method="POST" style="margin:0"><?= csrf_field() ?><input type="hidden" name="aksi" value="impor"><button class="btn btn-primary"><i class="fa-solid fa-check"></i> Impor sekarang</button></form><?php endif; ?></div>
  <?php if ($hasil['err']): ?><div class="panel-b"><ul style="margin:0;padding-left:18px;color:var(--red);font-size:13px"><?php foreach (array_slice($hasil['err'], 0, 30) as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
</div>
<div class="panel"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Nama</th><th class="t-right">Harga</th><th class="t-center">Stok</th><th>Kategori ID</th></tr></thead><tbody>
<?php foreach (array_slice($hasil['ok'], 0, 50) as $r): ?><tr><td><?= h($r['nama']) ?></td><td class="t-right">Rp <?= rp($r['harga']) ?></td><td class="t-center"><?= (int) $r['stok'] ?></td><td><?= $r['kid'] ? (int) $r['kid'] : '-' ?></td></tr><?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>
<?php flash_swal(); include 'components/layout_bottom.php'; ?>
