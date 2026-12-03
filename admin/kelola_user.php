<?php
require_once __DIR__ . '/../includes/session.php';
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') != 'admin') {
    header("Location: ../auth/login.php?area=admin");
    exit();
}
require_once '../config/koneksi.php';
require_once '../includes/helpers.php';

/* ===== HAPUS USER (AJAX) ===== */
if (isset($_POST['action']) && $_POST['action'] == 'hapus') {
    $id = (int) $_POST['id'];
    mysqli_query($koneksi, "DELETE FROM users WHERE id='$id' AND role!='admin'");
    exit;
}

/* ===== EDIT USER ===== */
if (isset($_POST['action']) && $_POST['action'] == 'edit') {
    $id       = (int) $_POST['id'];
    $nama     = trim($_POST['nama_lengkap']);
    $telp     = trim($_POST['no_telepon']);
    $username = trim($_POST['username']);
    $email    = trim($_POST['email']);
    $role     = in_array($_POST['role'], ['customer', 'user', 'admin']) ? $_POST['role'] : 'customer';
    $password = $_POST['password'] ?? '';

    if ($password != "") {
        // password_hash agar cocok dengan password_verify() di auth/login.php
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $st = mysqli_prepare($koneksi, "UPDATE users SET nama_lengkap=?, name=?, no_telepon=?, username=?, email=?, password=?, role=? WHERE id=?");
        mysqli_stmt_bind_param($st, "sssssssi", $nama, $nama, $telp, $username, $email, $hash, $role, $id);
    } else {
        $st = mysqli_prepare($koneksi, "UPDATE users SET nama_lengkap=?, name=?, no_telepon=?, username=?, email=?, role=? WHERE id=?");
        mysqli_stmt_bind_param($st, "ssssssi", $nama, $nama, $telp, $username, $email, $role, $id);
    }
    mysqli_stmt_execute($st);
    header("Location: kelola_user.php");
    exit;
}

$page_title = 'Kelola User';
include 'components/layout_top.php';

