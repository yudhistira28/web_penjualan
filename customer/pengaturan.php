<?php
/**
 * customer/pengaturan.php
 * Pengaturan Akun ala Shopee: daftar menu akun + tombol "Ganti Akun / Keluar".
 * Dibuka dari ikon roda gigi di kanan atas halaman Saya.
 */
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';
require_once '../includes/helpers.php';
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}
$toko = (string) setting($koneksi, 'nama_toko');

$page_title = 'Pengaturan Akun';
include 'components/head.php';
include 'components/navbar.php';
?>
<style>
.pn{max-width:560px;margin:0 auto;padding:22px 16px 10px}
.pn-bar{display:none}
.pn-sec{padding:14px 4px 6px;font-size:12.5px;color:#888}
.pn-list{background:#fff;border-radius:6px;box-shadow:0 1px 2px rgba(0,0,0,.06);overflow:hidden}
.pn-list a{display:flex;align-items:center;gap:10px;padding:15px 16px;border-top:1px solid #f2f2f2;font-size:14.5px;color:#222;text-decoration:none}
.pn-list a:first-child{border-top:0}
.pn-list a span{flex:1}
.pn-list a small{display:block;font-size:11.5px;color:#999;margin-top:2px}
.pn-list a .go{font-size:12px;color:#999}
.pn-out{display:block;width:100%;margin:18px 0 8px;padding:13px;text-align:center;background:#fff;border:1px solid #bbb;border-radius:4px;font:inherit;font-size:15px;color:#222;text-decoration:none}
.pn-ver{text-align:center;font-size:12px;color:#999;padding:4px 0 16px}
@media (max-width:700px){
  .mk.pn-page{padding:0 0 24px}
  .pn{max-width:none;padding:0}
  .pn-bar{display:flex;align-items:center;gap:4px;position:sticky;top:0;z-index:120;height:50px;padding:0 6px;background:#fff;box-shadow:0 1px 0 #ececec}
  .pn-bar a{width:40px;height:40px;display:grid;place-items:center;color:var(--primary,#e8281a);font-size:19px;text-decoration:none}
  .pn-bar b{flex:1;font-size:17px;font-weight:500;color:#222}
  .pn-sec{padding:12px 14px 6px;background:#f5f5f5}
  .pn-list{border-radius:0;box-shadow:none}
  .pn-out{width:auto;margin:14px 12px 8px}
}
</style>
<div class="mk pn-page"><div class="pn">

  <div class="pn-bar">
    <a href="javascript:void(0)" aria-label="Kembali" onclick="if(history.length>1){history.back();}else{location.href='profile.php';}"><i class="fa-solid fa-arrow-left"></i></a>
    <b>Pengaturan Akun</b>
    <a href="help_center.php" aria-label="Chat admin"><i class="fa-regular fa-comment-dots"></i></a>
  </div>

  <div class="pn-sec">Akun Saya</div>
  <div class="pn-list">
    <a href="profile.php?ubah=1"><span>Ubah Profil</span><i class="fa-solid fa-chevron-right go"></i></a>
    <a href="password.php"><span>Keamanan &amp; Password</span><i class="fa-solid fa-chevron-right go"></i></a>
    <a href="alamat.php"><span>Alamat Saya</span><i class="fa-solid fa-chevron-right go"></i></a>
  </div>

  <div class="pn-sec">Pesanan</div>
  <div class="pn-list">
    <a href="pesanan.php"><span>Pesanan Saya</span><i class="fa-solid fa-chevron-right go"></i></a>
    <a href="pesanan.php?tab=selesai"><span>Riwayat Belanja</span><i class="fa-solid fa-chevron-right go"></i></a>
    <a href="favorit.php"><span>Favorit Saya</span><i class="fa-solid fa-chevron-right go"></i></a>
  </div>

  <div class="pn-sec">Bantuan</div>
  <div class="pn-list">
    <a href="pusat_bantuan.php"><span>Pusat Bantuan</span><i class="fa-solid fa-chevron-right go"></i></a>
    <a href="help_center.php"><span>Chat Admin</span><i class="fa-solid fa-chevron-right go"></i></a>
    <a href="../index.php#tentang"><span>Tentang <?= h($toko ?: 'Sport Berkah') ?></span><i class="fa-solid fa-chevron-right go"></i></a>
  </div>

  <a href="../auth/logout.php" class="pn-out">Ganti Akun / Keluar</a>
  <div class="pn-ver"><?= h($toko ?: 'Sport Berkah') ?></div>

</div></div>
<script>document.body.classList.add('ac-page');</script>
<?php include 'components/footer.php'; ?>
</body>
</html>
