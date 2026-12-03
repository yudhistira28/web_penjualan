<?php
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';
require_once 'cart_helper.php';
require_once '../includes/helpers.php';

// keranjang diambil dari database berdasarkan akun yang login,
// supaya tetap ada walaupun sempat logout lalu login lagi
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}
$user_id = (int) $_SESSION['user_id'];
$cart = cart_get_items($koneksi, $user_id);
$error = '';

// aksi untuk produk yang dicentang
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pilih = array_values(array_intersect(array_map('intval', (array) ($_POST['item'] ?? [])), array_keys($cart)));

    if (!$pilih) {
        $error = 'Pilih minimal satu produk terlebih dahulu.';
    } elseif (isset($_POST['hapus_pilih'])) {
        mysqli_query($koneksi, "DELETE FROM cart_items WHERE user_id = '$user_id' AND id IN (" . implode(',', $pilih) . ")");
        header("Location: cart.php");
        exit();
    } else {
        $_SESSION['checkout_pilih'] = $pilih;
        header("Location: checkout.php");
        exit();
    }
}

$akun = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT username, foto FROM users WHERE id = $user_id"));
$toko = setting($koneksi, 'nama_toko');
$page_title = 'Keranjang Saya';
$body_class = 'mk-hasbar';
include 'components/head.php';
include 'components/navbar.php';
?>
<style>
/* tabel keranjang dipadatkan karena ada menu samping */
@media (min-width:901px){
  .mk-acc .mk-cg{grid-template-columns:18px minmax(0,1fr) 84px 96px 114px 100px 50px;gap:10px;padding-left:18px;padding-right:18px}
  .mk-acc .mk-crow .var{font-size:12.5px}
  .mk-acc .mk-thumb{width:64px;height:64px}
}
@media (min-width:901px) and (max-width:1150px){
  .mk-acc .mk-cg{grid-template-columns:18px minmax(0,1fr) 96px 90px 46px}
  .mk-acc .mk-cg .unit,.mk-acc .mk-cg .var,.mk-acc .mk-chead span:nth-of-type(2){display:none}
  .mk-acc .mk-chead .p{grid-column:2}
  .mk-acc .mk-qty input{width:30px}
  .mk-acc .mk-qty button{width:26px}
  .mk-acc .mk-thumb{display:none}
}
</style>
<div class="mk"><div class="container mk-acc">
  <?php $menu = 'keranjang'; include 'components/account_nav.php'; ?>

  <div style="min-width:0">

  <?php if ($error): ?><div class="alert alert-error"><i class="fa-solid fa-circle-exclamation"></i> <?= h($error) ?></div><?php endif; ?>

  <?php if ($cart): ?>
  <form method="POST" id="fCart">
    <!-- tombol default: tekan Enter di kotak jumlah tidak boleh menghapus apa pun -->
    <button type="submit" name="checkout" value="1" class="sr-only" tabindex="-1" aria-hidden="true">Checkout</button>

    <div class="mk-box mk-cg mk-chead">
      <input type="checkbox" class="all" aria-label="Pilih semua">
      <span class="p">Produk</span><span>Harga Satuan</span><span>Kuantitas</span><span>Total Harga</span><span>Aksi</span>
    </div>

    <div class="mk-box">
      <div class="mk-store"><span class="mk-badge">Official</span><b><?= h($toko) ?></b>
        <a href="help_center.php" class="mk-red" title="Chat admin"><i class="fa-solid fa-comments"></i></a></div>

      <?php foreach ($cart as $item): $cid = (int) $item['cart_id']; ?>
      <div class="mk-cg mk-crow" data-id="<?= $cid ?>" data-sub="<?= (float) $item['price'] * $item['qty'] ?>" data-price="<?= (float) $item['price'] ?>">
        <input type="checkbox" class="chk" name="item[]" value="<?= $cid ?>" aria-label="Pilih <?= h($item['name']) ?>">
        <div class="mk-prod">
          <a href="detail.php?id=<?= (int) $item['id'] ?>"><img class="mk-thumb" src="<?= h(img_url('../', $item['image'])) ?>" alt=""></a>
          <a href="detail.php?id=<?= (int) $item['id'] ?>" class="clamp-2"><?= h($item['name']) ?></a>
        </div>
        <div class="var mk-mut">Variasi: <?= $item['variant_name'] ? h($item['variant_name']) : '-' ?></div>
        <div class="c unit">Rp<?= rp($item['price']) ?></div>
        <div class="c qc">
          <div class="mk-qty">
            <button type="button" onclick="updateQty(this,'dec')" aria-label="Kurangi">&minus;</button>
            <input type="number" class="qty-input" value="<?= (int) $item['qty'] ?>" min="1" aria-label="Jumlah" onchange="updateQty(this,'set')" onkeydown="if(event.key==='Enter'){event.preventDefault();this.blur();}">
            <button type="button" onclick="updateQty(this,'inc')" aria-label="Tambah">+</button>
          </div>
        </div>
        <div class="c sub mk-red">Rp<?= rp($item['price'] * $item['qty']) ?></div>
        <div class="c aks"><button type="button" class="mk-link" style="color:#222" onclick="removeItem(this)">Hapus</button></div>
      </div>
      <?php endforeach; ?>
    </div>

    <div class="mk-box mk-bar">
      <label style="display:flex;align-items:center;gap:12px;cursor:pointer"><input type="checkbox" class="all"> <span>Pilih Semua (<span id="jml"><?= count($cart) ?></span>)</span></label>
      <button type="submit" name="hapus_pilih" value="1" class="mk-link" style="color:#222" onclick="return konfirmasiHapus()">Hapus</button>
      <div class="tsum">Total (<span id="nPilih">0</span> produk): <b id="total">Rp0</b></div>
      <button type="submit" name="checkout" value="1" class="mk-btn primary" id="btnCo" disabled>Checkout</button>
    </div>
  </form>
  <?php else: ?>
  <div class="mk-box mk-empty">
    <i class="fa-solid fa-cart-shopping"></i>
    Keranjang belanjamu masih kosong.<br>
    <a href="index.php" class="mk-btn primary">Belanja Sekarang</a>
  </div>
  <?php endif; ?>

  </div>
