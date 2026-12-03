<?php
$page_title = 'Data Pesanan';
include 'components/layout_top.php';

function tgl_ok($t) { return (is_string($t) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $t)) ? $t : ''; }
$dari = tgl_ok($_GET['dari'] ?? '');
$sampai = tgl_ok($_GET['sampai'] ?? '');
$qAwal = trim($_GET['q'] ?? '');
$w = '1=1';
if ($dari !== '')   $w .= " AND o.created_at >= '$dari 00:00:00'";
if ($sampai !== '') $w .= " AND o.created_at <= '$sampai 23:59:59'";
$orders = mysqli_fetch_all(mysqli_query($koneksi, "
    SELECT o.*, u.name FROM orders o
    LEFT JOIN users u ON u.id = o.user_id
    WHERE $w
    ORDER BY o.id DESC
"), MYSQLI_ASSOC);
$chipStatus = ['pending' => 'chip-amber', 'diproses' => 'chip-blue', 'dikirim' => 'chip-orange', 'selesai' => 'chip-green', 'dibatalkan' => 'chip-red'];
$filterBayar = $_GET['bayar'] ?? '';
?>
<div class="ad-head">
  <div><h1>Data pesanan</h1><p>Monitor semua transaksi customer toko.</p></div>
  <div class="acts">
    <span class="chip chip-orange" style="height:36px;font-size:14px;padding:0 16px"><i class="fa-solid fa-receipt"></i> <?= count($orders) ?> pesanan</span>
    <a class="btn" href="laporan.php?export=1&dari=<?= h($dari ?: '2000-01-01') ?>&sampai=<?= h($sampai ?: date('Y-m-d')) ?>"><i class="fa-solid fa-file-csv"></i> Ekspor CSV</a>
  </div>
</div>

<div class="panel">
  <div class="tb">
    <div class="search"><i class="fa-solid fa-magnifying-glass"></i><input class="input" id="cari" type="search" placeholder="Cari nomor order atau nama customer..."></div>
    <form method="GET" class="rowx" style="gap:8px">
      <input class="input" type="date" name="dari" value="<?= h($dari) ?>" style="height:40px;width:auto" aria-label="Dari">
      <span class="muted">s/d</span>
      <input class="input" type="date" name="sampai" value="<?= h($sampai) ?>" style="height:40px;width:auto" aria-label="Sampai">
      <button class="btn btn-sm" type="submit">Terapkan</button>
      <?php if ($dari || $sampai): ?><a class="btn btn-ghost btn-sm" href="orders.php">Reset</a><?php endif; ?>
    </form>
    <select class="select" id="fStatus" style="width:auto;height:40px;border-radius:999px">
      <option value="">Semua status</option><option value="pending">Pending</option><option value="diproses">Dikemas</option><option value="dikirim">Dikirim</option><option value="selesai">Selesai</option><option value="dibatalkan">Dibatalkan</option>
    </select>
    <select class="select" id="fBayar" style="width:auto;height:40px;border-radius:999px">
      <option value="">Semua pembayaran</option><option value="verif" <?= $filterBayar === 'verif' ? 'selected' : '' ?>>Perlu verifikasi</option><option value="belum">Belum dibayar</option><option value="paid">Lunas</option><option value="cod">COD</option>
    </select>
  </div>
  <div class="tbl-wrap">
    <table class="tbl" id="tbl">
      <thead><tr><th>Order</th><th>Customer</th><th class="t-center">Total</th><th class="t-center">Pembayaran</th><th class="t-center">Status</th><th class="t-center">Aksi</th></tr></thead>
      <tbody>
      <?php foreach ($orders as $o): $nm = $o['name'] ?: $o['customer_name']; [$pl, $pc, $pk] = pay_info($o); if ($o['status'] === 'selesai' && is_cod($o['payment_method'])) { [$pl, $pc, $pk] = ['Lunas', 'chip-green', 'paid']; } ?>
        <tr data-cari="<?= h(strtolower('#' . $o['id'] . ' ' . $nm)) ?>" data-status="<?= h($o['status']) ?>" data-bayar="<?= h($pk) ?>">
          <td><b>Order #<?= (int) $o['id'] ?></b><div class="muted" style="font-size:13px"><?= h(date('d M Y H:i', strtotime($o['created_at']))) ?></div></td>
          <td><div class="pbox"><span class="avatar"><?= h(strtoupper(substr((string) $nm, 0, 1))) ?></span><div><b><?= h($nm) ?></b><small><?= h($o['payment_method']) ?></small></div></div></td>
          <td class="t-center"><span class="price-t" style="color:var(--green)">Rp <?= rp($o['total']) ?></span></td>
          <td class="t-center"><span class="chip <?= $pc ?>"><?= h($pl) ?></span><?php if (!empty($o['payment_proof']) && $pk === 'verif'): ?><div style="font-size:11px;margin-top:4px"><i class="fa-solid fa-paperclip"></i> ada bukti</div><?php endif; ?></td>
          <td class="t-center"><span class="chip <?= $chipStatus[$o['status']] ?? '' ?>"><?= h(ucfirst($o['status'])) ?></span></td>
          <td><div class="row-acts">
            <button type="button" class="btn btn-ghost btn-sm" onclick="openUser(<?= (int) $o['user_id'] ?>)"><i class="fa-solid fa-eye"></i> Detail</button>
            <a class="btn btn-ghost btn-sm" href="invoice.php?id=<?= (int) $o['id'] ?>"><i class="fa-solid fa-file-invoice"></i> Invoice</a>
          </div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$orders): ?><tr><td colspan="6" class="t-center muted" style="padding:40px">Belum ada pesanan</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="modal" id="modal">
  <div class="modal-box wide">
    <div class="modal-head"><div><h2>Detail pesanan customer</h2><p>Ubah status pesanan langsung dari sini</p></div><button type="button" class="modal-x" onclick="closeModal()" aria-label="Tutup">&times;</button></div>
    <div class="modal-body" id="data"></div>
  </div>
</div>

<script>
var modal = document.getElementById('modal'), currentUser = 0;
function openUser(id){
  currentUser = id; modal.classList.add('open');
  var box = document.getElementById('data');
  box.innerHTML = '<div class="empty" style="padding:30px">Memuat...</div>';
  fetch('detail_order.php?id=' + id).then(function(r){ return r.text(); }).then(function(t){ box.innerHTML = t; });
}
function closeModal(){ modal.classList.remove('open'); }
function updateStatus(orderId, status){ ordKirim('update_status.php', {id: orderId, status: status}); }
document.addEventListener('pesanan:berubah', function(){ location.reload(); });
modal.addEventListener('click', function(e){ if (e.target === modal) closeModal(); });
(function(){
  var cari = document.getElementById('cari'), fs = document.getElementById('fStatus'), fb = document.getElementById('fBayar');
  var rows = document.querySelectorAll('#tbl tbody tr[data-cari]');
  function f(){
    var q = cari.value.trim().toLowerCase(), s = fs.value, b = fb.value;
    rows.forEach(function(r){
      var ok = r.dataset.cari.indexOf(q) !== -1 && (!s || r.dataset.status === s) && (!b || r.dataset.bayar === b);
      r.style.display = ok ? '' : 'none';
    });
  }
  cari.value = <?= json_encode($qAwal) ?>; f();
  cari.addEventListener('input', f); fs.addEventListener('change', f); fb.addEventListener('change', f);
})();
</script>
<?php include 'components/layout_bottom.php'; ?>
