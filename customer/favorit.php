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
ensure_produk_ext($koneksi);
ensure_reviews_table($koneksi);
$user_id = (int) $_SESSION['user_id'];
$akun = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT * FROM users WHERE id = $user_id"));

$fav = mysqli_fetch_all(mysqli_query($koneksi, "
    SELECT p.*, c.category_name,
           COALESCE(rv.avg_rating, 0) AS avg_rating, COALESCE(rv.review_count, 0) AS review_count,
           COALESCE(s.sold, 0) AS sold
    FROM product_favorites f
    JOIN products p ON p.id = f.product_id
    LEFT JOIN categories c ON c.id = p.category_id
    LEFT JOIN (SELECT product_id, AVG(rating) AS avg_rating, COUNT(*) AS review_count FROM product_reviews WHERE status = 'tampil' GROUP BY product_id) rv ON rv.product_id = p.id
    LEFT JOIN (SELECT oi.product_id, SUM(oi.quantity) AS sold FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE o.status = 'selesai' GROUP BY oi.product_id) s ON s.product_id = p.id
    WHERE f.user_id = $user_id ORDER BY p.id DESC
"), MYSQLI_ASSOC);

$page_title = 'Favorit Saya';
include 'components/head.php';
include 'components/navbar.php';
?>
<div class="mk"><div class="container mk-acc">
  <?php $menu = 'favorit'; include 'components/account_nav.php'; ?>
  <div style="min-width:0">
    <section class="mk-box" style="padding:24px 28px">
      <h1 style="font-size:18px;font-family:inherit;font-weight:500;border-bottom:1px solid #efefef;padding-bottom:14px;margin-bottom:18px">Produk Favorit <span class="mk-mut">(<?= count($fav) ?>)</span></h1>
      <?php if ($fav): ?>
        <div class="pgrid" style="grid-template-columns:repeat(4,minmax(0,1fr))"><?php foreach ($fav as $p) { echo kartu_produk($p, '../', '', true); } ?></div>
      <?php else: ?>
        <div class="mk-empty" style="padding:50px 0"><i class="fa-regular fa-heart"></i>Belum ada produk favorit.<br><a href="index.php" class="mk-btn primary">Jelajahi Produk</a></div>
      <?php endif; ?>
    </section>
  </div>
</div></div>
<?php include 'components/footer.php'; ?>
</body>
</html>
