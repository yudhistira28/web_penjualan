<?php
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';
require_once '../includes/helpers.php';
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$id  = (int) ($_GET['id'] ?? 0);
$uid = (int) $_SESSION['user_id'];
$isAdmin = ($_SESSION['role'] ?? '') === 'admin';

// hanya pemilik pesanan (atau admin) yang boleh melihat invoice
$order = mysqli_query($koneksi, "SELECT * FROM orders WHERE id='$id'" . ($isAdmin ? '' : " AND user_id='$uid'"));
$order_data = mysqli_fetch_assoc($order);
if (!$order_data) {
    http_response_code(404);
    die("Invoice tidak ditemukan.");
}

$items = mysqli_query($koneksi, "
    SELECT order_items.*, products.name, products.image
    FROM order_items
    JOIN products ON order_items.product_id = products.id
    WHERE order_items.order_id='$id'
");
// disimpan ke array: dipakai untuk tampilan layar & format struk saat print
$itemsArr = mysqli_fetch_all($items, MYSQLI_ASSOC);
$tanggalStruk = !empty($order_data['created_at']) ? date('d/m/Y H:i', strtotime($order_data['created_at'])) : '-';

$stClass = ['pending' => 'chip-amber', 'diproses' => 'chip-blue', 'dikirim' => 'chip-orange', 'selesai' => 'chip-green', 'dibatalkan' => 'chip-red'][$order_data['status']] ?? 'chip-orange';
$stIcon  = ['pending' => 'fa-clock', 'diproses' => 'fa-box', 'dikirim' => 'fa-truck-fast', 'selesai' => 'fa-circle-check', 'dibatalkan' => 'fa-ban'][$order_data['status']] ?? 'fa-clock';
// COD: dibayar saat barang diterima, jadi pesanan selesai = lunas
$payRaw = strtolower((string) $order_data['payment_status']);
if ($order_data['status'] === 'selesai' && strtoupper((string) $order_data['payment_method']) === 'COD') { $payRaw = 'lunas'; }
$payLabel = ['pending' => 'Belum dibayar', 'lunas' => 'Lunas', 'paid' => 'Lunas', 'settlement' => 'Lunas', 'capture' => 'Lunas', 'menunggu_verifikasi' => 'Menunggu verifikasi', 'perlu_refund' => 'Perlu pengembalian dana'][$payRaw] ?? ucfirst($payRaw);
$payClass = in_array($payRaw, ['lunas', 'paid', 'settlement', 'capture'], true) ? 'chip-green' : 'chip-amber';

$page_title = 'Invoice #' . $order_data['id'];
include 'components/head.php';
include 'components/navbar.php';
?>

<style>
/* ===== CETAK: tampilan sama persis dengan layar (A4), bukan struk ===== */
.struk{display:none!important}
@page{size:A4;margin:12mm}
@media print{
  *{-webkit-print-color-adjust:exact;print-color-adjust:exact}
  html,body{background:#fff!important}
  .sh,.sf,.crumb,.iv-btns,.no-print,nav,header,footer{display:none!important}
  .page-bg,.iv-wrap{display:block!important;background:#fff!important;padding:0!important;margin:0!important}
  .iv-wrap .container{max-width:100%!important;padding:0!important;width:100%!important}
  .card.iv{box-shadow:none!important;border:0!important;max-width:100%!important;padding:0!important;margin:0!important}
  .iv-two{grid-template-columns:repeat(2,1fr)!important}
  .iv-box,.ord-item,.iv-total{break-inside:avoid;page-break-inside:avoid}
  .struk{display:none!important}
}
</style>
<div class="page-bg iv-wrap"><div class="container">
  <div class="crumb"><a href="index.php">Beranda</a><i class="fa-solid fa-angle-right"></i><a href="pesanan.php">Pesanan</a><i class="fa-solid fa-angle-right"></i><span class="now">Invoice</span></div>

  <div class="card iv">
    <div class="iv-head">
      <div class="iv-brand"><img src="../assets/img/logo.jpg" alt="">SPORT<span style="color:var(--primary)">BERKAH</span></div>
      <div class="iv-title">
        <h2>INVOICE</h2>
        <p>Order #<?= (int) $order_data['id'] ?></p>
        <p><?= h($tanggalStruk) ?></p>
      </div>
    </div>

    <div class="iv-two">
      <div class="iv-box">
        <h3><i class="fa-solid fa-user"></i> Data customer</h3>
        <p><b>Nama:</b> <?= h($order_data['customer_name']) ?></p>
        <p><b>No HP:</b> <?= h($order_data['phone']) ?></p>
        <p><b>Alamat:</b><br><?= nl2br(h($order_data['address'])) ?></p>
      </div>
      <div class="iv-box">
        <h3><i class="fa-solid fa-wallet"></i> Pembayaran</h3>
        <p><b>Metode:</b> <?= h($order_data['payment_method']) ?></p>
        <p><b>Status bayar:</b> <span class="chip <?= $payClass ?>" style="height:24px;font-size:11px"><?= h($payLabel) ?></span></p>
        <p style="margin-top:10px"><span class="chip <?= $stClass ?>"><i class="fa-solid <?= $stIcon ?>"></i> <?= h(strtoupper($order_data['status'])) ?></span></p>
      </div>
    </div>

    <?php foreach ($itemsArr as $item): $subtotal = $item['price'] * $item['quantity']; ?>
    <div class="ord-item" style="padding-left:0;padding-right:0">
      <div class="im"><img src="<?= h(img_url('../', $item['image'])) ?>" alt="" onerror="this.onerror=null;this.src='../uploads/no-image.png'"></div>
      <div>
        <div class="n"><?= h($item['name']) ?><?= !empty($item['variant_name']) ? ' <small style="color:var(--ink-3)">(' . h($item['variant_name']) . ')</small>' : '' ?></div>
        <div class="q">Jumlah: <?= (int) $item['quantity'] ?> &times; Rp <?= rp($item['price']) ?></div>
      </div>
      <div class="pr">Rp <?= rp($subtotal) ?></div>
    </div>
    <?php endforeach; ?>

    <?php if ((float) ($order_data['subtotal'] ?? 0) > 0): ?>
    <div class="iv-rinci">
      <div><span>Subtotal produk</span><b>Rp <?= rp($order_data['subtotal']) ?></b></div>
      <div><span>Ongkos kirim<?= !empty($order_data['shipping_method']) ? ' (' . h(ucfirst($order_data['shipping_method'])) . ')' : '' ?></span><b><?= (float) $order_data['shipping_cost'] > 0 ? 'Rp ' . rp($order_data['shipping_cost']) : 'Gratis' ?></b></div>
      <?php if ((float) $order_data['discount'] > 0): ?><div><span>Diskon voucher <?= !empty($order_data['voucher_code']) ? '(' . h($order_data['voucher_code']) . ')' : '' ?></span><b>- Rp <?= rp($order_data['discount']) ?></b></div><?php endif; ?>
    </div>
    <?php endif; ?>
    <?php if (!empty($order_data['tracking_number'])): ?><p class="muted" style="margin-top:14px"><b>Pengiriman:</b> <?= h($order_data['courier'] ?: 'Kurir') ?> &bull; Resi <?= h($order_data['tracking_number']) ?></p><?php endif; ?>
    <div class="iv-total"><span>Total pembayaran</span><b>Rp <?= rp($order_data['total']) ?></b></div>

    <div class="iv-btns no-print">
      <button type="button" onclick="window.print()" class="btn btn-ghost"><i class="fa-solid fa-print"></i> Cetak invoice</button>
      <a href="index.php" class="btn btn-primary"><i class="fa-solid fa-house"></i> Kembali belanja</a>
    </div>
  </div>
</div></div>

<!-- STRUK CETAK: tersembunyi di layar, tampil saat window.print() -->
<div class="struk">
  <div class="struk-c"><div class="struk-store">SPORT.BERKAH</div><div>Perlengkapan Olahraga Original</div></div>
  <div class="struk-ln"></div>
  <div class="struk-r"><span>No. Order</span><span>#<?= (int) $order_data['id'] ?></span></div>
  <div class="struk-r"><span>Tanggal</span><span><?= h($tanggalStruk) ?></span></div>
  <div class="struk-ln"></div>
  <div class="struk-r"><span>Nama</span><span><?= h($order_data['customer_name']) ?></span></div>
  <div class="struk-r"><span>No HP</span><span><?= h($order_data['phone']) ?></span></div>
  <div>Alamat: <?= h($order_data['address']) ?></div>
  <div class="struk-ln"></div>
  <?php foreach ($itemsArr as $item): ?>
    <div class="struk-n"><?= h($item['name']) ?></div>
    <div class="struk-r"><span><?= (int) $item['quantity'] ?> x Rp <?= rp($item['price']) ?></span><span>Rp <?= rp($item['price'] * $item['quantity']) ?></span></div>
  <?php endforeach; ?>
  <div class="struk-ln"></div>
  <div class="struk-r struk-t"><span>TOTAL</span><span>Rp <?= rp($order_data['total']) ?></span></div>
  <div class="struk-r"><span>Metode Bayar</span><span><?= h($order_data['payment_method']) ?></span></div>
  <div class="struk-r"><span>Status</span><span><?= h(strtoupper($order_data['status'])) ?></span></div>
  <div class="struk-ln"></div>
  <div class="struk-c">Terima kasih telah berbelanja<br>di SPORT.BERKAH!</div>
</div>

<?php include 'components/footer.php'; ?>
</body>
</html>
