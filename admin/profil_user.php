<?php
/**
 * admin/profil_user.php
 * Fragmen HTML (dimuat lewat fetch ke modal di Kelola User): profil lengkap satu customer
 * - identitas & akun, ringkasan belanja, alamat, bank/kartu, pesanan, ulasan, retur, preferensi.
 */
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';
require_once '../includes/helpers.php';
require_once '../includes/order_helper.php';
require_once '../includes/akun_helper.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo '<div class="empty" style="color:var(--red)">Akses ditolak.</div>';
    exit();
}
ensure_schema($koneksi);
ensure_akun_tables($koneksi);

$id = (int) ($_GET['id'] ?? 0);
$st = mysqli_prepare($koneksi, "SELECT * FROM users WHERE id = ? LIMIT 1");
mysqli_stmt_bind_param($st, "i", $id);
mysqli_stmt_execute($st);
$u = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
mysqli_stmt_close($st);
if (!$u) { echo '<div class="empty" style="padding:30px">User tidak ditemukan.</div>'; exit(); }

function pf_all($k, $sql) { $r = @mysqli_query($k, $sql); return $r ? mysqli_fetch_all($r, MYSQLI_ASSOC) : []; }
function pf_one($k, $sql) { $r = @mysqli_query($k, $sql); return $r ? (mysqli_fetch_assoc($r) ?: []) : []; }
function pf_mask($n) { $n = (string) $n; $l = strlen($n); return $l <= 4 ? $n : str_repeat('*', $l - 4) . substr($n, -4); }

$nm = $u['nama_lengkap'] ?: ($u['name'] ?: $u['username']);
$fotoFile = $u['foto'] ?: ($u['foto_profil'] ?? '');
$foto = ($fotoFile && is_file(__DIR__ . '/../uploads/profile/' . $fotoFile))
    ? '../uploads/profile/' . rawurlencode($fotoFile)
    : 'https://ui-avatars.com/api/?name=' . urlencode($nm) . '&background=ffedea&color=e8281a&size=160';

