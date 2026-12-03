<?php
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';
require_once 'cart_helper.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode([
        'success' => false,
        'message' => 'Sesi login berakhir, silakan login kembali'
    ]);
    exit();
}

$user_id = (int) $_SESSION['user_id'];
$cartId  = isset($_POST['id']) ? (int) $_POST['id'] : 0;
$action  = $_POST['action'] ?? null; // 'inc' | 'dec' | 'set' | 'remove'
$qty     = isset($_POST['qty']) ? (int) $_POST['qty'] : null;

// pastikan baris keranjang ini benar milik user yang sedang login
$check = mysqli_query($koneksi, "
    SELECT
        ci.qty,
        ci.variant_id,
        p.stock AS product_stock,
        pv.stok AS variant_stock
    FROM cart_items ci
    INNER JOIN products p ON p.id = ci.product_id
    LEFT JOIN product_variants pv ON pv.id = ci.variant_id
    WHERE ci.id = '$cartId' AND ci.user_id = '$user_id'
");

$row = $check ? mysqli_fetch_assoc($check) : null;

if (!$cartId || !$row) {
    echo json_encode([
        'success' => false,
        'message' => 'Produk tidak ditemukan di keranjang'
    ]);
    exit();
}

$stock      = $row['variant_id'] ? (int) $row['variant_stock'] : (int) $row['product_stock'];
$currentQty = (int) $row['qty'];

if ($action === 'remove') {

    mysqli_query($koneksi, "DELETE FROM cart_items WHERE id='$cartId' AND user_id='$user_id'");

} else {

    if ($action === 'inc') {
        $newQty = $currentQty + 1;
    } elseif ($action === 'dec') {
        $newQty = max(1, $currentQty - 1);
    } elseif ($action === 'set' && $qty !== null) {
        $newQty = max(1, $qty);
    } else {
        echo json_encode(['success' => false, 'message' => 'Aksi tidak valid']);
        exit();
    }

    if ($newQty > $stock) {
        echo json_encode([
            'success' => false,
            'message' => 'Stok tidak mencukupi. Sisa stok: ' . $stock,
            'qty'     => $currentQty,
            'stock'   => $stock
        ]);
        exit();
    }

    mysqli_query($koneksi, "UPDATE cart_items SET qty='$newQty' WHERE id='$cartId' AND user_id='$user_id'");
}

// hitung ulang seluruh keranjang dari database
$cart      = cart_get_items($koneksi, $user_id);
$total     = 0;
$totalQty  = 0;
$itemQty   = 0;
$itemSub   = 0;

foreach ($cart as $cid => $item) {

    $sub = $item['price'] * $item['qty'];

    $total    += $sub;
    $totalQty += $item['qty'];

    if ((string) $cid === (string) $cartId) {
        $itemQty = $item['qty'];
        $itemSub = $sub;
    }
}

echo json_encode([
    'success'            => true,
    'removed'            => !isset($cart[$cartId]),
    'qty'                => $itemQty,
    'subtotal_formatted' => 'Rp ' . number_format($itemSub, 0, ',', '.'),
    'total_formatted'    => 'Rp ' . number_format($total, 0, ',', '.'),
    'totalQty'           => $totalQty,
    'jenisProduk'        => count($cart)
]);
