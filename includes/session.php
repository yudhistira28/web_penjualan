<?php
/**
 * includes/session.php
 * Pengatur sesi & keamanan login terpusat. Semua halaman memanggil file ini (bukan session_start() sendiri).
 *
 *  CUSTOMER : tetap login (standby di dashboard) selama ia masih membuka toko. Keluar otomatis HANYA
 *             bila 30 hari tidak membuka toko sama sekali. Setiap kali dibuka, hitungan 30 hari mulai lagi.
 *             Ditambah token "ingat perangkat" di database, jadi tetap login walau file sesi di hosting hilang.
 *  ADMIN    : keluar otomatis setelah 4 jam tanpa aktivitas (seperti sistem di WMS Dekor).
 *  LOGOUT   : hanya menutup perangkat/browser yang menekan Keluar. Perangkat lain (dan customer lain) tidak ikut keluar.
 *
 *  Keamanan tambahan: header keamanan, cookie HttpOnly + SameSite, mode sesi ketat, token ingat-perangkat
 *  disimpan ter-hash (SHA-256) di database.
 *
 * Fungsi bantu:
 *   app_base_url()                    alamat folder utama proyek, mis. "/" atau "/sport_olahraga/"
 *   session_last_page()               URL halaman customer terakhir (atau null)
 *   session_mark_login()              panggil tepat setelah login berhasil
 *   auth_remember_issue($k, $uid)     buat token ingat-perangkat (customer) setelah login
 *   auth_remember_forget()            hapus token perangkat ini saja (dipakai logout)
 *   auth_remember_revoke_all($k,$uid) cabut semua perangkat (dipakai saat ganti password)
 */

// ---- Header keamanan (sama seperti di WMS) ----
if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
}

if (!defined('CUSTOMER_IDLE_LIMIT')) {
    define('CUSTOMER_IDLE_LIMIT', 30 * 24 * 60 * 60);   // customer: 30 hari tidak membuka toko -> keluar
}
if (!defined('STAFF_IDLE_LIMIT')) {
    define('STAFF_IDLE_LIMIT', 4 * 60 * 60);            // admin/staf: 4 jam tanpa aktivitas -> keluar
}
// --- v43: tetap login, tetapi setelah ditinggal selalu mulai dari Dashboard (bukan halaman terakhir) ---
if (!defined('LANDING_HALAMAN_TERAKHIR')) {
    define('LANDING_HALAMAN_TERAKHIR', false);   // false = setelah kembali selalu ke Dashboard; true = perilaku lama (halaman terakhir)
}
if (!defined('ENTRY_KE_DASHBOARD')) {
    define('ENTRY_KE_DASHBOARD', true);          // true = halaman yang dibuka kembali dari browser dialihkan ke Dashboard
}
if (!defined('ENTRY_GAP')) {
    define('ENTRY_GAP', 300);                    // detik tanpa aktivitas yang dianggap "ditinggal" (300 = 5 menit)
}
if (!defined('SESSION_LIFETIME')) {
    define('SESSION_LIFETIME', CUSTOMER_IDLE_LIMIT);    // dipertahankan agar kompatibel dengan kode lama
}
if (!defined('REMEMBER_COOKIE')) {
    define('REMEMBER_COOKIE', 'sb_remember');
}

