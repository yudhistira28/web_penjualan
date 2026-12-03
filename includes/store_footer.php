<?php
/**
 * includes/store_footer.php
 * Footer toko. Data kontak diambil dari Pengaturan Toko (admin > Pengaturan).
 * $ROOT / $CUST sama seperti di store_header.php
 */
require_once __DIR__ . '/helpers.php';

$ROOT = isset($ROOT) ? $ROOT : '';
$CUST = isset($CUST) ? $CUST : '';

$kontak = [
    'nama'         => setting($koneksi, 'nama_toko'),
    'tagline'      => setting($koneksi, 'tagline'),
    'alamat'       => setting($koneksi, 'alamat'),
    'telepon'      => setting($koneksi, 'telepon'),
    'telepon_link' => tel_link(setting($koneksi, 'telepon')),
    'email'        => setting($koneksi, 'email'),
    'jam'          => setting($koneksi, 'jam'),
    'whatsapp'     => setting($koneksi, 'whatsapp'),
    'instagram'    => setting($koneksi, 'instagram'),
    'facebook'     => setting($koneksi, 'facebook'),
    'tiktok'       => setting($koneksi, 'tiktok'),
];
$ft_login = !empty($_SESSION['user_id']);

// Kategori produk otomatis dari tabel `categories` (tambah kategori di database -> footer ikut berubah)
require_once __DIR__ . '/../config/kategori_helper.php';
$ft_kategori = [];
$ft_rs = mysqli_query($koneksi, "SELECT category_name FROM categories ORDER BY id LIMIT 10");
if ($ft_rs) {
    while ($ft_k = mysqli_fetch_assoc($ft_rs)) {
        $ft_kategori[] = [
            'nama' => $ft_k['category_name'],
            'slug' => kategori_slug($ft_k['category_name']),
            'icon' => kategori_icon($ft_k['category_name']),
        ];
    }
}

/*
 * Daftar logo pembayaran & pengiriman.
 * [slug, nama tampil, warna teks, gaya tambahan]
 * Jika ada file assets/img/pay/<slug>.png (atau .svg/.webp), logo asli dipakai.
 * Jika tidak ada, tampil wordmark teks berwarna.
 */
