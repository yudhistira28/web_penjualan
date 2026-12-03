<?php
require_once __DIR__ . '/components/boot.php';

$labelPeran = ['owner' => 'Owner (akses penuh)', 'kasir' => 'Kasir (pesanan, pelanggan, voucher, chat)', 'gudang' => 'Gudang (produk, stok, kirim barang)'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok($_POST['csrf'] ?? '')) {
    $aksi = $_POST['aksi'] ?? '';
    $me = (int) $_SESSION['user_id'];
    if ($aksi === 'ubah') {
        $id = (int) ($_POST['id'] ?? 0);
        $peran = $_POST['peran'] ?? '';
        if (!isset($labelPeran[$peran])) {
            flash_set('err', 'Peran tidak valid.');
        } elseif ($id === $me && $peran !== 'owner') {
            flash_set('err', 'Anda tidak bisa menurunkan peran akun sendiri.');
        } else {
            $st = mysqli_prepare($koneksi, "UPDATE users SET admin_role = ? WHERE id = ? AND role = 'admin'");
            mysqli_stmt_bind_param($st, 'si', $peran, $id);
            mysqli_stmt_execute($st); mysqli_stmt_close($st);
            admin_log($koneksi, 'Ubah peran staf', "user #$id -> $peran");
            flash_set('ok', 'Peran diperbarui. Berlaku saat staf tersebut login berikutnya.');
        }
    } elseif ($aksi === 'baru') {
        $nama = mb_substr(trim($_POST['nama'] ?? ''), 0, 150);
        $user = preg_replace('/[^A-Za-z0-9_.-]/', '', $_POST['username'] ?? '');
        $mail = trim($_POST['email'] ?? '');
        $pass = (string) ($_POST['password'] ?? '');
        $peran = $_POST['peran'] ?? '';
        if ($nama === '' || $user === '' || !filter_var($mail, FILTER_VALIDATE_EMAIL) || strlen($pass) < 8 || !isset($labelPeran[$peran])) {
            flash_set('err', 'Lengkapi nama, username, email valid, dan password minimal 8 karakter.');
        } else {
            $st = mysqli_prepare($koneksi, "SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1");
            mysqli_stmt_bind_param($st, 'ss', $user, $mail);
            mysqli_stmt_execute($st); mysqli_stmt_store_result($st);
            $ada = mysqli_stmt_num_rows($st) > 0; mysqli_stmt_close($st);
            if ($ada) {
                flash_set('err', 'Username atau email sudah dipakai.');
            } else {
                $hash = password_hash($pass, PASSWORD_DEFAULT);
                $st = mysqli_prepare($koneksi, "INSERT INTO users (name, nama_lengkap, username, email, password, role, admin_role) VALUES (?,?,?,?,?,'admin',?)");
                mysqli_stmt_bind_param($st, 'ssssss', $nama, $nama, $user, $mail, $hash, $peran);
                mysqli_stmt_execute($st); mysqli_stmt_close($st);
                admin_log($koneksi, 'Tambah staf', "$user ($peran)");
                flash_set('ok', "Staf $nama ditambahkan sebagai $peran.");
            }
        }
    }
    header('Location: peran.php');
    exit();
}

$page_title = 'Peran Staf';
include 'components/layout_top.php';
if ($ad_role !== 'owner') { echo '<div class="panel"><div class="panel-b">Hanya Owner yang boleh mengatur peran.</div></div>'; include 'components/layout_bottom.php'; exit(); }
$staf = mysqli_fetch_all(mysqli_query($koneksi, "SELECT id, name, username, email, admin_role FROM users WHERE role = 'admin' ORDER BY id"), MYSQLI_ASSOC);
?>
<div class="ad-head"><div><h1>Peran staf</h1><p>Atur siapa boleh membuka menu apa. Owner penuh, Kasir fokus pesanan &amp; pelanggan, Gudang fokus produk &amp; stok.</p></div></div>
<div class="panel" style="margin-bottom:18px"><div class="tbl-wrap"><table class="tbl">
  <thead><tr><th>Staf</th><th>Peran saat ini</th><th>Ubah ke</th></tr></thead><tbody>
  <?php foreach ($staf as $s): ?>
    <tr><td><b><?= h($s['name']) ?></b><div class="muted" style="font-size:12px"><?= h($s['username']) ?> &middot; <?= h($s['email']) ?></div></td>
    <td><span class="tag-role <?= h($s['admin_role']) ?>"><?= h(ucfirst($s['admin_role'])) ?></span></td>
    <td><form method="POST" style="margin:0;display:flex;gap:8px"><?= csrf_field() ?><input type="hidden" name="aksi" value="ubah"><input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
      <select class="select" name="peran" style="height:36px"><?php foreach ($labelPeran as $k => $v): ?><option value="<?= $k ?>" <?= $s['admin_role'] === $k ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select>
      <button class="btn btn-ghost btn-sm">Simpan</button></form></td></tr>
  <?php endforeach; ?></tbody></table></div></div>

<form method="POST" class="panel"><?= csrf_field() ?><input type="hidden" name="aksi" value="baru">
  <div class="panel-h"><div><h2>Tambah staf baru</h2><p>Akun staf login lewat halaman login biasa.</p></div></div>
  <div class="panel-b"><div class="form-2">
    <label class="field"><span>Nama lengkap</span><input class="input" name="nama" required></label>
    <label class="field"><span>Username</span><input class="input" name="username" required></label>
    <label class="field"><span>Email</span><input class="input" type="email" name="email" required></label>
    <label class="field"><span>Password (min. 8)</span><input class="input" type="password" name="password" minlength="8" required autocomplete="new-password"></label>
  </div>
  <label class="field"><span>Peran</span><select class="select" name="peran"><?php foreach ($labelPeran as $k => $v): ?><option value="<?= $k ?>" <?= $k === 'kasir' ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select></label>
  <button class="btn btn-primary">Tambah staf</button></div>
</form>
<?php flash_swal(); include 'components/layout_bottom.php'; ?>
