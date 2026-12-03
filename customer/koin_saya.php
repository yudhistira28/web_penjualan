<?php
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
$user_id = (int) $_SESSION['user_id'];
$akun = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT * FROM users WHERE id = $user_id"));
$flash = $_SESSION['akun_flash'] ?? null; unset($_SESSION['akun_flash']);
$self = basename($_SERVER['SCRIPT_NAME']);
$kirim = function ($t, $m) use ($self) { $_SESSION['akun_flash'] = [$t, $m]; header("Location: $self"); exit(); };

[$koin, $riwayat] = akun_koin($koneksi, $user_id);
$page_title = 'Koin Saya';
include 'components/head.php';
include 'components/navbar.php';
?>
<div class="mk"><div class="container mk-acc">
  <?php $menu = 'koin'; include 'components/account_nav.php'; ?>
  <div style="min-width:0">
    <?php if ($flash): ?><div class="alert <?= $flash[0] === 'ok' ? 'alert-success' : 'alert-error' ?>"><?= h($flash[1]) ?></div><?php endif; ?>

    <section class="mk-box ak-box">
      <div class="kn-top"><i class="fa-solid fa-coins"></i><div><span class="mk-mut">Koin kamu</span><b><?= number_format($koin, 0, ',', '.') ?></b></div></div>
      <p class="mk-mut" style="margin:0 0 6px">Dapatkan <b>1 koin</b> setiap belanja Rp<?= h(rp(KOIN_PER_RP)) ?> pada pesanan yang selesai, dan <b><?= KOIN_ULASAN ?> koin</b> setiap kali menulis ulasan produk. Penukaran koin di checkout belum tersedia.</p>
      <div class="ak-h" style="margin-top:14px"><div><h1 style="font-size:16px">Riwayat Koin</h1></div></div>
      <?php foreach ($riwayat as $r): ?>
        <div class="ak-row"><div style="flex:1;min-width:0"><b><?= h($r['ket']) ?></b><br><small class="mk-mut"><?= h(date('d-m-Y H:i', strtotime($r['t']))) ?></small></div><b style="color:#26aa99">+<?= (int) $r['n'] ?></b></div>
      <?php endforeach; ?>
      <?php if (!$riwayat): ?><div class="ak-empty"><i class="fa-solid fa-coins"></i>Belum ada koin. Selesaikan pesanan atau tulis ulasan untuk mulai mengumpulkan.</div><?php endif; ?>
    </section>
  </div>
</div></div>
<?php include 'components/footer.php'; ?>
</body>
</html>