$pay_list = [
    ['cod','COD','#16a34a','font-weight:900'],
    ['qris','QRIS','#e31e24','font-weight:900;letter-spacing:.5px'],
    ['dana','DANA','#118eea','font-weight:900'],
    ['gopay','GoPay','#00aed6','font-weight:800'],
    ['ovo','OVO','#4c3494','font-weight:900;font-size:17px'],
    ['alfamart','Alfamart','#e2231a','font-weight:900;font-style:italic'],
    ['alfamidi','Alfamidi','#e2231a','font-weight:900'],
    ['amex','AMEX','#2e77bc','font-weight:900'],
    ['bca','BCA','#0a4d9c','font-weight:900;font-style:italic;font-size:19px'],
    ['bni','BNI','#f26b21','font-weight:900;font-size:18px'],
    ['bri','BRI','#00529c','font-weight:900;font-size:19px'],
    ['bsi','BSI','#00a79d','font-weight:900;font-size:18px'],
    ['cimb','CIMB NIAGA','#a31f34','font-weight:900;font-size:11px'],
    ['dandan','DAN+DAN','#e31e24','font-weight:900;font-size:13px'],
    ['indomaret','Indomaret','#0b5db1','font-weight:900;font-style:italic'],
    ['jcb','JCB','#0e4c96','font-weight:900;font-size:20px'],
    ['mandiri','mandiri','#f6a800','font-weight:800;font-style:italic;font-size:17px'],
    ['mastercard','Mastercard','#eb001b','font-weight:800'],
    ['permata','PermataBank','#2a8a3a','font-weight:800;font-size:12px'],
    ['seabank','SeaBank','#f26722','font-weight:800'],
    ['shopeepay','ShopeePay','#ee4d2d','font-weight:800'],
    ['visa','VISA','#1a1f71','font-weight:900;font-style:italic;font-size:21px'],
];
$ship_list = [
    ['anteraja','anteraja','#e6007e','font-weight:800'],
    ['bluebird','Bluebird Kirim','#1d6fb8','font-weight:800;font-size:11px'],
    ['gosend','gosend','#00aa13','font-weight:800'],
    ['grab','GrabExpress','#00b14f','font-weight:800;font-size:12px'],
    ['idexpress','ID EXPRESS','#e3262e','font-weight:900;font-style:italic;font-size:12px'],
    ['indopaket','indo PAKET','#0b4aa2','font-weight:900;font-size:12px'],
    ['jne','JNE','#d71920','font-weight:900;font-style:italic;font-size:21px'],
    ['jnt','J&T CARGO','#e30613','font-weight:900;font-style:italic;font-size:13px'],
    ['ninja','NINJA XPRESS','#c8102e','font-weight:900;font-size:11px'],
    ['posaja','POS AJA!','#f58220','font-weight:900;font-size:13px'],
    ['sentral','SENTRAL CARGO','#d71920','font-weight:900;font-size:10px'],
    ['sicepat','SiCepat','#d71920','font-weight:900;font-style:italic'],
    ['spx','SPX','#ee4d2d','font-weight:900;font-style:italic;font-size:22px'],
];
if (!function_exists('sf_tile')) {
    function sf_tile(array $it, $root) {
        [$slug, $nama, $warna, $gaya] = $it;
        $dir = dirname(__DIR__) . '/assets/img/pay/';
        foreach (['png','svg','webp','jpg'] as $ext) {
            if (is_file($dir . $slug . '.' . $ext)) {
                return '<div class="sf-tile" title="' . h($nama) . '"><img src="' . h($root) . 'assets/img/pay/' . $slug . '.' . $ext . '" alt="' . h($nama) . '" loading="lazy"></div>';
            }
        }
        if ($slug === 'cod') {
            return '<div class="sf-tile" title="Bayar di Tempat (COD)"><span style="color:#16a34a;font-size:12px;font-weight:900;display:flex;align-items:center;justify-content:center;gap:4px"><i class="fa-solid fa-hand-holding-dollar" style="font-size:12px"></i>COD</span></div>';
        }
        if ($slug === 'mastercard') {
            return '<div class="sf-tile" title="Mastercard"><svg viewBox="0 0 48 30" width="30" height="19" aria-label="Mastercard"><circle cx="17" cy="15" r="13" fill="#eb001b"/><circle cx="31" cy="15" r="13" fill="#f79e1b"/><path d="M24 4.2a13 13 0 0 1 0 21.6 13 13 0 0 1 0-21.6z" fill="#ff5f00"/></svg></div>';
        }
        $len = strlen($nama);
        $fs  = $len <= 4 ? 13 : ($len <= 7 ? 11 : ($len <= 10 ? 9.5 : ($len <= 13 ? 8 : 7.5)));
        $gaya = preg_replace('/font-size:[^;]+;?/', '', $gaya);
        $gaya = preg_replace('/line-height:[^;]+;?/', '', $gaya);
        return '<div class="sf-tile" title="' . h($nama) . '"><span style="color:' . $warna . ';font-size:' . $fs . 'px;' . $gaya . '">' . h($nama) . '</span></div>';
    }
}
?>
<style>
.sf.sf-light{margin-top:70px;background:#fafafa;color:#555;border-top:4px solid var(--primary,#ee4d2d)}
.sf-light .sf-cols{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr) minmax(0,1.5fr) 220px minmax(0,1fr);gap:30px;align-items:start;padding:34px 0 26px}
.sf-light h4{margin:0 0 14px!important;padding:0!important;font-family:inherit!important;font-size:13.5px!important;font-weight:700!important;line-height:1.3!important;letter-spacing:0!important;color:#222!important;text-transform:none!important}
.sf-light h4.sec{margin-top:22px!important}
.sf-light ul{list-style:none;margin:0;padding:0}
.sf-light li{margin:0 0 11px;font-size:13px;line-height:1.45}
.sf-light a{color:#555;text-decoration:none}
.sf-light a:hover{color:var(--primary,#ee4d2d)}
.sf-light .cat li a{display:flex;align-items:center;gap:9px}
.sf-light .cat i{width:16px;text-align:center;font-size:12px;color:#999}
.sf-light .cat a:hover i{color:var(--primary,#ee4d2d)}
.sf-light .contact li{display:flex;gap:9px;align-items:flex-start}
.sf-light .contact i{width:14px;margin-top:3px;color:var(--primary,#ee4d2d);text-align:center}
.sf-light .follow li a{display:flex;align-items:center;gap:9px}
.sf-light .follow i{display:grid;place-items:center;width:20px;height:20px;border-radius:50%;background:#555;color:#fff;font-size:11px}
.sf-light .follow a:hover i{background:var(--primary,#ee4d2d)}
.sf-tiles{display:grid;grid-template-columns:repeat(3,68px);gap:8px}
.sf-tile{display:flex;align-items:center;justify-content:center;width:68px;height:31px;padding:0 4px;border-radius:3px;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.14);overflow:hidden}
.sf-tile span{display:block;max-width:100%;font-family:Arial,Helvetica,sans-serif;line-height:1;letter-spacing:-.2px;text-align:center;white-space:nowrap;overflow:hidden}
.sf-tile img{max-width:88%;max-height:23px;object-fit:contain}
.sf-tile svg{display:block}
.sf-light .sf-brand{display:flex;align-items:center;gap:12px;padding:16px 0;border-top:1px solid #e6e6e6}
.sf-light .sf-brand img{width:34px;height:34px;border-radius:50%;object-fit:cover}
.sf-light .sf-brand b{font-size:15px;color:#222}
.sf-light .sf-brand b i{font-style:normal;color:var(--primary,#ee4d2d)}
.sf-light .sf-brand p{margin:0;font-size:12.5px;color:#777}
.sf-light .sf-bottom{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:14px 0 24px;border-top:1px solid #e6e6e6;font-size:12px;color:#777}
.sf-light .sf-bottom a{color:#777}
@media (max-width:1100px){.sf-light .sf-cols{grid-template-columns:repeat(3,minmax(0,1fr));gap:28px}.sf-light .col-pay{grid-column:span 1}}
@media (max-width:820px){.sf-light .sf-cols{grid-template-columns:1fr 1fr}}
@media (max-width:820px){.sf-light .col-contact,.sf-light .col-pay,.sf-light .col-follow{grid-column:1 / -1}}
@media (max-width:560px){
  .sf.sf-light{margin-top:30px}
  .sf-light .sf-cols{grid-template-columns:1fr 1fr;gap:22px 16px;padding:22px 0 6px}
  .sf-light h4{margin-bottom:11px!important;font-size:14px!important}
  .sf-light h4.sec{margin-top:18px!important}
  .sf-light li{margin-bottom:9px;font-size:13px}
  .sf-light .col-contact,.sf-light .col-pay,.sf-light .col-follow{grid-column:1 / -1;padding-top:18px;border-top:1px solid #ececec}
  .sf-tiles{grid-template-columns:repeat(4,minmax(0,1fr));gap:7px}
  .sf-tile{width:auto;height:34px;padding:0 3px}
  .sf-tile img{max-height:25px}
  .sf-light .follow{display:flex;flex-wrap:wrap;gap:8px}
  .sf-light .follow li{margin:0}
  .sf-light .follow li a{padding:7px 13px 7px 8px;border:1px solid #e2e2e2;border-radius:20px;background:#fff;font-size:12.5px}
  .sf-light .sf-brand{align-items:flex-start;padding:14px 0}
  .sf-light .sf-bottom{flex-direction:column;align-items:center;text-align:center;gap:8px;padding:14px 0 22px}
  body.has-bn .sf-light .sf-bottom{padding-bottom:92px}
}
</style>
<footer class="sf sf-light" id="tentang">
  <div class="container">
    <div class="sf-cols">

      <div class="col-cat">
        <h4>Kategori</h4>
        <ul class="cat">
          <?php foreach ($ft_kategori as $kt): ?>
            <li><a href="index.php?kategori=<?= h($kt['slug']) ?>#produk"><i class="fa-solid <?= h($kt['icon']) ?>"></i><?= h($kt['nama']) ?></a></li>
          <?php endforeach; ?>
          <?php if (!$ft_kategori): ?>
            <li><a href="index.php#produk">Semua Produk</a></li>
          <?php endif; ?>
        </ul>
      </div>

      <div>
        <h4>Belanja</h4>
        <ul>
          <li><a href="index.php#produk">Semua Produk</a></li>
          <li><a href="index.php?urut=terlaris#produk">Terlaris</a></li>
          <li><a href="index.php?urut=baru#produk">Terbaru</a></li>
          <?php if ($ft_login): ?>
            <li><a href="<?= h($CUST) ?>cart.php">Keranjang</a></li>
            <li><a href="<?= h($CUST) ?>pesanan.php">Pesanan Saya</a></li>
            <li><a href="<?= h($CUST) ?>history.php">Riwayat Belanja</a></li>
          <?php else: ?>
            <li><a href="<?= h($ROOT) ?>auth/login.php">Masuk</a></li>
            <li><a href="<?= h($ROOT) ?>auth/register.php">Daftar</a></li>
          <?php endif; ?>
        </ul>
        <h4 class="sec">Bantuan</h4>
        <ul>
          <li><a href="<?= h($CUST) ?>pusat_bantuan.php">Pusat Bantuan</a></li>
          <li><a href="<?= h($CUST) ?>help_center.php">Chat dengan Admin</a></li>
          <li><a href="<?= h($kontak['whatsapp']) ?>" target="_blank" rel="noopener">WhatsApp</a></li>
        </ul>
      </div>

      <div class="col-contact">
        <h4>Hubungi Kami</h4>
        <ul class="contact">
          <li><i class="fa-solid fa-phone"></i><a href="tel:<?= h($kontak['telepon_link']) ?>"><?= h($kontak['telepon']) ?></a></li>
          <li><i class="fa-solid fa-envelope"></i><a href="mailto:<?= h($kontak['email']) ?>"><?= h($kontak['email']) ?></a></li>
        </ul>
        <h4 class="sec">Alamat &amp; Jam Buka</h4>
        <ul class="contact">
          <li><i class="fa-solid fa-location-dot"></i><span><?= h($kontak['alamat']) ?></span></li>
          <li><i class="fa-solid fa-clock"></i><span><?= h($kontak['jam']) ?></span></li>
        </ul>
      </div>

      <div class="col-pay">
        <h4>Pembayaran</h4>
        <div class="sf-tiles">
          <?php foreach ($pay_list as $it) echo sf_tile($it, $ROOT); ?>
        </div>
        <h4 class="sec">Pengiriman</h4>
        <div class="sf-tiles">
          <?php foreach ($ship_list as $it) echo sf_tile($it, $ROOT); ?>
        </div>
      </div>

      <div class="col-follow">
        <h4>Ikuti Kami</h4>
        <ul class="follow">
          <li><a href="<?= h($kontak['whatsapp']) ?>" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i>WhatsApp</a></li>
          <li><a href="<?= h($kontak['instagram']) ?>" target="_blank" rel="noopener"><i class="fa-brands fa-instagram"></i>Instagram</a></li>
          <li><a href="<?= h($kontak['facebook']) ?>" target="_blank" rel="noopener"><i class="fa-brands fa-facebook-f"></i>Facebook</a></li>
          <li><a href="<?= h($kontak['tiktok']) ?>" target="_blank" rel="noopener"><i class="fa-brands fa-tiktok"></i>TikTok</a></li>
        </ul>
      </div>

    </div>

    <div class="sf-brand">
      <img src="<?= h($ROOT) ?>assets/img/logo.jpg" alt="" onerror="this.onerror=null;this.src='<?= h($ROOT) ?>uploads/no-image.png'">
      <div>
        <b>Sport<i>Berkah</i></b>
        <p><?= h($kontak['nama']) ?> &mdash; <?= h($kontak['tagline']) ?>. Produk original, transaksi aman, siap kirim.</p>
      </div>
    </div>

    <div class="sf-bottom">
      <span>&copy; <?= date('Y') ?> <?= h($kontak['nama']) ?> &mdash; dikembangkan oleh siswa RPL SMKN 1 Sanden Bantul</span>
      <a href="#" onclick="window.scrollTo({top:0,behavior:'smooth'});return false;"><i class="fa-solid fa-arrow-up"></i> Ke atas</a>
    </div>
  </div>
</footer>