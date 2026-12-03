<?php
/**
 * customer/components/account_nav.php
 * Menu samping akun. Butuh: $akun (baris users), $menu: 'profil' | 'password' | 'pesanan' | 'alamat' | 'favorit' | 'keranjang' | 'chat'
 */
$an_foto = (!empty($akun['foto']) && file_exists(__DIR__ . '/../../uploads/profile/' . $akun['foto']))
    ? '../uploads/profile/' . rawurlencode($akun['foto'])
    : 'https://ui-avatars.com/api/?name=' . urlencode($akun['username'] ?? 'U') . '&background=e8281a&color=ffffff&size=200';
$an_akun = in_array($menu, ['profil', 'bank', 'alamat', 'password', 'notifpref', 'privasi'], true);   // Akun Saya terbuka beserta sub-menunya

// Judul bar atas khusus tampilan HP (gaya Shopee). Halaman 'profil' memakai kartu "Saya", jadi tanpa bar.
$an_judul = ['profil' => 'Ubah Profil', 'pesanan' => 'Pesanan Saya', 'alamat' => 'Buku Alamat', 'favorit' => 'Favorit Saya',
             'password' => 'Ubah Password', 'keranjang' => 'Keranjang', 'chat' => 'Chat Admin', 'bank' => 'Bank & Kartu',
             'notifpref' => 'Pengaturan Notifikasi', 'privasi' => 'Pengaturan Privasi', 'notifikasi' => 'Notifikasi',
             'voucher' => 'Voucher Saya', 'koin' => 'Koin Saya'][$menu] ?? '';
?>
<?php if ($an_judul !== ''): ?>
<div class="ac-bar">
  <a href="profile.php" class="bk" aria-label="Kembali" onclick="return akunKembali();"><i class="fa-solid fa-arrow-left"></i></a>
  <b><?= h($an_judul) ?></b>
  <a href="cart.php" aria-label="Keranjang"><i class="fa-solid fa-cart-shopping"></i></a>
</div>
<script>
/* Tombol kembali halaman akun.
   Pesanan: pindah tab (Dikirim, Selesai, dst.) tidak menambah riwayat, jadi panah / tombol kembali HP langsung ke halaman Saya.
   Detail pesanan: kembali ke daftar pesanan (tab terakhir). Halaman lain: kembali biasa. */
