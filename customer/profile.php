<?php
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';
require_once '../includes/helpers.php';
require_once '../includes/produk_ext.php';
require_once '../includes/product_card.php';
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}
$id = (int) $_SESSION['user_id'];
$flash = '';
$flash_err = '';

function email_dipakai($koneksi, $email, $id)
{
    $st = mysqli_prepare($koneksi, "SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1");
    mysqli_stmt_bind_param($st, "si", $email, $id);
    mysqli_stmt_execute($st);
    return (bool) mysqli_fetch_assoc(mysqli_stmt_get_result($st));
}

// ================= UPDATE PROFILE =================
if (isset($_POST['update'])) {
    $nama    = trim($_POST['nama'] ?? '');
    $telepon = trim($_POST['telepon'] ?? '');
    $email   = trim($_POST['email'] ?? '');

    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $flash_err = 'Format email tidak valid.';
    } elseif ($email !== '' && email_dipakai($koneksi, $email, $id)) {
        $flash_err = 'Email sudah dipakai akun lain.';
    } else {
        $fotoBaru = null;
        if (!empty($_FILES['foto']['name'])) {
            $ext = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
            if ($_FILES['foto']['error'] !== UPLOAD_ERR_OK || $_FILES['foto']['size'] > 1024 * 1024) {
                $flash_err = 'Ukuran foto maksimal 1 MB.';
            } elseif (!in_array($ext, ['jpg', 'jpeg', 'png']) || !getimagesize($_FILES['foto']['tmp_name'])) {
                $flash_err = 'Format foto harus JPG atau PNG.';
            } else {
                if (!is_dir("../uploads/profile/")) { mkdir("../uploads/profile/", 0777, true); }
                $fotoBaru = "profile_" . $id . "_" . time() . "." . $ext;
                if (!move_uploaded_file($_FILES['foto']['tmp_name'], "../uploads/profile/" . $fotoBaru)) {
                    $fotoBaru = null;
                    $flash_err = 'Gagal mengunggah foto.';
                }
            }
        }

        if ($flash_err === '') {
            if ($fotoBaru) {
                $st = mysqli_prepare($koneksi, "UPDATE users SET nama_lengkap=?, no_telepon=?, email=?, foto=? WHERE id=?");
                mysqli_stmt_bind_param($st, "ssssi", $nama, $telepon, $email, $fotoBaru, $id);
            } else {
                $st = mysqli_prepare($koneksi, "UPDATE users SET nama_lengkap=?, no_telepon=?, email=? WHERE id=?");
                mysqli_stmt_bind_param($st, "sssi", $nama, $telepon, $email, $id);
            }
            mysqli_stmt_execute($st);
            mysqli_stmt_close($st);
            $flash = 'Profil berhasil diperbarui.';
        }
    }
}

$akun = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT * FROM users WHERE id='$id'"));

// jumlah pesanan per status (untuk ikon "Pesanan Saya" di tampilan HP; kondisi sama dengan pesanan.php)
$sy_kond = [
    'bayar'   => "o.status = 'pending' AND o.payment_status = 'pending' AND UPPER(o.payment_method) NOT LIKE 'COD%'",
    'dikemas' => "o.status = 'diproses' OR (o.status = 'pending' AND (o.payment_status IN ('lunas','paid','menunggu_verifikasi') OR UPPER(o.payment_method) LIKE 'COD%'))",
    'dikirim' => "o.status = 'dikirim'",
];
$sy_n = [];
foreach ($sy_kond as $k => $w) {
    $rs = mysqli_query($koneksi, "SELECT COUNT(*) AS n FROM orders o WHERE o.user_id = $id AND ($w)");
    $sy_n[$k] = $rs ? (int) mysqli_fetch_assoc($rs)['n'] : 0;
}
// "Kamu Mungkin Juga Suka" di bawah halaman Saya (hanya dipakai tampilan HP)
$sy_rekom = [];
if (!isset($_GET['ubah'])) {
    ensure_produk_ext($koneksi);
    ensure_reviews_table($koneksi);
    $rs = mysqli_query($koneksi, "
        SELECT p.*, c.category_name,
               COALESCE(rv.avg_rating, 0) AS avg_rating, COALESCE(rv.review_count, 0) AS review_count,
               COALESCE(s.sold, 0) AS sold
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        LEFT JOIN (SELECT product_id, AVG(rating) AS avg_rating, COUNT(*) AS review_count FROM product_reviews WHERE status = 'tampil' GROUP BY product_id) rv ON rv.product_id = p.id
        LEFT JOIN (SELECT oi.product_id, SUM(oi.quantity) AS sold FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE o.status = 'selesai' GROUP BY oi.product_id) s ON s.product_id = p.id
        WHERE p.stock > 0 OR EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.stok > 0)
        ORDER BY sold DESC, p.id DESC LIMIT 8
    ");
    $sy_rekom = $rs ? mysqli_fetch_all($rs, MYSQLI_ASSOC) : [];
}
$sy_foto = (!empty($akun['foto']) && file_exists(__DIR__ . '/../uploads/profile/' . $akun['foto']))
    ? '../uploads/profile/' . rawurlencode($akun['foto'])
    : 'https://ui-avatars.com/api/?name=' . urlencode($akun['username'] ?? 'U') . '&background=ffffff&color=e8281a&size=200';

