<?php
/**
 * admin/invoice.php
 * Invoice pesanan di dalam layout admin (sidebar + topbar tetap ada).
 * Saat dicetak (Ctrl+P) sidebar/topbar disembunyikan, hanya kartu invoice yang tercetak.
 */
$isModal = isset($_GET['modal']);   // true: fragmen untuk jendela melayang di Kelola Pesanan
if ($isModal) {
    require_once __DIR__ . '/../includes/session.php';
    require_once '../config/koneksi.php';
    require_once '../includes/helpers.php';
    if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
        http_response_code(403);
        echo '<div class="empty" style="color:var(--red);padding:30px">Akses ditolak.</div>';
        exit();
    }
} else {
    $page_title = 'Invoice';
    include 'components/layout_top.php';   // cek login admin, koneksi, helpers
}

$id = (int) ($_GET['id'] ?? 0);
$stmt = mysqli_prepare($koneksi, "SELECT * FROM orders WHERE id = ?");
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$o = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$o) {
    echo '<div class="panel"><div class="empty" style="padding:40px"><h2>Invoice tidak ditemukan</h2><p><a class="btn btn-primary btn-sm" href="kelola_pesanan.php">Kembali ke Kelola Pesanan</a></p></div></div>';
    if (!$isModal) include 'components/layout_bottom.php';
    exit();
}

