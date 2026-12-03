<?php
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';
require_once 'cart_helper.php';
require_once '../config/kategori_helper.php';
require_once '../includes/helpers.php';
require_once '../includes/product_card.php';
require_once '../includes/produk_ext.php';
require_once '../includes/akun_helper.php';

// keranjang terikat ke akun, jadi harus login dulu
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$id = (int) ($_GET['id'] ?? 0);
ensure_produk_ext($koneksi);

$res = mysqli_query($koneksi, "
    SELECT p.*, c.category_name
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE p.id = $id
");
$produk = mysqli_fetch_assoc($res);

if (!$produk) {
    http_response_code(404);
    die("Produk tidak ditemukan");
}

$kategoriNama = !empty($produk['category_name']) ? $produk['category_name'] : 'Lainnya';

// AMBIL DATA VARIAN
$variants = [];
$variantResult = mysqli_query($koneksi, "
    SELECT * FROM product_variants
    WHERE product_id = $id
    ORDER BY id ASC
");
while ($row = mysqli_fetch_assoc($variantResult)) {
    $variants[] = $row;
}
$hasVariants = count($variants) > 0;

$maxVariantStock = 0;
foreach ($variants as $v) {
    if ($v['stok'] > $maxVariantStock) {
        $maxVariantStock = $v['stok'];
    }
}
$stokTersedia = $hasVariants ? $maxVariantStock : (int) $produk['stock'];

// ULASAN: proses kiriman ulasan
$uid = (int) $_SESSION['user_id'];

// hanya pembeli dengan pesanan SELESAI yang memuat produk ini yang boleh mengulas
$st = mysqli_prepare($koneksi, "
    SELECT COUNT(*) FROM order_items oi
    JOIN orders o ON o.id = oi.order_id
    WHERE oi.product_id = ? AND o.user_id = ? AND o.status = 'selesai'
");
mysqli_stmt_bind_param($st, "ii", $id, $uid);
mysqli_stmt_execute($st);
mysqli_stmt_bind_result($st, $jmlBeli);
mysqli_stmt_fetch($st);
mysqli_stmt_close($st);
$bolehUlas = ((int) $jmlBeli > 0);

if (isset($_POST['submit_review'])) {
    $rating  = (int) ($_POST['rating'] ?? 0);
    $komentar = trim($_POST['comment'] ?? '');
    if (mb_strlen($komentar) > 1000) { $komentar = mb_substr($komentar, 0, 1000); }

    if (!$bolehUlas) {
        $_SESSION['review_msg'] = ['err', 'Ulasan hanya bisa diberikan setelah pesanan produk ini selesai.'];
    } elseif ($rating < 1 || $rating > 5) {
        $_SESSION['review_msg'] = ['err', 'Pilih jumlah bintang 1 sampai 5.'];
    } else {
        $pesanFoto = '';
        $foto = simpan_banyak_gambar('foto_ulasan', 'ulasan', 3, 2 * 1048576, $pesanFoto);
        if ($pesanFoto !== '') {
            hapus_foto_ulasan(implode(',', $foto));
            $_SESSION['review_msg'] = ['err', $pesanFoto];
        } else {
            $lama = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT photos FROM product_reviews WHERE product_id = $id AND user_id = $uid"));
            // foto baru menggantikan yang lama; tanpa foto baru, foto lama dipertahankan
            $simpan = $foto ? implode(',', $foto) : ($lama['photos'] ?? null);
            if ($foto && $lama) { hapus_foto_ulasan($lama['photos']); }
            // ulasan yang diubah membuat balasan penjual yang lama tidak berlaku
            $st = mysqli_prepare($koneksi, "
                INSERT INTO product_reviews (product_id, user_id, rating, comment, photos, status)
                VALUES (?, ?, ?, ?, ?, 'pending')
                ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment), photos = VALUES(photos),
                                        reply = NULL, replied_at = NULL, created_at = NOW(), status = 'pending'
            ");
            mysqli_stmt_bind_param($st, "iiiss", $id, $uid, $rating, $komentar, $simpan);
            mysqli_stmt_execute($st);
            mysqli_stmt_close($st);
            $_SESSION['review_msg'] = ['ok', 'Terima kasih! Ulasanmu terkirim dan akan tampil setelah disetujui admin.'];
        }
    }
    header("Location: detail.php?id=$id#ulasan");
    exit();
}
$reviewMsg = $_SESSION['review_msg'] ?? null;
unset($_SESSION['review_msg']);

// FAVORIT (klik lagi untuk membatalkan)
if (isset($_POST['favorit'])) {
    mysqli_query($koneksi, "DELETE FROM product_favorites WHERE product_id = $id AND user_id = $uid");
    if (mysqli_affected_rows($koneksi) === 0) {
        mysqli_query($koneksi, "INSERT INTO product_favorites (product_id, user_id) VALUES ($id, $uid)");
    }
    header("Location: detail.php?id=$id");
    exit();
}

$filterSah = ['semua', '5', '4', '3', '2', '1', 'komentar', 'foto'];
$filter = $_GET['filter'] ?? 'semua';
if (!is_string($filter) || !in_array($filter, $filterSah, true)) { $filter = 'semua'; }

// TOMBOL "MEMBANTU" pada ulasan
if (isset($_POST['suka'])) {
    $rid = (int) $_POST['suka'];
    $ada = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT id FROM product_reviews WHERE id = $rid AND product_id = $id AND user_id <> $uid"));
    if ($ada) {
        mysqli_query($koneksi, "DELETE FROM review_likes WHERE review_id = $rid AND user_id = $uid");
        if (mysqli_affected_rows($koneksi) === 0) {
            mysqli_query($koneksi, "INSERT INTO review_likes (review_id, user_id) VALUES ($rid, $uid)");
        }
    }
    header("Location: detail.php?id=$id&filter=$filter#r$rid");
    exit();
}

// PROSES TAMBAH KE KERANJANG / BELI SEKARANG
if (isset($_POST['add']) || isset($_POST['buy_now'])) {

    $qty = max(1, (int) ($_POST['qty'] ?? 1));

    if ($hasVariants) {

        $variantId = isset($_POST['variant_id']) ? (int) $_POST['variant_id'] : 0;
        $variantData = null;

        foreach ($variants as $v) {
            if ((int) $v['id'] === $variantId) {
                $variantData = $v;
                break;
            }
        }

        if (!$variantData) {
            echo "<script>alert('Silakan pilih varian terlebih dahulu'); window.location='detail.php?id=$id';</script>";
            exit();
        }

        if ($qty > $variantData['stok']) {
            echo "<script>alert('Stok varian \"" . addslashes($variantData['nama_rasa']) . "\" tidak mencukupi'); window.location='detail.php?id=$id';</script>";
            exit();
        }

        cart_add_item($koneksi, $_SESSION['user_id'], $produk['id'], $qty, $variantData['id']);

    } else {

        if ($qty > $produk['stock']) {
            echo "<script>alert('Stok tidak mencukupi'); window.location='detail.php?id=$id';</script>";
            exit();
        }

        cart_add_item($koneksi, $_SESSION['user_id'], $produk['id'], $qty);
    }

    if (isset($_POST['buy_now'])) {
        cart_pilih_produk($koneksi, $_SESSION['user_id'], $produk['id'], $hasVariants ? $variantData['id'] : 0);
    }

    header("Location: " . (isset($_POST['buy_now']) ? "checkout.php" : "cart.php"));
    exit();
}

// JUMLAH TERJUAL (dari pesanan yang sudah selesai)
$rsTerjual = mysqli_query($koneksi, "
    SELECT COALESCE(SUM(oi.quantity), 0) AS n
    FROM order_items oi
    JOIN orders o ON o.id = oi.order_id
    WHERE oi.product_id = $id AND o.status = 'selesai'
");
$terjual = (int) (mysqli_fetch_assoc($rsTerjual)['n'] ?? 0);

// DATA ULASAN: ringkasan, sebaran bintang, daftar ulasan, ulasan milik user ini
$ringkas = mysqli_fetch_assoc(mysqli_query($koneksi, "
    SELECT COALESCE(AVG(rating), 0) AS avg_rating, COUNT(*) AS jml FROM product_reviews WHERE product_id = $id AND status = 'tampil'
"));
$avgRating = (float) $ringkas['avg_rating'];
$jmlUlasan = (int) $ringkas['jml'];

$sebaran = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
$rsSeb = mysqli_query($koneksi, "SELECT rating, COUNT(*) AS n FROM product_reviews WHERE product_id = $id AND status = 'tampil' GROUP BY rating");
while ($r = mysqli_fetch_assoc($rsSeb)) {
    $sebaran[(int) $r['rating']] = (int) $r['n'];
}

// jumlah ulasan yang punya komentar / foto (untuk tombol filter)
$syaratKomentar = "TRIM(COALESCE(r.comment, '')) <> ''";
$syaratFoto     = "COALESCE(r.photos, '') <> ''";
$hitung = mysqli_fetch_assoc(mysqli_query($koneksi, "
    SELECT COALESCE(SUM($syaratKomentar), 0) AS komentar, COALESCE(SUM($syaratFoto), 0) AS foto
    FROM product_reviews r WHERE r.product_id = $id AND r.status = 'tampil'
"));
$syarat = ctype_digit($filter) ? " AND r.rating = " . (int) $filter
        : ($filter === 'komentar' ? " AND $syaratKomentar" : ($filter === 'foto' ? " AND $syaratFoto" : ''));

$daftarUlasan = mysqli_fetch_all(mysqli_query($koneksi, "
    SELECT r.*, u.nama_lengkap, u.name, u.username, u.foto AS foto_user,
           (SELECT COUNT(*) FROM review_likes l WHERE l.review_id = r.id) AS suka,
           (SELECT COUNT(*) FROM review_likes l WHERE l.review_id = r.id AND l.user_id = $uid) AS saya_suka
    FROM product_reviews r
    LEFT JOIN users u ON u.id = r.user_id
    WHERE r.product_id = $id AND r.status = 'tampil' $syarat
    ORDER BY r.created_at DESC, r.id DESC
    LIMIT 30
"), MYSQLI_ASSOC);

$ulasanSaya = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT * FROM product_reviews WHERE product_id = $id AND user_id = $uid LIMIT 1"));

// STATISTIK TOKO (untuk kartu toko)
$tokoProduk  = (int) (mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) AS n FROM products"))['n'] ?? 0);
$tokoTerjual = (int) (mysqli_fetch_assoc(mysqli_query($koneksi, "
    SELECT COALESCE(SUM(oi.quantity), 0) AS n FROM order_items oi
    JOIN orders o ON o.id = oi.order_id WHERE o.status = 'selesai'
"))['n'] ?? 0);
$tokoSelesai = (int) (mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) AS n FROM orders WHERE status = 'selesai'"))['n'] ?? 0);

// REKOMENDASI: produk lain di kategori yang sama, dilengkapi produk terbaru
$kategoriId = (int) ($produk['category_id'] ?? 0);
$rekomendasi = mysqli_fetch_all(mysqli_query($koneksi, "
    SELECT p.*, c.category_name,
           COALESCE(rv.avg_rating, 0) AS avg_rating, COALESCE(rv.review_count, 0) AS review_count
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    LEFT JOIN (
        SELECT product_id, AVG(rating) AS avg_rating, COUNT(*) AS review_count
        FROM product_reviews WHERE status = 'tampil' GROUP BY product_id
    ) rv ON rv.product_id = p.id
    WHERE p.id <> $id
    ORDER BY (p.category_id = $kategoriId) DESC, p.id DESC
    LIMIT 10
"), MYSQLI_ASSOC);

$gambar = !empty($produk['image']) ? $produk['image'] : 'no-image.png';
$harga  = (float) $produk['price'];
$asli   = (float) ($produk['original_price'] ?? 0);
$diskon = diskon_persen($harga, $asli);

// galeri: foto utama + foto tambahan
$galeri = [img_url('../', $gambar)];
$rsFoto = mysqli_query($koneksi, "SELECT image FROM product_images WHERE product_id = $id ORDER BY id");
while ($r = mysqli_fetch_assoc($rsFoto)) { $galeri[] = img_url('../', $r['image']); }

$fav = mysqli_fetch_assoc(mysqli_query($koneksi, "
    SELECT COUNT(*) AS n, COALESCE(SUM(user_id = $uid), 0) AS saya FROM product_favorites WHERE product_id = $id
"));

// spesifikasi: data otomatis + baris "Nama: Isi" dari admin
$spek = ['Kategori' => $kategoriNama, 'Stok' => $stokTersedia . ' unit', 'Kode Produk' => 'SB-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT)];
foreach (preg_split('/\R/', (string) ($produk['specs'] ?? '')) as $baris) {
    $bagian = array_map('trim', explode(':', $baris, 2));
    if (count($bagian) === 2 && $bagian[0] !== '' && $bagian[1] !== '') { $spek[$bagian[0]] = $bagian[1]; }
}
if ($hasVariants) { $spek['Variasi'] = implode(', ', array_column($variants, 'nama_rasa')); }
$spek['Dikirim Dari'] = 'Sanden, Bantul, DI Yogyakarta';

// pilihan jumlah cepat
$tiers = [];
foreach ([1, 2, 5, 10] as $t) {
    if ($t <= $stokTersedia) { $tiers[] = $t; }
}

$skema = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
$urlProduk = $skema . ($_SERVER['HTTP_HOST'] ?? 'localhost') . strtok($_SERVER['REQUEST_URI'] ?? '', '?') . '?id=' . $id;
$bagikan = rawurlencode($urlProduk);

// angka ringkas ala marketplace: 1.250 -> 1,2RB ; terjual: 10.400 -> 10RB+
function angka_rb($n, $plus = false)
{
    $n = (int) $n;
    if ($n < 1000) { return (string) $n; }
    if ($n >= 1000000) { return rtrim(rtrim(number_format($n / 1000000, 1, ',', ''), '0'), ',') . 'JT' . ($plus ? '+' : ''); }
    if ($plus && $n >= 10000) { return floor($n / 1000) . 'RB+'; }
    return rtrim(rtrim(number_format($n / 1000, 1, ',', ''), '0'), ',') . 'RB' . ($plus ? '+' : '');
}
// estimasi tiba (pengiriman Reguler 2-4 hari)
$bulanPendek = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$tgA = strtotime('+2 days'); $tgB = strtotime('+4 days');
$estimasiTiba = (date('n', $tgA) === date('n', $tgB))
    ? date('j', $tgA) . ' - ' . date('j', $tgB) . ' ' . $bulanPendek[(int) date('n', $tgB)]
    : date('j', $tgA) . ' ' . $bulanPendek[(int) date('n', $tgA)] . ' - ' . date('j', $tgB) . ' ' . $bulanPendek[(int) date('n', $tgB)];
$minGratis = (int) setting($koneksi, 'min_gratis_ongkir', '0');

$toko = setting($koneksi, 'nama_toko');
$page_title = $produk['name'];
$body_class = 'pr-page';
include 'components/head.php';
?>
<link rel="stylesheet" href="<?= h(asset_v('../', 'assets/css/produk.css')) ?>">
<style>
/* ===== Penyesuaian tampilan ala Shopee ===== */
.pr-top{grid-template-columns:450px minmax(0,1fr);gap:30px}
.pr-main{background:#fff;overflow:hidden;border-radius:2px}
.pr-main img{object-fit:cover}
.pr-thumbs button{background:#fff}
.mk h1.pr-title{font-size:20px;font-weight:500;line-height:1.45}
.pr-stats{margin-top:12px;font-size:14px}
.pr-stats>*{padding:0 18px}
.pr-stats a b{border-bottom:1px solid #333;padding-bottom:1px;font-weight:400}
.pr-stats a:first-child b{color:var(--primary);border-color:var(--primary);margin-right:4px;font-size:16px}
.pr-stats span b{font-weight:400;font-size:16px}
.pr-price{margin:16px 0 8px;padding:16px 20px;background:#fafafa;gap:14px}
.pr-price b{font-size:30px;font-weight:500}
.pr-price em{font-size:12px;font-weight:600}
.pr-row{padding:14px 20px;align-items:flex-start}
.pr-row>.k{padding-top:2px;color:#757575}
.pr-ship{display:flex;flex-direction:column;gap:5px}
.pr-ship .eta{display:inline-flex;align-items:center;gap:8px;color:#26aa99;font-weight:500}
.pr-ship small{font-size:12px;color:#757575}
.pr-vars .mk-opt span{min-width:64px;padding:8px 18px;background:#fff}
.pr-qty{gap:18px}
#stokInfo{text-transform:uppercase;font-size:13px;letter-spacing:.2px}
.pr-buy{gap:14px;padding:20px}
.pr-buy .mk-btn{height:48px;min-width:200px;border-radius:2px;font-size:15px}
.pr-share{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-top:16px}
@media (max-width:900px){.pr-top{grid-template-columns:1fr}}
</style>
<?php include 'components/navbar.php'; ?>
<div class="mk"><div class="container">

  <div class="crumb">
    <a href="index.php">Beranda</a><i class="fa-solid fa-angle-right"></i>
    <?php if (!empty($produk['category_id']) && !empty($produk['category_name'])): ?>
      <a href="index.php?kategori=<?= h(urlencode(kategori_slug($produk['category_name']))) ?>#produk"><?= h($kategoriNama) ?></a>
    <?php else: ?>
      <a href="index.php#produk"><?= h($kategoriNama) ?></a>
    <?php endif; ?>
    <i class="fa-solid fa-angle-right"></i>
    <span class="now ellipsis" style="max-width:420px"><?= h($produk['name']) ?></span>
  </div>

  <form method="POST" id="fFav"></form>
  <form method="POST" class="mk-box pr-top" id="formPesan">

    <!-- ===== GALERI ===== -->
    <div>
      <div class="pr-main"><img id="fotoUtama" src="<?= h($galeri[0]) ?>" alt="<?= h($produk['name']) ?>"></div>
      <?php if (count($galeri) > 1): ?>
      <div class="pr-strip">
        <div class="pr-thumbs" id="thumbs">
          <?php foreach ($galeri as $i => $g): ?>
            <button type="button" class="<?= $i === 0 ? 'on' : '' ?>" aria-label="Foto <?= $i + 1 ?>"><img src="<?= h($g) ?>" alt=""></button>
          <?php endforeach; ?>
        </div>
        <?php if (count($galeri) > 5): ?>
        <button type="button" class="pr-nav l" onclick="geserFoto(-1)" aria-label="Foto sebelumnya">&#8249;</button>
        <button type="button" class="pr-nav r" onclick="geserFoto(1)" aria-label="Foto berikutnya">&#8250;</button>
        <?php endif; ?>
      </div>
      <?php endif; ?>

      <div class="pr-share">
        <span>Bagikan:</span>
        <a style="background:#25d366" href="https://wa.me/?text=<?= $bagikan ?>" target="_blank" rel="noopener" aria-label="Bagikan ke WhatsApp"><i class="fa-brands fa-whatsapp"></i></a>
        <a style="background:#1877f2" href="https://www.facebook.com/sharer/sharer.php?u=<?= $bagikan ?>" target="_blank" rel="noopener" aria-label="Bagikan ke Facebook"><i class="fa-brands fa-facebook-f"></i></a>
        <a style="background:#000" href="https://twitter.com/intent/tweet?url=<?= $bagikan ?>" target="_blank" rel="noopener" aria-label="Bagikan ke X"><i class="fa-brands fa-x-twitter"></i></a>
        <button type="button" class="cp" style="background:#777" onclick="salinLink(this)" aria-label="Salin tautan" title="Salin tautan"><i class="fa-solid fa-link"></i></button>
        <button type="submit" form="fFav" name="favorit" value="1" class="pr-fav" aria-pressed="<?= $fav['saya'] ? 'true' : 'false' ?>">
          <i class="<?= $fav['saya'] ? 'fa-solid' : 'fa-regular' ?> fa-heart"></i> Favorit (<?= angka_rb($fav['n']) ?>)
        </button>
      </div>
    </div>

    <!-- ===== INFO & BELI ===== -->
    <div>
      <h1 class="pr-title"><span class="mk-badge">Original</span><?= h($produk['name']) ?></h1>
      <div class="pr-stats">
        <?php if ($jmlUlasan > 0): ?>
          <a href="#ulasan"><b><?= number_format($avgRating, 1) ?></b> <?= stars_html($avgRating) ?></a>
        <?php endif; ?>
        <a href="#ulasan"><b><?= angka_rb($jmlUlasan) ?></b> Penilaian</a>
        <span><b><?= angka_rb($terjual, true) ?></b> Terjual</span>
      </div>

      <div class="pr-price">
        <b>Rp<?= rp($harga) ?></b>
        <?php if ($diskon > 0): ?><del>Rp<?= rp($asli) ?></del><em>-<?= $diskon ?>%</em><?php endif; ?>
      </div>

      <div class="pr-row"><span class="k">Pengiriman</span>
        <div class="pr-ship">
          <span class="eta"><i class="fa-solid fa-truck-fast"></i> Estimasi tiba <?= h($estimasiTiba) ?></span>
          <small><?= $minGratis > 0 ? 'Gratis ongkir untuk belanja min. Rp' . rp($minGratis) . ' &bull; ' : '' ?>Kurir Reguler 2-4 hari, Express 1-2 hari</small>
        </div>
      </div>
      <div class="pr-row"><span class="k">Jaminan Toko</span><span><i class="fa-solid fa-shield-halved mk-red"></i> Garansi tukar 7 hari &bull; 100% Original</span></div>

      <?php if ($hasVariants): ?>
      <div class="pr-row"><span class="k">Variasi</span>
        <div class="pr-vars">
          <?php foreach ($variants as $v): $habis = $v['stok'] <= 0; ?>
            <label class="mk-opt <?= $habis ? 'off' : '' ?>">
              <input type="radio" name="variant_id" value="<?= (int) $v['id'] ?>" data-stok="<?= (int) $v['stok'] ?>"
                     onchange="onVariantChange(this)" <?= $habis ? 'disabled' : '' ?> required>
              <span><?= h($v['nama_rasa']) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <div class="pr-row"><span class="k">Kuantitas</span>
        <div class="pr-qty">
          <div class="mk-qty">
            <button type="button" onclick="setQty(qtyNow() - 1)" aria-label="Kurangi">&minus;</button>
            <input type="number" name="qty" id="qtyInput" min="1" max="<?= max(1, $stokTersedia) ?>" value="1" onchange="setQty(qtyNow())" aria-label="Jumlah" required>
            <button type="button" onclick="setQty(qtyNow() + 1)" aria-label="Tambah">+</button>
          </div>
          <span class="mk-mut" id="stokInfo"><?= $stokTersedia > 0 ? 'Tersedia ' . $stokTersedia : 'Stok habis' ?></span>
        </div>
      </div>

      <div class="pr-buy">
        <?php if ($stokTersedia > 0): ?>
          <button type="submit" name="add" value="1" class="mk-btn cart"><i class="fa-solid fa-cart-plus"></i> Masukkan Keranjang</button>
          <button type="submit" name="buy_now" value="1" class="mk-btn primary">Beli Sekarang</button>
        <?php else: ?>
          <button type="button" class="mk-btn primary" disabled>Stok Habis</button>
        <?php endif; ?>
      </div>
    </div>

    <div class="pr-mbar">
      <?php if ($stokTersedia > 0): ?>
        <button type="submit" name="add" value="1" class="mk-btn cart"><i class="fa-solid fa-cart-plus"></i> Keranjang</button>
        <button type="submit" name="buy_now" value="1" class="mk-btn primary">Beli Sekarang</button>
      <?php else: ?>
        <button type="button" class="mk-btn primary" disabled>Stok Habis</button>
      <?php endif; ?>
    </div>
  </form>

  <!-- ===== TOKO ===== -->
  <div class="mk-box pr-shop">
    <img src="../assets/img/logo.jpg" alt="">
    <div class="nm"><b><?= h($toko) ?></b>
      <div>
        <a href="help_center.php" class="mk-btn primary sm"><i class="fa-solid fa-comments"></i> Chat Sekarang</a>
        <a href="index.php" class="mk-btn sm"><i class="fa-solid fa-store"></i> Kunjungi Toko</a>
      </div>
    </div>
    <div class="angka">
      <span>Produk<b><?= $tokoProduk ?></b></span>
      <span>Terjual<b><?= $tokoTerjual ?></b></span>
      <span>Pesanan Selesai<b><?= $tokoSelesai ?></b></span>
    </div>
  </div>

  <section class="mk-box pr-sec" id="spesifikasi">
    <h2>Spesifikasi Produk</h2>
    <dl class="pr-spec">
      <?php foreach ($spek as $k => $v): ?><dt><?= h($k) ?></dt><dd><?= h($v) ?></dd><?php endforeach; ?>
    </dl>
  </section>

  <section class="mk-box pr-sec" id="deskripsi">
    <h2>Deskripsi Produk</h2>
    <?php if (trim((string) ($produk['description'] ?? '')) !== ''): ?>
      <div class="pr-desc"><?= h(trim($produk['description'])) ?></div>
    <?php else: ?>
      <div class="pr-desc"><?= h($produk['name']) ?> adalah perlengkapan olahraga kategori <?= h($kategoriNama) ?> dari <?= h($toko) ?>.
Ada pertanyaan tentang ukuran, warna, atau ketersediaan? Hubungi admin lewat <a href="help_center.php" class="mk-link">Chat Admin</a>.</div>
    <?php endif; ?>
  </section>

  <!-- ===== PENILAIAN ===== -->
  <section class="mk-box pr-sec" id="ulasan">
    <h2>Penilaian Produk</h2>

    <?php if ($reviewMsg): ?>
      <div class="alert <?= $reviewMsg[0] === 'ok' ? 'alert-success' : 'alert-error' ?>"><?= h($reviewMsg[1]) ?></div>
    <?php endif; ?>

    <div class="pr-filter">
      <div class="score"><div><b><?= number_format($avgRating, 1) ?></b> dari 5</div><?= stars_html($avgRating) ?></div>
      <div class="list">
        <?php
        $pilihan = ['semua' => 'Semua (' . $jmlUlasan . ')'];
        foreach ($sebaran as $bintang => $n) { $pilihan[(string) $bintang] = $bintang . ' Bintang (' . $n . ')'; }
        $pilihan['komentar'] = 'Dengan Komentar (' . (int) $hitung['komentar'] . ')';
        $pilihan['foto'] = 'Dengan Foto (' . (int) $hitung['foto'] . ')';
        foreach ($pilihan as $k => $label): ?>
          <a href="detail.php?id=<?= $id ?>&amp;filter=<?= $k ?>#ulasan" class="<?= $filter === (string) $k ? 'on' : '' ?>"><?= h($label) ?></a>
        <?php endforeach; ?>
      </div>
    </div>

    <?php foreach ($daftarUlasan as $u):
      $nm = $u['nama_lengkap'] ?: ($u['name'] ?: ($u['username'] ?: 'Pembeli'));
      $adaAva = !empty($u['foto_user']) && is_file(__DIR__ . '/../uploads/profile/' . $u['foto_user']);
      ensure_akun_tables($koneksi);
      if (akun_pref($koneksi, (int) $u['user_id'], 'ulasan_anonim', '0') === '1') {   // privasi: nama disamarkan
          $nm = mb_substr($nm, 0, 1) . str_repeat('*', 5) . mb_substr($nm, -1); $adaAva = false;
      }
    ?>
      <article class="pr-rv" id="r<?= (int) $u['id'] ?>">
        <span class="ava"><?php if ($adaAva): ?><img src="../uploads/profile/<?= h(rawurlencode($u['foto_user'])) ?>" alt=""><?php else: ?><?= h(strtoupper(mb_substr($nm, 0, 1))) ?><?php endif; ?></span>
        <div class="isi">
          <div><?= h($nm) ?></div>
          <?= stars_html($u['rating']) ?>
          <time><?= h(date('Y-m-d H:i', strtotime($u['created_at']))) ?> &bull; Pembeli terverifikasi</time>
          <?php if (trim((string) $u['comment']) !== ''): ?><p><?= nl2br(h($u['comment'])) ?></p><?php endif; ?>
          <?php if (!empty($u['photos'])): ?>
            <div class="pr-photos">
              <?php foreach (explode(',', $u['photos']) as $ft): ?>
                <button type="button" aria-label="Perbesar foto"><img src="../uploads/ulasan/<?= h(rawurlencode($ft)) ?>" alt="Foto ulasan" loading="lazy"></button>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
          <?php if (!empty($u['reply'])): ?>
            <div class="pr-reply"><b>Respon Penjual:</b><?= nl2br(h($u['reply'])) ?></div>
          <?php endif; ?>
          <form method="POST" action="detail.php?id=<?= $id ?>&amp;filter=<?= h($filter) ?>">
            <button type="submit" name="suka" value="<?= (int) $u['id'] ?>" class="pr-like <?= $u['saya_suka'] ? 'on' : '' ?>"
                    <?= (int) $u['user_id'] === $uid ? 'disabled' : '' ?> aria-label="Ulasan ini membantu">
              <i class="fa-solid fa-thumbs-up"></i> <?= (int) $u['suka'] > 0 ? (int) $u['suka'] : 'Membantu' ?>
            </button>
          </form>
        </div>
      </article>
    <?php endforeach; ?>
    <?php if (!$daftarUlasan): ?>
      <div class="mk-empty" style="padding:36px 0"><?= $jmlUlasan > 0 ? 'Tidak ada ulasan untuk filter ini.' : 'Belum ada ulasan untuk produk ini.' ?></div>
    <?php endif; ?>

    <?php if ($bolehUlas): ?>
      <form method="POST" enctype="multipart/form-data" class="rv-form" style="margin:18px 0 0;padding:0 14px">
        <h3><?= $ulasanSaya ? 'Ubah ulasanmu' : 'Tulis ulasan' ?></h3>
        <?php if ($ulasanSaya && ($ulasanSaya['status'] ?? 'tampil') === 'pending'): ?><p class="mk-mut" style="margin:0 0 10px">Ulasanmu sedang menunggu persetujuan admin.</p>
        <?php elseif ($ulasanSaya && ($ulasanSaya['status'] ?? '') === 'ditolak'): ?><p class="mk-mut" style="margin:0 0 10px;color:#c0392b">Ulasanmu tidak disetujui admin. Kamu bisa mengubah dan mengirim ulang.</p><?php endif; ?>
        <div class="starin" role="radiogroup" aria-label="Beri bintang">
          <?php for ($b = 5; $b >= 1; $b--): ?>
            <input type="radio" name="rating" id="st<?= $b ?>" value="<?= $b ?>" <?= ($ulasanSaya && (int) $ulasanSaya['rating'] === $b) ? 'checked' : '' ?> required>
            <label for="st<?= $b ?>" title="<?= $b ?> bintang">★</label>
          <?php endfor; ?>
        </div>
        <textarea class="textarea" name="comment" maxlength="1000" placeholder="Ceritakan kualitas, ukuran, atau pengalamanmu memakai produk ini..."><?= h($ulasanSaya['comment'] ?? '') ?></textarea>
        <label style="display:block;margin-top:12px">Foto (opsional, maks. 3 foto @ 2 MB)
          <input type="file" name="foto_ulasan[]" accept=".jpg,.jpeg,.png,.webp" multiple style="display:block;margin-top:6px"></label>
        <button type="submit" name="submit_review" value="1" class="mk-btn primary" style="margin-top:14px">Kirim Ulasan</button>
      </form>
    <?php else: ?>
      <p class="mk-mut" style="padding:16px 14px 0">Ulasan bisa ditulis setelah pesanan produk ini berstatus <b>Selesai</b>.</p>
    <?php endif; ?>
  </section>

  <?php if (!empty($rekomendasi)): ?>
  <section class="dsec" id="rekomendasi" style="padding-top:18px">
    <div class="sec-head">
      <div><h2 style="font-size:18px;font-weight:500">Produk Pilihan Toko</h2></div>
      <div class="rek-nav">
        <button type="button" onclick="geserRek(-1)" aria-label="Sebelumnya"><i class="fa-solid fa-chevron-left"></i></button>
        <button type="button" onclick="geserRek(1)" aria-label="Berikutnya"><i class="fa-solid fa-chevron-right"></i></button>
      </div>
    </div>
    <div class="rek" id="rekBaris">
      <?php foreach ($rekomendasi as $r) { echo kartu_produk($r, '../', '', true); } ?>
    </div>
  </section>
  <?php endif; ?>

</div></div>
<div class="pr-zoom" id="zoom"><img src="" alt="Foto ulasan diperbesar"></div>

<?php include 'components/footer.php'; ?>

<script>
var HARGA = <?= json_encode($harga) ?>;
var qtyInput = document.getElementById('qtyInput');
function qtyNow(){ return parseInt(qtyInput.value) || 1; }
function setQty(v){
    var max = parseInt(qtyInput.max) || 1;
    qtyInput.value = Math.min(Math.max(1, v), max);
    var tot = document.getElementById('totalHarga');
    if (tot) { tot.textContent = 'Rp' + Math.round(HARGA * qtyNow()).toLocaleString('id-ID'); }
    document.querySelectorAll('.pr-tier').forEach(function(t){ t.classList.toggle('on', parseInt(t.dataset.qty) === qtyNow()); });
}
function onVariantChange(el){
    var stok = parseInt(el.dataset.stok) || 0;
    qtyInput.max = stok;
    document.getElementById('stokInfo').textContent = 'Tersedia ' + stok;
    setQty(qtyNow());
}

// galeri foto
var thumbs = Array.prototype.slice.call(document.querySelectorAll('#thumbs button'));
var fotoKe = 0;
function pilihFoto(i){
    fotoKe = (i + thumbs.length) % thumbs.length;
    thumbs.forEach(function(t, n){ t.classList.toggle('on', n === fotoKe); });
    document.getElementById('fotoUtama').src = thumbs[fotoKe].querySelector('img').src;
    var wadah = document.getElementById('thumbs'), t = thumbs[fotoKe];
    wadah.scrollTo({left: t.offsetLeft - wadah.clientWidth / 2 + t.clientWidth / 2, behavior: 'smooth'});
}
function geserFoto(arah){ pilihFoto(fotoKe + arah); }
thumbs.forEach(function(t, i){
    t.addEventListener('click', function(){ pilihFoto(i); });
    t.addEventListener('mouseenter', function(){ pilihFoto(i); });
});

function salinLink(btn){
    var url = <?= json_encode($urlProduk, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    var beres = function(){ btn.innerHTML = '<i class="fa-solid fa-check"></i>'; setTimeout(function(){ btn.innerHTML = '<i class="fa-solid fa-link"></i>'; }, 1500); };
    if (navigator.clipboard) { navigator.clipboard.writeText(url).then(beres, function(){ prompt('Salin tautan ini:', url); }); }
    else { prompt('Salin tautan ini:', url); }
}

// perbesar foto ulasan
var zoom = document.getElementById('zoom');
document.querySelectorAll('.pr-photos button').forEach(function(b){
    b.addEventListener('click', function(){ zoom.querySelector('img').src = b.querySelector('img').src; zoom.classList.add('open'); });
});
zoom.addEventListener('click', function(){ zoom.classList.remove('open'); });
document.addEventListener('keydown', function(e){ if (e.key === 'Escape') zoom.classList.remove('open'); });

function geserRek(arah){
    document.getElementById('rekBaris').scrollBy({left: arah * 470, behavior: 'smooth'});
}
</script>
</body>
</html>