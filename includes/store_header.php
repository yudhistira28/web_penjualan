<?php
/**
 * includes/store_header.php
 * Header toko: ticker, navigasi, pencarian overlay, keranjang, akun.
 *
 * Variabel dari halaman pemanggil (opsional):
 *   $ROOT  prefix ke folder utama proyek  ('' di index.php, '../' di folder customer)
 *   $CUST  prefix ke folder customer      ('customer/' di index.php, '' di folder customer)
 *   $HD_JUDUL  bila diisi, bar utama jadi putih + judul halaman (keranjang, checkout)
 */
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/kategori_helper.php';
require_once __DIR__ . '/../customer/cart_helper.php';
require_once __DIR__ . '/helpers.php';

$ROOT = isset($ROOT) ? $ROOT : '';
$CUST = isset($CUST) ? $CUST : '';

$hd_uid    = (int) ($_SESSION['user_id'] ?? 0);
$hd_login  = $hd_uid > 0;
$hd_cart   = $hd_login ? cart_count($koneksi, $hd_uid) : 0;
$hd_q      = isset($_GET['q']) ? trim($_GET['q']) : '';
$hd_nama   = 'Akun';
$hd_foto   = '';

if ($hd_login) {
    $st = mysqli_prepare($koneksi, "SELECT username, foto FROM users WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($st, "i", $hd_uid);
    mysqli_stmt_execute($st);
    $hd_row = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
    mysqli_stmt_close($st);

    $hd_nama = $hd_row['username'] ?? 'Akun';
    $hd_foto = (!empty($hd_row['foto']) && file_exists(__DIR__ . '/../uploads/profile/' . $hd_row['foto']))
        ? $ROOT . 'uploads/profile/' . $hd_row['foto']
        : 'https://ui-avatars.com/api/?name=' . urlencode($hd_nama) . '&background=e8281a&color=ffffff';
}

$hd_cart_url = $hd_login ? $CUST . 'cart.php' : $ROOT . 'auth/login.php';
$hd_nama_toko = setting($koneksi, 'nama_toko');
$hd_tel   = setting($koneksi, 'telepon');
$hd_email = setting($koneksi, 'email');
$hd_alamat = setting($koneksi, 'alamat');
$hd_info  = trim((string) strtok(setting($koneksi, 'pengumuman'), "\r\n"));

// Saran pencarian di bawah kotak cari: 3 produk terbaru + 3 kategori
$hd_sug = [];
$hd_cut = function ($t, $n = 26) {
    $t = trim((string) $t);
    if (function_exists('mb_strimwidth')) return mb_strimwidth($t, 0, $n, '...', 'UTF-8');
    return strlen($t) > $n ? substr($t, 0, $n - 3) . '...' : $t;
};
$hd_rs = mysqli_query($koneksi, "SELECT name FROM products ORDER BY id DESC LIMIT 3");
if ($hd_rs) {
    while ($hd_p = mysqli_fetch_assoc($hd_rs)) {
        $hd_sug[] = ['t' => $hd_cut($hd_p['name']), 'u' => 'index.php?q=' . urlencode($hd_p['name']) . '#produk'];
    }
}
$hd_rs = mysqli_query($koneksi, "SELECT category_name FROM categories ORDER BY id LIMIT 3");
if ($hd_rs) {
    while ($hd_c = mysqli_fetch_assoc($hd_rs)) {
        $hd_sug[] = ['t' => $hd_c['category_name'], 'u' => 'index.php?kategori=' . urlencode(kategori_slug($hd_c['category_name'])) . '#produk'];
    }
}
$hd_wa = setting($koneksi, 'whatsapp');

?>
<style>
/* ===== Header gaya marketplace: bar atas + pencarian lebar + saran kata kunci ===== */
.mh{position:sticky;top:-34px;z-index:200;background:linear-gradient(180deg,#d8210f 0%,var(--primary,#e8281a) 45%,#ff5a3c 100%);color:#fff;box-shadow:0 2px 10px rgba(0,0,0,.15)}
.mh a{color:#fff;text-decoration:none}
.mh-bar{height:34px}
.mh-bar .container{display:flex;align-items:center;justify-content:space-between;height:34px;font-size:12.5px}
.mh-l,.mh-r{display:flex;align-items:center;gap:0;min-width:0}
.mh-l>*,.mh-r>*{padding:0 10px;position:relative;white-space:nowrap}
.mh-l>*:first-child{padding-left:0}
.mh-l>*+*::before,.mh-r>*+*::before{content:"";position:absolute;left:0;top:50%;height:13px;margin-top:-6px;border-left:1px solid rgba(255,255,255,.4)}
.mh-bar a:hover{opacity:.8}
.mh-soc{display:flex;align-items:center;gap:8px}
.mh-soc a{font-size:14px;line-height:1}
.mh-info{max-width:300px;overflow:hidden;text-overflow:ellipsis;opacity:.95}
.mh-r .strong{font-weight:700}
.mh-user{position:relative;padding:0 0 0 10px!important}
.mh-user>button{display:flex;align-items:center;gap:7px;padding:0;border:0;background:none;color:#fff;font:inherit;cursor:pointer}
.mh-user>button img{width:20px;height:20px;border-radius:50%;object-fit:cover}
.mh-user>button .nm{max-width:110px;overflow:hidden;text-overflow:ellipsis}
.mh-user>button i{font-size:9px}
.mh-menu{position:absolute;right:0;top:100%;margin-top:10px;width:170px;padding:0;background:#fff;border-radius:2px;box-shadow:0 1px 3.125rem 0 rgba(0,0,0,.2);display:none;z-index:50}
.mh-menu::before{content:"";position:absolute;left:0;right:0;top:-12px;height:12px}
.mh-menu::after{content:"";position:absolute;right:22px;top:-7px;width:14px;height:14px;background:#fff;transform:rotate(45deg);box-shadow:-2px -2px 3px rgba(0,0,0,.05)}
.mh-user:hover .mh-menu,.mh-user.open .mh-menu{display:block}
.mh-menu a{position:relative;z-index:1;display:block;padding:12px 16px;font-size:14px;color:#333!important;background:#fff;text-transform:none}
.mh-menu a:first-child{border-radius:2px 2px 0 0}
.mh-menu a:last-child{border-radius:0 0 2px 2px}
.mh-menu a:hover{background:#fafafa;color:var(--primary,#e8281a)!important;opacity:1}
.mh-menu a.out{margin:0;border-top:0}
.mh-main .container{display:flex;align-items:center;gap:30px;padding-top:12px;padding-bottom:8px}
.mh-logo{display:flex;align-items:center;gap:10px;flex-shrink:0;width:200px}
.mh-logo img{width:42px;height:42px;border-radius:50%;object-fit:cover;background:#fff;border:2px solid rgba(255,255,255,.7)}
.mh-logo b{font-family:var(--font-d,inherit);font-size:23px;font-weight:900;line-height:1;color:#fff}
.mh-logo b i{font-style:normal;color:#ffe08a}
.mh-search{flex:1;min-width:0}
.mh-sbox{display:flex;align-items:center;background:#fff;border-radius:3px;padding:3px;box-shadow:0 1px 3px rgba(0,0,0,.2)}
.mh-sbox input{flex:1;min-width:0;height:38px;padding:0 12px;border:0;outline:0;background:none;font-size:14px;color:#222}
.mh-sbox button{width:58px;height:36px;border:0;border-radius:2px;background:var(--primary,#e8281a);color:#fff;font-size:15px;cursor:pointer}
.mh-sbox button:hover{filter:brightness(.92)}
.mh-sug{display:flex;gap:14px;margin-top:6px;max-height:20px;overflow:hidden;white-space:nowrap;font-size:12px;transition:max-height .2s,opacity .2s,margin .2s}
.mh-sug a{opacity:.92}
.mh-sug a:hover{opacity:1;text-decoration:underline}
.mh.compact .mh-sug{max-height:0;opacity:0;margin-top:0}
.mh-cart{position:relative;flex-shrink:0;width:60px;display:grid;place-items:center;font-size:26px;line-height:1;padding:6px 0}
.mh-cart .bd{position:absolute;top:-2px;right:8px;min-width:20px;height:20px;padding:0 5px;border-radius:10px;background:#fff;color:var(--primary,#e8281a);font-size:12px;font-weight:700;display:grid;place-items:center;border:1px solid var(--primary,#e8281a)}
/* varian putih untuk keranjang & checkout */
.mh.light .mh-main{background:#fff;border-bottom:1px solid #eee}
.mh.light .mh-main .container{padding-top:18px;padding-bottom:18px;justify-content:space-between}
.mh.light .mh-logo{width:auto}
.mh.light .mh-logo b{color:#17120f}
.mh.light .mh-logo b i{color:var(--primary,#e8281a)}
.mh.light .mh-title{margin-right:auto;margin-left:-14px;padding-left:16px;border-left:1px solid var(--primary,#e8281a);color:var(--primary,#e8281a);font-size:20px;line-height:30px;white-space:nowrap}
.mh.light .mh-search{flex:0 1 560px}
.mh.light .mh-sbox{border:2px solid var(--primary,#e8281a);box-shadow:none;padding:1px}
@media (max-width:700px){.mh.light .mh-search{display:none}.mh.light .mh-title{margin-left:0;font-size:17px}}
@media (max-width:900px){.mh-info{display:none}.mh-logo{width:auto}.mh-logo b{display:none}.mh-main .container{gap:14px}}
@media (max-width:700px){.mh-l{display:none}.mh-bar .container{justify-content:flex-end}.mh-cart{width:44px;font-size:22px}.mh-cart .bd{right:0}}
</style>
<link rel="stylesheet" href="<?= h(asset_v($ROOT, 'assets/css/mobile.css')) ?>">

<header class="mh<?= !empty($HD_JUDUL) ? ' light' : '' ?>" id="mh">
  <div class="mh-bar">
    <div class="container">
      <div class="mh-l">
        <a href="<?= h($CUST) ?>pusat_bantuan.php">Pusat Bantuan</a>
        <?php if ($hd_wa !== ''): ?><a href="<?= h($hd_wa) ?>" target="_blank" rel="noopener">WhatsApp</a><?php endif; ?>
        <span class="mh-soc">Ikuti kami di
          <a href="<?= h(setting($koneksi, 'facebook')) ?>" target="_blank" rel="noopener" aria-label="Facebook"><i class="fa-brands fa-facebook"></i></a>
          <a href="<?= h(setting($koneksi, 'instagram')) ?>" target="_blank" rel="noopener" aria-label="Instagram"><i class="fa-brands fa-instagram"></i></a>
          <a href="<?= h(setting($koneksi, 'tiktok')) ?>" target="_blank" rel="noopener" aria-label="TikTok"><i class="fa-brands fa-tiktok"></i></a>
        </span>
      </div>
      <div class="mh-r">
        <?php if ($hd_info !== ''): ?><span class="mh-info"><i class="fa-solid fa-fire"></i> <?= h($hd_info) ?></span><?php endif; ?>
        <a href="<?= h($CUST) ?>pusat_bantuan.php"><i class="fa-regular fa-circle-question"></i> Bantuan</a>
        <?php if ($hd_login): ?>
          <div class="mh-user" id="mhUser">
            <button type="button" aria-haspopup="true" aria-label="Menu akun" onclick="document.getElementById('mhUser').classList.toggle('open')">
              <img src="<?= h($hd_foto) ?>" alt=""><span class="nm"><?= h($hd_nama) ?></span>
            </button>
            <div class="mh-menu">
              <a href="<?= h($CUST) ?>profile.php">Akun Saya</a>
              <a href="<?= h($CUST) ?>pesanan.php">Pesanan Saya</a>
              <a href="<?= h($ROOT) ?>auth/logout.php" class="out">Log Out</a>
            </div>
          </div>
        <?php else: ?>
          <a href="<?= h($ROOT) ?>auth/register.php" class="strong">Daftar</a>
          <a href="<?= h($ROOT) ?>auth/login.php" class="strong">Masuk</a>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="mh-main">
    <div class="container">
      <a href="index.php" class="mh-logo" aria-label="<?= h($hd_nama_toko) ?> - Beranda">
        <img src="<?= h($ROOT) ?>assets/img/logo.jpg" alt="" onerror="this.onerror=null;this.src='<?= h($ROOT) ?>uploads/no-image.png'">
        <b>Sport<i>Berkah</i></b>
      </a>

      <?php if (!empty($HD_JUDUL)): ?><span class="mh-title"><?= h($HD_JUDUL) ?></span><?php endif; ?>

      <div class="mh-search">
        <form class="mh-sbox" action="index.php#produk" method="GET" role="search">
          <input type="search" name="q" value="<?= h($hd_q) ?>" placeholder="Cari kacamata renang, jersey, sepatu lari..." autocomplete="off" aria-label="Cari produk">
          <button type="submit" aria-label="Cari"><i class="fa-solid fa-magnifying-glass"></i></button>
        </form>
        <?php if ($hd_sug && empty($HD_JUDUL)): ?>
          <div class="mh-sug">
            <?php foreach ($hd_sug as $sg): ?><a href="<?= h($sg['u']) ?>"><?= h($sg['t']) ?></a><?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <?php if (empty($HD_JUDUL)): ?>
      <a href="<?= h($CUST) ?>help_center.php" class="mh-chat" aria-label="Chat admin"><i class="fa-regular fa-comment-dots"></i></a>
      <a href="<?= h($hd_cart_url) ?>" class="mh-cart" aria-label="Keranjang">
        <i class="fa-solid fa-cart-shopping"></i>
        <?php if ($hd_cart > 0): ?><span class="bd"><?= (int) $hd_cart ?></span><?php endif; ?>
      </a>
      <?php endif; ?>
    </div>
  </div>
</header>
<?php if (empty($HD_JUDUL)):
  $bn_file = basename($_SERVER['SCRIPT_NAME'] ?? '');
  $bn_in   = function ($f) use ($bn_file) { return in_array($bn_file, (array) $f, true) ? ' class="on"' : ''; };
  $bn_pes  = $hd_login ? $CUST . 'pesanan.php' : $ROOT . 'auth/login.php';
  $bn_me   = $hd_login ? $CUST . 'profile.php' : $ROOT . 'auth/login.php';
?>
<nav class="bn" aria-label="Menu bawah">
  <a href="index.php"<?= $bn_in('index.php') ?>><i class="fa-solid fa-house"></i>Beranda</a>
  <a href="index.php#kategori"><i class="fa-solid fa-table-cells-large"></i>Kategori</a>
  <a href="<?= h($hd_cart_url) ?>"<?= $bn_in('cart.php') ?>><i class="fa-solid fa-cart-shopping"></i>Keranjang<?php if ($hd_cart > 0): ?><span class="bd"><?= (int) $hd_cart ?></span><?php endif; ?></a>
  <a href="<?= h($bn_pes) ?>"<?= $bn_in(['pesanan.php', 'pesanan_detail.php', 'history.php']) ?>><i class="fa-solid fa-box"></i>Pesanan</a>
  <a href="<?= h($bn_me) ?>"<?= $bn_in(['profile.php', 'alamat.php', 'password.php', 'favorit.php']) ?>><i class="fa-regular fa-user"></i><?= $hd_login ? 'Saya' : 'Masuk' ?></a>
</nav>
<script>document.body.classList.add('has-bn');</script>
<?php endif; ?>
<script>
(function(){
  var mh = document.getElementById('mh');
  document.addEventListener('click', function(e){
    var u = document.getElementById('mhUser');
    if (u && !u.contains(e.target)) u.classList.remove('open');
  });
  function onScroll(){ mh.classList.toggle('compact', (window.pageYOffset || document.documentElement.scrollTop) > 60); }
  window.addEventListener('scroll', onScroll, {passive:true});
  onScroll();
})();
</script>