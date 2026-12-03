<?php
/**
 * admin/components/layout_top.php
 * Pembuka layout admin: cek login, <head>, sidebar, dan topbar.
 *
 * Variabel dari halaman (opsional):
 *   $page_title   judul tab & breadcrumb       (default: 'Dashboard')
 *   $extra_head   HTML tambahan di <head>      (mis. <script> Chart.js)
 *   $body_class   class tambahan pada <body>
 * Setiap halaman WAJIB menutup dengan include 'components/layout_bottom.php'.
 */
require_once __DIR__ . '/../../includes/session.php';
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../auth/login.php?area=admin");
    exit();
}
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/order_helper.php';
ensure_schema($koneksi);   // migrasi database otomatis (aman diulang)
require_once __DIR__ . '/../../includes/admin_ext.php';
ext_schema($koneksi);      // tabel & kolom fitur tambahan admin
flash_sync($koneksi);      // jadwal flash sale: mulai/berakhir otomatis

$current_page = basename($_SERVER['PHP_SELF']);
$page_title   = $page_title ?? 'Dashboard';

/* ---------- Hak akses per peran (owner / kasir / gudang) ---------- */
$ad_role = admin_role($koneksi);
if (!admin_boleh($current_page, $ad_role)) {
    header('Location: index.php?akses=ditolak');
    exit();
}

/* ---------- Foto profil admin ---------- */
$ad_uid = (int) $_SESSION['user_id'];
$ad_row = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT * FROM users WHERE id='$ad_uid' LIMIT 1"));
$ad_foto = null;
if (!empty($ad_row['foto_profil']) && file_exists(__DIR__ . '/../../uploads/profile/' . $ad_row['foto_profil'])) {
    $ad_foto = '../uploads/profile/' . $ad_row['foto_profil'];
}
$ad_nama = $_SESSION['name'] ?? 'Administrator';

