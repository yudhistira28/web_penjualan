<?php
/**
 * includes/admin_ext.php
 * Fondasi fitur tambahan admin: log aktivitas, peran, banner, flash sale, stok minimum.
 * Aman di-include berkali-kali. Migrasi database otomatis (sekali per sesi).
 */
if (!defined('EXT_SCHEMA_VERSION')) { define('EXT_SCHEMA_VERSION', 1); }

if (!function_exists('ext_schema')) {
    function ext_schema($k)
    {
        if (!empty($_SESSION['ext_v']) && (int) $_SESSION['ext_v'] >= EXT_SCHEMA_VERSION) { return; }

        @mysqli_query($k, "CREATE TABLE IF NOT EXISTS admin_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT DEFAULT NULL,
            user_name VARCHAR(120) DEFAULT NULL,
            aksi VARCHAR(60) NOT NULL,
            detail VARCHAR(500) DEFAULT NULL,
            ip VARCHAR(45) DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_waktu (created_at), KEY idx_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        @mysqli_query($k, "CREATE TABLE IF NOT EXISTS banners (
            id INT AUTO_INCREMENT PRIMARY KEY,
            judul VARCHAR(120) NOT NULL,
            subjudul VARCHAR(200) DEFAULT NULL,
            tombol_teks VARCHAR(40) DEFAULT NULL,
            link VARCHAR(255) DEFAULT NULL,
            gambar VARCHAR(255) DEFAULT NULL,
            warna VARCHAR(9) DEFAULT '#e8281a',
            urutan INT NOT NULL DEFAULT 0,
            aktif TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        db_add_col($k, 'products', 'stock_min',    "INT NOT NULL DEFAULT 5");
        db_add_col($k, 'products', 'flash_price',  "DECIMAL(12,2) DEFAULT NULL");
        db_add_col($k, 'products', 'flash_start',  "DATETIME DEFAULT NULL");
        db_add_col($k, 'products', 'flash_end',    "DATETIME DEFAULT NULL");
        db_add_col($k, 'products', 'flash_state',  "TINYINT(1) NOT NULL DEFAULT 0");
        db_add_col($k, 'products', 'flash_normal', "DECIMAL(12,2) DEFAULT NULL");
        db_add_col($k, 'products', 'flash_orig',   "DECIMAL(12,2) DEFAULT NULL");
        db_add_col($k, 'users', 'admin_role', "VARCHAR(20) NOT NULL DEFAULT 'owner'");

        $_SESSION['ext_v'] = EXT_SCHEMA_VERSION;
    }
}

/* ---------------- Log aktivitas ---------------- */
if (!function_exists('admin_log')) {
    function admin_log($k, $aksi, $detail = '')
    {
        try {
            $uid  = (int) ($_SESSION['user_id'] ?? 0);
            $nama = (string) ($_SESSION['name'] ?? ($_SESSION['username'] ?? 'admin'));
            $ip   = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
            $aksi = mb_substr($aksi, 0, 60);
            $detail = mb_substr($detail, 0, 500);
            $st = mysqli_prepare($k, "INSERT INTO admin_logs (user_id, user_name, aksi, detail, ip) VALUES (?,?,?,?,?)");
            mysqli_stmt_bind_param($st, 'issss', $uid, $nama, $aksi, $detail, $ip);
            mysqli_stmt_execute($st);
            mysqli_stmt_close($st);
        } catch (\Throwable $e) { /* log gagal tidak boleh menghentikan aksi */ }
    }
}

/* ---------------- Peran: owner (admin penuh), kasir, gudang ---------------- */
if (!function_exists('admin_role')) {
    function admin_role($k = null)
    {
        if (!empty($_SESSION['admin_role'])) { return $_SESSION['admin_role']; }
        $r = 'owner';
        if ($k && !empty($_SESSION['user_id'])) {
            $uid = (int) $_SESSION['user_id'];
            $q = @mysqli_query($k, "SELECT admin_role FROM users WHERE id = $uid LIMIT 1");
            $row = $q ? mysqli_fetch_assoc($q) : null;
            if ($row && in_array($row['admin_role'], ['owner', 'kasir', 'gudang'], true)) { $r = $row['admin_role']; }
        }
        return $_SESSION['admin_role'] = $r;
    }
}
if (!function_exists('admin_izin')) {
    /** Daftar halaman yang boleh dibuka per peran. null = semua halaman. */
    function admin_izin($role)
    {
        $umum = ['index.php', 'edit_profile.php', 'api_notif.php', 'api_search.php', 'log_aktivitas_saya.php'];
        if ($role === 'kasir') {
            return array_merge($umum, ['kelola_pesanan.php', 'orders.php', 'detail_order.php', 'invoice.php', 'cetak_label.php',
                'kirim_barang.php', 'pesanan_massal.php', 'pelanggan_terbaik.php', 'customer_list.php', 'voucher.php',
                'support_center.php', 'store_conversation.php', 'conversation_data.php', 'ulasan.php', 'retur.php', 'retur_invoice.php', 'retur_scan.php', 'lacak_pesanan.php', 'ekspor.php', 'laporan.php', 'analitik.php']);
        }
        if ($role === 'gudang') {
            return array_merge($umum, ['kelola_produk.php', 'kategori.php', 'inventori.php', 'barang_masuk.php', 'laporan_stok.php',
                'kartu_stok.php', 'varian_produk.php', 'stok_menipis.php', 'impor_produk.php', 'kelola_pesanan.php', 'cetak_label.php',
                'kirim_barang.php', 'pesanan_massal.php', 'retur_scan.php', 'lacak_pesanan.php', 'ekspor.php']);
        }
        return null;
    }
}
if (!function_exists('admin_boleh')) {
    function admin_boleh($file, $role)
    {
        $izin = admin_izin($role);
        return $izin === null || in_array($file, $izin, true);
    }
}

/* ---------------- Flash sale: sinkron jadwal (dipanggil admin & beranda toko) ---------------- */
if (!function_exists('flash_sync')) {
    function flash_sync($k)
    {
        static $sudah = false;
        if ($sudah) { return; }
        $sudah = true;
        if (!db_has_col($k, 'products', 'flash_state')) { return; }
        // 1) yang sudah berakhir -> kembalikan harga
        @mysqli_query($k, "UPDATE products SET price = flash_normal, original_price = flash_orig,
            flash_state = 0, flash_price = NULL, flash_start = NULL, flash_end = NULL, flash_normal = NULL, flash_orig = NULL
            WHERE flash_state = 1 AND flash_end IS NOT NULL AND flash_end <= NOW() AND flash_normal IS NOT NULL");
        // 2) jadwal yang terlewat tanpa sempat aktif -> bersihkan
        @mysqli_query($k, "UPDATE products SET flash_price = NULL, flash_start = NULL, flash_end = NULL
            WHERE flash_state = 0 AND flash_end IS NOT NULL AND flash_end <= NOW()");
        // 3) yang waktunya mulai -> terapkan harga flash
        @mysqli_query($k, "UPDATE products SET flash_normal = price, flash_orig = original_price, original_price = price,
            price = flash_price, flash_state = 1
            WHERE flash_state = 0 AND flash_price > 0 AND flash_price < price AND flash_start IS NOT NULL
              AND flash_start <= NOW() AND flash_end > NOW()");
    }
}

/* ---------------- Banner beranda ---------------- */
if (!function_exists('banner_aktif')) {
    function banner_aktif($k)
    {
        $sql = "SELECT * FROM banners WHERE aktif = 1 ORDER BY urutan ASC, id DESC";
        try {
            $q = mysqli_query($k, $sql);
        } catch (Throwable $e) {
            // Tabel belum ada (mis. DB baru di-import & belum ada yang buka halaman admin):
            // paksa migrasi ulang lalu coba sekali lagi.
            try {
                unset($_SESSION['ext_v']);
                ext_schema($k);
                $q = mysqli_query($k, $sql);
            } catch (Throwable $e2) {
                return [];
            }
        }
        return $q ? mysqli_fetch_all($q, MYSQLI_ASSOC) : [];
    }
}

/* ---------------- Halaman admin: pembuka bersama ---------------- */
if (!function_exists('ext_csv_out')) {
    /** Kirim CSV (UTF-8 BOM + titik koma agar rapi dibuka di Excel Indonesia). */
    function ext_csv_out($nama, array $kepala, array $baris)
    {
        while (ob_get_level() > 0) { ob_end_clean(); }
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $nama . '"');
        echo "\xEF\xBB\xBF";
        $o = fopen('php://output', 'w');
        fputcsv($o, $kepala, ';');
        foreach ($baris as $b) { fputcsv($o, $b, ';'); }
        fclose($o);
        exit();
    }
}