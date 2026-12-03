<?php
/**
 * includes/helpers.php
 * Fungsi kecil yang dipakai di banyak halaman.
 */

// Escape output HTML (anti-XSS)
if (!function_exists('h')) {
    function h($teks)
    {
        return htmlspecialchars((string) $teks, ENT_QUOTES, 'UTF-8');
    }
}

// Format rupiah: 150000 -> "150.000"
if (!function_exists('rp')) {
    function rp($angka)
    {
        return number_format((float) $angka, 0, ',', '.');
    }
}

// Escape string untuk query mysqli (dipakai kalau belum pakai prepared statement)
if (!function_exists('esc')) {
    function esc($koneksi, $teks)
    {
        return mysqli_real_escape_string($koneksi, (string) $teks);
    }
}

// URL aset + versi (waktu ubah file) supaya browser selalu memuat CSS/JS terbaru.
// Contoh: asset_v('../', 'assets/css/theme.css') -> ../assets/css/theme.css?v=1732190000
if (!function_exists('asset_v')) {
    function asset_v($prefix, $rel)
    {
        $file = dirname(__DIR__) . '/' . $rel;
        $v = file_exists($file) ? filemtime($file) : time();
        return $prefix . $rel . '?v=' . $v;
    }
}

// Bintang rating: 4.3 -> bintang terisi 86% (CSS .stars di store.css)
if (!function_exists('stars_html')) {
    function stars_html($avg)
    {
        $avg = max(0, min(5, (float) $avg));
        $pct = round($avg / 5 * 100);
        return '<span class="stars" role="img" aria-label="' . number_format($avg, 1) . ' dari 5">'
             . '<i style="width:' . $pct . '%">★★★★★</i>★★★★★</span>';
    }
}

