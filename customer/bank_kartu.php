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

$BANK = ['BCA', 'BRI', 'BNI', 'Mandiri', 'BSI', 'CIMB Niaga', 'Permata', 'Danamon', 'Jago', 'SeaBank', 'Lainnya'];
$KARTU = ['Visa', 'Mastercard', 'JCB'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok($_POST['csrf'] ?? '')) { $kirim('err', 'Sesi tidak valid, coba lagi.'); }
    if (isset($_POST['hapus'])) {
        $bid = (int) $_POST['hapus'];
        mysqli_query($koneksi, "DELETE FROM user_banks WHERE id = $bid AND user_id = $user_id");
        $kirim('ok', 'Data dihapus.');
    }
    $jenis = ($_POST['jenis'] ?? '') === 'kartu' ? 'kartu' : 'bank';
    $nama  = (string) ($_POST['nama_bank'] ?? '');
    $atas  = mb_substr(trim((string) ($_POST['atas_nama'] ?? '')), 0, 80);
    $nomor = preg_replace('/\D+/', '', (string) ($_POST['nomor'] ?? ''));
    if (!in_array($nama, $jenis === 'bank' ? $BANK : $KARTU, true)) { $kirim('err', 'Pilih ' . ($jenis === 'bank' ? 'bank' : 'jenis kartu') . '.'); }
    if ($atas === '') { $kirim('err', 'Nama pemilik wajib diisi.'); }
    if ($jenis === 'bank' && (strlen($nomor) < 6 || strlen($nomor) > 20)) { $kirim('err', 'Nomor rekening harus 6-20 digit angka.'); }
    if ($jenis === 'kartu' && strlen($nomor) !== 4) { $kirim('err', 'Isi 4 digit terakhir kartu saja (nomor lengkap tidak disimpan).'); }
    $jml = (int) mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) AS n FROM user_banks WHERE user_id = $user_id"))['n'];
    if ($jml >= 10) { $kirim('err', 'Maksimal 10 data tersimpan.'); }
    $st = mysqli_prepare($koneksi, "INSERT INTO user_banks (user_id, jenis, nama_bank, atas_nama, nomor) VALUES (?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($st, "issss", $user_id, $jenis, $nama, $atas, $nomor);
    mysqli_stmt_execute($st);
    $kirim('ok', $jenis === 'bank' ? 'Rekening bank ditambahkan.' : 'Kartu ditambahkan.');
}
$list = mysqli_fetch_all(mysqli_query($koneksi, "SELECT * FROM user_banks WHERE user_id = $user_id ORDER BY id DESC"), MYSQLI_ASSOC);
$page_title = 'Bank & Kartu';
include 'components/head.php';
include 'components/navbar.php';
?>
<div class="mk"><div class="container mk-acc">
  <?php $menu = 'bank'; include 'components/account_nav.php'; ?>
  <div style="min-width:0">
    <?php if ($flash): ?><div class="alert <?= $flash[0] === 'ok' ? 'alert-success' : 'alert-error' ?>"><?= h($flash[1]) ?></div><?php endif; ?>

    <section class="mk-box ak-box">
      <div class="ak-h"><div><h1>Bank &amp; Kartu</h1><span class="mk-mut">Dipakai untuk pengembalian dana. Nomor kartu lengkap tidak disimpan.</span></div>
        <button type="button" class="mk-btn primary" onclick="document.getElementById('bkForm').classList.toggle('on')"><i class="fa-solid fa-plus"></i> Tambah</button></div>

      <form method="POST" class="ak-form" id="bkForm">
        <?= csrf_field() ?>
        <div class="ak-seg">
          <label><input type="radio" name="jenis" value="bank" checked onchange="bkJenis()"> Rekening Bank</label>
          <label><input type="radio" name="jenis" value="kartu" onchange="bkJenis()"> Kartu Kredit/Debit</label>
        </div>
        <label class="field"><span id="bkLbl">Bank</span>
          <select class="select" name="nama_bank" id="bkNama"><?php foreach ($BANK as $b): ?><option><?= h($b) ?></option><?php endforeach; ?></select></label>
        <label class="field"><span>Nama pemilik</span><input class="input" name="atas_nama" maxlength="80" required value="<?= h($akun['nama_lengkap'] ?? '') ?>"></label>
        <label class="field"><span id="bkNo">Nomor rekening</span><input class="input" name="nomor" inputmode="numeric" maxlength="20" required></label>
        <button type="submit" class="mk-btn primary">Simpan</button>
      </form>

      <?php foreach ($list as $b): $l4 = substr($b['nomor'], -4); ?>
        <div class="ak-row">
          <i class="fa-solid <?= $b['jenis'] === 'bank' ? 'fa-building-columns' : 'fa-credit-card' ?> ak-ic"></i>
          <div style="flex:1;min-width:0"><b><?= h($b['nama_bank']) ?></b> <span class="mk-mut"><?= $b['jenis'] === 'bank' ? 'Rekening' : 'Kartu' ?></span><br>
            <span class="mk-mut"><?= h($b['atas_nama']) ?> &middot; <?= $b['jenis'] === 'bank' ? '&bull;&bull;&bull;&bull; ' : '&bull;&bull;&bull;&bull; &bull;&bull;&bull;&bull; &bull;&bull;&bull;&bull; ' ?><?= h($l4) ?></span></div>
          <form method="POST" onsubmit="return confirm('Hapus data ini?')"><?= csrf_field() ?><button class="mk-btn sm" name="hapus" value="<?= (int) $b['id'] ?>">Hapus</button></form>
        </div>
      <?php endforeach; ?>
      <?php if (!$list): ?><div class="ak-empty"><i class="fa-solid fa-building-columns"></i>Belum ada rekening atau kartu tersimpan.</div><?php endif; ?>
    </section>
<script>
var BK={bank:<?= json_encode($BANK) ?>,kartu:<?= json_encode($KARTU) ?>};
function bkJenis(){var j=document.querySelector('#bkForm [name=jenis]:checked').value,s=document.getElementById('bkNama');
  s.innerHTML=BK[j].map(function(x){return '<option>'+x+'</option>';}).join('');
  document.getElementById('bkLbl').textContent=j==='bank'?'Bank':'Jenis kartu';
  document.getElementById('bkNo').textContent=j==='bank'?'Nomor rekening':'4 digit terakhir kartu';
  var n=document.querySelector('#bkForm [name=nomor]');n.maxLength=j==='bank'?20:4;n.value='';}
</script>
  </div>
</div></div>
<?php include 'components/footer.php'; ?>
</body>
</html>
