<?php
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';
require_once __DIR__ . '/../includes/helpers.php';

// =======================
// CSRF TOKEN
// =======================
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// =======================
// REDIRECT ROLE
// =======================
// ?area=admin : dibuka dari halaman admin. Yang dicek sesi ADMIN, bukan sesi customer, supaya pemilik
// tetap bisa masuk ke admin walau di browser yang sama ada customer yang sedang login.
$areaAdmin = (($_GET['area'] ?? $_POST['area'] ?? '') === 'admin');
if ($areaAdmin) {
    if (auth_peek_admin_session()) {
        header("Location: ../admin/index.php");
        exit();
    }
} elseif (isset($_SESSION['user_id'])) {

    $role = $_SESSION['role'];

    switch($role){

        case 'admin':
            header("Location: ../admin/index.php");
            break;

        case 'user':
            header("Location: ../user/index.php");
            break;

        case 'customer':
            header("Location: " . (session_last_page() ?: "../customer/index.php"));
            break;

        default:
            session_destroy();
            header("Location: login.php");
    }

    exit();
}

$error = $_SESSION['login_error'] ?? '';
unset($_SESSION['login_error']);

// =======================
// LOGIN PROCESS
// =======================
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        die("CSRF tidak valid!");
    }

    $username = trim($_POST['username'] ?? '');   // boleh username, email, atau no. HP
    $password = trim($_POST['password'] ?? '');

    // kode captcha: sekali pakai, huruf besar/kecil dibedakan
    $captchaBenar = (string) ($_SESSION['captcha_code'] ?? '');
    $captchaIsi   = trim((string) ($_POST['captcha'] ?? ''));
    unset($_SESSION['captcha_code']);

    if (!$username || !$password || $captchaIsi === '') {

        $error = "Semua field wajib diisi!";

    } elseif ($captchaBenar === '' || !hash_equals($captchaBenar, $captchaIsi)) {

        $error = "Kode captcha salah! Silakan coba lagi.";

    } else {

        // username diprioritaskan, lalu email, lalu no. telepon
        $stmt = mysqli_prepare($koneksi, "
            SELECT * FROM users
            WHERE username = ? OR email = ? OR no_telepon = ?
            ORDER BY (username = ?) DESC, (email = ?) DESC
            LIMIT 1
        ");
        mysqli_stmt_bind_param($stmt, "sssss", $username, $username, $username, $username, $username);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        $user   = mysqli_fetch_assoc($result);

        // kolom penjaga login (dibuat otomatis sekali)
        require_once __DIR__ . '/../includes/schema.php';
        if (empty($_SESSION['lock_cols'])) {
            db_add_col($koneksi, 'users', 'failed_login_attempts', "INT NOT NULL DEFAULT 0");
            db_add_col($koneksi, 'users', 'locked_until',          "DATETIME DEFAULT NULL");
            db_add_col($koneksi, 'users', 'last_login_at',         "DATETIME DEFAULT NULL");
            $_SESSION['lock_cols'] = 1;
        }

        if ($user && !empty($user['locked_until']) && strtotime((string) $user['locked_until']) > time()) {

            // akun dikunci sementara setelah 5x salah password (sama seperti di WMS)
            $menit = max(1, (int) ceil((strtotime((string) $user['locked_until']) - time()) / 60));
            $error = "Terlalu banyak percobaan gagal. Coba lagi dalam {$menit} menit.";

        } elseif ($user && password_verify($password, (string) $user['password'])) {

            $uid = (int) $user['id'];
            mysqli_query($koneksi, "UPDATE users SET failed_login_attempts = 0, locked_until = NULL, last_login_at = NOW() WHERE id = $uid");

            if ($user['role'] === 'admin') {
                auth_admin_session_begin();   // admin: sesi terpisah (sesi customer di browser ini tidak ikut berubah)
            } else {
                session_mark_login();         // catat waktu login + ganti ID sesi
            }
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['name'] = $user['name'] ?? $user['username'];
            $_SESSION['role'] = $user['role'];

            switch ($user['role']) {

                case 'admin':
                    header("Location: ../admin/index.php");
                    break;

                case 'user':
                    header("Location: ../user/index.php");
                    break;

                case 'customer':
                    // customer: perangkat ini diingat -> tetap login (standby di dashboard) sampai 30 hari tidak dibuka
                    auth_remember_issue($koneksi, $uid);
                    header("Location: ../customer/index.php");
                    break;

                default:
                    $_SESSION = [];
                    $error = "Role tidak dikenali!";
            }

            if ($error === '') {
                exit();
            }

        } else {

            // pesan sengaja disamakan agar orang luar tidak bisa menebak akun mana yang terdaftar
            $error = "Akun atau password salah!";

            if ($user) {
                $uid   = (int) $user['id'];
                $gagal = (int) ($user['failed_login_attempts'] ?? 0) + 1;
                if ($gagal >= 5) {
                    mysqli_query($koneksi, "UPDATE users SET failed_login_attempts = 0, locked_until = DATE_ADD(NOW(), INTERVAL 5 MINUTE) WHERE id = $uid");
                    $error = "Terlalu banyak percobaan gagal. Akun dikunci 5 menit.";
                } else {
                    mysqli_query($koneksi, "UPDATE users SET failed_login_attempts = $gagal WHERE id = $uid");
                }
            }
        }
    }
}

