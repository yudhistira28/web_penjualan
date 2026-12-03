<?php
/**
 * cart_helper.php
 *
 * Kumpulan fungsi untuk mengelola keranjang belanja yang disimpan di
 * database (tabel cart_items), bukan di session PHP.
 *
 * Kenapa dipindah dari session ke database?
 * Karena session akan hilang / berganti saat user logout, sehingga
 * keranjang yang sudah dipilih ikut hilang. Dengan menyimpan di
 * database dan mengaitkannya ke user_id, keranjang akan tetap ada
 * walaupun user logout lalu login kembali.
 *
 * Sebelum dipakai, pastikan sudah include koneksi.php terlebih dahulu
 * agar variabel $koneksi tersedia.
 */

/**
 * Mengambil seluruh isi keranjang milik satu user, lengkap dengan
 * data produk (nama, harga, gambar, stok) hasil JOIN ke tabel
 * products / product_variants supaya datanya selalu up to date.
 *
 * Hasilnya array asosiatif dengan key = id baris cart_items (cart_id),
 * supaya setiap baris keranjang punya identitas unik walaupun produk
 * dan variannya sama seperti sebelumnya.
 */
function cart_get_items($koneksi, $user_id) {

    $items = [];

    $user_id = (int) $user_id;

    if ($user_id <= 0) {
        return $items;
    }

    $result = mysqli_query($koneksi, "
        SELECT
            ci.id AS cart_id,
            ci.product_id,
            ci.variant_id,
            ci.qty,
            p.name,
            p.price,
            p.image,
            p.stock AS product_stock,
            pv.nama_rasa AS variant_name,
            pv.stok AS variant_stock
        FROM cart_items ci
        INNER JOIN products p ON p.id = ci.product_id
        LEFT JOIN product_variants pv ON pv.id = ci.variant_id
        WHERE ci.user_id = '$user_id'
        ORDER BY ci.id ASC
    ");

    if (!$result) {
        return $items;
    }

    while ($row = mysqli_fetch_assoc($result)) {

        $cartId    = (int) $row['cart_id'];
        $variantId = (int) $row['variant_id'];

        $items[$cartId] = [
            'cart_id'      => $cartId,
            'id'           => (int) $row['product_id'],
            'name'         => $row['name'],
            'price'        => $row['price'],
            'image'        => $row['image'],
            'qty'          => (int) $row['qty'],
            'stock'        => $variantId ? (int) $row['variant_stock'] : (int) $row['product_stock'],
            'variant_id'   => $variantId,
            'variant_name' => $row['variant_name'],
        ];
    }

    return $items;
}

/**
 * Menambahkan produk ke keranjang (tabel cart_items) milik user.
 * Jika produk (dan varian) yang sama sudah ada di keranjang, qty-nya
 * akan ditambahkan, bukan membuat baris baru.
 */
function cart_add_item($koneksi, $user_id, $product_id, $qty, $variant_id = 0) {

    $user_id    = (int) $user_id;
    $product_id = (int) $product_id;
    $variant_id = (int) $variant_id;
    $qty        = (int) $qty;

    if ($user_id <= 0 || $product_id <= 0 || $qty <= 0) {
        return false;
    }

    $check = mysqli_query($koneksi, "
        SELECT id, qty FROM cart_items
        WHERE user_id = '$user_id'
        AND product_id = '$product_id'
        AND variant_id = '$variant_id'
    ");

    $existing = $check ? mysqli_fetch_assoc($check) : null;

    if ($existing) {

        $newQty = (int) $existing['qty'] + $qty;

        return mysqli_query($koneksi, "
            UPDATE cart_items
            SET qty = '$newQty'
            WHERE id = '".(int) $existing['id']."'
        ");
    }

    return mysqli_query($koneksi, "
        INSERT INTO cart_items (user_id, product_id, variant_id, qty)
        VALUES ('$user_id', '$product_id', '$variant_id', '$qty')
    ");
}

/**
 * Menandai satu produk di keranjang sebagai satu-satunya yang akan di-checkout
 * (dipakai tombol "Beli sekarang").
 */
function cart_pilih_produk($koneksi, $user_id, $product_id, $variant_id = 0) {

    $user_id    = (int) $user_id;
    $product_id = (int) $product_id;
    $variant_id = (int) $variant_id;

    $res = mysqli_query($koneksi, "
        SELECT id FROM cart_items
        WHERE user_id = '$user_id' AND product_id = '$product_id' AND variant_id = '$variant_id'
    ");
    $row = $res ? mysqli_fetch_assoc($res) : null;

    $_SESSION['checkout_pilih'] = $row ? [(int) $row['id']] : [];
}

/**
 * Total jumlah barang (qty) di keranjang milik user, dipakai untuk
 * angka badge keranjang di navbar.
 */
function cart_count($koneksi, $user_id) {

    $user_id = (int) $user_id;

    if ($user_id <= 0) {
        return 0;
    }

    $result = mysqli_query($koneksi, "
        SELECT SUM(qty) AS total
        FROM cart_items
        WHERE user_id = '$user_id'
    ");

    $row = $result ? mysqli_fetch_assoc($result) : null;

    return (int) ($row['total'] ?? 0);
}

/**
 * Mengosongkan keranjang milik user, dipanggil setelah checkout
 * berhasil dibuat jadi pesanan.
 */
function cart_clear($koneksi, $user_id) {

    $user_id = (int) $user_id;

    if ($user_id <= 0) {
        return false;
    }

    return mysqli_query($koneksi, "DELETE FROM cart_items WHERE user_id = '$user_id'");
}