var AKUN_MENU = <?= json_encode($menu) ?>;
var AKUN_LIST = /\/pesanan\.php$/.test(location.pathname);
function akunKembali(){
  try {
    if (AKUN_MENU === 'pesanan') {
      if (AKUN_LIST) {
        if (sessionStorage.getItem('pesananDariSaya') === '1' && history.length > 1) { history.back(); }
        else { location.replace('profile.php'); }
      } else {
        location.href = sessionStorage.getItem('pesananList') || 'pesanan.php';
      }
      return false;
    }
  } catch (e) {}
  if (history.length > 1) { history.back(); return false; }
  return true;
}
(function(){
  if (AKUN_MENU !== 'pesanan' || !AKUN_LIST) return;
  try {
    sessionStorage.setItem('pesananList', location.pathname.split('/').pop() + location.search);
    if (document.referrer.indexOf('pesanan.php') === -1) {
      sessionStorage.setItem('pesananDariSaya', /profile\.php/.test(document.referrer) ? '1' : '0');
    }
  } catch (e) {}
  document.addEventListener('click', function(e){
    var a = e.target.closest && e.target.closest('.mk-tabs a');
    if (a && !e.ctrlKey && !e.metaKey) { e.preventDefault(); location.replace(a.href); }
  });
  document.addEventListener('submit', function(e){
    var f = e.target;
    if (f && f.classList && f.classList.contains('mk-find')) {
      e.preventDefault();
      location.replace('pesanan.php?' + new URLSearchParams(new FormData(f)).toString());
    }
  });
})();
</script>
<?php if ($menu !== 'profil' || isset($_GET['ubah'])): ?><script>document.body.classList.add('ac-page');</script><?php endif; ?>
<?php endif; ?>
<?php
require_once __DIR__ . '/../../includes/akun_helper.php';
$an_baru = 0;
if (isset($koneksi) && !empty($_SESSION['user_id'])) {
    if (!function_exists('ord_status')) { require_once __DIR__ . '/../../includes/order_helper.php'; }
    if (!function_exists('retur_status_label')) { require_once __DIR__ . '/../../includes/retur_helper.php'; }
    ensure_akun_tables($koneksi);
    $an_baru = $menu === 'notifikasi' ? 0 : akun_notif_unread($koneksi, (int) $_SESSION['user_id']);
}
?>
<style>
/* menu samping gaya Shopee */
.mk-side nav{display:flex;flex-direction:column}
.mk-side a.mn{padding:9px 0;font-weight:600;font-size:14px;color:#222}
.mk-side a.mn i{width:22px;font-size:16px}
.mk-side a.mn.on{color:var(--primary)}
.mk-side .sub{padding:2px 0 6px 33px}
.mk-side .sub a{padding:7px 0;font-size:14px;font-weight:400;color:#555}
.mk-side .sub a.on{color:var(--primary)}
.mk-side a.mn .fa-user,.mk-side a.mn .fa-clipboard-list{color:#2457e6}
.mk-side a.mn .fa-bell,.mk-side a.mn .fa-ticket{color:#ee4d2d}
.mk-side a.mn .fa-coins{color:#f5a623}
.mk-side a.mn .nb{margin-left:6px;min-width:18px;height:18px;padding:0 5px;border-radius:9px;background:var(--primary);color:#fff;font:600 11px/18px var(--font);text-align:center}
@media(max-width:760px){.mk-side nav{flex-direction:row}}
</style>
<aside class="mk-side">
  <div class="who">
    <img src="<?= h($an_foto) ?>" alt="">
    <div><b><?= h($akun['username']) ?></b><a href="profile.php?ubah=1"><i class="fa-solid fa-pencil"></i> Ubah Profil</a></div>
  </div>
  <nav>
    <a href="profile.php" class="mn<?= $an_akun ? ' on' : '' ?>"><i class="fa-regular fa-user"></i> Akun Saya</a>
    <?php if ($an_akun): ?>
    <div class="sub">
      <a href="profile.php" class="<?= $menu === 'profil' ? 'on' : '' ?>">Profil</a>
      <a href="bank_kartu.php" class="<?= $menu === 'bank' ? 'on' : '' ?>">Bank &amp; Kartu</a>
      <a href="alamat.php" class="<?= $menu === 'alamat' ? 'on' : '' ?>">Alamat</a>
      <a href="password.php" class="<?= $menu === 'password' ? 'on' : '' ?>">Ubah Password</a>
      <a href="pengaturan_notifikasi.php" class="<?= $menu === 'notifpref' ? 'on' : '' ?>">Pengaturan Notifikasi</a>
      <a href="pengaturan_privasi.php" class="<?= $menu === 'privasi' ? 'on' : '' ?>">Pengaturan Privasi</a>
    </div>
    <?php endif; ?>
    <a href="pesanan.php" class="mn<?= $menu === 'pesanan' ? ' on' : '' ?>"><i class="fa-solid fa-clipboard-list"></i> Pesanan Saya</a>
    <a href="notifikasi.php" class="mn<?= $menu === 'notifikasi' ? ' on' : '' ?>"><i class="fa-regular fa-bell"></i> Notifikasi<?php if ($an_baru > 0): ?><span class="nb"><?= $an_baru > 99 ? '99+' : $an_baru ?></span><?php endif; ?></a>
    <a href="voucher_saya.php" class="mn<?= $menu === 'voucher' ? ' on' : '' ?>"><i class="fa-solid fa-ticket"></i> Voucher Saya</a>
    <a href="koin_saya.php" class="mn<?= $menu === 'koin' ? ' on' : '' ?>"><i class="fa-solid fa-coins"></i> Koin Saya</a>
  </nav>
</aside>
