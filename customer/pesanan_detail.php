<?php
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';
require_once '../includes/helpers.php';
require_once '../includes/order_helper.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}
ensure_schema($koneksi);
require_once '../includes/produk_ext.php';
ensure_produk_ext($koneksi);   // tabel ulasan + kolom moderasi
require_once '../includes/retur_helper.php';
ensure_returns_table($koneksi);

$uid = (int) $_SESSION['user_id'];
$id  = (int) ($_GET['id'] ?? 0);
$o   = pesanan_ambil($koneksi, $id);
if (!$o || (int) $o['user_id'] !== $uid) {
    http_response_code(404);
    $page_title = 'Pesanan tidak ditemukan';
    include 'components/head.php';
    include 'components/navbar.php';
    echo '<div class="mk"><div class="container"><div class="card empty" style="margin-top:40px"><div class="empty-ico"><i class="fa-solid fa-circle-question"></i></div><h2>Pesanan tidak ditemukan</h2><p>Pesanan ini tidak ada atau bukan milik akunmu.</p><a href="pesanan.php" class="btn btn-primary">Ke pesanan saya</a></div></div></div>';
    include 'components/footer.php';
    echo '</body></html>';
    exit();
}

$akun = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT * FROM users WHERE id = $uid"));
$items = mysqli_fetch_all(mysqli_query($koneksi, "
    SELECT oi.*, p.name, p.image FROM order_items oi
    LEFT JOIN products p ON p.id = oi.product_id WHERE oi.order_id = $id
"), MYSQLI_ASSOC);
$track = mysqli_fetch_all(mysqli_query($koneksi, "SELECT status, note, created_at FROM order_tracking WHERE order_id = $id ORDER BY id DESC"), MYSQLI_ASSOC);

[$stLabel, $stChip, $stIcon] = ord_status($o['status']);
[$payLabel, $payChip, $payKode] = pay_info($o);
$cod      = is_cod($o['payment_method']);
$batal    = $o['status'] === 'dibatalkan';
$bayarOk  = $payKode === 'paid';
$harusBayar = perlu_bayar($o);
$verif    = $payKode === 'verif';
$subtotal = (float) $o['subtotal'] > 0 ? (float) $o['subtotal'] : (float) $o['total'];
$jmlItem  = 0; foreach ($items as $it) { $jmlItem += (int) $it['quantity']; }

// ---- data penilaian (dipakai stepper, baris tindakan, dan popup) ----
$rvProduk = []; $rsRv = mysqli_query($koneksi, "SELECT * FROM product_reviews WHERE user_id = $uid");
while ($rsRv && ($rr = mysqli_fetch_assoc($rsRv))) { $rvProduk[(int) $rr['product_id']] = $rr; }
$rvKurir = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT * FROM courier_reviews WHERE order_id = $id LIMIT 1"));
$belumNilai = []; $pertama = 0;
foreach ($items as $it) {
    if (!$it['name']) { continue; }
    $pid = (int) $it['product_id'];
    if (!$pertama) { $pertama = $pid; }
    if (!isset($rvProduk[$pid])) { $belumNilai[] = $pid; }
}
$selesaiOk   = $o['status'] === 'selesai';
$sudahNilai  = $selesaiOk && !$belumNilai && $pertama;
$batasNilai  = strtotime((string) ($o['received_at'] ?: ($o['delivered_at'] ?: $o['created_at']))) + 90 * 86400;
$bisaNilai   = $selesaiOk && $belumNilai && time() <= $batasNilai;
$targetNilai = $belumNilai[0] ?? $pertama;

// ---- stepper atas (fungsi bersama dengan admin) ----
$stIdx = ['pending' => 0, 'diproses' => 1, 'dikirim' => 2, 'selesai' => 3][$o['status']] ?? 0;
$langkah = ord_langkah($o, $track, $sudahNilai);
$aktif = -1;

$flash = $_SESSION['flash_p'] ?? null;
unset($_SESSION['flash_p']);
$baru = isset($_GET['baru']);
$ulasanFlash = $_SESSION['ulasan_flash'] ?? null;
unset($_SESSION['ulasan_flash']);

$metode = $o['payment_method'];
$bank = trim(explode(' - ', $metode)[1] ?? '');

$toko = setting($koneksi, 'nama_toko');
$page_title = 'Pesanan #' . $id;
include 'components/head.php';
include 'components/navbar.php';
?>
<div class="mk"><div class="container mk-acc">
  <?php $menu = 'pesanan'; include 'components/account_nav.php'; ?>
  <div style="min-width:0" class="od-wrap">

  <div class="mk-box sd-top">
    <a href="pesanan.php" class="mk-link"><i class="fa-solid fa-chevron-left"></i> KEMBALI</a>
    <span>NO. PESANAN <b>#<?= $id ?></b> &nbsp;|&nbsp; <b class="sd-st"><?= $batal ? 'PESANAN DIBATALKAN' : 'PESANAN ' . h(strtoupper($stLabel)) ?></b></span>
  </div>

  <?php if ($flash): ?><div class="alert <?= $flash[0] === 'ok' ? 'alert-success' : 'alert-error' ?>"><i class="fa-solid <?= $flash[0] === 'ok' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i> <?= h($flash[1]) ?></div><?php endif; ?>
  <?php if ($ulasanFlash): ?><div class="alert <?= $ulasanFlash[0] === 'ok' ? 'alert-success' : 'alert-error' ?>"><i class="fa-solid <?= $ulasanFlash[0] === 'ok' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i> <?= h($ulasanFlash[1]) ?></div><?php endif; ?>
  <?php if ($baru && !$batal): ?>
    <div class="od-hero">
      <i class="fa-solid fa-circle-check"></i>
      <div><b>Pesanan berhasil dibuat!</b><span><?= $harusBayar ? 'Selesaikan pembayaran sebelum batas waktu agar pesananmu diproses.' : ($cod ? 'Siapkan uang tunai saat kurir tiba. Kami segera memproses pesananmu.' : 'Terima kasih, pesananmu segera kami proses.') ?></span></div>
    </div>
  <?php endif; ?>

  <?php if ($batal): ?>
    <div class="alert alert-error" style="align-items:center"><i class="fa-solid fa-ban"></i>
      <div><b>Pesanan dibatalkan.</b> <?= $o['cancel_reason'] ? h($o['cancel_reason']) : '' ?>
        <?php if ($o['payment_status'] === 'perlu_refund'): ?><br><small>Pembayaran sudah diterima, admin akan memproses pengembalian dana. Hubungi admin lewat chat bila perlu.</small><?php endif; ?></div>
    </div>
  <?php else: ?>
    <div class="card shx">
      <?php foreach ($langkah as $i => $l): ?>
        <div class="s <?= $l[2] ? 'done' : '' ?>"><span class="c"><i class="fa-solid <?= $l[1] ?>"></i></span>
          <b><?= h($l[0]) ?></b><?php if ($l[4] !== ''): ?><b class="sub"><?= h($l[4]) ?></b><?php endif; ?>
          <?php if (!empty($l[3])): ?><small><?= h(date('d-m-Y H:i', strtotime($l[3]))) ?></small><?php endif; ?></div>
      <?php endforeach; ?>
    </div>
    <style>
    .shx{display:grid;grid-template-columns:repeat(5,1fr);padding:34px 28px 26px;margin-bottom:0;text-align:center}
    .shx .s{position:relative;font-size:14px;color:#9a9a9a}
    .shx .s::before{content:"";position:absolute;top:28px;left:-50%;width:100%;height:4px;background:#e0e0e0;z-index:0}
    .shx .s:first-child::before{display:none}
    .shx .s.done::before{background:#2dc258}
    .shx .c{position:relative;z-index:1;display:grid;place-items:center;width:60px;height:60px;margin:0 auto 14px;border-radius:50%;border:4px solid #e0e0e0;background:#fff;color:#bdbdbd;font-size:24px}
    .shx .s.done .c{border-color:#2dc258;color:#2dc258}
    .shx .s:last-child.done .c{background:#2dc258;color:#fff}
    .shx b{display:block;font-weight:400;color:#9a9a9a;line-height:1.35}
    .shx .s.done b{color:#222}
    .shx small{display:block;margin-top:5px;font-size:12px;color:#b5b5b5}
    @media(max-width:760px){.shx{padding:18px 8px}.shx .c{width:42px;height:42px;font-size:17px;border-width:3px}.shx .s::before{top:20px;height:3px}.shx .s{font-size:11px}}
    </style>

    <?php if (in_array($o['status'], ['dikirim', 'selesai'], true)):
      /* ===== Lacak pengiriman: ekspedisi -> kota tujuan -> sortir -> kurir -> alamat tujuan -> tiba ===== */
      [$tahap, $waktu, $catat, $tinggi] = lacak_tahap($o, $track);   // sama dengan halaman admin
    ?>
    <div class="card od-ship">
      <h3 style="margin:0 0 4px;font-size:15px"><i class="fa-solid fa-route" style="color:var(--primary)"></i> Lacak pengiriman<?= !empty($o['courier']) ? ' &middot; ' . h($o['courier']) : '' ?><?= !empty($o['tracking_number']) ? ' &middot; ' . h($o['tracking_number']) : '' ?></h3>
      <?php if ($o['status'] === 'dikirim' && $tinggi < 1): ?><p style="margin:0 0 8px;font-size:13px;color:#6b7280">Paket sudah diserahkan ke ekspedisi. Posisi berikutnya akan muncul di sini begitu diperbarui toko.</p><?php endif; ?>
      <ol class="shp">
        <?php foreach ($tahap as $ix => $th): $done = $ix <= $tinggi; $now = $ix === $tinggi; ?>
          <li class="<?= $done ? 'done' : '' ?><?= $now ? ' now' : '' ?>">
            <span class="ic"><i class="fa-solid <?= h($th[1]) ?>"></i></span>
            <div><b><?= h($th[0]) ?></b>
              <?php if (isset($waktu[$ix])): ?><small><?= h(date('d-m-Y H:i', strtotime($waktu[$ix]))) ?></small><?php endif; ?>
              <?php if ($now && !empty($catat[$ix]) && in_array($ix, [4, 5], true)): ?><small style="color:#374151"><?= h($catat[$ix]) ?></small><?php endif; ?>
            </div>
          </li>
        <?php endforeach; ?>
      </ol>
    </div>
    <style>
    .od-ship{padding:18px 22px;margin-top:12px}
    .od-ship .shp{list-style:none;margin:12px 0 0;padding:0;display:grid;grid-template-columns:repeat(7,1fr);gap:6px;text-align:center}
    .od-ship .shp li{position:relative;font-size:12px;color:#9ca3af}
    .od-ship .shp li::before{content:"";position:absolute;top:19px;left:-50%;width:100%;height:3px;background:#e5e7eb;z-index:0}
    .od-ship .shp li:first-child::before{display:none}
    .od-ship .shp li.done::before{background:#21a99a}
    .od-ship .ic{position:relative;z-index:1;display:grid;place-items:center;width:40px;height:40px;margin:0 auto 6px;border-radius:50%;background:#e5e7eb;color:#fff;font-size:16px}
    .od-ship li.done .ic{background:#21a99a}
    .od-ship li.now .ic{box-shadow:0 0 0 4px rgba(33,169,154,.25)}
    .od-ship li.done b{color:#1f2937}
    .od-ship b{display:block;font-weight:600;line-height:1.3}
    .od-ship small{display:block;margin-top:2px;font-size:11px;color:#9ca3af}
    @media(max-width:760px){
      .od-ship .shp{grid-template-columns:1fr;text-align:left;gap:0}
      .od-ship .shp li{display:flex;gap:12px;align-items:flex-start;padding-bottom:14px}
      .od-ship .shp li::before{top:-14px;left:19px;width:3px;height:100%}
      .od-ship .ic{margin:0;flex:none}
    }
    </style>
    <?php endif; ?>
  <?php endif; ?>

  <style>
    .sd-top{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;padding:16px 22px;margin-bottom:12px}
    .sd-st{color:var(--cta,#ee4d2d)}
    .sd-rows{margin-bottom:12px;background:#fffdf8;border-radius:3px;box-shadow:0 1px 2px rgba(0,0,0,.07)}
    .sd-row{display:flex;justify-content:space-between;align-items:center;gap:14px;padding:16px 22px;border-top:1px dotted #e6dfd2;font-size:13px;color:#666}
    .sd-row:first-child{border-top:0}
    .sd-row form{margin:0}
    .sd-row .btn,.sd-row .mk-btn{min-width:190px;justify-content:center;text-align:center}
    .sd-addr{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.9fr);gap:0;padding:0;margin-bottom:12px;overflow:hidden}
    .sd-addr>div{padding:22px 26px}
    .sd-addr h2{font-size:20px;font-weight:400;margin:0 0 18px}
    .sd-addr .who{display:block;margin:0 0 8px;font-size:14px}
    .sd-addr .sm{display:block;margin:0 0 6px;font-size:12.5px;color:#777;line-height:1.7}
    .sd-trk{border-left:1px solid #eee}
    .sd-trk .head{display:flex;justify-content:flex-end;gap:14px;font-size:12px;color:#888;margin-bottom:14px;flex-wrap:wrap}
    .sd-trk .head b{color:#555;font-weight:500}
    .sd-tl{list-style:none;margin:0;padding:0}
    .sd-tl li{display:flex;gap:14px;position:relative;padding:0 0 18px 30px;font-size:13px;color:#777}
    .sd-tl li::before{content:"";position:absolute;left:7px;top:14px;bottom:-4px;width:1px;background:#e5e5e5}
    .sd-tl li:last-child::before{display:none}
    .sd-tl li .dot{position:absolute;left:2px;top:4px;width:11px;height:11px;border-radius:50%;background:#ccc}
    .sd-tl li.now{color:#26aa99}
    .sd-tl li.now .dot{left:-6px;top:-2px;width:28px;height:28px;display:grid;place-items:center;background:#26aa99;color:#fff;font-size:13px}
    .sd-tl li.now{padding-left:46px}
    .sd-tl li .tm{flex:none;width:118px;color:#777}
    .sd-tl li.now .tm{color:#555}
    .sd-tl li b{display:block;font-weight:600;color:inherit}
    .sd-addr{border-top:0;position:relative}
    .sd-addr::before{content:"";display:block;height:4px;grid-column:1/-1;background:repeating-linear-gradient(45deg,#6fa8dc 0 18px,transparent 18px 26px,#f08a8a 26px 44px,transparent 44px 52px)}
    .sd-trk .head{flex-direction:column;align-items:flex-end;gap:2px}
    .sd-proof{display:inline-block;margin-top:2px;color:#05a;font-weight:500;font-size:13px;text-decoration:none}
    .sd-proof:hover{text-decoration:underline}
    .sd-star{display:inline-block;padding:2px 6px;background:#ee4d2d;color:#fff;font-size:11px;font-weight:700;border-radius:2px;line-height:1.4}
    .sd-more{border:0;background:none;color:#05a;font-size:13px;font-weight:600;cursor:pointer;padding:4px 0 0 30px}
    .sd-shop{padding:0;margin-bottom:12px;overflow:hidden}
    .sd-shop .hd{display:flex;align-items:center;gap:8px;padding:18px 22px;border-bottom:1px solid #eee}
    .sd-it{display:flex;gap:16px;align-items:center;padding:16px 22px}
    .sd-it img{width:82px;height:82px;object-fit:cover;border:1px solid #eee;border-radius:3px;background:#fafafa;flex:none}
    .sd-it .n{font-size:16px;line-height:1.4}
    .sd-it .q{color:#888;font-size:13px;margin-top:3px}
    .sd-it .pr{margin-left:auto;white-space:nowrap;color:var(--cta,#ee4d2d)}
    .sd-sum{display:grid;grid-template-columns:1fr 280px;border-top:1px solid #eee;background:#fcfcfc;font-size:13px}
    .sd-sum>div{padding:14px 22px;border-top:1px dotted #e8e8e8}
    .sd-sum>div:nth-child(-n+2){border-top:0}
    .sd-sum .l{text-align:right;color:#777;border-right:1px solid #eee}
    .sd-sum .r{text-align:right;color:#222;font-size:14px}
    .sd-sum .tot{font-size:26px;color:var(--cta,#ee4d2d)}
    @media(max-width:760px){.sd-addr{grid-template-columns:1fr}.sd-trk{border-left:0;border-top:1px solid #eee}.sd-sum{grid-template-columns:1fr 150px}.sd-row{flex-wrap:wrap}.sd-row .btn,.sd-row .mk-btn{min-width:0;width:100%}}
  </style>

      <?php if ($harusBayar || $verif): ?>
      <!-- ===== PEMBAYARAN ===== -->
      <section class="card od-card pay-box" id="bayar">
        <h2><i class="fa-solid fa-wallet"></i> <?= $verif ? 'Menunggu verifikasi pembayaran' : 'Selesaikan pembayaran' ?></h2>

        <?php if ($harusBayar && $o['pay_deadline']): ?>
          <div class="countdown" id="cd" data-deadline="<?= h(date('c', strtotime($o['pay_deadline']))) ?>">
            <span>Bayar sebelum</span> <b id="cdTime">--:--:--</b> <small>(<?= h(date('d M Y, H:i', strtotime($o['pay_deadline']))) ?>)</small>
          </div>
        <?php endif; ?>

        <div class="pay-total">Total yang harus dibayar <b>Rp <?= rp($o['total']) ?></b>
          <button type="button" class="copy" data-copy="<?= (int) $o['total'] ?>"><i class="fa-regular fa-copy"></i> Salin nominal</button></div>

        <?php if (stripos($metode, 'QRIS') === 0): ?>
          <div class="pay-how">
            <img src="uploads/qris.jpg" alt="QRIS" class="qr" onerror="this.style.display='none'">
            <ol>
              <li>Buka aplikasi e-wallet atau m-banking, pilih <b>Scan QRIS</b>.</li>
              <li>Scan kode di samping dan masukkan nominal <b>Rp <?= rp($o['total']) ?></b>.</li>
              <li>Simpan bukti pembayaran, lalu unggah di bawah.</li>
            </ol>
          </div>
        <?php elseif (stripos($metode, 'Transfer') === 0): ?>
          <div class="pay-how">
            <ol>
              <li>Transfer ke rekening <b><?= $bank !== '' ? h($bank) : 'bank' ?></b> berikut:
                <div class="rek"><b><?= h(setting($koneksi, 'bank_rekening')) ?></b>
                  <button type="button" class="copy" data-copy="<?= h(setting($koneksi, 'bank_rekening')) ?>"><i class="fa-regular fa-copy"></i> Salin</button></div></li>
              <li>Pastikan nominal tepat <b>Rp <?= rp($o['total']) ?></b>.</li>
              <li>Simpan bukti transfer, lalu unggah di bawah.</li>
            </ol>
          </div>
        <?php else: ?>
          <div class="pay-how">
            <ol>
              <li>Kirim pembayaran lewat <b><?= $bank !== '' ? h($bank) : 'e-wallet' ?></b> ke nomor toko:
                <div class="rek"><b><?= h(setting($koneksi, 'telepon')) ?></b>
                  <button type="button" class="copy" data-copy="<?= h(preg_replace('/\D+/', '', setting($koneksi, 'telepon'))) ?>"><i class="fa-regular fa-copy"></i> Salin</button></div></li>
              <li>Nominal tepat <b>Rp <?= rp($o['total']) ?></b>, catatan: <b>Pesanan #<?= $id ?></b>.</li>
              <li>Simpan bukti pembayaran, lalu unggah di bawah.</li>
            </ol>
          </div>
        <?php endif; ?>

        <form method="POST" action="pesanan_aksi.php" enctype="multipart/form-data" class="upl">
          <?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= $id ?>">
          <input type="hidden" name="aksi" value="bukti">
          <?php if (!empty($o['payment_proof'])): ?>
            <div class="proof"><img src="../uploads/bukti/<?= h($o['payment_proof']) ?>" alt="Bukti pembayaran" onerror="this.style.display='none'">
              <span><b>Bukti terkirim</b><small>Admin sedang memeriksa. Kamu bisa mengunggah ulang bila salah.</small></span></div>
          <?php endif; ?>
          <label class="field" style="margin:0"><span><?= $verif ? 'Ganti bukti pembayaran' : 'Unggah bukti pembayaran' ?></span>
            <input class="input" type="file" name="bukti" accept="image/*" required></label>
          <button type="submit" class="btn btn-primary"><i class="fa-solid fa-cloud-arrow-up"></i> <?= $verif ? 'Unggah ulang' : 'Kirim bukti pembayaran' ?></button>
        </form>
      </section>

      <?php endif; ?>

  <!-- ===== TINDAKAN (gaya marketplace) ===== -->
  <div class="sd-rows">
    <?php if ($o['status'] === 'dikirim'): ?>
      <div class="sd-row"><span>Pastikan barang sudah kamu terima dengan baik sebelum menekan tombol ini.</span>
        <form method="POST" action="pesanan_aksi.php" onsubmit="return confirm('Pastikan barang sudah kamu terima dengan baik. Lanjutkan?')">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aksi" value="terima">
          <button class="btn btn-primary"><i class="fa-solid fa-circle-check"></i> Pesanan Diterima</button></form></div>
    <?php endif; ?>
    <?php if ($o['status'] === 'selesai'):
      retur_sinkron($koneksi);
      $returAda = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT * FROM order_returns WHERE order_id = $id LIMIT 1"));
      ?>
      <div class="sd-row"><span><?php if ($bisaNilai): ?>Nilai pesanan sebelum <u><?= h(date('d-m-Y', $batasNilai)) ?></u> dan dapatkan <?= (int) KOIN_ULASAN ?> Koin <?= h($toko) ?>!<?php elseif ($sudahNilai): ?>Terima kasih sudah menilai. Kamu masih bisa mengubah ulasanmu.<?php else: ?>Batas waktu penilaian pesanan ini sudah lewat.<?php endif; ?></span>
        <?php if ($bisaNilai || $sudahNilai): ?><button type="button" class="btn btn-primary" onclick="nlOpen('p<?= (int) $targetNilai ?>')"><?= $bisaNilai ? 'Nilai' : 'Ubah Ulasan' ?></button><?php endif; ?></div>
      <div class="sd-row"><span><?= $rvKurir ? 'Penilaian kurir sudah terkirim.' : 'Bagaimana pengiriman kurirnya?' ?></span>
        <button type="button" class="btn" onclick="nlOpen('kurir')"><?= $rvKurir ? 'Ubah Nilai Kurir' : 'Nilai Kurir' ?></button></div>
    <?php endif; ?>
    <div class="sd-row"><span>Ada pertanyaan tentang pesanan ini?</span><a href="help_center.php" class="btn">Hubungi Penjual</a></div>
    <form method="POST" action="pesanan_aksi.php" class="sd-row">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aksi" value="beli_lagi">
      <span>Mau pesan barang yang sama lagi?</span><button class="btn">Beli Lagi</button></form>
    <?php if ($o['status'] === 'selesai' && ($returAda || retur_boleh($o))): ?>
      <div class="sd-row"><span><?= $returAda ? 'Status pengembalian: ' . h(retur_status_label($returAda['status'])[0]) . ' - ' . h(retur_ringkas($returAda, $o['total'])) : 'Barang bermasalah? Ajukan pengembalian paling lambat ' . h(date('d M Y', retur_batas($o))) . '.' ?></span>
        <a href="retur.php?id=<?= $id ?>" class="btn"><?= $returAda ? 'Lihat Pengembalian' : 'Ajukan Pengembalian' ?></a></div>
    <?php endif; ?>
    <div class="sd-row"><span>Nota Pesanan / Faktur</span><a href="invoice.php?id=<?= $id ?>" class="btn">Lihat</a></div>
    <?php if ($o['status'] === 'pending' && !in_array($o['payment_status'], ['lunas', 'paid', 'menunggu_verifikasi'], true)): ?>
      <div class="sd-row" style="display:block">
          <details class="cancel-box">
            <summary><i class="fa-solid fa-ban"></i> Batalkan pesanan</summary>
            <form method="POST" action="pesanan_aksi.php" onsubmit="return confirm('Batalkan pesanan ini? Stok barang akan dikembalikan.')">
              <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aksi" value="batal">
              <label class="field"><span>Alasan pembatalan</span>
                <select class="select" name="alasan">
                  <option>Ingin mengubah pesanan / alamat</option>
                  <option>Salah memilih produk atau varian</option>
                  <option>Menemukan harga lebih murah</option>
                  <option>Tidak jadi membeli</option>
                  <option>Lainnya</option>
                </select></label>
              <button class="btn btn-danger btn-block">Ya, batalkan pesanan</button>
            </form>
          </details>
      </div>
    <?php endif; ?>
  </div>

  <!-- ===== ALAMAT PENGIRIMAN + PELACAKAN ===== -->
  <section class="card sd-addr">
    <div>
      <h2>Alamat Pengiriman</h2>
      <b class="who"><?= h($o['customer_name']) ?></b>
      <span class="sm"><?= h($o['phone']) ?></span>
      <span class="sm"><?= nl2br(h($o['address'])) ?></span>
      <?php if (!empty($o['note'])): ?><span class="sm"><b>Catatan:</b> <?= nl2br(h($o['note'])) ?></span><?php endif; ?>
    </div>
    <div class="sd-trk">
      <div class="head">
        <?php if (!empty($o['courier'])): ?><b><?= h($o['courier']) ?></b><?php endif; ?>
        <?php if (!empty($o['tracking_number'])): ?><b id="resiNo"><?= h($o['tracking_number']) ?></b>
          <button type="button" class="copy" data-copy="<?= h($o['tracking_number']) ?>" style="border:0;background:none;color:#05a;cursor:pointer"><i class="fa-regular fa-copy"></i> Salin resi</button><?php endif; ?>
      </div>
      <?php if ($o['status'] === 'dikirim' && isset($tinggi)):
        $judulTahap = [
          0 => 'Paket sudah diserahkan ke ekspedisi.',
          1 => 'Paket sedang dalam perjalanan ke kota tujuan.',
          2 => 'Paket sudah tiba di kota tujuan.',
          3 => 'Paket sedang disortir di gudang ekspedisi.',
          4 => 'Paket sudah diserahkan ke kurir pengantar.',
          5 => 'Kurir sedang mengantar paket ke alamatmu.',
          6 => 'Paket telah tiba.',
        ];
        $nt = (string) ($catat[$tinggi] ?? ($track[0]['note'] ?? '')); ?>
        <div style="margin:0 0 12px;padding:10px 12px;border-radius:6px;background:#eaf2ff;color:#1d4ed8;font-size:13px"><i class="fa-solid fa-truck-fast"></i>
          <b><?= h($judulTahap[min(6, max(0, $tinggi))]) ?></b>
          <span style="display:block;color:#374151;margin-top:2px"><?= h($nt) ?></span></div>
      <?php endif; ?>
      <?php $tlRows = lacak_baris($o, $track); ?>
      <ul class="sd-tl" id="sdTl">
        <?php foreach ($tlRows as $i => $r): ?>
          <li class="<?= $i === 0 ? 'now' : '' ?><?= $i >= 5 ? ' extra' : '' ?>"<?= $i >= 5 ? ' style="display:none"' : '' ?>>
            <span class="dot"><?= $i === 0 ? '<i class="fa-solid fa-check"></i>' : '' ?></span>
            <span class="tm"><?= h(date('d-m-Y H:i', strtotime($r[0]))) ?></span>
            <div><?= $i === 0 ? '<b>' . h($r[1]) . '</b>' : h($r[1]) ?><?= $r[2] !== '' ? '<span style="display:block;font-weight:400">' . h($r[2]) . '</span>' : '' ?><?php if ($i === 0 && !empty($o['delivery_proof'])): ?><a class="sd-proof" href="../uploads/bukti_kirim/<?= h(rawurlencode($o['delivery_proof'])) ?>" target="_blank" rel="noopener">Lihat Bukti Pengiriman</a><?php endif; ?></div>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php if (count($tlRows) > 5): ?><button type="button" class="sd-more" id="sdMore">Lihat Lainnya</button><?php endif; ?>
    </div>
  </section>

  <!-- ===== PRODUK + RINCIAN ===== -->
  <section class="card sd-shop">
    <div class="hd"><span class="sd-star">Star+</span><b><?= h($toko) ?></b>
      <a href="help_center.php" class="mk-btn primary sm"><i class="fa-solid fa-comments"></i> Chat</a>
      <a href="index.php" class="mk-btn sm"><i class="fa-solid fa-store"></i> Kunjungi Toko</a><i class="fa-regular fa-circle-question" style="margin-left:auto;color:#999" title="Produk dikirim dan dijual oleh <?= h($toko) ?>"></i></div>
    <?php foreach ($items as $it): ?>
      <div class="sd-it">
        <a href="detail.php?id=<?= (int) $it['product_id'] ?>"><img src="<?= h(img_url('../', $it['image'])) ?>" alt="" onerror="this.onerror=null;this.src='../uploads/no-image.png'"></a>
        <div><div class="n"><?= h($it['name'] ?: 'Produk sudah dihapus') ?></div>
          <?php if (!empty($it['variant_name'])): ?><div class="q">Variasi: <?= h($it['variant_name']) ?></div><?php endif; ?>
          <div class="q">x<?= (int) $it['quantity'] ?></div></div>
        <div class="pr">Rp<?= rp($it['price']) ?></div>
      </div>
    <?php endforeach; ?>
    <div class="sd-sum">
      <div class="l">Subtotal Produk</div><div class="r">Rp<?= rp($subtotal) ?></div>
      <div class="l">Subtotal Pengiriman<?= $o['shipping_method'] ? ' (' . h(ucfirst($o['shipping_method'])) . ')' : '' ?></div><div class="r"><?= (float) $o['shipping_cost'] > 0 ? 'Rp' . rp($o['shipping_cost']) : 'Gratis' ?></div>
      <?php if ((float) $o['discount'] > 0): ?><div class="l">Voucher Digunakan<?= $o['voucher_code'] ? ' (' . h($o['voucher_code']) . ')' : '' ?></div><div class="r">-Rp<?= rp($o['discount']) ?></div><?php endif; ?>
      <div class="l">Total Pesanan</div><div class="r tot">Rp<?= rp($o['total']) ?></div>
      <div class="l">Metode Pembayaran</div><div class="r"><?= h($metode) ?></div>
      <div class="l">Status Pembayaran</div><div class="r"><span class="chip <?= $payChip ?>"><?= h($payLabel) ?></span></div>
    </div>
  </section>

      <?php if ($selesaiOk):
        $statLabel = ['pending' => 'Menunggu persetujuan admin', 'tampil' => 'Sudah tampil di halaman produk', 'ditolak' => 'Tidak disetujui admin - ubah lalu kirim ulang'];
        $lblBintang = [1 => 'Sangat Buruk', 2 => 'Buruk', 3 => 'Cukup', 4 => 'Baik', 5 => 'Sangat Baik'];
        foreach ($items as $it): if (!$it['name']) { continue; } $pid = (int) $it['product_id']; $rv = $rvProduk[$pid] ?? null; $nilaiAwal = $rv ? (int) $rv['rating'] : 5; ?>
      <!-- ===== POPUP NILAI PRODUK ===== -->
      <div class="oc-modal" id="nlm-p<?= $pid ?>" onclick="if(event.target===this)nlClose('p<?= $pid ?>')">
        <form class="oc-dlg nl-dlg" method="POST" action="ulasan_aksi.php" enctype="multipart/form-data" role="dialog" aria-label="Nilai Produk">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="jenis" value="produk"><input type="hidden" name="product_id" value="<?= $pid ?>">
          <h3>Nilai Produk</h3>
          <?php if (!$rv): ?><div class="nl-coin"><i class="fa-solid fa-coins"></i><b>Beri penilaian &amp; dapatkan <?= (int) KOIN_ULASAN ?> Koin!</b></div>
          <?php else: ?><div class="nl-coin" style="background:#f4faf6;border-color:#9fd5b0"><i class="fa-solid fa-circle-check" style="color:#2dc258"></i><b><?= h($statLabel[$rv['status']] ?? 'Ulasan terkirim') ?></b></div><?php endif; ?>
          <div class="nl-p">
            <img src="<?= h(img_url('../', $it['image'])) ?>" alt="" onerror="this.onerror=null;this.src='../uploads/no-image.png'">
            <div><span><?= h($it['name']) ?></span><?php if (!empty($it['variant_name'])): ?><small>Variasi: <?= h($it['variant_name']) ?></small><?php endif; ?></div>
          </div>
          <div class="nl-r"><span>Kualitas Produk</span>
            <div class="starin nl-star" role="radiogroup" aria-label="Kualitas produk">
              <?php for ($b = 5; $b >= 1; $b--): ?>
                <input type="radio" name="rating" id="np<?= $pid ?>s<?= $b ?>" value="<?= $b ?>" <?= $b === $nilaiAwal ? 'checked' : '' ?>>
                <label for="np<?= $pid ?>s<?= $b ?>" title="<?= $b ?> bintang">&#9733;</label>
              <?php endfor; ?>
            </div>
            <b class="nl-lbl"><?= h($lblBintang[$nilaiAwal]) ?></b>
          </div>
          <div class="nl-box">
            <textarea name="comment" maxlength="1000" placeholder="Kualitas barang:&#10;Barangnya sesuai deskripsi dan terasa berkualitas.&#10;&#10;Kenyamanan dipakai:&#10;Nyaman dipakai dan sesuai ukuran.&#10;&#10;Kecocokan dengan kebutuhan:&#10;Cocok untuk olahraga sehari-hari."><?= h($rv['comment'] ?? '') ?></textarea>
            <label class="nl-foto"><i class="fa-solid fa-camera"></i> Tambah Foto (maks. 3 foto @ 2 MB)
              <input type="file" name="foto_ulasan[]" accept=".jpg,.jpeg,.png,.webp" multiple></label>
          </div>
          <div class="nl-ft"><button type="button" class="nl-later" onclick="nlClose('p<?= $pid ?>')">NANTI SAJA</button><button type="submit" class="mk-btn primary">OK</button></div>
        </form>
      </div>
      <?php endforeach; $kNilai = $rvKurir ? (int) $rvKurir['rating'] : 5; ?>
      <!-- ===== POPUP NILAI KURIR ===== -->
      <div class="oc-modal" id="nlm-kurir" onclick="if(event.target===this)nlClose('kurir')">
        <form class="oc-dlg nl-dlg" method="POST" action="ulasan_aksi.php" role="dialog" aria-label="Nilai Kurir">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="jenis" value="kurir">
          <h3>Nilai Kurir</h3>
          <div class="nl-p"><i class="fa-solid fa-truck-fast" style="font-size:30px;color:var(--primary);width:58px;text-align:center"></i>
            <div><span>Kurir pengantar<?= !empty($o['courier']) ? ': ' . h($o['courier']) : '' ?></span><?php if (!empty($o['tracking_number'])): ?><small>Resi <?= h($o['tracking_number']) ?></small><?php endif; ?></div></div>
          <div class="nl-r"><span>Pelayanan Kurir</span>
            <div class="starin nl-star" role="radiogroup" aria-label="Pelayanan kurir">
              <?php for ($b = 5; $b >= 1; $b--): ?>
                <input type="radio" name="rating" id="nk<?= $b ?>" value="<?= $b ?>" <?= $b === $kNilai ? 'checked' : '' ?>>
                <label for="nk<?= $b ?>" title="<?= $b ?> bintang">&#9733;</label>
              <?php endfor; ?>
            </div>
            <b class="nl-lbl"><?= h($lblBintang[$kNilai]) ?></b>
          </div>
          <div class="nl-box">
            <textarea name="comment" maxlength="1000" placeholder="Bagaimana pengiriman kurirnya?&#10;(ketepatan waktu, kondisi paket, keramahan)"><?= h($rvKurir['comment'] ?? '') ?></textarea>
          </div>
          <div class="nl-ft"><button type="button" class="nl-later" onclick="nlClose('kurir')">NANTI SAJA</button><button type="submit" class="mk-btn primary">OK</button></div>
        </form>
      </div>
      <?php endif; ?>
  </div>
</div>
</div></div>

<?php include 'components/footer.php'; ?>

<script>
// popup penilaian (gaya Shopee)
function sbToast(t){var d=document.createElement('div');d.className='sb-toast';d.textContent=t;document.body.appendChild(d);setTimeout(function(){d.classList.add('out');},2200);setTimeout(function(){d.remove();},2700);}
function nlOpen(k){var m=document.getElementById('nlm-'+k);if(m){m.classList.add('on');document.body.style.overflow='hidden';}}
function nlClose(k){var m=document.getElementById('nlm-'+k);if(m){m.classList.remove('on');document.body.style.overflow='';}}
document.addEventListener('keydown',function(e){if(e.key==='Escape'){document.querySelectorAll('.oc-modal.on').forEach(function(m){m.classList.remove('on');});document.body.style.overflow='';}});
(function(){var L={1:'Sangat Buruk',2:'Buruk',3:'Cukup',4:'Baik',5:'Sangat Baik'};
document.addEventListener('change',function(e){var t=e.target;if(!t.matches)return;
if(t.matches('.nl-star input')){var l=t.closest('.nl-r').querySelector('.nl-lbl');if(l)l.textContent=L[t.value]||'';}
if(t.matches('.nl-foto input')){var f=t.files,ok=true;if(f.length>3){ok=false;sbToast('Maksimal 3 foto.');}
for(var i=0;i<f.length;i++){if(f[i].size>2*1048576){ok=false;sbToast('Ukuran tiap foto maksimal 2 MB.');break;}}
if(!ok){t.value='';}}});})();
// tautan lama #penilaian (dari daftar pesanan) langsung membuka popup
if (location.hash === '#penilaian' && document.getElementById('nlm-p<?= (int) $targetNilai ?>')) { nlOpen('p<?= (int) $targetNilai ?>'); }
// salin teks
document.querySelectorAll('.copy').forEach(function(b){
    b.addEventListener('click', function(){
        var t = b.dataset.copy, lama = b.innerHTML;
        (navigator.clipboard ? navigator.clipboard.writeText(t) : Promise.reject()).then(function(){
            b.innerHTML = '<i class="fa-solid fa-check"></i> Tersalin'; setTimeout(function(){ b.innerHTML = lama; }, 1600);
        }).catch(function(){ prompt('Salin:', t); });
    });
});
// pelacakan: tampilkan riwayat lebih lama
(function(){
    var b = document.getElementById('sdMore'); if (!b) return;
    b.addEventListener('click', function(){
        document.querySelectorAll('#sdTl li.extra').forEach(function(li){ li.style.display = ''; });
        b.remove();
    });
})();
// hitung mundur batas bayar
(function(){
    var cd = document.getElementById('cd'); if (!cd) return;
    var end = new Date(cd.dataset.deadline).getTime(), el = document.getElementById('cdTime');
    function tick(){
        var s = Math.floor((end - Date.now()) / 1000);
        if (isNaN(s)) { el.textContent = '-'; return; }
        if (s <= 0) { el.textContent = 'Waktu habis'; cd.classList.add('late'); return; }
        var h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), d = s % 60;
        el.textContent = [h, m, d].map(function(x){ return String(x).padStart(2, '0'); }).join(':');
    }
    tick(); setInterval(tick, 1000);
})();
</script>
</body>
</html>
