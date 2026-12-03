<?php
require_once __DIR__ . '/../includes/session.php';
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../auth/login.php?area=admin");
    exit();
}
require_once '../config/koneksi.php';
require_once '../includes/helpers.php';

$fields = [
    'nama_toko'         => ['Nama toko', 'text', 'Tampil di judul halaman dan footer.'],
    'tagline'           => ['Tagline', 'text', 'Kalimat singkat di bawah nama toko.'],
    'telepon'           => ['Telepon', 'text', 'Tampil di topbar dan footer.'],
    'email'             => ['Email', 'email', ''],
    'alamat'            => ['Alamat', 'text', ''],
    'jam'               => ['Jam operasional', 'text', ''],
    'whatsapp'          => ['Link WhatsApp', 'text', 'Format: https://wa.me/62812xxxxxxx'],
    'instagram'         => ['Link Instagram', 'text', ''],
    'facebook'          => ['Link Facebook', 'text', ''],
    'tiktok'            => ['Link TikTok', 'text', ''],
    'min_gratis_ongkir' => ['Minimal belanja gratis ongkir (Rp)', 'number', 'Tampil di keranjang dan informasi toko.'],
    'ongkir_reguler'    => ['Ongkir Reguler (Rp)', 'number', 'Biaya kirim Reguler (2-4 hari). Gratis bila belanja mencapai batas gratis ongkir.'],
    'ongkir_express'    => ['Ongkir Express (Rp)', 'number', 'Biaya kirim Express (1-2 hari). Tidak ikut gratis ongkir.'],
    'bank_rekening'     => ['Rekening transfer bank', 'text', 'Tampil di halaman pembayaran pelanggan. Mis. BCA 1234567890 a.n. Nama Toko'],
    'batas_bayar_jam'   => ['Batas waktu bayar (jam)', 'number', 'Pesanan non-COD harus dibayar dalam waktu ini.'],
    'pengumuman'        => ['Pengumuman topbar', 'text', 'Teks badge merah di bagian paling atas toko. Kosongkan untuk menyembunyikan.'],
];

// ---- Tampilan beranda: lencana banner, 3 strip, 2 kartu samping, jumlah produk terlaris ----
$fields_home = [
    'hero_lencana'    => ['Lencana di banner besar', 'text', 'Tulisan bulat kecil di atas judul banner. Nama pelanggan ("Halo, ...") ditambahkan otomatis.'],
    'terlaris_jumlah' => ['Jumlah kartu "Produk Terlaris"', 'select', 'Daftar otomatis: produk dengan penjualan (pesanan selesai) terbanyak, berganti sendiri.'],
    'hemat_jumlah'    => ['Jumlah produk "Harga Hemat"', 'select', 'Daftar otomatis di blok "Belanja Hemat" (bagian bawah beranda): produk termurah yang stoknya ada. Tombol "Lihat semua" membuka halaman khusus Harga Hemat.'],
    'kartu_ganti_detik' => ['Kecepatan ganti foto kartu', 'select', 'Foto di dua kartu samping banner berganti otomatis (terlaris / hemat). Pilih "Tidak berganti" untuk menahan foto pertama.'],
    'strip1_judul'    => ['Strip 1 - judul', 'text', ''],
    'strip1_sub'      => ['Strip 1 - keterangan', 'text', ''],
    'strip2_judul'    => ['Strip 2 - judul', 'text', ''],
    'strip2_sub'      => ['Strip 2 - keterangan', 'text', ''],
    'strip3_judul'    => ['Strip 3 - judul', 'text', ''],
    'strip3_sub'      => ['Strip 3 - keterangan', 'text', ''],
    'kartu1_label'    => ['Kartu atas - teks kecil', 'text', 'Foto produk otomatis berganti dari daftar terlaris. Kartu ditekan = turun ke bagian Produk Terlaris. Foto bisa diganti di panel "Foto kartu beranda" di bawah.'],
    'kartu1_judul'    => ['Kartu atas - judul', 'text', ''],
    'kartu1_tombol'   => ['Kartu atas - teks link', 'text', ''],
    'kartu1_warna_a'  => ['Kartu atas - warna awal', 'color', ''],
    'kartu1_warna_b'  => ['Kartu atas - warna akhir', 'color', ''],
    'kartu2_label'    => ['Kartu bawah - teks kecil', 'text', 'Foto produk otomatis berganti dari daftar harga hemat. Kartu ditekan = turun ke bagian Harga Hemat. Foto bisa diganti di panel "Foto kartu beranda" di bawah.'],
    'kartu2_judul'    => ['Kartu bawah - judul', 'text', 'Tulis {harga} untuk harga termurah otomatis. Contoh: Mulai Rp {harga}'],
    'kartu2_tombol'   => ['Kartu bawah - teks link', 'text', ''],
    'kartu2_warna_a'  => ['Kartu bawah - warna awal', 'color', ''],
    'kartu2_warna_b'  => ['Kartu bawah - warna akhir', 'color', ''],
];
$fields_all = $fields + $fields_home;