$page_title = 'Profil Saya';
include 'components/head.php';
include 'components/navbar.php';
?>
<!-- ===== Tampilan HP: halaman "Saya" ala Shopee (disembunyikan di komputer lewat mobile.css) ===== -->
<div class="sy">
  <div class="sy-top">
    <a href="profile.php?ubah=1" class="sy-me">
      <img src="<?= h($sy_foto) ?>" alt="">
      <div class="sy-who">
        <b><?= h($akun['username']) ?></b>
        <small><?= h($akun['nama_lengkap'] ?: ($akun['email'] ?: 'Pelanggan')) ?></small>
        <span class="sy-edit">Ubah Profil <i class="fa-solid fa-chevron-right"></i></span>
      </div>
    </a>
    <div class="sy-ic">
      <a href="pengaturan.php" aria-label="Pengaturan"><i class="fa-solid fa-gear"></i></a>
      <a href="cart.php" aria-label="Keranjang"><i class="fa-solid fa-cart-shopping"></i></a>
      <a href="help_center.php" aria-label="Chat admin"><i class="fa-regular fa-comment-dots"></i></a>
    </div>
  </div>
  <script>document.body.classList.add('sy-page');</script>

  <section class="sy-card">
    <div class="sy-h"><b>Pesanan Saya</b><a href="pesanan.php?tab=selesai">Lihat Riwayat Pesanan <i class="fa-solid fa-chevron-right"></i></a></div>
    <div class="sy-ord">
      <a href="pesanan.php?tab=bayar"><span class="ic"><i class="fa-solid fa-wallet"></i><?php if ($sy_n['bayar']): ?><em><?= $sy_n['bayar'] ?></em><?php endif; ?></span>Belum Bayar</a>
      <a href="pesanan.php?tab=dikemas"><span class="ic"><i class="fa-solid fa-box-open"></i><?php if ($sy_n['dikemas']): ?><em><?= $sy_n['dikemas'] ?></em><?php endif; ?></span>Dikemas</a>
      <a href="pesanan.php?tab=dikirim"><span class="ic"><i class="fa-solid fa-truck-fast"></i><?php if ($sy_n['dikirim']): ?><em><?= $sy_n['dikirim'] ?></em><?php endif; ?></span>Dikirim</a>
      <a href="pesanan.php?tab=selesai"><span class="ic"><i class="fa-regular fa-circle-check"></i></span>Selesai</a>
    </div>
  </section>

  <section class="sy-card sy-list">
    <a href="alamat.php"><i class="fa-solid fa-location-dot" style="color:#2457e6"></i><span>Buku Alamat</span><i class="fa-solid fa-chevron-right go"></i></a>
    <a href="favorit.php"><i class="fa-regular fa-heart" style="color:#e8281a"></i><span>Favorit Saya</span><i class="fa-solid fa-chevron-right go"></i></a>
    <a href="cart.php"><i class="fa-solid fa-cart-shopping" style="color:#f59e0b"></i><span>Keranjang</span><i class="fa-solid fa-chevron-right go"></i></a>
    <a href="password.php"><i class="fa-solid fa-lock" style="color:#10b981"></i><span>Ubah Password</span><i class="fa-solid fa-chevron-right go"></i></a>
  </section>

  <section class="sy-card sy-list">
    <div class="sy-h"><b>Bantuan</b></div>
    <a href="pusat_bantuan.php"><i class="fa-regular fa-circle-question" style="color:#64748b"></i><span>Pusat Bantuan</span><i class="fa-solid fa-chevron-right go"></i></a>
    <a href="help_center.php"><i class="fa-solid fa-headset" style="color:#ec4899"></i><span>Customer Service</span><i class="fa-solid fa-chevron-right go"></i></a>
  </section>

  <?php if ($sy_rekom): ?>
    <div class="rk-h">Kamu Mungkin Juga Suka</div>
    <div class="pgrid"><?php foreach ($sy_rekom as $p_rk) { echo kartu_produk($p_rk, '../', '', true); } ?></div>
  <?php endif; ?>
