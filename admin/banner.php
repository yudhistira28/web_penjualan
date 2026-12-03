<?php
require_once __DIR__ . '/components/boot.php';

$dirBanner = __DIR__ . '/../uploads/banner';

function banner_upload($dir)
{
    if (empty($_FILES['gambar']['name']) || ($_FILES['gambar']['error'] ?? 4) !== UPLOAD_ERR_OK) { return null; }
    $f = $_FILES['gambar'];
    if ($f['size'] > 3 * 1024 * 1024) { return false; }
    $info = @getimagesize($f['tmp_name']);
    $map  = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($map[$info[2]])) { return false; }
    if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
    $nama = 'bn_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $map[$info[2]];
    return move_uploaded_file($f['tmp_name'], $dir . '/' . $nama) ? $nama : false;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok($_POST['csrf'] ?? '')) {
    $aksi = $_POST['aksi'] ?? '';
    $id   = (int) ($_POST['id'] ?? 0);

    if ($aksi === 'simpan') {
        $judul = mb_substr(trim($_POST['judul'] ?? ''), 0, 120);
        $sub   = mb_substr(trim($_POST['subjudul'] ?? ''), 0, 200);
        $tbl   = mb_substr(trim($_POST['tombol_teks'] ?? ''), 0, 40);
        $link  = mb_substr(trim($_POST['link'] ?? ''), 0, 255);
        if ($link !== '' && !preg_match('#^(https?://|index\.php|customer/|\#|/)#i', $link)) { $link = 'index.php'; }
        $warna = preg_match('/^#[0-9a-fA-F]{6}$/', $_POST['warna'] ?? '') ? $_POST['warna'] : '#e8281a';
        $urut  = (int) ($_POST['urutan'] ?? 0);
        $aktif = isset($_POST['aktif']) ? 1 : 0;
        $gbr   = banner_upload($dirBanner);

        if ($judul === '') {
            flash_set('err', 'Judul banner wajib diisi.');
        } elseif ($gbr === false) {
            flash_set('err', 'Gambar harus JPG/PNG/WEBP, maksimal 3 MB.');
        } elseif ($id > 0) {
            $st = mysqli_prepare($koneksi, "UPDATE banners SET judul=?, subjudul=?, tombol_teks=?, link=?, warna=?, urutan=?, aktif=? WHERE id=?");
            mysqli_stmt_bind_param($st, 'sssssiii', $judul, $sub, $tbl, $link, $warna, $urut, $aktif, $id);
            mysqli_stmt_execute($st); mysqli_stmt_close($st);
            if ($gbr) {
                $st = mysqli_prepare($koneksi, "UPDATE banners SET gambar=? WHERE id=?");
                mysqli_stmt_bind_param($st, 'si', $gbr, $id);
                mysqli_stmt_execute($st); mysqli_stmt_close($st);
            }
            admin_log($koneksi, 'Ubah banner', "#$id $judul");
            flash_set('ok', 'Banner diperbarui.');
        } else {
            $gbr = $gbr ?: null;
            $st = mysqli_prepare($koneksi, "INSERT INTO banners (judul, subjudul, tombol_teks, link, gambar, warna, urutan, aktif) VALUES (?,?,?,?,?,?,?,?)");
            mysqli_stmt_bind_param($st, 'ssssssii', $judul, $sub, $tbl, $link, $gbr, $warna, $urut, $aktif);
            mysqli_stmt_execute($st); mysqli_stmt_close($st);
            admin_log($koneksi, 'Tambah banner', $judul);
            flash_set('ok', 'Banner ditambahkan.');
        }
    } elseif ($aksi === 'toggle') {
        mysqli_query($koneksi, "UPDATE banners SET aktif = 1 - aktif WHERE id = $id");
        admin_log($koneksi, 'Aktif/nonaktif banner', "#$id");
        flash_set('ok', 'Status banner diubah.');
    } elseif ($aksi === 'hapus') {
        $q = mysqli_query($koneksi, "SELECT gambar FROM banners WHERE id = $id");
        $r = $q ? mysqli_fetch_assoc($q) : null;
        if ($r && $r['gambar'] && is_file($dirBanner . '/' . basename($r['gambar']))) { @unlink($dirBanner . '/' . basename($r['gambar'])); }
        mysqli_query($koneksi, "DELETE FROM banners WHERE id = $id");
        admin_log($koneksi, 'Hapus banner', "#$id");
        flash_set('ok', 'Banner dihapus.');
    }
    header('Location: banner.php');
    exit();
}

$page_title = 'Banner & Promo';
include 'components/layout_top.php';
$rows = mysqli_fetch_all(mysqli_query($koneksi, "SELECT * FROM banners ORDER BY urutan ASC, id DESC"), MYSQLI_ASSOC);
?>
<div class="ad-head">
  <div><h1>Banner &amp; promo beranda</h1><p>Ganti banner dan teks promo di beranda toko tanpa mengubah kode. Banner aktif tampil bergantian (geser otomatis).</p></div>
  <div class="acts"><button type="button" class="btn btn-primary" onclick="bukaForm()"><i class="fa-solid fa-plus"></i> Tambah banner</button></div>
