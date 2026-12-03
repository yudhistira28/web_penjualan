<?php
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';
require_once 'cart_helper.php';
require_once '../includes/helpers.php';
require_once '../includes/order_helper.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}
ensure_schema($koneksi);

$user_id = (int) $_SESSION['user_id'];
$error   = '';
$vMsg    = null;   // [ok(bool), pesan] hasil pemakaian voucher

// metode pembayaran => pilihan penyedia
$metode = [
    'E-Wallet'      => ['DANA', 'GoPay', 'OVO', 'ShopeePay'],
    'Transfer Bank' => ['BCA', 'BRI', 'BNI', 'Mandiri'],
    'QRIS'          => [],
    'COD'           => [],
];

// hanya produk yang dipilih di keranjang (atau lewat "Beli sekarang")
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$pilih  = array_map('intval', (array) ($isPost ? ($_POST['item'] ?? []) : ($_SESSION['checkout_pilih'] ?? [])));
$cart   = array_intersect_key(cart_get_items($koneksi, $user_id), array_flip($pilih));

if (!$cart) {
    header("Location: cart.php");
    exit();
}

$total = 0;   // subtotal produk
foreach ($cart as $item) {
    $total += $item['price'] * $item['qty'];
}
$subtotal = $total;

// ---------- buku alamat + data awal ----------
$alamatList = mysqli_fetch_all(mysqli_query($koneksi, "SELECT * FROM user_addresses WHERE user_id = $user_id ORDER BY is_default DESC, id DESC"), MYSQLI_ASSOC);
$prof = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT nama_lengkap, no_telepon FROM users WHERE id = '$user_id'"));
$last = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT customer_name, phone, address FROM orders WHERE user_id = '$user_id' ORDER BY id DESC LIMIT 1"));
$def  = $alamatList ? $alamatList[0] : null;   // alamat utama (urutan is_default DESC)

$v_nama   = trim($_POST['nama']   ?? ($def['nama'] ?? $last['customer_name'] ?? $prof['nama_lengkap'] ?? ''));
$v_phone  = trim($_POST['phone']  ?? ($def['telepon'] ?? $last['phone'] ?? $prof['no_telepon'] ?? ''));
$v_alamat = trim($_POST['alamat'] ?? ($def['alamat'] ?? $last['address'] ?? ''));
$v_pay    = $_POST['payment'] ?? 'E-Wallet';
$v_prov   = $_POST['provider'][$v_pay] ?? '';
$v_simpan = $isPost ? isset($_POST['simpan_alamat']) : !$alamatList;
$v_catatan = trim($_POST['catatan'] ?? '');
$v_voucher = strtoupper(trim($_POST['voucher'] ?? ''));

// ---------- pengiriman & voucher ----------
$kirimList = metode_kirim($koneksi);
$ongkirOpsi = [];
foreach ($kirimList as $kode => $m) { $ongkirOpsi[$kode] = ongkir_hitung($koneksi, $kode, $subtotal); }
$v_kirim = isset($kirimList[$_POST['kirim'] ?? '']) ? $_POST['kirim'] : 'reguler';

$diskon = 0; $voucherRow = null;
if ($isPost && $v_voucher !== '') {
    $vc = voucher_cek($koneksi, $v_voucher, $subtotal, $user_id);
    $vMsg = [$vc['ok'], $vc['msg']];
    if ($vc['ok']) { $diskon = $vc['diskon']; $voucherRow = $vc['v']; }
}
$ongkir = $ongkirOpsi[$v_kirim];
$grand  = max(0, $subtotal + $ongkir - $diskon);

