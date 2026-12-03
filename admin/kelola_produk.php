<?php
require_once __DIR__ . '/../includes/session.php';
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') != 'admin') {
    header("Location: ../auth/login.php?area=admin");
    exit();
}
require_once '../config/koneksi.php';
require_once '../includes/helpers.php';
require_once '../includes/produk_ext.php';
require_once '../includes/order_helper.php';
ensure_produk_ext($koneksi);
ensure_schema($koneksi);

/* =========================
   HANDLE ACTION
========================= */
function simpan_gambar($field, &$pesan)
{
    if (empty($_FILES[$field]['name']) || $_FILES[$field]['error'] !== UPLOAD_ERR_OK) {
        return '';
    }
    $ext = strtolower(pathinfo($_FILES[$field]['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'])) {
        $pesan = "Format gambar harus JPG, PNG, WEBP, atau GIF.";
        return '';
    }
    $dir = "../uploads/";
    if (!is_dir($dir)) { mkdir($dir, 0777, true); }
    $nama = time() . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', basename($_FILES[$field]['name']));
    if (!move_uploaded_file($_FILES[$field]['tmp_name'], $dir . $nama)) {
        $pesan = "Gagal mengupload gambar. Periksa permission folder uploads.";
        return '';
    }
    return $nama;
}

