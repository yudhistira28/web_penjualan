<?php
/**
 * customer/pusat_bantuan.php
 * Pusat Bantuan ala Shopee: sapaan, bantuan akun, jawaban singkat (tab + daftar tanya-jawab), hubungi kami.
 * Bisa dibuka tanpa login; Chat Admin tetap butuh login.
 */
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';
require_once '../includes/helpers.php';

$login = isset($_SESSION['user_id']);
$wa    = (string) setting($koneksi, 'whatsapp');
$jam   = (string) setting($koneksi, 'jam');
$bank  = (string) setting($koneksi, 'bank_rekening');
$batas = (int) setting($koneksi, 'batas_bayar_jam');
$gratis = (int) setting($koneksi, 'min_gratis_ongkir');
$ongReg = (int) setting($koneksi, 'ongkir_reguler');
$ongExp = (int) setting($koneksi, 'ongkir_express');

$tabs = ['rekom' => 'Rekomendasi', 'pesanan' => 'Pesanan', 'bayar' => 'Pembayaran', 'kirim' => 'Pengiriman', 'akun' => 'Akun'];

// [tab-tab tempat muncul, pertanyaan, jawaban]
$faq = [
    [['rekom', 'pesanan'], 'Bagaimana cara memesan produk?',
        'Pilih produk, pilih variasinya bila ada, lalu tekan Keranjang. Buka Keranjang, tekan Checkout, lengkapi alamat dan pilih pembayaran, lalu buat pesanan.'],
    [['rekom', 'bayar'], 'Metode pembayaran apa saja yang tersedia?',
        'Kamu bisa membayar dengan QRIS, transfer bank' . ($bank !== '' ? ' (' . $bank . ')' : '') . ', atau Bayar di Tempat (COD) bila tersedia untuk pesananmu. Pilihan lengkapnya tampil di halaman Checkout.'],
    [['rekom', 'bayar'], 'Berapa lama batas waktu pembayaran?',
        'Pesanan non-COD punya batas waktu bayar ' . ($batas > 0 ? $batas : 24) . ' jam sejak dibuat. Pesanan yang tidak dibayar sampai batas itu dapat dibatalkan, jadi segera selesaikan pembayarannya.'],
    [['rekom', 'kirim'], 'Bagaimana cara melacak pesanan saya?',
        'Buka Saya > Pesanan Saya > Dikirim, lalu pilih pesananmu. Kurir dan nomor resi tampil di detail pesanan setelah barang dikirim.'],
    [['rekom', 'pesanan'], 'Bagaimana cara membatalkan pesanan?',
        'Buka Saya > Pesanan Saya, pilih pesanan yang masih menunggu, lalu tekan Batalkan. Pesanan yang sudah dikirim tidak bisa dibatalkan; hubungi admin lewat Chat Admin untuk bantuan.'],
    [['pesanan'], 'Mengapa saya tidak bisa membuat pesanan saat checkout?',
        'Biasanya karena stok produk habis, atau produk punya variasi yang belum dipilih. Periksa keranjangmu, pilih variasi yang diminta, atau hapus produk yang stoknya habis, lalu coba lagi.'],
    [['pesanan', 'bayar'], 'Bagaimana cara memakai voucher?',
        'Masukkan kode voucher di Keranjang atau Checkout. Voucher punya minimal belanja dan masa berlaku, jadi pastikan pesananmu memenuhi syaratnya.'],
    [['kirim', 'bayar'], 'Berapa ongkos kirimnya?',
        'Ongkir reguler Rp ' . rp($ongReg) . ' dan express Rp ' . rp($ongExp) . '. Gratis ongkir untuk belanja minimal Rp ' . rp($gratis) . '.'],
    [['akun'], 'Bagaimana cara mengubah nama, email, nomor telepon, atau foto?',
        'Buka Saya, lalu ketuk Ubah Profil. Ubah datanya dan tekan Simpan.'],
    [['akun'], 'Bagaimana cara mengubah alamat pengiriman?',
        'Buka Saya > Pengaturan (ikon roda gigi) > Alamat Saya. Di sana kamu bisa menambah, mengubah, atau menjadikan alamat sebagai utama.'],
    [['akun'], 'Bagaimana cara mengubah password?',
        'Buka Saya > Pengaturan > Ubah Password. Setelah password diganti, perangkat lain yang memakai akunmu akan keluar otomatis.'],
    [['akun'], 'Mengapa saya tidak perlu login lagi setiap membuka toko?',
        'Akunmu diingat di perangkat ini selama kamu membuka toko minimal sekali dalam 30 hari. Kalau ingin keluar, buka Saya > Pengaturan > Ganti Akun / Keluar. Itu hanya mengeluarkan perangkat yang kamu pakai.'],
];