// Buat tabel ulasan otomatis bila belum ada (aman dipanggil berulang; dicek sekali per sesi)
if (!function_exists('ensure_reviews_table')) {
    function ensure_reviews_table($koneksi)
    {
        if (!empty($_SESSION['reviews_tbl2'])) {
            return;
        }
        mysqli_query($koneksi, "
            CREATE TABLE IF NOT EXISTS product_reviews (
                id INT AUTO_INCREMENT PRIMARY KEY,
                product_id INT NOT NULL,
                user_id INT NOT NULL,
                rating TINYINT NOT NULL,
                comment TEXT,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_user_product (product_id, user_id),
                KEY idx_product (product_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        // moderasi admin: ulasan baru berstatus 'pending' dan baru tampil di detail produk setelah disetujui ('tampil').
        // Ulasan lama otomatis 'tampil' (DEFAULT), jadi tidak hilang.
        $ada = [];
        $rs = mysqli_query($koneksi, "SHOW COLUMNS FROM product_reviews");
        while ($rs && ($c = mysqli_fetch_assoc($rs))) { $ada[$c['Field']] = true; }
        if (empty($ada['status']))   { mysqli_query($koneksi, "ALTER TABLE product_reviews ADD status VARCHAR(12) NOT NULL DEFAULT 'tampil'"); }
        if (empty($ada['order_id'])) { mysqli_query($koneksi, "ALTER TABLE product_reviews ADD order_id INT NULL"); }
        // ulasan kurir (satu per pesanan), hanya dilihat admin
        mysqli_query($koneksi, "
            CREATE TABLE IF NOT EXISTS courier_reviews (
                id INT AUTO_INCREMENT PRIMARY KEY,
                order_id INT NOT NULL,
                user_id INT NOT NULL,
                courier VARCHAR(60) DEFAULT NULL,
                rating TINYINT NOT NULL,
                comment TEXT,
                status VARCHAR(12) NOT NULL DEFAULT 'pending',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_order (order_id),
                KEY idx_user (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $_SESSION['reviews_tbl2'] = 1;
    }
}

// URL gambar produk yang tahan banting:
//  - menerima nilai DB "foto.png", "uploads/foto.png", atau berisi backslash/spasi/karakter khusus
//  - memastikan file benar-benar ada di folder uploads; kalau tidak ada -> no-image.png
//  - meng-encode nama file (spasi, #, %, +, kurung, dll.) agar URL valid
if (!function_exists('img_url')) {
    function img_url($ROOT, $file)
    {
        $fallback = $ROOT . 'uploads/no-image.png';
        $file = trim((string) $file);
        if ($file === '') {
            return $fallback;
        }
        $file = ltrim(str_replace('\\', '/', $file), '/');
        if (stripos($file, 'uploads/') === 0) {
            $file = substr($file, 8);
        }
        $dir = dirname(__DIR__) . '/uploads/';
        if (!is_file($dir . $file)) {
            $dec = rawurldecode($file);
            if ($dec !== $file && is_file($dir . $dec)) {
                $file = $dec;
            } else {
                return $fallback;
            }
        }
        return $ROOT . 'uploads/' . implode('/', array_map('rawurlencode', explode('/', $file)));
    }
}

// =====================================================================
// PENGATURAN TOKO (tabel `settings`, dibuat otomatis; diubah dari admin > Pengaturan)
// =====================================================================
if (!function_exists('setting_defaults')) {
    function setting_defaults()
    {
        return [
            'nama_toko'        => 'Sport Berkah Sahabat',
            'tagline'          => 'Perlengkapan Olahraga Original',
            'alamat'           => 'Jl. Contoh No. 1, Sanden, Bantul, DI Yogyakarta',
            'telepon'          => '0857-2637-4971',
            'email'            => 'ammarhayyan80@gmail.com',
            'jam'              => 'Senin - Sabtu, 08.00 - 17.00 WIB',
            'whatsapp'         => 'https://wa.me/085726374971',
            'instagram'        => 'https://instagram.com/',
            'facebook'         => 'https://facebook.com/',
            'tiktok'           => 'https://tiktok.com/',
            'min_gratis_ongkir'=> '150000',
            'pengumuman'       => 'Gratis ongkir min. belanja Rp150.000',
            'ongkir_reguler'   => '15000',
            'ongkir_express'   => '30000',
            'bank_rekening'    => 'BCA 1234567890 a.n. Sport Berkah Sahabat',
            'batas_bayar_jam'  => '24',
            // --- tampilan beranda (diubah dari admin > Pengaturan) ---
            'hero_lencana'     => 'Toko olahraga terpercaya',
            'strip1_judul'     => '100% Original',
            'strip1_sub'       => 'Dijamin asli',
            'strip2_judul'     => 'QRIS & COD',
            'strip2_sub'       => 'Bayar mudah',
            'strip3_judul'     => 'Siap Kirim',
            'strip3_sub'       => 'Bisa dilacak',
            'kartu1_label'     => 'Pilihan pembeli',
            'kartu1_judul'     => 'Produk Terlaris',
            'kartu1_tombol'    => 'Lihat sekarang',
            'kartu1_warna_a'   => '#111827',
            'kartu1_warna_b'   => '#374151',
            'kartu2_label'     => 'Harga hemat',
            'kartu2_judul'     => 'Mulai Rp {harga}',
            'kartu2_tombol'    => 'Cek promo',
            'kartu2_warna_a'   => '#f59e0b',
            'kartu2_warna_b'   => '#f97316',
            'terlaris_jumlah'  => '2',
        ];
    }
}

if (!function_exists('settings_all')) {
    function settings_all($koneksi)
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $cache = setting_defaults();
        mysqli_query($koneksi, "
            CREATE TABLE IF NOT EXISTS settings (
                k VARCHAR(60) NOT NULL PRIMARY KEY,
                v TEXT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $rs = mysqli_query($koneksi, "SELECT k, v FROM settings");
        if ($rs) {
            while ($r = mysqli_fetch_assoc($rs)) {
                if (array_key_exists($r['k'], $cache) && $r['v'] !== null) {
                    $cache[$r['k']] = trim($r['v']);
                }
            }
        }
        return $cache;
    }
}

if (!function_exists('setting')) {
    function setting($koneksi, $key, $default = '')
    {
        $all = settings_all($koneksi);
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }
}

if (!function_exists('setting_save')) {
    function setting_save($koneksi, $key, $value)
    {
        settings_all($koneksi); // pastikan tabel ada
        $st = mysqli_prepare($koneksi, "INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)");
        mysqli_stmt_bind_param($st, "ss", $key, $value);
        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
    }
}

// nomor telepon -> format untuk tautan tel: (+62...)
if (!function_exists('tel_link')) {
    function tel_link($telp)
    {
        $d = preg_replace('/\D+/', '', (string) $telp);
        if ($d === '') return '';
        if (strpos($d, '0') === 0) $d = '62' . substr($d, 1);
        return '+' . $d;
    }
}

// =====================================================================
// CSRF sederhana untuk form POST (pembatalan pesanan, upload bukti, dll.)
// =====================================================================
if (!function_exists('csrf_token')) {
    function csrf_token()
    {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(16));
        }
        return $_SESSION['csrf'];
    }
}
if (!function_exists('csrf_ok')) {
    function csrf_ok($t)
    {
        return !empty($_SESSION['csrf']) && is_string($t) && hash_equals($_SESSION['csrf'], $t);
    }
}
if (!function_exists('csrf_field')) {
    function csrf_field()
    {
        return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
    }
}

// Waktu relatif ramah: "5 menit lalu", "kemarin", atau tanggal
if (!function_exists('waktu_lalu')) {
    function waktu_lalu($ts)
    {
        $t = is_numeric($ts) ? (int) $ts : strtotime((string) $ts);
        if (!$t) return '';
        $d = time() - $t;
        if ($d < 60) return 'baru saja';
        if ($d < 3600) return floor($d / 60) . ' menit lalu';
        if ($d < 86400) return floor($d / 3600) . ' jam lalu';
        if ($d < 172800) return 'kemarin';
        return date('d M Y', $t);
    }
}
