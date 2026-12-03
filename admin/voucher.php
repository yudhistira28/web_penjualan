<?php
require_once __DIR__ . '/../includes/session.php';
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../auth/login.php?area=admin");
    exit();
}
require_once '../config/koneksi.php';
require_once '../includes/helpers.php';
require_once '../includes/order_helper.php';
ensure_schema($koneksi);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';
    $id   = (int) ($_POST['id'] ?? 0);

    if ($aksi === 'simpan' && csrf_ok($_POST['csrf'] ?? '')) {
        $kode  = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', $_POST['code'] ?? ''));
        $desk  = mb_substr(trim($_POST['deskripsi'] ?? ''), 0, 160);
        $tipe  = ($_POST['tipe'] ?? '') === 'nominal' ? 'nominal' : 'persen';
        $nilai = max(0, (float) ($_POST['nilai'] ?? 0));
        if ($tipe === 'persen') { $nilai = min(100, $nilai); }
        $min   = max(0, (float) ($_POST['min_belanja'] ?? 0));
        $maks  = max(0, (float) ($_POST['maks_diskon'] ?? 0));
        $kuota = max(0, (int) ($_POST['kuota'] ?? 0));
        $mulai = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['mulai'] ?? '') ? $_POST['mulai'] : null;
        $akhir = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['berakhir'] ?? '') ? $_POST['berakhir'] : null;
        $aktif = isset($_POST['aktif']) ? 1 : 0;

        if ($kode === '' || $nilai <= 0) {
            $_SESSION['flash'] = ['err', 'Kode dan nilai voucher wajib diisi.'];
        } else {
            $dup = mysqli_prepare($koneksi, "SELECT id FROM vouchers WHERE code = ? AND id <> ? LIMIT 1");
            mysqli_stmt_bind_param($dup, "si", $kode, $id);
            mysqli_stmt_execute($dup);
            mysqli_stmt_store_result($dup);
            $ada = mysqli_stmt_num_rows($dup) > 0;
            mysqli_stmt_close($dup);
            if ($ada) {
                $_SESSION['flash'] = ['err', "Kode $kode sudah dipakai voucher lain."];
            } elseif ($id > 0) {
                $st = mysqli_prepare($koneksi, "UPDATE vouchers SET code=?, deskripsi=?, tipe=?, nilai=?, min_belanja=?, maks_diskon=?, kuota=?, mulai=?, berakhir=?, aktif=? WHERE id=?");
                mysqli_stmt_bind_param($st, "sssdddissii", $kode, $desk, $tipe, $nilai, $min, $maks, $kuota, $mulai, $akhir, $aktif, $id);
                mysqli_stmt_execute($st); mysqli_stmt_close($st);
                $_SESSION['flash'] = ['ok', "Voucher $kode diperbarui."];
            } else {
                $st = mysqli_prepare($koneksi, "INSERT INTO vouchers (code, deskripsi, tipe, nilai, min_belanja, maks_diskon, kuota, mulai, berakhir, aktif) VALUES (?,?,?,?,?,?,?,?,?,?)");
                mysqli_stmt_bind_param($st, "sssdddissi", $kode, $desk, $tipe, $nilai, $min, $maks, $kuota, $mulai, $akhir, $aktif);
                mysqli_stmt_execute($st); mysqli_stmt_close($st);
                $_SESSION['flash'] = ['ok', "Voucher $kode dibuat."];
            }
        }
    } elseif ($aksi === 'toggle' && csrf_ok($_POST['csrf'] ?? '')) {
        mysqli_query($koneksi, "UPDATE vouchers SET aktif = 1 - aktif WHERE id = $id");
        $_SESSION['flash'] = ['ok', 'Status voucher diubah.'];
    } elseif ($aksi === 'hapus' && csrf_ok($_POST['csrf'] ?? '')) {
        mysqli_query($koneksi, "DELETE FROM vouchers WHERE id = $id");
        $_SESSION['flash'] = ['ok', 'Voucher dihapus.'];
    }
    header("Location: voucher.php");
    exit();
}