$ringkas  = pf_one($koneksi, "SELECT COUNT(*) AS n, COALESCE(SUM(CASE WHEN status='selesai' THEN total END),0) AS belanja, MIN(created_at) AS pertama, MAX(created_at) AS terakhir FROM orders WHERE user_id = $id");
$perStatus = [];
foreach (pf_all($koneksi, "SELECT status, COUNT(*) AS n FROM orders WHERE user_id = $id GROUP BY status") as $r) { $perStatus[$r['status']] = (int) $r['n']; }
[$koinTotal] = akun_koin($koneksi, $id);
$jmlFav   = (int) (pf_one($koneksi, "SELECT COUNT(*) AS n FROM product_favorites WHERE user_id = $id")['n'] ?? 0);
$jmlCart  = (int) (pf_one($koneksi, "SELECT COALESCE(SUM(qty),0) AS n FROM cart_items WHERE user_id = $id")['n'] ?? 0);
$jmlUlas  = (int) (pf_one($koneksi, "SELECT COUNT(*) AS n FROM product_reviews WHERE user_id = $id")['n'] ?? 0);
$alamat   = pf_all($koneksi, "SELECT * FROM user_addresses WHERE user_id = $id ORDER BY is_default DESC, id DESC");
$bank     = pf_all($koneksi, "SELECT * FROM user_banks WHERE user_id = $id ORDER BY id DESC");
$pesanan  = pf_all($koneksi, "SELECT id, total, status, payment_method, created_at FROM orders WHERE user_id = $id ORDER BY id DESC LIMIT 6");
$ulasan   = pf_all($koneksi, "SELECT r.rating, r.comment, r.status, r.created_at, p.name AS produk FROM product_reviews r LEFT JOIN products p ON p.id = r.product_id WHERE r.user_id = $id ORDER BY r.id DESC LIMIT 4");
$retur    = pf_all($koneksi, "SELECT order_id, reason, status, created_at FROM order_returns WHERE user_id = $id ORDER BY id DESC LIMIT 4");
$prefs = [
    'Notifikasi pesanan' => akun_pref($koneksi, $id, 'notif_pesanan', '1') === '1',
    'Notifikasi promo'   => akun_pref($koneksi, $id, 'notif_promo', '1') === '1',
];
$chip = ['pending' => 'chip-amber', 'diproses' => 'chip-blue', 'dikirim' => 'chip-orange', 'selesai' => 'chip-green', 'dibatalkan' => 'chip-red'];
$stUlas = ['pending' => ['Menunggu', 'chip-amber'], 'tampil' => ['Tampil', 'chip-green'], 'ditolak' => ['Ditolak', 'chip-red']];
$tgl = function ($d) { return $d ? date('d M Y H:i', strtotime($d)) : '-'; };
?>
<style>
.pf-head{display:flex;gap:16px;align-items:center;margin-bottom:18px;flex-wrap:wrap}
.pf-head img{width:76px;height:76px;border-radius:50%;object-fit:cover;border:3px solid #fff;box-shadow:0 2px 10px rgba(0,0,0,.12)}
.pf-head h3{margin:0;font-size:22px;font-weight:800}
.pf-head p{margin:3px 0 0;color:var(--ink-3);font-size:13px}
.pf-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin-bottom:18px}
.pf-k{padding:12px 14px;border-radius:14px;background:var(--cream,#fff7f0)}
.pf-k span{display:block;font-size:11.5px;color:var(--ink-3)}
.pf-k b{display:block;font-size:17px;font-weight:800;margin-top:2px}
.pf-sec{margin-bottom:18px}
.pf-sec>h4{display:flex;align-items:center;gap:8px;margin:0 0 8px;font-size:12.5px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:var(--ink-3)}
.pf-sec>h4 i{color:var(--primary)}
.pf-box{border:1px solid var(--line-2);border-radius:14px;padding:4px 16px;font-size:14px}
.pf-row{display:flex;justify-content:space-between;gap:14px;padding:10px 0;border-top:1px dotted var(--line-2)}
.pf-row:first-child{border-top:0}
.pf-row small{color:var(--ink-3)}
.pf-row>span:last-child{text-align:right;min-width:0;word-break:break-word}
.pf-muted{padding:12px 0;color:var(--ink-3);font-size:13px}
@media(max-width:640px){.pf-grid{grid-template-columns:1fr 1fr}}
</style>

<div class="pf-head">
  <img src="<?= h($foto) ?>" alt="Foto profil">
  <div>
    <h3><?= h($nm) ?></h3>
    <p>@<?= h($u['username']) ?> &middot; ID #<?= (int) $u['id'] ?> &middot; <span class="chip <?= $u['role'] === 'admin' ? 'chip-blue' : 'chip-green' ?>"><?= h(ucfirst($u['role'])) ?></span></p>
  </div>
</div>

<div class="pf-grid">
  <div class="pf-k"><span>Total pesanan</span><b><?= (int) ($ringkas['n'] ?? 0) ?></b></div>
  <div class="pf-k"><span>Total belanja (selesai)</span><b>Rp <?= rp($ringkas['belanja'] ?? 0) ?></b></div>
  <div class="pf-k"><span>Koin SportBerkah</span><b><?= (int) $koinTotal ?></b></div>
  <div class="pf-k"><span>Ulasan</span><b><?= $jmlUlas ?></b></div>
  <div class="pf-k"><span>Favorit</span><b><?= $jmlFav ?> produk</b></div>
  <div class="pf-k"><span>Isi keranjang</span><b><?= $jmlCart ?> item</b></div>
  <div class="pf-k"><span>Pesanan pertama</span><b style="font-size:13px"><?= h($tgl($ringkas['pertama'] ?? null)) ?></b></div>
  <div class="pf-k"><span>Pesanan terakhir</span><b style="font-size:13px"><?= h($tgl($ringkas['terakhir'] ?? null)) ?></b></div>
</div>

<div class="pf-sec">
  <h4><i class="fa-solid fa-id-card"></i> Data akun</h4>
  <div class="pf-box">
    <div class="pf-row"><small>Nama lengkap</small><span><?= h($nm) ?></span></div>
    <div class="pf-row"><small>Username</small><span>@<?= h($u['username']) ?></span></div>
    <div class="pf-row"><small>Email</small><span><?= h($u['email'] ?: '-') ?></span></div>
    <div class="pf-row"><small>No. telepon</small><span><?= h($u['no_telepon'] ?: '-') ?></span></div>
    <div class="pf-row"><small>Terakhir aktif</small><span><?= h($tgl($u['last_active'] ?? null)) ?></span></div>
    <?php foreach ($prefs as $lb => $on): ?>
      <div class="pf-row"><small><?= h($lb) ?></small><span class="chip <?= $on ? 'chip-green' : '' ?>"><?= $on ? 'Aktif' : 'Nonaktif' ?></span></div>
    <?php endforeach; ?>
  </div>
</div>

<div class="pf-sec">
  <h4><i class="fa-solid fa-location-dot"></i> Buku alamat (<?= count($alamat) ?>)</h4>
  <div class="pf-box">
    <?php foreach ($alamat as $a): ?>
      <div class="pf-row"><span><b><?= h($a['label'] ?: 'Alamat') ?></b><?= $a['is_default'] ? ' <span class="chip chip-orange" style="height:20px;font-size:11px">Utama</span>' : '' ?><br><small><?= h($a['nama']) ?> &middot; <?= h($a['telepon']) ?></small></span><span><?= nl2br(h($a['alamat'])) ?></span></div>
    <?php endforeach; ?>
    <?php if (!$alamat): ?><div class="pf-muted">Belum menyimpan alamat.</div><?php endif; ?>
  </div>
</div>

<div class="pf-sec">
  <h4><i class="fa-solid fa-credit-card"></i> Bank &amp; kartu (<?= count($bank) ?>)</h4>
  <div class="pf-box">
    <?php foreach ($bank as $b): ?>
      <div class="pf-row"><span><b><?= h($b['nama_bank']) ?></b> <small>(<?= h($b['jenis'] === 'kartu' ? 'Kartu' : 'Bank') ?>)</small><br><small>a.n. <?= h($b['atas_nama']) ?></small></span><span><?= h(pf_mask($b['nomor'])) ?></span></div>
    <?php endforeach; ?>
    <?php if (!$bank): ?><div class="pf-muted">Belum menyimpan rekening atau kartu.</div><?php endif; ?>
  </div>
</div>

<div class="pf-sec">
  <h4><i class="fa-solid fa-bag-shopping"></i> Pesanan terbaru
    <?php foreach ($perStatus as $s => $n): ?><span class="chip <?= $chip[$s] ?? '' ?>" style="height:20px;font-size:11px;text-transform:none"><?= h(ord_status($s)[0]) ?> <?= $n ?></span><?php endforeach; ?>
    <a href="orders.php?q=<?= urlencode($nm) ?>" style="margin-left:auto;font-size:12px;text-transform:none;color:var(--primary)">Lihat semua &rarr;</a></h4>
  <div class="pf-box">
    <?php foreach ($pesanan as $o): ?>
      <div class="pf-row"><span><b>Order #<?= (int) $o['id'] ?></b><br><small><?= h($tgl($o['created_at'])) ?> &middot; <?= h($o['payment_method']) ?></small></span>
        <span><b>Rp <?= rp($o['total']) ?></b><br><span class="chip <?= $chip[$o['status']] ?? '' ?>" style="height:20px;font-size:11px"><?= h(ord_status($o['status'])[0]) ?></span></span></div>
    <?php endforeach; ?>
    <?php if (!$pesanan): ?><div class="pf-muted">Belum pernah memesan.</div><?php endif; ?>
  </div>
</div>

<div class="pf-sec">
  <h4><i class="fa-solid fa-star"></i> Ulasan produk (<?= $jmlUlas ?>)</h4>
  <div class="pf-box">
    <?php foreach ($ulasan as $r): $ls = $stUlas[$r['status'] ?? 'tampil'] ?? $stUlas['tampil']; ?>
      <div class="pf-row"><span><b><?= h($r['produk'] ?: 'Produk') ?></b><br><span style="color:#f5a623"><?= str_repeat('&#9733;', (int) $r['rating']) ?></span><span style="color:#ddd"><?= str_repeat('&#9733;', 5 - (int) $r['rating']) ?></span>
        <?= trim((string) $r['comment']) !== '' ? '<br><small>' . h(mb_strimwidth($r['comment'], 0, 120, '...')) . '</small>' : '' ?></span>
        <span><span class="chip <?= $ls[1] ?>" style="height:20px;font-size:11px"><?= $ls[0] ?></span></span></div>
    <?php endforeach; ?>
    <?php if (!$ulasan): ?><div class="pf-muted">Belum pernah memberi ulasan.</div><?php endif; ?>
  </div>
</div>

<?php if ($retur): ?>
<div class="pf-sec">
  <h4><i class="fa-solid fa-rotate-left"></i> Pengembalian</h4>
  <div class="pf-box">
    <?php foreach ($retur as $r): ?>
      <div class="pf-row"><span><b>Order #<?= (int) $r['order_id'] ?></b><br><small><?= h($r['reason']) ?> &middot; <?= h($tgl($r['created_at'])) ?></small></span><span class="chip chip-amber" style="height:22px;font-size:11px"><?= h(function_exists('retur_status_label') ? retur_status_label($r['status'])[0] : $r['status']) ?></span></div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>