$items = mysqli_fetch_all(mysqli_query($koneksi, "
    SELECT oi.quantity, oi.price, p.name, p.image
    FROM order_items oi LEFT JOIN products p ON p.id = oi.product_id
    WHERE oi.order_id = '$id'
"), MYSQLI_ASSOC);

$st = $o['status'];
$stClass = ['pending' => 'chip-amber', 'diproses' => 'chip-blue', 'dikirim' => 'chip-orange', 'selesai' => 'chip-green'][$st] ?? 'chip-orange';
$stIcon  = ['pending' => 'fa-clock', 'diproses' => 'fa-box', 'dikirim' => 'fa-truck-fast', 'selesai' => 'fa-circle-check'][$st] ?? 'fa-clock';

$pay = strtolower((string) $o['payment_status']);
if ($st === 'selesai' && strtoupper((string) $o['payment_method']) === 'COD') $pay = 'lunas';
$payOk = in_array($pay, ['lunas', 'paid', 'settlement', 'capture'], true);

$tgl = !empty($o['created_at']) ? date('d/m/Y H:i', strtotime($o['created_at'])) : '-';
$jml = 0; foreach ($items as $it) $jml += (int) $it['quantity'];
?>
<style>
.ai-card{max-width:920px;margin:0 auto;padding:30px;background:#fff;border-radius:20px;box-shadow:var(--shadow-sm)}
.ai-head{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap;padding-bottom:22px;border-bottom:1px solid var(--line)}
.ai-brand{display:flex;align-items:center;gap:12px;font-size:22px;font-weight:800}
.ai-brand img{width:46px;height:46px;border-radius:12px;object-fit:cover}
.ai-title{text-align:right}
.ai-title h2{font-family:'Playfair Display',serif;font-size:30px;font-weight:900;letter-spacing:.04em;color:var(--primary)}
.ai-title p{color:var(--ink-3);font-size:13px}
.ai-two{display:grid;grid-template-columns:repeat(2,1fr);gap:16px;margin:22px 0}
.ai-box{padding:18px;border:1px solid var(--line);border-radius:var(--r)}
.ai-box h3{display:flex;align-items:center;gap:8px;margin-bottom:10px;font-size:14px;font-weight:800}
.ai-box h3 i{color:var(--primary)}
.ai-box p{margin:4px 0;font-size:14px;color:var(--ink-2)}
.ai-box p b{color:var(--ink)}
.ai-item{display:flex;align-items:center;gap:16px;padding:14px 0;border-bottom:1px solid var(--line-2)}
.ai-item img{width:64px;height:64px;border-radius:12px;object-fit:contain;background:#f7f7f7;flex:none}
.ai-item .n{font-weight:600;line-height:1.4}
.ai-item .q{margin-top:3px;font-size:13px;color:var(--ink-3)}
.ai-item .pr{margin-left:auto;font-weight:700;white-space:nowrap}
.ai-total{margin-top:18px;padding:18px 22px;border-radius:var(--r);background:var(--primary-soft);display:flex;justify-content:space-between;align-items:center}
.ai-total b{font-size:28px;font-weight:800;color:var(--primary)}
.ai-btns{max-width:920px;margin:0 auto 16px;display:flex;gap:10px;justify-content:space-between;flex-wrap:wrap}
.ai-foot{margin-top:22px;text-align:center;color:var(--ink-3);font-size:13px}
@media screen and (max-width:640px){
  .ai-card{padding:16px}
  .ai-head{padding-bottom:16px;gap:10px}
  .ai-brand{font-size:18px;gap:10px}
  .ai-brand img{width:40px;height:40px}
  .ai-title{text-align:left;width:100%}
  .ai-title h2{font-size:24px}
  .ai-two{grid-template-columns:1fr;gap:12px;margin:16px 0}
  .ai-box{padding:14px}
  .ai-item{display:grid;grid-template-columns:52px minmax(0,1fr);gap:4px 12px;align-items:center}
  .ai-item img{width:52px;height:52px;grid-row:span 2}
  .ai-item .pr{margin-left:0;grid-column:2}
  .ai-total{flex-direction:column;align-items:flex-start;gap:4px;padding:14px 16px}
  .ai-total b{font-size:24px}
  .ai-btns{flex-direction:column-reverse}
  .ai-btns .btn{width:100%;justify-content:center}
}
<?php if (!$isModal): ?>
@page{size:A4;margin:12mm}
@media print{
  *{-webkit-print-color-adjust:exact;print-color-adjust:exact}
  html,body{background:#fff!important}
  .ad-side,.ad-top,.ad-head,.ai-btns,.no-print,#adOverlay{display:none!important}
  .ad-main{margin:0!important;padding:0!important}
  .ad-content{padding:0!important}
  .ai-card{box-shadow:none;border-radius:0;max-width:100%;padding:0}
  .ai-box,.ai-item,.ai-total{break-inside:avoid;page-break-inside:avoid}
}
<?php endif; ?>
.ai-modal .ai-card{box-shadow:none;padding:6px 2px;max-width:100%}
</style>

<?php if ($isModal): ?>
<div class="ai-modal">
  <div class="modal-head">
    <div><h2>Invoice #<?= (int) $o['id'] ?></h2><p>Pratinjau invoice, siap dicetak</p></div>
    <button type="button" class="modal-x" onclick="closeInv()" aria-label="Tutup">&times;</button>
  </div>
  <div class="modal-body">
<?php else: ?>
<div class="ad-head no-print">
  <div><h1>Invoice #<?= (int) $o['id'] ?></h1><p>Dilihat dari panel admin.</p></div>
</div>

<div class="ai-btns no-print">
  <a href="kelola_pesanan.php" class="btn btn-ghost"><i class="fa-solid fa-arrow-left"></i> Kembali</a>
  <button type="button" class="btn btn-primary" onclick="window.print()"><i class="fa-solid fa-print"></i> Cetak invoice</button>
</div>
<?php endif; ?>

<div class="ai-card">
  <div class="ai-head">
    <div class="ai-brand"><img src="../assets/img/logo.jpg" alt="">SPORT<span style="color:var(--primary)">BERKAH</span></div>
    <div class="ai-title">
      <h2>INVOICE</h2>
      <p>Order #<?= (int) $o['id'] ?></p>
      <p><?= h($tgl) ?></p>
    </div>
  </div>

  <div class="ai-two">
    <div class="ai-box">
      <h3><i class="fa-solid fa-user"></i> Data customer</h3>
      <p><b>Nama:</b> <?= h($o['customer_name']) ?></p>
      <p><b>No HP:</b> <?= h($o['phone']) ?></p>
      <p><b>Alamat:</b><br><?= nl2br(h($o['address'])) ?></p>
    </div>
    <div class="ai-box">
      <h3><i class="fa-solid fa-wallet"></i> Pembayaran</h3>
      <p><b>Metode:</b> <?= h($o['payment_method']) ?></p>
      <p><b>Status bayar:</b> <span class="chip <?= $payOk ? 'chip-green' : 'chip-amber' ?>" style="height:24px;font-size:11px"><?= $payOk ? 'Lunas' : 'Belum dibayar' ?></span></p>
      <p style="margin-top:10px"><span class="chip <?= $stClass ?>"><i class="fa-solid <?= $stIcon ?>"></i> <?= h(strtoupper($st)) ?></span></p>
    </div>
  </div>

  <?php foreach ($items as $it): ?>
  <div class="ai-item">
    <img src="../uploads/<?= h($it['image']) ?>" alt="" onerror="this.onerror=null;this.src='../uploads/no-image.png'">
    <div>
      <div class="n"><?= h($it['name'] ?: 'Produk dihapus') ?></div>
      <div class="q">Jumlah: <?= (int) $it['quantity'] ?> &times; Rp <?= rp($it['price']) ?></div>
    </div>
    <div class="pr">Rp <?= rp($it['price'] * $it['quantity']) ?></div>
  </div>
  <?php endforeach; ?>

  <div class="ai-total"><span>Total pembayaran (<?= $jml ?> barang)</span><b>Rp <?= rp($o['total']) ?></b></div>
  <div class="ai-foot">Terima kasih telah berbelanja di SPORT BERKAH.</div>
</div>
<?php if ($isModal): ?>
    <div class="ai-btns no-print" style="margin:16px 0 0">
      <button type="button" class="btn btn-ghost" onclick="closeInv()"><i class="fa-solid fa-xmark"></i> Tutup</button>
      <button type="button" class="btn btn-primary" onclick="cetakInvoice()"><i class="fa-solid fa-print"></i> Cetak invoice</button>
    </div>
  </div>
</div>
<?php else: include 'components/layout_bottom.php'; endif; ?>
