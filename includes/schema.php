<?php
/**
 * includes/schema.php
 * Migrasi database OTOMATIS (aman dijalankan berulang). Dipanggil lewat ensure_schema($koneksi)
 * oleh halaman toko & admin; hanya benar-benar bekerja sekali per sesi login.
 *
 * Yang ditambahkan:
 *  - orders      : subtotal, ongkir, diskon, voucher, catatan, bukti bayar, resi, kurir, dll.
 *  - status      : nilai baru "dibatalkan" (orders & order_tracking)
 *  - order_items : variant_id, variant_name
 *  - tabel baru  : user_addresses, vouchers, stock_movements (riwayat stok)
 *    (product_images & product_favorites dikelola includes/produk_ext.php)
 */
if (!defined('SCHEMA_VERSION')) {
    define('SCHEMA_VERSION', 4);
}

if (!function_exists('db_has_col')) {
    function db_has_col($k, $tabel, $kolom)
    {
        $r = @mysqli_query($k, "SHOW COLUMNS FROM `$tabel` LIKE '" . mysqli_real_escape_string($k, $kolom) . "'");
        return $r && mysqli_num_rows($r) > 0;
    }
}
if (!function_exists('db_add_col')) {
    function db_add_col($k, $tabel, $kolom, $definisi)
    {
        if (!db_has_col($k, $tabel, $kolom)) {
            @mysqli_query($k, "ALTER TABLE `$tabel` ADD COLUMN `$kolom` $definisi");
        }
    }
}
if (!function_exists('db_enum_tambah')) {
    /** Jika kolom ENUM belum memuat $nilai, ganti definisinya dengan $definisiBaru. */
    function db_enum_tambah($k, $tabel, $kolom, $nilai, $definisiBaru)
    {
        $r = @mysqli_query($k, "SHOW COLUMNS FROM `$tabel` LIKE '" . mysqli_real_escape_string($k, $kolom) . "'");
        $row = $r ? mysqli_fetch_assoc($r) : null;
        if ($row && stripos($row['Type'], 'enum(') === 0 && stripos($row['Type'], "'" . $nilai . "'") === false) {
            @mysqli_query($k, "ALTER TABLE `$tabel` MODIFY `$kolom` $definisiBaru");
        }
    }
}

