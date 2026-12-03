<?php
/**
 * includes/store_header_shopee.php
 * Header gaya marketplace untuk halaman CUSTOMER (bar atas, logo + kolom cari + keranjang,
 * saran kata kunci). Dipakai di beranda publik dan semua halaman customer (dipanggil dari includes/store_header.php).
 * Variabel: $ROOT, $CUST (sudah di-set oleh store_header.php)
 */
$sx_uid   = (int) ($_SESSION['user_id'] ?? 0);
$sx_login = $sx_uid > 0;
$sx_cart  = $sx_login ? cart_count($koneksi, $sx_uid) : 0;
$sx_q     = isset($_GET['q']) ? trim($_GET['q']) : '';
$sx_nama  = 'Akun';
$sx_foto  = '';
$sx_notif = 0;

if ($sx_login) {
    $st = mysqli_prepare($koneksi, "SELECT username, foto FROM users WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($st, "i", $sx_uid);
    mysqli_stmt_execute($st);
    $sx_row = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
    mysqli_stmt_close($st);

    $sx_nama = $sx_row['username'] ?? 'Akun';
    $sx_foto = (!empty($sx_row['foto']) && file_exists(__DIR__ . '/../uploads/profile/' . $sx_row['foto']))
        ? $ROOT . 'uploads/profile/' . $sx_row['foto']
        : 'https://ui-avatars.com/api/?name=' . urlencode($sx_nama) . '&background=ffffff&color=e8281a';

    // Notifikasi = jumlah pesanan yang masih berjalan (belum selesai)
    $st = mysqli_prepare($koneksi, "SELECT COUNT(*) FROM orders WHERE user_id = ? AND status NOT IN ('selesai','dibatalkan')");
    if ($st) {
        mysqli_stmt_bind_param($st, "i", $sx_uid);
        mysqli_stmt_execute($st);
        mysqli_stmt_bind_result($st, $sx_n);
        mysqli_stmt_fetch($st);
        $sx_notif = (int) $sx_n;
        mysqli_stmt_close($st);
    }
}

// Beranda: di landing publik tetap index.php (bukan customer/index.php yang butuh login)
$sx_home     = ($ROOT === '') ? 'index.php' : $CUST . 'index.php';
$sx_cart_url = $sx_login ? $CUST . 'cart.php' : $ROOT . 'auth/login.php';
$sx_toko     = setting($koneksi, 'nama_toko');
$sx_tel      = setting($koneksi, 'telepon');
$sx_soc      = [
    ['fa-facebook-f', setting($koneksi, 'facebook'),  'Facebook'],
    ['fa-instagram',  setting($koneksi, 'instagram'), 'Instagram'],
    ['fa-tiktok',     setting($koneksi, 'tiktok'),    'TikTok'],
];

// Saran kata kunci = kategori utama (otomatis dari tabel categories)
$sx_sug = [];
$sx_par = ($rsc = mysqli_query($koneksi, "SHOW COLUMNS FROM categories LIKE 'parent_id'")) && mysqli_num_rows($rsc) > 0;
$rsk = mysqli_query($koneksi, $sx_par
    ? "SELECT category_name FROM categories WHERE parent_id IS NULL OR parent_id = 0 ORDER BY id LIMIT 6"
    : "SELECT category_name FROM categories ORDER BY id LIMIT 6");
while ($rsk && ($k = mysqli_fetch_assoc($rsk))) {
    $sx_sug[] = ['t' => $k['category_name'], 'u' => $sx_home . '?kategori=' . urlencode(kategori_slug($k['category_name'])) . '#produk'];
}
?>
<style>
/* ===== Header gaya marketplace (beranda & halaman customer) ===== */
.sbx-top,.sbx-main{background:linear-gradient(180deg,#e8281a 0%,#ff5a26 100%);color:#fff;font-family:'Poppins',system-ui,sans-serif}
.sbx-top{font-size:12.5px;padding:7px 0}
.sbx-top .container,.sbx-main .container{max-width:1200px}
.sbx-top .container{display:flex;align-items:center;justify-content:space-between;gap:14px}
.sbx-l,.sbx-r{display:flex;align-items:center;gap:14px;min-width:0}
.sbx-top a,.sbx-top button{color:#fff;font:inherit;background:none;border:0;padding:0;cursor:pointer;display:inline-flex;align-items:center;gap:6px;white-space:nowrap}
.sbx-top a:hover,.sbx-top button:hover{opacity:.8}
.sbx-sep{width:1px;height:13px;background:rgba(255,255,255,.55)}
.sbx-soc{display:flex;align-items:center;gap:7px}
.sbx-soc a{width:18px;height:18px;border-radius:50%;background:#fff;color:#e8281a !important;justify-content:center;font-size:10px}
.sbx-dot{display:inline-grid;place-items:center;min-width:16px;height:16px;padding:0 4px;border-radius:8px;background:#fff;color:#e8281a;font-size:10px;font-weight:700;line-height:1}
.sbx-user{position:relative}
.sbx-user>button img{width:22px;height:22px;border-radius:50%;object-fit:cover;background:#fff}
.sbx-user>button b{font-weight:600;max-width:120px;overflow:hidden;text-overflow:ellipsis}
.sbx-menu{position:absolute;right:0;top:100%;margin-top:10px;width:170px;padding:0;background:#fff;border-radius:2px;box-shadow:0 1px 3.125rem 0 rgba(0,0,0,.2);display:none;z-index:2100;color:#333}
.sbx-menu::before{content:"";position:absolute;left:0;right:0;top:-12px;height:12px}
.sbx-menu::after{content:"";position:absolute;right:22px;top:-7px;width:14px;height:14px;background:#fff;transform:rotate(45deg)}
.sbx-user:hover .sbx-menu,.sbx-user.open .sbx-menu{display:block}
.sbx-menu a{position:relative;z-index:1;display:block !important;color:#333 !important;background:#fff;padding:12px 16px;font-size:14px}
.sbx-menu a:first-child{border-radius:2px 2px 0 0}
.sbx-menu a:last-child{border-radius:0 0 2px 2px}
.sbx-menu a:hover{background:#fafafa;color:#e8281a !important;opacity:1}
.sbx-menu a.out{margin:0;border-top:0}

.sbx-main{position:sticky;top:0;z-index:2000;padding:14px 0 6px;box-shadow:0 2px 10px rgba(0,0,0,.08)}
.sbx-row{display:flex;align-items:center;gap:34px}
.sbx-logo{display:flex;align-items:center;gap:10px;flex-shrink:0;color:#fff}
.sbx-logo img{width:44px;height:44px;border-radius:50%;object-fit:cover;background:#111;border:2px solid #fff}
.sbx-logo b{display:block;font-family:'Playfair Display',Georgia,serif;font-size:26px;font-weight:900;line-height:1}
.sbx-logo small{display:block;font-size:9px;letter-spacing:2px;text-transform:uppercase;opacity:.9;margin-top:2px}
.sbx-search{flex:1;min-width:0}
.sbx-form{display:flex;height:40px;padding:3px;background:#fff;border-radius:3px;box-shadow:0 1px 3px rgba(0,0,0,.12)}
.sbx-form input{flex:1;min-width:0;border:0;outline:0;padding:0 12px;font:14px 'Poppins',sans-serif;color:#222;background:transparent}
.sbx-form button{width:62px;border:0;border-radius:2px;background:#e8281a;color:#fff;font-size:15px;cursor:pointer}
.sbx-form button:hover{background:#c01e12}
.sbx-sug{display:flex;gap:16px;margin-top:6px;overflow:hidden;height:20px;font-size:11.5px}
.sbx-sug a{color:#fff;white-space:nowrap;opacity:.95}
.sbx-sug a:hover{opacity:.75}
.sbx-cart{position:relative;flex-shrink:0;width:52px;height:40px;display:grid;place-items:center;color:#fff;font-size:24px;margin-left:6px}
.sbx-cart .sbx-dot{position:absolute;top:-2px;right:0;border:1px solid #e8281a}
.sbx-login a{color:#fff}
@media (max-width:900px){
  .sbx-l .sbx-hide-m,.sbx-r .sbx-hide-m{display:none}
}
@media (max-width:720px){
  .sbx-top{font-size:12px}
  .sbx-l{display:none}
  .sbx-r{margin-left:auto}
  .sbx-main{padding:10px 0}
  .sbx-row{flex-wrap:wrap;gap:10px 12px}
  .sbx-logo b{font-size:22px}
  .sbx-logo small{display:none}
  .sbx-logo img{width:38px;height:38px}
  .sbx-cart{margin:0 0 0 auto;order:2}
  .sbx-search{order:3;flex-basis:100%}
  .sbx-sug{display:none}
}
</style>

<div class="sbx-top">
  <div class="container">
    <div class="sbx-l">
      <a href="<?= h($sx_home) ?>">Beranda</a>
      <span class="sbx-sep"></span>
      <?php if ($sx_login): ?>
      <a href="<?= h($CUST) ?>history.php" class="sbx-hide-m">Riwayat Belanja</a>
      <span class="sbx-sep sbx-hide-m"></span>
      <?php endif; ?>
      <span>Ikuti kami di</span>
      <div class="sbx-soc">
        <?php foreach ($sx_soc as $s): if (trim($s[1]) === '') continue; ?>
          <a href="<?= h($s[1]) ?>" target="_blank" rel="noopener" aria-label="<?= h($s[2]) ?>"><i class="fa-brands <?= h($s[0]) ?>"></i></a>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="sbx-r">
      <?php if ($sx_login): ?>
        <a href="<?= h($CUST) ?>pesanan.php"><i class="fa-regular fa-bell"></i> Notifikasi<?php if ($sx_notif > 0): ?> <span class="sbx-dot"><?= (int) $sx_notif ?></span><?php endif; ?></a>
      <?php endif; ?>
      <a href="<?= h($CUST) ?>help_center.php"><i class="fa-regular fa-circle-question"></i> Bantuan</a>
      <?php if ($sx_tel !== ''): ?><span class="sbx-hide-m"><i class="fa-solid fa-phone"></i> <?= h($sx_tel) ?></span><?php endif; ?>

      <?php if ($sx_login): ?>
        <div class="sbx-user" id="sbxUser">
          <button type="button" aria-haspopup="true" aria-label="Menu akun" onclick="document.getElementById('sbxUser').classList.toggle('open')">
            <img src="<?= h($sx_foto) ?>" alt=""><b><?= h($sx_nama) ?></b>
          </button>
          <div class="sbx-menu">
            <a href="<?= h($CUST) ?>profile.php">Akun Saya</a>
            <a href="<?= h($CUST) ?>pesanan.php">Pesanan Saya</a>
            <a href="<?= h($ROOT) ?>auth/logout.php" class="out">Log Out</a>
          </div>
        </div>
      <?php else: ?>
        <span class="sbx-login"><a href="<?= h($ROOT) ?>auth/register.php">Daftar</a></span>
        <span class="sbx-sep"></span>
        <span class="sbx-login"><a href="<?= h($ROOT) ?>auth/login.php">Masuk</a></span>
      <?php endif; ?>
    </div>
  </div>
</div>

<header class="sbx-main">
  <div class="container">
    <div class="sbx-row">
      <a href="<?= h($sx_home) ?>" class="sbx-logo" aria-label="<?= h($sx_toko) ?> - Beranda">
        <img src="<?= h($ROOT) ?>assets/img/logo.jpg" alt="" onerror="this.onerror=null;this.src='<?= h($ROOT) ?>uploads/no-image.png'">
        <div><b>SportBerkah</b><small>Toko Olahraga</small></div>
      </a>

      <div class="sbx-search">
        <form class="sbx-form" action="<?= h($sx_home) ?>#produk" method="GET" role="search">
          <input type="search" name="q" value="<?= h($sx_q) ?>" placeholder="Cari kacamata renang, jersey, sepatu lari..." autocomplete="off" aria-label="Cari produk">
          <button type="submit" aria-label="Cari"><i class="fa-solid fa-magnifying-glass"></i></button>
        </form>
        <?php if ($sx_sug): ?>
        <div class="sbx-sug">
          <?php foreach ($sx_sug as $g): ?><a href="<?= h($g['u']) ?>"><?= h($g['t']) ?></a><?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>

      <a href="<?= h($sx_cart_url) ?>" class="sbx-cart" aria-label="Keranjang">
        <i class="fa-solid fa-cart-shopping"></i>
        <?php if ($sx_cart > 0): ?><span class="sbx-dot"><?= (int) $sx_cart ?></span><?php endif; ?>
      </a>
    </div>
  </div>
</header>
<script>
document.addEventListener('click', function(e){
  var u = document.getElementById('sbxUser');
  if (u && !u.contains(e.target)) u.classList.remove('open');
});
</script>