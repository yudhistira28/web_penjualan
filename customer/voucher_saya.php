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

$vouchers = voucher_aktif_list($koneksi, 50);
$page_title = 'Voucher Saya';
include 'components/head.php';
include 'components/navbar.php';
?>
<div class="mk"><div class="container mk-acc">
  <?php $menu = 'voucher'; include 'components/account_nav.php'; ?>
  <div style="min-width:0">
    <?php if ($flash): ?><div class="alert <?= $flash[0] === 'ok' ? 'alert-success' : 'alert-error' ?>"><?= h($flash[1]) ?></div><?php endif; ?>

    <section class="mk-box ak-box">
      <div class="ak-h"><div><h1>Voucher Saya</h1><span class="mk-mut">Salin kode, lalu tempel di kolom voucher saat checkout.</span></div></div>
      <?php foreach ($vouchers as $v): ?>
        <div class="vc">
          <div class="vc-l"><b><?= $v['tipe'] === 'persen' ? h((float) $v['nilai']) . '%' : 'Rp' . h(rp($v['nilai'])) ?></b><span>DISKON</span></div>
          <div class="vc-r">
            <b><?= h($v['code']) ?></b>
            <div class="mk-mut"><?= h($v['deskripsi'] ?: strip_tags(html_entity_decode(voucher_label($v)))) ?></div>
            <small class="mk-mut"><?= (float) $v['min_belanja'] > 0 ? 'Min. belanja Rp' . h(rp($v['min_belanja'])) . ' &middot; ' : '' ?><?= $v['berakhir'] ? 'Berlaku s/d ' . h(date('d-m-Y', strtotime($v['berakhir']))) : 'Tanpa batas waktu' ?><?= (int) $v['kuota'] > 0 ? ' &middot; Sisa ' . max(0, (int) $v['kuota'] - (int) $v['terpakai']) : '' ?></small>
          </div>
          <button type="button" class="mk-btn primary" onclick="vcSalin(this,'<?= h($v['code']) ?>')">Salin</button>
        </div>
      <?php endforeach; ?>
      <?php if (!$vouchers): ?><div class="ak-empty"><i class="fa-solid fa-ticket"></i>Belum ada voucher yang berlaku.</div><?php endif; ?>
      <?php if ($vouchers): ?><div style="padding-top:14px"><a href="cart.php" class="mk-btn">Ke Keranjang</a></div><?php endif; ?>
    </section>
<script>
function vcSalin(b,k){var t=b.textContent;function ok(){b.textContent='Tersalin';setTimeout(function(){b.textContent=t;},1500);}
  if(navigator.clipboard){navigator.clipboard.writeText(k).then(ok,ok);}else{var i=document.createElement('input');i.value=k;document.body.appendChild(i);i.select();try{document.execCommand('copy');}catch(e){}i.remove();ok();}}
</script>
  </div>
</div></div>
<?php include 'components/footer.php'; ?>
</body>
</html>
