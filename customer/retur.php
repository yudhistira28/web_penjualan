<?php
/**
 * customer/retur.php - halaman Pengembalian Barang (retur) untuk satu pesanan.
 * Dibuka dari tab "Pengembalian Barang" / tombol Retur di Pesanan Saya dan dari Detail Pesanan.
 *
 * Alur: ajukan -> disetujui toko -> pilih cara kirim (antar sendiri / dijemput kurir) + cetak invoice berbarcode
 *       -> barcode dipindai di ekspedisi -> paket dilacak -> tiba di toko -> dana dikembalikan. Semua langkah, batas waktu, dan riwayat tampil di sini.
 */
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';
require_once '../includes/helpers.php';
require_once '../includes/order_helper.php';
require_once '../includes/retur_helper.php';
require_once '../includes/akun_helper.php';
if (!isset($_SESSION['user_id'])) { header("Location: ../auth/login.php"); exit(); }
ensure_schema($koneksi);
ensure_returns_table($koneksi);
ensure_akun_tables($koneksi);
retur_sinkron($koneksi, true);

$user_id = (int) $_SESSION['user_id'];
$id = (int) ($_GET['id'] ?? 0);
$o  = $id > 0 ? pesanan_ambil($koneksi, $id) : null;
if (!$o || (int) $o['user_id'] !== $user_id) { header("Location: pesanan.php?tab=retur"); exit(); }