// ---- Foto kartu beranda: disimpan di uploads/kartu/ dengan nama tetap (tanpa perlu ubah database) ----
$kartuSlot = [
    'kartu1-latar' => ['Kartu atas - foto latar',   'Foto besar di belakang tulisan. Disarankan lebar, sekitar 800 x 300 px. Kosong = pakai warna.'],
    'kartu1-bulat' => ['Kartu atas - foto produk',   'Foto kotak di sisi kanan kartu. Kosong = berganti otomatis dari produk terlaris (diisi manual = tidak berganti).'],
    'kartu2-latar' => ['Kartu bawah - foto latar',  'Foto besar di belakang tulisan. Disarankan lebar, sekitar 800 x 300 px. Kosong = pakai warna.'],
    'kartu2-bulat' => ['Kartu bawah - foto produk',  'Foto kotak di sisi kanan kartu. Kosong = berganti otomatis dari produk hemat (diisi manual = tidak berganti).'],
];
$kartuDir = dirname(__DIR__) . '/uploads/kartu/';
$kartuCari = function ($base) use ($kartuDir) {
    foreach (['jpg', 'jpeg', 'png', 'webp'] as $e) { if (is_file($kartuDir . $base . '.' . $e)) { return $base . '.' . $e; } }
    return '';
};
$kartuHapus = function ($base) use ($kartuDir) {
    foreach (['jpg', 'jpeg', 'png', 'webp'] as $e) { if (is_file($kartuDir . $base . '.' . $e)) { @unlink($kartuDir . $base . '.' . $e); } }
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($fields_all as $k => $meta) {
        $v = trim($_POST[$k] ?? '');
        if ($meta[1] === 'color' && !preg_match('/^#[0-9a-fA-F]{6}$/', $v)) { $v = setting_defaults()[$k]; }
        if ($k === 'terlaris_jumlah') { $v = (string) (in_array((int) $v, [2, 4, 6], true) ? (int) $v : 2); }
        if ($k === 'hemat_jumlah') { $v = (string) (in_array((int) $v, [5, 8, 10], true) ? (int) $v : 5); }
        if ($k === 'kartu_ganti_detik') { $v = (string) (in_array((int) $v, [0, 3, 4, 6, 8], true) ? (int) $v : 4); }
        if (in_array($k, ['min_gratis_ongkir', 'ongkir_reguler', 'ongkir_express'], true)) { $v = (string) max(0, (int) $v); }
        if ($k === 'batas_bayar_jam') { $v = (string) max(1, (int) $v); }
        setting_save($koneksi, $k, $v);   // nilai kosong tetap disimpan (mis. sembunyikan pengumuman)
    }
    $galat = [];
    $tipeOk = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    foreach ($kartuSlot as $base => $meta) {
        if (!empty($_POST['hapus_' . $base])) { $kartuHapus($base); continue; }
        $f = $_FILES['foto_' . $base] ?? null;
        if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) { continue; }
        if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE || $f['size'] > 4 * 1024 * 1024) { $galat[] = $meta[0] . ': ukuran terlalu besar (maks. 2-4 MB, kecilkan fotonya)'; continue; }
        if ($f['error'] !== UPLOAD_ERR_OK) { $galat[] = $meta[0] . ': gagal diunggah'; continue; }
        $info = @getimagesize($f['tmp_name']);
        if (!$info || !isset($tipeOk[$info[2]])) { $galat[] = $meta[0] . ': harus berformat JPG, PNG, atau WEBP'; continue; }
        if (!is_dir($kartuDir)) { @mkdir($kartuDir, 0755, true); }
        $kartuHapus($base);
        if (!@move_uploaded_file($f['tmp_name'], $kartuDir . $base . '.' . $tipeOk[$info[2]])) { $galat[] = $meta[0] . ': tidak bisa disimpan (cek izin folder uploads)'; }
    }
    $_SESSION['flash'] = $galat
        ? ['warn', 'Pengaturan disimpan, tetapi ' . implode('; ', $galat) . '.']
        : ['ok', 'Pengaturan toko disimpan. Perubahan langsung tampil di toko.'];
    header("Location: pengaturan.php");
    exit();
}

$page_title = 'Pengaturan';
include 'components/layout_top.php';
$val = settings_all($koneksi) + ['hemat_jumlah' => '5', 'kartu_ganti_detik' => '4'];
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
?>
<div class="ad-head">
  <div><h1>Pengaturan toko</h1><p>Informasi toko yang tampil di topbar, footer, dan halaman pelanggan.</p></div>
</div>

