<?php
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';
require_once 'cart_helper.php';
require_once '../includes/helpers.php';
require_once '../includes/order_helper.php';
require_once '../includes/product_card.php';
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}
$user_id = (int) $_SESSION['user_id'];
ensure_reviews_table($koneksi);
ensure_schema($koneksi);
require_once '../includes/retur_helper.php';
ensure_returns_table($koneksi);

// tab => [label, kondisi SQL (alias o)]
$tabs = [
    'semua'    => ['Semua', null],
    'bayar'    => ['Belum Bayar', "o.status = 'pending' AND o.payment_status = 'pending' AND UPPER(o.payment_method) NOT LIKE 'COD%'"],
    'dikemas'  => ['Sedang Dikemas', "o.status = 'diproses' OR (o.status = 'pending' AND (o.payment_status IN ('lunas','paid','menunggu_verifikasi') OR UPPER(o.payment_method) LIKE 'COD%'))"],
    'dikirim'  => ['Dikirim', "o.status = 'dikirim'"],
    'selesai'  => ['Selesai', "o.status = 'selesai'"],
    'batal'    => ['Dibatalkan', "o.status = 'dibatalkan'"],
    'retur'    => ['Pengembalian Barang', "EXISTS (SELECT 1 FROM order_returns rt WHERE rt.order_id = o.id)"],
];
if (($_GET['tab'] ?? '') === 'menunggu') { $_GET['tab'] = 'dikemas'; }   // tautan lama
$tab = $_GET['tab'] ?? 'semua';
if (!is_string($tab) || !isset($tabs[$tab])) { $tab = 'semua'; }
$cari = is_string($_GET['cari'] ?? null) ? trim($_GET['cari']) : '';
$flash = $_SESSION['pesanan_msg'] ?? '';
unset($_SESSION['pesanan_msg']);
$ulasanFlash = $_SESSION['ulasan_flash'] ?? null;
unset($_SESSION['ulasan_flash']);

// BELI LAGI: masukkan produk dari pesanan lama ke keranjang
if (isset($_POST['beli_lagi'])) {
    $oid = (int) $_POST['beli_lagi'];
    $rs = mysqli_query($koneksi, "
        SELECT p.id, p.name, p.stock, oi.quantity,
               (SELECT COUNT(*) FROM product_variants v WHERE v.product_id = p.id) AS varian
        FROM order_items oi
        JOIN orders o ON o.id = oi.order_id
        JOIN products p ON p.id = oi.product_id
        WHERE o.id = $oid AND o.user_id = $user_id
    ");
    $pilih = []; $perluVarian = 0; $habis = [];
    while ($p = mysqli_fetch_assoc($rs)) {
        if ($p['varian'] > 0) { $perluVarian = (int) $p['id']; continue; }
        $pid = (int) $p['id'];
        $ada = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT qty FROM cart_items WHERE user_id = $user_id AND product_id = $pid AND variant_id = 0"));
        $tambah = min((int) $p['quantity'], (int) $p['stock'] - (int) ($ada['qty'] ?? 0));
        if ($tambah > 0) { cart_add_item($koneksi, $user_id, $pid, $tambah); }
        if ($tambah > 0 || $ada) {
            cart_pilih_produk($koneksi, $user_id, $pid);
            $pilih = array_merge($pilih, $_SESSION['checkout_pilih']);
        } else {
            $habis[] = $p['name'];
        }
    }
    // produk bervarian: pembeli harus memilih variasinya lagi
    if ($perluVarian) { header("Location: detail.php?id=$perluVarian"); exit(); }
    if ($pilih) { header("Location: cart.php"); exit(); }
    $_SESSION['pesanan_msg'] = $habis ? 'Stok habis: ' . implode(', ', $habis) : 'Produk sudah tidak tersedia.';
    header("Location: pesanan.php");
    exit();
}

$where = "o.user_id = $user_id";
if ($tabs[$tab][1]) { $where .= " AND (" . $tabs[$tab][1] . ")"; }
if ($cari !== '') {
    $like = esc($koneksi, addcslashes($cari, '%_\\'));
    $no   = (int) ltrim($cari, '#');
    $where .= " AND (o.id = $no OR EXISTS (SELECT 1 FROM order_items oi JOIN products p ON p.id = oi.product_id
                WHERE oi.order_id = o.id AND p.name LIKE '%$like%'))";
}
$order = mysqli_query($koneksi, "SELECT o.* FROM orders o WHERE $where ORDER BY o.id DESC");

