<?php
/**
 * includes/intro_splash.php
 * Video intro (hanya di beranda publik). Video HP: assets/intro-loading (1).mp4,
 * video komputer: assets/intro-loading.mp4. Aman kalau salah satu tidak ada.
 */
$iv_hp_file = __DIR__ . '/../assets/intro-loading (1).mp4';
$iv_pc_file = __DIR__ . '/../assets/intro-loading.mp4';
$iv_hp = file_exists($iv_hp_file) ? 'assets/intro-loading (1).mp4?v=' . filemtime($iv_hp_file) : '';
$iv_pc = file_exists($iv_pc_file) ? 'assets/intro-loading.mp4?v=' . filemtime($iv_pc_file) : '';
if (!$iv_hp) { $iv_hp = $iv_pc; }
if (!$iv_pc) { $iv_pc = $iv_hp; }
?>
<script>
// Intro diputar setiap kali beranda dibuka dari awal (ketik alamat / tab baru / bookmark).
// Dilewati hanya kalau pengunjung pindah dari halaman lain di toko ini (mis. klik "Beranda").
// Paksa putar ulang: tambahkan ?intro=1 di alamat.
(function(){
  try {
    var paksa = /[?&]intro=1/.test(location.search);
    var dariDalam = false;
    if (document.referrer) { dariDalam = (new URL(document.referrer).host === location.host); }
    if (!paksa && dariDalam) document.documentElement.setAttribute('data-intro-skip','1');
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
