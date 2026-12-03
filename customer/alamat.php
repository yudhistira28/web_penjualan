<?php
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';
require_once '../includes/helpers.php';
require_once '../includes/order_helper.php';
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}
ensure_schema($koneksi);
$user_id = (int) $_SESSION['user_id'];
$akun = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT * FROM users WHERE id = $user_id"));
$alamat = mysqli_fetch_all(mysqli_query($koneksi, "SELECT * FROM user_addresses WHERE user_id = $user_id ORDER BY is_default DESC, id DESC"), MYSQLI_ASSOC);
$flash = $_SESSION['flash_a'] ?? null;
unset($_SESSION['flash_a']);

$page_title = 'Buku Alamat';
include 'components/head.php';
include 'components/navbar.php';
?>
<div class="mk"><div class="container mk-acc">
  <?php $menu = 'alamat'; include 'components/account_nav.php'; ?>

  <div style="min-width:0">
    <?php if ($flash): ?><div class="alert <?= $flash[0] === 'ok' ? 'alert-success' : 'alert-error' ?>"><?= h($flash[1]) ?></div><?php endif; ?>

    <section class="mk-box" style="padding:24px 28px">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;border-bottom:1px solid #efefef;padding-bottom:14px;margin-bottom:6px">
        <div><h1 style="font-size:18px;font-family:inherit;font-weight:500">Alamat Saya</h1><span class="mk-mut">Alamat tersimpan dipakai otomatis saat checkout.</span></div>
        <button type="button" class="mk-btn primary" onclick="formAlamat()"><i class="fa-solid fa-plus"></i> Tambah Alamat Baru</button>
      </div>

      <?php foreach ($alamat as $a): ?>
        <div class="al-item">
          <div class="al-body">
            <div><b><?= h($a['nama']) ?></b> <span class="mk-mut">| <?= h($a['telepon']) ?></span></div>
            <div class="mk-mut" style="margin-top:4px;white-space:pre-line"><?= h($a['alamat']) ?></div>
            <div style="margin-top:8px">
              <?php if ($a['label']): ?><span class="al-tag"><?= h($a['label']) ?></span><?php endif; ?>
              <?php if ($a['is_default']): ?><span class="al-tag main">Utama</span><?php endif; ?>
            </div>
          </div>
          <div class="al-act">
            <div>
              <a href="#" class="mk-link" onclick='formAlamat(<?= json_encode(['id' => (int) $a['id'], 'label' => $a['label'], 'nama' => $a['nama'], 'telepon' => $a['telepon'], 'alamat' => $a['alamat']], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>);return false;'>Ubah</a>
              <?php if (!$a['is_default']): ?>
                &nbsp;<form method="POST" action="alamat_aksi.php" style="display:inline" onsubmit="return confirm('Hapus alamat ini?')"><?= csrf_field() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="mk-link" style="background:none;border:0;cursor:pointer;font:inherit">Hapus</button></form>
              <?php endif; ?>
            </div>
            <?php if (!$a['is_default']): ?>
              <form method="POST" action="alamat_aksi.php"><?= csrf_field() ?><input type="hidden" name="aksi" value="utama"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="mk-btn sm">Atur sebagai Utama</button></form>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
      <?php if (!$alamat): ?>
        <div class="mk-empty" style="padding:50px 0"><i class="fa-solid fa-location-dot"></i>Belum ada alamat tersimpan.</div>
      <?php endif; ?>
    </section>
  </div>
</div></div>

<div class="modal" id="modalAlamat">
  <div class="modal-box">
    <div class="modal-head"><div><h2 id="maT">Alamat Baru</h2><p>Dipakai saat checkout</p></div><button type="button" class="modal-x" onclick="document.getElementById('modalAlamat').classList.remove('open')">&times;</button></div>
    <form method="POST" action="alamat_aksi.php" class="modal-body">
      <?= csrf_field() ?><input type="hidden" name="aksi" value="simpan"><input type="hidden" name="id" id="a_id" value="0">
      <label class="field"><span>Label (opsional)</span><input class="input" type="text" name="label" id="a_label" maxlength="40" placeholder="Rumah / Kantor"></label>
      <div class="form-2">
        <label class="field"><span>Nama penerima</span><input class="input" type="text" name="nama" id="a_nama" required></label>
        <label class="field"><span>No HP</span><input class="input" type="text" name="telepon" id="a_telp" required inputmode="tel"></label>
      </div>
      <label class="field"><span>Alamat lengkap</span><textarea class="textarea" name="alamat" id="a_alamat" required placeholder="Jalan, RT/RW, kelurahan, kecamatan, kota, kode pos"></textarea></label>
      <div class="modal-actions"><button type="button" class="btn btn-ghost" onclick="document.getElementById('modalAlamat').classList.remove('open')">Batal</button><button class="btn btn-primary">Simpan</button></div>
    </form>
  </div>
</div>
<?php include 'components/footer.php'; ?>
<script>
function formAlamat(d){
  d = d || {};
  document.getElementById('maT').textContent = d.id ? 'Ubah Alamat' : 'Alamat Baru';
  document.getElementById('a_id').value = d.id || 0;
  document.getElementById('a_label').value = d.label || '';
  document.getElementById('a_nama').value = d.nama || <?= json_encode($akun['nama_lengkap'] ?? '') ?>;
  document.getElementById('a_telp').value = d.telepon || <?= json_encode($akun['no_telepon'] ?? '') ?>;
  document.getElementById('a_alamat').value = d.alamat || '';
  document.getElementById('modalAlamat').classList.add('open');
}
</script>
</body>
</html>