</div>
<div class="mk"><div class="container mk-acc">
  <?php $menu = 'profil'; include 'components/account_nav.php'; ?>

  <section class="mk-box mk-prof" id="ubah">
    <div class="ttl"><h1>Profil Saya</h1><p>Kelola informasi profil untuk mengontrol dan mengamankan akunmu</p></div>
    <?php if ($flash): ?><div class="alert alert-success" style="margin:16px 0 0"><i class="fa-solid fa-circle-check"></i> <?= h($flash) ?></div><?php endif; ?>
    <?php if ($flash_err): ?><div class="alert alert-error" style="margin:16px 0 0"><i class="fa-solid fa-circle-exclamation"></i> <?= h($flash_err) ?></div><?php endif; ?>

    <form method="POST" enctype="multipart/form-data">
      <div class="mk-rows">
        <div class="mk-row"><span class="k">Username</span><span><?= h($akun['username']) ?></span></div>
        <div class="mk-row"><label for="nama">Nama</label><input class="mk-in" id="nama" type="text" name="nama" value="<?= h($akun['nama_lengkap']) ?>"></div>
        <div class="mk-row"><label for="email">Email</label><input class="mk-in" id="email" type="email" name="email" value="<?= h($akun['email']) ?>"></div>
        <div class="mk-row"><label for="telepon">Nomor Telepon</label><input class="mk-in" id="telepon" type="tel" name="telepon" value="<?= h($akun['no_telepon']) ?>"></div>
        <div class="mk-row"><span></span><div><button type="submit" name="update" class="mk-btn primary" style="min-width:90px">Simpan</button></div></div>
      </div>
      <div class="mk-pic">
        <img id="pratinjau" src="<?= h($an_foto) ?>" alt="Foto profil">
        <label class="mk-btn" for="foto">Pilih Gambar</label>
        <input type="file" id="foto" name="foto" accept=".jpg,.jpeg,.png" class="sr-only">
        <small>Ukuran gambar: maks. 1 MB<br>Format gambar: .JPEG, .PNG</small>
      </div>
    </form>
  </section>
</div></div>
<?php include 'components/footer.php'; ?>
<script>
function sbToast(t){var d=document.createElement('div');d.className='sb-toast';d.textContent=t;document.body.appendChild(d);setTimeout(function(){d.classList.add('out');},2400);setTimeout(function(){d.remove();},2900);}
document.getElementById('foto').addEventListener('change', function(){
    var f = this.files[0];
    if (!f) return;
    if (f.size > 1024 * 1024) { sbToast('Ukuran file melebihi 1 MB. Pilih gambar yang lebih kecil.'); this.value = ''; return; }
    if (!/\.(jpe?g|png)$/i.test(f.name)) { sbToast('Format gambar harus .JPEG atau .PNG'); this.value = ''; return; }
    document.getElementById('pratinjau').src = URL.createObjectURL(f);
});
</script>
</body>
</html>