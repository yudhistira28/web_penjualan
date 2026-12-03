<?php
require_once __DIR__ . '/../includes/session.php';
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../auth/login.php?area=admin");
    exit();
}
require_once '../config/koneksi.php';
require_once '../includes/helpers.php';
require_once '../includes/produk_ext.php';
if (!defined('KOIN_ULASAN') && is_file(__DIR__ . '/../includes/akun_helper.php')) { require_once __DIR__ . '/../includes/akun_helper.php'; }
ensure_produk_ext($koneksi);

/* ===== BALAS ULASAN (kosongkan untuk menghapus balasan) ===== */
if (isset($_POST['balas'])) {
    $rid = (int) $_POST['balas'];
    $isi = mb_substr(trim($_POST['reply'] ?? ''), 0, 1000);
    $st = mysqli_prepare($koneksi, "UPDATE product_reviews SET reply = NULLIF(?, ''), replied_at = IF(? = '', NULL, NOW()), created_at = created_at WHERE id = ?");
    mysqli_stmt_bind_param($st, "ssi", $isi, $isi, $rid);
    mysqli_stmt_execute($st);
    $_SESSION['notif'] = $isi === '' ? 'Balasan dihapus.' : 'Balasan disimpan.';
    header("Location: ulasan.php");
    exit();
}

/* ===== SETUJUI / TOLAK (moderasi) ===== */
if (isset($_POST['moderasi'], $_POST['status'])) {
    $rid = (int) $_POST['moderasi'];
    $stt = $_POST['status'] === 'tampil' ? 'tampil' : ($_POST['status'] === 'ditolak' ? 'ditolak' : 'pending');
    $tabel = (($_POST['tabel'] ?? '') === 'kurir') ? 'courier_reviews' : 'product_reviews';
    $st = mysqli_prepare($koneksi, "UPDATE $tabel SET status = ? WHERE id = ?");
    mysqli_stmt_bind_param($st, "si", $stt, $rid);
    mysqli_stmt_execute($st);
    $_SESSION['notif'] = $stt === 'tampil' ? 'Ulasan disetujui dan tampil di halaman produk.' : ($stt === 'ditolak' ? 'Ulasan ditolak (tidak tampil).' : 'Ulasan dikembalikan ke menunggu.');
    header("Location: ulasan.php" . (isset($_GET['s']) ? '?s=' . urlencode($_GET['s']) : ''));
    exit();
}
if (isset($_POST['hapus_kurir'])) {
    mysqli_query($koneksi, "DELETE FROM courier_reviews WHERE id = " . (int) $_POST['hapus_kurir']);
    $_SESSION['notif'] = 'Penilaian kurir dihapus.';
    header("Location: ulasan.php");
    exit();
}

/* ===== HAPUS ULASAN ===== */
if (isset($_POST['hapus'])) {
    $rid = (int) $_POST['hapus'];
    $lama = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT photos FROM product_reviews WHERE id = $rid"));
    hapus_foto_ulasan($lama['photos'] ?? '');
    mysqli_query($koneksi, "DELETE FROM product_reviews WHERE id = $rid");
    mysqli_query($koneksi, "DELETE FROM review_likes WHERE review_id = $rid");
    $_SESSION['notif'] = 'Ulasan dihapus.';
    header("Location: ulasan.php");
    exit();
}

$page_title = 'Ulasan Produk';
include 'components/layout_top.php';