/* ---------- Notifikasi (badge menu) ---------- */
$perlu_verif     = (int) (mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(id) AS total FROM orders WHERE payment_status='menunggu_verifikasi' AND status<>'dibatalkan'"))['total'] ?? 0);
$pending_orders  = (int) (mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(id) AS total FROM orders WHERE status='pending'"))['total'] ?? 0);
$unread_messages = (int) (mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(id) AS total FROM chats WHERE is_read='0' AND receiver_id='$ad_uid'"))['total'] ?? 0);
$stok_kritis_n   = (int) (mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) AS total FROM products WHERE stock <= COALESCE(stock_min,5)"))['total'] ?? 0);

/* ---------- Menu ---------- */
$menu_groups = [
    ['label' => 'Utama', 'items' => [
        ['title' => 'Dashboard', 'icon' => 'fa-gauge-high', 'link' => 'index.php'],
    ]],
    ['label' => 'Katalog', 'items' => [
        ['title' => 'Produk',    'icon' => 'fa-box-open',  'link' => 'kelola_produk.php'],
        ['title' => 'Kategori',  'icon' => 'fa-layer-group', 'link' => 'kategori.php'],
        ['title' => 'Inventori', 'icon' => 'fa-warehouse', 'link' => 'inventori.php'],
        ['title' => 'Barang Masuk', 'icon' => 'fa-truck-ramp-box', 'link' => 'barang_masuk.php'],
        ['title' => 'Laporan Stok', 'icon' => 'fa-clipboard-list', 'link' => 'laporan_stok.php'],
        ['title' => 'Stok Menipis', 'icon' => 'fa-triangle-exclamation', 'link' => 'stok_menipis.php', 'badge' => $stok_kritis_n],
        ['title' => 'Impor Produk (CSV)', 'icon' => 'fa-file-import', 'link' => 'impor_produk.php'],
    ]],
    ['label' => 'Penjualan', 'items' => [
        ['title' => 'Kelola Pesanan', 'icon' => 'fa-cart-shopping', 'link' => 'kelola_pesanan.php', 'badge' => $pending_orders],
        ['title' => 'Data Pesanan',   'icon' => 'fa-table-list',    'link' => 'orders.php', 'badge' => $perlu_verif],
        ['title' => 'Pesanan Massal', 'icon' => 'fa-list-check',    'link' => 'pesanan_massal.php'],
        ['title' => 'Laporan',        'icon' => 'fa-chart-line',    'link' => 'laporan.php'],
        ['title' => 'Analitik',       'icon' => 'fa-chart-pie',     'link' => 'analitik.php'],
        ['title' => 'Ekspor Data',    'icon' => 'fa-file-export',   'link' => 'ekspor.php'],
        ['title' => 'Voucher',        'icon' => 'fa-ticket',        'link' => 'voucher.php'],
        ['title' => 'Flash Sale',     'icon' => 'fa-bolt',          'link' => 'flash_sale.php'],
        ['title' => 'Banner & Promo', 'icon' => 'fa-image',         'link' => 'banner.php'],
    ]],
    ['label' => 'Pelanggan', 'items' => [
        ['title' => 'User',          'icon' => 'fa-users',    'link' => 'kelola_user.php'],
        ['title' => 'Pelanggan Terbaik', 'icon' => 'fa-crown', 'link' => 'pelanggan_terbaik.php'],
        ['title' => 'Ulasan',        'icon' => 'fa-star',     'link' => 'ulasan.php'],
        ['title' => 'Retur',         'icon' => 'fa-rotate-left', 'link' => 'retur.php'],
        ['title' => 'Chat Customer', 'icon' => 'fa-comments', 'link' => 'support_center.php', 'badge' => $unread_messages],
    ]],
    ['label' => 'Sistem', 'items' => [
        ['title' => 'Pengaturan', 'icon' => 'fa-gear',          'link' => 'pengaturan.php'],
        ['title' => 'Backup',     'icon' => 'fa-database',      'link' => 'backup.php'],
        ['title' => 'Peran Staf', 'icon' => 'fa-user-shield',   'link' => 'peran.php'],
        ['title' => 'Log Aktivitas', 'icon' => 'fa-clock-rotate-left', 'link' => 'log_aktivitas.php'],
        ['title' => 'Edit Profil','icon' => 'fa-user-pen',      'link' => 'edit_profile.php'],
    ]],
];

/* saring menu sesuai peran + data untuk pencarian Ctrl+K */
$sb_menu_js = [];
foreach ($menu_groups as $gi => $g) {
    foreach ($g['items'] as $ii => $m) {
        if (!admin_boleh($m['link'], $ad_role)) { unset($menu_groups[$gi]['items'][$ii]); continue; }
        $sb_menu_js[] = ['judul' => $m['title'], 'ico' => $m['icon'], 'href' => $m['link']];
    }
}
$menu_groups = array_values(array_filter($menu_groups, function ($g) { return !empty($g['items']); }));
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($page_title) ?> | Admin Sport Berkah</title>
<link rel="icon" type="image/png" href="../assets/img/favicon.png?v=2">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;700;900&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= h(asset_v('../', 'assets/css/theme.css')) ?>">
<link rel="stylesheet" href="<?= h(asset_v('../', 'assets/css/admin.css')) ?>">
<link rel="stylesheet" href="<?= h(asset_v('../', 'assets/css/admin_ext.css')) ?>">
<script>try{if(localStorage.getItem('sb_admin_theme')==='dark')document.documentElement.setAttribute('data-theme','dark');}catch(e){}</script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<?= $extra_head ?? '' ?>
</head>
<body class="ad-body <?= h($body_class ?? '') ?>">
<div class="ad">

  <aside class="ad-side" id="adSide">
    <div class="ad-brand">
      <img src="../assets/img/logo.jpg" alt="" onerror="this.onerror=null;this.src='../uploads/no-image.png'">
      <div><b>Sport<i>Berkah</i></b><small>Admin Panel</small></div>
    </div>
    <nav class="ad-nav">
      <?php foreach ($menu_groups as $group): ?>
        <div class="ad-label"><?= h($group['label']) ?></div>
        <?php foreach ($group['items'] as $m): ?>
          <a href="<?= h($m['link']) ?>" class="ad-item <?= $current_page === $m['link'] ? 'on' : '' ?>" title="<?= h($m['title']) ?>">
            <i class="fa-solid <?= h($m['icon']) ?> ic"></i><span><?= h($m['title']) ?></span>
            <?php if (!empty($m['badge'])): ?><em class="ad-badge" style="font-style:normal"><?= (int) $m['badge'] ?></em><?php endif; ?>
          </a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
    <script>
    (function(){
      // Sidebar tetap di posisi scroll terakhir saat pindah halaman (tidak lompat ke atas)
      var nav = document.querySelector('.ad-nav'), KEY = 'sb_nav_scroll';
      if (!nav) { return; }
      var y = null;
      try { y = sessionStorage.getItem(KEY); } catch(e){}
      if (y !== null) { nav.scrollTop = parseInt(y, 10) || 0; }
      else { var on = nav.querySelector('.ad-item.on'); if (on) { on.scrollIntoView({ block: 'nearest' }); } }
      function simpan(){ try { sessionStorage.setItem(KEY, String(nav.scrollTop)); } catch(e){} }
      nav.addEventListener('scroll', simpan, { passive: true });
      nav.addEventListener('click', simpan);
      window.addEventListener('pagehide', simpan);
    })();
    </script>
    <div class="ad-foot"><a href="../auth/logout.php?area=admin"><i class="fa-solid fa-right-from-bracket"></i><span>Keluar</span></a></div>
  </aside>
  <div class="ad-overlay" id="adOverlay"></div>

  <div class="ad-main">
    <header class="ad-top">
      <button type="button" class="ad-burger" id="adBurger" aria-label="Menu"><i class="fa-solid fa-bars"></i></button>
      <div class="ad-crumb"><span>Admin</span><i class="fa-solid fa-chevron-right"></i><b><?= h($page_title) ?></b></div>
      <div class="ad-right">
        <button type="button" class="ad-kbd" id="adKbd" aria-label="Cari"><i class="fa-solid fa-magnifying-glass"></i><span>Cari...</span><kbd>Ctrl K</kbd></button>
        <span class="ad-date"><?= date('d M Y') ?></span>
        <button type="button" class="ad-ic" id="adTheme" aria-label="Mode gelap"><i class="fa-solid fa-moon"></i></button>
        <button type="button" class="ad-ic" id="adBell" aria-label="Notifikasi"><i class="fa-solid fa-bell"></i><span class="dot"></span></button>
        <a href="../index.php" target="_blank" class="ad-store"><i class="fa-solid fa-store"></i><span>Lihat toko</span></a>
        <a href="edit_profile.php" class="ad-me">
          <span class="av"><?php if ($ad_foto): ?><img src="<?= h($ad_foto) ?>" alt=""><?php else: ?><?= h(strtoupper(substr($ad_nama, 0, 1))) ?><?php endif; ?></span>
          <div><b><?= h($ad_nama) ?></b><span><?= $ad_role === 'owner' ? 'Super Admin' : ucfirst(h($ad_role)) ?></span></div>
        </a>
        <a href="../auth/logout.php?area=admin" class="ad-out" title="Keluar" aria-label="Keluar"><i class="fa-solid fa-right-from-bracket"></i></a>
      </div>
    </header>
    <div class="ad-pop" id="adPop">
      <h4><span>Notifikasi</span><span class="ad-pop-act"><button type="button" class="ad-ic" id="adReadAll" title="Tandai semua dibaca" aria-label="Tandai semua dibaca" style="width:28px;height:28px"><i class="fa-solid fa-check-double"></i></button><button type="button" class="ad-ic" id="adClearAll" title="Hapus semua" aria-label="Hapus semua" style="width:28px;height:28px"><i class="fa-regular fa-trash-can"></i></button><button type="button" class="ad-ic" id="adMute" style="width:28px;height:28px" aria-label="Bunyi"><i class="fa-solid fa-volume-high"></i></button></span></h4>
      <div class="ad-pop-l" id="adPopL"><div class="ad-pop-e">Memuat...</div></div>
      <div class="ad-pop-e" id="adStokInfo" style="padding:10px"></div>
    </div>
    <main class="ad-content">