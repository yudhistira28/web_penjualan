<?php
/**
 * admin/lacak_pesanan.php - pelacakan pengiriman pesanan + bukti pengiriman dari kurir.
 *
 *   ?id=<pesanan>   (pesanan berstatus "dikirim")
 *   posisi : tahap ekspedisi: diserahkan -> menuju kota tujuan -> tiba di kota tujuan -> disortir -> ditugaskan ke kurir -> kurir mengantar -> tampil di riwayat pelanggan + notifikasi
 *   tiba   : unggah foto bukti yang difoto kurir -> pesanan SELESAI, pelanggan diberi notifikasi "paket telah tiba"
 *            dan bisa melihat foto bukti, lalu menilai kurir (form penilaian sudah ada di Detail Pesanan pelanggan).
 */
require_once __DIR__ . '/components/boot.php';

$oid = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$o   = $oid > 0 ? pesanan_ambil($koneksi, $oid) : null;
if (!$o) { header('Location: kelola_pesanan.php'); exit(); }

$self = 'lacak_pesanan.php?id=' . $oid;
$balik = function ($t, $m) use ($self) { flash_set($t, $m); header('Location: ' . $self); exit(); };

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok($_POST['csrf'] ?? '')) { $balik('err', 'Sesi tidak valid, muat ulang halaman.'); }
    $aksi = (string) ($_POST['aksi'] ?? '');
    if ($o['status'] !== 'dikirim') { $balik('err', 'Pelacakan hanya bisa diperbarui saat pesanan berstatus Dikirim.'); }

    if ($aksi === 'posisi') {
        $pilihan = [
            'diserahkan'  => 'Paket diserahkan ke ekspedisi',
            'perjalanan'  => 'Paket dikirim ekspedisi menuju kota tujuan',
            'tiba_kota'   => 'Paket tiba di kota tujuan',
            'disortir'    => 'Paket sedang disortir di gudang ekspedisi',
            'kurir_tugas' => 'Paket diserahkan ke kurir pengantar',
            'menuju'      => 'Kurir sedang mengantar paket ke alamat tujuan',
        ];
        $p = (string) ($_POST['posisi'] ?? '');
        if (!isset($pilihan[$p])) { $balik('err', 'Pilih posisi paket.'); }
        $urutTahap = ['diserahkan' => 0, 'perjalanan' => 1, 'tiba_kota' => 2, 'disortir' => 3, 'kurir_tugas' => 4, 'menuju' => 5];
        $trkNow = mysqli_fetch_all(mysqli_query($koneksi, "SELECT status, note, created_at FROM order_tracking WHERE order_id = $oid ORDER BY id DESC"), MYSQLI_ASSOC);
        [, , , $tgNow] = lacak_tahap($o, $trkNow);
        $ixBaru = $urutTahap[$p];
        if (!($ixBaru > $tgNow || ($ixBaru === 0 && $tgNow === 0))) { $balik('err', 'Tahap itu sudah terlewati. Pilih tahap berikutnya supaya tampilan pelanggan tetap berurutan.'); }
        $lok = mb_substr(trim((string) ($_POST['lokasi'] ?? '')), 0, 120);
        $extra = '';
        if ($p === 'kurir_tugas' || $p === 'menuju') {
            $kn = mb_substr(trim((string) ($_POST['kurir_nama'] ?? '')), 0, 60);
            $kh = preg_replace('/[^0-9+]/', '', (string) ($_POST['kurir_hp'] ?? ''));
            if ($p === 'kurir_tugas' && $kn === '') { $balik('err', 'Isi nama kurir yang ditugaskan mengantar paket.'); }
            if ($kn !== '') { $extra = ' (kurir: ' . $kn . ($kh !== '' ? ', ' . $kh : '') . ')'; }
        }
        catat_tracking($koneksi, $oid, 'dikirim', $pilihan[$p] . $extra . ($lok !== '' ? ' - ' . $lok : ''));
        admin_log($koneksi, 'Posisi paket', "pesanan #$oid: " . $pilihan[$p]);
        $balik('ok', 'Posisi paket diperbarui. Pelanggan melihatnya di riwayat pesanan dan notifikasi.');
    }

    if ($aksi === 'tiba') {
        $dir = dirname(__DIR__) . '/uploads/bukti_kirim';
        if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
        $err = '';
        $file = simpan_upload_gambar('bukti', $dir, 'kirim' . $oid, $err, 4);
        if (!$file) { $balik('err', 'Foto bukti pengiriman wajib: ' . $err); }
        $penerima = mb_substr(trim((string) ($_POST['penerima'] ?? '')), 0, 80);

        $st = mysqli_prepare($koneksi, "UPDATE orders SET delivery_proof = ?, delivered_at = NOW(), delivered_to = NULLIF(?, '') WHERE id = ?");
        mysqli_stmt_bind_param($st, 'ssi', $file, $penerima, $oid);
        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);

        [$ok, $msg] = pesanan_ubah_status($koneksi, $oid, 'selesai');
        if (!$ok) { $balik('err', $msg); }
        // catatan pelacakan terakhir (jadi isi notifikasi pelanggan)
        $note = 'Paket telah tiba' . ($penerima !== '' ? ', diterima oleh ' . $penerima : '') . '. Lihat foto bukti pengiriman di detail pesanan, lalu beri penilaian untuk kurir.';
        $row = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT id FROM order_tracking WHERE order_id = $oid ORDER BY id DESC LIMIT 1"));
        if ($row) {
            $nid = (int) $row['id'];
            $st = mysqli_prepare($koneksi, "UPDATE order_tracking SET note = ? WHERE id = ?");
            mysqli_stmt_bind_param($st, 'si', $note, $nid);
            mysqli_stmt_execute($st);
            mysqli_stmt_close($st);
        }
        admin_log($koneksi, 'Bukti pengiriman', "pesanan #$oid selesai dengan foto bukti");
        $balik('ok', 'Bukti pengiriman tersimpan, pesanan selesai, dan pelanggan diberi notifikasi.');
    }
    $balik('err', 'Tindakan tidak dikenal.');
}