</div></div>

<?php include 'components/footer.php'; ?>

<script>
function rupiah(n){ return 'Rp' + Math.round(n).toLocaleString('id-ID'); }
function rows(){ return Array.prototype.slice.call(document.querySelectorAll('.mk-crow')); }

// total hanya menghitung produk yang dicentang
function hitung(){
    var total = 0, n = 0, semua = rows();
    semua.forEach(function(r){
        if (r.querySelector('.chk').checked) { total += parseFloat(r.dataset.sub); n++; }
    });
    if (!document.getElementById('total')) return;
    document.getElementById('total').textContent = rupiah(total);
    document.getElementById('nPilih').textContent = n;
    document.getElementById('jml').textContent = semua.length;
    document.getElementById('btnCo').disabled = n === 0;
    document.querySelectorAll('.all').forEach(function(a){ a.checked = n > 0 && n === semua.length; });
}
document.addEventListener('change', function(e){
    if (e.target.classList.contains('all')) {
        rows().forEach(function(r){ r.querySelector('.chk').checked = e.target.checked; });
    }
    if (e.target.type === 'checkbox') hitung();
});
window.addEventListener('pageshow', hitung);

function konfirmasiHapus(){
    if (!document.querySelector('.mk-crow .chk:checked')) { alert('Pilih produk yang ingin dihapus.'); return false; }
    return confirm('Hapus produk yang dipilih dari keranjang?');
}

function updateQty(el, action){
    var row = el.closest('.mk-crow');
    var qty = action === 'set' ? (parseInt(el.value) || 1) : null;
    sendUpdate(row, action, qty);
}

function removeItem(el){
    if (!confirm('Hapus produk ini dari keranjang?')) return;
    sendUpdate(el.closest('.mk-crow'), 'remove', null);
}

function sendUpdate(row, action, qty){
    row.classList.add('busy');
    var body = new URLSearchParams({ id: row.dataset.id, action: action });
    if (qty !== null) { body.append('qty', qty); }

    fetch('update_cart.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: body.toString()
    })
    .then(function(res){ return res.json(); })
    .then(function(data){
        row.classList.remove('busy');
        var input = row.querySelector('.qty-input');
        if (!data.success) {
            alert(data.message || 'Gagal memperbarui keranjang');
            if (data.qty) { input.value = data.qty; }
            return;
        }
        if (data.removed) {
            row.remove();
            if (data.jenisProduk === 0) { location.reload(); return; }
        } else {
            input.value = data.qty;
            row.dataset.sub = data.qty * parseFloat(row.dataset.price);
            row.querySelector('.sub').textContent = rupiah(row.dataset.sub);
        }
        hitung();
    })
    .catch(function(){
        row.classList.remove('busy');
        alert('Terjadi kesalahan jaringan, coba lagi.');
    });
}
</script>
</body>
</html>