$cnt = [];
foreach ($tabs as $k => $t) {
    $w = $t[1] ? " AND ($t[1])" : '';
    $cnt[$k] = (int) mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) AS n FROM orders o WHERE o.user_id = $user_id $w"))['n'];
}
$akun = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT username, foto FROM users WHERE id = $user_id"));
$toko = setting($koneksi, 'nama_toko');
$page_title = 'Pesanan Saya';
include 'components/head.php';
include 'components/navbar.php';
?>
<div class="mk"><div class="container mk-acc">
  <?php $menu = 'pesanan'; include 'components/account_nav.php'; ?>

  <div style="min-width:0">
    <?php if ($flash): ?><div class="alert alert-error"><i class="fa-solid fa-circle-exclamation"></i> <?= h($flash) ?></div><?php endif; ?>

    <?php if ($ulasanFlash): ?><div class="alert <?= $ulasanFlash[0] === 'ok' ? 'alert-success' : 'alert-error' ?>"><i class="fa-solid <?= $ulasanFlash[0] === 'ok' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i> <?= h($ulasanFlash[1]) ?></div><?php endif; ?>

    <nav class="mk-box mk-tabs">
      <?php foreach ($tabs as $k => $t): ?>
        <a href="pesanan.php?tab=<?= $k ?>" class="<?= $tab === $k ? 'on' : '' ?>"><?= h($t[0]) ?><?php if (in_array($k, ['bayar', 'dikemas', 'dikirim'], true) && $cnt[$k] > 0): ?> (<?= $cnt[$k] ?>)<?php endif; ?></a>
      <?php endforeach; ?>
    </nav>

    <form class="mk-find" method="GET" role="search">
      <input type="hidden" name="tab" value="<?= h($tab) ?>">
      <i class="fa-solid fa-magnifying-glass"></i>
      <input type="search" name="cari" value="<?= h($cari) ?>" placeholder="Cari berdasarkan No. Pesanan atau Nama Produk" aria-label="Cari pesanan">
    </form>

    <?php if (mysqli_num_rows($order) > 0): ?>
      <?php while ($row = mysqli_fetch_assoc($order)) { include 'components/order_card.php'; } ?>
    <?php else: ?>
      <div class="mk-box mk-empty">
        <i class="fa-solid fa-clipboard-list"></i>
        <?= $cari !== '' ? 'Pesanan tidak ditemukan.' : 'Belum ada pesanan.' ?><br>
        <a href="index.php" class="mk-btn primary">Belanja Sekarang</a>
      </div>
      <?php
        // "Kamu Mungkin Juga Suka": produk terlaris, ditampilkan saat belum ada pesanan (seperti Shopee)
        $rekom = mysqli_fetch_all(mysqli_query($koneksi, "
            SELECT p.*, c.category_name,
                   COALESCE(rv.avg_rating, 0) AS avg_rating, COALESCE(rv.review_count, 0) AS review_count,
                   COALESCE(s.sold, 0) AS sold
            FROM products p
            LEFT JOIN categories c ON c.id = p.category_id
            LEFT JOIN (SELECT product_id, AVG(rating) AS avg_rating, COUNT(*) AS review_count FROM product_reviews WHERE status = 'tampil' GROUP BY product_id) rv ON rv.product_id = p.id
            LEFT JOIN (SELECT oi.product_id, SUM(oi.quantity) AS sold FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE o.status = 'selesai' GROUP BY oi.product_id) s ON s.product_id = p.id
            WHERE p.stock > 0 OR EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.stok > 0)
            ORDER BY sold DESC, p.id DESC LIMIT 8
        "), MYSQLI_ASSOC);
      ?>
      <?php if ($rekom): ?>
        <div class="rk-h">Kamu Mungkin Juga Suka</div>
        <div class="pgrid"><?php foreach ($rekom as $p) { echo kartu_produk($p, '../', '', true); } ?></div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div></div>
<?php include 'components/footer.php'; ?>
</body>
</html>