$items = mysqli_fetch_all(mysqli_query($koneksi, "
    SELECT oi.*, p.name, p.image FROM order_items oi LEFT JOIN products p ON p.id = oi.product_id WHERE oi.order_id = $id
"), MYSQLI_ASSOC);
$retur = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT * FROM order_returns WHERE order_id = $id LIMIT 1"));
$logs  = $retur ? retur_logs($koneksi, (int) $retur['id']) : [];
$banks = mysqli_fetch_all(mysqli_query($koneksi, "SELECT * FROM user_banks WHERE user_id = $user_id AND jenis = 'bank' ORDER BY id DESC"), MYSQLI_ASSOC);
$flash = $_SESSION['retur_flash'] ?? null; unset($_SESSION['retur_flash']);

$akun = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT username, foto FROM users WHERE id = $user_id"));
$toko = retur_toko($koneksi);
$page_title = 'Pengembalian Barang';

/* ---------- bantuan tampilan ---------- */
$S = $retur ? (string) $retur['status'] : '';
$nominal = $retur ? retur_nominal($retur, $o['total']) : (float) $o['total'];
$hero = [
    'menunggu'    => ['warn', 'fa-hourglass-half', 'Menunggu persetujuan toko', 'Toko sedang memeriksa foto bukti yang kamu kirim. Kabar terbaru akan muncul di halaman ini.'],
    'disetujui'   => ['info', 'fa-box-open',       'Pengembalian disetujui - pilih cara pengiriman', 'Pilih antar sendiri ke ekspedisi atau dijemput kurir, lalu cetak invoice berbarcode dan tempelkan di paket. Petugas ekspedisi akan memindai barcodenya.'],
    'dikirim'     => ['info', 'fa-truck-fast',     'Barang dalam perjalanan ke toko', 'Barcode paketmu sudah dipindai. Pantau posisi paket di bagian Lacak paket; toko mengonfirmasi saat paket tiba.'],
    'diterima'    => ['info', 'fa-warehouse',      'Barang diterima toko - dana sedang diproses', 'Barang sudah sampai di toko. Dana sedang disiapkan dan dikirim ke rekening / e-wallet pilihanmu.'],
    'selesai'     => ['ok',   'fa-circle-check',   'Pengembalian selesai - dana sudah dikembalikan', 'Terima kasih sudah menunggu. Dana pesananmu sudah dikirim ke rekening / e-wallet pilihanmu.'],
    'ditolak'     => ['bad',  'fa-circle-xmark',   'Pengajuan ditolak', 'Toko tidak dapat menyetujui pengembalian ini. Lihat catatan toko di bawah atau hubungi toko lewat Chat.'],
    'dibatalkan'  => ['bad',  'fa-ban',            'Pengembalian dibatalkan', ''],
    'kedaluwarsa' => ['bad',  'fa-clock',          'Pengembalian kedaluwarsa', 'Barang tidak diserahkan ke ekspedisi sebelum batas waktu, jadi pengembalian ditutup otomatis.'],
];
if ($retur && $S === 'dibatalkan') {
    $hero['dibatalkan'][3] = ($retur['cancelled_by'] ?? '') === 'admin'
        ? 'Pengembalian dibatalkan oleh toko. Lihat catatan toko di bawah atau hubungi toko lewat Chat.'
        : 'Kamu membatalkan pengembalian ini.';
}
$cdTujuan = ($retur && $S === 'disetujui' && !empty($retur['kirim_deadline'])) ? strtotime((string) $retur['kirim_deadline']) : 0;
$bisaBatal = $retur && in_array($S, ['menunggu', 'disetujui'], true);
$tracks = $retur ? retur_tracks($koneksi, (int) $retur['id']) : [];
$metodeLabel = ($retur && !empty($retur['ship_method'])) ? (retur_metode_list()[$retur['ship_method']] ?? '') : '';
$punyaRek = $retur && trim((string) ($retur['refund_bank'] ?? '')) !== '';

/* blok isian rekening / e-wallet tujuan dana (dipakai di form kirim & form ubah rekening) */
$rekField = function ($pfx) use ($banks, $retur) {
    $cur = $retur ?: [];
    $pilih = 'baru';
    if (!empty($cur['refund_rek'])) {
        foreach ($banks as $b) { if ($b['nomor'] === $cur['refund_rek'] && $b['nama_bank'] === ($cur['refund_bank'] ?? '')) { $pilih = (string) (int) $b['id']; } }
    } elseif ($banks) {
        $pilih = (string) (int) $banks[0]['id'];
    }
    $baruTampil = $pilih === 'baru';
    ?>
    <div class="rt-rek" data-pfx="<?= h($pfx) ?>">
      <label class="field"><span>Rekening / e-wallet tujuan dana</span>
        <select class="select rt-rek-pilih" name="rek_pilih">
          <?php foreach ($banks as $b): ?>
            <option value="<?= (int) $b['id'] ?>"<?= $pilih === (string) (int) $b['id'] ? ' selected' : '' ?>><?= h($b['nama_bank']) ?> <?= h(retur_masker($b['nomor'])) ?> a.n. <?= h($b['atas_nama']) ?></option>
          <?php endforeach; ?>
          <option value="baru"<?= $baruTampil ? ' selected' : '' ?>>+ Rekening bank / e-wallet lain</option>
        </select></label>
      <div class="rt-rek-baru"<?= $baruTampil ? '' : ' style="display:none"' ?>>
        <label class="field"><span>Bank / e-wallet</span>
          <select class="select" name="rek_bank">
            <option value="">Pilih...</option>
            <optgroup label="Bank"><?php foreach (retur_bank_list() as $x): ?><option<?= ($cur['refund_bank'] ?? '') === $x ? ' selected' : '' ?>><?= h($x) ?></option><?php endforeach; ?></optgroup>
            <optgroup label="E-wallet"><?php foreach (retur_ewallet_list() as $x): ?><option<?= ($cur['refund_bank'] ?? '') === $x ? ' selected' : '' ?>><?= h($x) ?></option><?php endforeach; ?></optgroup>
          </select></label>
        <label class="field"><span>Nomor rekening / nomor HP e-wallet</span>
          <input class="input" name="rek_nomor" inputmode="numeric" maxlength="20" value="<?= $baruTampil ? h($cur['refund_rek'] ?? '') : '' ?>" placeholder="Hanya angka"></label>
        <label class="field"><span>Nama pemilik</span>
          <input class="input" name="rek_nama" maxlength="80" value="<?= $baruTampil ? h($cur['refund_nama'] ?? '') : '' ?>" placeholder="Sesuai nama di rekening / e-wallet"></label>
        <label class="rt-ck"><input type="checkbox" name="rek_simpan" value="1"> Simpan rekening bank ini di menu Bank &amp; Kartu</label>
      </div>
    </div>
    <?php
};

include 'components/head.php';
include 'components/navbar.php';
?>
<style>
.rt-hero{display:flex;gap:16px;align-items:center;padding:18px 22px;border-radius:3px;color:#1f2937}
.rt-hero .ic{display:grid;place-items:center;flex:none;width:52px;height:52px;border-radius:50%;font-size:22px;background:rgba(255,255,255,.7)}
.rt-hero h2{margin:0 0 3px;font-size:18px;line-height:1.3}
.rt-hero p{margin:0;font-size:13.5px;opacity:.85}
.rt-hero .no{display:block;margin-bottom:3px;font:600 12px/1.2 Consolas,monospace;letter-spacing:1px;opacity:.7}
.rt-hero.warn{background:#fff7e6}.rt-hero.warn .ic{color:#d97706}
.rt-hero.info{background:#eaf2ff}.rt-hero.info .ic{color:#2457e6}
.rt-hero.ok{background:#e9f8ef}.rt-hero.ok .ic{color:#16a34a}
.rt-hero.bad{background:#fdecec}.rt-hero.bad .ic{color:#dc2626}
.rt-cdbox{margin-top:10px;padding:8px 12px;border-radius:6px;background:rgba(255,255,255,.75);font-size:13px}
.rt-cdbox b{font-variant-numeric:tabular-nums;color:#b42318}
.rt-steps{display:grid;grid-template-columns:repeat(5,1fr);padding:22px 12px 8px}
.rt-steps .s{position:relative;display:flex;flex-direction:column;align-items:center;text-align:center;font-size:12.5px;color:#9ca3af}
.rt-steps .s::before{content:"";position:absolute;left:-50%;right:50%;top:15px;height:3px;background:#e5e7eb}
.rt-steps .s:first-child::before{display:none}
.rt-steps .s i{position:relative;z-index:1;display:grid;place-items:center;width:32px;height:32px;margin-bottom:8px;border-radius:50%;background:#fff;border:3px solid #e5e7eb;font-size:13px;color:#9ca3af}
.rt-steps .s b{display:block;font-size:13px;color:#6b7280}
.rt-steps .s small{display:block;min-height:16px;margin-top:2px;font-size:11.5px;color:#9ca3af}
.rt-steps .s.done::before,.rt-steps .s.now::before{background:#16a34a}
.rt-steps .s.done i{background:#16a34a;border-color:#16a34a;color:#fff}
.rt-steps .s.done b{color:#111827}
.rt-steps .s.now i{border-color:#2457e6;color:#2457e6;box-shadow:0 0 0 5px rgba(36,87,230,.14)}
.rt-steps .s.now b{color:#2457e6}
.rt-steps.gagal .s.todo i{background:#f3f4f6}
.rt-h{margin:0 0 12px;font-size:15.5px}
.rt-sub{margin:0 0 14px;color:#6b7280;font-size:13.5px}
.rt-addr{padding:14px 16px;border:1.5px dashed #d1d5db;border-radius:8px;background:#fafafa;line-height:1.6}
.rt-addr b.n{display:block;font-size:15px}
.rt-addr .cp{margin-top:8px}
.rt-row{display:flex;flex-wrap:wrap;gap:10px;margin-top:14px}
.rt-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}
.rt-kv{margin:0 0 10px}.rt-kv small{display:block;color:#888}.rt-kv b{font-size:14.5px}
.rt-ck{display:flex;align-items:center;gap:7px;margin:-4px 0 12px;font-size:13px;color:#555}
.rt-note{margin:10px 0;padding:10px 12px;border-radius:8px;background:#fff7e6}
.rt-note small{color:#888}
.rt-pill{display:inline-block;padding:2px 9px;border-radius:50px;font-size:11.5px;font-weight:600}
.rt-pill.pl{background:#e0ecff;color:#2457e6}.rt-pill.ad{background:#fff0d6;color:#b45309}.rt-pill.si{background:#eceff3;color:#4b5563}
.rt-log{position:relative;margin:4px 0 0;padding:0;list-style:none}
.rt-log::before{content:"";position:absolute;left:8px;top:8px;bottom:8px;width:2px;background:#e5e7eb}
.rt-log li{position:relative;padding:0 0 18px 32px}
.rt-log li:last-child{padding-bottom:0}
.rt-log li::before{content:"";position:absolute;left:2px;top:4px;width:14px;height:14px;border-radius:50%;background:#fff;border:3px solid #d1d5db}
.rt-log li:first-child::before{border-color:#16a34a;background:#16a34a}
.rt-log b{display:block;font-size:14px}
.rt-log .w{font-size:12px;color:#9ca3af}
.rt-log p{margin:3px 0 0;font-size:13px;color:#4b5563}
.rt-fold>summary{cursor:pointer;color:#05a;list-style:none;font-size:13.5px}
.rt-fold>summary::-webkit-details-marker{display:none}
.rt-fold[open]>summary{margin-bottom:12px}
@media(max-width:720px){
  .rt-steps{grid-template-columns:1fr;gap:12px;padding:16px}
  .rt-steps .s{flex-direction:row;text-align:left;gap:12px}
  .rt-steps .s::before{display:none}
  .rt-steps .s i{margin:0}
  .rt-grid{grid-template-columns:1fr}
}
</style>
<div class="mk"><div class="container mk-acc">
  <?php $menu = 'pesanan'; include 'components/account_nav.php'; ?>

  <div style="min-width:0">
    <div class="mk-box" style="padding:16px 20px;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
      <a href="pesanan.php?tab=retur" class="mk-link"><i class="fa-solid fa-chevron-left"></i> KEMBALI</a>
      <span>NO. PESANAN <b>#<?= $id ?></b> &nbsp;|&nbsp; <b style="color:var(--cta,#ee4d2d)">PENGEMBALIAN BARANG</b></span>
    </div>

    <?php if ($flash): ?><div class="alert <?= $flash[0] === 'ok' ? 'alert-success' : 'alert-error' ?>"><?= h($flash[1]) ?></div><?php endif; ?>

    <?php if ($retur): [$hc, $hi, $ht, $hs] = $hero[$S] ?? $hero['menunggu']; ?>
    <!-- ============ STATUS ============ -->
    <div class="mk-box" style="overflow:hidden">
      <div class="rt-hero <?= h($hc) ?>">
        <span class="ic"><i class="fa-solid <?= h($hi) ?>"></i></span>
        <div style="min-width:0">
          <span class="no"><?= h(retur_nomor($retur)) ?></span>
          <h2><?= h($ht) ?></h2>
          <?php if ($hs !== ''): ?><p><?= h($hs) ?></p><?php endif; ?>
          <?php if ($cdTujuan): ?>
            <div class="rt-cdbox"><i class="fa-regular fa-clock"></i> Batas menyerahkan barang ke ekspedisi: <b><?= h(retur_tgl($cdTujuan, true)) ?></b> &middot; sisa <b class="rt-cd" data-end="<?= $cdTujuan ?>">-</b></div>
          <?php elseif ($S === 'diterima'): ?>
            <div class="rt-cdbox"><i class="fa-regular fa-clock"></i> Barang tiba di toko <?= h(retur_tgl($retur['received_at'], true)) ?> &middot; dana dikembalikan maksimal <b><?= RETUR_DANA_HARI ?> hari kerja</b> sejak tanggal itu.</div>
          <?php endif; ?>
        </div>
      </div>
      <?php $langkah = retur_langkah($retur); $gagal = in_array($S, ['ditolak', 'dibatalkan', 'kedaluwarsa'], true); $ikonL = ['fa-file-pen', 'fa-thumbs-up', 'fa-truck-fast', 'fa-warehouse', 'fa-wallet']; ?>
      <div class="rt-steps<?= $gagal ? ' gagal' : '' ?>">
        <?php foreach ($langkah as $i => $l): ?>
          <div class="s <?= h($l['state']) ?>">
            <i class="fa-solid <?= $l['state'] === 'done' ? 'fa-check' : $ikonL[$i] ?>"></i>
            <div><b><?= h($l['judul']) ?></b><small><?= $l['waktu'] ? h(retur_tgl($l['waktu'])) : ($l['state'] === 'now' ? 'sedang berjalan' : '') ?></small></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- ============ BARANG ============ -->
    <div class="mk-box" style="padding:8px 20px">
      <?php foreach ($items as $it): ?>
        <div class="it" style="display:flex;gap:14px;align-items:center;padding:12px 0;border-bottom:1px solid #f0f0f0">
          <img src="<?= h(img_url('../', $it['image'])) ?>" alt="" style="width:64px;height:64px;object-fit:cover;border-radius:6px" onerror="this.onerror=null;this.src='../uploads/no-image.png'">
          <div style="flex:1;min-width:0"><div><?= h($it['name'] ?: 'Produk sudah dihapus') ?></div>
            <small style="color:#888"><?= !empty($it['variant_name']) ? 'Variasi: ' . h($it['variant_name']) . ' &middot; ' : '' ?>x<?= (int) $it['quantity'] ?></small></div>
          <div>Rp<?= rp($it['price']) ?></div>
        </div>
      <?php endforeach; ?>
      <div style="display:flex;justify-content:space-between;gap:10px;padding:12px 0;font-size:14px"><span>Total pesanan (termasuk ongkir<?= (float) $o['discount'] > 0 ? ' &amp; diskon' : '' ?>)</span><b>Rp<?= rp($o['total']) ?></b></div>
    </div>

    <?php if ($retur): ?>

    <?php if ($S === 'menunggu'): ?>
    <!-- ============ MENUNGGU PERSETUJUAN ============ -->
    <div class="mk-box" style="padding:20px">
      <h3 class="rt-h">Apa selanjutnya?</h3>
      <p class="rt-sub" style="margin:0">Toko memeriksa foto bukti dan alasanmu. Jika disetujui, kamu akan mendapat <b>invoice pengembalian</b> berisi alamat toko dan batas waktu mengirim barang. Jika ditolak, alasannya tampil di halaman ini.</p>
    </div>
    <?php endif; ?>

    <?php if ($S === 'disetujui'): ?>
    <!-- ============ 1. INVOICE BERBARCODE ============ -->
    <div class="mk-box" style="padding:20px">
      <h3 class="rt-h"><i class="fa-solid fa-1" style="color:var(--primary)"></i> Cetak invoice berbarcode &amp; tempel di paket</h3>
      <p class="rt-sub" style="margin:0 0 10px">Invoice ini milik toko: berisi barcode <b><?= h(retur_nomor($retur)) ?></b>, alamat tujuan toko, dan nama barang. Petugas ekspedisi memindai barcode ini, lalu posisi paket tampil di halaman ini.</p>
      <div class="rt-addr" id="rtAlamat">
        <b class="n"><?= h($toko['nama']) ?></b>
        UP: Bagian Retur - <?= h(retur_nomor($retur)) ?><br>
        <?= h($toko['alamat']) ?><br>
        Telp: <?= h($toko['telepon']) ?><?= $toko['jam'] !== '' ? '<br><small style="color:#888">' . h($toko['jam']) . '</small>' : '' ?>
        <div class="cp"><button type="button" class="mk-btn sm" id="rtSalin" data-teks="<?= h($toko['nama'] . ' - UP: Bagian Retur ' . retur_nomor($retur) . "\n" . $toko['alamat'] . "\nTelp: " . $toko['telepon']) ?>"><i class="fa-regular fa-copy"></i> Salin alamat</button></div>
      </div>
      <div class="rt-row">
        <a class="mk-btn primary" href="retur_invoice.php?id=<?= $id ?>" target="_blank"><i class="fa-solid fa-barcode"></i> Lihat / cetak invoice berbarcode</a>
      </div>
    </div>

    <!-- ============ 2. CARA PENGIRIMAN ============ -->
    <?php
      $m  = (string) ($retur['ship_method'] ?? '');
      $tglMin = date('Y-m-d');
      $tglMax = !empty($retur['kirim_deadline']) ? date('Y-m-d', strtotime((string) $retur['kirim_deadline'])) : date('Y-m-d', strtotime('+3 days'));
      $tglVal = !empty($retur['pickup_date']) && $retur['pickup_date'] >= $tglMin ? $retur['pickup_date'] : $tglMin;
    ?>
    <div class="mk-box" style="padding:20px">
      <h3 class="rt-h"><i class="fa-solid fa-2" style="color:var(--primary)"></i> Pilih cara pengiriman</h3>
      <?php if ($m !== ''): ?><p class="rt-sub" style="margin:0 0 10px">Pilihanmu saat ini: <b><?= h($metodeLabel) ?></b>. Kamu masih bisa mengubahnya sebelum paket dipindai.</p><?php endif; ?>
      <form method="POST" action="retur_aksi.php" id="rtMetode">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aksi" value="metode">
        <?php foreach (retur_metode_list() as $kk => $ll): ?>
          <label class="rt-ck" style="display:block;margin:6px 0;font-size:14px"><input type="radio" name="metode" value="<?= h($kk) ?>"<?= $m === $kk ? ' checked' : '' ?> required> <?= h($ll) ?></label>
        <?php endforeach; ?>
        <label class="field"><span>Ekspedisi</span>
          <select class="select" name="kurir" required>
            <option value="">Pilih ekspedisi...</option>
            <?php foreach (retur_kurir_list() as $kr): ?><option<?= ($retur['ship_courier'] ?? '') === $kr ? ' selected' : '' ?>><?= h($kr) ?></option><?php endforeach; ?>
          </select></label>
        <div class="rt-m rt-m-antar" style="display:none">
          <label class="field"><span>Lokasi ekspedisi terdekat tempat kamu menyerahkan paket</span>
            <input class="input" name="drop" maxlength="255" value="<?= h($retur['ship_drop'] ?? '') ?>" placeholder="Mis. JNE Cabang Gejayan, Jl. Affandi No. 10"></label>
        </div>
        <div class="rt-m rt-m-jemput" style="display:none">
          <label class="field"><span>Alamat penjemputan</span>
            <textarea class="textarea" name="alamat" maxlength="500" style="min-height:70px"><?= h($retur['pickup_addr'] ?? ($o['address'] ?? '')) ?></textarea></label>
          <div class="rt-grid">
            <label class="field"><span>Tanggal penjemputan</span>
              <input class="input" type="date" name="tanggal" min="<?= h($tglMin) ?>" max="<?= h($tglMax) ?>" value="<?= h($tglVal) ?>"></label>
            <label class="field"><span>Catatan untuk kurir (opsional)</span>
              <input class="input" name="catatan" maxlength="255" value="<?= h($retur['pickup_note'] ?? '') ?>" placeholder="Mis. titip di satpam"></label>
          </div>
        </div>
        <button type="submit" class="mk-btn primary"><i class="fa-solid fa-floppy-disk"></i> <?= $m !== '' ? 'Simpan perubahan' : 'Simpan cara pengiriman' ?></button>
      </form>
    </div>
    <?php endif; ?>

    <?php if (in_array($S, ['disetujui', 'dikirim', 'diterima', 'selesai'], true) && ($tracks || $S === 'dikirim')): ?>
    <!-- ============ LACAK PAKET ============ -->
    <div class="mk-box" style="padding:20px">
      <h3 class="rt-h"><i class="fa-solid fa-location-dot" style="color:var(--primary)"></i> Lacak paket retur</h3>
      <?php if ($tracks): ?>
        <p class="rt-kv" style="margin-bottom:12px"><small>Posisi terakhir</small><b><?= h(retur_posisi($retur)) ?></b>
          <small style="display:block;color:#9ca3af"><?= h(retur_tgl($tracks[0]['created_at'], true)) ?></small></p>
      <?php endif; ?>
      <?php if ($metodeLabel !== ''): ?>
        <p class="rt-sub" style="margin:0 0 12px"><?= h($metodeLabel) ?> &middot; <?= h($retur['ship_courier']) ?><?php
          if (($retur['ship_method'] ?? '') === 'antar' && !empty($retur['ship_drop'])) { echo ' &middot; ' . h($retur['ship_drop']); }
          if (($retur['ship_method'] ?? '') === 'jemput' && !empty($retur['pickup_date'])) { echo ' &middot; jemput ' . h(retur_tgl($retur['pickup_date'])); }
        ?></p>
      <?php endif; ?>
      <?php if ($tracks): ?>
        <ul class="rt-log">
          <?php foreach ($tracks as $t): [$tj, $ti] = retur_event_info($t['event']); ?>
            <li><b><i class="fa-solid <?= h($ti) ?>" style="color:#6b7280;margin-right:4px"></i><?= h($tj) ?></b>
              <span class="w"><?= h(retur_tgl($t['created_at'], true)) ?></span>
              <?php if (!empty($t['lokasi'])): ?><p><?= h($t['lokasi']) ?></p><?php endif; ?>
              <?php if (!empty($t['catatan']) && $t['event'] !== 'metode'): ?><p><?= h($t['catatan']) ?></p><?php endif; ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <?php if ($S === 'dikirim' && !$tracks): ?><p class="rt-sub" style="margin:0">Menunggu barcode paket dipindai.</p><?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if (in_array($S, ['disetujui', 'dikirim'], true)): ?>
    <!-- ============ REKENING TUJUAN DANA ============ -->
    <div class="mk-box" style="padding:20px">
      <h3 class="rt-h">Rekening / e-wallet tujuan dana</h3>
      <?php if ($punyaRek): ?><p class="rt-sub" style="margin:0 0 8px">Tersimpan: <b><?= h(retur_rekening_label($retur)) ?></b></p><?php endif; ?>
      <details class="rt-fold"<?= $punyaRek ? '' : ' open' ?>><summary><i class="fa-solid fa-pen"></i> <?= $punyaRek ? 'Ubah rekening' : 'Isi rekening tujuan dana' ?></summary>
        <form method="POST" action="retur_aksi.php">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aksi" value="rekening">
          <?php $rekField('k'); ?>
          <button type="submit" class="mk-btn primary">Simpan rekening</button>
        </form>
      </details>
    </div>
    <?php endif; ?>

    <?php if ($S === 'diterima'): ?>
    <!-- ============ DITERIMA TOKO: DANA DIPROSES ============ -->
    <div class="mk-box" style="padding:20px">
      <h3 class="rt-h">Dana sedang diproses</h3>
      <p class="rt-sub" style="margin:0 0 10px">Dana <b>Rp<?= rp($nominal) ?></b> akan dikirim ke <b><?= h($punyaRek ? retur_rekening_label($retur) : 'rekening yang kamu isi') ?></b>. Estimasi maksimal <?= RETUR_DANA_HARI ?> hari kerja sejak barang tiba.</p>
      <?php if ($metodeLabel !== ''): ?><p class="rt-kv"><small>Pengiriman balik</small><b><?= h($metodeLabel) ?> &middot; <?= h($retur['ship_courier']) ?></b></p><?php endif; ?>
      <details class="rt-fold" style="margin-top:10px"><summary><i class="fa-solid fa-pen"></i> Ubah rekening tujuan dana</summary>
        <form method="POST" action="retur_aksi.php">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aksi" value="rekening">
          <?php $rekField('r'); ?>
          <button type="submit" class="mk-btn primary">Simpan rekening</button>
        </form>
      </details>
    </div>
    <?php endif; ?>

    <?php if ($S === 'selesai'): ?>
    <!-- ============ SELESAI ============ -->
    <div class="mk-box" style="padding:20px">
      <h3 class="rt-h">Dana sudah dikembalikan</h3>
      <div class="rt-grid">
        <div>
          <p class="rt-kv"><small>Jumlah dana</small><b style="color:#16a34a;font-size:18px">Rp<?= rp($nominal) ?></b></p>
          <p class="rt-kv"><small>Dikirim ke</small><b><?= h($punyaRek ? retur_rekening_label($retur) : '-') ?></b></p>
        </div>
        <div>
          <p class="rt-kv"><small>Tanggal</small><b><?= h(retur_tgl($retur['refunded_at'], true)) ?></b></p>
          <?php if (trim((string) ($retur['refund_ref'] ?? '')) !== ''): ?><p class="rt-kv"><small>No. referensi transfer</small><b style="font-family:Consolas,monospace"><?= h($retur['refund_ref']) ?></b></p><?php endif; ?>
        </div>
      </div>
      <p class="rt-sub" style="margin:10px 0 0">Belum masuk? Cek mutasi rekening / e-wallet-mu, atau hubungi toko lewat <a class="mk-link" href="help_center.php">Chat</a> dengan menyebut nomor <?= h(retur_nomor($retur)) ?>.</p>
    </div>
    <?php endif; ?>

    <?php if (in_array($S, ['ditolak', 'dibatalkan', 'kedaluwarsa'], true)): ?>
    <div class="mk-box" style="padding:20px">
      <h3 class="rt-h">Butuh bantuan?</h3>
      <p class="rt-sub" style="margin:0">Pesananmu tetap berstatus <b>Selesai</b> dan tidak ada pengembalian dana. Masih ada pertanyaan? Hubungi toko lewat <a class="mk-link" href="help_center.php">Chat</a> dengan menyebut nomor <?= h(retur_nomor($retur)) ?>.</p>
    </div>
    <?php endif; ?>

    <!-- ============ DETAIL PENGAJUAN + RINGKASAN DANA ============ -->
    <div class="mk-box" style="padding:20px">
      <div class="rt-grid">
        <div>
          <h3 class="rt-h">Detail pengajuan</h3>
          <p class="rt-kv"><small>Alasan</small><b><?= h($retur['reason']) ?></b></p>
          <?php if (trim((string) $retur['detail']) !== ''): ?><p class="rt-kv"><small>Keterangan</small><?= nl2br(h($retur['detail'])) ?></p><?php endif; ?>
          <div style="display:flex;gap:8px;margin:10px 0"><?php foreach (array_filter(explode(',', (string) $retur['photos'])) as $ft): ?><a href="../uploads/retur/<?= h(rawurlencode($ft)) ?>" target="_blank"><img src="../uploads/retur/<?= h(rawurlencode($ft)) ?>" alt="Foto retur" style="width:72px;height:72px;object-fit:cover;border-radius:8px"></a><?php endforeach; ?></div>
          <?php if (trim((string) $retur['admin_note']) !== ''): ?><div class="rt-note"><small>Catatan toko</small><br><?= nl2br(h($retur['admin_note'])) ?></div><?php endif; ?>
          <small style="color:#888">Diajukan <?= h(retur_tgl($retur['created_at'], true)) ?></small>
        </div>
        <div>
          <h3 class="rt-h">Ringkasan dana</h3>
          <p class="rt-kv"><small>Nilai pengembalian dana</small><b style="font-size:18px">Rp<?= rp($nominal) ?></b></p>
          <p class="rt-kv"><small>Tujuan</small><b><?= h($punyaRek ? retur_rekening_label($retur) : 'Belum diisi') ?></b></p>
          <p class="rt-kv"><small>Status dana</small><b><?php
            if ($S === 'selesai')                                   { echo 'Sudah dikembalikan'; }
            elseif ($S === 'diterima')                              { echo 'Sedang diproses'; }
            elseif (in_array($S, ['disetujui', 'dikirim'], true))   { echo 'Menunggu barang tiba di toko'; }
            elseif ($S === 'menunggu')                              { echo 'Menunggu persetujuan'; }
            else                                                    { echo 'Tidak ada pengembalian dana'; }
          ?></b></p>
          <?php if ($S === 'disetujui' || $S === 'dikirim'): ?><p class="rt-sub" style="margin:0">Dana baru dikembalikan setelah barang <b>diterima &amp; diperiksa</b> toko.</p><?php endif; ?>
        </div>
      </div>
      <?php if ($bisaBatal): ?>
        <hr style="border:0;border-top:1px solid #f0f0f0;margin:16px 0">
        <details class="rt-fold"><summary style="color:#b42318"><i class="fa-solid fa-ban"></i> Batalkan pengembalian ini</summary>
          <form method="POST" action="retur_aksi.php" onsubmit="return confirm('Batalkan pengembalian ini? Kamu tidak bisa mengajukannya lagi untuk pesanan yang sama.')">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aksi" value="batal">
            <label class="field"><span>Alasan membatalkan (opsional)</span><textarea class="textarea" name="alasan_batal" maxlength="300" style="min-height:70px"></textarea></label>
            <button type="submit" class="mk-btn">Ya, batalkan pengembalian</button>
          </form>
        </details>
      <?php endif; ?>
    </div>

    <!-- ============ RIWAYAT ============ -->
    <div class="mk-box" style="padding:20px">
      <h3 class="rt-h">Riwayat pengembalian</h3>
      <ul class="rt-log">
        <?php foreach ($logs as $lg): $cls = $lg['aktor'] === 'pelanggan' ? 'pl' : ($lg['aktor'] === 'admin' ? 'ad' : 'si'); $nm = $lg['aktor'] === 'pelanggan' ? 'Kamu' : ($lg['aktor'] === 'admin' ? 'Toko' : 'Sistem'); ?>
          <li>
            <b><?= h($lg['judul']) ?></b>
            <span class="w"><?= h(retur_tgl($lg['created_at'], true)) ?> &middot; <span class="rt-pill <?= $cls ?>"><?= $nm ?></span></span>
            <?php if (trim((string) $lg['catatan']) !== ''): ?><p><?= nl2br(h($lg['catatan'])) ?></p><?php endif; ?>
          </li>
        <?php endforeach; ?>
        <?php if (!$logs): ?><li><b>Pengajuan dikirim</b><span class="w"><?= h(retur_tgl($retur['created_at'], true)) ?></span></li><?php endif; ?>
      </ul>
    </div>

    <?php else: /* belum ada pengajuan */ ?>
    <div class="mk-box" style="padding:20px">
      <?php if (retur_boleh($o)): ?>
        <h3 style="margin:0 0 6px">Ajukan pengembalian barang</h3>
        <p style="margin:0 0 14px;color:#777;font-size:14px">Paling lambat <b><?= h(date('d M Y', retur_batas($o))) ?></b> (<?= RETUR_HARI ?> hari setelah diterima). Jika disetujui, kamu mengirim barang ke toko lewat ekspedisi, lalu dana <b>Rp<?= rp($o['total']) ?></b> dikembalikan setelah barang diterima.</p>
        <form method="POST" action="retur_aksi.php" enctype="multipart/form-data">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aksi" value="ajukan">
          <label class="field"><span>Alasan retur</span>
            <select class="select" name="alasan" required><?php foreach (retur_alasan_list() as $al): ?><option><?= h($al) ?></option><?php endforeach; ?></select></label>
          <label class="field"><span>Keterangan (opsional)</span>
            <textarea class="textarea" name="detail" maxlength="1000" placeholder="Jelaskan masalah barangnya..."></textarea></label>
          <label class="field"><span>Foto bukti (wajib, maks. 3 foto @ 2 MB)</span>
            <input type="file" name="foto_retur[]" accept=".jpg,.jpeg,.png,.webp" multiple required></label>
          <button type="submit" class="mk-btn primary">Ajukan Pengembalian</button>
        </form>
      <?php else: ?>
        <p style="margin:0;color:#777">Pengembalian hanya bisa diajukan untuk pesanan <b>Selesai</b>, maksimal <?= RETUR_HARI ?> hari setelah diterima.
          Untuk bantuan lain, hubungi penjual lewat <a class="mk-link" href="help_center.php">Chat</a>.</p>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
</div></div>
<script>
(function(){
  // hitung mundur batas kirim
  var cds = document.querySelectorAll('.rt-cd');
  function dua(n){ return (n < 10 ? '0' : '') + n; }
  function tik(){
    for (var i = 0; i < cds.length; i++) {
      var s = Math.floor(parseInt(cds[i].getAttribute('data-end'), 10) - Date.now() / 1000);
      if (s <= 0) { cds[i].textContent = 'waktu habis'; continue; }
      var d = Math.floor(s / 86400), j = Math.floor(s % 86400 / 3600), m = Math.floor(s % 3600 / 60), dt = s % 60;
      cds[i].textContent = (d > 0 ? d + ' hari ' : '') + dua(j) + ':' + dua(m) + ':' + dua(dt);
    }
  }
  if (cds.length) { tik(); setInterval(tik, 1000); }

  // tampilkan isian rekening baru bila dipilih
  var sel = document.querySelectorAll('.rt-rek-pilih');
  for (var i = 0; i < sel.length; i++) {
    (function(s){
      var box = s.closest('.rt-rek').querySelector('.rt-rek-baru');
      s.addEventListener('change', function(){ box.style.display = s.value === 'baru' ? '' : 'none'; });
    })(sel[i]);
  }

  // tampilkan isian sesuai cara pengiriman
  var fm = document.getElementById('rtMetode');
  if (fm) {
    var tog = function(){
      var v = (fm.querySelector('input[name=metode]:checked') || {}).value || '';
      fm.querySelector('.rt-m-antar').style.display = v === 'antar' ? '' : 'none';
      fm.querySelector('.rt-m-jemput').style.display = v === 'jemput' ? '' : 'none';
    };
    fm.addEventListener('change', tog); tog();
  }

  // salin alamat toko
  var b = document.getElementById('rtSalin');
  if (b) {
    b.addEventListener('click', function(){
      var t = b.getAttribute('data-teks'), ok = function(){ b.innerHTML = '<i class="fa-solid fa-check"></i> Tersalin'; };
      if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(t).then(ok); return; }
      var a = document.createElement('textarea'); a.value = t; a.style.position = 'fixed'; a.style.opacity = '0';
      document.body.appendChild(a); a.select(); try { document.execCommand('copy'); ok(); } catch (e) {} document.body.removeChild(a);
    });
  }
})();
</script>
<?php include 'components/footer.php'; ?>
</body>
</html>
