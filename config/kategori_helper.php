<?php
/**
 * Helper kategori produk - Sport Berkah
 * Dipakai supaya daftar kategori & filter ikut otomatis dari tabel `categories`.
 * Tambah kategori baru lewat database, tidak perlu ubah kode lagi.
 */

// "Sepak Bola & Futsal" -> "sepak-bola-dan-futsal" (dipakai di URL ?kategori=...)
function kategori_slug($nama)
{
    $s = strtolower(trim((string)$nama));
    $s = str_replace('&', ' dan ', $s);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    return trim($s, '-');
}

// Pilih ikon Font Awesome berdasarkan kata kunci pada nama kategori
function kategori_icon($nama)
{
    $n = strtolower((string)$nama);
    $peta = [
        'renang'      => 'fa-person-swimming',
        'sepak'       => 'fa-futbol',
        'futsal'      => 'fa-futbol',
        'bola voli'   => 'fa-volleyball',
        'voli'        => 'fa-volleyball',
        'basket'      => 'fa-basketball',
        'bulu tangkis'=> 'fa-table-tennis-paddle-ball',
        'badminton'   => 'fa-table-tennis-paddle-ball',
        'tenis'       => 'fa-table-tennis-paddle-ball',
        'lari'        => 'fa-person-running',
        'sepatu'      => 'fa-shoe-prints',
        'fitness'     => 'fa-dumbbell',
        'gym'         => 'fa-dumbbell',
        'bela diri'   => 'fa-hand-fist',
        'sepeda'      => 'fa-bicycle',
        'outdoor'     => 'fa-mountain-sun',
        'jersey'      => 'fa-shirt',
        'pakaian'     => 'fa-shirt',
        'tas'         => 'fa-bag-shopping',
        'aksesoris'   => 'fa-bag-shopping',
    ];
    foreach ($peta as $kata => $ikon) {
        if (strpos($n, $kata) !== false) return $ikon;
    }
    return 'fa-tag';
}


/* ---------------------------------------------------------------
 * Kategori bercabang (induk -> sub-kategori) lewat kolom categories.parent_id
 * Jika kolom belum ada (migration_subkategori.sql belum dijalankan),
 * semua fungsi di bawah tetap jalan: semua kategori dianggap kategori utama.
 * --------------------------------------------------------------- */
function kategori_ada_parent($koneksi)
{
    static $ada = null;
    if ($ada === null) {
        $rs  = mysqli_query($koneksi, "SHOW COLUMNS FROM categories LIKE 'parent_id'");
        $ada = $rs && mysqli_num_rows($rs) > 0;
    }
    return $ada;
}

// Hasil: [ ['id','nama','slug','icon','anak'=>[ ['id','nama','slug'], ... ]], ... ]
function kategori_pohon($koneksi)
{
    $punya = kategori_ada_parent($koneksi);
    $rs    = mysqli_query($koneksi, $punya
        ? "SELECT id, category_name, parent_id FROM categories ORDER BY id"
        : "SELECT id, category_name, NULL AS parent_id FROM categories ORDER BY id");
    $induk = [];
    $anak  = [];
    while ($r = mysqli_fetch_assoc($rs)) {
        if ($r['parent_id'] === null || (int) $r['parent_id'] === 0) {
            $induk[(int) $r['id']] = [
                'id'   => (int) $r['id'],
                'nama' => $r['category_name'],
                'slug' => kategori_slug($r['category_name']),
                'icon' => kategori_icon($r['category_name']),
                'anak' => [],
            ];
        } else {
            $anak[] = $r;
        }
    }
    foreach ($anak as $r) {
        $pid = (int) $r['parent_id'];
        if (!isset($induk[$pid])) continue;   // induk tidak ditemukan: lewati
        $induk[$pid]['anak'][] = [
            'id'   => (int) $r['id'],
            'nama' => $r['category_name'],
            'slug' => kategori_slug($r['category_name']),
        ];
    }
    return array_values($induk);
}