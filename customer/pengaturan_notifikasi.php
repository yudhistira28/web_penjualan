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

$ITEMS = [
    'notif_pesanan' => ['Update Pesanan', 'Status pesanan, pengiriman, dan pengembalian barang.', '1'],
    'notif_promo'   => ['Promo & Voucher', 'Voucher baru dan penawaran dari toko.', '1'],
];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok($_POST['csrf'] ?? '')) { $kirim('err', 'Sesi tidak valid, coba lagi.'); }
    foreach ($ITEMS as $key => $it) { akun_pref_set($koneksi, $user_id, $key, isset($_POST[$key]) ? '1' : '0'); }
    $kirim('ok', 'Pengaturan notifikasi disimpan.');
}
$page_title = 'Pengaturan Notifikasi';
include 'components/head.php';
include 'components/navbar.php';
?>
<div class="mk"><div class="container mk-acc">
  <?php $menu = 'notifpref'; include 'components/account_nav.php'; ?>
  <div style="min-width:0">
    <?php if ($flash): ?><div class="alert <?= $flash[0] === 'ok' ? 'alert-success' : 'alert-error' ?>"><?= h($flash[1]) ?></div><?php endif; ?>

    <section class="mk-box ak-box">
      <div class="ak-h"><div><h1>Pengaturan Notifikasi</h1><span class="mk-mut">Pilih pemberitahuan yang tampil di halaman Notifikasi.</span></div></div>
      <form method="POST">
        <?= csrf_field() ?>
        <?php foreach ($ITEMS as $key => $it): $on = akun_pref($koneksi, $user_id, $key, $it[2]) === '1'; ?>
          <label class="ak-row ak-sw">
            <div style="flex:1;min-width:0"><b><?= h($it[0]) ?></b><br><span class="mk-mut"><?= h($it[1]) ?></span></div>
            <input type="checkbox" name="<?= h($key) ?>" value="1" <?= $on ? 'checked' : '' ?>><i></i>
          </label>
        <?php endforeach; ?>
        <div style="padding-top:18px"><button type="submit" class="mk-btn primary">Simpan</button></div>
      </form>
    </section>
  </div>
</div></div>
<?php include 'components/footer.php'; ?>
</body>
</html>