</div>

<div class="bn-grid">
<?php foreach ($rows as $b):
  $bg = $b['gambar'] ? "background-image:url('" . h(img_url('../', 'banner/' . $b['gambar'])) . "')" : 'background:' . h($b['warna']);
  $d = ['id' => (int) $b['id'], 'judul' => $b['judul'], 'subjudul' => $b['subjudul'], 'tombol' => $b['tombol_teks'], 'link' => $b['link'], 'warna' => $b['warna'], 'urutan' => (int) $b['urutan'], 'aktif' => (int) $b['aktif']];
?>
  <div class="bn-card">
    <div class="bn-prev" style="<?= $bg ?>"><b><?= h($b['judul']) ?></b><span><?= h($b['subjudul']) ?></span></div>
    <div class="bn-b">
      <span class="chip <?= $b['aktif'] ? 'chip-green' : '' ?>"><?= $b['aktif'] ? 'Aktif' : 'Nonaktif' ?></span>
      <div class="row-acts">
        <button type="button" class="btn btn-ghost btn-sm" onclick='bukaForm(<?= json_encode($d, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'><i class="fa-solid fa-pen"></i></button>
        <form method="POST" style="margin:0"><?= csrf_field() ?><input type="hidden" name="aksi" value="toggle"><input type="hidden" name="id" value="<?= (int) $b['id'] ?>"><button class="btn btn-ghost btn-sm" title="Aktif/nonaktif"><i class="fa-solid fa-power-off"></i></button></form>
        <form method="POST" style="margin:0" onsubmit="return confirm('Hapus banner ini?')"><?= csrf_field() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= (int) $b['id'] ?>"><button class="btn btn-ghost btn-sm" title="Hapus"><i class="fa-solid fa-trash"></i></button></form>
      </div>
    </div>
  </div>
<?php endforeach; ?>
<?php if (!$rows): ?><div class="panel" style="grid-column:1/-1"><div class="panel-b t-center muted" style="padding:40px">Belum ada banner. Klik <b>Tambah banner</b>.</div></div><?php endif; ?>
</div>

<div class="modal" id="modal"><div class="modal-box">
  <div class="modal-head"><div><h2 id="mt">Tambah banner</h2><p>Ukuran gambar disarankan 1200&times;400 px (JPG/PNG/WEBP, maks 3 MB)</p></div><button type="button" class="modal-x" onclick="tutup()" aria-label="Tutup">&times;</button></div>
  <form method="POST" enctype="multipart/form-data" class="modal-body">
    <?= csrf_field() ?><input type="hidden" name="aksi" value="simpan"><input type="hidden" name="id" id="b_id" value="0">
    <label class="field"><span>Judul</span><input class="input" name="judul" id="b_judul" maxlength="120" required placeholder="Diskon Akhir Tahun"></label>
    <label class="field"><span>Teks pendukung</span><input class="input" name="subjudul" id="b_sub" maxlength="200" placeholder="Hemat hingga 50% untuk perlengkapan olahraga"></label>
    <div class="form-2">
      <label class="field"><span>Teks tombol</span><input class="input" name="tombol_teks" id="b_tbl" maxlength="40" placeholder="Belanja sekarang"></label>
      <label class="field"><span>Tautan tombol</span><input class="input" name="link" id="b_link" maxlength="255" placeholder="index.php#produk"></label>
    </div>
    <div class="form-2">
      <label class="field"><span>Warna latar (bila tanpa gambar)</span><input class="input" type="color" name="warna" id="b_warna" value="#e8281a" style="padding:4px"></label>
      <label class="field"><span>Urutan tampil</span><input class="input" type="number" name="urutan" id="b_urut" value="0"></label>
    </div>
    <label class="field"><span>Gambar banner (kosongkan bila tidak diganti)</span><input class="input" type="file" name="gambar" accept="image/jpeg,image/png,image/webp"></label>
    <label class="ckrow" style="margin-bottom:14px"><input type="checkbox" name="aktif" id="b_aktif" value="1" checked> Tampilkan di beranda</label>
    <div class="modal-actions"><button type="button" class="btn btn-ghost" onclick="tutup()">Batal</button><button class="btn btn-primary">Simpan</button></div>
  </form>
</div></div>
<script>
var modal=document.getElementById('modal');
function tutup(){modal.classList.remove('open')}
function bukaForm(d){d=d||{};
 document.getElementById('mt').textContent=d.id?'Edit banner':'Tambah banner';
 b_id.value=d.id||0;b_judul.value=d.judul||'';b_sub.value=d.subjudul||'';b_tbl.value=d.tombol||'';b_link.value=d.link||'';
 b_warna.value=d.warna||'#e8281a';b_urut.value=d.urutan||0;b_aktif.checked=d.id?!!d.aktif:true;modal.classList.add('open');}
modal.addEventListener('click',function(e){if(e.target===modal)tutup()});
</script>
<?php flash_swal(); include 'components/layout_bottom.php'; ?>
