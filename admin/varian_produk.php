<?php
/**
 * admin/varian_produk.php
 * Fragmen HTML (dimuat ke dalam modal di kelola_produk.php): kelola varian satu produk.
 * Aksi POST: tambah | simpan | hapus  -> selalu mengembalikan fragmen terbaru.
 */
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';
require_once '../includes/helpers.php';
require_once '../includes/order_helper.php';
ensure_schema($koneksi);

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Akses ditolak.');
}

$pid = (int) ($_REQUEST['pid'] ?? 0);
$prod = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT id, name FROM products WHERE id = $pid"));
if (!$prod) { exit('Produk tidak ditemukan.'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';
    if ($aksi === 'tambah') {
        $nama = trim($_POST['nama'] ?? '');
        $stok = max(0, (int) ($_POST['stok'] ?? 0));
        if ($nama !== '') {
            $nol = 0;
            $st = mysqli_prepare($koneksi, "INSERT INTO product_variants (product_id, nama_rasa, stok) VALUES (?, ?, ?)");
            mysqli_stmt_bind_param($st, "isi", $pid, $nama, $nol);
            mysqli_stmt_execute($st);
            $vidBaru = mysqli_insert_id($koneksi);
            mysqli_stmt_close($st);
            if ($vidBaru && $stok > 0) {
                stok_ubah($koneksi, $pid, $vidBaru, $stok, 'awal', 'varian', $vidBaru, 'Stok awal varian baru');
            }
        }
    } elseif ($aksi === 'simpan') {
        $vid  = (int) ($_POST['vid'] ?? 0);
        $nama = trim($_POST['nama'] ?? '');
        $stok = max(0, (int) ($_POST['stok'] ?? 0));
        if ($nama !== '') {
            $lama = (int) (mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT stok FROM product_variants WHERE id = $vid AND product_id = $pid"))['stok'] ?? 0);
            $st = mysqli_prepare($koneksi, "UPDATE product_variants SET nama_rasa = ? WHERE id = ? AND product_id = ?");
            mysqli_stmt_bind_param($st, "sii", $nama, $vid, $pid);
            mysqli_stmt_execute($st);
            mysqli_stmt_close($st);
            if ($stok !== $lama) {
                stok_ubah($koneksi, $pid, $vid, $stok - $lama, 'penyesuaian', 'varian', $vid, 'Stok varian diubah di editor varian');
            }
        }
    } elseif ($aksi === 'hapus') {
        $vid = (int) ($_POST['vid'] ?? 0);
        mysqli_query($koneksi, "DELETE FROM product_variants WHERE id = $vid AND product_id = $pid");
    }
}

$vars = mysqli_fetch_all(mysqli_query($koneksi, "SELECT * FROM product_variants WHERE product_id = $pid ORDER BY id ASC"), MYSQLI_ASSOC);
?>
<div class="alert alert-info"><i class="fa-solid fa-circle-info"></i><div>Varian (mis. ukuran/warna). Jika produk punya varian, pembeli <b>wajib memilih varian</b> dan stok yang dipakai adalah stok varian.</div></div>

<?php foreach ($vars as $v): ?>
<div class="rowx" style="margin-bottom:10px" data-vid="<?= (int) $v['id'] ?>">
  <input class="input v-nama" type="text" value="<?= h($v['nama_rasa']) ?>" style="flex:1" maxlength="100">
  <div class="stok-in"><button type="button" onclick="vStep(this,-1)"><i class="fa-solid fa-minus"></i></button><input class="v-stok" type="number" min="0" value="<?= (int) $v['stok'] ?>"><button type="button" onclick="vStep(this,1)"><i class="fa-solid fa-plus"></i></button></div>
  <button type="button" class="btn btn-sm btn-primary" onclick="vSimpan(<?= $pid ?>, this)"><i class="fa-solid fa-check"></i></button>
  <button type="button" class="btn btn-sm btn-danger" onclick="vHapus(<?= $pid ?>, <?= (int) $v['id'] ?>)"><i class="fa-solid fa-trash"></i></button>
</div>
<?php endforeach; ?>
<?php if (!$vars): ?><p class="muted" style="padding:10px 0 18px">Produk ini belum punya varian.</p><?php endif; ?>

<div class="rowx" style="margin-top:14px;padding-top:16px;border-top:1px dashed var(--line)">
  <input class="input" type="text" id="vn" placeholder="Nama varian baru, mis. Ukuran M" style="flex:1" maxlength="100">
  <input class="input" type="number" id="vs" min="0" value="0" style="width:90px" aria-label="Stok">
  <button type="button" class="btn btn-primary" onclick="vTambah(<?= $pid ?>)"><i class="fa-solid fa-plus"></i> Tambah</button>
</div>
