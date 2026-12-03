<?php
/**
 * auth/_layout.php
 * Pembungkus halaman auth: auth_open($judul, $judulKartu, $sub) dan auth_close().
 * Desain baru: panel menyatu (foto + form), CSS mandiri (class au2-*), tidak
 * bergantung pada auth.css untuk tata letak.
 *
 * AUTH_FLIP = true  -> foto di kiri, form di kanan
 * AUTH_FLIP = false -> form di kiri, foto di kanan
 */
require_once __DIR__ . '/../includes/helpers.php';

const AUTH_FLIP = true;

function auth_open($judul, $judulKartu, $sub)
{
    $bg = '../uploads/foto_login.jpg';
    $bg = file_exists(__DIR__ . '/../uploads/foto_login.jpg') ? $bg . '?v=' . filemtime(__DIR__ . '/../uploads/foto_login.jpg') : '';
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($judul) ?> - Sport Berkah Sahabat</title>
<link rel="icon" type="image/png" href="../assets/img/favicon.png?v=2">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;700;900&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= h(asset_v('../', 'assets/css/theme.css')) ?>">
<link rel="stylesheet" href="<?= h(asset_v('../', 'assets/css/store.css')) ?>">
<style>
:root{--au-red:#e2231a;--au-red2:#c4160f;--au-org:#ff8a1f;--au-ink:#17120f;--au-mut:#7b726c}
*{box-sizing:border-box}
html,body{margin:0}
body.au2{font-family:'Poppins',system-ui,sans-serif;color:var(--au-ink);min-height:100vh;display:flex;flex-direction:column;
  background:#fff7f2;position:relative;overflow-x:hidden}
/* latar: blob warna lembut */
body.au2::before,body.au2::after{content:"";position:fixed;z-index:0;border-radius:50%;filter:blur(90px);opacity:.55;pointer-events:none}
body.au2::before{width:520px;height:520px;left:-140px;top:-120px;background:#ffb98a}
body.au2::after{width:560px;height:560px;right:-160px;bottom:-180px;background:#ff8f7a}

.au2-top{position:relative;z-index:2;width:min(1200px,calc(100% - 32px));margin:0 auto;padding:18px 0;display:flex;align-items:center;justify-content:space-between;gap:12px}
.au2-top .sh-logo{display:flex;align-items:center;gap:12px;text-decoration:none;color:inherit}
.au2-top .sh-logo img{width:48px;height:48px;border-radius:50%;object-fit:cover;box-shadow:0 6px 18px rgba(226,35,26,.25);background:#fff}
.au2-top .sh-logo b{display:block;font:900 22px/1 'Playfair Display',serif;letter-spacing:-.2px}
.au2-top .sh-logo b i{font-style:normal;color:var(--au-red)}
.au2-top .sh-logo small{display:block;margin-top:4px;font-size:9.5px;letter-spacing:.22em;text-transform:uppercase;color:var(--au-mut)}
.au2-top .back{display:inline-flex;align-items:center;gap:8px;padding:11px 20px;border-radius:999px;background:rgba(255,255,255,.75);
  backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);color:var(--au-ink);text-decoration:none;font-size:13px;font-weight:500;
  box-shadow:0 4px 18px rgba(0,0,0,.06);transition:transform .2s,box-shadow .2s}
.au2-top .back:hover{transform:translateX(-3px);box-shadow:0 8px 24px rgba(0,0,0,.1)}

.au2-main{position:relative;z-index:1;flex:1;display:flex;align-items:center;padding:8px 0 40px}
.au2-wrap{width:min(1200px,calc(100% - 32px));margin:0 auto;display:grid;grid-template-columns:minmax(0,1.3fr) minmax(360px,1fr);
  min-height:600px;border-radius:32px;overflow:hidden;background:#fff;
  box-shadow:0 30px 80px rgba(150,45,20,.20),0 2px 0 rgba(255,255,255,.8) inset;animation:au2-in .6s cubic-bezier(.2,.8,.2,1) both}
.au2-wrap:not(.au2-flip){grid-template-columns:minmax(360px,1fr) minmax(0,1.3fr)}
.au2-wrap:not(.au2-flip) .au2-hero{order:2}
@keyframes au2-in{from{opacity:0;transform:translateY(22px)}to{opacity:1;transform:none}}

/* ---------- FOTO ---------- */
.au2-hero{position:relative;display:flex;flex-direction:column;justify-content:flex-end;padding:48px;color:#fff;
  background:#2a1a16 center/cover no-repeat;isolation:isolate;overflow:hidden}
.au2-hero::before{content:"";position:absolute;inset:0;z-index:-1;
  background:linear-gradient(180deg,rgba(15,8,6,.15) 0%,rgba(15,8,6,.35) 40%,rgba(15,8,6,.88) 100%),
  linear-gradient(120deg,rgba(226,35,26,.35),transparent 55%)}
.au2-tag{align-self:flex-start;margin-bottom:auto;display:inline-flex;align-items:center;gap:8px;padding:8px 16px;border-radius:999px;
  background:rgba(255,255,255,.16);backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);border:1px solid rgba(255,255,255,.28);font-size:12px;font-weight:500;letter-spacing:.04em}
.au2-tag i{color:#ffb347}
.au2-hero h1{margin:0 0 14px;font:900 clamp(34px,4.1vw,52px)/1.08 'Playfair Display',serif;letter-spacing:-.5px;max-width:620px;text-shadow:0 4px 24px rgba(0,0,0,.35)}
.au2-hero p{margin:0 0 24px;max-width:470px;font-size:15px;line-height:1.7;color:rgba(255,255,255,.88)}
.au2-pts{display:flex;flex-wrap:wrap;gap:10px}
.au2-pts span{display:inline-flex;align-items:center;gap:8px;padding:9px 16px;border-radius:999px;font-size:12.5px;font-weight:600;
  background:rgba(255,255,255,.14);border:1px solid rgba(255,255,255,.22);backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);transition:background .2s,transform .2s}
.au2-pts span:hover{background:rgba(255,255,255,.26);transform:translateY(-2px)}
.au2-pts i{color:#ffb347}

/* ---------- KARTU FORM ---------- */
.au2-card{display:flex;flex-direction:column;justify-content:center;padding:52px 52px;background:#fff;position:relative}
.au2-card::before{content:"";position:absolute;left:0;top:0;right:0;height:5px;background:linear-gradient(90deg,var(--au-red),var(--au-org))}
.au2-card h2{margin:0 0 6px;font:900 34px/1.15 'Playfair Display',serif;letter-spacing:-.3px}
.au2-card .sub{margin:0 0 28px;font-size:14px;color:var(--au-mut)}
.au2-card .field{display:block;margin:0 0 18px}
.au2-card .field>span{display:block;margin-bottom:7px;font-size:13px;font-weight:600}
.au2-card .input{width:100%;padding:15px 18px;border:1.5px solid #ece4de;border-radius:14px;background:#faf6f3;font:500 14px 'Poppins',sans-serif;color:var(--au-ink);
  outline:none;transition:border-color .2s,box-shadow .2s,background .2s}
.au2-card .input::placeholder{color:#b3a9a2;font-weight:400}
.au2-card .input:focus{border-color:var(--au-red);background:#fff;box-shadow:0 0 0 4px rgba(226,35,26,.12)}
.au2-card .input:-webkit-autofill{-webkit-box-shadow:0 0 0 40px #faf6f3 inset;-webkit-text-fill-color:var(--au-ink)}
.au2-card .pw{position:relative}
.au2-card .pw .input{padding-right:52px}
.au2-card .pw button{position:absolute;right:6px;top:50%;transform:translateY(-50%);width:40px;height:40px;border:0;border-radius:10px;background:transparent;color:#9a8f88;cursor:pointer;font-size:15px;transition:color .2s,background .2s}
.au2-card .pw button:hover{color:var(--au-red);background:rgba(226,35,26,.07)}
.au2-card .btn-primary,.au2-card button[type=submit]{display:block;width:100%;margin-top:8px;padding:16px;border:0;border-radius:999px;cursor:pointer;
  font:600 15px 'Poppins',sans-serif;color:#fff;background:linear-gradient(135deg,var(--au-red),var(--au-red2));
  box-shadow:0 14px 30px rgba(226,35,26,.32);transition:transform .2s,box-shadow .2s,filter .2s}
.au2-card .btn-primary:hover,.au2-card button[type=submit]:hover{transform:translateY(-2px);box-shadow:0 18px 38px rgba(226,35,26,.42);filter:brightness(1.05)}
.au2-card .btn-primary:active,.au2-card button[type=submit]:active{transform:translateY(0)}
.au2-card .au-foot{margin:0;text-align:center;font-size:14px;color:#5f5650}
.au2-card .au-foot a{color:var(--au-red);font-weight:600;text-decoration:none}
.au2-card .au-foot a:hover{text-decoration:underline}
.au2-card .alert{display:flex;gap:10px;align-items:center;margin:0 0 18px;padding:12px 16px;border-radius:12px;font-size:13px;font-weight:500}
.au2-card .alert-error{background:#fff0ee;color:#b3170f;border:1px solid #ffd3ce}
.au2-card .alert-success{background:#eefaf1;color:#1b7a3a;border:1px solid #c7ecd2}

/* ---------- HP ---------- */
@media (max-width:900px){
  .au2-wrap,.au2-wrap:not(.au2-flip){grid-template-columns:1fr;min-height:0;border-radius:24px}
  .au2-card{order:1!important;padding:40px 26px 32px}
  .au2-hero,.au2-wrap:not(.au2-flip) .au2-hero{order:2;min-height:440px;padding:28px}
  .au2-card h2{font-size:28px}
}
@media (max-width:480px){
  .au2-top .back span{display:none}
  .au2-top .back{padding:11px 14px}
}
@media (prefers-reduced-motion:reduce){.au2-wrap{animation:none}.au2-top .back,.au2-pts span,.au2-card .btn-primary{transition:none}}
</style>
</head>
<body class="au2">
<div class="au2-top">
  <a href="../index.php" class="sh-logo"><img src="../assets/img/logo.jpg" alt=""><div><b>Sport<i>Berkah</i></b><small>Toko Olahraga</small></div></a>
  <a href="../index.php" class="back"><i class="fa-solid fa-arrow-left"></i> <span>Kembali ke beranda</span></a>
</div>
<main class="au2-main">
<div class="au2-wrap<?= AUTH_FLIP ? ' au2-flip' : '' ?>">
  <section class="au2-hero" style="<?= $bg ? "background-image:url('" . h($bg) . "')" : '' ?>">
    <div class="au2-tag"><i class="fa-solid fa-bolt"></i> Sport Berkah Sahabat</div>
    <h1>Main total. Barang ori. Harga bersahabat.</h1>
    <p>Belanja renang, sepak bola, basket, bulu tangkis, lari, dan fitness dalam satu tempat.</p>
    <div class="au2-pts">
      <span><i class="fa-solid fa-circle-check"></i> 100% Original</span>
      <span><i class="fa-solid fa-qrcode"></i> Bayar via QRIS</span>
      <span><i class="fa-solid fa-truck-fast"></i> Pesanan bisa dilacak</span>
    </div>
  </section>
  <section class="au2-card">
    <h2><?= h($judulKartu) ?></h2>
    <p class="sub"><?= h($sub) ?></p>
<?php
}

function auth_close()
{
    ?>
  </section>
</div>
</main>
<script>
document.querySelectorAll('.pw button').forEach(function(b){
  b.addEventListener('click', function(){
    var i = b.parentNode.querySelector('input');
    var show = i.type === 'password';
    i.type = show ? 'text' : 'password';
    b.innerHTML = '<i class="fa-regular ' + (show ? 'fa-eye-slash' : 'fa-eye') + '"></i>';
  });
});
</script>
</body>
</html>
<?php
}