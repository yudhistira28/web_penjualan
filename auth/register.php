<?php
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';
require_once '_layout.php';

// Redirect jika sudah login
if (isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit();
}

// CSRF TOKEN
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Validasi CSRF
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $error = "Token CSRF tidak valid!";
    } else {

        $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
        $no_telepon   = trim($_POST['no_telepon'] ?? '');
        $username     = trim($_POST['username'] ?? '');
        $email        = trim($_POST['email'] ?? '');
        $password     = $_POST['password'] ?? '';

        // VALIDASI
        if (!$nama_lengkap || !$no_telepon || !$username || !$email || !$password) {
            $error = "Semua field wajib diisi!";
        } elseif (strlen($password) < 6) {
            $error = "Password minimal 6 karakter!";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Format email tidak valid!";
        } elseif (!preg_match('/^[0-9\-\+\s]+$/', $no_telepon)) {
            $error = "Format nomor telepon tidak valid!";
        } else {

            // CEK USERNAME
            $cek = mysqli_prepare($koneksi, "SELECT id FROM users WHERE username=?");
            mysqli_stmt_bind_param($cek, "s", $username);
            mysqli_stmt_execute($cek);
            mysqli_stmt_store_result($cek);

            if (mysqli_stmt_num_rows($cek) > 0) {
                $error = "Username sudah digunakan!";
            } else {

                // CEK EMAIL
                $cek_email = mysqli_prepare($koneksi, "SELECT id FROM users WHERE email=?");
                mysqli_stmt_bind_param($cek_email, "s", $email);
                mysqli_stmt_execute($cek_email);
                mysqli_stmt_store_result($cek_email);

                if (mysqli_stmt_num_rows($cek_email) > 0) {
                    $error = "Email sudah terdaftar!";
                } else {

                    // SIMPAN USER
                    $password_hash = password_hash($password, PASSWORD_DEFAULT);
                    $role = 'customer';

                    $stmt = mysqli_prepare($koneksi, "
                        INSERT INTO users (name, nama_lengkap, no_telepon, username, email, password, role)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");

                    mysqli_stmt_bind_param($stmt, "sssssss",
                        $nama_lengkap,
                        $nama_lengkap,
                        $no_telepon,
                        $username,
                        $email,
                        $password_hash,
                        $role
                    );

                    if (mysqli_stmt_execute($stmt)) {
                        $_SESSION['pesan_sukses'] = "Registrasi berhasil";
                        header("Location: login.php");
                        exit();
                    } else {
                        $error = "Gagal menyimpan data: " . mysqli_error($koneksi);
                    }
                }
                mysqli_stmt_close($cek_email);
            }
            mysqli_stmt_close($cek);
        }
    }
}

auth_open('Register', 'Buat akun baru', 'Daftar gratis untuk mulai belanja dan melacak pesanan.');
?>
    <?php if ($error): ?><div class="alert alert-error"><i class="fa-solid fa-circle-exclamation"></i> <?= h($error) ?></div><?php endif; ?>

    <form method="POST" novalidate>
      <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
      <label class="field"><span>Nama lengkap</span><input class="input" type="text" name="nama_lengkap" placeholder="Nama lengkap" value="<?= h($_POST['nama_lengkap'] ?? '') ?>" required></label>
      <div class="form-2">
        <label class="field"><span>No telepon</span><input class="input" type="text" name="no_telepon" placeholder="08xxxxxxxxxx" value="<?= h($_POST['no_telepon'] ?? '') ?>" required></label>
        <label class="field"><span>Username</span><input class="input" type="text" name="username" placeholder="Username" value="<?= h($_POST['username'] ?? '') ?>" required></label>
      </div>
      <label class="field"><span>Email</span><input class="input" type="email" name="email" placeholder="nama@email.com" value="<?= h($_POST['email'] ?? '') ?>" required></label>
      <label class="field"><span>Password</span>
        <div class="pw"><input class="input" type="password" name="password" placeholder="Minimal 6 karakter" required minlength="6"><button type="button" aria-label="Tampilkan password"><i class="fa-regular fa-eye"></i></button></div>
      </label>
      <button type="submit" class="btn btn-primary btn-lg btn-block">Daftar sekarang</button>
    </form>

    <p class="au-foot" style="margin-top:24px">Sudah punya akun? <a href="login.php">Masuk</a></p>
<?php auth_close(); ?>
