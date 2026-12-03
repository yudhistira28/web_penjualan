<?php
require_once __DIR__ . '/../includes/session.php';
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../auth/login.php?area=admin");
    exit();
}
require_once '../config/koneksi.php';
require_once '../config/kategori_helper.php';
require_once '../includes/helpers.php';

/* ===== TAMBAH / EDIT / HAPUS KATEGORI ===== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';
    $nama = trim($_POST['nama'] ?? '');
    $id   = (int) ($_POST['id'] ?? 0);

    if ($aksi === 'tambah' || $aksi === 'edit') {
        $dup = mysqli_prepare($koneksi, "SELECT id FROM categories WHERE LOWER(category_name) = LOWER(?) AND id <> ? LIMIT 1");
        mysqli_stmt_bind_param($dup, "si", $nama, $id);
        mysqli_stmt_execute($dup);
        mysqli_stmt_store_result($dup);
        $ada = mysqli_stmt_num_rows($dup) > 0;
        mysqli_stmt_close($dup);

        if ($nama === '') {
            $_SESSION['flash'] = ['err', 'Nama kategori tidak boleh kosong.'];
        } elseif ($ada) {
            $_SESSION['flash'] = ['err', 'Kategori dengan nama itu sudah ada.'];
        } elseif ($aksi === 'tambah') {
            $st = mysqli_prepare($koneksi, "INSERT INTO categories (id, category_name) SELECT COALESCE(MAX(id), 0) + 1, ? FROM categories");
            mysqli_stmt_bind_param($st, "s", $nama);
            mysqli_stmt_execute($st);
            mysqli_stmt_close($st);
            $_SESSION['flash'] = ['ok', 'Kategori "' . $nama . '" ditambahkan.'];
        } else {
            $st = mysqli_prepare($koneksi, "UPDATE categories SET category_name = ? WHERE id = ?");
            mysqli_stmt_bind_param($st, "si", $nama, $id);
            mysqli_stmt_execute($st);
            mysqli_stmt_close($st);
            $_SESSION['flash'] = ['ok', 'Kategori diperbarui.'];
        }
    } elseif ($aksi === 'hapus') {
        $n = (int) mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) AS n FROM products WHERE category_id = $id"))['n'];
        if ($n > 0) {
            $_SESSION['flash'] = ['err', "Kategori masih dipakai $n produk. Pindahkan atau hapus produknya dulu."];
        } else {
            mysqli_query($koneksi, "DELETE FROM categories WHERE id = $id");
            $_SESSION['flash'] = ['ok', 'Kategori dihapus.'];
        }
    }
    header("Location: kategori.php");
    exit();
}

$page_title = 'Kategori';
include 'components/layout_top.php';

$rows = mysqli_fetch_all(mysqli_query($koneksi, "
    SELECT c.id, c.category_name, COUNT(p.id) AS jml, COALESCE(SUM(p.stock), 0) AS stok
    FROM categories c LEFT JOIN products p ON p.category_id = c.id
    GROUP BY c.id, c.category_name ORDER BY c.id
"), MYSQLI_ASSOC);
$maks = 1;
foreach ($rows as $r) { $maks = max($maks, (int) $r['jml']); }
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
?>
<div class="ad-head">
  <div><h1>Kategori produk</h1><p>Kategori otomatis muncul di menu, filter, dan beranda toko.</p></div>
  <div class="acts"><button type="button" class="btn btn-primary" onclick="bukaForm()"><i class="fa-solid fa-plus"></i> Tambah kategori</button></div>
</div>

<div class="panel">
  <div class="tbl-wrap">
    <table class="tbl">
      <thead><tr><th>Kategori</th><th>Sebaran produk</th><th class="t-center">Produk</th><th class="t-center">Total stok</th><th class="t-center">Aksi</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><div class="pbox"><span class="avatar"><i class="fa-solid <?= h(kategori_icon($r['category_name'])) ?>"></i></span><div><b><?= h($r['category_name']) ?></b><small>ID #<?= (int) $r['id'] ?></small></div></div></td>
          <td style="min-width:160px"><div class="bar-h"><b style="width:<?= round($r['jml'] / $maks * 100) ?>%"></b></div></td>
          <td class="t-center"><span class="chip chip-orange"><?= (int) $r['jml'] ?> produk</span></td>
          <td class="t-center"><?= (int) $r['stok'] ?></td>
          <td><div class="row-acts">
            <button type="button" class="btn btn-ghost btn-sm" onclick="bukaForm(<?= (int) $r['id'] ?>, <?= json_encode($r['category_name'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)"><i class="fa-solid fa-pen"></i> Edit</button>
            <button type="button" class="btn btn-danger btn-sm" onclick="hapusKat(<?= (int) $r['id'] ?>, <?= (int) $r['jml'] ?>)"><i class="fa-solid fa-trash"></i> Hapus</button>
          </div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="5" class="t-center muted" style="padding:40px">Belum ada kategori.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="modal" id="modal">
  <div class="modal-box">
    <div class="modal-head"><div><h2 id="mt">Tambah kategori</h2><p>Nama kategori tampil di toko</p></div><button type="button" class="modal-x" onclick="tutup()" aria-label="Tutup">&times;</button></div>
    <form method="POST" class="modal-body">
      <input type="hidden" name="aksi" id="aksi" value="tambah">
      <input type="hidden" name="id" id="id" value="0">
      <label class="field"><span>Nama kategori</span><input class="input" type="text" name="nama" id="nama" maxlength="100" required placeholder="mis. Panahan"></label>
      <div class="modal-actions"><button type="button" class="btn btn-ghost" onclick="tutup()">Batal</button><button type="submit" class="btn btn-primary">Simpan</button></div>
    </form>
  </div>
</div>
<form method="POST" id="fHapus" style="display:none"><input name="aksi" value="hapus"><input name="id" id="hid"></form>

<script>
var modal = document.getElementById('modal');
function tutup(){ modal.classList.remove('open'); }
function bukaForm(id, nama){
  document.getElementById('mt').textContent = id ? 'Edit kategori' : 'Tambah kategori';
  document.getElementById('aksi').value = id ? 'edit' : 'tambah';
  document.getElementById('id').value = id || 0;
  document.getElementById('nama').value = nama || '';
  modal.classList.add('open');
  setTimeout(function(){ document.getElementById('nama').focus(); }, 60);
}
function hapusKat(id, jml){
  if (jml > 0) { Swal.fire({icon:'info', title:'Tidak bisa dihapus', text:'Kategori masih dipakai ' + jml + ' produk.'}); return; }
  Swal.fire({title:'Hapus kategori?', icon:'warning', showCancelButton:true, confirmButtonColor:'#e8281a', confirmButtonText:'Hapus', cancelButtonText:'Batal'})
  .then(function(r){ if (r.isConfirmed) { document.getElementById('hid').value = id; document.getElementById('fHapus').submit(); } });
}
modal.addEventListener('click', function(e){ if (e.target === modal) tutup(); });
<?php if ($flash): ?>Swal.fire({icon:<?= json_encode($flash[0] === 'ok' ? 'success' : 'error') ?>, title:<?= json_encode($flash[0] === 'ok' ? 'Berhasil' : 'Gagal') ?>, text:<?= json_encode($flash[1]) ?>, timer:2200, showConfirmButton:false});<?php endif; ?>
</script>
<?php include 'components/layout_bottom.php'; ?>
