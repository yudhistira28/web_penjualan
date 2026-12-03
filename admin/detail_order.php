<?php
/**
 * admin/detail_order.php
 * Fragmen HTML (dimuat lewat fetch ke dalam modal): daftar pesanan satu customer
 * lengkap dengan data penerima, barang, rincian bayar, alur status, dan tombol aksi.
 */
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';
require_once '../includes/helpers.php';
require_once '../includes/order_helper.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo '<div class="empty" style="color:var(--red)">Akses ditolak.</div>';
    exit();
}

ensure_schema($koneksi);

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id <= 0) {
    echo '<div class="empty">ID tidak valid.</div>';
    exit();
}

$stmt = mysqli_prepare($koneksi, "SELECT * FROM orders WHERE user_id = ? ORDER BY id DESC");
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$data = mysqli_stmt_get_result($stmt);

if (mysqli_num_rows($data) === 0) {
    echo '<div class="empty" style="padding:30px">Belum ada pesanan untuk customer ini.</div>';
    exit();
}

$chip  = ['pending' => 'chip-amber', 'diproses' => 'chip-blue', 'dikirim' => 'chip-orange', 'selesai' => 'chip-green', 'dibatalkan' => 'chip-red'];
$ikon  = ['pending' => 'fa-clock', 'diproses' => 'fa-box', 'dikirim' => 'fa-truck-fast', 'selesai' => 'fa-circle-check', 'dibatalkan' => 'fa-ban'];
$alur  = ['pending' => 'Pesanan dibuat', 'diproses' => 'Dikemas', 'dikirim' => 'Dikirim', 'selesai' => 'Selesai'];
$urut  = array_keys($alur);
?>
<style>
.do-card{margin-bottom:18px;padding:22px;background:#fff;border:1px solid var(--line-2);border-radius:20px}
.do-top{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;margin-bottom:16px}
.do-top h3{font-size:20px;font-weight:800;margin:0}
.do-top p{margin:3px 0 0;font-size:13px;color:var(--ink-3)}
.do-stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin-bottom:16px}
.do-stat{padding:14px 16px;border-radius:14px;background:var(--cream,#fff7f0)}
.do-stat span{display:block;font-size:12px;color:var(--ink-3);margin-bottom:4px}
.do-stat b{display:block;font-size:18px;font-weight:800;line-height:1.25}
.do-stat .chip{margin-top:6px}
.do-sec{margin-bottom:16px}
.do-sec>h4{display:flex;align-items:center;gap:8px;margin:0 0 10px;font-size:13px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:var(--ink-3)}
.do-sec>h4 i{color:var(--primary)}
.do-rcv{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px 18px;padding:14px 16px;border:1px solid var(--line-2);border-radius:14px;font-size:14px}
.do-rcv small{display:block;font-size:12px;color:var(--ink-3)}
.do-rcv b{font-weight:600;color:var(--ink)}
.do-rcv .full{grid-column:1/-1}
.do-items{border:1px solid var(--line-2);border-radius:14px;overflow:hidden}
.do-it{display:flex;align-items:center;gap:14px;padding:12px 16px;border-bottom:1px solid var(--line-2)}
.do-it img{width:56px;height:56px;border-radius:10px;object-fit:contain;background:#f7f7f7;flex:none}
.do-it .n{font-weight:600;font-size:14px;line-height:1.35;color:var(--ink)}
.do-it .q{margin-top:2px;font-size:12.5px;color:var(--ink-3)}
.do-it .p{margin-left:auto;font-weight:700;font-size:14px;white-space:nowrap}
.do-sum{display:flex;justify-content:space-between;align-items:center;padding:14px 16px;background:var(--cream,#fff7f0);font-size:14px}
.do-sum b{font-size:18px;color:var(--cta,#e2231a)}
.do-flow{display:flex;gap:0;align-items:flex-start;padding:4px 2px}
.do-step{flex:1;text-align:center;position:relative;font-size:12px;color:var(--ink-3)}
.do-step i{display:grid;place-items:center;width:32px;height:32px;margin:0 auto 6px;border-radius:50%;background:#eee9e5;color:#a39a93;font-size:13px;position:relative;z-index:1}
.do-step:not(:last-child)::after{content:"";position:absolute;top:15px;left:50%;width:100%;height:2px;background:#eee9e5}
.do-step.on i{background:var(--green-soft);color:var(--green)}
.do-step.on:not(:last-child)::after{background:var(--green)}
.do-step.on{color:var(--ink);font-weight:600}
.do-step small{display:block;font-size:11px;font-weight:400;color:var(--ink-3)}
.do-acts{display:flex;flex-wrap:wrap;gap:10px;align-items:center;padding-top:14px;border-top:1px dashed var(--line-2)}
@media (max-width:640px){
  .do-card{padding:14px;border-radius:16px}
  .do-top h3{font-size:18px}
  .do-stats{grid-template-columns:1fr 1fr;gap:10px}
  .do-stat:first-child{grid-column:1/-1}
  .do-stat b{font-size:16px}
  .do-rcv{grid-template-columns:1fr}
  .do-it{display:grid;grid-template-columns:48px minmax(0,1fr);gap:2px 12px;align-items:center;padding:12px}
  .do-it img{width:48px;height:48px;grid-row:span 2}
  .do-it .p{margin-left:0;grid-column:2}
  .do-step{font-size:11px}
  .do-step small{font-size:10px}
  .do-acts .btn,.do-acts .chip{flex:1 1 120px;justify-content:center}
  .do-sum{padding:12px}
}
</style>
<?php
while ($o = mysqli_fetch_assoc($data)):
    $st  = $o['status'];
    $oid = (int) $o['id'];
    $items = mysqli_fetch_all(mysqli_query($koneksi, "
        SELECT oi.product_id, oi.quantity, oi.price, oi.variant_name, p.name, p.image FROM order_items oi
        LEFT JOIN products p ON p.id = oi.product_id WHERE oi.order_id = '$oid'
    "), MYSQLI_ASSOC);

    $jml = 0; $sub = 0;
    foreach ($items as $it) { $jml += (int) $it['quantity']; $sub += $it['price'] * $it['quantity']; }

    // status bayar (lunas / menunggu verifikasi / COD / belum dibayar)
    [$payLabel, $payChip, $payKode] = pay_info($o);
    $payOk = ($payKode === 'paid') || ($st === 'selesai' && is_cod($o['payment_method']));
    if ($payOk) { [$payLabel, $payChip] = ['Lunas', 'chip-green']; }
    $batal = ($st === 'dibatalkan');
    $subOrder = (float) $o['subtotal'] > 0 ? (float) $o['subtotal'] : $sub;

    // waktu tiap tahap dari riwayat pelacakan (jika tabel ada)
    $waktu = [];
    try {
        $tr = mysqli_query($koneksi, "SELECT status, MIN(created_at) AS t FROM order_tracking WHERE order_id = '$oid' GROUP BY status");
        if ($tr) while ($r = mysqli_fetch_assoc($tr)) $waktu[$r['status']] = $r['t'];
    } catch (Throwable $e) { /* tabel pelacakan tidak wajib */ }
    // riwayat + penilaian pelanggan (stepper sama dengan halaman customer)
    $trk = mysqli_fetch_all(mysqli_query($koneksi, "SELECT status, note, created_at FROM order_tracking WHERE order_id = $oid ORDER BY id DESC"), MYSQLI_ASSOC);
    $rvAda = []; $rsRv = mysqli_query($koneksi, "SELECT product_id, rating, comment, status FROM product_reviews WHERE user_id = " . (int) $o['user_id']);
    while ($rsRv && ($rr = mysqli_fetch_assoc($rsRv))) { $rvAda[(int) $rr['product_id']] = $rr; }
    $rvKur = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT rating, comment, status FROM courier_reviews WHERE order_id = $oid LIMIT 1"));
    $sdhNilai = false;
    if ($st === 'selesai') {
        $sdhNilai = true; $adaItem = false;
        foreach ($items as $it) { if (!$it['name']) { continue; } $adaItem = true; if (!isset($rvAda[(int) $it['product_id']])) { $sdhNilai = false; } }
        $sdhNilai = $sdhNilai && $adaItem;
    }
    $langkahA = ord_langkah($o, $trk, $sdhNilai);
    $idxNow = array_search($st, $urut);
    if ($idxNow === false) $idxNow = 0;
?>
<div class="do-card">
  <div class="do-top">
    <div><h3>Order #<?= $oid ?></h3><p><?= h(date('d M Y H:i', strtotime($o['created_at']))) ?></p></div>
    <span class="chip <?= $chip[$st] ?? '' ?>"><i class="fa-solid <?= $ikon[$st] ?? 'fa-clock' ?>"></i> <?= h(strtoupper($st)) ?></span>
  </div>

  <div class="do-stats">
    <div class="do-stat"><span>Total belanja</span><b>Rp <?= rp($o['total']) ?></b></div>
    <div class="do-stat"><span>Pembayaran</span><b><?= h($o['payment_method']) ?></b>
      <span class="chip <?= $payChip ?>" style="height:22px;font-size:11px"><?= h($payLabel) ?></span></div>
    <div class="do-stat"><span>Jumlah barang</span><b><?= $jml ?> pcs</b></div>
  </div>

  <div class="do-sec">
    <h4><i class="fa-solid fa-user"></i> Data penerima</h4>
    <div class="do-rcv">
      <div><small>Nama</small><b><?= h($o['customer_name']) ?></b></div>
      <div><small>No HP</small><b><?= h($o['phone']) ?></b></div>
      <div class="full"><small>Alamat pengiriman</small><b><?= nl2br(h($o['address'])) ?></b></div>
      <?php if (!empty($o['shipping_method'])): ?><div><small>Pengiriman</small><b><?= h(ucfirst($o['shipping_method'])) ?></b></div><?php endif; ?>
      <?php if (!empty($o['tracking_number']) || !empty($o['courier'])): ?><div><small>Kurir / resi</small><b><?= h($o['courier'] ?: '-') ?> &bull; <?= h($o['tracking_number'] ?: '-') ?></b></div><?php endif; ?>
      <?php if (!empty($o['note'])): ?><div class="full"><small>Catatan pembeli</small><b><?= nl2br(h($o['note'])) ?></b></div><?php endif; ?>
    </div>
  </div>

  <?php if (!empty($o['payment_proof']) || $payKode === 'verif'): ?>
  <div class="do-sec">
    <h4><i class="fa-solid fa-receipt"></i> Bukti pembayaran</h4>
    <div class="do-rcv" style="align-items:center">
      <?php if (!empty($o['payment_proof'])): ?>
        <div><a href="../uploads/bukti/<?= h($o['payment_proof']) ?>" target="_blank" rel="noopener"><img src="../uploads/bukti/<?= h($o['payment_proof']) ?>" alt="Bukti" style="max-height:140px;border-radius:12px;border:1px solid var(--line)"></a></div>
      <?php endif; ?>
      <div><small>Metode</small><b><?= h($o['payment_method']) ?></b><small style="margin-top:6px">Nominal harus</small><b>Rp <?= rp($o['total']) ?></b>
        <?php if ($payKode === 'verif' && !$batal): ?>
          <div style="display:flex;gap:8px;margin-top:10px;flex-wrap:wrap">
            <button class="btn btn-sm btn-st-s" onclick="ordBayarOk(<?= $oid ?>)"><i class="fa-solid fa-check"></i> Konfirmasi lunas</button>
            <button class="btn btn-sm btn-danger" onclick="ordBayarTolak(<?= $oid ?>)"><i class="fa-solid fa-xmark"></i> Tolak</button>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <div class="do-sec">
    <h4><i class="fa-solid fa-bag-shopping"></i> Barang pesanan</h4>
    <div class="do-items">
      <?php foreach ($items as $it): ?>
      <div class="do-it">
        <img src="<?= h(img_url('../', $it['image'])) ?>" alt="" onerror="this.onerror=null;this.src='../uploads/no-image.png'">
        <div><div class="n"><?= h($it['name'] ?: 'Produk sudah dihapus') ?><?= !empty($it['variant_name']) ? ' <small style="color:var(--ink-3)">(' . h($it['variant_name']) . ')</small>' : '' ?></div><div class="q"><?= (int) $it['quantity'] ?> &times; Rp <?= rp($it['price']) ?></div></div>
        <div class="p">Rp <?= rp($it['price'] * $it['quantity']) ?></div>
      </div>
      <?php endforeach; ?>
      <?php if (!$items): ?><div class="do-it" style="color:var(--ink-3)">Data barang tidak ditemukan.</div><?php endif; ?>
      <?php if ((float) $o['subtotal'] > 0): ?>
        <div class="do-it" style="font-size:13.5px"><span>Subtotal</span><span class="p">Rp <?= rp($subOrder) ?></span></div>
        <div class="do-it" style="font-size:13.5px"><span>Ongkos kirim</span><span class="p"><?= (float) $o['shipping_cost'] > 0 ? 'Rp ' . rp($o['shipping_cost']) : 'Gratis' ?></span></div>
        <?php if ((float) $o['discount'] > 0): ?><div class="do-it" style="font-size:13.5px"><span>Voucher <?= $o['voucher_code'] ? '<span class=\"chip chip-orange\">' . h($o['voucher_code']) . '</span>' : '' ?></span><span class="p" style="color:var(--green)">- Rp <?= rp($o['discount']) ?></span></div><?php endif; ?>
      <?php endif; ?>
      <div class="do-sum"><span>Total pembayaran</span><b>Rp <?= rp($o['total']) ?></b></div>
    </div>
  </div>

  <div class="do-sec">
    <h4><i class="fa-solid fa-route"></i> Status pesanan</h4>
    <?php if ($batal): ?>
      <div class="alert alert-error" style="margin:0"><i class="fa-solid fa-ban"></i><div><b>Pesanan dibatalkan.</b> <?= h($o['cancel_reason']) ?><?= $o['payment_status'] === 'perlu_refund' ? '<br><small>Pembayaran sudah masuk: proses pengembalian dana ke pembeli.</small>' : '' ?></div></div>
    <?php else: ?>
    <div class="do-flow">
      <?php foreach ($langkahA as $l): ?>
        <div class="do-step <?= $l[2] ? 'on' : '' ?>">
          <i class="fa-solid <?= h($l[1]) ?>"></i><?= h($l[0]) ?>
          <?php if ($l[2] && !empty($l[3])): ?><small><?= h(date('d M H:i', strtotime($l[3]))) ?></small><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <?php if ($st === 'selesai'): ?>
  <div class="do-sec">
    <h4><i class="fa-solid fa-star"></i> Penilaian pelanggan <a href="ulasan.php" style="margin-left:auto;font-size:12px;text-transform:none;color:var(--primary)">Kelola ulasan &rarr;</a></h4>
    <div class="do-rcv">
      <?php foreach ($items as $it): if (!$it['name']) { continue; } $rv = $rvAda[(int) $it['product_id']] ?? null; ?>
        <div class="full"><small><?= h($it['name']) ?></small>
          <?php if ($rv): ?><b style="color:#f5a623"><?= str_repeat('&#9733;', (int) $rv['rating']) ?><span style="color:#ddd"><?= str_repeat('&#9733;', 5 - (int) $rv['rating']) ?></span></b>
            <span class="chip <?= ['pending' => 'chip-amber', 'tampil' => 'chip-green', 'ditolak' => 'chip-red'][$rv['status'] ?? 'tampil'] ?? 'chip-green' ?>" style="height:22px;font-size:11px"><?= h(['pending' => 'Menunggu persetujuan', 'tampil' => 'Tampil', 'ditolak' => 'Ditolak'][$rv['status'] ?? 'tampil'] ?? 'Tampil') ?></span>
            <?= trim((string) $rv['comment']) !== '' ? '<br><span style="font-size:13px;font-weight:400">' . nl2br(h($rv['comment'])) . '</span>' : '' ?>
          <?php else: ?><b style="color:var(--ink-3);font-weight:500">Belum dinilai</b><?php endif; ?></div>
      <?php endforeach; ?>
      <div class="full"><small>Kurir<?= !empty($o['courier']) ? ' (' . h($o['courier']) . ')' : '' ?></small>
        <?php if ($rvKur): ?><b style="color:#f5a623"><?= str_repeat('&#9733;', (int) $rvKur['rating']) ?><span style="color:#ddd"><?= str_repeat('&#9733;', 5 - (int) $rvKur['rating']) ?></span></b><?= trim((string) $rvKur['comment']) !== '' ? '<br><span style="font-size:13px;font-weight:400">' . nl2br(h($rvKur['comment'])) . '</span>' : '' ?>
        <?php else: ?><b style="color:var(--ink-3);font-weight:500">Belum dinilai</b><?php endif; ?></div>
    </div>
  </div>
  <?php endif; ?>

  <div class="do-acts">
    <?php
      $bisaProses = $payOk || is_cod($o['payment_method']);
    ?>
    <?php if ($st == 'pending'): ?>
      <?php if (!$payOk && !is_cod($o['payment_method'])): ?>
        <button class="btn btn-sm btn-st-s" onclick="ordBayarOk(<?= $oid ?>)"><i class="fa-solid fa-circle-check"></i> Tandai lunas</button>
      <?php endif; ?>
      <button class="btn btn-sm btn-st-p" <?= $bisaProses ? '' : 'disabled title="Konfirmasi pembayaran dulu"' ?> onclick="updateStatus(<?= $oid ?>,'diproses')"><i class="fa-solid fa-box"></i> Proses</button>
    <?php elseif ($st == 'diproses'): ?>
      <button class="btn btn-sm btn-st-k" onclick="ordKirimBarang(<?= $oid ?>)"><i class="fa-solid fa-truck-fast"></i> Kirim</button>
    <?php elseif ($st == 'dikirim'): ?>
      <a class="btn btn-sm btn-st-k" href="lacak_pesanan.php?id=<?= $oid ?>"><i class="fa-solid fa-location-dot"></i> Lacak &amp; bukti kirim</a>
    <?php elseif ($st == 'selesai'): ?>
      <span class="chip chip-green" style="height:32px">Pesanan telah selesai</span>
      <?php if (!empty($o['delivery_proof'])): ?><a class="btn btn-sm btn-ghost" href="lacak_pesanan.php?id=<?= $oid ?>"><i class="fa-solid fa-image"></i> Bukti pengiriman</a><?php endif; ?>
    <?php endif; ?>
    <?php if (in_array($st, ['pending', 'diproses', 'dikirim'], true)): ?>
      <button class="btn btn-sm btn-danger" onclick="ordBatal(<?= $oid ?>)"><i class="fa-solid fa-ban"></i> Batalkan</button>
    <?php endif; ?>
    <a class="btn btn-sm btn-ghost" href="invoice.php?id=<?= $oid ?>"><i class="fa-solid fa-file-invoice"></i> Invoice</a>
    <?php if (!$batal): ?><a class="btn btn-sm btn-ghost" href="cetak_label.php?id=<?= $oid ?>" target="_blank"><i class="fa-solid fa-tag"></i> Label</a><?php endif; ?>
  </div>
</div>
<?php endwhile; ?>