$page_title = 'Pusat Bantuan';
include 'components/head.php';
include 'components/navbar.php';
?>
<style>
.bt{max-width:760px;margin:0 auto;padding:22px 16px 10px}
.bt-bar,.bt-hero-m{display:none}
.bt-hero{margin:0 0 16px}
.bt-hero h1{font-size:22px;font-family:inherit;font-weight:600;color:#222}
.bt-card{background:#fff;border-radius:6px;box-shadow:0 1px 2px rgba(0,0,0,.06);margin-bottom:10px;overflow:hidden}
.bt-card>h2{font-size:14px;font-family:inherit;font-weight:500;color:#222;padding:14px 14px 10px}
.bt-akun{display:grid;grid-template-columns:1fr 1fr;gap:8px;padding:0 14px 14px}
.bt-akun a{display:flex;align-items:center;justify-content:center;gap:8px;padding:11px 8px;border:1px solid #d9d9d9;border-radius:4px;font-size:13px;color:#333;text-decoration:none;text-align:center}
.bt-akun a i{color:var(--primary,#e8281a)}
.bt-tabs{display:flex;overflow-x:auto;border-bottom:1px solid #eee;margin:0 14px;scrollbar-width:none}
.bt-tabs::-webkit-scrollbar{display:none}
.bt-tabs button{flex:none;border:0;background:none;padding:11px 12px;font:inherit;font-size:13.5px;color:#333;border-bottom:2px solid transparent;cursor:pointer;margin-bottom:-1px}
.bt-tabs button.on{color:var(--primary,#e8281a);border-bottom-color:var(--primary,#e8281a)}
.bt-q{border-bottom:1px solid #f0f0f0}
.bt-q summary{list-style:none;display:flex;gap:12px;align-items:flex-start;padding:13px 14px;font-size:14px;line-height:1.4;color:#222;cursor:pointer}
.bt-q summary::-webkit-details-marker{display:none}
.bt-q .n{flex:none;width:16px;font-size:15px;color:#aaa;text-align:center}
.bt-q.top1 .n{color:#e8281a;font-weight:700}.bt-q.top2 .n{color:#f59e0b;font-weight:700}.bt-q.top3 .n{color:#eab308;font-weight:700}
.bt-q p{padding:0 14px 14px 42px;font-size:13.5px;line-height:1.6;color:#555}
.bt-q[hidden]{display:none}
.bt-more{padding:12px 14px;text-align:center;font-size:12px;color:#999}
.bt-more a{color:#2457e6}
.bt-hub a{display:flex;align-items:center;gap:12px;padding:14px;border-top:1px solid #f2f2f2;font-size:14px;color:#222;text-decoration:none}
.bt-hub a:first-of-type{border-top:0}
.bt-hub a>i:first-child{width:22px;text-align:center;font-size:19px}
.bt-hub a span{flex:1}
.bt-hub a .go{font-size:11px;color:#bbb}
.bt-hub h2{font-size:12px;letter-spacing:.04em;text-transform:uppercase}
@media (max-width:700px){
  .mk.bt-page{padding:0 0 24px}
  .bt{max-width:none;padding:0}
  .bt-hero{display:none}
  .bt-bar{display:flex;align-items:center;gap:4px;position:sticky;top:0;z-index:120;height:50px;padding:0 6px;background:var(--primary,#e8281a);color:#fff}
  .bt-bar a{width:40px;height:40px;display:grid;place-items:center;color:#fff;font-size:19px;text-decoration:none}
  .bt-bar b{flex:1;font-size:17px;font-weight:500}
  .bt-hero-m{display:block;padding:6px 14px 64px;background:linear-gradient(180deg,var(--primary,#e8281a) 0%,#ff6a4a 45%,#f5f5f5 100%);text-align:center}
  .bt-hero-m h1{font-size:18px;font-family:inherit;font-weight:600;color:#fff;padding-top:8px}
  .bt-card{margin:0 8px 8px}
  .bt-hero-m + .bt-card{margin-top:-52px;position:relative}
}
</style>
<div class="mk bt-page"><div class="bt">

  <div class="bt-bar">
    <a href="javascript:void(0)" aria-label="Kembali" onclick="if(history.length>1){history.back();}else{location.href='<?= $login ? 'profile.php' : '../index.php' ?>';}"><i class="fa-solid fa-arrow-left"></i></a>
    <b>Pusat Bantuan</b>
    <a href="<?= $login ? 'help_center.php' : '../auth/login.php' ?>" aria-label="Chat admin"><i class="fa-regular fa-comment-dots"></i></a>
  </div>
  <div class="bt-hero-m"><h1>Halo, apa ada yang bisa dibantu?</h1></div>
  <div class="bt-hero"><h1>Pusat Bantuan</h1></div>

  <section class="bt-card">
    <h2>Bantuan Akun</h2>
    <div class="bt-akun">
      <?php if ($login): ?>
        <a href="profile.php?ubah=1"><i class="fa-regular fa-user"></i> Ubah Profil</a>
        <a href="password.php"><i class="fa-solid fa-lock"></i> Ubah Password</a>
      <?php else: ?>
        <a href="../auth/login.php"><i class="fa-solid fa-right-to-bracket"></i> Masuk</a>
        <a href="../auth/register.php"><i class="fa-solid fa-user-plus"></i> Daftar</a>
      <?php endif; ?>
    </div>
  </section>

  <section class="bt-card">
    <h2>Jawaban Singkat</h2>
    <div class="bt-tabs" id="btTabs">
      <?php $i = 0; foreach ($tabs as $k => $label): ?>
        <button type="button" data-tab="<?= h($k) ?>" class="<?= $i++ === 0 ? 'on' : '' ?>"><?= h($label) ?></button>
      <?php endforeach; ?>
    </div>
    <div id="btList">
      <?php foreach ($faq as $f): ?>
        <details class="bt-q" data-tabs="<?= h(implode(' ', $f[0])) ?>">
          <summary><span class="n"></span><span><?= h($f[1]) ?></span></summary>
          <p><?= h($f[2]) ?></p>
        </details>
      <?php endforeach; ?>
    </div>
    <div class="bt-more">Masih punya pertanyaan? Hubungi kami di bawah ini.</div>
  </section>

  <section class="bt-card bt-hub">
    <h2>Hubungi Kami</h2>
    <a href="<?= $login ? 'help_center.php' : '../auth/login.php' ?>"><i class="fa-solid fa-headset" style="color:#e8281a"></i><span>Chat Admin<?php if ($jam !== ''): ?><small style="display:block;font-size:11.5px;color:#999;margin-top:2px"><?= h($jam) ?></small><?php endif; ?></span><i class="fa-solid fa-chevron-right go"></i></a>
    <?php if ($wa !== ''): ?>
    <a href="<?= h($wa) ?>" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp" style="color:#22c55e"></i><span>WhatsApp</span><i class="fa-solid fa-chevron-right go"></i></a>
    <?php endif; ?>
  </section>

</div></div>
<script>document.body.classList.add('ac-page');</script>
<script>
(function(){
  var tabs = document.querySelectorAll('#btTabs button');
  var items = document.querySelectorAll('#btList .bt-q');
  function tampil(k){
    var no = 0;
    items.forEach(function(it){
      var ok = (' ' + it.getAttribute('data-tabs') + ' ').indexOf(' ' + k + ' ') > -1;
      it.hidden = !ok;
      it.classList.remove('top1','top2','top3');
      if (ok) {
        no++;
        it.querySelector('.n').textContent = no;
        if (no <= 3) it.classList.add('top' + no);
      }
    });
  }
  tabs.forEach(function(b){
    b.addEventListener('click', function(){
      tabs.forEach(function(x){ x.classList.remove('on'); });
      b.classList.add('on');
      tampil(b.getAttribute('data-tab'));
    });
  });
  tampil('rekom');
})();
</script>
<?php include 'components/footer.php'; ?>
</body>
</html>
