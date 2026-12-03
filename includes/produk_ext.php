<?php
/**
 * includes/produk_ext.php
 * Fitur tambahan produk: foto banyak, deskripsi, spesifikasi, harga coret,
 * favorit, foto ulasan, balasan penjual, dan tombol "membantu".
 * Tabel/kolom dibuat otomatis, tidak perlu impor SQL manual.
 */
require_once __DIR__ . '/helpers.php';

function ensure_produk_ext($koneksi)
{
    static $sudah = false;
    if ($sudah) { return; }
    $sudah = true;

    ensure_reviews_table($koneksi);

    $kolom = [
        'products' => [
            'description'    => 'TEXT NULL',
            'specs'          => 'TEXT NULL',
            'original_price' => 'DECIMAL(12,2) NULL',
        ],
        'product_reviews' => [
            'photos'     => 'TEXT NULL',
            'reply'      => 'TEXT NULL',
            'replied_at' => 'DATETIME NULL',
        ],
    ];
    foreach ($kolom as $tabel => $daftar) {
        $ada = [];
        $rs = mysqli_query($koneksi, "SHOW COLUMNS FROM `$tabel`");
        if (!$rs) { continue; }
        while ($r = mysqli_fetch_assoc($rs)) { $ada[$r['Field']] = true; }
        foreach ($daftar as $nama => $tipe) {
            if (empty($ada[$nama])) { mysqli_query($koneksi, "ALTER TABLE `$tabel` ADD `$nama` $tipe"); }
        }
    }

    mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS product_images (
        id INT AUTO_INCREMENT PRIMARY KEY, product_id INT NOT NULL, image VARCHAR(255) NOT NULL, KEY (product_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS product_favorites (
        product_id INT NOT NULL, user_id INT NOT NULL, PRIMARY KEY (product_id, user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS review_likes (
        review_id INT NOT NULL, user_id INT NOT NULL, PRIMARY KEY (review_id, user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

// persen diskon; 0 bila harga coret kosong / tidak lebih tinggi dari harga jual
function diskon_persen($harga, $asli)
{
    $harga = (float) $harga;
    $asli  = (float) $asli;
    return ($asli > $harga && $asli > 0) ? (int) floor(($asli - $harga) / $asli * 100) : 0;
}

/**
 * Menyimpan beberapa gambar dari <input type="file" name="..[]" multiple>.
 * Isi file diperiksa dan ekstensi ditentukan dari jenis gambarnya.
 * Mengembalikan daftar nama file; $pesan diisi bila ada yang ditolak.
 */
function simpan_banyak_gambar($field, $subdir, $maks, $maksByte, &$pesan)
{
    $hasil = [];
    if (empty($_FILES[$field]['name']) || !is_array($_FILES[$field]['name'])) { return $hasil; }

    $jenis = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    $dir = dirname(__DIR__) . '/uploads/' . $subdir;
    if (!is_dir($dir)) { mkdir($dir, 0775, true); }

    foreach ($_FILES[$field]['name'] as $i => $asal) {
        $err = $_FILES[$field]['error'][$i];
        if ($err === UPLOAD_ERR_NO_FILE) { continue; }
        if (count($hasil) >= $maks) { $pesan = "Maksimal $maks foto."; break; }
        $tmp = $_FILES[$field]['tmp_name'][$i];
        if ($err !== UPLOAD_ERR_OK || $_FILES[$field]['size'][$i] > $maksByte) {
            $pesan = 'Ukuran tiap foto maksimal ' . round($maksByte / 1048576) . ' MB.';
            continue;
        }
        $info = @getimagesize($tmp);
        if (!$info || !isset($jenis[$info[2]])) { $pesan = 'Foto harus berformat JPG, PNG, atau WEBP.'; continue; }
        $nama = time() . '_' . bin2hex(random_bytes(6)) . '.' . $jenis[$info[2]];
        if (move_uploaded_file($tmp, $dir . '/' . $nama)) { $hasil[] = $nama; }
        else { $pesan = 'Gagal mengunggah foto.'; }
    }
    return $hasil;
}

// hapus file foto ulasan ("a.jpg,b.jpg")
function hapus_foto_ulasan($daftar)
{
    foreach (array_filter(explode(',', (string) $daftar)) as $f) {
        $path = dirname(__DIR__) . '/uploads/ulasan/' . basename($f);
        if (is_file($path)) { @unlink($path); }
    }
}