// ---- v44: SESI ADMIN DIPISAH DARI SESI CUSTOMER -------------------------------------------------
// Dulu admin & customer memakai satu cookie sesi (PHPSESSID). Di browser yang sama, logout admin
// menghapus sesi itu sehingga customer ikut keluar (dan sebaliknya). Sekarang:
//   - halaman folder /admin/            -> cookie sendiri "SBADMIN"  (sesi admin)
//   - halaman toko, customer, auth      -> cookie default PHPSESSID (sesi customer)
// Logout admin hanya menghapus SBADMIN, logout customer hanya menghapus PHPSESSID.
if (!defined('ADMIN_SESSION_NAME')) {
    define('ADMIN_SESSION_NAME', 'SBADMIN');
}
if (!function_exists('session_area_admin')) {
    /** true bila request ini memakai sesi ADMIN (halaman /admin/, atau auth/logout.php?area=admin). */
    function session_area_admin(): bool
    {
        $folder = basename(dirname($_SERVER['SCRIPT_FILENAME'] ?? ''));
        $file   = basename($_SERVER['SCRIPT_FILENAME'] ?? '');
        if ($folder === 'admin') { return true; }
        return $folder === 'auth' && $file === 'logout.php' && ($_GET['area'] ?? '') === 'admin';
    }
}
if (!function_exists('session_area_auth')) {
    function session_area_auth(): bool
    {
        return basename(dirname($_SERVER['SCRIPT_FILENAME'] ?? '')) === 'auth';
    }
}
if (!function_exists('auth_peek_admin_session')) {
    /**
     * Baca (tanpa mengubah) sesi admin dari halaman non-admin. Mengembalikan isi sesi admin yang masih
     * aktif, atau null. Sesi yang sedang berjalan dipulihkan lagi sesudahnya.
     */
    function auth_peek_admin_session(): ?array
    {
        $sid = (string) ($_COOKIE[ADMIN_SESSION_NAME] ?? '');
        if (!preg_match('/^[A-Za-z0-9,-]{16,128}$/', $sid)) { return null; }

        $path = (string) session_save_path();
        if (strpos($path, ';') !== false) { $path = substr($path, strrpos($path, ';') + 1); }
        if ($path !== '' && !is_file(rtrim($path, '/\\') . '/sess_' . $sid)) { return null; }   // jangan membuat sesi kosong

        $aktif    = session_status() === PHP_SESSION_ACTIVE;
        $namaLama = session_name();
        $idLama   = session_id();
        if ($aktif) { session_write_close(); }

        session_name(ADMIN_SESSION_NAME);
        session_id($sid);
        $data = [];
        if (@session_start(['read_and_close' => true])) { $data = is_array($_SESSION ?? null) ? $_SESSION : []; }

        session_name($namaLama);
        if ($idLama !== '') { session_id($idLama); }
        if ($aktif) { @session_start(); }

        if (($data['role'] ?? '') !== 'admin' || empty($data['user_id'])) { return null; }
        if ((time() - (int) ($data['last_activity'] ?? 0)) >= STAFF_IDLE_LIMIT) { return null; }
        return $data;
    }
}
if (!function_exists('auth_admin_session_begin')) {
    /** Dipakai login.php: pindah ke sesi ADMIN yang baru & terpisah (sesi customer di browser ini tidak disentuh). */
    function auth_admin_session_begin(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
        ini_set('session.use_strict_mode', '0');           // izinkan ID baru buatan sendiri
        session_name(ADMIN_SESSION_NAME);
        session_id(bin2hex(random_bytes(16)));
        session_start();
        ini_set('session.use_strict_mode', '1');
        $_SESSION = [];
        $_SESSION['login_time']    = time();
        $_SESSION['last_activity'] = time();
    }
}

if (!function_exists('app_base_url')) {
    /** Alamat (URL path) folder utama proyek, selalu diakhiri "/". */
    function app_base_url(): string
    {
        $root   = str_replace('\\', '/', (string) realpath(__DIR__ . '/..'));
        $script = str_replace('\\', '/', (string) realpath($_SERVER['SCRIPT_FILENAME'] ?? ''));
        $dir    = rtrim(str_replace('\\', '/', dirname($script)), '/');

        $depth = 0;
        if ($root !== '' && strpos($dir, $root) === 0) {
            $rel   = trim(substr($dir, strlen($root)), '/');
            $depth = $rel === '' ? 0 : count(explode('/', $rel));
        }

        $url = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        for ($i = 0; $i < $depth; $i++) {
            $url = rtrim(str_replace('\\', '/', dirname($url)), '/');
        }
        return $url . '/';
    }
}

if (!function_exists('session_mark_login')) {
    /** Tandai waktu login dan ganti ID sesi (mencegah session fixation). */
    function session_mark_login(): void
    {
        session_regenerate_id(true);
        $_SESSION['login_time']    = time();
        $_SESSION['last_activity'] = time();
        unset($_SESSION['last_page']);
    }
}

if (!function_exists('session_last_page')) {
    function session_last_page(): ?string
    {
        if (!LANDING_HALAMAN_TERAKHIR) { return null; }   // semua pemanggil (login, beranda, Google) jatuh ke Dashboard
        $p = $_SESSION['last_page'] ?? null;
        return (is_string($p) && $p !== '') ? $p : null;
    }
}

