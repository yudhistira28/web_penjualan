<?php
/**
 * includes/intro_splash.php
 * Video intro (beranda publik + Dashboard customer; diputar bila dibuka langsung lewat link). Video HP: assets/intro-loading (1).mp4,
 * video komputer: assets/intro-loading.mp4. Aman kalau salah satu tidak ada.
 */
$iv_hp_file = __DIR__ . '/../assets/intro-loading (1).mp4';
$iv_pc_file = __DIR__ . '/../assets/intro-loading.mp4';
$iv_root = isset($ROOT) ? $ROOT : '';   // '' di beranda publik, '../' di folder customer
$iv_hp = file_exists($iv_hp_file) ? $iv_root . 'assets/intro-loading%20(1).mp4?v=' . filemtime($iv_hp_file) : '';
$iv_pc = file_exists($iv_pc_file) ? $iv_root . 'assets/intro-loading.mp4?v=' . filemtime($iv_pc_file) : '';
if (!$iv_hp) { $iv_hp = $iv_pc; }
if (!$iv_pc) { $iv_pc = $iv_hp; }
?>
<script>
// Intro diputar SEKALI setiap kali alamat dibuka (ketik / tempel link / bookmark / aplikasi dibuka lagi setelah ditutup).
// TIDAK diputar bila:
//   - halaman hanya dimuat ulang / kembali ke tab yang masih terbuka (reload, back-forward, kembali dari aplikasi lain)
//   - pengunjung pindah dari halaman lain di toko ini (mis. klik "Beranda")
// Paksa putar: tambahkan ?intro=1 di alamat (dipakai otomatis saat link /customer/index.php dibuka langsung).
(function(){
  try {
    var paksa = /[?&]intro=1/.test(location.search);

    // jenis navigasi: 'navigate' (buka alamat baru), 'reload' (muat ulang), 'back_forward' (tombol kembali)
    var nav = 'navigate';
    try {
      var e = performance.getEntriesByType('navigation')[0];
      if (e && e.type) nav = e.type;
      else if (performance.navigation) nav = performance.navigation.type === 1 ? 'reload' : (performance.navigation.type === 2 ? 'back_forward' : 'navigate');
    } catch (x) {}
    var kembali = (nav === 'reload' || nav === 'back_forward');

    var dariDalam = false;
    if (document.referrer) { dariDalam = (new URL(document.referrer).host === location.host); }
    // Hosting gratis (InfinityFree) menyisipkan halaman pengecekan browser lebih dulu dan membuka ulang alamat
    // dengan tambahan ?i=1. Itu BUKAN klik dari dalam toko, jadi tetap dianggap dibuka langsung lewat link.
    if (/[?&]i=\d+(&|$)/.test(location.search)) dariDalam = false;

    if (kembali || (!paksa && dariDalam)) document.documentElement.setAttribute('data-intro-skip','1');

    // rapikan alamat: buang ?intro=1 supaya muat ulang / bagikan link tidak memutar intro lagi
    if (paksa && window.history && history.replaceState) {
      var q = location.search.replace(/([?&])intro=1(&|$)/, function(m, a, b){ return b ? a : ''; }).replace(/[?&]$/, '');
      history.replaceState(null, '', location.pathname + q + location.hash);
    }
  } catch(e){}
})();
</script>
<div id="introSplash">
  <?php if ($iv_hp || $iv_pc): ?>
  <video id="introVideo" autoplay muted playsinline webkit-playsinline preload="auto"
         data-src-hp="<?= htmlspecialchars($iv_hp) ?>" data-src-pc="<?= htmlspecialchars($iv_pc) ?>"></video>
  <?php endif; ?>
  <button id="introSkip" type="button">Lewati</button>
</div>
<script>
(function(){
  var splash = document.getElementById('introSplash');
  if (document.documentElement.getAttribute('data-intro-skip') === '1') { if (splash) splash.remove(); return; }
  var video = document.getElementById('introVideo'), skip = document.getElementById('introSkip'), done = false;
  document.body.classList.add('intro-lock');
  if (video) {
    var pilih = window.innerWidth <= 767 ? video.dataset.srcHp : video.dataset.srcPc;
    if (pilih) video.src = pilih;
  }
  function finish(){
    if (done) return; done = true;
    splash.classList.add('intro-hide');
    document.body.classList.remove('intro-lock');
    setTimeout(function(){ splash.remove(); }, 650);
  }
  if (video && video.getAttribute('src')) {
    video.addEventListener('ended', finish);
    video.addEventListener('error', finish);
    var safety = setTimeout(finish, 8000);
    video.addEventListener('ended', function(){ clearTimeout(safety); });
    var pp = video.play(); if (pp !== undefined) pp.catch(finish);
  } else { finish(); }
  skip.addEventListener('click', finish);
})();
</script>
<script>
// Kembali ke aplikasi/tab yang masih terbuka: halaman memuat ulang sendiri (data terbaru) TANPA memutar intro lagi.
(function(){
  var BATAS = 60000;   // ms: dimuat ulang bila ditinggal lebih dari 1 menit (ubah angka ini bila perlu)
  var hilang = 0;
  document.addEventListener('visibilitychange', function(){
    if (document.hidden) { hilang = Date.now(); return; }
    if (hilang && (Date.now() - hilang) > BATAS && !document.getElementById('introSplash')) { hilang = 0; location.reload(); }
  });
  window.addEventListener('pageshow', function(ev){ if (ev.persisted) location.reload(); });
})();
</script>