$page_title = 'Voucher';
include 'components/layout_top.php';
$rows = mysqli_fetch_all(mysqli_query($koneksi, "SELECT * FROM vouchers ORDER BY aktif DESC, id DESC"), MYSQLI_ASSOC);
$hari = date('Y-m-d');
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
?>
<div class="ad-head">
  <div><h1>Voucher & promo</h1><p>Buat kode diskon yang bisa dipakai pelanggan saat checkout. Voucher aktif tampil di halaman produk dan keranjang.</p></div>
  <div class="acts"><button type="button" class="btn btn-primary" onclick="bukaForm()"><i class="fa-solid fa-plus"></i> Buat voucher</button></div>
</div>

<div class="panel">
  <div class="tbl-wrap">
    <table class="tbl">
      <thead><tr><th>Kode</th><th>Potongan</th><th>Syarat</th><th>Masa berlaku</th><th class="t-center">Terpakai</th><th class="t-center">Status</th><th class="t-center">Aksi</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $v):
        $kad = $v['berakhir'] && $hari > $v['berakhir'];
        $blm = $v['mulai'] && $hari < $v['mulai'];
        $habis = (int) $v['kuota'] > 0 && (int) $v['terpakai'] >= (int) $v['kuota'];
        if (!$v['aktif']) { $sl = 'Nonaktif'; $sc = ''; }
        elseif ($kad) { $sl = 'Kedaluwarsa'; $sc = 'chip-red'; }
        elseif ($habis) { $sl = 'Kuota habis'; $sc = 'chip-amber'; }
        elseif ($blm) { $sl = 'Belum mulai'; $sc = 'chip-blue'; }
        else { $sl = 'Aktif'; $sc = 'chip-green'; }
        $data = ['id' => (int) $v['id'], 'code' => $v['code'], 'deskripsi' => $v['deskripsi'], 'tipe' => $v['tipe'], 'nilai' => (float) $v['nilai'], 'min' => (float) $v['min_belanja'], 'maks' => (float) $v['maks_diskon'], 'kuota' => (int) $v['kuota'], 'mulai' => $v['mulai'], 'akhir' => $v['berakhir'], 'aktif' => (int) $v['aktif']];
      ?>
        <tr>
          <td><b style="font-family:var(--font-d);font-size:16px;letter-spacing:.5px;color:var(--primary)"><?= h($v['code']) ?></b><?= $v['deskripsi'] ? '<div class="muted" style="font-size:12px">' . h($v['deskripsi']) . '</div>' : '' ?></td>
          <td><b><?= $v['tipe'] === 'persen' ? (float) $v['nilai'] . '%' : 'Rp ' . rp($v['nilai']) ?></b><?= ($v['tipe'] === 'persen' && (float) $v['maks_diskon'] > 0) ? '<div class="muted" style="font-size:12px">maks. Rp ' . rp($v['maks_diskon']) . '</div>' : '' ?></td>
          <td><?= (float) $v['min_belanja'] > 0 ? 'Min. belanja Rp ' . rp($v['min_belanja']) : '<span class="muted">Tanpa minimum</span>' ?><div class="muted" style="font-size:12px">1x per pelanggan</div></td>
          <td style="font-size:13px"><?= $v['mulai'] ? h(date('d M Y', strtotime($v['mulai']))) : 'Sekarang' ?> &ndash; <?= $v['berakhir'] ? h(date('d M Y', strtotime($v['berakhir']))) : 'Tanpa batas' ?></td>
          <td class="t-center"><b><?= (int) $v['terpakai'] ?></b><span class="muted"> / <?= (int) $v['kuota'] > 0 ? (int) $v['kuota'] : '&infin;' ?></span></td>
          <td class="t-center"><span class="chip <?= $sc ?>"><?= $sl ?></span></td>
          <td><div class="row-acts">
            <button type="button" class="btn btn-ghost btn-sm" onclick='bukaForm(<?= json_encode($data, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'><i class="fa-solid fa-pen"></i></button>
            <form method="POST" style="margin:0"><?= csrf_field() ?><input type="hidden" name="aksi" value="toggle"><input type="hidden" name="id" value="<?= (int) $v['id'] ?>"><button class="btn btn-ghost btn-sm" title="Aktif/nonaktifkan"><i class="fa-solid fa-power-off"></i></button></form>
            <form method="POST" style="margin:0" onsubmit="return confirm('Hapus voucher <?= h($v['code']) ?>?')"><?= csrf_field() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= (int) $v['id'] ?>"><button class="btn btn-danger btn-sm"><i class="fa-solid fa-trash"></i></button></form>
          </div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="7" class="t-center muted" style="padding:40px">Belum ada voucher. Klik <b>Buat voucher</b> untuk memulai.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="modal" id="modal">
  <div class="modal-box">
    <div class="modal-head"><div><h2 id="mt">Buat voucher</h2><p>Diskon yang dipakai di halaman checkout</p></div><button type="button" class="modal-x" onclick="tutup()" aria-label="Tutup">&times;</button></div>
    <form method="POST" class="modal-body">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="simpan"><input type="hidden" name="id" id="v_id" value="0">
      <div class="form-2">
        <label class="field"><span>Kode voucher</span><input class="input" type="text" name="code" id="v_code" maxlength="40" required placeholder="HEMAT10" style="text-transform:uppercase"></label>
        <label class="field"><span>Jenis potongan</span><select class="select" name="tipe" id="v_tipe" onchange="ubahTipe()"><option value="persen">Persen (%)</option><option value="nominal">Nominal (Rp)</option></select></label>
      </div>
      <label class="field"><span>Deskripsi singkat</span><input class="input" type="text" name="deskripsi" id="v_desk" maxlength="160" placeholder="mis. Diskon pembukaan toko"></label>
      <div class="form-2">
        <label class="field"><span id="lblNilai">Nilai diskon (%)</span><input class="input" type="number" name="nilai" id="v_nilai" min="0" step="any" required></label>
        <label class="field" id="fMaks"><span>Maks. potongan (Rp, 0 = bebas)</span><input class="input" type="number" name="maks_diskon" id="v_maks" min="0" value="0"></label>
      </div>
      <div class="form-2">
        <label class="field"><span>Minimal belanja (Rp)</span><input class="input" type="number" name="min_belanja" id="v_min" min="0" value="0"></label>
        <label class="field"><span>Kuota pemakaian (0 = tanpa batas)</span><input class="input" type="number" name="kuota" id="v_kuota" min="0" value="0"></label>
      </div>
      <div class="form-2">
        <label class="field"><span>Mulai berlaku</span><input class="input" type="date" name="mulai" id="v_mulai"></label>
        <label class="field"><span>Berakhir</span><input class="input" type="date" name="berakhir" id="v_akhir"></label>
      </div>
      <label class="ckrow" style="margin-bottom:14px"><input type="checkbox" name="aktif" id="v_aktif" value="1" checked> Voucher aktif</label>
      <div class="modal-actions"><button type="button" class="btn btn-ghost" onclick="tutup()">Batal</button><button type="submit" class="btn btn-primary">Simpan</button></div>
    </form>
  </div>