if (!function_exists('ensure_schema')) {
    function ensure_schema($k)
    {
        if (!empty($_SESSION['schema_v']) && (int) $_SESSION['schema_v'] >= SCHEMA_VERSION) {
            return;
        }

        // ---- orders ----
        db_add_col($k, 'orders', 'subtotal',        "DECIMAL(12,2) NOT NULL DEFAULT 0");
        db_add_col($k, 'orders', 'shipping_cost',   "DECIMAL(12,2) NOT NULL DEFAULT 0");
        db_add_col($k, 'orders', 'shipping_method', "VARCHAR(30) DEFAULT NULL");
        db_add_col($k, 'orders', 'discount',        "DECIMAL(12,2) NOT NULL DEFAULT 0");
        db_add_col($k, 'orders', 'voucher_code',    "VARCHAR(40) DEFAULT NULL");
        db_add_col($k, 'orders', 'note',            "TEXT DEFAULT NULL");
        db_add_col($k, 'orders', 'payment_proof',   "VARCHAR(255) DEFAULT NULL");
        db_add_col($k, 'orders', 'pay_deadline',    "DATETIME DEFAULT NULL");
        db_add_col($k, 'orders', 'paid_at',         "DATETIME DEFAULT NULL");
        db_add_col($k, 'orders', 'courier',         "VARCHAR(40) DEFAULT NULL");
        db_add_col($k, 'orders', 'tracking_number', "VARCHAR(80) DEFAULT NULL");
        db_add_col($k, 'orders', 'cancel_reason',   "VARCHAR(255) DEFAULT NULL");
        db_add_col($k, 'orders', 'received_at',     "DATETIME DEFAULT NULL");
        db_add_col($k, 'orders', 'delivery_proof',  "VARCHAR(255) DEFAULT NULL");   // foto bukti pengiriman dari kurir
        db_add_col($k, 'orders', 'delivered_at',    "DATETIME DEFAULT NULL");
        db_add_col($k, 'orders', 'delivered_to',    "VARCHAR(80) DEFAULT NULL");

        db_enum_tambah($k, 'orders', 'status', 'dibatalkan',
            "ENUM('pending','diproses','dikirim','selesai','dibatalkan') DEFAULT 'pending'");
        db_enum_tambah($k, 'order_tracking', 'status', 'dibatalkan',
            "ENUM('pending','diproses','dikirim','selesai','dibatalkan') NOT NULL");

        // ---- order_items ----
        db_add_col($k, 'order_items', 'variant_id',   "INT NOT NULL DEFAULT 0");
        db_add_col($k, 'order_items', 'variant_name', "VARCHAR(80) DEFAULT NULL");

        // ---- tabel baru ----
        @mysqli_query($k, "CREATE TABLE IF NOT EXISTS user_addresses (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            label VARCHAR(40) DEFAULT NULL,
            nama VARCHAR(150) NOT NULL,
            telepon VARCHAR(25) NOT NULL,
            alamat TEXT NOT NULL,
            is_default TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        @mysqli_query($k, "CREATE TABLE IF NOT EXISTS vouchers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(40) NOT NULL,
            deskripsi VARCHAR(160) DEFAULT NULL,
            tipe ENUM('persen','nominal') NOT NULL DEFAULT 'persen',
            nilai DECIMAL(12,2) NOT NULL DEFAULT 0,
            min_belanja DECIMAL(12,2) NOT NULL DEFAULT 0,
            maks_diskon DECIMAL(12,2) NOT NULL DEFAULT 0,
            kuota INT NOT NULL DEFAULT 0,
            terpakai INT NOT NULL DEFAULT 0,
            mulai DATE DEFAULT NULL,
            berakhir DATE DEFAULT NULL,
            aktif TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_code (code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // ---- riwayat stok (barang masuk, terjual, retur, penyesuaian) ----
        @mysqli_query($k, "CREATE TABLE IF NOT EXISTS stock_movements (
            id INT AUTO_INCREMENT PRIMARY KEY,
            product_id INT NOT NULL,
            variant_id INT NOT NULL DEFAULT 0,
            tipe ENUM('awal','masuk','keluar','retur','penyesuaian') NOT NULL,
            qty INT NOT NULL,
            stok_sebelum INT NOT NULL DEFAULT 0,
            stok_sesudah INT NOT NULL DEFAULT 0,
            harga_beli DECIMAL(12,2) DEFAULT NULL,
            supplier VARCHAR(120) DEFAULT NULL,
            ref_type VARCHAR(20) DEFAULT NULL,
            ref_id INT DEFAULT NULL,
            catatan VARCHAR(255) DEFAULT NULL,
            user_id INT DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_prod (product_id, variant_id),
            KEY idx_waktu (created_at),
            KEY idx_tipe (tipe)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // saldo awal: sekali saja, saat tabel riwayat masih kosong
        $kosong = @mysqli_query($k, "SELECT COUNT(*) AS n FROM stock_movements");
        if ($kosong && (int) mysqli_fetch_assoc($kosong)['n'] === 0) {
            @mysqli_query($k, "INSERT INTO stock_movements (product_id, variant_id, tipe, qty, stok_sebelum, stok_sesudah, ref_type, catatan)
                SELECT p.id, 0, 'awal', p.stock, 0, p.stock, 'sistem', 'Saldo awal saat pencatatan stok diaktifkan'
                FROM products p
                WHERE p.stock > 0 AND p.id NOT IN (SELECT DISTINCT product_id FROM product_variants)");
            @mysqli_query($k, "INSERT INTO stock_movements (product_id, variant_id, tipe, qty, stok_sebelum, stok_sesudah, ref_type, catatan)
                SELECT v.product_id, v.id, 'awal', v.stok, 0, v.stok, 'sistem', 'Saldo awal saat pencatatan stok diaktifkan'
                FROM product_variants v WHERE v.stok > 0");
        }

        $_SESSION['schema_v'] = SCHEMA_VERSION;
    }
}
