<?php
/**
 * includes/store_home.php
 * Beranda toko (hero, kategori, terlaris, ranking, katalog). Dipakai oleh:
 *   - /index.php            (pengunjung / belum login)   -> $ROOT = '',   $CUST = 'customer/'
 *   - /customer/index.php   (customer sudah login)       -> $ROOT = '../', $CUST = ''
 *
 * Variabel dari pemanggil:
 *   $ROOT, $CUST        lihat store_header.php
 *   $body_prepend       (opsional) path file PHP yang di-include tepat setelah <body> (mis. intro splash)
 */
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../config/kategori_helper.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/product_card.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/admin_ext.php';
flash_sync($koneksi);   // flash sale: harga mulai/kembali otomatis sesuai jadwal dari admin

$ROOT = isset($ROOT) ? $ROOT : '';
$CUST = isset($CUST) ? $CUST : '';

// admin yang sedang "Lihat toko" diperlakukan seperti customer di sini, supaya klik produk membuka detail (bukan memantul ke login -> dasbor)
$is_customer = isset($_SESSION['user_id']) && in_array(($_SESSION['role'] ?? ''), ['customer', 'admin'], true);
$nama_user   = $_SESSION['name'] ?? ($_SESSION['username'] ?? 'Pelanggan');

// ---------- KATEGORI (otomatis dari tabel categories; induk + sub-kategori) ----------
$kategoriAktif = isset($_GET['kategori']) ? trim($_GET['kategori']) : 'semua';
$kategoriPohon = kategori_pohon($koneksi);
$kategoriList  = [];   // kategori utama saja (grid, chip, dropdown)
$kategoriSemua = [];   // utama + sub-kategori (untuk filter lewat URL)
$indukDari     = [];   // id sub-kategori => id induknya
foreach ($kategoriPohon as $k) {
    $ids = [$k['id']];
    foreach ($k['anak'] as $an) { $ids[] = $an['id']; $indukDari[$an['id']] = $k['id']; }
    $kategoriList[$k['slug']] = ['id' => $k['id'], 'nama' => $k['nama'], 'icon' => $k['icon']];
    $kategoriSemua[$k['slug']] = ['id' => $k['id'], 'nama' => $k['nama'], 'icon' => $k['icon'], 'ids' => $ids];
    foreach ($k['anak'] as $an) {
        $kategoriSemua[$an['slug']] = ['id' => $an['id'], 'nama' => $an['nama'], 'icon' => $k['icon'], 'ids' => [$an['id']]];
    }
}
if ($kategoriAktif !== 'semua' && !isset($kategoriSemua[$kategoriAktif])) {
    $kategoriAktif = 'semua';
}

// ---------- PENCARIAN & URUTAN ----------
$q    = isset($_GET['q']) ? trim($_GET['q']) : '';
$urut = $_GET['urut'] ?? 'baru';
$orderBy = [
    'baru'    => 'products.id DESC',
    'terlaris'=> 'sold DESC, products.id DESC',
    'murah'   => 'products.price ASC',
    'mahal'   => 'products.price DESC',
    'nama'    => 'products.name ASC',
];
if (!isset($orderBy[$urut])) {
    $urut = 'baru';
}

$promoJenis = $_GET['promo'] ?? '';
$promo = in_array($promoJenis, ['flash', 'hemat'], true);   // ?promo=flash -> produk flash sale berjalan; ?promo=hemat -> produk berstok termurah
if (!$promo) { $promoJenis = ''; }
if ($promoJenis === 'hemat' && !isset($_GET['urut'])) { $urut = 'murah'; }
$where = [];
if ($promoJenis === 'flash') {
    $where[] = 'products.flash_state = 1 AND products.flash_end > NOW() AND products.stock > 0';
} elseif ($promoJenis === 'hemat') {
    $where[] = 'products.stock > 0';
}
if ($kategoriAktif !== 'semua') {
    $where[] = 'products.category_id IN (' . implode(',', array_map('intval', $kategoriSemua[$kategoriAktif]['ids'])) . ')';
}
if ($q !== '') {
    $where[] = "products.name LIKE '%" . mysqli_real_escape_string($koneksi, $q) . "%'";
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

ensure_reviews_table($koneksi);
require_once __DIR__ . '/produk_ext.php';
ensure_produk_ext($koneksi);   // kolom harga coret dipakai kartu produk

// ---------- AJAX: tombol hati (favorit) pada kartu produk ----------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['ex_fav'])) {
    header('Content-Type: application/json; charset=UTF-8');
    $ex_fu = (int) ($_SESSION['user_id'] ?? 0);
    $ex_fp = (int) $_POST['ex_fav'];
    if ($ex_fu <= 0) { echo json_encode(['ok' => false, 'login' => true]); exit(); }
    if (($_SESSION['role'] ?? '') !== 'customer') { echo json_encode(['ok' => false, 'msg' => 'Favorit hanya untuk akun pelanggan']); exit(); }
    if (!csrf_ok($_POST['csrf'] ?? '')) { http_response_code(419); echo json_encode(['ok' => false, 'msg' => 'Sesi berakhir, muat ulang halaman']); exit(); }
    try {
        $c1 = mysqli_query($koneksi, "SELECT 1 FROM products WHERE id = $ex_fp");
        if (!$c1 || !mysqli_num_rows($c1)) { echo json_encode(['ok' => false, 'msg' => 'Produk tidak ditemukan']); exit(); }
        $c2 = mysqli_query($koneksi, "SELECT 1 FROM product_favorites WHERE product_id = $ex_fp AND user_id = $ex_fu");
        if ($c2 && mysqli_num_rows($c2)) {
            mysqli_query($koneksi, "DELETE FROM product_favorites WHERE product_id = $ex_fp AND user_id = $ex_fu");
            $ex_on = false;
        } else {
            mysqli_query($koneksi, "INSERT INTO product_favorites (product_id, user_id) VALUES ($ex_fp, $ex_fu)");
            $ex_on = true;
        }
        $c3 = mysqli_query($koneksi, "SELECT COUNT(*) AS n FROM product_favorites WHERE user_id = $ex_fu");
        echo json_encode(['ok' => true, 'on' => $ex_on, 'n' => $c3 ? (int) mysqli_fetch_assoc($c3)['n'] : 0]);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'msg' => 'Gagal menyimpan favorit']);
    }
    exit();
}