// ---------------------------------------------------------------------------
// Token "ingat perangkat" (customer) - disimpan ter-hash di tabel auth_tokens
// ---------------------------------------------------------------------------
if (!function_exists('auth_is_https')) {
    function auth_is_https(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    }
}
if (!function_exists('auth_cookie_set')) {
    function auth_cookie_set(string $nama, string $nilai, int $kadaluarsa): void
    {
        if (headers_sent()) { return; }
        setcookie($nama, $nilai, [
            'expires' => $kadaluarsa, 'path' => '/', 'secure' => auth_is_https(),
            'httponly' => true, 'samesite' => 'Lax',
        ]);
    }
}
if (!function_exists('auth_db')) {
    /** Koneksi database (dimuat hanya bila benar-benar dibutuhkan). */
    function auth_db()
    {
        global $koneksi;
        if (!isset($koneksi) || !($koneksi instanceof mysqli)) {
            require_once __DIR__ . '/../config/koneksi.php';
        }
        return (isset($koneksi) && $koneksi instanceof mysqli) ? $koneksi : null;
    }
}
if (!function_exists('auth_token_tabel')) {
    function auth_token_tabel($k): void
    {
        @mysqli_query($k, "CREATE TABLE IF NOT EXISTS auth_tokens (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            selector CHAR(18) NOT NULL,
            token_hash CHAR(64) NOT NULL,
            user_agent VARCHAR(255) DEFAULT NULL,
            created_at DATETIME NOT NULL,
            last_used_at DATETIME NOT NULL,
            expires_at DATETIME NOT NULL,
            UNIQUE KEY uq_selector (selector),
            KEY idx_user (user_id),
            KEY idx_exp (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
}
if (!function_exists('auth_remember_cookie_parts')) {
    function auth_remember_cookie_parts(): ?array
    {
        $c = (string) ($_COOKIE[REMEMBER_COOKIE] ?? '');
        if (!preg_match('/^([a-f0-9]{18}):([a-f0-9]{64})$/', $c, $m)) {
            return null;
        }
        return ['selector' => $m[1], 'validator' => $m[2]];
    }
}
if (!function_exists('auth_remember_issue')) {
    /** Dipanggil setelah customer berhasil login: perangkat ini diingat selama 30 hari. */
    function auth_remember_issue($k, int $uid): void
    {
        try {
            if (!$k) { return; }
            auth_remember_forget();                       // buang token lama di perangkat ini (jika ada)
            auth_token_tabel($k);
            $sel = bin2hex(random_bytes(9));
            $val = bin2hex(random_bytes(32));
            $hash = hash('sha256', $val);
            $ua  = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
            $exp = date('Y-m-d H:i:s', time() + CUSTOMER_IDLE_LIMIT);
            $st = mysqli_prepare($k, "INSERT INTO auth_tokens (user_id, selector, token_hash, user_agent, created_at, last_used_at, expires_at)
                                      VALUES (?, ?, ?, ?, NOW(), NOW(), ?)");
            mysqli_stmt_bind_param($st, 'issss', $uid, $sel, $hash, $ua, $exp);
            mysqli_stmt_execute($st);
            mysqli_stmt_close($st);
            // rapikan: buang token kedaluwarsa & batasi 10 perangkat per akun
            @mysqli_query($k, "DELETE FROM auth_tokens WHERE expires_at < NOW()");
            @mysqli_query($k, "DELETE FROM auth_tokens WHERE user_id = $uid AND id NOT IN (
                                 SELECT id FROM (SELECT id FROM auth_tokens WHERE user_id = $uid ORDER BY id DESC LIMIT 10) t)");
            auth_cookie_set(REMEMBER_COOKIE, $sel . ':' . $val, time() + CUSTOMER_IDLE_LIMIT);
            $_SESSION['tok_touch'] = time();
        } catch (\Throwable $e) { /* gagal menyimpan token tidak boleh menghentikan login */ }
    }
}
if (!function_exists('auth_remember_forget')) {
    /** Hapus token PERANGKAT INI saja. Perangkat lain tidak terpengaruh. */
    function auth_remember_forget(): void
    {
        $p = auth_remember_cookie_parts();
        if ($p) {
            try {
                $k = auth_db();
                if ($k) {
                    $st = mysqli_prepare($k, "DELETE FROM auth_tokens WHERE selector = ?");
                    mysqli_stmt_bind_param($st, 's', $p['selector']);
                    mysqli_stmt_execute($st);
                    mysqli_stmt_close($st);
                }
            } catch (\Throwable $e) { }
        }
        if (isset($_COOKIE[REMEMBER_COOKIE])) {
            auth_cookie_set(REMEMBER_COOKIE, '', time() - 3600);
            unset($_COOKIE[REMEMBER_COOKIE]);
        }
    }
}
if (!function_exists('auth_remember_revoke_all')) {
    /** Cabut semua perangkat sebuah akun (mis. setelah ganti password). */
    function auth_remember_revoke_all($k, int $uid): void
    {
        try {
            if ($k) { @mysqli_query($k, "DELETE FROM auth_tokens WHERE user_id = $uid"); }
        } catch (\Throwable $e) { }
    }
}
if (!function_exists('auth_remember_restore')) {
    /** Sesi tidak ada tetapi cookie token valid -> login otomatis sebagai customer. */
    function auth_remember_restore(): bool
    {
        $p = auth_remember_cookie_parts();
        if (!$p) { return false; }
        try {
            $k = auth_db();
            if (!$k) { return false; }
            $st = mysqli_prepare($k, "SELECT t.id, t.token_hash, t.expires_at, u.id AS uid, u.username, u.name, u.role
                                      FROM auth_tokens t JOIN users u ON u.id = t.user_id
                                      WHERE t.selector = ? LIMIT 1");
            mysqli_stmt_bind_param($st, 's', $p['selector']);
            mysqli_stmt_execute($st);
            $row = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
            mysqli_stmt_close($st);

            $valid = $row
                && hash_equals((string) $row['token_hash'], hash('sha256', $p['validator']))
                && strtotime((string) $row['expires_at']) > time()
                && $row['role'] === 'customer';

            if (!$valid) {
                auth_cookie_set(REMEMBER_COOKIE, '', time() - 3600);
                unset($_COOKIE[REMEMBER_COOKIE]);
                if ($row && strtotime((string) $row['expires_at']) <= time()) {
                    @mysqli_query($k, "DELETE FROM auth_tokens WHERE id = " . (int) $row['id']);
                }
                return false;
            }

            session_regenerate_id(true);
            $_SESSION['user_id']       = (int) $row['uid'];
            $_SESSION['username']      = $row['username'];
            $_SESSION['name']          = $row['name'] ?: $row['username'];
            $_SESSION['role']          = 'customer';
            $_SESSION['login_time']    = time();
            $_SESSION['last_activity'] = time();
            $_SESSION['tok_touch']     = time();

            // perpanjang 30 hari lagi
            $exp = date('Y-m-d H:i:s', time() + CUSTOMER_IDLE_LIMIT);
            @mysqli_query($k, "UPDATE auth_tokens SET last_used_at = NOW(), expires_at = '$exp' WHERE id = " . (int) $row['id']);
            auth_cookie_set(REMEMBER_COOKIE, $p['selector'] . ':' . $p['validator'], time() + CUSTOMER_IDLE_LIMIT);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
if (!function_exists('auth_remember_touch')) {
    /** Customer masih aktif: perpanjang token perangkat ini (maksimal sekali sehari). */
    function auth_remember_touch(): void
    {
        $p = auth_remember_cookie_parts();
        if (!$p) { return; }
        try {
            $k = auth_db();
            if (!$k) { return; }
            $exp = date('Y-m-d H:i:s', time() + CUSTOMER_IDLE_LIMIT);
            $st = mysqli_prepare($k, "UPDATE auth_tokens SET last_used_at = NOW(), expires_at = ? WHERE selector = ?");
            mysqli_stmt_bind_param($st, 'ss', $exp, $p['selector']);
            mysqli_stmt_execute($st);
            mysqli_stmt_close($st);
            auth_cookie_set(REMEMBER_COOKIE, $p['selector'] . ':' . $p['validator'], time() + CUSTOMER_IDLE_LIMIT);
        } catch (\Throwable $e) { }
    }
}

if (!function_exists('entry_dashboard_tujuan')) {
    /**
     * Alamat Dashboard bila permintaan ini adalah KEDATANGAN KEMBALI (halaman dibuka langsung dari browser:
     * ketik alamat, bookmark, buka kembali tab/browser) setelah > ENTRY_GAP detik tanpa aktivitas; selain itu null.
     * Klik menu/tautan di dalam situs, kirim form, dan halaman publik (beranda, detail produk, bantuan) tidak terpengaruh.
     */
    function entry_dashboard_tujuan(string $role, int $terakhir): ?string
    {
        if (!ENTRY_KE_DASHBOARD || (time() - $terakhir) <= ENTRY_GAP) { return null; }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { return null; }
        $folder = basename(dirname($_SERVER['SCRIPT_FILENAME'] ?? ''));
        $file   = basename($_SERVER['SCRIPT_FILENAME'] ?? '');
        if ($role === 'admin' && $folder === 'admin' && $file !== 'index.php' && strpos($file, 'api_') !== 0) {
            $tujuan = 'admin/index.php';
        } elseif ($role === 'customer' && $folder === 'customer'
                  && !in_array($file, ['index.php', 'detail.php', 'help_center.php', 'pusat_bantuan.php', 'invoice.php'], true)) {
            $tujuan = 'customer/index.php';
        } else {
            return null;
        }
        if (isset($_SERVER['HTTP_SEC_FETCH_SITE'])) {
            // Browser modern (localhost / https): 'none' = navigasi yang dimulai langsung oleh pengguna.
            $langsung = $_SERVER['HTTP_SEC_FETCH_SITE'] === 'none'
                && ($_SERVER['HTTP_SEC_FETCH_MODE'] ?? '') === 'navigate'
                && ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') === 'document';
        } else {
            // Cadangan (mis. http lewat IP jaringan): tanpa Referer + meminta halaman HTML.
            $langsung = empty($_SERVER['HTTP_REFERER']) && stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'text/html') !== false;
        }
        return $langsung ? app_base_url() . $tujuan : null;
    }
}

if (session_status() === PHP_SESSION_NONE) {

    // Simpan file sesi di folder proyek sendiri (hosting gratis sering menghapus sesi lebih cepat).
    $sessDir = dirname(__DIR__) . '/sessions';
    if (!is_dir($sessDir)) {
        @mkdir($sessDir, 0700, true);
        @file_put_contents($sessDir . '/.htaccess', "Require all denied\nDeny from all\n");
        @file_put_contents($sessDir . '/index.html', '');
    }
    if (is_dir($sessDir) && is_writable($sessDir)) {
        session_save_path($sessDir);
    }

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
          || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    ini_set('session.gc_maxlifetime', (string) (CUSTOMER_IDLE_LIMIT + 86400));   // file sesi bertahan > 30 hari
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => CUSTOMER_IDLE_LIMIT,  // cookie bertahan walau browser ditutup; diperpanjang tiap kunjungan
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    if (session_area_admin()) { session_name(ADMIN_SESSION_NAME); }
    session_start();

    // sisa sesi lama (sebelum v44) yang berisi admin di sesi toko dibuang; admin kini punya sesi sendiri
    if (!session_area_admin() && ($_SESSION['role'] ?? '') === 'admin' && empty($_SESSION['_peek_admin'])) {
        unset($_SESSION['user_id'], $_SESSION['username'], $_SESSION['name'], $_SESSION['role']);
    }
}

// ---------------------------------------------------------------------------
// Pulihkan login customer dari token perangkat (bila file sesi hilang) lalu cek batas tidak aktif
// ---------------------------------------------------------------------------
$GLOBALS['SESSION_SISA_DETIK'] = null;

$sesiDipulihkan = false;
if (!session_area_admin() && !isset($_SESSION['user_id']) && isset($_COOKIE[REMEMBER_COOKIE])) {
    $sesiDipulihkan = auth_remember_restore();   // true = kedatangan kembali setelah file sesi hilang
}

if (isset($_SESSION['user_id'])) {

    $roleSesi = (string) ($_SESSION['role'] ?? '');
    $batas    = ($roleSesi === 'customer') ? CUSTOMER_IDLE_LIMIT : STAFF_IDLE_LIMIT;
    $terakhir = (int) ($_SESSION['last_activity'] ?? time());   // sesi lama tanpa catatan: mulai dari sekarang

    if ((time() - $terakhir) >= $batas) {
        // Terlalu lama tidak aktif -> keluar otomatis (khusus sesi ini; sesi customer/admin lain tidak ikut)
        if (!session_area_admin()) { auth_remember_forget(); }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $cp = session_get_cookie_params();
            setcookie(session_name(), '', time() - 3600, $cp['path'], $cp['domain'] ?? '', $cp['secure'], $cp['httponly']);
        }
        session_destroy();

        // Halaman publik (landing, login, daftar) boleh tetap tampil sebagai pengunjung;
        // halaman lain dilempar ke landing.
        $folder = basename(dirname($_SERVER['SCRIPT_FILENAME'] ?? ''));
        $file   = basename($_SERVER['SCRIPT_FILENAME'] ?? '');
        $publik = ($folder === 'auth') || (in_array($file, ['index.php', 'proses.php'], true) && $folder !== 'customer' && $folder !== 'admin');

        if (!$publik && !headers_sent()) {
            $ke = session_area_admin() ? 'auth/login.php?area=admin' : 'index.php';
            $isAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest'
                   || strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;
            if (!$isAjax) {
                header('Location: ' . app_base_url() . $ke);
                exit();
            }
        }
        // sesi baru yang bersih untuk sisa request ini
        session_start();
        $_SESSION = [];
    } else {
        $_SESSION['last_activity'] = time();   // aktif -> hitungan tidak aktif mulai lagi dari nol

        // Kembali setelah ditinggal: tetap login, tetapi mulai dari Dashboard.
        $tujuanEntry = entry_dashboard_tujuan($roleSesi, $sesiDipulihkan ? 0 : $terakhir);
        if ($tujuanEntry !== null && !headers_sent()) {
            header('Location: ' . $tujuanEntry);
            exit();
        }

        // customer aktif: perpanjang token perangkat (sekali sehari)
        if ($roleSesi === 'customer' && isset($_COOKIE[REMEMBER_COOKIE]) && (time() - (int) ($_SESSION['tok_touch'] ?? 0)) > 86400) {
            $_SESSION['tok_touch'] = time();
            auth_remember_touch();
        }

        // -------------------------------------------------------------------
        // Catat halaman customer terakhir yang dibuka
        // -------------------------------------------------------------------
        if (($_SESSION['role'] ?? '') === 'customer'
            && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
            && basename(dirname($_SERVER['SCRIPT_FILENAME'] ?? '')) === 'customer') {

            $file     = basename($_SERVER['SCRIPT_FILENAME'] ?? '');
            $bukanHal = ['add_to_cart.php', 'update_cart.php', 'cart_helper.php', 'pesanan_aksi.php', 'wishlist.php', 'alamat_aksi.php', 'voucher_cek.php'];   // endpoint aksi, bukan halaman
            $isAjax   = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';

            if (!in_array($file, $bukanHal, true) && !$isAjax) {
                $uri = $_SERVER['REQUEST_URI'] ?? '';
                if ($uri !== '' && $uri[0] === '/' && strpos($uri, '//') !== 0) {
                    $_SESSION['last_page'] = $uri;
                }
            }
        }
    }
}

// ---------------------------------------------------------------------------
// Admin yang "Lihat toko": halaman toko membaca sesi admin (hanya dibaca, tidak disalin ke sesi customer).
// Bila di browser yang sama ada customer yang login, sesi customer yang dipakai.
// ---------------------------------------------------------------------------
if (!session_area_admin() && !session_area_auth() && !isset($_SESSION['user_id']) && isset($_COOKIE[ADMIN_SESSION_NAME])) {
    $adm = auth_peek_admin_session();
    if ($adm) {
        $_SESSION['user_id']     = $adm['user_id'];
        $_SESSION['username']    = $adm['username'] ?? '';
        $_SESSION['name']        = $adm['name'] ?? ($adm['username'] ?? '');
        $_SESSION['role']        = 'admin';
        $_SESSION['_peek_admin'] = 1;
        // identitas admin hanya ada selama request ini; tidak ikut tersimpan di file sesi toko
        register_shutdown_function(function () {
            if (!empty($_SESSION['_peek_admin'])) {
                unset($_SESSION['user_id'], $_SESSION['username'], $_SESSION['name'], $_SESSION['role'], $_SESSION['_peek_admin']);
            }
        });
    }
}
