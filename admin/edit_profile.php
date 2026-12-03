<?php
require_once __DIR__ . '/../includes/session.php';
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') != 'admin') {
    header("Location: ../auth/login.php?area=admin");
    exit();
}
require_once '../config/koneksi.php';
require_once '../includes/helpers.php';

$id = (int) $_SESSION['user_id'];

/* Pastikan kolom foto_profil ada (auto-migrate, aman dijalankan berkali-kali) */
$cek_kolom = mysqli_query($koneksi, "SHOW COLUMNS FROM users LIKE 'foto_profil'");
if ($cek_kolom && mysqli_num_rows($cek_kolom) == 0) {
    mysqli_query($koneksi, "ALTER TABLE users ADD COLUMN foto_profil VARCHAR(255) DEFAULT NULL");
}

/* ===== PROSES UPDATE PROFIL ===== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama     = trim($_POST['nama_lengkap']);
    $telp     = trim($_POST['no_telepon']);
    $username = trim($_POST['username']);
    $email    = trim($_POST['email']);
    $password = $_POST['password'] ?? '';

    $old = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT foto_profil FROM users WHERE id='$id' LIMIT 1"));
    $foto_lama = $old['foto_profil'] ?? null;
    $foto_baru = $foto_lama;

    if (!empty($_FILES['foto_profil']['name']) && $_FILES['foto_profil']['error'] === UPLOAD_ERR_OK) {
        $target_dir = "../uploads/profile/";
        if (!is_dir($target_dir)) { mkdir($target_dir, 0777, true); }
        $ext = strtolower(pathinfo($_FILES['foto_profil']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'])) {
            $_SESSION['pesan_gagal'] = "Format foto tidak didukung. Gunakan JPG, PNG, WEBP, atau GIF.";
        } else {
            $foto_baru = 'profile_' . $id . '_' . time() . '.' . $ext;
            if (move_uploaded_file($_FILES['foto_profil']['tmp_name'], $target_dir . $foto_baru)) {
                if (!empty($foto_lama) && file_exists($target_dir . $foto_lama)) { @unlink($target_dir . $foto_lama); }
            } else {
                $foto_baru = $foto_lama;
                $_SESSION['pesan_gagal'] = "Gagal mengupload foto. Periksa permission folder uploads/profile.";
            }
        }
    }

    if ($password !== "") {
        // password_hash agar cocok dengan password_verify() di auth/login.php
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $st = mysqli_prepare($koneksi, "UPDATE users SET nama_lengkap=?, name=?, no_telepon=?, username=?, email=?, password=?, foto_profil=? WHERE id=?");
        mysqli_stmt_bind_param($st, "sssssssi", $nama, $nama, $telp, $username, $email, $hash, $foto_baru, $id);
    } else {
        $st = mysqli_prepare($koneksi, "UPDATE users SET nama_lengkap=?, name=?, no_telepon=?, username=?, email=?, foto_profil=? WHERE id=?");
        mysqli_stmt_bind_param($st, "ssssssi", $nama, $nama, $telp, $username, $email, $foto_baru, $id);
    }
    mysqli_stmt_execute($st);

    $_SESSION['name'] = $nama;
    if (!isset($_SESSION['pesan_gagal'])) { $_SESSION['notif'] = "Profil berhasil diperbarui."; }
    header("Location: edit_profile.php");
    exit();
}

$page_title = 'Edit Profil';
include 'components/layout_top.php';

$user = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT * FROM users WHERE id='$id' LIMIT 1"));
$foto_url = (!empty($user['foto_profil']) && file_exists("../uploads/profile/" . $user['foto_profil'])) ? "../uploads/profile/" . $user['foto_profil'] : null;
$notif = $_SESSION['notif'] ?? '';
$gagal = $_SESSION['pesan_gagal'] ?? '';
unset($_SESSION['notif'], $_SESSION['pesan_gagal']);
?>
<div class="ad-head"><div><h1>Edit profil</h1><p>Perbarui foto profil dan informasi akun administrator.</p></div></div>

<div class="panel" style="max-width:760px">
  <form method="POST" enctype="multipart/form-data" class="panel-b" style="padding:28px">
    <div class="prof-photo">
      <div class="pv" id="pv"><?php if ($foto_url): ?><img src="<?= h($foto_url) ?>" alt="" id="pvImg"><?php else: ?><span id="pvInit"><?= h(strtoupper(substr($user['nama_lengkap'] ?? 'A', 0, 1))) ?></span><?php endif; ?></div>
      <div>
        <label class="btn btn-ghost btn-sm" style="cursor:pointer"><i class="fa-solid fa-camera"></i> Ganti foto
          <input type="file" name="foto_profil" accept=".jpg,.jpeg,.png,.webp,.gif" style="display:none" onchange="previewFoto(event)"></label>
        <p class="muted" style="font-size:12px;margin-top:8px">JPG, PNG, WEBP, atau GIF.</p>
      </div>
    </div>

    <div class="form-2">
      <label class="field"><span>Nama lengkap</span><input class="input" type="text" name="nama_lengkap" required value="<?= h($user['nama_lengkap'] ?? '') ?>"></label>
      <label class="field"><span>Username</span><input class="input" type="text" name="username" required value="<?= h($user['username'] ?? '') ?>"></label>
      <label class="field"><span>Email</span><input class="input" type="email" name="email" required value="<?= h($user['email'] ?? '') ?>"></label>
      <label class="field"><span>No. telepon</span><input class="input" type="text" name="no_telepon" value="<?= h($user['no_telepon'] ?? '') ?>"></label>
      <label class="field full"><span>Password baru (opsional)</span><input class="input" type="password" name="password" placeholder="Kosongkan jika tidak ingin mengubah password"></label>
    </div>
    <div style="display:flex;justify-content:flex-end"><button type="submit" class="btn btn-primary btn-lg"><i class="fa-solid fa-check"></i> Simpan perubahan</button></div>
  </form>
</div>

<script>
function previewFoto(e){
  var f = e.target.files[0]; if (!f) return;
  var r = new FileReader();
  r.onload = function(){ document.getElementById('pv').innerHTML = '<img src="' + r.result + '" alt="">'; };
  r.readAsDataURL(f);
}
<?php if ($notif): ?>Swal.fire({icon:'success', title:'Sukses', text:<?= json_encode($notif) ?>, timer:1800, showConfirmButton:false});<?php endif; ?>
<?php if ($gagal): ?>Swal.fire({icon:'error', title:'Gagal', text:<?= json_encode($gagal) ?>});<?php endif; ?>
</script>
<?php include 'components/layout_bottom.php'; ?>