// PROSES BUAT PESANAN
if ($isPost && isset($_POST['checkout'])) {
    $digit = preg_replace('/\D+/', '', $v_phone);

    if (count($cart) !== count(array_unique($pilih))) {
        $error = 'Isi keranjang berubah. Periksa kembali pesananmu.';
    } elseif ($v_nama === '' || $v_phone === '' || $v_alamat === '') {
        $error = 'Nama, nomor HP, dan alamat wajib diisi.';
    } elseif (strlen($digit) < 8 || strlen($digit) > 15) {
        $error = 'Nomor HP tidak valid (8-15 angka).';
    } elseif (!isset($metode[$v_pay]) || ($metode[$v_pay] && !in_array($v_prov, $metode[$v_pay], true))) {
        $error = 'Pilih metode pembayaran.';
    } elseif ($v_voucher !== '' && !$voucherRow) {
        $error = $vMsg ? $vMsg[1] : 'Voucher tidak valid.';
    } else {
        // cek stok sebelum pesanan dibuat
        foreach ($cart as $item) {
            if ($item['qty'] > $item['stock']) {
                $error = 'Stok "' . $item['name'] . ($item['variant_name'] ? ' - ' . $item['variant_name'] : '') . '" tidak mencukupi (sisa ' . (int) $item['stock'] . ').';
                break;
            }
        }
    }

    if ($error === '') {
        $payment  = $metode[$v_pay] ? $v_pay . ' - ' . $v_prov : $v_pay;
        $cod      = is_cod($payment);
        $deadline = $cod ? null : date('Y-m-d H:i:s', time() + max(1, (int) setting($koneksi, 'batas_bayar_jam', 24)) * 3600);
        $voucherKode = $voucherRow ? $voucherRow['code'] : null;
        $catatanSimpan = mb_substr($v_catatan, 0, 500);
        $kirimKode = $v_kirim;

        try {
            mysqli_begin_transaction($koneksi);

            $st = mysqli_prepare($koneksi, "
                INSERT INTO orders (user_id, total, payment_method, payment_status, status, customer_name, phone, address,
                                    subtotal, shipping_cost, shipping_method, discount, voucher_code, note, pay_deadline)
                VALUES (?, ?, ?, 'pending', 'pending', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            mysqli_stmt_bind_param($st, "idssssddsdsss",
                $user_id, $grand, $payment, $v_nama, $v_phone, $v_alamat,
                $subtotal, $ongkir, $kirimKode, $diskon, $voucherKode, $catatanSimpan, $deadline);
            mysqli_stmt_execute($st);
            $order_id = mysqli_insert_id($koneksi);
            mysqli_stmt_close($st);

            $stI = mysqli_prepare($koneksi, "INSERT INTO order_items (order_id, product_id, quantity, price, variant_id, variant_name) VALUES (?, ?, ?, ?, ?, ?)");
            foreach ($cart as $item) {
                $pid = (int) $item['id']; $qty = (int) $item['qty']; $prc = (float) $item['price'];
                $vid = (int) $item['variant_id']; $vnm = $item['variant_name'];
                mysqli_stmt_bind_param($stI, "iiidis", $order_id, $pid, $qty, $prc, $vid, $vnm);
                mysqli_stmt_execute($stI);
                stok_kurangi($koneksi, $pid, $vid, $qty, $order_id);   // stok berkurang + tercatat di riwayat stok
            }
            mysqli_stmt_close($stI);

            // hapus HANYA produk yang dipesan, sisanya tetap di keranjang
            $ids = implode(',', array_map('intval', array_keys($cart)));
            mysqli_query($koneksi, "DELETE FROM cart_items WHERE user_id = '$user_id' AND id IN ($ids)");

            if ($voucherRow) {
                $vid2 = (int) $voucherRow['id'];
                mysqli_query($koneksi, "UPDATE vouchers SET terpakai = terpakai + 1 WHERE id = $vid2");
            }

            // simpan alamat ke buku alamat bila belum tersimpan
            if ($v_simpan) {
                $sudahAda = false;
                foreach ($alamatList as $al) { if ($al['alamat'] === $v_alamat && $al['telepon'] === $v_phone) { $sudahAda = true; } }
                if (!$sudahAda) {
                    $labelA = 'Alamat ' . (count($alamatList) + 1);
                    $default = $alamatList ? 0 : 1;
                    $stA = mysqli_prepare($koneksi, "INSERT INTO user_addresses (user_id, label, nama, telepon, alamat, is_default) VALUES (?, ?, ?, ?, ?, ?)");
                    mysqli_stmt_bind_param($stA, "issssi", $user_id, $labelA, $v_nama, $v_phone, $v_alamat, $default);
                    mysqli_stmt_execute($stA);
                    mysqli_stmt_close($stA);
                }
            }

            catat_tracking($koneksi, $order_id, 'pending', $cod ? 'Pesanan dibuat (bayar di tempat)' : 'Pesanan dibuat, menunggu pembayaran');
            mysqli_commit($koneksi);
            unset($_SESSION['checkout_pilih']);

            header("Location: pesanan_detail.php?id=" . $order_id . "&baru=1");
            exit();
        } catch (Throwable $e) {
            mysqli_rollback($koneksi);
            $error = 'Pesanan gagal dibuat, silakan coba lagi.';
        }
    }
}

$toko = setting($koneksi, 'nama_toko');
$lengkap = $v_nama !== '' && $v_phone !== '' && $v_alamat !== '';

$page_title = 'Checkout';
$HD_JUDUL = 'Checkout';
include 'components/head.php';
include 'components/navbar.php';
?>
<div class="mk"><div class="container">

  <?php if ($error): ?>
    <div class="alert alert-error"><i class="fa-solid fa-circle-exclamation"></i> <?= h($error) ?></div>
  <?php endif; ?>

  <form method="POST" id="fCo">
    <?php foreach (array_keys($cart) as $cid): ?><input type="hidden" name="item[]" value="<?= (int) $cid ?>"><?php endforeach; ?>

    <!-- ALAMAT -->
    <section class="mk-box mk-addr<?= $lengkap ? '' : ' open' ?>" id="addr">
      <h2><i class="fa-solid fa-location-dot"></i> Alamat Pengiriman</h2>
      <?php if ($lengkap): ?>
      <div class="now">
        <b><?= h($v_nama) ?> (<?= h($v_phone) ?>)</b>
        <span><?= h($v_alamat) ?></span>
        <button type="button" class="mk-link" onclick="bukaAlamat()">Ubah</button>
      </div>
      <?php endif; ?>
      <?php if ($alamatList): ?>
        <div class="co-saved">
          <span class="mk-mut">Pilih dari buku alamat:</span>
          <?php foreach ($alamatList as $al): ?>
            <button type="button" class="co-chip" data-n="<?= h($al['nama']) ?>" data-t="<?= h($al['telepon']) ?>" data-a="<?= h($al['alamat']) ?>"><?= h($al['label'] ?: $al['nama']) ?><?= $al['is_default'] ? ' &bull; Utama' : '' ?></button>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <div class="edit">
        <input class="mk-in" type="text" name="nama" value="<?= h($v_nama) ?>" placeholder="Nama lengkap" aria-label="Nama lengkap" required>
        <input class="mk-in" type="text" name="phone" value="<?= h($v_phone) ?>" placeholder="No. HP" aria-label="No. HP" required>
        <textarea class="mk-ta" name="alamat" placeholder="Alamat lengkap pengiriman" aria-label="Alamat" required><?= h($v_alamat) ?></textarea>
        <label class="co-ck"><input type="checkbox" name="simpan_alamat" value="1" <?= $v_simpan ? 'checked' : '' ?>> Simpan ke buku alamat</label>
      </div>
    </section>

    <!-- PRODUK -->
    <section class="mk-box mk-sec">
      <div class="mk-og h"><h2>Produk Dipesan</h2><span>Harga Satuan</span><span>Jumlah</span><span>Subtotal Produk</span></div>
      <p style="margin:22px 0 0;display:flex;align-items:center;gap:10px;flex-wrap:wrap">
        <span class="mk-badge">Official</span> <?= h($toko) ?>
        <a href="help_center.php" style="color:#26aa99;margin-left:8px"><i class="fa-solid fa-comments"></i> Chat sekarang</a>
      </p>
      <?php foreach ($cart as $item): ?>
      <div class="mk-og r">
        <div class="mk-prod">
          <img class="mk-thumb" style="width:46px;height:46px" src="<?= h(img_url('../', $item['image'])) ?>" alt="">
          <div><div class="clamp-2"><?= h($item['name']) ?></div>
            <small class="mk-mut"><?= $item['variant_name'] ? 'Variasi: ' . h($item['variant_name']) : '' ?><span class="mk-hp"> x<?= (int) $item['qty'] ?></span></small></div>
        </div>
        <div>Rp<?= rp($item['price']) ?></div>
        <div><?= (int) $item['qty'] ?></div>
        <div>
          <b>Rp<?= rp($item['price'] * $item['qty']) ?></b>
        </div>
      </div>
      <?php endforeach; ?>
      <div class="co-note">
        <label>Pesan untuk penjual:</label>
        <input class="mk-in" type="text" name="catatan" maxlength="500" value="<?= h($v_catatan) ?>" placeholder="(Opsional) mis. ukuran, warna, atau pesan khusus">
      </div>
      <div class="co-ship">
        <b>Opsi Pengiriman</b>
        <div class="mk-pay">
          <?php foreach ($kirimList as $kode => $m): ?>
          <label class="mk-opt"><input type="radio" name="kirim" value="<?= h($kode) ?>" data-biaya="<?= (int) $ongkirOpsi[$kode] ?>" <?= $v_kirim === $kode ? 'checked' : '' ?>>
            <span><?= h($m['nama']) ?> &middot; <?= $ongkirOpsi[$kode] > 0 ? 'Rp' . rp($ongkirOpsi[$kode]) : 'Gratis' ?> <small class="mk-mut">(<?= h($m['estimasi']) ?>)</small></span></label>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="mk-ship">
        <div></div>
        <div>Total Pesanan (<?= count($cart) ?> produk): <b class="mk-red" style="font-size:20px">Rp<?= rp($subtotal) ?></b></div>
      </div>
    </section>

    <!-- PEMBAYARAN + RINGKASAN -->
    <section class="mk-box">
      <div class="mk-sec">
        <h2>Metode Pembayaran</h2>
        <div class="mk-pay">
          <?php foreach ($metode as $m => $x): ?>
          <label class="mk-opt"><input type="radio" name="payment" value="<?= h($m) ?>" <?= $v_pay === $m ? 'checked' : '' ?>><span><?= h($m) ?></span></label>
          <?php endforeach; ?>
        </div>

        <?php foreach ($metode as $m => $list): if (!$list && $m !== 'QRIS') continue; ?>
        <div class="mk-prov<?= $v_pay === $m ? ' show' : '' ?>" data-m="<?= h($m) ?>">
          <?php if ($list): ?>
          <div class="mk-pay">
            <?php foreach ($list as $i => $p): $on = ($v_pay === $m && $v_prov !== '') ? $v_prov === $p : $i === 0; ?>
            <label class="mk-opt"><input type="radio" name="provider[<?= h($m) ?>]" value="<?= h($p) ?>" <?= $on ? 'checked' : '' ?>><span><?= h($p) ?></span></label>
            <?php endforeach; ?>
          </div>
          <?php else: ?>
          <div class="mk-qris">
            <img src="uploads/qris.jpg" alt="Kode QRIS <?= h($toko) ?>">
            <p>Buka aplikasi <b>e-wallet / m-banking</b>, pilih <b>Scan QRIS</b>, lalu arahkan kamera ke kode ini.</p>
          </div>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>

      <div class="co-voucher">
        <h2><i class="fa-solid fa-ticket" style="color:#ee4d2d"></i> Voucher Toko</h2>
        <div class="row">
          <input class="mk-in" type="text" name="voucher" value="<?= h($v_voucher) ?>" placeholder="Masukkan kode voucher" style="text-transform:uppercase">
          <button type="submit" name="apply_voucher" value="1" class="mk-btn" formnovalidate>Pakai</button>
        </div>
        <?php if ($vMsg): ?><div class="vmsg <?= $vMsg[0] ? 'ok' : 'err' ?>"><?= h($vMsg[1]) ?></div><?php endif; ?>
      </div>

      <div class="mk-total">
        <dl>
          <dt>Subtotal Pesanan</dt><dd id="rSub" data-v="<?= (float) $subtotal ?>">Rp<?= rp($subtotal) ?></dd>
          <dt>Subtotal Pengiriman</dt><dd id="rOng">Rp<?= rp($ongkir) ?></dd>
          <dt>Diskon Voucher</dt><dd id="rDis" data-v="<?= (float) $diskon ?>"><?= $diskon > 0 ? '-Rp' . rp($diskon) : 'Rp0' ?></dd>
          <dt>Total Pembayaran</dt><dd class="big" id="rTot">Rp<?= rp($grand) ?></dd>
        </dl>
        <div class="go"><button type="submit" name="checkout" value="1" class="mk-btn primary">Buat Pesanan</button></div>
      </div>
    </section>
  </form>

</div></div>

<?php include 'components/footer.php'; ?>

<script>
function bukaAlamat(){
    var a = document.getElementById('addr');
    a.classList.add('open');
    a.querySelector('input').focus();
}
// isian alamat yang tersembunyi harus dibuka supaya pesan "wajib diisi" terlihat
document.getElementById('fCo').addEventListener('invalid', function(){
    document.getElementById('addr').classList.add('open');
}, true);
// pilih alamat dari buku alamat
document.querySelectorAll('.co-chip').forEach(function(c){
    c.addEventListener('click', function(){
        var f = document.getElementById('fCo');
        f.querySelector('[name=nama]').value = c.dataset.n;
        f.querySelector('[name=phone]').value = c.dataset.t;
        f.querySelector('[name=alamat]').value = c.dataset.a;
        document.getElementById('addr').classList.add('open');
    });
});
// hitung total saat opsi pengiriman berubah
function hitungTotal(){
    var sub = parseFloat(document.getElementById('rSub').dataset.v) || 0;
    var dis = parseFloat(document.getElementById('rDis').dataset.v) || 0;
    var r = document.querySelector('input[name="kirim"]:checked');
    var ong = r ? parseFloat(r.dataset.biaya) : 0;
    function rp(n){ return 'Rp' + Math.round(n).toLocaleString('id-ID'); }
    document.getElementById('rOng').textContent = rp(ong);
    document.getElementById('rTot').textContent = rp(Math.max(0, sub + ong - dis));
}
document.querySelectorAll('input[name="kirim"]').forEach(function(r){ r.addEventListener('change', hitungTotal); });
document.querySelectorAll('input[name="payment"]').forEach(function(r){
    r.addEventListener('change', function(){
        document.querySelectorAll('.mk-prov').forEach(function(b){ b.classList.toggle('show', b.dataset.m === r.value); });
    });
});
</script>
</body>
</html>
