<?php
/**
 * admin/components/boot.php
 * Pembuka untuk halaman admin yang memproses POST/unduhan SEBELUM layout dicetak.
 * Include paling atas, sebelum components/layout_top.php.
 */
require_once __DIR__ . '/../../includes/session.php';
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../auth/login.php?area=admin');
    exit();
}
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/order_helper.php';
ensure_schema($koneksi);
require_once __DIR__ . '/../../includes/admin_ext.php';
ext_schema($koneksi);
$boot_role = admin_role($koneksi);
if (!admin_boleh(basename($_SERVER['PHP_SELF']), $boot_role)) {
    header('Location: index.php?akses=ditolak');
    exit();
}
if (!function_exists('flash_set')) {
    function flash_set($tipe, $pesan) { $_SESSION['flash'] = [$tipe, $pesan]; }
}
if (!function_exists('flash_swal')) {
    /** Cetak SweetAlert untuk pesan flash (panggil di dalam halaman, setelah layout_top). */
    function flash_swal()
    {
        $f = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        if (!$f) { return; }
        echo '<script>Swal.fire({icon:' . json_encode($f[0] === 'ok' ? 'success' : 'error')
            . ',title:' . json_encode($f[0] === 'ok' ? 'Berhasil' : 'Gagal')
            . ',text:' . json_encode($f[1]) . ',confirmButtonColor:"#e8281a"});</script>';
    }
}