</div>

<script>
var modal = document.getElementById('modal');
function tutup(){ modal.classList.remove('open'); }
function ubahTipe(){
  var p = document.getElementById('v_tipe').value === 'persen';
  document.getElementById('lblNilai').textContent = p ? 'Nilai diskon (%)' : 'Nilai potongan (Rp)';
  document.getElementById('fMaks').style.display = p ? '' : 'none';
}
function bukaForm(d){
  d = d || {};
  document.getElementById('mt').textContent = d.id ? 'Edit voucher' : 'Buat voucher';
  document.getElementById('v_id').value = d.id || 0;
  document.getElementById('v_code').value = d.code || '';
  document.getElementById('v_desk').value = d.deskripsi || '';
  document.getElementById('v_tipe').value = d.tipe || 'persen';
  document.getElementById('v_nilai').value = d.nilai || '';
  document.getElementById('v_maks').value = d.maks || 0;
  document.getElementById('v_min').value = d.min || 0;
  document.getElementById('v_kuota').value = d.kuota || 0;
  document.getElementById('v_mulai').value = d.mulai || '';
  document.getElementById('v_akhir').value = d.akhir || '';
  document.getElementById('v_aktif').checked = d.id ? !!d.aktif : true;
  ubahTipe();
  modal.classList.add('open');
}
modal.addEventListener('click', function(e){ if (e.target === modal) tutup(); });
<?php if ($flash): ?>Swal.fire({icon:<?= json_encode($flash[0] === 'ok' ? 'success' : 'error') ?>, title:<?= json_encode($flash[0] === 'ok' ? 'Berhasil' : 'Gagal') ?>, text:<?= json_encode($flash[1]) ?>, timer:2400, showConfirmButton:false});<?php endif; ?>
</script>
<?php include 'components/layout_bottom.php'; ?>