$ulasan = mysqli_fetch_all(mysqli_query($koneksi, "
    SELECT r.*, p.name AS produk, p.image, u.nama_lengkap, u.name, u.username
    FROM product_reviews r
    LEFT JOIN products p ON p.id = r.product_id
    LEFT JOIN users u ON u.id = r.user_id
    ORDER BY r.created_at DESC, r.id DESC
"), MYSQLI_ASSOC);
$kurirList = mysqli_fetch_all(mysqli_query($koneksi, "
    SELECT k.*, u.nama_lengkap, u.name, u.username FROM courier_reviews k LEFT JOIN users u ON u.id = k.user_id
    ORDER BY k.id DESC
"), MYSQLI_ASSOC);
$jmlMenunggu = 0; foreach ($ulasan as $r) { if (($r['status'] ?? 'tampil') === 'pending') { $jmlMenunggu++; } }
foreach ($kurirList as $r) { if ($r['status'] === 'pending') { $jmlMenunggu++; } }
$total = count($ulasan);
$rata = $total ? array_sum(array_column($ulasan, 'rating')) / $total : 0;
$labelStatus = ['pending' => ['Menunggu', 'chip-amber'], 'tampil' => ['Tampil', 'chip-green'], 'ditolak' => ['Ditolak', 'chip-red']];
$notif = $_SESSION['notif'] ?? '';
unset($_SESSION['notif']);
?>
<div class="ad-head">
  <div><h1>Ulasan produk</h1><p>Ulasan dari pembeli masuk ke sini dulu. Setujui agar tampil di detail produk, atau tolak bila tidak pantas. Tiap ulasan produk memberi pelanggan <?= defined('KOIN_ULASAN') ? (int) KOIN_ULASAN : 25 ?> Koin; ulasan yang ditolak membatalkan koinnya.</p></div>
  <div class="acts">
    <?php if ($jmlMenunggu > 0): ?><span class="chip chip-amber" style="height:36px;font-size:14px;padding:0 16px"><?= $jmlMenunggu ?> menunggu persetujuan</span><?php endif; ?>
    <span class="chip chip-orange" style="height:36px;font-size:14px;padding:0 16px"><?= $total ?> ulasan</span>
    <span class="chip" style="height:36px;font-size:14px;padding:0 16px">Rata-rata <?= number_format($rata, 1) ?> ★</span>
  </div>
</div>

<div class="panel">
  <div class="tb">
    <div class="search"><i class="fa-solid fa-magnifying-glass"></i><input class="input" id="cari" type="search" placeholder="Cari produk, pembeli, atau isi ulasan..."></div>
    <select class="select" id="fStatus" style="width:auto;height:40px">
      <option value="">Semua status</option>
      <option value="pending"<?= $jmlMenunggu > 0 ? ' selected' : '' ?>>Menunggu persetujuan</option>
      <option value="tampil">Sudah tampil</option>
      <option value="ditolak">Ditolak</option>
    </select>
    <select class="select" id="fBintang" style="width:auto;height:40px">
      <option value="">Semua bintang</option>
      <?php for ($b = 5; $b >= 1; $b--): ?><option value="<?= $b ?>"><?= $b ?> bintang</option><?php endfor; ?>
    </select>
  </div>
  <div class="tbl-wrap">
    <table class="tbl" id="tbl">
      <thead><tr><th>Produk</th><th>Status</th><th>Pembeli</th><th class="t-center">Rating</th><th>Ulasan</th><th class="t-center">Aksi</th></tr></thead>
      <tbody>
      <?php foreach ($ulasan as $r): $nm = $r['nama_lengkap'] ?: ($r['name'] ?: $r['username']); ?>
        <tr data-cari="<?= h(strtolower($r['produk'] . ' ' . $nm . ' ' . $r['comment'])) ?>" data-bintang="<?= (int) $r['rating'] ?>" data-status="<?= h($r['status'] ?? 'tampil') ?>">
          <td><div class="pbox"><img class="pimg" src="../uploads/<?= h($r['image']) ?>" alt="" onerror="this.onerror=null;this.src='../uploads/no-image.png'"><div><b><?= h($r['produk']) ?></b></div></div></td>
          <td><?php $ls = $labelStatus[$r['status'] ?? 'tampil'] ?? $labelStatus['tampil']; ?><span class="chip <?= $ls[1] ?>"><?= $ls[0] ?></span></td>
          <td><b><?= h($nm) ?></b><div class="muted" style="font-size:12px"><?= h(date('d M Y H:i', strtotime($r['created_at']))) ?></div></td>
          <td class="t-center"><?= stars_html($r['rating']) ?><div style="font-size:12px;font-weight:700"><?= (int) $r['rating'] ?>/5</div></td>
          <td style="max-width:360px;min-width:260px"><?= trim((string) $r['comment']) !== '' ? nl2br(h($r['comment'])) : '<span class="muted">(tanpa komentar)</span>' ?>
            <?php if (!empty($r['photos'])): ?>
              <div style="display:flex;gap:6px;margin-top:8px">
                <?php foreach (explode(',', $r['photos']) as $ft): ?><a href="../uploads/ulasan/<?= h($ft) ?>" target="_blank"><img src="../uploads/ulasan/<?= h($ft) ?>" alt="Foto ulasan" style="width:52px;height:52px;object-fit:cover;border-radius:6px"></a><?php endforeach; ?>
              </div>
            <?php endif; ?>
            <form method="POST" style="margin-top:10px">
              <textarea class="textarea" name="reply" maxlength="1000" style="min-height:60px" placeholder="Tulis balasan penjual..." aria-label="Balasan penjual"><?= h($r['reply'] ?? '') ?></textarea>
              <button type="submit" name="balas" value="<?= (int) $r['id'] ?>" class="btn btn-sm" style="margin-top:6px"><i class="fa-solid fa-reply"></i> Simpan balasan</button>
            </form>
          </td>
          <td><div class="row-acts">
            <?php if (($r['status'] ?? 'tampil') !== 'tampil'): ?>
              <form method="POST"><input type="hidden" name="moderasi" value="<?= (int) $r['id'] ?>"><input type="hidden" name="status" value="tampil"><button class="btn btn-primary btn-sm"><i class="fa-solid fa-check"></i> Setujui</button></form>
            <?php endif; ?>
            <?php if (($r['status'] ?? 'tampil') !== 'ditolak'): ?>
              <form method="POST"><input type="hidden" name="moderasi" value="<?= (int) $r['id'] ?>"><input type="hidden" name="status" value="ditolak"><button class="btn btn-sm"><i class="fa-solid fa-ban"></i> Tolak</button></form>
            <?php endif; ?>
            <button type="button" class="btn btn-danger btn-sm" onclick="hapus(<?= (int) $r['id'] ?>)"><i class="fa-solid fa-trash"></i> Hapus</button></div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$ulasan): ?><tr><td colspan="6" class="t-center muted" style="padding:40px">Belum ada ulasan dari pembeli.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="panel" style="margin-top:20px">
  <div class="tb"><b><i class="fa-solid fa-truck-fast"></i> Penilaian kurir</b><span class="muted" style="font-size:13px">Hanya dilihat admin, untuk evaluasi pengiriman.</span></div>
  <div class="tbl-wrap">
    <table class="tbl">
      <thead><tr><th>Pesanan</th><th>Kurir</th><th>Pembeli</th><th class="t-center">Rating</th><th>Komentar</th><th class="t-center">Aksi</th></tr></thead>
      <tbody>
      <?php foreach ($kurirList as $k): $nm = $k['nama_lengkap'] ?: ($k['name'] ?: $k['username']); ?>
        <tr>
          <td><b>#<?= (int) $k['order_id'] ?></b><div class="muted" style="font-size:12px"><?= h(date('d M Y H:i', strtotime($k['created_at']))) ?></div></td>
          <td><?= h($k['courier'] ?: '-') ?></td>
          <td><?= h($nm) ?></td>
          <td class="t-center"><?= stars_html($k['rating']) ?><div style="font-size:12px;font-weight:700"><?= (int) $k['rating'] ?>/5</div></td>
          <td style="max-width:320px"><?= trim((string) $k['comment']) !== '' ? nl2br(h($k['comment'])) : '<span class="muted">(tanpa komentar)</span>' ?></td>
          <td><div class="row-acts"><form method="POST" onsubmit="return confirm('Hapus penilaian kurir ini?')"><button class="btn btn-danger btn-sm" name="hapus_kurir" value="<?= (int) $k['id'] ?>"><i class="fa-solid fa-trash"></i> Hapus</button></form></div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$kurirList): ?><tr><td colspan="6" class="t-center muted" style="padding:30px">Belum ada penilaian kurir.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
function hapus(id){
  Swal.fire({title:'Hapus ulasan ini?', text:'Ulasan akan dihapus permanen.', icon:'warning', showCancelButton:true,
    confirmButtonColor:'#D6361F', cancelButtonColor:'#6B7596', confirmButtonText:'Hapus', cancelButtonText:'Batal'})
  .then(function(r){
    if (!r.isConfirmed) return;
    var f = document.createElement('form'); f.method = 'POST';
    f.innerHTML = '<input name="hapus" value="' + id + '">';
    document.body.appendChild(f); f.submit();
  });
}
(function(){
  var cari = document.getElementById('cari'), fb = document.getElementById('fBintang'), fs = document.getElementById('fStatus');
  var rows = document.querySelectorAll('#tbl tbody tr[data-cari]');
  function f(){
    var q = cari.value.trim().toLowerCase(), b = fb.value, s = fs.value;
    rows.forEach(function(r){ r.style.display = (r.dataset.cari.indexOf(q) !== -1 && (!b || r.dataset.bintang === b) && (!s || r.dataset.status === s)) ? '' : 'none'; });
  }
  cari.addEventListener('input', f); fb.addEventListener('change', f); fs.addEventListener('change', f); f();
})();
<?php if ($notif): ?>Swal.fire({icon:'success', title:'Berhasil', text:<?= json_encode($notif) ?>, timer:1500, showConfirmButton:false});<?php endif; ?>
</script>
<?php include 'components/layout_bottom.php'; ?>