$users = mysqli_fetch_all(mysqli_query($koneksi, "
    SELECT u.*,
      (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.id) AS jml_order,
      (SELECT COALESCE(SUM(o.total), 0) FROM orders o WHERE o.user_id = u.id AND o.status = 'selesai') AS belanja
    FROM users u WHERE u.role != 'admin' ORDER BY u.id DESC
"), MYSQLI_ASSOC);
?>
<div class="ad-head">
  <div><h1>Kelola user</h1><p>Atur data customer dan akses pengguna.</p></div>
  <div class="acts"><span class="chip chip-orange" style="height:36px;font-size:14px;padding:0 16px"><i class="fa-solid fa-users"></i> <?= count($users) ?> user</span></div>
</div>

<style>
#tblUser{width:100%;table-layout:auto}
#tblUser th,#tblUser td{padding-left:12px;padding-right:12px}
#tblUser .ku-k{display:flex;flex-direction:column;gap:3px;font-size:13px;min-width:0}
#tblUser .ku-k span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:230px}
#tblUser .ku-k i{width:14px;color:var(--ink-3);font-size:11px}
#tblUser .pbox{min-width:0}
#tblUser .row-acts{display:flex;gap:6px;justify-content:center;flex-wrap:nowrap}
#tblUser .row-acts .btn{padding-left:11px;padding-right:11px}
#tblUser .chip{white-space:nowrap}
@media(max-width:1280px){#tblUser .ku-t{display:none}#tblUser .row-acts .btn{width:34px;padding:0;justify-content:center}}
@media(max-width:760px){#tblUser th:nth-child(2),#tblUser td:nth-child(2){display:none}}
</style>
<div class="panel">
  <div class="tb">
    <div class="search"><i class="fa-solid fa-magnifying-glass"></i><input class="input" id="cariUser" type="search" placeholder="Cari nama, username, atau email..."></div>
  </div>
  <div class="tbl-wrap">
    <table class="tbl" id="tblUser">
      <thead><tr><th>User</th><th>Kontak</th><th class="t-center">Pesanan</th><th class="t-center">Total belanja</th><th class="t-center">Role</th><th class="t-center">Aksi</th></tr></thead>
      <tbody>
      <?php foreach ($users as $u): $nm = $u['nama_lengkap'] ?: ($u['name'] ?: $u['username']); ?>
        <tr data-cari="<?= h(strtolower($nm . ' ' . $u['username'] . ' ' . $u['email'])) ?>">
          <td><div class="pbox" style="cursor:pointer" onclick="lihatProfil(<?= (int) $u['id'] ?>)" title="Lihat profil"><span class="avatar"><?= h(strtoupper(substr($nm, 0, 1))) ?></span><div><b><?= h($nm) ?></b><small>@<?= h($u['username']) ?> &middot; ID #<?= (int) $u['id'] ?></small></div></div></td>
          <td><div class="ku-k"><span><i class="fa-solid fa-envelope"></i> <?= h($u['email'] ?: '-') ?></span><span><i class="fa-solid fa-phone"></i> <?= h($u['no_telepon'] ?: '-') ?></span></div></td>
          <td class="t-center"><a href="orders.php?q=<?= urlencode($nm) ?>" class="chip chip-orange"><?= (int) $u['jml_order'] ?> pesanan</a></td>
          <td class="t-center"><b>Rp <?= rp($u['belanja']) ?></b></td>
          <td class="t-center"><span class="chip <?= $u['role'] == 'admin' ? 'chip-blue' : 'chip-green' ?>"><?= h(ucfirst($u['role'])) ?></span></td>
          <td>
            <div class="row-acts">
              <button type="button" class="btn btn-ghost btn-sm" onclick="lihatProfil(<?= (int) $u['id'] ?>)"><i class="fa-solid fa-eye"></i><span class="ku-t">Profil</span></button>
              <button type="button" class="btn btn-ghost btn-sm" onclick='editUser(<?= json_encode([
                  "id" => (int) $u["id"], "nama" => $nm, "telp" => $u["no_telepon"], "username" => $u["username"],
                  "email" => $u["email"], "role" => $u["role"]
              ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'><i class="fa-solid fa-pen"></i><span class="ku-t">Edit</span></button>
              <button type="button" class="btn btn-danger btn-sm" onclick='hapusUser(<?= (int) $u["id"] ?>, <?= json_encode($nm, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'><i class="fa-solid fa-trash"></i><span class="ku-t">Hapus</span></button>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$users): ?><tr><td colspan="6" class="t-center muted" style="padding:40px">Belum ada user</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- MODAL PROFIL -->
<div class="modal" id="modalProfil">
  <div class="modal-box wide">
    <div class="modal-head"><div><h2>Profil customer</h2><p>Semua informasi customer dalam satu tampilan</p></div><button type="button" class="modal-x" onclick="closeProfil()" aria-label="Tutup">&times;</button></div>
    <div class="modal-body" id="isiProfil"></div>
  </div>
</div>

<!-- MODAL -->
<div class="modal" id="modal">
  <div class="modal-box">
    <div class="modal-head">
      <div><h2>Edit user</h2><p>Update informasi pengguna toko</p></div>
      <button type="button" class="modal-x" onclick="closeModal()" aria-label="Tutup">&times;</button>
    </div>
    <form method="POST" class="modal-body">
      <input type="hidden" name="id" id="id">
      <input type="hidden" name="action" value="edit">
      <label class="field"><span>Nama lengkap</span><input class="input" type="text" name="nama_lengkap" id="nama_lengkap" required></label>
      <div class="form-2">
        <label class="field"><span>Nomor telepon</span><input class="input" type="text" name="no_telepon" id="no_telepon"></label>
        <label class="field"><span>Username</span><input class="input" type="text" name="username" id="username" required></label>
      </div>
      <label class="field"><span>Email</span><input class="input" type="email" name="email" id="email" required></label>
      <div class="form-2">
        <label class="field"><span>Password baru</span><input class="input" type="password" name="password" placeholder="Kosongkan jika tidak diganti"></label>
        <label class="field"><span>Role</span>
          <select class="select" name="role" id="role"><option value="customer">Customer</option><option value="user">User</option><option value="admin">Admin</option></select>
        </label>
      </div>
      <div class="modal-actions">
        <button type="button" class="btn btn-ghost" onclick="closeModal()">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan</button>
      </div>
    </form>
  </div>
</div>

<script>
var modal = document.getElementById('modal');
function closeModal(){ modal.classList.remove('open'); }
var modalProfil = document.getElementById('modalProfil');
function closeProfil(){ modalProfil.classList.remove('open'); }
function lihatProfil(id){
  modalProfil.classList.add('open');
  var box = document.getElementById('isiProfil');
  box.innerHTML = '<div class="empty" style="padding:30px">Memuat...</div>';
  fetch('profil_user.php?id=' + id).then(function(r){ return r.text(); })
    .then(function(t){ box.innerHTML = t; })
    .catch(function(){ box.innerHTML = '<div class="empty" style="color:var(--red)">Gagal memuat profil</div>'; });
}
modalProfil.addEventListener('click', function(e){ if (e.target === modalProfil) closeProfil(); });
document.addEventListener('keydown', function(e){ if (e.key === 'Escape') closeProfil(); });
function editUser(d){
  modal.classList.add('open');
  document.getElementById('id').value = d.id;
  document.getElementById('nama_lengkap').value = d.nama || '';
  document.getElementById('no_telepon').value = d.telp || '';
  document.getElementById('username').value = d.username || '';
  document.getElementById('email').value = d.email || '';
  document.getElementById('role').value = d.role || 'customer';
}
function hapusUser(id, nama){
  Swal.fire({
    title: 'Hapus user?', text: 'User "' + nama + '" akan dihapus!', icon: 'warning',
    showCancelButton: true, confirmButtonColor: '#D93025', cancelButtonColor: '#8A8A8A',
    confirmButtonText: 'Hapus', cancelButtonText: 'Batal'
  }).then(function(r){
    if (!r.isConfirmed) return;
    fetch('', { method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: 'action=hapus&id=' + id })
      .then(function(){
        Swal.fire({icon:'success', title:'Berhasil', text:'User berhasil dihapus', timer:1300, showConfirmButton:false});
        setTimeout(function(){ location.reload(); }, 1300);
      });
  });
}
(function(){
  var cari = document.getElementById('cariUser');
  var rows = document.querySelectorAll('#tblUser tbody tr[data-cari]');
  cari.addEventListener('input', function(){
    var q = cari.value.trim().toLowerCase();
    rows.forEach(function(r){ r.style.display = r.dataset.cari.indexOf(q) !== -1 ? '' : 'none'; });
  });
})();
modal.addEventListener('click', function(e){ if (e.target === modal) closeModal(); });
</script>
<?php include 'components/layout_bottom.php'; ?>