<form method="POST" enctype="multipart/form-data" style="max-width:900px">
<?php
$render = function ($list) use ($val) {
  foreach ($list as $k => $meta):
    $full = in_array($k, ['alamat', 'pengumuman', 'whatsapp', 'bank_rekening', 'hero_lencana', 'kartu2_judul']);
    $cur  = trim($val[$k] ?? '');
?>
      <label class="field <?= $full ? 'full' : '' ?>">
        <span><?= h($meta[0]) ?></span>
        <?php if ($meta[1] === 'select'): ?>
          <select class="input" name="<?= h($k) ?>">
            <?php if ($k === 'kartu_ganti_detik'): foreach ([0 => 'Tidak berganti', 3 => 'Cepat (3 detik)', 4 => 'Normal (4 detik)', 6 => 'Santai (6 detik)', 8 => 'Lambat (8 detik)'] as $n => $lb): ?><option value="<?= $n ?>" <?= (int) $cur === $n ? 'selected' : '' ?>><?= h($lb) ?></option><?php endforeach;
            else: foreach (($k === 'hemat_jumlah' ? [5, 8, 10] : [2, 4, 6]) as $n): ?><option value="<?= $n ?>" <?= (int) $cur === $n ? 'selected' : '' ?>><?= $n ?> produk</option><?php endforeach; endif; ?>
          </select>
        <?php elseif ($meta[1] === 'color'): ?>
          <input class="input" type="color" name="<?= h($k) ?>" value="<?= h(preg_match('/^#[0-9a-fA-F]{6}$/', $cur) ? $cur : '#000000') ?>" style="height:44px;padding:4px">
        <?php else: ?>
          <input class="input" type="<?= h($meta[1]) ?>" name="<?= h($k) ?>" value="<?= h($cur) ?>" <?= $meta[1] === 'number' ? 'min="0"' : '' ?>>
        <?php endif; ?>
        <?php if ($meta[2]): ?><div class="hint"><?= h($meta[2]) ?></div><?php endif; ?>
      </label>
<?php endforeach; };
?>
  <div class="panel">
    <div class="panel-h"><div><h2>Profil &amp; kontak</h2><p>Disimpan di database, tidak perlu mengedit kode.</p></div></div>
    <div class="panel-b set-grid" style="padding:24px 26px"><?php $render($fields); ?></div>
  </div>

  <div class="panel" style="margin-top:18px">
    <div class="panel-h"><div><h2>Tampilan beranda</h2><p>Teks, warna, daftar terlaris, daftar harga hemat, dan kecepatan ganti foto kartu di beranda. Judul, foto, dan tombol banner besar diatur di menu Banner &amp; Promo.</p></div></div>
    <div class="panel-b set-grid" style="padding:24px 26px">
      <?php $render($fields_home); ?>
      <div class="full" style="display:flex;justify-content:flex-end;margin-top:6px"><button type="submit" class="btn btn-primary btn-lg"><i class="fa-solid fa-check"></i> Simpan pengaturan</button></div>
    </div>
  </div>

  <div class="panel" style="margin-top:18px">
    <div class="panel-h"><div><h2>Foto kartu beranda</h2><p>Foto dua kartu samping banner (Produk Terlaris dan Harga Hemat) berganti otomatis dari produk toko. Unggah foto di sini hanya bila ingin foto tetap. Format JPG, PNG, atau WEBP.</p></div></div>
    <div class="panel-b set-grid" style="padding:24px 26px">
      <?php foreach ($kartuSlot as $base => $meta): $cur = $kartuCari($base); ?>
        <div class="field">
          <span><?= h($meta[0]) ?></span>
          <?php if ($cur): ?>
            <img src="../uploads/kartu/<?= h($cur) ?>?v=<?= (int) @filemtime($kartuDir . $cur) ?>" alt="" style="display:block;width:100%;max-width:260px;height:90px;object-fit:cover;border-radius:6px;border:1px solid #e5e5e5;margin-bottom:8px">
          <?php endif; ?>
          <input class="input" type="file" name="foto_<?= h($base) ?>" accept="image/jpeg,image/png,image/webp">
          <?php if ($cur): ?><label style="display:flex;align-items:center;gap:6px;margin-top:6px;font-size:12.5px;color:#666"><input type="checkbox" name="hapus_<?= h($base) ?>" value="1"> Hapus foto ini (kembali otomatis)</label><?php endif; ?>
          <div class="hint"><?= h($meta[1]) ?></div>
        </div>
      <?php endforeach; ?>
      <div class="full" style="display:flex;justify-content:flex-end;margin-top:6px"><button type="submit" class="btn btn-primary btn-lg"><i class="fa-solid fa-check"></i> Simpan pengaturan</button></div>
    </div>
  </div>
</form>

<script>
<?php if ($flash): ?>Swal.fire({icon:<?= json_encode($flash[0] === 'ok' ? 'success' : 'warning') ?>, title:<?= json_encode($flash[0] === 'ok' ? 'Tersimpan' : 'Perhatian') ?>, text:<?= json_encode($flash[1]) ?>, <?= $flash[0] === 'ok' ? 'timer:2200, showConfirmButton:false' : 'confirmButtonText:\'OK\'' ?>});<?php endif; ?>
</script>
<?php include 'components/layout_bottom.php'; ?>