$o     = pesanan_ambil($koneksi, $oid);
$track = mysqli_fetch_all(mysqli_query($koneksi, "SELECT status, note, created_at FROM order_tracking WHERE order_id = $oid ORDER BY id DESC"), MYSQLI_ASSOC);
$rvK   = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT rating, comment FROM courier_reviews WHERE order_id = $oid LIMIT 1"));
[$stL, $stC] = ord_status($o['status']);
[$tahapL, $waktuL, $catatL, $tinggiL] = lacak_tahap($o, $track);
$barisL = lacak_baris($o, $track);

$page_title = 'Lacak Pesanan';
include 'components/layout_top.php';
?>
<style>
.lc-wrap{display:grid;grid-template-columns:1fr 1fr;gap:16px;max-width:980px}
.lc-card{padding:18px 20px;border:1px solid #eceef2;border-radius:10px;background:#fff;margin-bottom:16px}
.lc-card h3{margin:0 0 10px;font-size:15px}
.lc-tl{margin:0;padding:0;list-style:none}
.lc-tl li{position:relative;padding:0 0 14px 22px;font-size:13px}
.lc-tl li::before{content:"";position:absolute;left:0;top:4px;width:10px;height:10px;border-radius:50%;background:#d1d5db}
.lc-tl li:first-child::before{background:#16a34a}
.lc-tl small{display:block;color:#9ca3af}
.lc-prev{padding:18px 20px 12px;border:1px solid #eceef2;border-radius:10px;background:#fff;margin-bottom:16px;grid-column:1/-1}
.lc-prev h3{margin:0 0 4px;font-size:15px}
.lc-prev p{margin:0 0 14px;font-size:12.5px;color:#9ca3af}
.lc-st{display:grid;grid-template-columns:repeat(7,1fr);gap:6px;text-align:center}
.lc-st div{position:relative;font-size:11.5px;color:#9ca3af}
.lc-st div::before{content:"";position:absolute;top:17px;left:-50%;width:100%;height:3px;background:#e5e7eb}
.lc-st div:first-child::before{display:none}
.lc-st div.on::before{background:#21a99a}
.lc-st i{position:relative;z-index:1;display:grid;place-items:center;width:36px;height:36px;margin:0 auto 6px;border-radius:50%;background:#e5e7eb;color:#fff;font-size:14px}
.lc-st .on i{background:#21a99a}.lc-st .now i{box-shadow:0 0 0 4px rgba(33,169,154,.25)}
.lc-st .on b{color:#1f2937}.lc-st b{display:block;font-weight:600;line-height:1.3}.lc-st small{display:block;font-size:10.5px}
@media(max-width:860px){.lc-st{grid-template-columns:1fr;text-align:left}.lc-st div{display:flex;gap:10px;align-items:center;padding-bottom:8px}.lc-st div::before{display:none}.lc-st i{margin:0}}
.lc-f label{display:block;margin:0 0 10px;font-size:12.5px;font-weight:600;color:#374151}
@media(max-width:860px){.lc-wrap{grid-template-columns:1fr}}
</style>

<div class="ad-head">
  <div><h1>Lacak pesanan #<?= $oid ?></h1>
    <p><span class="chip <?= $stC ?>"><?= h($stL) ?></span> &nbsp;<?= h($o['customer_name']) ?> &middot; <?= h($o['phone']) ?>
      <?= !empty($o['courier']) ? ' &middot; ' . h($o['courier']) : '' ?><?= !empty($o['tracking_number']) ? ' &middot; ' . h($o['tracking_number']) : '' ?>
      &nbsp;<a href="kelola_pesanan.php" style="color:var(--primary)">&larr; Kembali</a></p></div>
</div>

<div class="lc-wrap">
  <?php if (in_array($o['status'], ['dikirim', 'selesai'], true)): ?>
  <div class="lc-prev">
    <h3><i class="fa-solid fa-eye"></i> Tampilan di sisi pelanggan</h3>
    <p>Pelanggan melihat tahap yang sama persis di halaman detail pesanannya. Tahap berwarna hijau sudah tercapai.</p>
    <div class="lc-st">
      <?php foreach ($tahapL as $ix => $th): $on = $ix <= $tinggiL; ?>
        <div class="<?= $on ? 'on' : '' ?><?= $ix === $tinggiL ? ' now' : '' ?>"><i class="fa-solid <?= h($th[1]) ?>"></i>
          <span><b><?= h($th[0]) ?></b><?php if (isset($waktuL[$ix])): ?><small><?= h(date('d-m-Y H:i', strtotime($waktuL[$ix]))) ?></small><?php endif; ?></span></div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>
  <div>
    <?php if ($o['status'] === 'dikirim'): ?>
    <form method="POST" class="lc-card lc-f">
      <h3><i class="fa-solid fa-location-dot"></i> Perbarui posisi paket</h3>
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $oid ?>"><input type="hidden" name="aksi" value="posisi">
      <label>Tahap pengiriman
        <select class="select" name="posisi" id="lcPos" required>
          <option value="">Pilih...</option>
          <?php $nox = 0; foreach (['diserahkan' => 'Diserahkan ke ekspedisi', 'perjalanan' => 'Dikirim ekspedisi menuju kota tujuan', 'tiba_kota' => 'Tiba di kota tujuan', 'disortir' => 'Disortir di gudang ekspedisi', 'kurir_tugas' => 'Ditugaskan ke kurir pengantar', 'menuju' => 'Kurir mengantar ke alamat tujuan'] as $kv => $lb): $nox = ($nox ?? 0) + 1; $lewat = !(($nox - 1) > $tinggiL || ($nox === 1 && $tinggiL === 0)); ?>
            <option value="<?= $kv ?>"<?= $lewat ? ' disabled' : '' ?>><?= $nox ?>. <?= h($lb) ?><?= $lewat ? ' (sudah terlewati)' : '' ?></option>
          <?php endforeach; ?>
        </select></label>
      <div id="lcKurir" style="display:none;grid-template-columns:1fr 1fr;gap:10px">
        <label>Nama kurir<input class="input" name="kurir_nama" maxlength="60" placeholder="Nama kurir pengantar"></label>
        <label>No. HP kurir (opsional)<input class="input" name="kurir_hp" maxlength="20" inputmode="tel"></label>
      </div>
      <label>Lokasi / keterangan (opsional)
        <input class="input" name="lokasi" maxlength="120" placeholder="Mis. Hub Yogyakarta"></label>
      <button class="btn btn-primary" type="submit">Simpan posisi</button>
    </form>

    <form method="POST" enctype="multipart/form-data" class="lc-card lc-f" onsubmit="return confirm('Tandai paket sudah diterima pelanggan dan selesaikan pesanan?');">
      <h3><i class="fa-solid fa-camera"></i> Paket tiba - unggah bukti dari kurir</h3>
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $oid ?>"><input type="hidden" name="aksi" value="tiba">
      <label>Foto bukti pengiriman (difoto kurir, wajib, maks. 4 MB)
        <input type="file" name="bukti" accept=".jpg,.jpeg,.png,.webp" required></label>
      <label>Diterima oleh (opsional)
        <input class="input" name="penerima" maxlength="80" placeholder="Nama penerima"></label>
      <button class="btn btn-primary" type="submit"><i class="fa-solid fa-circle-check"></i> Paket telah tiba &amp; selesai</button>
    </form>
    <?php elseif ($o['status'] === 'selesai' && !empty($o['delivery_proof'])): ?>
    <div class="lc-card">
      <h3><i class="fa-solid fa-circle-check" style="color:#16a34a"></i> Bukti pengiriman</h3>
      <p style="margin:0 0 8px;font-size:13px;color:#6b7280"><?= !empty($o['delivered_at']) ? h(date('d-m-Y H:i', strtotime($o['delivered_at']))) : '' ?><?= !empty($o['delivered_to']) ? ' &middot; diterima oleh ' . h($o['delivered_to']) : '' ?></p>
      <a href="../uploads/bukti_kirim/<?= h(rawurlencode($o['delivery_proof'])) ?>" target="_blank"><img src="../uploads/bukti_kirim/<?= h(rawurlencode($o['delivery_proof'])) ?>" alt="Bukti" style="max-width:100%;max-height:300px;border-radius:8px"></a>
      <?php if ($rvK): ?><p style="margin:12px 0 0;font-size:13px"><b>Penilaian kurir dari pelanggan:</b> <?= str_repeat('&#9733;', (int) $rvK['rating']) ?><?= trim((string) $rvK['comment']) !== '' ? '<br>' . nl2br(h($rvK['comment'])) : '' ?></p>
      <?php else: ?><p style="margin:12px 0 0;font-size:13px;color:#6b7280">Pelanggan belum menilai kurir.</p><?php endif; ?>
    </div>
    <?php else: ?>
    <div class="lc-card"><p style="margin:0;font-size:13.5px;color:#6b7280">Pelacakan hanya bisa diperbarui saat pesanan berstatus <b>Dikirim</b>. Status sekarang: <b><?= h($stL) ?></b>.</p></div>
    <?php endif; ?>
  </div>

  <div class="lc-card">
    <h3>Riwayat pelacakan (dilihat pelanggan)</h3>
    <ul class="lc-tl">
      <?php foreach ($barisL as $r): ?>
        <li><b><?= h($r[1]) ?></b><?= $r[2] !== '' ? ' - ' . h($r[2]) : '' ?><small><?= h(date('d-m-Y H:i', strtotime($r[0]))) ?></small></li>
      <?php endforeach; ?>
    </ul>
  </div>
</div>
<script>
(function(){
  var s = document.getElementById('lcPos'), k = document.getElementById('lcKurir');
  if (!s) { return; }
  s.addEventListener('change', function(){ k.style.display = (s.value === 'kurir_tugas' || s.value === 'menuju') ? 'grid' : 'none'; });
})();
</script>
<?php flash_swal(); ?>
<?php include 'components/layout_bottom.php'; ?>