$produk = mysqli_fetch_all(mysqli_query($koneksi, "
    SELECT products.*, categories.category_name, COALESCE(s.sold, 0) AS sold,
           COALESCE(rv.avg_rating, 0) AS avg_rating, COALESCE(rv.review_count, 0) AS review_count
    FROM products
    LEFT JOIN categories ON products.category_id = categories.id
    LEFT JOIN (
        SELECT oi.product_id, SUM(oi.quantity) AS sold
        FROM order_items oi
        JOIN orders o ON o.id = oi.order_id
        WHERE o.status = 'selesai'
        GROUP BY oi.product_id
    ) s ON s.product_id = products.id
    LEFT JOIN (
        SELECT product_id, AVG(rating) AS avg_rating, COUNT(*) AS review_count
        FROM product_reviews WHERE status = 'tampil' GROUP BY product_id
    ) rv ON rv.product_id = products.id
    $whereSql
    ORDER BY {$orderBy[$urut]}
    " . ($promoJenis === 'hemat' ? 'LIMIT 20' : '') . "
"), MYSQLI_ASSOC);

// jumlah produk per kategori + total
$jumlah = [];
$totalSemua = 0;
$rsJml = mysqli_query($koneksi, "SELECT category_id, COUNT(*) AS n FROM products GROUP BY category_id");
while ($r = mysqli_fetch_assoc($rsJml)) {
    $jumlah[(int) $r['category_id']] = (int) $r['n'];
    $totalSemua += (int) $r['n'];
}

// jumlah produk kategori utama = produk di kategori itu + semua sub-kategorinya
foreach ($kategoriPohon as $k) {
    foreach ($k['anak'] as $an) {
        $jumlah[$k['id']] = ($jumlah[$k['id']] ?? 0) + ($jumlah[$an['id']] ?? 0);
    }
}

$filtering = ($q !== '' || $kategoriAktif !== 'semua' || $promo);
$judulRak  = $kategoriAktif === 'semua' ? 'Semua Produk' : $kategoriSemua[$kategoriAktif]['nama'];
if ($q !== '' && $kategoriAktif === 'semua') {
    $judulRak = 'Hasil Pencarian';
}
if ($promoJenis === 'flash') { $judulRak = 'Flash Sale'; }
if ($promoJenis === 'hemat') { $judulRak = 'Harga Hemat'; }

// helper pembuat URL filter (mempertahankan q & urut)
if (!function_exists('url_filter')) {
    function url_filter($kategori, $q, $urut)
    {
        $p = [];
        if ($kategori !== 'semua') $p['kategori'] = $kategori;
        if ($q !== '')             $p['q'] = $q;
        if ($urut !== 'baru')      $p['urut'] = $urut;
        return 'index.php' . ($p ? '?' . http_build_query($p) : '') . '#produk';
    }
}

// ---------- Data untuk blok beranda (hanya saat tidak sedang mencari) ----------
$kartuProd1 = $kartuProd2 = null;   // produk di dua kartu samping banner
$sering = [];   // "Sering dicari": produk terlaris, lalu terbaru
$hemat  = [];   // "Harga hemat": harga paling terjangkau yang masih ada stok
$promoImg = [];
if (!$filtering) {
    $salin = $produk;
    usort($salin, function ($a, $b) {
        if ((int) $a['sold'] !== (int) $b['sold']) return (int) $b['sold'] - (int) $a['sold'];
        return (int) $b['id'] - (int) $a['id'];
    });
    $terlarisJml = max(2, min(6, (int) setting($koneksi, 'terlaris_jumlah', '2')));
    $sering = array_slice($salin, 0, $terlarisJml);   // urut: paling banyak terjual (pesanan selesai), seri -> terbaru

    $ada = array_values(array_filter($produk, function ($p) { return (int) $p['stock'] > 0; }));
    usort($ada, function ($a, $b) { return $a['price'] <=> $b['price']; });
    $hematJml = (int) setting($koneksi, 'hemat_jumlah', '5');
    if (!in_array($hematJml, [5, 8, 10], true)) { $hematJml = 5; }
    $hemat = array_slice($ada, 0, $hematJml);

    // foto bulat di dua kartu samping (otomatis): [1] kartu atas = produk terlaris,
    // [2] kartu bawah = produk termurah yang ada stok. Hanya produk yang file fotonya benar-benar ada,
    // dan tiap lingkaran memakai produk berbeda (kalau produknya cukup) supaya tidak terlihat kembar.
    $terbaru = $produk;
    usort($terbaru, function ($a, $b) { return (int) $b['id'] - (int) $a['id']; });
    $punyaFoto = function ($p) use ($ROOT) {
        return is_array($p) && !empty($p['image']) && img_url($ROOT, $p['image']) !== $ROOT . 'uploads/no-image.png';
    };
    $fotoDipakai = [];
    $pilihFoto = function (array $daftar) use (&$fotoDipakai, $punyaFoto) {
        foreach ($daftar as $p) {                                   // utamakan produk yang belum dipakai lingkaran lain
            if ($punyaFoto($p) && !isset($fotoDipakai[(int) $p['id']])) { $fotoDipakai[(int) $p['id']] = true; return $p; }
        }
        foreach ($daftar as $p) { if ($punyaFoto($p)) return $p; }   // produk sedikit: boleh sama
        return $daftar[0] ?? null;
    };
    $kartuProd2 = $pilihFoto($ada);       // termurah  -> kartu bawah (foto + tautan ke produk ini)
    $kartuProd1 = $pilihFoto($salin);     // terlaris  -> kartu atas  (foto + tautan ke produk ini)
    $fotoKartu = function ($p) use ($punyaFoto) { return $punyaFoto($p) ? $p['image'] : 'no-image.png'; };
    $promoImg = [$fotoKartu($kartuProd1), $fotoKartu($kartuProd1), $fotoKartu($kartuProd2)];   // [0] tidak dipakai
}

$statProduk  = $totalSemua;
$statKat     = count($kategoriList);
$statTerjual = 0;
foreach ($produk as $pp) { $statTerjual += (int) $pp['sold']; }
$hargaMulai  = $hemat ? $hemat[0]['price'] : 0;

$namaToko = setting($koneksi, 'nama_toko');
// gambar latar landing: uploads/hero-latar.jpg (ganti file ini untuk mengubah latar)
$heroBg = is_file(dirname(__DIR__) . '/uploads/hero-latar.jpg') ? img_url($ROOT, 'hero-latar.jpg') : '';

// banner & promo dari admin (admin > Banner & Promo). Bila kosong, tampil hero bawaan.
$bnList = [];
foreach (banner_aktif($koneksi) as $bn) {
    $lnk = trim((string) $bn['link']);
    if ($lnk === '' || preg_match('#^(index\.php)?\#?$#i', $lnk)) { $lnk = '#produk'; }              // kosong / "#" / "index.php" -> ke katalog
    elseif (preg_match('#^index\.php\#([A-Za-z][\w-]*)$#i', $lnk, $mh)) { $lnk = '#' . $mh[1]; }    // index.php#produk -> loncat di halaman ini
    elseif (preg_match('#^index\.php#i', $lnk)) { /* beranda yang sedang dibuka (publik maupun customer): tanpa awalan folder */ }
    elseif (!preg_match('#^(https?://|/|\#)#i', $lnk)) { $lnk = $ROOT . $lnk; }
    $bnList[] = [
        'judul' => $bn['judul'], 'sub' => (string) $bn['subjudul'], 'tombol' => $bn['tombol_teks'] !== '' && $bn['tombol_teks'] !== null ? $bn['tombol_teks'] : 'Belanja Sekarang',
        'link' => $lnk, 'warna' => $bn['warna'],
        'img' => (!empty($bn['gambar']) && is_file(dirname(__DIR__) . '/uploads/banner/' . basename($bn['gambar']))) ? img_url($ROOT, 'banner/' . $bn['gambar']) : '',
    ];
}
$bn0 = $bnList[0] ?? null;

$pesan_sukses = $_SESSION['pesan_sukses'] ?? '';
$pesan_gagal  = $_SESSION['pesan_gagal'] ?? '';
unset($_SESSION['pesan_sukses'], $_SESSION['pesan_gagal']);

// =====================================================================
// DATA FITUR TAMBAHAN BERANDA (flash sale, voucher, terbaru, rekomendasi,
// testimoni, statistik, panel pelanggan). Semua aman: gagal query = bagian itu disembunyikan.
// =====================================================================
$ex_login   = isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'customer';
$ex_uid     = $ex_login ? (int) $_SESSION['user_id'] : 0;
$ex_flash   = [];      // produk flash sale yang sedang berjalan
$ex_flash_end = '';    // waktu berakhir paling dekat (untuk hitung mundur)
$ex_voucher = [];      // voucher aktif
$ex_baru    = [];      // produk terbaru
$ex_rekom   = [];      // rekomendasi (personal bila sudah pernah belanja)
$ex_rekom_personal = false;
$ex_testi   = [];      // ulasan pelanggan
$ex_stat    = ['pelanggan' => 0, 'rating' => 0.0, 'ulasan' => 0, 'terjual' => 0, 'produk' => 0, 'kategori' => 0];
$ex_panel   = null;    // ringkasan akun pelanggan

// whatsapp: pastikan format wa.me memakai kode negara (0857... -> 62857...)
$ex_wa = trim((string) setting($koneksi, 'whatsapp'));
if ($ex_wa !== '' && preg_match('#^(https?://wa\.me/)0(\d+)#i', $ex_wa, $m)) {
    $ex_wa = $m[1] . '62' . $m[2];
}

if (!function_exists('ex_nama_samar')) {
    /** "Budi Santoso" -> "Budi S." (privasi pelanggan) */
    function ex_nama_samar($nama)
    {
        $nama = trim(preg_replace('/\s+/', ' ', (string) $nama));
        if ($nama === '') { return 'Pelanggan'; }
        $p = explode(' ', $nama);
        $dep = mb_substr($p[0], 0, 14);
        return isset($p[1]) ? $dep . ' ' . mb_strtoupper(mb_substr($p[1], 0, 1)) . '.' : $dep;
    }
}
if (!function_exists('ex_voucher_label')) {
    function ex_voucher_label($v)
    {
        $n = (float) $v['nilai'];
        return $v['tipe'] === 'persen' ? rtrim(rtrim(number_format($n, 1, ',', ''), '0'), ',') . '%' : 'Rp' . rp($n);
    }
}

if (!$filtering) {
    try {
        // ---- Flash sale: diambil dari $produk (kolom flash_* diisi admin) ----
        foreach ($produk as $pp) {
            if ((int) ($pp['flash_state'] ?? 0) === 1 && (int) $pp['stock'] > 0 && !empty($pp['flash_end']) && strtotime($pp['flash_end']) > time()) {
                $ex_flash[] = $pp;
                if ($ex_flash_end === '' || strtotime($pp['flash_end']) < strtotime($ex_flash_end)) { $ex_flash_end = $pp['flash_end']; }
            }
        }
        $ex_flash = array_slice($ex_flash, 0, 12);

        // ---- Voucher yang masih berlaku ----
        $rv = mysqli_query($koneksi, "SELECT * FROM vouchers
            WHERE aktif = 1 AND (mulai IS NULL OR mulai <= CURDATE()) AND (berakhir IS NULL OR berakhir >= CURDATE())
              AND (kuota = 0 OR terpakai < kuota)
            ORDER BY id DESC LIMIT 6");
        if ($rv) { $ex_voucher = mysqli_fetch_all($rv, MYSQLI_ASSOC); }

        // ---- Produk terbaru (stok tersedia) ----
        $salinBaru = $produk;
        usort($salinBaru, function ($a, $b) { return (int) $b['id'] - (int) $a['id']; });
        foreach ($salinBaru as $pp) {
            if ((int) $pp['stock'] > 0) { $ex_baru[] = $pp; }
            if (count($ex_baru) >= 12) { break; }
        }

        // ---- Statistik toko ----
        $ex_stat['produk']   = $totalSemua;
        $ex_stat['kategori'] = $statKat;
        $ex_stat['terjual']  = $statTerjual;
        $r1 = mysqli_query($koneksi, "SELECT COUNT(*) AS n FROM users WHERE role = 'customer'");
        if ($r1) { $ex_stat['pelanggan'] = (int) mysqli_fetch_assoc($r1)['n']; }
        $r2 = mysqli_query($koneksi, "SELECT COALESCE(AVG(rating),0) AS a, COUNT(*) AS n FROM product_reviews WHERE status = 'tampil'");
        if ($r2) { $x = mysqli_fetch_assoc($r2); $ex_stat['rating'] = (float) $x['a']; $ex_stat['ulasan'] = (int) $x['n']; }

        // ---- Ulasan pelanggan terbaik ----
        $r3 = mysqli_query($koneksi, "SELECT r.rating, r.comment, r.created_at, r.product_id, p.name AS pname, p.image AS pimage,
                   COALESCE(NULLIF(u.nama_lengkap,''), NULLIF(u.name,''), u.username) AS uname
            FROM product_reviews r
            JOIN products p ON p.id = r.product_id
            LEFT JOIN users u ON u.id = r.user_id
            WHERE r.status = 'tampil' AND r.rating >= 4 AND r.comment IS NOT NULL AND TRIM(r.comment) <> ''
            ORDER BY r.rating DESC, r.id DESC LIMIT 6");
        if ($r3) { $ex_testi = mysqli_fetch_all($r3, MYSQLI_ASSOC); }

        // ---- Khusus pelanggan yang login ----
        if ($ex_login) {
            $c = mysqli_query($koneksi, "SELECT COALESCE(SUM(qty),0) AS n FROM cart_items WHERE user_id = $ex_uid");
            $a = mysqli_query($koneksi, "SELECT COUNT(*) AS n FROM orders WHERE user_id = $ex_uid AND status IN ('pending','diproses','dikirim')");
            $f = mysqli_query($koneksi, "SELECT COUNT(*) AS n FROM product_favorites WHERE user_id = $ex_uid");
            $l = mysqli_query($koneksi, "SELECT id, status, total, created_at, courier, tracking_number FROM orders
                                         WHERE user_id = $ex_uid AND status IN ('pending','diproses','dikirim') ORDER BY id DESC LIMIT 1");
            $ex_panel = [
                'keranjang' => $c ? (int) mysqli_fetch_assoc($c)['n'] : 0,
                'aktif'     => $a ? (int) mysqli_fetch_assoc($a)['n'] : 0,
                'favorit'   => $f ? (int) mysqli_fetch_assoc($f)['n'] : 0,
                'voucher'   => count($ex_voucher),
                'terakhir'  => $l ? (mysqli_fetch_assoc($l) ?: null) : null,
            ];

            // rekomendasi: kategori dari barang yang pernah dibeli, kecuali barang itu sendiri
            $beli = []; $katBeli = [];
            $rb = mysqli_query($koneksi, "SELECT DISTINCT oi.product_id, p.category_id
                FROM order_items oi JOIN orders o ON o.id = oi.order_id JOIN products p ON p.id = oi.product_id
                WHERE o.user_id = $ex_uid AND o.status <> 'dibatalkan'");
            while ($rb && ($x = mysqli_fetch_assoc($rb))) {
                $beli[(int) $x['product_id']] = true;
                $cid = (int) $x['category_id'];
                $katBeli[$indukDari[$cid] ?? $cid] = true;
            }
            $kand = [];
            foreach ($produk as $pp) {
                if ((int) $pp['stock'] <= 0 || isset($beli[(int) $pp['id']])) { continue; }
                $cid = (int) $pp['category_id'];
                if ($katBeli && isset($katBeli[$indukDari[$cid] ?? $cid])) { $kand[] = $pp; }
            }
            if ($kand) { $ex_rekom_personal = true; }
            else {
                foreach ($produk as $pp) { if ((int) $pp['stock'] > 0 && !isset($beli[(int) $pp['id']])) { $kand[] = $pp; } }
            }
            usort($kand, function ($a, $b) { return ((int) $b['sold'] <=> (int) $a['sold']) ?: ((int) $b['id'] <=> (int) $a['id']); });
            $ex_rekom = array_slice($kand, 0, 12);
        }
    } catch (Throwable $e) {
        // fitur tambahan tidak boleh merusak beranda
    }
}

// pembuat tautan & gambar produk untuk blok tambahan
$ex_href = function ($p) use ($is_customer, $CUST, $ROOT) {
    return $is_customer ? $CUST . 'detail.php?id=' . (int) $p['id'] : $ROOT . 'auth/login.php';
};
$ex_img = function ($p) use ($ROOT) {
    return img_url($ROOT, !empty($p['image']) ? $p['image'] : 'no-image.png');
};
// ---- daftar favorit pelanggan (untuk status hati di kartu) ----
$ex_favs = [];
if ($ex_login) {
    try {
        $rf = mysqli_query($koneksi, "SELECT product_id FROM product_favorites WHERE user_id = $ex_uid");
        while ($rf && ($x = mysqli_fetch_assoc($rf))) { $ex_favs[] = (int) $x['product_id']; }
    } catch (Throwable $e) { $ex_favs = []; }
}

// ---- stok tinggal sedikit (urgensi) & kategori pilihan (mosaik) ----
$ex_habis = [];
$ex_olahraga = [];
if (!$filtering) {
    foreach ($produk as $pp) {
        $sk = (int) $pp['stock'];
        if ($sk > 0 && $sk <= 5) { $ex_habis[] = $pp; }
    }
    usort($ex_habis, function ($a, $b) { return ((int) $a['stock'] <=> (int) $b['stock']) ?: ((int) $b['id'] <=> (int) $a['id']); });
    $ex_habis = array_slice($ex_habis, 0, 12);

    $imgKat = [];
    foreach ($produk as $pp) {
        $cid = (int) $pp['category_id'];
        $cid = $indukDari[$cid] ?? $cid;
        if (!isset($imgKat[$cid]) && !empty($pp['image'])) { $imgKat[$cid] = $pp['image']; }
    }
    $tmpKat = [];
    foreach ($kategoriList as $slug => $kt) {
        $n = (int) ($jumlah[$kt['id']] ?? 0);
        if ($n > 0) { $tmpKat[] = ['slug' => $slug, 'nama' => $kt['nama'], 'icon' => $kt['icon'], 'n' => $n, 'img' => $imgKat[$kt['id']] ?? '']; }
    }
    usort($tmpKat, function ($a, $b) { return $b['n'] <=> $a['n']; });
    $ex_olahraga = array_slice($tmpKat, 0, 5);
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($namaToko) ?> - <?= h(setting($koneksi, 'tagline')) ?></title>
<link rel="icon" type="image/png" href="<?= h($ROOT) ?>assets/img/favicon.png?v=2">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;700;900&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= h(asset_v($ROOT, 'assets/css/theme.css')) ?>">
<link rel="stylesheet" href="<?= h(asset_v($ROOT, 'assets/css/store.css')) ?>">
<style>
/* ===== Beranda gaya marketplace (banner + menu ikon + kategori) ===== */
.hm-top{background:#fff;padding:18px 0 0}
.hm-grid{display:grid;grid-template-columns:2fr 1fr;grid-template-rows:1fr 1fr;gap:10px;height:250px}
.hm-big{grid-row:1 / 3;position:relative;display:flex;flex-direction:column;justify-content:space-between;overflow:hidden;border-radius:4px;color:#fff;background:linear-gradient(120deg,#b81a0f 0%,var(--primary,#e8281a) 55%,#ff6a3d 100%);background-size:cover;background-position:center}
.hm-big.has-bg::before{content:"";position:absolute;inset:0;background:linear-gradient(90deg,rgba(0,0,0,.65),rgba(0,0,0,.15))}
.hm-big::after{content:"";position:absolute;right:-60px;top:-70px;width:260px;height:260px;border-radius:50%;background:rgba(255,255,255,.08)}
.hm-big-in{position:relative;z-index:1;display:flex;align-items:center;justify-content:space-between;gap:16px;flex:1;padding:22px 30px 10px}
.hm-big-tx{max-width:72%}
.hm-kick{display:inline-block;margin-bottom:8px;padding:3px 10px;border-radius:50px;background:rgba(255,255,255,.2);font-size:11.5px;font-weight:600}
.hm-big h1{margin:0 0 8px;font-family:var(--font-d,inherit);font-size:28px;line-height:1.15;font-weight:800;color:#fff}
.hm-big h1 em{font-style:normal;color:#ffe08a}
.hm-big p{margin:0 0 14px;font-size:13px;opacity:.92;line-height:1.5}
.hm-btn{display:inline-block;padding:8px 20px;border-radius:3px;background:#fff;color:var(--primary,#e8281a);font-size:13px;font-weight:700}
.hm-strip{position:relative;z-index:1;display:grid;grid-template-columns:repeat(3,1fr);background:rgba(0,0,0,.28)}
.hm-strip div{display:flex;align-items:center;justify-content:center;gap:8px;padding:9px 6px;font-size:11.5px;line-height:1.25}
.hm-strip div+div{border-left:1px solid rgba(255,255,255,.25)}
.hm-strip i{font-size:15px;color:#ffe08a}
.hm-strip b{display:block;font-size:12px}
.hm-sm{position:relative;display:flex;align-items:center;justify-content:space-between;gap:10px;overflow:hidden;padding:0 20px;border-radius:4px;color:#fff}
.hm-sm.a{background:linear-gradient(120deg,#111827,#374151)}
.hm-sm.b{background:linear-gradient(120deg,#f59e0b,#f97316)}
.hm-sm small{display:block;font-size:11px;letter-spacing:.6px;text-transform:uppercase;opacity:.85}
.hm-sm b{display:block;margin:2px 0 4px;font-size:19px;line-height:1.15;font-weight:800}
.hm-sm span.go{font-size:12px;font-weight:600;text-decoration:underline}
.hm-sm>div{position:relative;z-index:1}
.hm-sm.has-bg::before{content:"";position:absolute;inset:0;background:var(--bg) center/cover no-repeat;transition:transform .6s ease}
.hm-sm .im{position:relative;flex:none;width:92px;height:92px;border-radius:50%;background:#fff;overflow:hidden;border:3px solid rgba(255,255,255,.7);box-shadow:0 4px 14px rgba(0,0,0,.22)}
.hm-sm .im::before{content:"";position:absolute;inset:-12px;background:var(--bg) center/cover no-repeat;filter:blur(12px) saturate(1.1);opacity:.85}
.hm-sm .im img{position:relative;display:block;width:100%;height:100%;box-sizing:border-box;padding:6%;object-fit:contain}
.hm-sm.has-bg::after{content:"";position:absolute;inset:0;background:linear-gradient(90deg,rgba(0,0,0,.78) 0%,rgba(0,0,0,.45) 55%,rgba(0,0,0,.12) 100%)}
.hm-menu{display:grid;grid-template-columns:repeat(10,1fr);gap:4px;padding:18px 0 14px}
.hm-menu a{display:flex;flex-direction:column;align-items:center;gap:8px;padding:4px 2px;text-align:center;font-size:12.5px;line-height:1.3;color:#222}
.hm-menu a:hover{color:var(--primary,#e8281a)}
.hm-menu .ic{display:grid;place-items:center;width:46px;height:46px;border-radius:12px;border:1px solid #eee;background:#fff;font-size:19px;transition:transform .15s,box-shadow .15s}
.hm-menu a:hover .ic{transform:translateY(-2px);box-shadow:0 4px 10px rgba(0,0,0,.1)}
.hm-bg{background:#f5f5f5;padding:14px 0 6px}
.hm-cat{background:#fff;margin-bottom:0}
.hm-cat-h{display:flex;align-items:center;justify-content:space-between;padding:16px 20px;border-bottom:1px solid #f0f0f0}
.hm-cat-h h2{margin:0;font-family:inherit;font-size:15px;font-weight:700;letter-spacing:.3px;color:#666;text-transform:uppercase}
.hm-cat-h a{font-size:13px;color:var(--primary,#e8281a)}
.hm-cats{display:grid;grid-template-columns:repeat(auto-fill,minmax(112px,1fr))}
.hm-cats a{display:flex;flex-direction:column;align-items:center;gap:8px;padding:16px 8px 14px;border-right:1px solid #f1f1f1;border-bottom:1px solid #f1f1f1;text-align:center;font-size:13px;line-height:1.3;color:#222;transition:box-shadow .15s}
.hm-cats a:hover{box-shadow:0 0 14px rgba(0,0,0,.12);position:relative;z-index:1}
.hm-cats .im{display:grid;place-items:center;width:76px;height:76px;border-radius:50%;background:#f4f4f4;overflow:hidden;font-size:28px;color:#aaa}
.hm-cats .im img{width:100%;height:100%;object-fit:cover}
.hm-cats small{font-size:11.5px;color:#999}
@media (max-width:900px){
  .hm-grid{height:auto;grid-template-columns:1fr 1fr;grid-template-rows:auto 96px}
  .hm-big{grid-column:1 / -1;grid-row:auto;min-height:230px}
  .hm-menu{grid-template-columns:repeat(5,1fr);row-gap:10px}
}
@media (max-width:560px){
  .hm-big-in{padding:18px 16px 8px}.hm-big-tx{max-width:100%}
  .hm-big h1{font-size:21px}
  .hm-strip div{flex-direction:column;gap:2px;text-align:center;font-size:10.5px}
  .hm-sm{padding:0 12px}.hm-sm b{font-size:15px}.hm-sm .im{width:56px;height:56px}
  .hm-menu a{font-size:11.5px}.hm-menu .ic{width:42px;height:42px}
  .hm-cats{grid-template-columns:repeat(3,1fr)}
  .hm-cats .im{width:62px;height:62px}
}
.kd{margin:44px 0 10px;padding-top:22px;border-top:1px solid #e8e8e8}
.kd h2{margin:0 0 16px;font-family:inherit;font-size:14.5px;font-weight:700;color:#222}
.kd-cols{column-count:5;column-gap:26px}
.kd-g{break-inside:avoid;margin:0 0 20px}
.kd-g h3{margin:0 0 7px;font-family:inherit;font-size:12.5px;font-weight:700;letter-spacing:.2px;text-transform:uppercase;line-height:1.35}
.kd-g h3 a{color:#444}
.kd-g h3 a:hover{color:var(--primary,#e8281a)}
.kd-g p{margin:0;font-size:12.5px;line-height:1.6;color:#666}
.kd-g p a{color:#666}
.kd-g p a:hover{color:var(--primary,#e8281a)}
.kd-g p a:not(:last-child)::after{content:" |";margin:0 3px 0 4px;color:#c4c4c4}
@media (max-width:1100px){.kd-cols{column-count:4}}
@media (max-width:820px){.kd-cols{column-count:3}}
@media (max-width:560px){.kd-cols{column-count:2;column-gap:18px}}
</style>
<style>
/* ===== Poles tampilan beranda (tata letak tetap, hanya lebih halus & hidup) ===== */
html{scroll-behavior:smooth}
a:focus-visible,button:focus-visible,select:focus-visible{outline:2px solid var(--primary,#e8281a);outline-offset:2px;border-radius:4px}

/* banner */
.hm-big,.hm-sm{box-shadow:0 2px 6px rgba(0,0,0,.08);transition:transform .25s ease,box-shadow .25s ease}
.hm-sm .im{transition:transform .35s ease}
.hm-btn{transition:background .2s,color .2s,transform .2s}
.hm-sm span.go{transition:letter-spacing .2s}

/* menu cepat & kategori */
.hm-menu .ic{box-shadow:0 1px 3px rgba(0,0,0,.05)}
.hm-menu a{transition:color .2s}
.hm-cats a{transition:box-shadow .2s,background .2s}
.hm-cats .im{transition:transform .3s ease,box-shadow .3s ease}
.hm-cats a:hover{background:#fffaf9}
.hm-cats a:hover .im{transform:scale(1.07);box-shadow:0 4px 12px rgba(0,0,0,.15)}
.hm-cat-h a{transition:transform .2s}
.hm-cat-h a:hover{transform:translateX(3px)}

/* produk terlaris */
.feat-im{overflow:hidden}
.feat-im img{transition:transform .5s ease}
.feat-card .btn{transition:transform .2s,box-shadow .2s}

/* kartu produk (selector lebih spesifik agar menimpa gaya kartu) */
.pgrid .pc{border-radius:6px;transition:transform .22s ease,border-color .2s,box-shadow .22s ease}
.pgrid .pc-img{overflow:hidden}
.pgrid .pc-name{transition:color .2s}
.pgrid .pc:hover .pc-name{color:var(--primary,#e8281a)}

/* harga hemat */
.rank-row .th img{transition:transform .3s ease}

@media (hover:hover){
  .hm-big:hover,.hm-sm:hover{transform:translateY(-2px);box-shadow:0 10px 24px rgba(0,0,0,.18)}
  .hm-sm:hover .im{transform:scale(1.06) rotate(-2deg)}
  .hm-sm.has-bg:hover::before{transform:scale(1.06)}
  .hm-big:hover .hm-btn{background:#ffe08a;color:#b81a0f;transform:translateX(2px)}
  .hm-sm:hover span.go{letter-spacing:.4px}
  .feat-card:hover .feat-im img{transform:scale(1.07)}
  .pgrid .pc:hover{transform:translateY(-3px);box-shadow:0 8px 20px rgba(0,0,0,.16)}
  .rank-row:hover .th img{transform:scale(1.08)}
}

/* muncul halus saat di-scroll (aktif hanya bila JS jalan) */
.fx-on .fx{opacity:0;transform:translateY(18px);transition:opacity .6s ease,transform .6s ease;transition-delay:var(--d,0s)}
.fx-on .fx.fx-in{opacity:1;transform:none}
.fx-on .pgrid .pc.fx{transform:translateY(12px)}
@media (prefers-reduced-motion:reduce){
  html{scroll-behavior:auto}
  .fx-on .fx{opacity:1;transform:none;transition:none}
  .hm-big,.hm-sm,.pgrid .pc,.hm-cats .im,.feat-im img{transition:none}
}
</style>
<script>document.documentElement.classList.add('fx-on');</script>
<style>
/* =====================================================================
   FITUR TAMBAHAN BERANDA — semua class berawalan "ex-" agar tidak bentrok
   ===================================================================== */


/* ---- judul bagian ---- */
.ex-sec{margin:26px 0 0}
.ex-h{display:flex;align-items:flex-end;justify-content:space-between;gap:14px;margin:0 0 14px}
.ex-h h2{margin:0;font-family:var(--font-d,inherit);font-size:clamp(20px,2.4vw,28px);line-height:1.15;color:var(--dark,#1a1a1a)}
.ex-h h2 span{color:var(--primary,#e8281a)}
.ex-h small{display:block;margin-top:4px;font-size:13px;color:var(--ink-3,#8c8c8c)}
.ex-h a.ex-all{flex:none;font-size:13px;font-weight:600;color:var(--primary,#e8281a);white-space:nowrap;transition:transform .2s}
.ex-h a.ex-all:hover{transform:translateX(3px)}

/* ---- panel akun pelanggan ---- */
.ex-me{display:grid;grid-template-columns:minmax(0,1.15fr) minmax(0,1fr);gap:12px;margin-top:18px}
.ex-me-hi{position:relative;overflow:hidden;display:flex;flex-direction:column;justify-content:center;gap:6px;padding:22px 26px;border-radius:8px;color:#fff;background:linear-gradient(120deg,#1d0b08,#4a1710 60%,#8b2412)}
.ex-me-hi::after{content:"";position:absolute;right:-50px;top:-60px;width:210px;height:210px;border-radius:50%;background:radial-gradient(circle,rgba(246,166,35,.35),transparent 70%)}
.ex-me-hi small{font-size:12px;letter-spacing:.8px;text-transform:uppercase;opacity:.75}
.ex-me-hi h2{margin:0;font-family:var(--font-d,inherit);font-size:24px;line-height:1.2;color:#fff}
.ex-me-hi p{margin:0;font-size:13px;opacity:.85;max-width:420px}
.ex-me-hi .ex-btn{align-self:flex-start;margin-top:6px}
.ex-me-st{display:grid;grid-template-columns:repeat(4,1fr);gap:10px}
.ex-me-st a{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px;padding:14px 6px;border-radius:8px;background:#fff;border:1px solid #eee;text-align:center;font-size:12px;color:#444;transition:transform .2s,box-shadow .2s,border-color .2s}
.ex-me-st a i{display:grid;place-items:center;width:38px;height:38px;border-radius:12px;font-size:16px}
.ex-me-st a b{font-size:20px;line-height:1;color:var(--dark,#1a1a1a);font-family:var(--font-d,inherit)}
.ex-me-st a:nth-child(1) i{background:#e0f2fe;color:#0284c7}
.ex-me-st a:nth-child(2) i{background:#ede9fe;color:#7c3aed}
.ex-me-st a:nth-child(3) i{background:#fee2e2;color:#e11d48}
.ex-me-st a:nth-child(4) i{background:#fef3c7;color:#d97706}
.ex-me-trk{grid-column:1 / -1;display:flex;align-items:center;gap:18px;flex-wrap:wrap;padding:14px 20px;border-radius:8px;background:#fff;border:1px solid #eee}
.ex-me-trk>div:first-child{min-width:170px}
.ex-me-trk b{display:block;font-size:14px;color:var(--dark,#1a1a1a)}
.ex-me-trk small{font-size:12px;color:var(--ink-3,#8c8c8c)}
.ex-steps{flex:1;min-width:260px;display:grid;grid-template-columns:repeat(4,1fr);position:relative}
.ex-steps::before{content:"";position:absolute;left:12.5%;right:12.5%;top:13px;height:3px;background:#eee;border-radius:3px}
.ex-steps span{position:relative;display:flex;flex-direction:column;align-items:center;gap:6px;font-size:11.5px;color:#9a9a9a;text-align:center}
.ex-steps span i{display:grid;place-items:center;width:28px;height:28px;border-radius:50%;background:#fff;border:3px solid #e5e5e5;font-size:11px;color:#bbb;z-index:1}
.ex-steps span.on{color:var(--dark,#1a1a1a);font-weight:600}
.ex-steps span.on i{background:var(--primary,#e8281a);border-color:var(--primary,#e8281a);color:#fff}
.ex-steps span.now i{box-shadow:0 0 0 5px rgba(232,40,26,.18);animation:exPulse 1.8s infinite}
@keyframes exPulse{50%{box-shadow:0 0 0 9px rgba(232,40,26,0)}}

/* ---- tombol umum ---- */
.ex-btn{display:inline-flex;align-items:center;gap:8px;padding:9px 20px;border:0;border-radius:4px;background:var(--primary,#e8281a);color:#fff;font-weight:600;font-size:13px;line-height:1;font-family:inherit;cursor:pointer;transition:transform .2s,box-shadow .2s,background .2s}
.ex-btn:hover{background:var(--primary-hover,#c01e12);transform:translateY(-1px);box-shadow:0 6px 16px rgba(232,40,26,.3)}
.ex-btn.light{background:#fff;color:var(--primary,#e8281a)}
.ex-btn.light:hover{background:#ffe08a;color:#7a1208}
.ex-btn.ghost{background:transparent;color:var(--primary,#e8281a);border:1.5px solid var(--primary,#e8281a)}
.ex-btn.ghost:hover{background:var(--primary,#e8281a);color:#fff}

/* ---- voucher ---- */
.ex-vc-row{display:flex;gap:12px;overflow-x:auto;padding:4px 2px 12px;scroll-snap-type:x proximity;scrollbar-width:none}
.ex-vc-row::-webkit-scrollbar{display:none}
.ex-vc{position:relative;flex:0 0 clamp(250px,30%,330px);display:grid;grid-template-columns:92px minmax(0,1fr);scroll-snap-align:start;border-radius:8px;background:#fff;border:1px solid #f3d9d4;overflow:hidden;transition:transform .2s,box-shadow .2s}
.ex-vc:hover{transform:translateY(-2px);box-shadow:0 8px 20px rgba(232,40,26,.15)}
.ex-vc-l{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;padding:10px 6px;color:#fff;text-align:center;background:linear-gradient(160deg,#e8281a,#ff6a3d)}
.ex-vc-l small{font-size:10px;letter-spacing:.8px;text-transform:uppercase;opacity:.9}
.ex-vc-l b{font-family:var(--font-d,inherit);font-size:24px;line-height:1.05}
.ex-vc-l::after{content:"";position:absolute;left:84px;top:0;bottom:0;width:16px;background:radial-gradient(circle at 8px 50%,#fff 5px,transparent 5.5px) 0 0/16px 14px repeat-y}
.ex-vc-r{display:flex;flex-direction:column;justify-content:center;gap:4px;padding:10px 14px 10px 20px;min-width:0}
.ex-vc-r b{font-size:13.5px;color:var(--dark,#1a1a1a);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.ex-vc-r small{font-size:11.5px;color:#777;line-height:1.35}
.ex-vc-r .ex-code{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:4px}
.ex-vc-r code{padding:3px 8px;border:1px dashed var(--primary,#e8281a);border-radius:4px;background:#fff6f4;color:var(--primary,#e8281a);font-size:12px;font-weight:700;letter-spacing:.6px}
.ex-vc-r button{padding:5px 12px;border:0;border-radius:4px;background:var(--primary,#e8281a);color:#fff;font-weight:600;font-size:11.5px;font-family:inherit;cursor:pointer;transition:background .2s}
.ex-vc-r button:hover{background:var(--primary-hover,#c01e12)}
.ex-vc-r button.ok{background:#16a34a}

/* ---- flash sale ---- */
.ex-fs{border-radius:8px;overflow:hidden;background:#fff;border:1px solid #f3d9d4}
.ex-fs-h{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:14px 20px;color:#fff;background:linear-gradient(100deg,#d8210f,#ff5a3c 60%,#f6a623)}
.ex-fs-h h2{display:flex;align-items:center;gap:10px;margin:0;font-family:var(--font-d,inherit);font-size:22px;color:#fff;font-style:italic}
.ex-fs-h h2 i{color:#ffe08a;animation:exBolt 1.4s infinite}
@keyframes exBolt{0%,100%{transform:scale(1)}50%{transform:scale(1.25) rotate(-8deg)}}
.ex-cd{display:flex;align-items:center;gap:6px;font-size:12.5px}
.ex-cd em{font-style:normal;opacity:.9;margin-right:2px}
.ex-cd span{display:grid;place-items:center;min-width:34px;padding:6px 4px;border-radius:5px;background:#1d0b08;font-weight:700;font-size:16px;line-height:1;font-family:inherit;font-variant-numeric:tabular-nums}
.ex-cd b{font-size:15px}
.ex-fs-h a{font-size:13px;font-weight:600;color:#fff;text-decoration:underline}
.ex-fs-b{padding:14px 14px 6px;background:linear-gradient(180deg,#fff6f2,#fff)}

/* ---- rel horizontal (dipakai flash sale, terbaru, rekomendasi, terakhir dilihat) ---- */
.ex-rw{position:relative}
.ex-rail{display:flex;gap:10px;overflow-x:auto;padding:4px 2px 14px;scroll-snap-type:x proximity;scroll-behavior:smooth;scrollbar-width:none}
.ex-rail::-webkit-scrollbar{display:none}
.ex-rail>*{scroll-snap-align:start}
.ex-rail>.pc{flex:0 0 clamp(150px,16.2%,188px)}
.ex-nav{position:absolute;top:42%;z-index:5;display:grid;place-items:center;width:38px;height:38px;border:0;border-radius:50%;background:#fff;color:#333;font-size:14px;box-shadow:0 3px 14px rgba(0,0,0,.25);cursor:pointer;opacity:0;transition:opacity .2s,transform .2s}
.ex-rw:hover .ex-nav{opacity:1}
.ex-nav:hover{transform:scale(1.1);color:var(--primary,#e8281a)}
.ex-nav.l{left:-14px}.ex-nav.r{right:-14px}
.ex-nav[disabled]{display:none}
@media (hover:none){.ex-nav{display:none}}

/* kartu flash sale */
.ex-fl{position:relative;flex:0 0 clamp(150px,16.2%,188px);display:flex;flex-direction:column;border-radius:6px;background:#fff;border:1px solid #f1e3df;overflow:hidden;transition:transform .22s,box-shadow .22s,border-color .2s}
.ex-fl:hover{transform:translateY(-3px);border-color:var(--primary,#e8281a);box-shadow:0 8px 20px rgba(232,40,26,.18)}
.ex-fl-im{position:relative;aspect-ratio:1/1;background:#f5f5f5;overflow:hidden}
.ex-fl-im img{width:100%;height:100%;object-fit:cover;transition:transform .4s}
.ex-fl:hover .ex-fl-im img{transform:scale(1.06)}
.ex-fl-off{position:absolute;right:0;top:0;padding:4px 8px 6px;border-radius:0 0 0 8px;background:#ffd84d;color:#c01e12;font-size:12px;font-weight:800;text-align:center;line-height:1.05}
.ex-fl-off small{display:block;font-size:9px;color:#7a1208;font-weight:700;text-transform:uppercase}
.ex-fl-b{display:flex;flex-direction:column;gap:6px;padding:9px 10px 12px}
.ex-fl-n{min-height:2.7em;font-size:13px;line-height:1.35;color:#222;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.ex-fl-p{font-family:var(--font-d,inherit);font-size:18px;font-weight:700;line-height:1;color:var(--primary,#e8281a)}
.ex-fl-p small{font-family:inherit;font-size:11.5px;margin-right:1px}
.ex-fl-p del{display:block;margin-top:3px;font-weight:400;font-size:11.5px;font-family:inherit;color:#999}
.ex-bar{position:relative;height:16px;border-radius:50px;background:#ffd9d1;overflow:hidden}
.ex-bar i{position:absolute;inset:0 auto 0 0;border-radius:50px;background:linear-gradient(90deg,#e8281a,#ff7a3d);transition:width 1s ease}
.ex-bar span{position:relative;z-index:1;display:block;text-align:center;font-size:10px;font-weight:700;line-height:16px;color:#fff;text-transform:uppercase;letter-spacing:.3px;text-shadow:0 1px 2px rgba(0,0,0,.3)}

/* ---- terakhir dilihat ---- */
.ex-rc-card{flex:0 0 clamp(130px,13%,160px);display:flex;flex-direction:column;border-radius:6px;background:#fff;border:1px solid #efefef;overflow:hidden;transition:transform .2s,box-shadow .2s,border-color .2s}
.ex-rc-card:hover{transform:translateY(-3px);border-color:var(--primary,#e8281a);box-shadow:0 6px 16px rgba(0,0,0,.14)}
.ex-rc-card img{width:100%;aspect-ratio:1/1;object-fit:cover;background:#f5f5f5}
.ex-rc-card div{padding:7px 9px 10px}
.ex-rc-card b{display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;min-height:2.6em;font-size:12px;font-weight:500;line-height:1.3;color:#222}
.ex-rc-card span{display:block;margin-top:4px;font-size:13px;font-weight:700;color:var(--primary,#e8281a)}
.ex-clear{border:0;background:none;font:inherit;font-size:12.5px;color:#888;cursor:pointer;text-decoration:underline}
.ex-clear:hover{color:var(--primary,#e8281a)}

/* ---- filter katalog ---- */
.ex-flt{display:flex;align-items:center;flex-wrap:wrap;gap:8px;margin:0 0 18px;padding:12px 14px;border-radius:8px;background:#fff;border:1px solid #eee}
.ex-flt>b{margin-right:4px;font-size:12.5px;color:#555;text-transform:uppercase;letter-spacing:.4px}
.ex-flt button.ex-chip{height:34px;padding:0 15px;border:1.5px solid #e8e2db;border-radius:50px;background:#fff;color:#444;font:inherit;font-size:12.5px;font-weight:500;cursor:pointer;transition:all .18s}
.ex-flt button.ex-chip:hover{border-color:var(--primary,#e8281a);color:var(--primary,#e8281a)}
.ex-flt button.ex-chip.on{border-color:var(--primary,#e8281a);background:var(--primary,#e8281a);color:#fff;box-shadow:0 4px 12px rgba(232,40,26,.25)}
.ex-flt .ex-sp{flex:1}
.ex-sw{display:inline-flex;align-items:center;gap:8px;font-size:12.5px;color:#444;cursor:pointer;user-select:none}
.ex-sw input{position:absolute;opacity:0;pointer-events:none}
.ex-sw i{position:relative;width:36px;height:20px;border-radius:20px;background:#d6d0c9;transition:background .2s}
.ex-sw i::after{content:"";position:absolute;left:2px;top:2px;width:16px;height:16px;border-radius:50%;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.3);transition:transform .2s}
.ex-sw input:checked+i{background:var(--primary,#e8281a)}
.ex-sw input:checked+i::after{transform:translateX(16px)}
.ex-sw input:focus-visible+i{outline:2px solid var(--primary,#e8281a);outline-offset:2px}
.ex-off{display:none!important}
.ex-more{display:flex;flex-direction:column;align-items:center;gap:10px;margin:26px 0 4px}
.ex-more .ex-bar2{width:min(260px,70%);height:5px;border-radius:5px;background:#eee;overflow:hidden}
.ex-more .ex-bar2 i{display:block;height:100%;border-radius:5px;background:linear-gradient(90deg,var(--primary,#e8281a),var(--secondary,#f6a623));transition:width .4s}
.ex-more small{font-size:12.5px;color:#888}
.ex-more .ex-btn{padding:12px 34px}
.ex-none{display:none;margin:10px 0;padding:34px 20px;border-radius:8px;background:#fff;border:1px dashed #e0d6cb;text-align:center;color:#777}
.ex-none i{display:block;margin-bottom:8px;font-size:30px;color:#d4c8bb}
.ex-none.show{display:block}

/* ---- statistik ---- */
.ex-st{display:grid;grid-template-columns:repeat(5,1fr);gap:0;border-radius:10px;overflow:hidden;color:#fff;background:linear-gradient(115deg,#1d0b08,#3a130d 55%,#7a2012)}
.ex-st>div{position:relative;display:flex;flex-direction:column;align-items:center;gap:4px;padding:26px 10px;text-align:center}
.ex-st>div+div::before{content:"";position:absolute;left:0;top:24%;bottom:24%;width:1px;background:rgba(255,255,255,.14)}
.ex-st i{font-size:20px;color:var(--secondary,#f6a623)}
.ex-st b{font-family:var(--font-d,inherit);font-size:clamp(24px,3vw,34px);line-height:1.1;font-variant-numeric:tabular-nums}
.ex-st span{font-size:12.5px;opacity:.8}

/* ---- kenapa kami ---- */
.ex-why{display:grid;grid-template-columns:repeat(4,1fr);gap:12px}
.ex-why>div{padding:22px 18px;border-radius:10px;background:#fff;border:1px solid #f0e8e0;transition:transform .25s,box-shadow .25s,border-color .25s}
.ex-why>div:hover{transform:translateY(-4px);border-color:#f3c9c2;box-shadow:0 12px 28px rgba(232,40,26,.12)}
.ex-why .ic{display:grid;place-items:center;width:52px;height:52px;margin-bottom:14px;border-radius:14px;font-size:22px;background:var(--primary-soft,#fdecea);color:var(--primary,#e8281a);transition:transform .3s}
.ex-why>div:hover .ic{transform:rotate(-8deg) scale(1.08)}
.ex-why>div:nth-child(2) .ic{background:#e0f2fe;color:#0284c7}
.ex-why>div:nth-child(3) .ic{background:#dcfce7;color:#16a34a}
.ex-why>div:nth-child(4) .ic{background:#fef3c7;color:#d97706}
.ex-why h3{margin:0 0 6px;font-family:inherit;font-size:15px;font-weight:700;color:var(--dark,#1a1a1a)}
.ex-why p{margin:0;font-size:12.8px;line-height:1.55;color:#6b6b6b}

/* ---- cara belanja ---- */
.ex-how{position:relative;display:grid;grid-template-columns:repeat(4,1fr);gap:14px;counter-reset:exs}
.ex-how::before{content:"";position:absolute;left:12.5%;right:12.5%;top:31px;border-top:2px dashed #e6c9c3}
.ex-how>div{position:relative;display:flex;flex-direction:column;align-items:center;gap:8px;padding:0 10px;text-align:center}
.ex-how .no{position:relative;display:grid;place-items:center;width:62px;height:62px;border-radius:50%;background:#fff;border:2px solid var(--primary,#e8281a);color:var(--primary,#e8281a);font-size:22px;box-shadow:0 0 0 6px #fff;transition:background .25s,color .25s,transform .25s}
.ex-how>div:hover .no{background:var(--primary,#e8281a);color:#fff;transform:scale(1.08)}
.ex-how .no em{position:absolute;right:-4px;top:-4px;display:grid;place-items:center;width:22px;height:22px;border-radius:50%;background:var(--secondary,#f6a623);color:#fff;font-weight:700;font-size:11px;line-height:1;font-family:inherit;font-style:normal}
.ex-how h3{margin:4px 0 0;font-family:inherit;font-size:14.5px;font-weight:700;color:var(--dark,#1a1a1a)}
.ex-how p{margin:0;font-size:12.5px;line-height:1.5;color:#777;max-width:220px}

/* ---- testimoni ---- */
.ex-ts-top{display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin:0 0 16px;padding:14px 18px;border-radius:10px;background:var(--cream,#fff8f0);border:1px solid var(--cream2,#fef0dc)}
.ex-ts-top b{font-family:var(--font-d,inherit);font-size:36px;line-height:1;color:var(--primary,#e8281a)}
.ex-ts-top small{display:block;font-size:12px;color:#777}
.ex-ts{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}
.ex-tc{position:relative;display:flex;flex-direction:column;gap:12px;padding:20px;border-radius:10px;background:#fff;border:1px solid #f0e8e0;transition:transform .25s,box-shadow .25s}
.ex-tc:hover{transform:translateY(-3px);box-shadow:0 10px 26px rgba(0,0,0,.09)}
.ex-tc::before{content:"\201C";position:absolute;right:16px;top:2px;font-family:var(--font-d,Georgia,serif);font-size:62px;line-height:1;color:#f6d3cd}
.ex-tc p{margin:0;font-size:13.5px;line-height:1.65;color:#444;display:-webkit-box;-webkit-line-clamp:5;-webkit-box-orient:vertical;overflow:hidden}
.ex-tc .who{display:flex;align-items:center;gap:10px;margin-top:auto}
.ex-tc .av{display:grid;place-items:center;flex:none;width:40px;height:40px;border-radius:50%;background:linear-gradient(135deg,var(--primary,#e8281a),var(--secondary,#f6a623));color:#fff;font-weight:700}
.ex-tc .who b{display:block;font-size:13px;color:var(--dark,#1a1a1a)}
.ex-tc .who small{font-size:11.5px;color:#999;display:block;max-width:190px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}

/* ---- ajakan WhatsApp ---- */
.ex-cta{position:relative;overflow:hidden;display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:20px;padding:34px 38px;border-radius:12px;color:#fff;background:linear-gradient(110deg,#075e54,#128c7e 60%,#25d366)}
.ex-cta::before{content:"\f232";font-family:"Font Awesome 6 Brands";font-weight:400;position:absolute;right:150px;top:-30px;font-size:190px;line-height:1;color:rgba(255,255,255,.1);transform:rotate(-12deg)}
.ex-cta h2{margin:0 0 6px;font-family:var(--font-d,inherit);font-size:clamp(20px,2.6vw,28px);color:#fff}
.ex-cta p{margin:0;max-width:520px;font-size:13.5px;line-height:1.55;opacity:.92}
.ex-cta .ex-btn{position:relative;z-index:1;padding:13px 26px;background:#fff;color:#075e54;font-size:14px}
.ex-cta .ex-btn:hover{background:#dcfce7;color:#064e3b}

/* ---- FAQ ---- */
.ex-faq{display:grid;grid-template-columns:1fr 1fr;gap:10px 14px;align-items:start}
.ex-faq details{border-radius:8px;background:#fff;border:1px solid #eee;transition:border-color .2s,box-shadow .2s}
.ex-faq details[open]{border-color:#f3c9c2;box-shadow:0 6px 18px rgba(232,40,26,.08)}
.ex-faq summary{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:15px 18px;font-size:14px;font-weight:600;color:var(--dark,#1a1a1a);cursor:pointer;list-style:none}
.ex-faq summary::-webkit-details-marker{display:none}
.ex-faq summary::after{content:"\f067";font-family:"Font Awesome 6 Free";font-weight:900;flex:none;font-size:11px;color:var(--primary,#e8281a);transition:transform .25s}
.ex-faq details[open] summary::after{transform:rotate(45deg)}
.ex-faq details p{margin:0;padding:0 18px 16px;font-size:13px;line-height:1.65;color:#666}

/* ---- tombol melayang ---- */
.ex-fab{position:fixed;right:16px;bottom:22px;z-index:900;display:flex;flex-direction:column;align-items:flex-end;gap:10px}
.ex-fab a,.ex-fab button{display:grid;place-items:center;width:48px;height:48px;border:0;border-radius:50%;color:#fff;font-size:20px;cursor:pointer;box-shadow:0 6px 18px rgba(0,0,0,.28);transition:transform .2s,opacity .25s,box-shadow .2s}
.ex-fab a:hover,.ex-fab button:hover{transform:translateY(-3px) scale(1.06)}
.ex-fab .wa{background:#25d366;animation:exRing 2.6s infinite}
@keyframes exRing{0%{box-shadow:0 6px 18px rgba(0,0,0,.28),0 0 0 0 rgba(37,211,102,.55)}70%,100%{box-shadow:0 6px 18px rgba(0,0,0,.28),0 0 0 16px rgba(37,211,102,0)}}
.ex-fab .up{width:42px;height:42px;font-size:15px;background:#1d0b08;opacity:0;pointer-events:none;transform:translateY(10px)}
.ex-fab .up.show{opacity:1;pointer-events:auto;transform:none}

/* ---- notifikasi kecil ---- */
.ex-toast{position:fixed;left:50%;bottom:28px;z-index:100001;display:flex;align-items:center;gap:9px;max-width:90vw;padding:11px 20px;border-radius:50px;background:#1d0b08;color:#fff;font-size:13px;box-shadow:0 10px 30px rgba(0,0,0,.35);transform:translate(-50%,30px);opacity:0;pointer-events:none;transition:transform .3s,opacity .3s}
.ex-toast i{color:#4ade80}
.ex-toast.show{transform:translate(-50%,0);opacity:1}

/* ---- pop-up sambutan ---- */
.ex-md{position:fixed;inset:0;z-index:100002;display:none;place-items:center;padding:18px;background:rgba(15,6,4,.62);backdrop-filter:blur(3px)}
.ex-md.show{display:grid;animation:exFade .25s}
@keyframes exFade{from{opacity:0}}
.ex-md-box{position:relative;width:min(440px,100%);overflow:hidden;border-radius:16px;background:#fff;text-align:center;box-shadow:0 30px 80px rgba(0,0,0,.45);animation:exPop .35s cubic-bezier(.2,1.2,.4,1)}
@keyframes exPop{from{transform:scale(.88) translateY(20px);opacity:0}}
.ex-md-top{padding:30px 26px 22px;color:#fff;background:linear-gradient(135deg,#d8210f,#ff5a3c 65%,#f6a623)}
.ex-md-top i{display:grid;place-items:center;width:58px;height:58px;margin:0 auto 12px;border-radius:50%;background:rgba(255,255,255,.2);font-size:24px}
.ex-md-top small{font-size:12px;letter-spacing:1px;text-transform:uppercase;opacity:.9}
.ex-md-top h3{margin:4px 0 0;font-family:var(--font-d,inherit);font-size:34px;line-height:1.1;color:#fff}
.ex-md-bd{padding:22px 26px 26px}
.ex-md-bd p{margin:0 0 16px;font-size:13.5px;line-height:1.6;color:#666}
.ex-md-bd .ex-code{display:inline-flex;align-items:center;gap:10px;margin-bottom:18px;padding:9px 12px 9px 18px;border:2px dashed var(--primary,#e8281a);border-radius:8px;background:#fff6f4}
.ex-md-bd .ex-code b{font-size:20px;letter-spacing:2px;color:var(--primary,#e8281a)}
.ex-md-bd .ex-code button{padding:7px 14px;border:0;border-radius:5px;background:var(--primary,#e8281a);color:#fff;font:inherit;font-size:12px;font-weight:600;cursor:pointer}
.ex-md-bd .ex-code button.ok{background:#16a34a}
.ex-md-act{display:flex;justify-content:center;gap:10px;flex-wrap:wrap}
.ex-md-x{position:absolute;right:12px;top:12px;display:grid;place-items:center;width:32px;height:32px;border:0;border-radius:50%;background:rgba(0,0,0,.25);color:#fff;font-size:14px;cursor:pointer;transition:background .2s}
.ex-md-x:hover{background:rgba(0,0,0,.45)}

/* ---- responsif ---- */
@media (max-width:1000px){
  .ex-me{grid-template-columns:1fr}
  .ex-why{grid-template-columns:repeat(2,1fr)}
  .ex-ts{grid-template-columns:1fr 1fr}
  .ex-st{grid-template-columns:repeat(3,1fr)}
  .ex-st>div:nth-child(4)::before{display:none}
  .ex-faq{grid-template-columns:1fr}
}
@media (max-width:640px){
  .ex-sec{margin-top:18px}
  .ex-me-hi{padding:18px}
  .ex-me-hi h2{font-size:20px}
  .ex-me-st{gap:6px}
  .ex-me-st a{padding:10px 2px;font-size:11px}
  .ex-me-st a i{width:32px;height:32px;font-size:14px}
  .ex-me-st a b{font-size:17px}
  .ex-fs-h{padding:12px 14px}
  .ex-fs-h h2{font-size:18px}
  .ex-fs-b{padding:10px 8px 2px}
  .ex-rail>.pc,.ex-fl{flex-basis:152px}
  .ex-vc{flex-basis:84%}
  .ex-why{gap:8px}
  .ex-why>div{padding:16px 13px}
  .ex-why .ic{width:44px;height:44px;margin-bottom:10px;font-size:18px}
  .ex-how{grid-template-columns:1fr 1fr;row-gap:22px}
  .ex-how::before{display:none}
  .ex-ts{grid-template-columns:1fr}
  .ex-st{grid-template-columns:1fr 1fr}
  .ex-st>div{padding:18px 8px}
  .ex-st>div:nth-child(odd)::before{display:none}
  .ex-st>div:last-child{grid-column:1 / -1}
  .ex-cta{grid-template-columns:1fr;padding:26px 22px;text-align:center}
  .ex-cta p{margin:0 auto}
  .ex-cta .ex-btn{justify-self:center}
  .ex-flt{padding:10px}
  .ex-flt>b{width:100%}
  .ex-fab{bottom:76px;right:12px}
  .ex-toast{bottom:84px}
  .ex-h{align-items:center}
}
@media (prefers-reduced-motion:reduce){
  .ex-steps span.now i,.ex-fab .wa,.ex-fs-h h2 i{animation:none}
  .ex-bar i{transition:none}
}
</style>
<style>
/* ===== Tambahan lanjutan: ticker, mosaik, hati, lihat cepat, navigasi bagian ===== */

/* ---- ticker kepercayaan ---- */
.ex-tk{overflow:hidden;margin-top:14px;border-radius:6px;background:linear-gradient(90deg,#1d0b08,#3a130d);color:#fff;-webkit-mask-image:linear-gradient(90deg,transparent,#000 4%,#000 96%,transparent);mask-image:linear-gradient(90deg,transparent,#000 4%,#000 96%,transparent)}
.ex-tk-in{display:flex;width:max-content;animation:exTick 38s linear infinite}
.ex-tk:hover .ex-tk-in{animation-play-state:paused}
.ex-tk span{display:inline-flex;align-items:center;gap:9px;padding:11px 28px;font-size:12.5px;white-space:nowrap}
.ex-tk span i{color:var(--secondary,#f6a623)}
.ex-tk span b{color:#ffe08a;font-weight:600}
@keyframes exTick{to{transform:translateX(-50%)}}

/* ---- mosaik belanja per olahraga ---- */
.ex-mo{display:grid;grid-template-columns:1.25fr 1fr 1fr;grid-template-rows:repeat(2,minmax(150px,1fr));gap:10px;min-height:330px}
.ex-mo a{position:relative;display:flex;align-items:flex-end;overflow:hidden;border-radius:10px;background:#2a1a16 center/cover no-repeat;color:#fff}
.ex-mo a:first-child{grid-row:1 / 3}
.ex-mo a::before{content:"";position:absolute;inset:0;z-index:1;background:linear-gradient(180deg,rgba(0,0,0,0) 30%,rgba(0,0,0,.78));transition:opacity .3s}
.ex-mo a img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;transition:transform .6s ease}
.ex-mo a:hover img{transform:scale(1.08)}
.ex-mo a .tx{position:relative;z-index:2;display:flex;align-items:flex-end;justify-content:space-between;gap:10px;width:100%;padding:16px 18px}
.ex-mo a b{display:block;font-family:var(--font-d,inherit);font-size:19px;line-height:1.15}
.ex-mo a:first-child b{font-size:28px}
.ex-mo a small{display:block;margin-top:3px;font-size:12px;opacity:.85}
.ex-mo a .go{display:grid;place-items:center;flex:none;width:34px;height:34px;border-radius:50%;background:rgba(255,255,255,.95);color:var(--primary,#e8281a);font-size:13px;transition:transform .25s,background .25s,color .25s}
.ex-mo a:hover .go{transform:translateX(4px);background:var(--primary,#e8281a);color:#fff}
.ex-mo a .ph{position:absolute;inset:0;display:grid;place-items:center;font-size:54px;color:rgba(255,255,255,.18);background:linear-gradient(135deg,#8b2412,#e8281a)}

/* ---- tombol hati pada kartu ---- */
.pc .ex-fav{position:absolute;right:6px;top:6px;z-index:4;display:grid;place-items:center;width:32px;height:32px;border:0;border-radius:50%;background:rgba(255,255,255,.94);color:#8a8a8a;font-size:14px;cursor:pointer;box-shadow:0 2px 8px rgba(0,0,0,.2);transition:transform .2s,color .2s,background .2s}
.pc .pc-off ~ .ex-fav,.pc.has-off .ex-fav{top:34px}
.pc .ex-fav:hover{transform:scale(1.12);color:#e11d48}
.pc .ex-fav.on{color:#e11d48}
.pc .ex-fav.pop{animation:exHeart .45s}
@keyframes exHeart{40%{transform:scale(1.45)}}
.pc .ex-qv{position:absolute;left:8px;right:8px;bottom:8px;z-index:4;display:flex;align-items:center;justify-content:center;gap:7px;height:32px;border:0;border-radius:4px;background:rgba(29,11,8,.88);color:#fff;font-family:inherit;font-size:12px;font-weight:600;cursor:pointer;opacity:0;transform:translateY(8px);transition:opacity .2s,transform .2s,background .2s}
.pc:hover .ex-qv,.pc .ex-qv:focus-visible{opacity:1;transform:none}
.pc .ex-qv:hover{background:var(--primary,#e8281a)}
@media (hover:none){.pc .ex-qv{display:none}}

/* ---- jendela lihat cepat ---- */
.ex-qvm{position:fixed;inset:0;z-index:100002;display:none;place-items:center;padding:18px;background:rgba(15,6,4,.62);backdrop-filter:blur(3px)}
.ex-qvm.show{display:grid;animation:exFade .2s}
.ex-qvm-box{position:relative;display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);width:min(780px,100%);max-height:92vh;overflow:auto;border-radius:14px;background:#fff;box-shadow:0 30px 80px rgba(0,0,0,.45);animation:exPop .3s cubic-bezier(.2,1.2,.4,1)}
.ex-qvm-im{display:grid;place-items:center;min-height:300px;background:linear-gradient(135deg,var(--cream,#fff8f0),#fff)}
.ex-qvm-im img{width:100%;height:100%;max-height:520px;object-fit:contain}
.ex-qvm-tx{display:flex;flex-direction:column;gap:12px;padding:30px 28px 26px}
.ex-qvm-tx .kat{align-self:flex-start;padding:3px 10px;border:1px solid var(--primary,#e8281a);border-radius:3px;color:var(--primary,#e8281a);font-size:11.5px;font-weight:600}
.ex-qvm-tx h3{margin:0;font-family:var(--font-d,inherit);font-size:21px;line-height:1.3;color:var(--dark,#1a1a1a)}
.ex-qvm-tx .hrg{font-family:var(--font-d,inherit);font-size:28px;font-weight:700;color:var(--primary,#e8281a)}
.ex-qvm-tx .hrg small{font-size:15px}
.ex-qvm-tx .hrg del{margin-left:8px;font-family:inherit;font-size:13px;font-weight:400;color:#999}
.ex-qvm-tx .mt{display:flex;flex-wrap:wrap;gap:6px 14px;font-size:12.5px;color:#777}
.ex-qvm-tx .mt .low{color:var(--red,#d6361f);font-weight:600}
.ex-qvm-tx .aks{display:flex;gap:10px;flex-wrap:wrap;margin-top:auto;padding-top:10px}
.ex-qvm-tx .aks .ex-btn{flex:1;justify-content:center;padding:13px 18px}
.ex-qvm-x{position:absolute;right:12px;top:12px;z-index:2;display:grid;place-items:center;width:34px;height:34px;border:0;border-radius:50%;background:rgba(0,0,0,.45);color:#fff;font-size:14px;cursor:pointer}
.ex-qvm-x:hover{background:rgba(0,0,0,.7)}
@media (max-width:640px){
  .ex-qvm-box{grid-template-columns:1fr}
  .ex-qvm-im{min-height:220px;max-height:260px}
  .ex-qvm-tx{padding:20px 18px}
}

/* ---- kepadatan katalog ---- */
.ex-dens{display:inline-flex;border:1.5px solid #e8e2db;border-radius:50px;overflow:hidden}
.ex-dens button{display:grid;place-items:center;width:38px;height:32px;border:0;background:#fff;color:#999;font-size:13px;cursor:pointer;transition:background .18s,color .18s}
.ex-dens button.on{background:var(--primary,#e8281a);color:#fff}
.pgrid.ex-big{grid-template-columns:repeat(4,minmax(0,1fr))!important;gap:16px!important}
.pgrid.ex-big .pc-name{font-size:14.5px}
.pgrid.ex-big .pc-price{font-size:19px}
@media (max-width:700px){.ex-dens{display:none}.pgrid.ex-big{grid-template-columns:repeat(2,minmax(0,1fr))!important}}

/* ---- navigasi bagian (titik di sisi kiri, hanya layar lebar) ---- */
.ex-jump{position:fixed;left:14px;top:50%;z-index:800;display:none;flex-direction:column;gap:2px;padding:10px 6px;border-radius:50px;background:rgba(255,255,255,.92);box-shadow:0 6px 24px rgba(0,0,0,.14);backdrop-filter:blur(6px);transform:translateY(-50%)}
.ex-jump a{position:relative;display:grid;place-items:center;width:26px;height:26px}
.ex-jump a::before{content:"";width:8px;height:8px;border-radius:50%;background:#cfc6bd;transition:transform .2s,background .2s}
.ex-jump a:hover::before{background:var(--primary,#e8281a);transform:scale(1.4)}
.ex-jump a.on::before{background:var(--primary,#e8281a);transform:scale(1.5);box-shadow:0 0 0 4px rgba(232,40,26,.18)}
.ex-jump a span{position:absolute;left:34px;top:50%;padding:4px 10px;border-radius:4px;background:#1d0b08;color:#fff;font-size:11.5px;white-space:nowrap;opacity:0;pointer-events:none;transform:translate(-6px,-50%);transition:opacity .2s,transform .2s}
.ex-jump a:hover span,.ex-jump a:focus-visible span{opacity:1;transform:translate(0,-50%)}
@media (min-width:1400px){.ex-jump.show{display:flex}}
@media (prefers-reduced-motion:reduce){.ex-tk-in{animation:none}.pc .ex-fav.pop{animation:none}}
</style>
<style>
/* ===== Gaya Shopee: banner gambar penuh, kartu samping bisa diklik, menu ikon geser ===== */
.hm-big,.hm-sm{cursor:pointer}
.hm-menu-w{position:relative}
.hm-menu-nx{display:none}
@media (min-width:701px){
  .hm-sm{padding:0 16px 0 22px}
  .hm-sm b{font-size:21px}
  .hm-sm span.go{display:inline-block;margin-top:2px;padding:4px 12px;border-radius:50px;background:rgba(255,255,255,.2);text-decoration:none}
  .hm-grid .hm-sm .im{width:auto;height:76%;aspect-ratio:1/1;border-radius:12px;border:0;background:#fff;box-shadow:0 8px 18px rgba(0,0,0,.28);transform:rotate(4deg)}
  .hm-grid .hm-sm .im::before{display:none}
  .hm-grid .hm-sm .im img{padding:5%}
  .hm-sm:hover .im{transform:rotate(0) scale(1.06)}
  .hm-menu-w .hm-menu{display:flex;grid-template-columns:none;gap:0;padding:16px 0 12px;overflow-x:auto;scroll-behavior:smooth;scrollbar-width:none}
  .hm-menu-w .hm-menu::-webkit-scrollbar{display:none}
  .hm-menu-w .hm-menu a{flex:0 0 12.5%;gap:9px}
  .hm-menu .ic{width:auto;height:auto;border:0;border-radius:0;background:none;box-shadow:none;font-size:32px}
  .hm-menu a:hover .ic{transform:translateY(-2px);box-shadow:none}
  .hm-menu-nx{position:absolute;right:0;top:0;bottom:0;display:grid;place-items:center;width:44px;border:0;border-left:1px solid #eee;background:#fff;color:#444;font-size:14px;cursor:pointer;box-shadow:-8px 0 12px rgba(255,255,255,.9)}
  .hm-menu-nx:hover{color:var(--primary,#e8281a)}
  .hm-menu-nx[hidden]{display:none}
}
</style>
<style>
/* ===== Voucher strip + Flash Sale & Belanja Hemat menyatu (rapi ala Shopee) ===== */
.ex-vcbar{display:flex;align-items:center;gap:22px;padding:14px 18px;border-radius:8px;background:#fff;border:1px solid #f3d9d4}
.ex-vcbar .t{flex:0 0 auto}
.ex-vcbar .t h2{margin:0;font-family:var(--font-d,inherit);font-size:20px;line-height:1.15;color:var(--dark,#1a1a1a)}
.ex-vcbar .t h2 span{color:var(--primary,#e8281a)}
.ex-vcbar .t small{display:block;margin-top:3px;font-size:12px;color:#8c8c8c}
.ex-vcbar .ex-vc-row{flex:1;min-width:0;padding:2px 2px 4px}
#flash .ex-fs{border-radius:8px 8px 0 0}
#flash+#penawaran{margin-top:0}
#flash+#penawaran .ex-fs{border-top:0;border-radius:0 0 8px 8px}
#penawaran .ex-fs-h{padding:11px 20px}
#penawaran .ex-fs-h h2{font-size:19px}
#penawaran .ex-fs-b{background:#fff}
@media (max-width:760px){.ex-vcbar{flex-direction:column;align-items:stretch;gap:8px;padding:12px}}
/* keterangan produk yang sedang tampil di foto kartu */
.hm-sm .kcap{display:block;margin-top:6px;max-width:100%;overflow:hidden;white-space:nowrap;text-overflow:ellipsis;font-style:normal;font-size:11.5px;opacity:.9}
.hm-sm>div:first-child{min-width:0;flex:1}
@media (max-width:700px){.hm-sm .kcap{display:none}}
/* sorotan singkat pada bagian tujuan saat tombol/kartu ditekan */
@keyframes exHi{0%{box-shadow:0 0 0 0 rgba(232,40,26,.45)}40%{box-shadow:0 0 0 8px rgba(232,40,26,.18)}100%{box-shadow:0 0 0 0 rgba(232,40,26,0)}}
.ex-hl{animation:exHi 1.5s ease-out;border-radius:10px}
.hm-menu a[href^="#"]{position:relative}
@media (prefers-reduced-motion:reduce){.ex-hl{animation:none}}
</style>
</head>
<body>
<?php if (!empty($body_prepend)) { include $body_prepend; } ?>

<?php include __DIR__ . '/store_header.php'; ?>

<?php if (!$filtering):
  // warna latar kartu samping dari pengaturan admin (hanya kode warna #rgb / #rrggbb yang dipakai)
  $kartuBg = function ($n) use ($koneksi) {
      $a = setting($koneksi, 'kartu' . $n . '_warna_a');
      $b = setting($koneksi, 'kartu' . $n . '_warna_b');
      $ok = '/^#[0-9a-fA-F]{3}([0-9a-fA-F]{3})?$/';
      if (!preg_match($ok, $a) || !preg_match($ok, $b)) { return ''; }
      return 'background:linear-gradient(120deg,' . $a . ',' . $b . ')';
  };
  $pi1 = img_url($ROOT, $promoImg[1] ?? ($promoImg[0] ?? 'no-image.png'));
  $pi2 = img_url($ROOT, $promoImg[2] ?? ($promoImg[0] ?? 'no-image.png'));
  $bgVar = function ($u) { return '--bg:url(\'' . str_replace(["'", '"', '(', ')', ' '], ['%27', '%22', '%28', '%29', '%20'], $u) . '\')'; };
  // foto kartu yang diunggah admin (Pengaturan > Foto kartu beranda); bila kosong, otomatis dari produk
  $kartuFile = function ($base) use ($ROOT) {
      foreach (['jpg', 'jpeg', 'png', 'webp'] as $e) {
          $f = dirname(__DIR__) . '/uploads/kartu/' . $base . '.' . $e;
          if (is_file($f)) { return $ROOT . 'uploads/kartu/' . $base . '.' . $e . '?v=' . (int) filemtime($f); }
      }
      return '';
  };
  // tautan kartu: langsung ke produk yang fotonya tampil (belum login -> halaman login); tanpa produk -> katalog
  $kHref1 = $sering ? '#terlaris' : 'index.php?urut=terlaris#produk';
  // Belanja Hemat: produk hemat yang BUKAN produk flash sale (supaya tidak dobel dengan bagian Flash Sale)
  $fsId = [];
  foreach ($ex_flash as $fp) { $fsId[(int) $fp['id']] = true; }
  $hmList = [];
  foreach ($hemat as $hp) { if (!isset($fsId[(int) $hp['id']])) { $hmList[] = $hp; } }
  if (count($hmList) < 5) {   // kurang dari 5 -> tambah produk berstok termurah berikutnya
      foreach ($ada as $hp) {
          if (isset($fsId[(int) $hp['id']])) { continue; }
          $sudah = false; foreach ($hmList as $x) { if ((int) $x['id'] === (int) $hp['id']) { $sudah = true; break; } }
          if (!$sudah) { $hmList[] = $hp; }
          if (count($hmList) >= 10) { break; }
      }
  }
  $kHref2 = $hemat ? '#penawaran' : 'index.php?urut=murah#produk';   // Harga Hemat tetap di bawah (setelah katalog)
  $kf1 = $kartuFile('kartu1-latar');
  $kf2 = $kartuFile('kartu2-latar');
  $auto1 = !$kartuFile('kartu1-bulat');   // foto bulat diunggah admin -> tidak diganti otomatis
  $auto2 = !$kartuFile('kartu2-bulat');
  $pi1 = $kartuFile('kartu1-bulat') ?: $pi1;
  $pi2 = $kartuFile('kartu2-bulat') ?: $pi2;
  // daftar foto yang bergantian otomatis: kartu atas = produk terlaris, kartu bawah = produk hemat
  // tiap foto membawa keterangan produknya (nama + terjual / harga) supaya kartu selalu sesuai dengan foto yang tampil
  $rotFoto = function (array $daftar, $jenis, $awal) use ($ROOT, $punyaFoto) {
      $o = [];
      foreach ($daftar as $pp) {
          if (!$punyaFoto($pp)) { continue; }
          $u = img_url($ROOT, $pp['image']);
          if (isset($o[$u])) { continue; }
          $nm = mb_strimwidth((string) $pp['name'], 0, 34, '…');
          $o[$u] = ['u' => $u, 't' => $jenis === 'laris'
              ? ((int) $pp['sold'] > 0 ? number_format((int) $pp['sold'], 0, ',', '.') . ' terjual · ' : '') . $nm
              : 'Rp' . rp($pp['price']) . ' · ' . $nm];
      }
      $o = array_slice(array_values($o), 0, 6);
      foreach ($o as $i => $x) {            // mulai dari foto yang sedang tampil
          if ($x['u'] === $awal) { $o = array_merge(array_slice($o, $i), array_slice($o, 0, $i)); break; }
      }
      return $o;
  };
  $rot1 = $auto1 ? $rotFoto($sering, 'laris', $pi1) : [];
  $rot2 = $auto2 ? $rotFoto($hemat, 'hemat', $pi2) : [];
  $cap1 = $rot1 ? $rot1[0]['t'] : '';
  $cap2 = $rot2 ? $rot2[0]['t'] : '';
  $lg  = $is_customer ? $CUST : $ROOT . 'auth/login.php';           // tujuan menu yang butuh login
  $menu = [
    ['fa-fire',            'Terlaris',       $sering ? '#terlaris' : 'index.php?urut=terlaris#produk', '#ef4444'],
    ['fa-bolt',            'Flash Sale',     $ex_flash ? '#flash' : 'index.php?urut=baru#produk', '#f59e0b'],
    ['fa-star',            'Terbaru',        $ex_baru ? '#terbaru' : 'index.php?urut=baru#produk', '#f97316'],
    ['fa-tags',            'Harga Hemat',    $hemat ? '#penawaran' : 'index.php?urut=murah#produk', '#10b981'],
    ['fa-box-open',        'Semua Produk',   'index.php#produk',                               '#6366f1'],
    ['fa-bag-shopping',    'Keranjang',      $is_customer ? $CUST . 'cart.php' : $lg,          '#0ea5e9'],
    ['fa-truck-fast',      'Pesanan Saya',   $is_customer ? $CUST . 'pesanan.php' : $lg,       '#8b5cf6'],
    ['fa-receipt',         'Riwayat',        $is_customer ? $CUST . 'history.php' : $lg,       '#14b8a6'],
    ['fa-headset',         'Chat Admin',     $CUST . 'help_center.php',                        '#ec4899'],
    ['fa-circle-question', 'Pusat Bantuan',  $CUST . 'pusat_bantuan.php',                        '#64748b'],
    ['fa-whatsapp',        'WhatsApp',       $ex_wa !== '' ? $ex_wa : '#',                     '#22c55e'],
  ];
?>
<!-- ============ BANNER (gaya marketplace) ============ -->
<section class="hm-top">
  <div class="container">
    <div class="hm-grid">

      <a id="hmBig" class="hm-big <?= ($bn0 ? $bn0['img'] : $heroBg) ? 'has-bg' : '' ?>" href="<?= $bn0 ? h($bn0['link']) : '#produk' ?>"<?php
        if ($bn0 && $bn0['img']) { echo ' style="background-image:url(\'' . h($bn0['img']) . '\')"'; }
        elseif ($bn0) { echo ' style="background:' . h($bn0['warna']) . '"'; }
        elseif ($heroBg) { echo ' style="background-image:url(\'' . h($heroBg) . '\')"'; } ?>>
        <div class="hm-big-in">
          <div class="hm-big-tx">
            <span class="hm-kick"><i class="fa-solid fa-star"></i> <?= h(setting($koneksi, 'hero_lencana')) ?><?= $is_customer ? ' &bull; Halo, ' . h($nama_user) : '' ?></span>
            <h1 id="hmT"><?= $bn0 ? h($bn0['judul']) : 'Perlengkapan Olahraga <em>Original</em>' ?></h1>
            <p id="hmS"><?= $bn0 ? h($bn0['sub']) : 'Renang, sepak bola, basket, bulu tangkis, sampai fitness. Semua asli, langsung dikirim ke rumahmu.' ?></p>
            <span class="hm-btn" id="hmB"><?= $bn0 ? h($bn0['tombol']) : 'Belanja Sekarang' ?></span>
          </div>
        </div>
        <div class="hm-strip">
          <div><i class="fa-solid fa-circle-check"></i><span><b><?= h(setting($koneksi, 'strip1_judul')) ?></b><?= h(setting($koneksi, 'strip1_sub')) ?></span></div>
          <div><i class="fa-solid fa-wallet"></i><span><b><?= h(setting($koneksi, 'strip2_judul')) ?></b><?= h(setting($koneksi, 'strip2_sub')) ?></span></div>
          <div><i class="fa-solid fa-truck-fast"></i><span><b><?= h(setting($koneksi, 'strip3_judul')) ?></b><?= h(setting($koneksi, 'strip3_sub')) ?></span></div>
        </div>
      </a>

      <a class="hm-sm a<?= $kf1 ? ' has-bg' : '' ?>" href="<?= h($kHref1) ?>" style="<?= h($kartuBg(1) . ($kf1 ? ';' . $bgVar($kf1) : '')) ?>">
        <div><small><?= h(setting($koneksi, 'kartu1_label')) ?></small><b><?= h(setting($koneksi, 'kartu1_judul')) ?></b><span class="go"><?= h(setting($koneksi, 'kartu1_tombol')) ?></span><?php if ($cap1 !== ''): ?><i class="kcap" id="kCap1"><?= h($cap1) ?></i><?php endif; ?></div>
        <div class="im" id="kIm1" style="<?= h($bgVar($pi1)) ?>"><img src="<?= h($pi1) ?>" alt="" onerror="this.onerror=null;this.src='<?= h($ROOT) ?>uploads/no-image.png'"></div>
      </a>

      <a class="hm-sm b<?= $kf2 ? ' has-bg' : '' ?>" href="<?= h($kHref2) ?>" style="<?= h($kartuBg(2) . ($kf2 ? ';' . $bgVar($kf2) : '')) ?>">
        <div><small><?= h(setting($koneksi, 'kartu2_label')) ?></small><b><?= h($hargaMulai ? str_replace('{harga}', rp($hargaMulai), setting($koneksi, 'kartu2_judul')) : 'Harga Terjangkau') ?></b><span class="go"><?= h(setting($koneksi, 'kartu2_tombol')) ?></span><?php if ($cap2 !== ''): ?><i class="kcap" id="kCap2"><?= h($cap2) ?></i><?php endif; ?></div>
        <div class="im" id="kIm2" style="<?= h($bgVar($pi2)) ?>"><img src="<?= h($pi2) ?>" alt="" onerror="this.onerror=null;this.src='<?= h($ROOT) ?>uploads/no-image.png'"></div>
      </a>

    </div>

    <div class="hm-menu-w">
    <nav class="hm-menu" id="hmMenu" aria-label="Menu cepat">
      <?php foreach ($menu as $m): ?>
        <a href="<?= h($m[2]) ?>"<?= $m[0] === 'fa-whatsapp' ? ' target="_blank" rel="noopener"' : '' ?>>
          <span class="ic" style="color:<?= $m[3] ?>"><i class="<?= $m[0] === 'fa-whatsapp' ? 'fa-brands' : 'fa-solid' ?> <?= $m[0] ?>"></i></span>
          <?= h($m[1]) ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <button type="button" class="hm-menu-nx" id="hmMenuNx" aria-label="Menu berikutnya"><i class="fa-solid fa-chevron-right"></i></button>
    </div>
  </div>
</section>
<script>
(function(){
  var MS = <?= max(0, (int) setting($koneksi, 'kartu_ganti_detik', '4')) ?> * 1000;   // 0 = foto kartu tidak berganti (atur di admin > Pengaturan)
  function putar(id, daftar, tunda, capId){
    if(!MS) return;
    var im=document.getElementById(id); if(!im||!daftar||daftar.length<2)return;
    var img=im.querySelector('img'), cap=capId?document.getElementById(capId):null, n=0;
    daftar.forEach(function(d){ var x=new Image(); x.src=d.u; });
    if(cap) cap.style.transition='opacity .3s';
    img.style.transition='opacity .3s';
    setTimeout(function(){
      setInterval(function(){
        n=(n+1)%daftar.length; img.style.opacity=0; if(cap) cap.style.opacity=0;
        setTimeout(function(){
          img.src=daftar[n].u;
          im.style.setProperty('--bg',"url('"+daftar[n].u.replace(/'/g,'%27').replace(/ /g,'%20')+"')");
          if(cap){ cap.textContent=daftar[n].t; cap.style.opacity=1; }
          img.style.opacity=1;
        },300);
      },MS);
    },tunda);
  }
  putar('kIm1', <?= json_encode($rot1, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, 0, 'kCap1');
  putar('kIm2', <?= json_encode($rot2, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, 1200, 'kCap2');
})();
</script>
<script>
(function(){
  var m=document.getElementById('hmMenu'), b=document.getElementById('hmMenuNx');
  if(!m||!b)return;
  function cek(){ b.hidden = m.scrollLeft + m.clientWidth >= m.scrollWidth - 4 || m.scrollWidth <= m.clientWidth + 4; }
  b.addEventListener('click',function(){ m.scrollBy({left:m.clientWidth*.8,behavior:'smooth'}); });
  m.addEventListener('scroll',cek,{passive:true}); window.addEventListener('resize',cek); cek();
})();
</script>
<?php if (count($bnList) > 1): ?>
<script>
(function(){
  var B=<?= json_encode($bnList, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, n=0,
      el=document.getElementById('hmBig'), t=document.getElementById('hmT'), s=document.getElementById('hmS'), b=document.getElementById('hmB');
  if(!el)return;
  setInterval(function(){
    n=(n+1)%B.length; var x=B[n];
    el.style.opacity=.15;
    setTimeout(function(){
      t.textContent=x.judul; s.textContent=x.sub; b.textContent=x.tombol; el.href=x.link;
      if(x.img){el.style.background='';el.style.backgroundImage="url('"+x.img+"')";el.classList.add('has-bg');}
      else{el.style.backgroundImage='none';el.style.background=x.warna;el.classList.remove('has-bg');}
      el.style.opacity=1;
    },280);
  },5000);
  el.style.transition='opacity .28s';
})();
</script>
<?php endif; ?>
<?php endif; ?>

<main class="container">

  <?php if ($pesan_gagal): ?>
    <div class="alert alert-error" style="margin-top:20px"><i class="fa-solid fa-circle-exclamation"></i> <?= h($pesan_gagal) ?></div>
  <?php endif; ?>
  <?php if ($pesan_sukses): ?>
    <div class="alert alert-success" style="margin-top:20px"><i class="fa-solid fa-circle-check"></i> <?= h($pesan_sukses) ?></div>
  <?php endif; ?>

  <?php if (!$filtering): ?>

  <?php
    $tkItems = [
      ['fa-truck-fast', 'Gratis ongkir min. belanja <b>Rp150.000</b>'],
      ['fa-shield-halved', 'Produk <b>100% original</b>'],
      ['fa-qrcode', 'Bayar via <b>QRIS</b> &amp; <b>COD</b>'],
      ['fa-location-dot', 'Pesanan <b>bisa dilacak</b> sampai tujuan'],
      ['fa-headset', 'Admin siap bantu lewat <b>Chat &amp; WhatsApp</b>'],
    ];
    if ($ex_voucher) { array_splice($tkItems, 2, 0, [['fa-ticket', 'Pakai kode <b>' . h($ex_voucher[0]['code']) . '</b> dapat diskon ' . h(ex_voucher_label($ex_voucher[0]))]]); }
  ?>
  <div class="ex-tk" aria-label="Keunggulan toko">
    <div class="ex-tk-in">
      <?php for ($tkI = 0; $tkI < 2; $tkI++): foreach ($tkItems as $it): ?>
        <span<?= $tkI ? ' aria-hidden="true"' : '' ?>><i class="fa-solid <?= $it[0] ?>"></i><span style="padding:0;gap:0"><?= $it[1] ?></span></span>
      <?php endforeach; endfor; ?>
    </div>
  </div>

  <?php if ($ex_panel):
    $jam = (int) date('G');
    $sapa = $jam < 11 ? 'Selamat pagi' : ($jam < 15 ? 'Selamat siang' : ($jam < 18 ? 'Selamat sore' : 'Selamat malam'));
    $trk = $ex_panel['terakhir'];
    $idxStatus = ['pending' => 0, 'diproses' => 1, 'dikirim' => 2, 'selesai' => 3];
    $curStep = $trk ? ($idxStatus[$trk['status']] ?? 0) : 0;
    $stepList = [['fa-receipt', 'Dipesan'], ['fa-box', 'Diproses'], ['fa-truck-fast', 'Dikirim'], ['fa-circle-check', 'Selesai']];
    $trkInfo = ['pending' => 'Menunggu pembayaran / konfirmasi', 'diproses' => 'Pesananmu sedang disiapkan', 'dikirim' => 'Pesananmu dalam perjalanan'];
  ?>
  <!-- ============ PANEL AKUN PELANGGAN ============ -->
  <section class="ex-me" aria-label="Ringkasan akun">
    <div class="ex-me-hi">
      <small><?= h($sapa) ?></small>
      <h2><?= h($nama_user) ?> &#128075;</h2>
      <p><?= $ex_panel['aktif'] > 0 ? 'Kamu punya ' . (int) $ex_panel['aktif'] . ' pesanan yang sedang berjalan.' : 'Siap cari perlengkapan baru untuk latihanmu hari ini?' ?></p>
      <a class="ex-btn light" href="index.php?urut=baru#produk"><i class="fa-solid fa-bag-shopping"></i> Lanjut belanja</a>
    </div>
    <div class="ex-me-st">
      <a href="<?= h($CUST) ?>cart.php"><i class="fa-solid fa-cart-shopping"></i><b><?= (int) $ex_panel['keranjang'] ?></b>Keranjang</a>
      <a href="<?= h($CUST) ?>pesanan.php"><i class="fa-solid fa-truck-fast"></i><b><?= (int) $ex_panel['aktif'] ?></b>Pesanan aktif</a>
      <a href="<?= h($CUST) ?>favorit.php"><i class="fa-solid fa-heart"></i><b><?= (int) $ex_panel['favorit'] ?></b>Favorit</a>
      <a href="#voucher"><i class="fa-solid fa-ticket"></i><b><?= (int) $ex_panel['voucher'] ?></b>Voucher</a>
    </div>
    <?php if ($trk): ?>
    <a class="ex-me-trk" href="<?= h($CUST) ?>pesanan_detail.php?id=<?= (int) $trk['id'] ?>">
      <div>
        <b>Pesanan #<?= (int) $trk['id'] ?></b>
        <small><?= h($trkInfo[$trk['status']] ?? 'Sedang diproses') ?></small>
        <?php if (!empty($trk['tracking_number'])): ?><small style="display:block;margin-top:2px"><?= h(strtoupper((string) $trk['courier'])) ?> &bull; <?= h($trk['tracking_number']) ?></small><?php endif; ?>
      </div>
      <div class="ex-steps">
        <?php foreach ($stepList as $i => $st): ?>
          <span class="<?= $i <= $curStep ? 'on' : '' ?> <?= $i === $curStep ? 'now' : '' ?>"><i class="fa-solid <?= $st[0] ?>"></i><?= h($st[1]) ?></span>
        <?php endforeach; ?>
      </div>
      <span class="ex-btn ghost">Lacak <i class="fa-solid fa-arrow-right"></i></span>
    </a>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if ($ex_voucher): ?>
  <!-- ============ VOUCHER ============ -->
  <section class="ex-sec" id="voucher" style="scroll-margin-top:100px">
    <div class="ex-vcbar">
    <div class="t"><h2>Voucher <span>Spesial</span></h2><small>Salin kodenya, lalu pakai saat checkout</small></div>
    <div class="ex-vc-row">
      <?php foreach ($ex_voucher as $v):
        $info = [];
        if ((float) $v['min_belanja'] > 0) { $info[] = 'Min. belanja Rp' . rp($v['min_belanja']); }
        if ($v['tipe'] === 'persen' && (float) $v['maks_diskon'] > 0) { $info[] = 'Maks. diskon Rp' . rp($v['maks_diskon']); }
        if (!empty($v['berakhir'])) { $info[] = 'Sampai ' . date('d M Y', strtotime($v['berakhir'])); }
      ?>
        <div class="ex-vc">
          <div class="ex-vc-l"><small>Diskon</small><b><?= h(ex_voucher_label($v)) ?></b></div>
          <div class="ex-vc-r">
            <b><?= h($v['deskripsi'] !== null && $v['deskripsi'] !== '' ? $v['deskripsi'] : 'Voucher belanja') ?></b>
            <small><?= h($info ? implode(' · ', $info) : 'Berlaku untuk semua produk') ?></small>
            <div class="ex-code"><code><?= h($v['code']) ?></code><button type="button" data-copy="<?= h($v['code']) ?>">Salin</button></div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($ex_flash): ?>
  <!-- ============ FLASH SALE ============ -->
  <section class="ex-sec" id="flash" style="scroll-margin-top:100px">
    <div class="ex-fs">
      <div class="ex-fs-h">
        <h2><i class="fa-solid fa-bolt"></i> Flash Sale</h2>
        <div class="ex-cd" id="exCd" data-end="<?= h(date('c', strtotime($ex_flash_end))) ?>" aria-live="off">
          <em>Berakhir dalam</em><span data-u="h">00</span><b>:</b><span data-u="m">00</span><b>:</b><span data-u="s">00</span>
        </div>
        <a href="index.php?promo=flash#produk">Lihat semua &rsaquo;</a>
      </div>
      <div class="ex-fs-b ex-rw">
        <button type="button" class="ex-nav l" aria-label="Geser kiri"><i class="fa-solid fa-chevron-left"></i></button>
        <div class="ex-rail">
          <?php foreach ($ex_flash as $p):
            $normal = (float) ($p['flash_normal'] ?: $p['original_price']);
            $disk = $normal > (float) $p['price'] ? (int) floor(($normal - (float) $p['price']) / $normal * 100) : 0;
            $terj = (int) $p['sold']; $stk = (int) $p['stock'];
            $pct = ($terj + $stk) > 0 ? max(10, min(100, (int) round($terj / ($terj + $stk) * 100))) : 10;
            $lbl = $stk <= 5 ? 'Sisa ' . $stk : ($terj > 0 ? 'Terjual ' . $terj : 'Stok ' . $stk);
          ?>
            <a class="ex-fl" href="<?= h($ex_href($p)) ?>" data-track>
              <div class="ex-fl-im">
                <img src="<?= h($ex_img($p)) ?>" alt="<?= h($p['name']) ?>" loading="lazy" onerror="this.onerror=null;this.src='<?= h($ROOT) ?>uploads/no-image.png'">
                <?php if ($disk > 0): ?><span class="ex-fl-off"><?= $disk ?>%<small>off</small></span><?php endif; ?>
              </div>
              <div class="ex-fl-b">
                <span class="ex-fl-n"><?= h($p['name']) ?></span>
                <div class="ex-fl-p"><small>Rp</small><?= rp($p['price']) ?><?php if ($normal > 0): ?><del>Rp<?= rp($normal) ?></del><?php endif; ?></div>
                <div class="ex-bar"><i style="width:<?= $pct ?>%"></i><span><?= h($lbl) ?></span></div>
              </div>
            </a>
          <?php endforeach; ?>
        </div>
        <button type="button" class="ex-nav r" aria-label="Geser kanan"><i class="fa-solid fa-chevron-right"></i></button>
      </div>
    </div>
  </section>
  <?php endif; ?>


  <?php endif; ?>

  <?php if (!$filtering && $kategoriList):
    // gambar tiap kategori = foto produk pertama di kategori itu
    $katImg = [];
    foreach ($produk as $pk) {
        $cid = (int) $pk['category_id'];
        $cid = $indukDari[$cid] ?? $cid;
        if (!isset($katImg[$cid]) && !empty($pk['image'])) $katImg[$cid] = $pk['image'];
    }
  ?>
  <!-- ============ KATEGORI ============ -->
  <section class="hm-cat" id="kategori" style="margin-top:20px;scroll-margin-top:90px">
    <div class="hm-cat-h">
      <h2>Kategori</h2>
      <a href="index.php#produk">Lihat semua <i class="fa-solid fa-chevron-right" style="font-size:11px"></i></a>
    </div>
    <div class="hm-cats">
      <?php foreach ($kategoriList as $slug => $kt): $ci = $katImg[$kt['id']] ?? ''; ?>
        <a href="<?= h(url_filter($slug, '', 'baru')) ?>">
          <span class="im">
            <?php if ($ci): ?><img src="<?= h(img_url($ROOT, $ci)) ?>" alt="" loading="lazy" onerror="this.parentNode.innerHTML='<i class=&quot;fa-solid <?= h($kt['icon']) ?>&quot;></i>'">
            <?php else: ?><i class="fa-solid <?= h($kt['icon']) ?>"></i><?php endif; ?>
          </span>
          <?= h($kt['nama']) ?>
          <small><?= (int) ($jumlah[$kt['id']] ?? 0) ?> produk</small>
        </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if (!$filtering && $sering): ?>
  <!-- ============ TERLARIS ============ -->
  <section class="sec" id="terlaris" style="scroll-margin-top:100px">
    <div class="sec-flex">
      <div>
        <span class="sec-eyebrow">Paling diburu</span>
        <h2 class="sec-title"><a href="index.php?urut=terlaris#produk" style="color:inherit;text-decoration:none">Produk <span>Terlaris</span></a></h2>
        <span class="sec-line left"></span>
      </div>
      <a class="sec-more" href="index.php?urut=terlaris#produk">Lihat semua <i class="fa-solid fa-arrow-right"></i></a>
    </div>
    <div class="feat">
      <?php foreach ($sering as $sp):
        $spImg  = !empty($sp['image']) ? $sp['image'] : 'no-image.png';
        $spHref = $is_customer ? $CUST . 'detail.php?id=' . (int) $sp['id'] : $ROOT . 'auth/login.php';
      ?>
        <a class="feat-card" href="<?= h($spHref) ?>">
          <div class="feat-im"><img src="<?= h(img_url($ROOT, $spImg)) ?>" alt="<?= h($sp['name']) ?>" onerror="this.onerror=null;this.src='<?= h($ROOT) ?>uploads/no-image.png'"></div>
          <div class="feat-tx">
            <?php if ((int) $sp['sold'] > 0): ?>
            <span class="chip chip-orange" style="align-self:flex-start"><i class="fa-solid fa-fire"></i> Terlaris &bull; <?= number_format((int) $sp['sold'], 0, ',', '.') ?> terjual</span>
            <?php else: ?>
            <span class="chip chip-orange" style="align-self:flex-start"><i class="fa-solid fa-star"></i> Produk baru</span>
            <?php endif; ?>
            <h3 class="clamp-2"><?= h($sp['name']) ?></h3>
            <?php if ((int) $sp['review_count'] > 0): ?>
              <div class="rate-line"><?= stars_html($sp['avg_rating']) ?> <b><?= number_format((float) $sp['avg_rating'], 1) ?></b> <span>(<?= (int) $sp['review_count'] ?> ulasan)</span></div>
            <?php endif; ?>
            <div class="pr"><small>Rp</small><?= rp($sp['price']) ?></div>
            <span class="btn btn-primary btn-sm" style="align-self:flex-start">Lihat produk <i class="fa-solid fa-arrow-right"></i></span>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if (!$filtering): ?>

  <?php if (count($ex_olahraga) >= 3): ?>
  <!-- ============ BELANJA PER OLAHRAGA (mosaik) ============ -->
  <section class="ex-sec" id="olahraga" style="scroll-margin-top:100px">
    <div class="ex-h">
      <div><h2>Belanja per <span>Olahraga</span></h2><small>Pilih cabang olahraga favoritmu</small></div>
      <a class="ex-all" href="index.php#produk">Semua produk <i class="fa-solid fa-arrow-right"></i></a>
    </div>
    <div class="ex-mo">
      <?php foreach ($ex_olahraga as $o): ?>
        <a href="<?= h(url_filter($o['slug'], '', 'baru')) ?>">
          <?php if ($o['img'] !== ''): ?>
            <img src="<?= h(img_url($ROOT, $o['img'])) ?>" alt="" loading="lazy" onerror="this.remove()">
          <?php else: ?>
            <span class="ph"><i class="fa-solid <?= h($o['icon']) ?>"></i></span>
          <?php endif; ?>
          <span class="tx"><span><b><?= h($o['nama']) ?></b><small><?= (int) $o['n'] ?> produk</small></span><span class="go"><i class="fa-solid fa-arrow-right"></i></span></span>
        </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($ex_baru): ?>
  <!-- ============ PRODUK TERBARU ============ -->
  <section class="ex-sec" id="terbaru" style="scroll-margin-top:100px">
    <div class="ex-h">
      <div><h2>Baru <span>Datang</span></h2><small>Koleksi terbaru yang baru masuk toko</small></div>
      <a class="ex-all" href="index.php?urut=baru#produk">Lihat semua <i class="fa-solid fa-arrow-right"></i></a>
    </div>
    <div class="ex-rw">
      <button type="button" class="ex-nav l" aria-label="Geser kiri"><i class="fa-solid fa-chevron-left"></i></button>
      <div class="ex-rail">
        <?php foreach ($ex_baru as $p) { echo kartu_produk($p, $ROOT, $CUST, $is_customer); } ?>
      </div>
      <button type="button" class="ex-nav r" aria-label="Geser kanan"><i class="fa-solid fa-chevron-right"></i></button>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($ex_habis): ?>
  <!-- ============ SEGERA HABIS ============ -->
  <section class="ex-sec" id="segera-habis" style="scroll-margin-top:100px">
    <div class="ex-h">
      <div><h2>Segera <span>Habis</span></h2><small>Stok tinggal sedikit, amankan sebelum kehabisan</small></div>
    </div>
    <div class="ex-rw">
      <button type="button" class="ex-nav l" aria-label="Geser kiri"><i class="fa-solid fa-chevron-left"></i></button>
      <div class="ex-rail">
        <?php foreach ($ex_habis as $p) { echo kartu_produk($p, $ROOT, $CUST, $is_customer); } ?>
      </div>
      <button type="button" class="ex-nav r" aria-label="Geser kanan"><i class="fa-solid fa-chevron-right"></i></button>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($ex_rekom): ?>
  <!-- ============ REKOMENDASI (khusus pelanggan login) ============ -->
  <section class="ex-sec" id="rekomendasi" style="scroll-margin-top:100px">
    <div class="ex-h">
      <div>
        <h2><?= $ex_rekom_personal ? 'Pilihan <span>Untukmu</span>' : 'Lagi <span>Populer</span>' ?></h2>
        <small><?= $ex_rekom_personal ? 'Disesuaikan dengan barang yang pernah kamu beli' : 'Produk yang sedang banyak dicari pembeli lain' ?></small>
      </div>
      <a class="ex-all" href="index.php?urut=terlaris#produk">Lihat semua <i class="fa-solid fa-arrow-right"></i></a>
    </div>
    <div class="ex-rw">
      <button type="button" class="ex-nav l" aria-label="Geser kiri"><i class="fa-solid fa-chevron-left"></i></button>
      <div class="ex-rail">
        <?php foreach ($ex_rekom as $p) { echo kartu_produk($p, $ROOT, $CUST, $is_customer); } ?>
      </div>
      <button type="button" class="ex-nav r" aria-label="Geser kanan"><i class="fa-solid fa-chevron-right"></i></button>
    </div>
  </section>
  <?php endif; ?>

  <!-- ============ TERAKHIR DILIHAT (diisi JavaScript dari riwayat di perangkat ini) ============ -->
  <section class="ex-sec" id="terakhir" style="display:none;scroll-margin-top:100px">
    <div class="ex-h">
      <div><h2>Terakhir <span>Dilihat</span></h2><small>Lanjutkan dari produk yang tadi kamu lihat</small></div>
      <button type="button" class="ex-clear" id="exRcClear">Hapus riwayat</button>
    </div>
    <div class="ex-rw">
      <button type="button" class="ex-nav l" aria-label="Geser kiri"><i class="fa-solid fa-chevron-left"></i></button>
      <div class="ex-rail" id="exRcList"></div>
      <button type="button" class="ex-nav r" aria-label="Geser kanan"><i class="fa-solid fa-chevron-right"></i></button>
    </div>
  </section>

  <?php endif; ?>

  <!-- ============ KATALOG ============ -->
  <section id="produk" class="sec" style="scroll-margin-top:100px">
    <div class="sec-center" style="margin-bottom:26px">
      <span class="sec-eyebrow"><?= $promoJenis === 'hemat' ? 'Harga paling bersahabat, tetap original' : ($promoJenis === 'flash' ? 'Diskon terbatas, buruan sebelum waktunya habis' : ($filtering ? 'Hasil pencarian' : 'Pilihan lengkap untuk olahragamu')) ?></span>
      <h2 class="sec-title"><?= $filtering ? h($judulRak) : ($urut === 'terlaris' ? 'Produk <span>Terlaris</span>' : 'Katalog <span>Produk</span>') ?></h2>
      <span class="sec-line"></span>
    </div>

    <div class="chips-scroll" style="justify-content:center">
      <a href="<?= h(url_filter('semua', $q, $urut)) ?>" class="<?= $kategoriAktif === 'semua' ? 'on' : '' ?>">Semua</a>
      <?php foreach ($kategoriList as $slug => $kt): ?>
        <a href="<?= h(url_filter($slug, $q, $urut)) ?>" class="<?= $kategoriAktif === $slug ? 'on' : '' ?>"><?= h($kt['nama']) ?></a>
      <?php endforeach; ?>
    </div>

    <div class="toolbar" style="margin-bottom:22px">
      <div class="muted">Menampilkan <b style="color:var(--dark)"><?= count($produk) ?></b> produk</div>
      <form method="GET" action="index.php#produk">
        <?php if ($kategoriAktif !== 'semua'): ?><input type="hidden" name="kategori" value="<?= h($kategoriAktif) ?>"><?php endif; ?>
        <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= h($q) ?>"><?php endif; ?>
        <?php if ($promoJenis !== ''): ?><input type="hidden" name="promo" value="<?= h($promoJenis) ?>"><?php endif; ?>
        <label for="urut">Urutkan</label>
        <select id="urut" name="urut" onchange="this.form.submit()">
          <option value="baru"     <?= $urut === 'baru'     ? 'selected' : '' ?>>Terbaru</option>
          <option value="terlaris" <?= $urut === 'terlaris' ? 'selected' : '' ?>>Terlaris</option>
          <option value="murah"    <?= $urut === 'murah'    ? 'selected' : '' ?>>Harga terendah</option>
          <option value="mahal"    <?= $urut === 'mahal'    ? 'selected' : '' ?>>Harga tertinggi</option>
          <option value="nama"     <?= $urut === 'nama'     ? 'selected' : '' ?>>Nama A-Z</option>
        </select>
      </form>
    </div>

    <!-- ===== Filter cepat katalog (bekerja di sisi browser) ===== -->
    <div class="ex-flt" id="exFlt" role="group" aria-label="Filter harga">
      <b><i class="fa-solid fa-sliders"></i> Filter</b>
      <button type="button" class="ex-chip on" data-r="0-0">Semua harga</button>
      <button type="button" class="ex-chip" data-r="0-100000">&lt; Rp100rb</button>
      <button type="button" class="ex-chip" data-r="100000-300000">Rp100rb &ndash; 300rb</button>
      <button type="button" class="ex-chip" data-r="300000-1000000">Rp300rb &ndash; 1jt</button>
      <button type="button" class="ex-chip" data-r="1000000-0">&gt; Rp1jt</button>
      <span class="ex-sp"></span>
      <div class="ex-dens" id="exDens" role="group" aria-label="Tampilan"><button type="button" data-d="kecil" aria-label="Tampilan rapat"><i class="fa-solid fa-grip"></i></button><button type="button" data-d="besar" aria-label="Tampilan lebar"><i class="fa-solid fa-table-cells-large"></i></button></div>
      <label class="ex-sw"><input type="checkbox" id="exStok"><i></i> Hanya yang tersedia</label>
    </div>

    <?php if ($q !== ''): ?>
      <div class="found">
        <span>Hasil pencarian untuk</span>
        <span class="chip chip-orange">&ldquo;<?= h($q) ?>&rdquo;</span>
        <a href="<?= h(url_filter($kategoriAktif, '', $urut)) ?>">Hapus pencarian</a>
      </div>
    <?php endif; ?>

    <?php if (empty($produk)): ?>
      <div class="card empty">
        <div class="empty-ico"><i class="fa-solid fa-box-open"></i></div>
        <h2>Produk tidak ditemukan</h2>
        <p>Coba kata kunci lain atau pilih kategori yang berbeda.</p>
        <a href="index.php" class="btn btn-primary">Lihat semua produk</a>
      </div>
    <?php else: ?>
      <div class="pgrid">
        <?php foreach ($produk as $p) { echo kartu_produk($p, $ROOT, $CUST, $is_customer); } ?>
      </div>
    <?php endif; ?>
    <div class="ex-none" id="exNone"><i class="fa-solid fa-filter-circle-xmark"></i>Tidak ada produk pada rentang harga ini.<br><button type="button" class="ex-clear" id="exReset">Atur ulang filter</button></div>
    <div class="ex-more" id="exMore" style="display:none">
      <div class="ex-bar2"><i id="exMoreBar" style="width:0"></i></div>
      <small id="exMoreTxt"></small>
      <button type="button" class="ex-btn ghost" id="exMoreBtn"><i class="fa-solid fa-angles-down"></i> Tampilkan lebih banyak</button>
    </div>
  </section>

  <?php if (!$filtering && $hemat): ?>
  <!-- ============ HARGA HEMAT ============ -->
  <section class="sec" id="penawaran" style="scroll-margin-top:100px">
    <div class="deal">
      <div>
        <span class="tag"><i class="fa-solid fa-bolt"></i> Harga hemat</span>
        <h2>Belanja Hemat, <span>Tetap Original</span></h2>
        <p><?= (int) count($hemat) ?> produk dengan harga paling bersahabat yang stoknya masih tersedia. Cocok untuk perlengkapan latihan harian.</p>
        <a href="index.php?promo=hemat#produk" class="btn btn-primary"><i class="fa-solid fa-bag-shopping"></i> Lihat semua</a>
      </div>
      <div>
        <?php foreach ($hemat as $n => $d):
          $dImg  = !empty($d['image']) ? $d['image'] : 'no-image.png';
          $dHref = $is_customer ? $CUST . 'detail.php?id=' . (int) $d['id'] : $ROOT . 'auth/login.php';
        ?>
          <a class="rank-row" href="<?= h($dHref) ?>">
            <span class="no"><?= $n + 1 ?></span>
            <span class="th"><img src="<?= h(img_url($ROOT, $dImg)) ?>" alt="" loading="lazy" onerror="this.onerror=null;this.src='<?= h($ROOT) ?>uploads/no-image.png'"></span>
            <span><span class="nm"><?= h($d['name']) ?></span><span class="st">Sisa stok <?= (int) $d['stock'] ?></span></span>
            <span class="pr">Rp<?= rp($d['price']) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <?php if (!$filtering): ?>

  <!-- ============ STATISTIK TOKO ============ -->
  <section class="ex-sec" id="statistik">
    <div class="ex-st">
      <div><i class="fa-solid fa-box-open"></i><b data-count="<?= (int) $ex_stat['produk'] ?>">0</b><span>Produk tersedia</span></div>
      <div><i class="fa-solid fa-layer-group"></i><b data-count="<?= (int) $ex_stat['kategori'] ?>">0</b><span>Kategori olahraga</span></div>
      <div><i class="fa-solid fa-bag-shopping"></i><b data-count="<?= (int) $ex_stat['terjual'] ?>" data-plus="1">0</b><span>Barang terjual</span></div>
      <div><i class="fa-solid fa-users"></i><b data-count="<?= (int) $ex_stat['pelanggan'] ?>" data-plus="1">0</b><span>Pelanggan terdaftar</span></div>
      <?php if ($ex_stat['ulasan'] > 0): ?>
        <div><i class="fa-solid fa-star"></i><b data-count="<?= h(number_format($ex_stat['rating'], 1, '.', '')) ?>" data-dec="1">0</b><span>Rating dari <?= (int) $ex_stat['ulasan'] ?> ulasan</span></div>
      <?php else: ?>
        <div><i class="fa-solid fa-circle-check"></i><b data-count="100" data-pct="1">0</b><span>Produk original</span></div>
      <?php endif; ?>
    </div>
  </section>

  <!-- ============ KENAPA BELANJA DI SINI ============ -->
  <section class="ex-sec" id="keunggulan">
    <div class="ex-h"><div><h2>Kenapa Belanja di <span><?= h($namaToko) ?></span></h2><small>Belanja perlengkapan olahraga jadi lebih tenang</small></div></div>
    <div class="ex-why">
      <div><span class="ic"><i class="fa-solid fa-shield-halved"></i></span><h3>100% Original</h3><p>Setiap produk dijamin asli. Ada yang meragukan? Tanyakan langsung ke admin kami.</p></div>
      <div><span class="ic"><i class="fa-solid fa-truck-fast"></i></span><h3>Siap Kirim &amp; Bisa Dilacak</h3><p>Pesanan diproses cepat dan statusnya bisa kamu pantau sampai tiba di rumah.</p></div>
      <div><span class="ic"><i class="fa-solid fa-qrcode"></i></span><h3>Bayar Sesukamu</h3><p>Tersedia pembayaran QRIS dan COD, jadi belanja terasa mudah dan aman.</p></div>
      <div><span class="ic"><i class="fa-solid fa-gift"></i></span><h3>Gratis Ongkir</h3><p>Nikmati gratis ongkir untuk minimal belanja Rp150.000 dan pakai voucher untuk lebih hemat.</p></div>
    </div>
  </section>

  <!-- ============ CARA BELANJA ============ -->
  <section class="ex-sec" id="cara-belanja">
    <div class="ex-h"><div><h2>Cara <span>Belanja</span></h2><small>Hanya empat langkah mudah</small></div></div>
    <div class="ex-how">
      <div><span class="no"><i class="fa-solid fa-magnifying-glass"></i><em>1</em></span><h3>Pilih Produk</h3><p>Cari lewat kolom pencarian atau jelajahi kategori olahraga favoritmu.</p></div>
      <div><span class="no"><i class="fa-solid fa-cart-plus"></i><em>2</em></span><h3>Masukkan Keranjang</h3><p>Pilih varian dan jumlah, lalu tambahkan ke keranjang belanja.</p></div>
      <div><span class="no"><i class="fa-solid fa-credit-card"></i><em>3</em></span><h3>Checkout &amp; Bayar</h3><p>Isi alamat, pakai voucher jika ada, lalu bayar dengan QRIS atau COD.</p></div>
      <div><span class="no"><i class="fa-solid fa-box-open"></i><em>4</em></span><h3>Pesanan Dikirim</h3><p>Pantau status pesanan dan terima barangnya di rumah.</p></div>
    </div>
  </section>

  <?php if ($ex_testi): ?>
  <!-- ============ ULASAN PELANGGAN ============ -->
  <section class="ex-sec" id="ulasan">
    <div class="ex-h"><div><h2>Kata <span>Pelanggan</span></h2><small>Ulasan nyata dari pembeli kami</small></div></div>
    <div class="ex-ts-top">
      <b><?= number_format($ex_stat['rating'], 1) ?></b>
      <div><?= stars_html($ex_stat['rating']) ?><small>dari <?= (int) $ex_stat['ulasan'] ?> ulasan pembeli</small></div>
    </div>
    <div class="ex-ts">
      <?php foreach ($ex_testi as $t): $nm = ex_nama_samar($t['uname']); ?>
        <article class="ex-tc">
          <?= stars_html($t['rating']) ?>
          <p><?= h($t['comment']) ?></p>
          <div class="who">
            <span class="av"><?= h(mb_strtoupper(mb_substr($nm, 0, 1))) ?></span>
            <div><b><?= h($nm) ?></b><small>Membeli: <?= h($t['pname']) ?></small></div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($ex_wa !== ''): ?>
  <!-- ============ AJAKAN WHATSAPP ============ -->
  <section class="ex-sec" id="hubungi">
    <div class="ex-cta">
      <div>
        <h2>Bingung pilih perlengkapan yang pas?</h2>
        <p>Tanya stok, ukuran, atau rekomendasi produk langsung ke admin kami lewat WhatsApp. Kami siap bantu sampai ketemu yang cocok.</p>
      </div>
      <a class="ex-btn" href="<?= h($ex_wa) ?>" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> Chat WhatsApp</a>
    </div>
  </section>
  <?php endif; ?>

  <!-- ============ PERTANYAAN UMUM ============ -->
  <section class="ex-sec" id="faq">
    <div class="ex-h"><div><h2>Pertanyaan <span>Umum</span></h2><small>Jawaban cepat sebelum kamu bertanya</small></div></div>
    <div class="ex-faq">
      <details><summary>Apakah semua produk dijamin original?</summary><p>Ya. Kami menjual perlengkapan olahraga asli. Kalau kamu ragu terhadap suatu produk, tanyakan ke admin lewat Chat Admin atau WhatsApp sebelum membeli.</p></details>
      <details><summary>Metode pembayaran apa yang tersedia?</summary><p>Kamu bisa membayar dengan QRIS atau memilih COD (bayar di tempat). Pilihan pembayaran akan tampil saat checkout.</p></details>
      <details><summary>Bagaimana cara memakai voucher?</summary><p>Salin kode voucher dari bagian Voucher Spesial di beranda, lalu masukkan pada halaman keranjang atau checkout. Perhatikan syarat minimal belanja dan masa berlakunya.</p></details>
      <details><summary>Bagaimana cara melacak pesanan?</summary><p>Masuk ke akunmu lalu buka menu Pesanan Saya. Di sana ada status pesanan, kurir, dan nomor resi bila pesanan sudah dikirim.</p></details>
      <details><summary>Berapa minimal belanja untuk gratis ongkir?</summary><p>Gratis ongkir berlaku untuk minimal belanja Rp150.000. Informasi ini juga tampil di bagian atas halaman toko.</p></details>
      <details><summary>Barang yang datang tidak sesuai, apa yang harus dilakukan?</summary><p>Segera hubungi admin lewat Chat Admin atau WhatsApp dengan menyertakan nomor pesanan dan foto barang. Tim kami akan membantu menindaklanjutinya.</p></details>
    </div>
  </section>

  <?php endif; ?>

  <?php if (!$filtering && $kategoriPohon): ?>
  <!-- ============ DAFTAR KATEGORI BERCABANG ============ -->
  <section class="kd" id="semua-kategori">
    <h2>Kategori</h2>
    <div class="kd-cols">
      <?php foreach ($kategoriPohon as $k): ?>
        <div class="kd-g">
          <h3><a href="<?= h(url_filter($k['slug'], '', 'baru')) ?>"><?= h($k['nama']) ?></a></h3>
          <p>
            <?php foreach ($k['anak'] as $an): ?>
              <a href="<?= h(url_filter($an['slug'], '', 'baru')) ?>"><?= h($an['nama']) ?></a>
            <?php endforeach; ?>
            <a href="<?= h(url_filter($k['slug'], '', 'baru')) ?>"><?= $k['anak'] ? h($k['nama']) . ' Lainnya' : 'Lihat semua produk' ?></a>
          </p>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

</main>


<!-- ============ ELEMEN MELAYANG: progres scroll, tombol cepat, notifikasi, pop-up ============ -->
<div class="ex-fab">
  <button type="button" class="up" id="exUp" aria-label="Kembali ke atas"><i class="fa-solid fa-chevron-up"></i></button>
  <?php if ($ex_wa !== ''): ?><a class="wa" href="<?= h($ex_wa) ?>" target="_blank" rel="noopener" aria-label="Chat WhatsApp"><i class="fa-brands fa-whatsapp"></i></a><?php endif; ?>
</div>
<div class="ex-toast" id="exToast" role="status" aria-live="polite"><i class="fa-solid fa-circle-check"></i><span></span></div>
<script>window.EX = <?= json_encode([
    'csrf'   => csrf_token(),
    'login'  => $ex_login,
    'favs'   => $ex_favs,
    'loginUrl' => $ROOT . 'auth/login.php',
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<nav class="ex-jump" id="exJump" aria-label="Lompat ke bagian"></nav>
<div class="ex-qvm" id="exQv" role="dialog" aria-modal="true" aria-label="Lihat cepat produk">
  <div class="ex-qvm-box">
    <button type="button" class="ex-qvm-x" id="exQvX" aria-label="Tutup"><i class="fa-solid fa-xmark"></i></button>
    <div class="ex-qvm-im"><img id="exQvImg" src="" alt=""></div>
    <div class="ex-qvm-tx">
      <span class="kat" id="exQvKat"></span>
      <h3 id="exQvNama"></h3>
      <div class="hrg" id="exQvHrg"></div>
      <div class="mt" id="exQvMt"></div>
      <div class="aks">
        <a class="ex-btn" id="exQvGo" href="#"><i class="fa-solid fa-eye"></i> Lihat detail</a>
        <button type="button" class="ex-btn ghost" id="exQvFav"><i class="fa-regular fa-heart"></i> Favorit</button>
      </div>
    </div>
  </div>
</div>

<?php if (!$is_customer && $ex_voucher): $vw = $ex_voucher[0]; ?>
<div class="ex-md" id="exMd" role="dialog" aria-modal="true" aria-labelledby="exMdT">
  <div class="ex-md-box">
    <button type="button" class="ex-md-x" id="exMdX" aria-label="Tutup"><i class="fa-solid fa-xmark"></i></button>
    <div class="ex-md-top">
      <i class="fa-solid fa-gift"></i>
      <small>Selamat datang di <?= h($namaToko) ?></small>
      <h3 id="exMdT">Diskon <?= h(ex_voucher_label($vw)) ?></h3>
    </div>
    <div class="ex-md-bd">
      <p><?= h($vw['deskripsi'] !== null && $vw['deskripsi'] !== '' ? $vw['deskripsi'] : 'Voucher belanja spesial') ?><?= (float) $vw['min_belanja'] > 0 ? ' untuk minimal belanja Rp' . rp($vw['min_belanja']) : '' ?>. Daftar atau masuk, lalu pakai kode ini saat checkout.</p>
      <div class="ex-code"><b><?= h($vw['code']) ?></b><button type="button" data-copy="<?= h($vw['code']) ?>">Salin</button></div>
      <div class="ex-md-act">
        <a class="ex-btn" href="<?= h($ROOT) ?>auth/register.php"><i class="fa-solid fa-user-plus"></i> Daftar sekarang</a>
        <a class="ex-btn ghost" href="<?= h($ROOT) ?>auth/login.php">Masuk</a>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/store_footer.php'; ?>
<script>
(function(){
  var els=document.querySelectorAll('.hm-cat,.sec,.kd,.feat-card,.pgrid .pc,.ex-sec,.ex-me');
  if(!('IntersectionObserver' in window)){els.forEach(function(e){e.classList.add('fx-in')});return;}
  var cols=6;
  els.forEach(function(e,i){
    e.classList.add('fx');
    if(e.classList.contains('pc')){e.style.setProperty('--d',((Array.prototype.indexOf.call(e.parentNode.children,e)%cols)*0.05)+'s');}
  });
  var io=new IntersectionObserver(function(en){
    en.forEach(function(x){if(x.isIntersecting){x.target.classList.add('fx-in');io.unobserve(x.target);}});
  },{rootMargin:'0px 0px -40px 0px',threshold:.05});
  els.forEach(function(e){io.observe(e)});
  setTimeout(function(){els.forEach(function(e){e.classList.add('fx-in')})},3000); // jaring pengaman
})();
</script>
<script>
/* =====================================================================
   INTERAKSI FITUR TAMBAHAN BERANDA
   ===================================================================== */
(function(){
  'use strict';
  var $  = function(s, r){ return (r || document).querySelector(s); };
  var $$ = function(s, r){ return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* ---------- notifikasi kecil ---------- */
  var toastEl = $('#exToast'), toastT;
  function toast(msg){
    if(!toastEl) return;
    $('span', toastEl).textContent = msg;
    toastEl.classList.add('show');
    clearTimeout(toastT);
    toastT = setTimeout(function(){ toastEl.classList.remove('show'); }, 2200);
  }

  /* ---------- salin kode voucher ---------- */
  function salin(teks, tombol){
    function sukses(){
      toast('Kode ' + teks + ' disalin');
      if(tombol){ var asal = tombol.textContent; tombol.textContent = 'Tersalin'; tombol.classList.add('ok');
        setTimeout(function(){ tombol.textContent = asal; tombol.classList.remove('ok'); }, 1600); }
    }
    if(navigator.clipboard && window.isSecureContext){
      navigator.clipboard.writeText(teks).then(sukses, fallback);
    } else { fallback(); }
    function fallback(){
      var t = document.createElement('textarea'); t.value = teks; t.style.position = 'fixed'; t.style.opacity = '0';
      document.body.appendChild(t); t.select();
      try { document.execCommand('copy'); sukses(); } catch(e){ toast('Salin manual: ' + teks); }
      document.body.removeChild(t);
    }
  }
  document.addEventListener('click', function(e){
    var b = e.target.closest ? e.target.closest('[data-copy]') : null;
    if(b){ e.preventDefault(); salin(b.getAttribute('data-copy'), b); }
  });

  /* ---------- hitung mundur flash sale ---------- */
  var cd = $('#exCd');
  if(cd){
    var akhir = new Date(cd.getAttribute('data-end')).getTime();
    var uH = $('[data-u=h]', cd), uM = $('[data-u=m]', cd), uS = $('[data-u=s]', cd);
    var dua = function(n){ return (n < 10 ? '0' : '') + n; };
    var tik = function(){
      var sisa = Math.max(0, Math.floor((akhir - Date.now()) / 1000));
      var j = Math.floor(sisa / 3600), m = Math.floor(sisa % 3600 / 60), s = sisa % 60;
      uH.textContent = j > 99 ? j : dua(j); uM.textContent = dua(m); uS.textContent = dua(s);
      if(sisa <= 0){ clearInterval(iv); var fs = $('#flash'); if(fs){ fs.style.display = 'none'; } }
    };
    var iv = setInterval(tik, 1000); tik();
  }

  /* ---------- rel horizontal: tombol panah ---------- */
  $$('.ex-rw').forEach(function(w){
    var rail = $('.ex-rail', w), l = $('.ex-nav.l', w), r = $('.ex-nav.r', w);
    if(!rail || !l || !r) return;
    function cek(){
      l.disabled = rail.scrollLeft < 8;
      r.disabled = rail.scrollLeft + rail.clientWidth >= rail.scrollWidth - 8;
    }
    l.addEventListener('click', function(){ rail.scrollBy({ left: -rail.clientWidth * .85, behavior: reduce ? 'auto' : 'smooth' }); });
    r.addEventListener('click', function(){ rail.scrollBy({ left:  rail.clientWidth * .85, behavior: reduce ? 'auto' : 'smooth' }); });
    rail.addEventListener('scroll', cek, { passive: true });
    window.addEventListener('resize', cek);
    cek(); setTimeout(cek, 600);
    // seret dengan mouse (desktop)
    var down = false, sx = 0, sl = 0, moved = false;
    rail.addEventListener('mousedown', function(e){ down = true; moved = false; sx = e.pageX; sl = rail.scrollLeft; });
    window.addEventListener('mouseup', function(){ down = false; });
    rail.addEventListener('mousemove', function(e){
      if(!down) return;
      var dx = e.pageX - sx;
      if(Math.abs(dx) > 6){ moved = true; rail.style.scrollBehavior = 'auto'; rail.scrollLeft = sl - dx; }
    });
    rail.addEventListener('click', function(e){ if(moved){ e.preventDefault(); e.stopPropagation(); moved = false; } }, true);
    rail.addEventListener('mouseleave', function(){ down = false; rail.style.scrollBehavior = ''; });
  });

  /* ---------- angka statistik berhitung naik ---------- */
  var angka = $$('[data-count]');
  function formatAngka(n, el){
    var dec = el.getAttribute('data-dec') ? 1 : 0;
    var teks = dec ? n.toFixed(1).replace('.', ',') : Math.round(n).toLocaleString('id-ID');
    if(el.getAttribute('data-plus') && n > 0) teks += '+';
    if(el.getAttribute('data-pct')) teks += '%';
    return teks;
  }
  function hitung(el){
    var target = parseFloat(el.getAttribute('data-count')) || 0;
    if(reduce || target === 0){ el.textContent = formatAngka(target, el); return; }
    var mulai = null, dur = 1400;
    function f(t){
      if(mulai === null) mulai = t;
      var p = Math.min(1, (t - mulai) / dur), e = 1 - Math.pow(1 - p, 3);
      el.textContent = formatAngka(target * e, el);
      if(p < 1) requestAnimationFrame(f); else el.textContent = formatAngka(target, el);
    }
    requestAnimationFrame(f);
  }
  if('IntersectionObserver' in window){
    var ioA = new IntersectionObserver(function(en){
      en.forEach(function(x){ if(x.isIntersecting){ hitung(x.target); ioA.unobserve(x.target); } });
    }, { threshold: .4 });
    angka.forEach(function(a){ ioA.observe(a); });
  } else { angka.forEach(hitung); }

  /* ---------- progres scroll + tombol ke atas ---------- */
  var prog = $('#exProg'), up = $('#exUp'), tunggu = false;
  function onScroll(){
    var d = document.documentElement, tinggi = d.scrollHeight - d.clientHeight;
    var y = window.pageYOffset || d.scrollTop;
    if(prog) prog.style.width = (tinggi > 0 ? Math.min(100, y / tinggi * 100) : 0) + '%';
    if(up) up.classList.toggle('show', y > 700);
    tunggu = false;
  }
  window.addEventListener('scroll', function(){ if(!tunggu){ tunggu = true; requestAnimationFrame(onScroll); } }, { passive: true });
  onScroll();
  if(up) up.addEventListener('click', function(){ window.scrollTo({ top: 0, behavior: reduce ? 'auto' : 'smooth' }); });

  /* ---------- pop-up sambutan (tamu, sekali per sesi) ---------- */
  var md = $('#exMd');
  if(md){
    var tutup = function(){ md.classList.remove('show'); try{ sessionStorage.setItem('ex_md', '1'); }catch(e){} document.removeEventListener('keydown', escKey); };
    var escKey = function(e){ if(e.key === 'Escape') tutup(); };
    var seen = false; try{ seen = sessionStorage.getItem('ex_md') === '1'; }catch(e){}
    if(!seen){
      setTimeout(function(){
        // jangan ganggu bila video intro masih tampil
        if($('#introSplash')) { setTimeout(function(){ md.classList.add('show'); document.addEventListener('keydown', escKey); }, 4000); return; }
        md.classList.add('show'); document.addEventListener('keydown', escKey);
        var x = $('#exMdX'); if(x) x.focus();
      }, 5000);
    }
    $('#exMdX').addEventListener('click', tutup);
    md.addEventListener('click', function(e){ if(e.target === md) tutup(); });
    $$('a', md).forEach(function(a){ a.addEventListener('click', function(){ try{ sessionStorage.setItem('ex_md', '1'); }catch(e){} }); });
  }

  /* ---------- terakhir dilihat ---------- */
  var RC = 'ex_recent_v1', RC_MAX = 12;
  function bacaRC(){ try{ var d = JSON.parse(localStorage.getItem(RC) || '[]'); return Array.isArray(d) ? d : []; }catch(e){ return []; } }
  function tulisRC(d){ try{ localStorage.setItem(RC, JSON.stringify(d.slice(0, RC_MAX))); }catch(e){} }
  function catat(href, nama, img, harga){
    if(!href || !nama) return;
    var d = bacaRC().filter(function(x){ return x.n !== nama; });
    d.unshift({ h: href, n: nama, i: img || '', p: harga || '' });
    tulisRC(d);
  }
  document.addEventListener('click', function(e){
    var t = e.target.closest ? e.target.closest('.pc, .ex-fl, .feat-card, .ex-rc-card') : null;
    if(!t || t.classList.contains('ex-rc-card')) return;
    var a = t.matches('a') ? t : $('a[href]', t);
    var nama = '', img = '', harga = '';
    if(t.classList.contains('pc')){
      var n = $('.pc-name', t), im = $('.pc-img img', t), pr = $('.pc-price', t);
      nama = n ? n.textContent.trim() : ''; img = im ? im.getAttribute('src') : '';
      if(pr){ var c = pr.cloneNode(true); var dl = $('del', c); if(dl) dl.remove(); harga = c.textContent.replace(/\s+/g, ' ').trim(); }
      a = $('.pc-cover', t) || a;
    } else if(t.classList.contains('ex-fl')){
      var n2 = $('.ex-fl-n', t), im2 = $('img', t), pr2 = $('.ex-fl-p', t);
      nama = n2 ? n2.textContent.trim() : ''; img = im2 ? im2.getAttribute('src') : '';
      if(pr2){ var c2 = pr2.cloneNode(true); var d2 = $('del', c2); if(d2) d2.remove(); harga = c2.textContent.replace(/\s+/g, ' ').trim(); }
    } else {
      var n3 = $('h3', t), im3 = $('img', t), pr3 = $('.pr', t);
      nama = n3 ? n3.textContent.trim() : ''; img = im3 ? im3.getAttribute('src') : '';
      harga = pr3 ? pr3.textContent.replace(/\s+/g, ' ').trim() : '';
    }
    if(a) catat(a.getAttribute('href'), nama, img, harga);
  }, true);

  var rcSec = $('#terakhir'), rcList = $('#exRcList');
  function esc(s){ return String(s).replace(/[&<>"']/g, function(c){ return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function amanUrl(u){ return /^(javascript|data):/i.test(String(u).trim()) ? '#' : u; }
  function gambarRC(u){ return /^(javascript|data):/i.test(String(u).trim()) ? '' : u; }
  function renderRC(){
    if(!rcSec || !rcList) return;
    var d = bacaRC();
    if(!d.length){ rcSec.style.display = 'none'; return; }
    rcList.innerHTML = d.map(function(x){
      return '<a class="ex-rc-card" href="' + esc(amanUrl(x.h)) + '">' +
        '<img src="' + esc(gambarRC(x.i)) + '" alt="" loading="lazy">' +
        '<div><b>' + esc(x.n) + '</b>' + (x.p ? '<span>' + esc(x.p) + '</span>' : '') + '</div></a>';
    }).join('');
    rcSec.style.display = '';
    rcList.dispatchEvent(new Event('scroll'));
  }
  renderRC();
  var rcClear = $('#exRcClear');
  if(rcClear) rcClear.addEventListener('click', function(){ tulisRC([]); renderRC(); toast('Riwayat dihapus'); });

  /* ---------- filter harga + "tampilkan lebih banyak" pada katalog ---------- */
  var grid = $('#produk .pgrid');
  if(grid){
    var kartu = $$('.pc', grid), UKURAN = window.innerWidth < 700 ? 20 : 30;
    var st = { min: 0, max: 0, stok: false, batas: UKURAN };
    var cnt = $('#produk .toolbar .muted b'), more = $('#exMore'), moreBtn = $('#exMoreBtn'),
        moreTxt = $('#exMoreTxt'), moreBar = $('#exMoreBar'), none = $('#exNone');
    kartu.forEach(function(k){
      var pr = $('.pc-price', k), v = 0;
      if(pr){ var c = pr.cloneNode(true); var dl = $('del', c); if(dl) dl.remove(); v = parseInt(c.textContent.replace(/\D/g, ''), 10) || 0; }
      k._harga = v; k._habis = !!$('.pc-sold-out', k);
    });
    function terapkan(){
      var cocok = 0, tampil = 0;
      kartu.forEach(function(k){
        var ok = (!st.min || k._harga >= st.min) && (!st.max || k._harga < st.max) && (!st.stok || !k._habis);
        if(ok) cocok++;
        var boleh = ok && tampil < st.batas;
        if(boleh) tampil++;
        k.classList.toggle('ex-off', !boleh);
      });
      if(cnt) cnt.textContent = cocok;
      if(none) none.classList.toggle('show', cocok === 0 && kartu.length > 0);
      if(more){
        more.style.display = cocok > st.batas ? '' : 'none';
        if(moreTxt) moreTxt.textContent = 'Menampilkan ' + tampil + ' dari ' + cocok + ' produk';
        if(moreBar) moreBar.style.width = (cocok ? tampil / cocok * 100 : 0) + '%';
      }
      $$('.ex-chip', $('#exFlt') || document).forEach(function(c){
        var r = (c.getAttribute('data-r') || '0-0').split('-');
        c.classList.toggle('on', (+r[0]) === st.min && (+r[1]) === st.max);
      });
    }
    $$('#exFlt .ex-chip').forEach(function(c){
      c.addEventListener('click', function(){
        var r = c.getAttribute('data-r').split('-');
        st.min = +r[0]; st.max = +r[1]; st.batas = UKURAN; terapkan();
      });
    });
    var sw = $('#exStok');
    if(sw) sw.addEventListener('change', function(){ st.stok = sw.checked; st.batas = UKURAN; terapkan(); });
    if(moreBtn) moreBtn.addEventListener('click', function(){ st.batas += UKURAN; terapkan(); });
    var rs = $('#exReset');
    if(rs) rs.addEventListener('click', function(){ st.min = 0; st.max = 0; st.stok = false; st.batas = UKURAN; if(sw) sw.checked = false; terapkan(); });
    if(kartu.length) terapkan();
  }

  /* ---------- tombol hati & lihat cepat pada kartu produk ---------- */
  var EX = window.EX || { favs: [], login: false, csrf: '' };
  var favSet = {}; (EX.favs || []).forEach(function(i){ favSet[i] = true; });
  function idDari(href){ var m = /[?&]id=(\d+)/.exec(href || ''); return m ? parseInt(m[1], 10) : 0; }
  function setHati(id, on){
    if(on) favSet[id] = true; else delete favSet[id];
    $$('.pc').forEach(function(pc){
      if(pc._id !== id) return;
      var b = $('.ex-fav', pc); if(!b) return;
      b.classList.toggle('on', !!on); b.setAttribute('aria-pressed', on ? 'true' : 'false');
      var ic = $('i', b); if(ic) ic.className = (on ? 'fa-solid' : 'fa-regular') + ' fa-heart';
    });
    var qf = $('#exQvFav');
    if(qf && qf._id === id){ var q = $('i', qf); if(q) q.className = (on ? 'fa-solid' : 'fa-regular') + ' fa-heart'; }
  }
  function toggleHati(id, pcEl){
    if(!EX.login){ location.href = EX.loginUrl; return; }
    if(!id) return;
    var fd = new FormData(); fd.append('ex_fav', id); fd.append('csrf', EX.csrf);
    fetch(location.pathname + location.search, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
      .then(function(r){ return r.json(); })
      .then(function(j){
        if(j && j.login){ location.href = EX.loginUrl; return; }
        if(!j || !j.ok){ toast((j && j.msg) || 'Gagal menyimpan favorit'); return; }
        setHati(id, j.on);
        toast(j.on ? 'Ditambahkan ke favorit' : 'Dihapus dari favorit');
        if(pcEl){ var b = $('.ex-fav', pcEl); if(b){ b.classList.remove('pop'); void b.offsetWidth; b.classList.add('pop'); } }
      })
      .catch(function(){ toast('Koneksi bermasalah, coba lagi'); });
  }

  var qv = $('#exQv'), qvAktif = null;
  function bukaQV(pc){
    if(!qv) return;
    var cover = $('.pc-cover', pc), im = $('.pc-img img', pc), nm = $('.pc-name', pc), kt = $('.pc-label', pc), pr = $('.pc-price', pc), mt = $('.pc-meta', pc);
    qvAktif = pc;
    $('#exQvImg').src = im ? im.getAttribute('src') : '';
    $('#exQvImg').alt = nm ? nm.textContent.trim() : '';
    $('#exQvKat').textContent = kt ? kt.textContent.trim() : 'Produk';
    $('#exQvNama').textContent = nm ? nm.textContent.trim() : '';
    var h = $('#exQvHrg'); h.innerHTML = '';
    if(pr){
      var c = pr.cloneNode(true), dl = $('del', c), asli = dl ? dl.textContent : ''; if(dl) dl.remove();
      var s = $('small', c); if(s) s.remove();
      h.innerHTML = '<small>Rp</small>' + esc(c.textContent.trim()) + (asli ? '<del>' + esc(asli) + '</del>' : '');
    }
    var m = $('#exQvMt'); m.innerHTML = '';
    if(mt){ $$('span', mt).forEach(function(sp){ var e = document.createElement('span'); e.textContent = sp.textContent.trim(); if(sp.classList.contains('low')) e.className = 'low'; m.appendChild(e); }); }
    var go = $('#exQvGo'); go.href = cover ? cover.getAttribute('href') : '#';
    var qf = $('#exQvFav'); qf._id = pc._id || 0;
    var ic = $('i', qf); if(ic) ic.className = ((pc._id && favSet[pc._id]) ? 'fa-solid' : 'fa-regular') + ' fa-heart';
    qv.classList.add('show'); document.body.style.overflow = 'hidden';
    document.addEventListener('keydown', escQV);
    $('#exQvX').focus();
  }
  function tutupQV(){ if(!qv) return; qv.classList.remove('show'); document.body.style.overflow = ''; document.removeEventListener('keydown', escQV); qvAktif = null; }
  function escQV(e){ if(e.key === 'Escape') tutupQV(); }
  if(qv){
    $('#exQvX').addEventListener('click', tutupQV);
    qv.addEventListener('click', function(e){ if(e.target === qv) tutupQV(); });
    $('#exQvFav').addEventListener('click', function(){ if(qvAktif) toggleHati(qvAktif._id || 0, qvAktif); });
    $('#exQvGo').addEventListener('click', function(){
      if(!qvAktif) return;
      var nm = $('.pc-name', qvAktif), im = $('.pc-img img', qvAktif), pr = $('.pc-price', qvAktif), harga = '';
      if(pr){ var c = pr.cloneNode(true), d = $('del', c); if(d) d.remove(); harga = c.textContent.replace(/\s+/g, ' ').trim(); }
      catat($('#exQvGo').getAttribute('href'), nm ? nm.textContent.trim() : '', im ? im.getAttribute('src') : '', harga);
    });
  }

  $$('.pc').forEach(function(pc){
    var cover = $('.pc-cover', pc), wrap = $('.pc-imgwrap', pc);
    if(!wrap) return;
    pc._id = idDari(cover ? cover.getAttribute('href') : '');
    if($('.pc-off', pc)) pc.classList.add('has-off');
    var hb = document.createElement('button');
    hb.type = 'button'; hb.className = 'ex-fav' + (pc._id && favSet[pc._id] ? ' on' : '');
    hb.setAttribute('aria-label', 'Favorit'); hb.setAttribute('aria-pressed', pc._id && favSet[pc._id] ? 'true' : 'false');
    hb.innerHTML = '<i class="' + (pc._id && favSet[pc._id] ? 'fa-solid' : 'fa-regular') + ' fa-heart"></i>';
    hb.addEventListener('click', function(e){ e.preventDefault(); e.stopPropagation(); toggleHati(pc._id, pc); });
    wrap.appendChild(hb);
    var qb = document.createElement('button');
    qb.type = 'button'; qb.className = 'ex-qv'; qb.innerHTML = '<i class="fa-solid fa-eye"></i> Lihat cepat';
    qb.addEventListener('click', function(e){ e.preventDefault(); e.stopPropagation(); bukaQV(pc); });
    wrap.appendChild(qb);
  });

  /* ---------- kepadatan tampilan katalog ---------- */
  var dens = $('#exDens'), gridK = $('#produk .pgrid');
  if(dens && gridK){
    var DK = 'ex_dens_v1', dv = 'kecil';
    try{ dv = localStorage.getItem(DK) || 'kecil'; }catch(e){}
    var setD = function(v){
      gridK.classList.toggle('ex-big', v === 'besar');
      $$('button', dens).forEach(function(b){ b.classList.toggle('on', b.getAttribute('data-d') === v); });
      try{ localStorage.setItem(DK, v); }catch(e){}
    };
    $$('button', dens).forEach(function(b){ b.addEventListener('click', function(){ setD(b.getAttribute('data-d')); }); });
    setD(dv);
  }

  /* ---------- navigasi bagian (titik di sisi kiri) ---------- */
  var jump = $('#exJump');
  if(jump){
    var peta = [['voucher','Voucher'],['flash','Flash Sale'],['kategori','Kategori'],['terlaris','Terlaris'],['olahraga','Olahraga'],['terbaru','Baru Datang'],['segera-habis','Segera Habis'],
                ['rekomendasi','Untukmu'],['produk','Katalog'],['penawaran','Harga Hemat'],['keunggulan','Keunggulan'],['ulasan','Ulasan'],['faq','FAQ']];
    var ada = peta.filter(function(p){ return document.getElementById(p[0]); });
    if(ada.length > 2){
      jump.innerHTML = ada.map(function(p){ return '<a href="#' + p[0] + '" data-s="' + p[0] + '" aria-label="' + p[1] + '"><span>' + p[1] + '</span></a>'; }).join('');
      var tampilkan = function(){ jump.classList.toggle('show', (window.pageYOffset || 0) > 500); };
      window.addEventListener('scroll', tampilkan, { passive: true }); tampilkan();
      if('IntersectionObserver' in window){
        var ioJ = new IntersectionObserver(function(en){
          en.forEach(function(x){
            if(!x.isIntersecting) return;
            $$('a', jump).forEach(function(a){ a.classList.toggle('on', a.getAttribute('data-s') === x.target.id); });
          });
        }, { rootMargin: '-40% 0px -55% 0px' });
        ada.forEach(function(p){ ioJ.observe(document.getElementById(p[0])); });
      }
    }
  }

  /* ---------- sorot bagian tujuan saat tautan # ditekan ---------- */
  document.addEventListener('click', function(e){
    var a = e.target.closest ? e.target.closest('a[href^="#"]') : null;
    if(!a) return;
    var id = a.getAttribute('href').slice(1), t = id ? document.getElementById(id) : null;
    if(!t || id === 'produk') return;
    var box = t.querySelector('.ex-fs,.hm-cats,.feat,.ex-vcbar') || t;
    box.classList.remove('ex-hl'); void box.offsetWidth; box.classList.add('ex-hl');
    setTimeout(function(){ box.classList.remove('ex-hl'); }, 1700);
  });

  /* ---------- gambar produk gagal dimuat: tampilkan placeholder halus ---------- */
  $$('.ex-rc-card img').forEach(function(im){ im.addEventListener('error', function(){ im.style.visibility = 'hidden'; }); });
})();
</script>
</body>
</html>