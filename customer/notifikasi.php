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

$seen = akun_pref($koneksi, $user_id, 'notif_seen', '');
$notif = akun_notif_list($koneksi, $user_id, 60);
akun_pref_set($koneksi, $user_id, 'notif_seen', date('Y-m-d H:i:s'));   // dibuka = dianggap sudah dibaca
$page_title = 'Notifikasi';
include 'components/head.php';
include 'components/navbar.php';
?>
<div class="mk"><div class="container mk-acc">
  <?php $menu = 'notifikasi'; include 'components/account_nav.php'; ?>
  <div style="min-width:0">
    <?php if ($flash): ?><div class="alert <?= $flash[0] === 'ok' ? 'alert-success' : 'alert-error' ?>"><?= h($flash[1]) ?></div><?php endif; ?>

    <section class="mk-box ak-box" style="padding:8px 0">
      <div class="ak-h" style="padding:16px 24px 12px"><div><h1>Notifikasi</h1></div><a class="mk-link" href="pengaturan_notifikasi.php">Pengaturan</a></div>
      <?php foreach ($notif as $n): $baru = $seen === '' || strcmp($n['t'], $seen) > 0; ?>
        <a class="nt<?= $baru ? ' baru' : '' ?>" href="<?= h($n['link']) ?>">
          <i class="fa-solid <?= h($n['ico']) ?> nt-ic"></i>
          <div style="flex:1;min-width:0"><b><?= h($n['judul']) ?></b><span><?= h($n['isi']) ?></span><small><?= h(date('d-m-Y H:i', strtotime($n['t']))) ?></small></div>
        </a>
      <?php endforeach; ?>
      <?php if (!$notif): ?><div class="ak-empty"><i class="fa-regular fa-bell"></i>Belum ada notifikasi.</div><?php endif; ?>
    </section>
  </div>
</div></div>
<?php include 'components/footer.php'; ?>
</body>
</html>