// deskripsi, spesifikasi, harga coret, dan foto tambahan
function simpan_info_produk($koneksi, $pid, &$pesan)
{
    $desk  = trim($_POST['description'] ?? '');
    $spek  = trim($_POST['specs'] ?? '');
    $harga = (float) ($_POST['price'] ?? 0);
    $asli  = (float) ($_POST['original_price'] ?? 0);
    if ($asli > 0 && $asli <= $harga) { $pesan = 'Harga sebelum diskon harus lebih tinggi dari harga jual, jadi tidak disimpan.'; $asli = 0; }
    $asli = $asli > 0 ? $asli : null;

    $st = mysqli_prepare($koneksi, "UPDATE products SET description=?, specs=?, original_price=? WHERE id=?");
    mysqli_stmt_bind_param($st, "ssdi", $desk, $spek, $asli, $pid);
    mysqli_stmt_execute($st);

    foreach ((array) ($_POST['hapus_foto'] ?? []) as $fid) {
        $fid = (int) $fid;
        $d = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT image FROM product_images WHERE id=$fid AND product_id=$pid"));
        if (!$d) { continue; }
        if (is_file("../uploads/" . basename($d['image']))) { @unlink("../uploads/" . basename($d['image'])); }
        mysqli_query($koneksi, "DELETE FROM product_images WHERE id=$fid");
    }

    $ada = (int) mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) AS n FROM product_images WHERE product_id=$pid"))['n'];
    foreach (simpan_banyak_gambar('foto_lain', '', max(0, 8 - $ada), 2 * 1048576, $pesan) as $nama) {
        $st = mysqli_prepare($koneksi, "INSERT INTO product_images (product_id, image) VALUES (?, ?)");
        mysqli_stmt_bind_param($st, "is", $pid, $nama);
        mysqli_stmt_execute($st);
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';
    $pesan  = '';

    if ($action == 'tambah') {
        $name  = trim($_POST['name']);
        $price = (float) $_POST['price'];
        $stock = (int) $_POST['stock'];
        $cat   = (int) $_POST['category_id'];
        $image = simpan_gambar('image', $pesan);

        // produk dibuat dengan stok 0, lalu stok awal dicatat di riwayat stok
        $nol = 0;
        $st = mysqli_prepare($koneksi, "INSERT INTO products(name, price, stock, image, category_id) VALUES(?,?,?,?,?)");
        mysqli_stmt_bind_param($st, "sdisi", $name, $price, $nol, $image, $cat);
        mysqli_stmt_execute($st);
        $newId = (int) mysqli_insert_id($koneksi);
        mysqli_stmt_close($st);
        if ($newId && $stock > 0) {
            stok_ubah($koneksi, $newId, 0, $stock, 'awal', 'produk', $newId, 'Stok awal produk baru');
        }
        simpan_info_produk($koneksi, $newId, $pesan);
        $_SESSION['notif'] = "Produk berhasil ditambahkan!" . ($stock > 0 ? " Stok awal $stock tercatat." : "");
    }
    elseif ($action == 'edit') {
        $id    = (int) $_POST['id'];
        $name  = trim($_POST['name']);
        $price = (float) $_POST['price'];
        $stock = (int) $_POST['stock'];
        $cat   = (int) $_POST['category_id'];
        $image = $_POST['image_lama'] ?? '';

        $baru = simpan_gambar('image', $pesan);
        if ($baru !== '') {
            if (!empty($image) && file_exists("../uploads/" . $image)) { @unlink("../uploads/" . $image); }
            $image = $baru;
        }
        $stokLama = (int) (mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT stock FROM products WHERE id = $id"))['stock'] ?? 0);
        $st = mysqli_prepare($koneksi, "UPDATE products SET name=?, price=?, category_id=?, image=? WHERE id=?");
        mysqli_stmt_bind_param($st, "sdisi", $name, $price, $cat, $image, $id);
        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
        if ($stock !== $stokLama) {
            stok_ubah($koneksi, $id, 0, $stock - $stokLama, 'penyesuaian', 'produk', $id, 'Stok diubah lewat edit produk');
        }
        simpan_info_produk($koneksi, $id, $pesan);
        $_SESSION['notif'] = "Produk berhasil diupdate!";
    }
    elseif ($action == 'hapus') {
        $id = (int) $_POST['id'];
        $d = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT image FROM products WHERE id='$id'"));
        if (!empty($d['image']) && file_exists("../uploads/" . $d['image'])) { @unlink("../uploads/" . $d['image']); }
        // foto tambahan ikut dihapus hanya bila produknya benar-benar terhapus
        $lain = mysqli_fetch_all(mysqli_query($koneksi, "SELECT image FROM product_images WHERE product_id=$id"), MYSQLI_ASSOC);
        mysqli_query($koneksi, "DELETE FROM products WHERE id='$id'");
        if (mysqli_affected_rows($koneksi) > 0) {
            foreach ($lain as $l) { @unlink("../uploads/" . basename($l['image'])); }
            mysqli_query($koneksi, "DELETE FROM product_images WHERE product_id=$id");
            mysqli_query($koneksi, "DELETE FROM product_favorites WHERE product_id=$id");
        }
        $_SESSION['notif'] = "Produk berhasil dihapus!";
    }
    if ($pesan !== '') { $_SESSION['pesan_gagal'] = $pesan; }
    header("Location: kelola_produk.php");
    exit();
}

$page_title = 'Kelola Produk';
include 'components/layout_top.php';

$products = mysqli_query($koneksi, "
    SELECT p.*, c.category_name
    FROM products p
    LEFT JOIN categories c ON p.category_id=c.id
    ORDER BY p.id DESC
");
$punyaParent = ($rsCol = mysqli_query($koneksi, "SHOW COLUMNS FROM categories LIKE 'parent_id'")) && mysqli_num_rows($rsCol) > 0;
if ($punyaParent) {
    // Urut: kategori utama, lalu sub-kategorinya; label sub = "Induk › Sub"
    $categories = mysqli_fetch_all(mysqli_query($koneksi, "
        SELECT c.id,
               IF(c.parent_id IS NULL, c.category_name, CONCAT(pr.category_name, ' › ', c.category_name)) AS category_name
        FROM categories c LEFT JOIN categories pr ON pr.id = c.parent_id
        ORDER BY COALESCE(c.parent_id, c.id), (c.parent_id IS NOT NULL), c.id
    "), MYSQLI_ASSOC);
} else {
    $categories = mysqli_fetch_all(mysqli_query($koneksi, "SELECT * FROM categories"), MYSQLI_ASSOC);
}
$fotoLain = [];
$rsFoto = mysqli_query($koneksi, "SELECT id, product_id, image FROM product_images ORDER BY id");
while ($r = mysqli_fetch_assoc($rsFoto)) { $fotoLain[(int) $r['product_id']][] = ['id' => (int) $r['id'], 'image' => $r['image']]; }
$notif = $_SESSION['notif'] ?? '';
$gagal = $_SESSION['pesan_gagal'] ?? '';
unset($_SESSION['notif'], $_SESSION['pesan_gagal']);
?>
<div class="ad-head">
  <div><h1>Kelola produk</h1><p>Tambah, edit, dan kelola semua produk toko.</p></div>
  <div class="acts"><a href="inventori.php?export=1" class="btn"><i class="fa-solid fa-file-csv"></i> Ekspor</a><button type="button" class="btn btn-primary" onclick="openModal()"><i class="fa-solid fa-plus"></i> Tambah produk</button></div>
</div>

<div class="panel">
  <div class="tb">
    <div class="search"><i class="fa-solid fa-magnifying-glass"></i><input class="input" id="cariProduk" type="search" placeholder="Cari nama produk atau kategori..."></div>
    <select class="select" id="fKat" style="width:auto;min-width:180px;height:40px">
      <option value="">Semua kategori</option>
      <?php foreach ($categories as $c): ?><option value="<?= h(strtolower($c['category_name'])) ?>"><?= h($c['category_name']) ?></option><?php endforeach; ?>
    </select>
    <span class="muted" id="infoJml"></span>
  </div>
  <div class="tbl-wrap">
    <table class="tbl" id="tblProduk">
      <thead><tr><th>Produk</th><th class="t-center">Kategori</th><th class="t-center">Harga</th><th class="t-center">Stok</th><th class="t-center">Aksi</th></tr></thead>
      <tbody>
      <?php while ($p = mysqli_fetch_assoc($products)): ?>
        <tr data-cari="<?= h(strtolower($p['name'] . ' ' . $p['category_name'])) ?>" data-kat="<?= h(strtolower((string) $p['category_name'])) ?>">
          <td>
            <div class="pbox">
              <img class="pimg" src="<?= h(img_url('../', $p['image'])) ?>" alt="" onerror="this.onerror=null;this.src='../uploads/no-image.png'">
              <div><b><?= h($p['name']) ?></b><small>ID #<?= (int) $p['id'] ?></small></div>
            </div>
          </td>
          <td class="t-center"><span class="chip chip-blue"><?= h($p['category_name'] ?: 'Lainnya') ?></span></td>
          <td class="t-center"><span class="price-t">Rp <?= rp($p['price']) ?></span></td>
          <td class="t-center"><span class="chip <?= $p['stock'] < 5 ? 'chip-red' : 'chip-green' ?>"><?= (int) $p['stock'] ?> stok</span></td>
          <td>
            <div class="row-acts">
              <button type="button" class="btn btn-ghost btn-sm" onclick='editProduk(<?= json_encode([
                  "id" => (int) $p["id"], "name" => $p["name"], "price" => $p["price"], "stock" => (int) $p["stock"],
                  "cat" => (int) $p["category_id"], "image" => $p["image"],
                  "desc" => (string) $p["description"], "specs" => (string) $p["specs"], "asli" => $p["original_price"],
                  "foto" => $fotoLain[(int) $p["id"]] ?? []
              ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'><i class="fa-solid fa-pen"></i> Edit</button>
              <button type="button" class="btn btn-ghost btn-sm" onclick="bukaVarian(<?= (int) $p['id'] ?>, <?= json_encode($p['name'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)"><i class="fa-solid fa-sliders"></i> Varian</button>
              <button type="button" class="btn btn-danger btn-sm" onclick="hapusProduk(<?= (int) $p['id'] ?>)"><i class="fa-solid fa-trash"></i> Hapus</button>
            </div>
          </td>
        </tr>
      <?php endwhile; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- MODAL -->
<div class="modal" id="modal">
  <div class="modal-box">
    <div class="modal-head">
      <div><h2 id="modalTitle">Form produk</h2><p>Tambahkan atau edit produk</p></div>
      <button type="button" class="modal-x" onclick="closeModal()" aria-label="Tutup">&times;</button>
    </div>
    <form method="POST" enctype="multipart/form-data" class="modal-body" id="formProduk">
      <input type="hidden" name="action" id="action">
      <input type="hidden" name="id" id="id">
      <input type="hidden" name="image_lama" id="image_lama">

      <label class="field"><span>Nama produk</span><input class="input" type="text" name="name" id="name" placeholder="Masukkan nama produk" required></label>
      <div class="form-2">
        <label class="field"><span>Harga (Rp)</span><input class="input" type="number" name="price" id="price" min="0" step="any" placeholder="0" required></label>
        <label class="field"><span>Stok</span><input class="input" type="number" name="stock" id="stock" min="0" placeholder="0" required></label>
      </div>
      <label class="field"><span>Harga sebelum diskon (opsional)</span><input class="input" type="number" name="original_price" id="original_price" min="0" step="any" placeholder="Kosongkan bila tidak ada diskon"></label>
      <label class="field"><span>Kategori</span>
        <select class="select" name="category_id" id="category_id">
          <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>"><?= h($c['category_name']) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label class="field"><span>Gambar produk</span>
        <input class="input" type="file" name="image" accept=".jpg,.jpeg,.png,.webp,.gif" onchange="previewImg(event)">
        <img id="preview" class="pimg" style="display:none;width:110px;height:110px;margin-top:12px" alt="">
      </label>
      <label class="field"><span>Foto tambahan (maks. 8, tiap foto 2 MB)</span>
        <input class="input" type="file" name="foto_lain[]" accept=".jpg,.jpeg,.png,.webp" multiple>
      </label>
      <div id="fotoAda" style="display:flex;flex-wrap:wrap;gap:12px;margin-bottom:16px"></div>
      <label class="field"><span>Spesifikasi (satu baris satu data, format Nama: Isi)</span>
        <textarea class="textarea" name="specs" id="specs" placeholder="Merek: Arena&#10;Bahan: Silikon&#10;Garansi: 7 hari"></textarea></label>
      <label class="field"><span>Deskripsi produk</span>
        <textarea class="textarea" name="description" id="description" style="min-height:140px" placeholder="Jelaskan produk ini..."></textarea></label>
      <div class="modal-actions">
        <button type="button" class="btn btn-ghost" onclick="closeModal()">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan</button>
      </div>
    </form>
  </div>
</div>

<!-- MODAL VARIAN -->
<div class="modal" id="modalVarian">
  <div class="modal-box">
    <div class="modal-head"><div><h2>Varian produk</h2><p id="vJudul"></p></div><button type="button" class="modal-x" onclick="document.getElementById('modalVarian').classList.remove('open')" aria-label="Tutup">&times;</button></div>
    <div class="modal-body" id="vBody"></div>
  </div>
</div>

<script>
var modal = document.getElementById('modal');
var vPid = 0;
function vMuat(html){ document.getElementById('vBody').innerHTML = html; }
function bukaVarian(pid, nama){
  vPid = pid;
  document.getElementById('vJudul').textContent = nama;
  document.getElementById('modalVarian').classList.add('open');
  vMuat('<p class="muted">Memuat...</p>');
  fetch('varian_produk.php?pid=' + pid).then(function(r){ return r.text(); }).then(vMuat);
}
function vKirim(pid, data){
  var b = new URLSearchParams(data); b.append('pid', pid);
  return fetch('varian_produk.php', {method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:b.toString()}).then(function(r){ return r.text(); }).then(vMuat);
}
function vStep(btn, d){ var i = btn.parentNode.querySelector('input'); i.value = Math.max(0, (parseInt(i.value) || 0) + d); }
function vTambah(pid){
  var n = document.getElementById('vn').value.trim();
  if (!n) { document.getElementById('vn').focus(); return; }
  vKirim(pid, {aksi:'tambah', nama:n, stok:document.getElementById('vs').value});
}
function vSimpan(pid, btn){
  var row = btn.closest('[data-vid]');
  vKirim(pid, {aksi:'simpan', vid:row.dataset.vid, nama:row.querySelector('.v-nama').value, stok:row.querySelector('.v-stok').value});
}
function vHapus(pid, vid){
  Swal.fire({title:'Hapus varian ini?', icon:'warning', showCancelButton:true, confirmButtonColor:'#e8281a', confirmButtonText:'Hapus', cancelButtonText:'Batal'})
  .then(function(r){ if (r.isConfirmed) vKirim(pid, {aksi:'hapus', vid:vid}); });
}
document.getElementById('modalVarian').addEventListener('click', function(e){ if (e.target === this) this.classList.remove('open'); });

function openModal(){
  document.getElementById('formProduk').reset();
  document.getElementById('action').value = 'tambah';
  document.getElementById('modalTitle').textContent = 'Tambah produk';
  document.getElementById('preview').style.display = 'none';
  document.getElementById('fotoAda').innerHTML = '';
  modal.classList.add('open');
}
function closeModal(){ modal.classList.remove('open'); }

function editProduk(d){
  openModal();
  document.getElementById('modalTitle').textContent = 'Edit produk';
  document.getElementById('action').value = 'edit';
  document.getElementById('id').value = d.id;
  document.getElementById('name').value = d.name;
  document.getElementById('price').value = d.price;
  document.getElementById('stock').value = d.stock;
  document.getElementById('category_id').value = d.cat;
  document.getElementById('image_lama').value = d.image || '';
  document.getElementById('description').value = d.desc || '';
  document.getElementById('specs').value = d.specs || '';
  document.getElementById('original_price').value = d.asli || '';
  d.foto.forEach(function(f){
    var l = document.createElement('label'), im = document.createElement('img'), c = document.createElement('input');
    l.style.cssText = 'display:grid;justify-items:center;gap:4px;font-size:12px';
    im.src = '../uploads/' + encodeURIComponent(f.image); im.alt = '';
    im.style.cssText = 'width:70px;height:70px;object-fit:cover;border-radius:8px';
    c.type = 'checkbox'; c.name = 'hapus_foto[]'; c.value = f.id;
    var t = document.createElement('span'); t.appendChild(c); t.appendChild(document.createTextNode(' Hapus'));
    l.appendChild(im); l.appendChild(t);
    document.getElementById('fotoAda').appendChild(l);
  });
  if (d.image) {
    var img = document.getElementById('preview');
    img.src = '../uploads/' + d.image;
    img.style.display = 'block';
  }
}

function previewImg(e){
  var f = e.target.files[0];
  if (!f) return;
  var r = new FileReader();
  r.onload = function(){ var img = document.getElementById('preview'); img.src = r.result; img.style.display = 'block'; };
  r.readAsDataURL(f);
}

function hapusProduk(id){
  Swal.fire({
    title: 'Yakin ingin menghapus?', text: 'Produk akan dihapus permanen!', icon: 'warning',
    showCancelButton: true, confirmButtonColor: '#D93025', cancelButtonColor: '#8A8A8A',
    confirmButtonText: 'Hapus', cancelButtonText: 'Batal'
  }).then(function(r){
    if (!r.isConfirmed) return;
    var f = document.createElement('form');
    f.method = 'POST';
    f.innerHTML = '<input name="action" value="hapus"><input name="id" value="' + id + '">';
    document.body.appendChild(f);
    f.submit();
  });
}

// pencarian cepat di tabel
(function(){
  var cari = document.getElementById('cariProduk'), fk = document.getElementById('fKat');
  var rows = document.querySelectorAll('#tblProduk tbody tr');
  var info = document.getElementById('infoJml');
  function terapkan(){
    var q = cari.value.trim().toLowerCase(), k = fk.value, n = 0;
    rows.forEach(function(r){ var ok = r.dataset.cari.indexOf(q) !== -1 && (!k || r.dataset.kat === k); r.style.display = ok ? '' : 'none'; if (ok) n++; });
    info.textContent = n + ' produk';
  }
  cari.addEventListener('input', terapkan); fk.addEventListener('change', terapkan); terapkan();
})();

modal.addEventListener('click', function(e){ if (e.target === modal) closeModal(); });

<?php if ($notif): ?>
Swal.fire({icon:'success', title:'Sukses', text:<?= json_encode($notif) ?>, timer:1800, showConfirmButton:false});
<?php endif; ?>
<?php if ($gagal): ?>
Swal.fire({icon:'error', title:'Perhatian', text:<?= json_encode($gagal) ?>});
<?php endif; ?>
</script>
<?php include 'components/layout_bottom.php'; ?>
