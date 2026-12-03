<?php
/**
 * customer/components/order_card.php
 * Kartu satu pesanan (dipakai pesanan.php).
 * Butuh: $koneksi, $user_id, $toko, $row (baris orders)
 */
[$oc_pl, $oc_pc, $oc_pk] = pay_info($row);
$oc_bayar = perlu_bayar($row);
$oc_batal = $row['status'] === 'dibatalkan';
// label & keterangan status gaya marketplace
if ($oc_batal) {
    $oc_info = ['Dibatalkan', $row['cancel_reason'] ?: 'Pesanan dibatalkan.'];
} elseif ($oc_bayar) {
    $oc_info = ['Belum Bayar', !empty($row['pay_deadline']) ? 'Bayar sebelum ' . date('d-m-Y H:i', strtotime($row['pay_deadline'])) : 'Menunggu pembayaran.'];
} elseif ($row['status'] === 'pending' && $oc_pk === 'verif') {
    $oc_info = ['Diverifikasi', 'Bukti pembayaran sedang diperiksa admin.'];
} elseif ($row['status'] === 'pending') {
    $oc_info = ['Menunggu Diproses', 'Pesanan menunggu diproses penjual.'];
} elseif ($row['status'] === 'diproses') {
    $oc_info = ['Dikemas', 'Pesanan sedang dikemas.'];
} elseif ($row['status'] === 'dikirim') {
    $oc_info = ['Dikirim', !empty($row['tracking_number']) ? ($row['courier'] ?: 'Kurir') . ' - Resi ' . $row['tracking_number'] : 'Pesanan sedang dalam pengiriman.'];
} else {
    $oc_info = ['Selesai', 'Pesanan sudah selesai.'];
}
require_once __DIR__ . '/../../includes/retur_helper.php';
ensure_returns_table($koneksi);
$oc_oid  = (int) $row['id'];
$oc_done = $row['status'] === 'selesai';
$oc_items = mysqli_fetch_all(mysqli_query($koneksi, "
    SELECT oi.*, p.name, p.image,
           EXISTS (SELECT 1 FROM product_reviews r WHERE r.product_id = oi.product_id AND r.user_id = " . (int) $user_id . ") AS diulas,
           (SELECT r.rating FROM product_reviews r WHERE r.product_id = oi.product_id AND r.user_id = " . (int) $user_id . " LIMIT 1) AS rv_rating,
           (SELECT r.comment FROM product_reviews r WHERE r.product_id = oi.product_id AND r.user_id = " . (int) $user_id . " LIMIT 1) AS rv_comment,
           (SELECT r.created_at FROM product_reviews r WHERE r.product_id = oi.product_id AND r.user_id = " . (int) $user_id . " LIMIT 1) AS rv_tgl
    FROM order_items oi
    JOIN products p ON oi.product_id = p.id
    WHERE oi.order_id = $oc_oid
"), MYSQLI_ASSOC);
// produk pertama yang belum diulas
retur_sinkron($koneksi);
$oc_retur = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT * FROM order_returns WHERE order_id = " . (int) $row['id']));
if ($oc_retur && $oc_retur['status'] === 'selesai') {
    $oc_info = ['Dikembalikan', 'Pesanan dikembalikan, dana Rp' . rp(retur_nominal($oc_retur, $row['total'])) . ' sudah dikembalikan.'];
} elseif ($oc_retur && retur_aktif($oc_retur['status'])) {
    $oc_info = ['Pengembalian', retur_ringkas($oc_retur, $row['total'])];
}
$oc_nilai = 0;
foreach ($oc_items as $oc_i) {
    if (!$oc_i['diulas']) { $oc_nilai = (int) $oc_i['product_id']; break; }
}
// batas menilai: 90 hari sejak pesanan selesai
$oc_batas = strtotime((string) ($row['received_at'] ?: ($row['delivered_at'] ?: $row['created_at']))) + 90 * 86400;
$oc_bisa_nilai = $oc_done && $oc_nilai && time() <= $oc_batas;
// keterangan status pesanan selesai (gaya Shopee)
if ($oc_done && $oc_info[0] === 'Selesai') {
    $oc_info = [$oc_nilai ? 'Selesai' : 'Telah Dinilai',
        'Pesanan tiba di alamat tujuan. diterima oleh ' . (trim((string) ($row['delivered_to'] ?? '')) !== '' ? $row['delivered_to'] : 'Yang bersangkutan') . '.'];
}
?>
<article class="mk-box mk-ord">
  <div class="hd">
    <span class="mk-badge">Official</span><b><?= h($toko) ?></b>
    <a href="help_center.php" class="mk-btn primary sm"><i class="fa-solid fa-comments"></i> Chat</a>
    <a href="index.php" class="mk-btn sm"><i class="fa-solid fa-store"></i> Kunjungi Toko</a>
    <div class="st">
      <span class="ket"><i class="fa-solid fa-truck"></i> <?= h($oc_info[1]) ?></span>
      <span class="lbl"><?= h($oc_info[0]) ?></span>
    </div>
  </div>

  <?php foreach ($oc_items as $item): ?>
  <div class="it">
    <img class="mk-thumb" src="<?= h(img_url('../', $item['image'])) ?>" alt="" onerror="this.onerror=null;this.src='../uploads/no-image.png'">
    <div class="nm">
      <a class="cover" href="pesanan_detail.php?id=<?= $oc_oid ?>"><?= h($item['name']) ?></a>
      <?php if (!empty($item['variant_name'])): ?><small>Variasi: <?= h($item['variant_name']) ?></small><?php endif; ?>
      <small class="q">x<?= (int) $item['quantity'] ?></small>
      <?php if ($oc_done && count($oc_items) > 1): ?>
        <small class="rv"><a class="mk-link" href="pesanan_detail.php?id=<?= $oc_oid ?>#penilaian"><?= $item['diulas'] ? 'Lihat ulasan' : 'Nilai produk ini' ?></a></small>
      <?php endif; ?>
    </div>
    <div class="pr">Rp<?= rp($item['price']) ?></div>
  </div>
  <?php endforeach; ?>

  <div class="ft">
    <div class="tot">Total Pesanan: <b>Rp<?= rp($row['total']) ?></b></div>
    <form class="act" method="POST" action="pesanan.php">
      <span class="info">
        <?php if ($oc_done && $oc_retur): ?>
          <a class="mk-link" href="retur.php?id=<?= $oc_oid ?>">Pengembalian: <?= h(retur_status_label($oc_retur['status'])[0]) ?></a><?php if (in_array($oc_retur['status'], ['disetujui', 'dikirim'], true)): ?> <small style="color:#b45309">&middot; <?= h(retur_ringkas($oc_retur, $row['total'])) ?></small><?php endif; ?><br>
        <?php elseif ($oc_done && retur_boleh($row)): ?>
          Barang bermasalah? <a class="mk-link" href="retur.php?id=<?= $oc_oid ?>">Ajukan retur</a> sebelum <u><?= h(date('d-m-Y', retur_batas($row))) ?></u><br>
        <?php endif; ?>
        <?php if ($oc_bisa_nilai): ?>Nilai produk sebelum <u><?= h(date('d-m-Y', $oc_batas)) ?></u><br><span class="oc-koin">Nilai sekarang &amp; dapatkan <?= (int) KOIN_ULASAN ?> Koin <?= h($toko) ?>!</span><br><?php endif; ?>
        No. Pesanan #<?= $oc_oid ?> &middot; <?= h(date('d-m-Y H:i', strtotime($row['created_at']))) ?> &middot; <?= h($row['payment_method']) ?>
      </span>
      <?php if ($oc_bayar): ?>
        <a href="pesanan_detail.php?id=<?= $oc_oid ?>#bayar" class="mk-btn primary">Bayar Sekarang</a>
        <a href="help_center.php" class="mk-btn">Hubungi Penjual</a>
      <?php elseif ($oc_done): ?>
        <?php if ($oc_bisa_nilai): ?><button type="button" class="mk-btn primary" onclick="ocNl(<?= $oc_oid ?>)">Nilai</button>
        <?php elseif ($oc_nilai): ?><?php else: ?><button type="button" class="mk-btn" onclick="ocRv(<?= $oc_oid ?>)">Ubah Ulasan</button><?php endif; ?>
        <a href="help_center.php" class="mk-btn">Hubungi Penjual</a>
        <button type="submit" name="beli_lagi" value="<?= $oc_oid ?>" class="mk-btn">Beli Lagi</button>
      <?php elseif ($oc_batal): ?>
        <button type="submit" name="beli_lagi" value="<?= $oc_oid ?>" class="mk-btn primary">Beli Lagi</button>
        <a href="help_center.php" class="mk-btn">Hubungi Penjual</a>
      <?php else: ?>
        <a href="help_center.php" class="mk-btn primary">Hubungi Penjual</a>
      <?php endif; ?>
    </form>
  </div>
</article>

<?php if ($oc_bisa_nilai): $nl = null; foreach ($oc_items as $oc_i) { if ((int) $oc_i['product_id'] === $oc_nilai) { $nl = $oc_i; break; } } if ($nl): ?>
<div class="oc-modal" id="ocnl<?= $oc_oid ?>" onclick="if(event.target===this)ocNlTutup(<?= $oc_oid ?>)">
  <form class="oc-dlg nl-dlg" method="POST" action="ulasan_aksi.php" enctype="multipart/form-data" role="dialog" aria-label="Nilai Produk">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $oc_oid ?>"><input type="hidden" name="jenis" value="produk">
    <input type="hidden" name="product_id" value="<?= $oc_nilai ?>"><input type="hidden" name="kembali" value="pesanan">
    <h3>Nilai Produk</h3>
    <div class="nl-coin"><i class="fa-solid fa-coins"></i><b>Beri penilaian &amp; dapatkan <?= (int) KOIN_ULASAN ?> Koin!</b></div>
    <div class="nl-p">
      <img src="<?= h(img_url('../', $nl['image'])) ?>" alt="" onerror="this.onerror=null;this.src='../uploads/no-image.png'">
      <div><span><?= h($nl['name']) ?></span><?php if (!empty($nl['variant_name'])): ?><small>Variasi: <?= h($nl['variant_name']) ?></small><?php endif; ?></div>
    </div>
    <div class="nl-r"><span>Kualitas Produk</span>
      <div class="starin nl-star" role="radiogroup" aria-label="Kualitas produk">
        <?php for ($b = 5; $b >= 1; $b--): ?>
          <input type="radio" name="rating" id="nl<?= $oc_oid ?>s<?= $b ?>" value="<?= $b ?>" <?= $b === 5 ? 'checked' : '' ?>>
          <label for="nl<?= $oc_oid ?>s<?= $b ?>" title="<?= $b ?> bintang">&#9733;</label>
        <?php endfor; ?>
      </div>
      <b class="nl-lbl">Sangat Baik</b>
    </div>
    <div class="nl-box">
      <textarea name="comment" maxlength="1000" placeholder="Kualitas barang:&#10;Barangnya sesuai deskripsi dan terasa berkualitas.&#10;&#10;Kenyamanan dipakai:&#10;Nyaman dipakai dan sesuai ukuran.&#10;&#10;Kecocokan dengan kebutuhan:&#10;Cocok untuk olahraga sehari-hari."></textarea>
      <label class="nl-foto"><i class="fa-solid fa-camera"></i> Tambah Foto (maks. 3 foto @ 2 MB)
        <input type="file" name="foto_ulasan[]" accept=".jpg,.jpeg,.png,.webp" multiple></label>
    </div>
    <div class="nl-ft"><button type="button" class="nl-later" onclick="ocNlTutup(<?= $oc_oid ?>)">NANTI SAJA</button><button type="submit" class="mk-btn primary">OK</button></div>
  </form>
</div>
<?php endif; endif; ?>
<?php if ($oc_done && !$oc_nilai): ?>
<div class="oc-modal" id="ocrv<?= $oc_oid ?>" onclick="if(event.target===this)ocRvTutup(<?= $oc_oid ?>)">
  <div class="oc-dlg" role="dialog" aria-label="Penilaian Toko">
    <h3>Penilaian Toko</h3>
    <?php foreach ($oc_items as $item): if ($item['rv_rating'] === null) { continue; } ?>
    <div class="oc-rv">
      <div class="oc-p">
        <img src="<?= h(img_url('../', $item['image'])) ?>" alt="" onerror="this.onerror=null;this.src='../uploads/no-image.png'">
        <span><?= h($item['name']) ?></span>
        <a href="pesanan_detail.php?id=<?= $oc_oid ?>#penilaian" class="oc-upd">Update Penilaian</a>
      </div>
      <div class="oc-u">
        <?php $ocFoto = $an_foto ?? ''; if ($ocFoto !== ''): ?><img src="<?= h($ocFoto) ?>" alt=""><?php else: ?><i class="oc-ini"><?= h(strtoupper(mb_substr((string) ($akun['username'] ?? 'U'), 0, 2))) ?></i><?php endif; ?>
        <div>
          <b><?= h($akun['username'] ?? '') ?></b>
          <div class="oc-star"><?php for ($b = 1; $b <= 5; $b++): ?><span class="<?= $b <= (int) $item['rv_rating'] ? 'on' : '' ?>">★</span><?php endfor; ?></div>
          <?php if (trim((string) $item['rv_comment']) !== ''): ?><p><?= nl2br(h($item['rv_comment'])) ?></p><?php endif; ?>
          <small><?= h(date('d-m-Y H:i', strtotime($item['rv_tgl']))) ?></small>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
    <div class="oc-ok"><button type="button" class="mk-btn" onclick="ocRvTutup(<?= $oc_oid ?>)">OK</button></div>
  </div>
</div>
<?php endif; ?>
<?php if (empty($GLOBALS['oc_js'])): $GLOBALS['oc_js'] = 1; ?>
<script>
if(!window.sbToast){window.sbToast=function(t){var d=document.createElement('div');d.className='sb-toast';d.textContent=t;document.body.appendChild(d);setTimeout(function(){d.classList.add('out');},2200);setTimeout(function(){d.remove();},2700);};}
function ocRv(i){var m=document.getElementById('ocrv'+i);if(m){m.classList.add('on');document.body.style.overflow='hidden';}}
function ocNl(i){var m=document.getElementById('ocnl'+i);if(m){m.classList.add('on');document.body.style.overflow='hidden';}}
function ocNlTutup(i){var m=document.getElementById('ocnl'+i);if(m){m.classList.remove('on');document.body.style.overflow='';}}
(function(){var L={1:'Sangat Buruk',2:'Buruk',3:'Cukup',4:'Baik',5:'Sangat Baik'};
document.addEventListener('change',function(e){var t=e.target;
if(t.matches&&t.matches('.nl-star input')){var l=t.closest('.nl-r').querySelector('.nl-lbl');if(l)l.textContent=L[t.value]||'';}
if(t.matches&&t.matches('.nl-foto input')){var f=t.files,ok=true;if(f.length>3){ok=false;sbToast('Maksimal 3 foto.');}
for(var i=0;i<f.length;i++){if(f[i].size>2*1048576){ok=false;sbToast('Ukuran tiap foto maksimal 2 MB.');break;}}
if(!ok){t.value='';}}});})();
function ocRvTutup(i){var m=document.getElementById('ocrv'+i);if(m){m.classList.remove('on');document.body.style.overflow='';}}
document.addEventListener('keydown',function(e){if(e.key==='Escape'){document.querySelectorAll('.oc-modal.on').forEach(function(m){m.classList.remove('on');});document.body.style.overflow='';}});
</script>
<?php endif; ?>