$sukses = $_SESSION['pesan_sukses'] ?? '';
unset($_SESSION['pesan_sukses']);
$wa = function_exists('setting') ? setting($koneksi, 'whatsapp') : '';
$bgFoto = is_file(__DIR__ . '/../uploads/foto_login.jpg') ? '../uploads/foto_login.jpg?v=' . filemtime(__DIR__ . '/../uploads/foto_login.jpg') : '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Log In - Sport Berkah</title>
<link rel="icon" type="image/png" href="../assets/img/favicon.png?v=2">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;900&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box}
html,body{margin:0}
body{font-family:'Poppins',system-ui,sans-serif;color:#222;min-height:100vh;display:flex;flex-direction:column;background:#fff}
a{text-decoration:none;color:inherit}

/* ===== bar atas putih ===== */
.lg-bar{background:#fff;box-shadow:0 2px 6px rgba(0,0,0,.08);position:relative;z-index:2}
.lg-bar .in{width:min(1100px,calc(100% - 32px));margin:0 auto;height:76px;display:flex;align-items:center;justify-content:space-between;gap:16px}
.lg-brand{display:flex;align-items:center;gap:12px}
.lg-brand img{width:46px;height:46px;border-radius:50%;object-fit:cover;background:#111}
.lg-brand b{font:900 24px/1 'Playfair Display',serif;color:#17120f}
.lg-brand b i{font-style:normal;color:#e8281a}
.lg-brand span{font-size:22px;color:#222;margin-left:10px;padding-left:16px;border-left:1px solid #ddd}
.lg-help{font-size:14px;color:#e8281a}
.lg-help:hover{text-decoration:underline}

/* ===== latar oranye + kartu ===== */
.lg-main{flex:1;position:relative;background:linear-gradient(180deg,#e8281a 0%,#ff5a26 100%);display:flex;align-items:center;padding:40px 0;overflow:hidden}
<?php if ($bgFoto): ?>
.lg-main::before{content:"";position:absolute;inset:0;background:url('<?= h($bgFoto) ?>') center/cover no-repeat;opacity:.22;mix-blend-mode:luminosity}
<?php endif; ?>
.lg-wrap{position:relative;z-index:1;width:min(1100px,calc(100% - 32px));margin:0 auto;display:grid;grid-template-columns:1fr 400px;gap:40px;align-items:center}
.lg-hero{color:#fff}
.lg-hero h1{margin:0 0 14px;font:900 clamp(34px,4vw,52px)/1.1 'Playfair Display',serif;text-shadow:0 4px 24px rgba(0,0,0,.25)}
.lg-hero p{margin:0 0 22px;max-width:440px;font-size:16px;line-height:1.7;opacity:.95}
.lg-hero ul{list-style:none;margin:0;padding:0;display:flex;flex-wrap:wrap;gap:10px}
.lg-hero li{display:inline-flex;align-items:center;gap:8px;padding:8px 16px;border-radius:999px;font-size:13px;font-weight:500;background:rgba(255,255,255,.16);border:1px solid rgba(255,255,255,.3)}

.lg-card{background:#fff;border-radius:4px;box-shadow:0 3px 18px rgba(0,0,0,.22);padding:28px 30px 26px}
.lg-card h2{margin:0 0 22px;font-size:20px;font-weight:500}
.lg-alert{display:flex;gap:9px;align-items:center;margin:0 0 14px;padding:10px 12px;border-radius:3px;font-size:13px}
.lg-alert.err{background:#fff4f4;border:1px solid #ffcdcd;color:#c41d12}
.lg-alert.ok{background:#eefaf1;border:1px solid #c7ecd2;color:#1b7a3a}
.lg-in{width:100%;height:42px;padding:0 12px;border:1px solid #dbdbdb;border-radius:2px;font:14px 'Poppins',sans-serif;color:#222;outline:none;background:#fff;transition:border-color .15s,box-shadow .15s}
.lg-in::placeholder{color:#b5b5b5}
.lg-in:focus{border-color:#777;box-shadow:0 1px 4px rgba(0,0,0,.1)}
.lg-f{margin-bottom:16px}
.lg-pw{position:relative}
.lg-pw .lg-in{padding-right:46px}
.lg-pw button{position:absolute;right:4px;top:50%;transform:translateY(-50%);width:38px;height:34px;border:0;background:transparent;color:#999;cursor:pointer;font-size:15px}
.lg-pw button:hover{color:#e8281a}
.lg-cap{display:flex;align-items:center;gap:10px;margin-bottom:8px}
.lg-cap img{height:44px;width:auto;border-radius:3px;border:1px solid #eee;display:block}
.lg-cap a{font-size:12px;color:#e8281a;text-decoration:underline;white-space:nowrap}
.lg-btn{display:block;width:100%;height:42px;margin-top:6px;border:0;border-radius:2px;background:#e8281a;color:#fff;font:600 14px 'Poppins',sans-serif;letter-spacing:.3px;text-transform:uppercase;cursor:pointer;box-shadow:0 1px 1px rgba(0,0,0,.09);transition:background .15s}
.lg-btn:hover{background:#c91f13}
.lg-lupa{display:block;margin:12px 0 0;font-size:12.5px;color:#05a;text-align:right}
.lg-lupa:hover{text-decoration:underline}
.lg-foot{margin:22px 0 0;text-align:center;font-size:13.5px;color:#999}
.lg-foot a{color:#e8281a;font-weight:600}
.lg-foot a:hover{text-decoration:underline}

@media (max-width:900px){
  .lg-wrap{grid-template-columns:1fr;justify-items:center}
  .lg-hero{display:none}
  .lg-card{width:100%;max-width:420px}
  .lg-main{padding:24px 0}
  .lg-brand span{display:none}
}
</style>
</head>
<body>

<div class="lg-bar">
  <div class="in">
    <a href="../index.php" class="lg-brand">
      <img src="../assets/img/logo.jpg" alt="">
      <b>Sport<i>Berkah</i></b><span>Log In</span>
    </a>
    <?php if ($wa !== ''): ?><a href="<?= h($wa) ?>" target="_blank" rel="noopener" class="lg-help">Butuh bantuan?</a>
    <?php else: ?><a href="../index.php" class="lg-help">Kembali ke beranda</a><?php endif; ?>
  </div>
</div>

<main class="lg-main">
  <div class="lg-wrap">

    <section class="lg-hero">
      <h1>Main total.<br>Barang ori.<br>Harga bersahabat.</h1>
      <p>Belanja renang, sepak bola, basket, bulu tangkis, lari, dan fitness dalam satu tempat.</p>
      <ul>
        <li><i class="fa-solid fa-circle-check"></i> 100% Original</li>
        <li><i class="fa-solid fa-qrcode"></i> Bayar via QRIS</li>
        <li><i class="fa-solid fa-truck-fast"></i> Pesanan bisa dilacak</li>
      </ul>
    </section>

    <section class="lg-card">
      <h2>Log In</h2>

      <?php if ($sukses): ?><div class="lg-alert ok"><i class="fa-solid fa-circle-check"></i> <?= h($sukses) ?></div><?php endif; ?>
      <?php if ($error): ?><div class="lg-alert err"><i class="fa-solid fa-circle-exclamation"></i> <?= h($error) ?></div><?php endif; ?>

      <form method="POST" autocomplete="on">
        <?php if (!empty($areaAdmin)): ?><input type="hidden" name="area" value="admin"><?php endif; ?>
        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
        <div class="lg-f"><input class="lg-in" type="text" name="username" placeholder="No. Handphone/Username/Email" value="<?= h($_POST['username'] ?? '') ?>" required autofocus></div>
        <div class="lg-f lg-pw">
          <input class="lg-in" type="password" name="password" placeholder="Password" required>
          <button type="button" aria-label="Tampilkan password"><i class="fa-regular fa-eye"></i></button>
        </div>
        <div class="lg-cap">
          <img id="capImg" src="captcha.php?t=<?= time() ?>" alt="Kode captcha" width="190" height="58">
          <a href="#" id="capGanti">Ganti</a>
        </div>
        <div class="lg-f"><input class="lg-in" type="text" name="captcha" maxlength="6" autocomplete="off" autocapitalize="off" autocorrect="off" spellcheck="false" placeholder="Ketik 6 karakter pada gambar (huruf besar/kecil berbeda)" required></div>
        <button type="submit" class="lg-btn">Log In</button>
        <?php if ($wa !== ''): ?><a class="lg-lupa" href="<?= h($wa) ?>" target="_blank" rel="noopener">Lupa Password? Hubungi admin</a><?php endif; ?>
      </form>

      <p class="lg-foot">Baru di SportBerkah? <a href="register.php">Daftar</a></p>
    </section>

  </div>
</main>

<script>
document.querySelector('.lg-pw button').addEventListener('click', function(){
  var i = this.parentNode.querySelector('input');
  var show = i.type === 'password';
  i.type = show ? 'text' : 'password';
  this.innerHTML = '<i class="fa-regular ' + (show ? 'fa-eye-slash' : 'fa-eye') + '"></i>';
});
document.getElementById('capGanti').addEventListener('click', function(e){
  e.preventDefault();
  document.getElementById('capImg').src = 'captcha.php?t=' + Date.now();
  var i = document.querySelector('input[name="captcha"]'); if (i) { i.value = ''; i.focus(); }
});
</script>
</body>
</html>