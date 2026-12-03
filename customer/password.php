<?php
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';
require_once '../includes/helpers.php';
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}
$id = (int) $_SESSION['user_id'];
$flash = '';
$flash_err = '';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$akun = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT * FROM users WHERE id='$id'"));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // login.php memangkas spasi di password, jadi di sini disamakan
    $lama  = trim($_POST['lama'] ?? '');
    $baru  = trim($_POST['baru'] ?? '');
    $ulang = trim($_POST['ulang'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $flash_err = 'Sesi tidak valid, muat ulang halaman.';
    } elseif (!password_verify($lama, (string) $akun['password'])) {
        $flash_err = 'Password saat ini salah.';
    } elseif (strlen($baru) < 6) {
        $flash_err = 'Password baru minimal 6 karakter.';
    } elseif ($baru !== $ulang) {
        $flash_err = 'Konfirmasi password tidak sama.';
    } else {
        $hash = password_hash($baru, PASSWORD_DEFAULT);
        $st = mysqli_prepare($koneksi, "UPDATE users SET password=? WHERE id=?");
        mysqli_stmt_bind_param($st, "si", $hash, $id);
        mysqli_stmt_execute($st);
        session_regenerate_id(true);
        // password berubah -> semua perangkat lain keluar; perangkat ini tetap login
        auth_remember_revoke_all($koneksi, (int) $id);
        auth_remember_issue($koneksi, (int) $id);
        $flash = 'Password berhasil diubah. Perangkat lain otomatis keluar.';
    }
}

$page_title = 'Ubah Password';
include 'components/head.php';
include 'components/navbar.php';
?>
<div class="mk"><div class="container mk-acc">
  <?php $menu = 'password'; include 'components/account_nav.php'; ?>

  <section class="mk-box mk-prof">
    <div class="ttl"><h1>Ubah Password</h1><p>Jangan bagikan password akunmu kepada siapa pun</p></div>
    <?php if ($flash): ?><div class="alert alert-success" style="margin:16px 0 0"><i class="fa-solid fa-circle-check"></i> <?= h($flash) ?></div><?php endif; ?>
    <?php if ($flash_err): ?><div class="alert alert-error" style="margin:16px 0 0"><i class="fa-solid fa-circle-exclamation"></i> <?= h($flash_err) ?></div><?php endif; ?>

    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
      <div class="mk-rows">
        <div class="mk-row"><label for="lama">Password Saat Ini</label><input class="mk-in" id="lama" type="password" name="lama" autocomplete="current-password" required></div>
        <div class="mk-row"><label for="baru">Password Baru</label><input class="mk-in" id="baru" type="password" name="baru" autocomplete="new-password" minlength="6" required></div>
        <div class="mk-row"><label for="ulang">Konfirmasi Password</label><input class="mk-in" id="ulang" type="password" name="ulang" autocomplete="new-password" minlength="6" required></div>
        <div class="mk-row"><span></span><div><button type="submit" class="mk-btn primary">Konfirmasi</button></div></div>
      </div>
    </form>
  </section>
</div></div>
<?php include 'components/footer.php'; ?>
</body>
</html>
