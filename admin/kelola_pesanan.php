<?php
$page_title = 'Kelola Pesanan';
include 'components/layout_top.php';

/* ---------- helper DB ---------- */
if (!function_exists('q_all')) {
    function q_all($koneksi, $sql) {
        $r = mysqli_query($koneksi, $sql);
        return $r ? mysqli_fetch_all($r, MYSQLI_ASSOC) : [];
    }
}
if (!function_exists('q_cols')) {
    function q_cols($koneksi, $tabel) {
        $out = [];
        foreach (q_all($koneksi, "SHOW COLUMNS FROM `$tabel`") as $c) { $out[] = $c['Field']; }
        return $out;
    }
}
/* ambil nama kolom pertama yang ada dari daftar kandidat (tanpa menebak skema) */
function pick_col($cols, $cands) {
    foreach ($cands as $c) { if (in_array($c, $cols, true)) return $c; }
    return null;
}

$oCols = q_cols($koneksi, 'orders');
$uCols = q_cols($koneksi, 'users');
$colTotal = pick_col($oCols, ['total_bayar', 'total_harga', 'grand_total', 'total', 'total_amount']);
$colTgl   = pick_col($oCols, ['created_at', 'tanggal', 'tgl_order', 'tanggal_order', 'order_date']);
$colHp    = pick_col($uCols, ['no_hp', 'telepon', 'no_telp', 'phone', 'hp']);

/* ---------- data customer ---------- */
$users = q_all($koneksi, "
    SELECT users.*, COUNT(orders.id) AS total_pending
    FROM users
    LEFT JOIN orders ON orders.user_id = users.id AND orders.status='pending'
    WHERE users.role!='admin'
    GROUP BY users.id
    ORDER BY total_pending DESC, users.id DESC
");

/* ---------- ringkasan pesanan per customer per status ---------- */
$selTotal = $colTotal ? ", COALESCE(SUM(`$colTotal`),0) AS nilai" : ", 0 AS nilai";
$selTgl   = $colTgl   ? ", MAX(`$colTgl`) AS terakhir"          : ", NULL AS terakhir";
$rows = q_all($koneksi, "SELECT user_id, status, COUNT(*) AS jml, GROUP_CONCAT(id) AS ids $selTotal $selTgl FROM orders GROUP BY user_id, status");

$stat = [];   // [user_id] => ['total'=>, 'nilai'=>, 'terakhir'=>, 'status'=>[status=>jml]]
$all  = ['customer' => count($users), 'order' => 0, 'pending' => 0, 'nilai' => 0];
$idsPending = []; $idsKirim = [];   // id order untuk cetak label massal
$reAktif = '/^pending$|proses|process|dikemas|packing|kirim|ship|antar|bayar|paid|lunas/i'; // belum selesai / belum batal
$batal = '/batal|cancel|tolak|gagal|expired/i';   // tidak dihitung ke total belanja
foreach ($rows as $r) {
    $uid = (int) $r['user_id'];
    if (!isset($stat[$uid])) $stat[$uid] = ['total' => 0, 'nilai' => 0, 'terakhir' => null, 'status' => [], 'aktif' => []];
    $stat[$uid]['total'] += (int) $r['jml'];
    $stat[$uid]['status'][$r['status']] = (int) $r['jml'];
    $idList = array_filter(array_map('intval', explode(',', (string) ($r['ids'] ?? ''))));
    if (preg_match($reAktif, (string) $r['status'])) $stat[$uid]['aktif'] = array_merge($stat[$uid]['aktif'], $idList);
    if (strtolower((string) $r['status']) === 'pending') $idsPending = array_merge($idsPending, $idList);
    elseif (preg_match('/proses|process|dikemas|packing|bayar|paid|lunas/i', (string) $r['status'])) $idsKirim = array_merge($idsKirim, $idList);
    if (!preg_match($batal, (string) $r['status'])) $stat[$uid]['nilai'] += (float) $r['nilai'];
    if ($r['terakhir'] && (!$stat[$uid]['terakhir'] || $r['terakhir'] > $stat[$uid]['terakhir'])) $stat[$uid]['terakhir'] = $r['terakhir'];
}
foreach ($users as $u) {
    $s = $stat[(int) $u['id']] ?? null;
    if (!$s) continue;
    $all['order']   += $s['total'];
    $all['nilai']   += $s['nilai'];
    $all['pending'] += $s['status']['pending'] ?? 0;
}

/* label & warna status; status tak dikenal tetap tampil (abu-abu) */
function status_info($st) {
    $k = strtolower((string) $st);
    if ($k === 'pending')                              return ['Pending', 'st-pending'];
    if (preg_match('/proses|process|dikemas|packing/', $k)) return ['Dikemas', 'st-proses'];
    if (preg_match('/kirim|ship|antar/', $k))          return ['Dikirim', 'st-kirim'];
    if (preg_match('/selesai|complete|done|sukses/', $k)) return ['Selesai', 'st-selesai'];
    if (preg_match('/batal|cancel|tolak|gagal|expired/', $k)) return ['Dibatalkan', 'st-batal'];
    if (preg_match('/bayar|paid|lunas/', $k))          return ['Dibayar', 'st-bayar'];
    return [ucfirst((string) $st), 'st-lain'];
}
function rp($n) { return 'Rp ' . number_format((float) $n, 0, ',', '.'); }
function tgl_id($d) {
    if (!$d) return '-';
    $t = strtotime($d);
    if (!$t) return '-';
    $bln = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return date('j', $t) . ' ' . $bln[(int) date('n', $t)] . ' ' . date('Y', $t);
}
?>
<style>
.ks{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:14px;margin:0 0 22px}
.ks .k{background:#fff;border-radius:18px;padding:16px 18px;display:flex;align-items:center;gap:14px;box-shadow:0 6px 20px rgba(60,30,10,.05)}
.ks .k i{width:44px;height:44px;border-radius:14px;display:grid;place-items:center;font-size:17px;color:#e2231a;background:#fff0ec;flex:none}
.ks .k small{display:block;font-size:12px;color:#8a817b}
.ks .k b{display:block;font-size:20px;line-height:1.2;color:#17120f}
.tools{display:flex;gap:12px;flex-wrap:wrap;align-items:center;margin:0 0 18px}
.tools .search{position:relative;flex:1;min-width:220px;max-width:360px}
.tools .search i{position:absolute;left:16px;top:50%;transform:translateY(-50%);color:#a39a93;font-size:14px}
.tools .search input{width:100%;padding:12px 16px 12px 42px;border:1.5px solid #ece4de;border-radius:999px;background:#fff;font:500 14px 'Poppins',sans-serif;outline:none}
.tools .search input:focus{border-color:#e2231a;box-shadow:0 0 0 4px rgba(226,35,26,.1)}
.tools .tg{display:inline-flex;align-items:center;gap:8px;padding:11px 18px;border-radius:999px;background:#fff;border:1.5px solid #ece4de;font:600 13px 'Poppins',sans-serif;cursor:pointer;color:#5f5650}
.tools .tg.on{background:#e2231a;border-color:#e2231a;color:#fff}
.tools a.tg{text-decoration:none}.tools a.tg.print{border-color:#17120f;color:#17120f}.tools a.tg.print:hover{background:#17120f;color:#fff}
.ucard .bot .acts2{display:flex;gap:8px;align-items:center}
.ucard .lbl-btn{display:inline-grid;place-items:center;width:34px;height:34px;border-radius:50%;border:1.5px solid #17120f;color:#17120f;text-decoration:none;font-size:14px;transition:.2s}
.ucard .lbl-btn:hover{background:#17120f;color:#fff}
.mtool{display:flex;gap:10px;align-items:center;justify-content:space-between;flex-wrap:wrap;margin:0 0 14px;padding:12px 16px;border-radius:14px;background:#fff7f2;border:1px solid #f3e3d9;font-size:13px}
.mtool a,.lblx{display:inline-flex;align-items:center;gap:7px;padding:8px 14px;border-radius:999px;background:#17120f;color:#fff!important;text-decoration:none;font:600 12.5px 'Poppins',sans-serif}
.lblx{margin-left:8px;background:#fff;color:#17120f!important;border:1px solid #e6d8cf}
.ucards{grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:18px;align-items:stretch}
.ucard{display:flex;flex-direction:column;padding:20px 20px 18px}
.ucard .top{padding-right:34px}
.ucard .top .avatar{flex:none}
.ucard .meta{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin:16px 0 14px;padding:12px;border-radius:14px;background:#faf6f2;border:0}
.ucard .meta>div{min-width:0}
.ucard .meta small{display:block;font-size:11px;color:#8a817b;margin-bottom:2px;white-space:nowrap}
.ucard .meta b{display:block;font-size:13px;color:#17120f;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.ucard .chips,.ucard .kosong{min-height:30px;align-content:flex-start;margin-bottom:14px}
.ucard .bot{margin-top:auto;padding-top:14px;border-top:1px dashed #eadfd8;align-items:center}
.ucard .bot b{font-size:22px;line-height:1}
.ucard .chips{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 14px}
.ucard .chips em{font-style:normal;display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:999px;font-size:11.5px;font-weight:600}
.ucard .chips em b{font-weight:700}
.st-pending{background:#fff1dc;color:#b86a00}.st-proses{background:#e6f0ff;color:#1d5bbf}.st-kirim{background:#efe6ff;color:#6a35c2}
.st-selesai{background:#e5f7ec;color:#1b7a3a}.st-batal{background:#ffe9e7;color:#b3170f}.st-bayar{background:#e3f6f6;color:#0f7a7a}.st-lain{background:#eee9e5;color:#5f5650}
.ucard .kosong{font-size:12.5px;color:#a39a93;margin:0 0 14px}
.ucard .hp{font-size:12px;color:#8a817b;margin-top:2px}
.ucard.hide{display:none}
#modalInv{z-index:1100}
.modal-box{max-height:92vh;max-height:92dvh}
@media (max-width:1024px){.modal-box.wide{max-width:94vw}}
@media (max-width:640px){
  /* jendela melayang jadi "bottom sheet" di HP */
  .modal{padding:0;align-items:flex-end}
  .modal-box,.modal-box.wide{max-width:100%!important;max-height:94vh;max-height:94dvh;border-radius:22px 22px 0 0}
  .modal-head{padding:18px 16px 6px}
  .modal-head h2{font-size:20px}
  .modal-body{padding:10px 14px 22px}
  .ks{grid-template-columns:1fr 1fr;gap:10px}
  .ks .k{padding:12px;gap:10px;border-radius:14px}
  .ks .k i{width:36px;height:36px;font-size:14px}
  .ks .k b{font-size:16px}
  .ks .k small{font-size:11px}
  .tools .search{max-width:none;min-width:100%}
  .tools .tg{flex:1 1 auto;justify-content:center}
  .mtool{padding:10px 12px}
  .ad-head h1{font-size:24px}
}
@media print{
  body.printing-inv .ad-side,body.printing-inv .ad-top,body.printing-inv #modal{display:none!important}
  body.printing-inv .ad-main{margin:0!important}
  body.printing-inv .ad-content{padding:0!important}
  body.printing-inv .ad-content>*:not(#modalInv){display:none!important}
  body.printing-inv #modalInv{position:static!important;display:block!important;padding:0!important;background:#fff!important;backdrop-filter:none!important}
  body.printing-inv #modalInv .modal-box{max-height:none!important;overflow:visible!important;box-shadow:none!important;max-width:100%!important;border-radius:0!important}
  body.printing-inv #modalInv .modal-head,body.printing-inv #modalInv .no-print{display:none!important}
  body.printing-inv #modalInv .modal-body{padding:0!important}
}
</style>

<div class="ad-head">
  <div><h1>Kelola pesanan</h1><p>Monitor dan update status pesanan customer.</p></div>
  <div class="acts"><span class="chip chip-orange" style="height:36px;font-size:14px;padding:0 16px"><i class="fa-solid fa-users"></i> <?= count($users) ?> customer</span></div>
</div>

<div class="ks">
  <div class="k"><i class="fa-solid fa-users"></i><div><small>Total customer</small><b><?= (int) $all['customer'] ?></b></div></div>
  <div class="k"><i class="fa-solid fa-box"></i><div><small>Total pesanan</small><b><?= (int) $all['order'] ?></b></div></div>
  <div class="k"><i class="fa-solid fa-hourglass-half"></i><div><small>Perlu diproses (pending)</small><b><?= (int) $all['pending'] ?></b></div></div>
  <?php if ($colTotal): ?><div class="k"><i class="fa-solid fa-wallet"></i><div><small>Total nilai pesanan</small><b><?= h(rp($all['nilai'])) ?></b></div></div><?php endif; ?>
</div>

<?php if ($users): ?>
<div class="tools">
  <label class="search"><i class="fa-solid fa-magnifying-glass"></i><input type="search" id="cari" placeholder="Cari nama atau username..."></label>
  <button type="button" class="tg" id="tgPending"><i class="fa-solid fa-hourglass-half"></i> Hanya yang pending</button>
  <?php if ($idsPending): ?><a class="tg print" target="_blank" href="cetak_label.php?id=<?= h(implode(',', array_slice($idsPending, 0, 100))) ?>"><i class="fa-solid fa-barcode"></i> Cetak label pending (<?= min(100, count($idsPending)) ?>)</a><?php endif; ?>
  <?php if ($idsKirim): ?><a class="tg print" target="_blank" href="cetak_label.php?id=<?= h(implode(',', array_slice($idsKirim, 0, 100))) ?>"><i class="fa-solid fa-truck-fast"></i> Cetak label siap kirim (<?= min(100, count($idsKirim)) ?>)</a><?php endif; ?>
</div>
<?php endif; ?>

<div class="ucards">
<?php foreach ($users as $u):
    $nm = $u['nama_lengkap'] ?: ($u['name'] ?: $u['username']);
    $s  = $stat[(int) $u['id']] ?? ['total' => 0, 'nilai' => 0, 'terakhir' => null, 'status' => [], 'aktif' => []];
?>
  <div class="ucard" data-cari="<?= h(strtolower($nm . ' ' . $u['username'])) ?>" data-pending="<?= (int) $u['total_pending'] ?>">
    <?php if ($u['total_pending'] > 0): ?><span class="pend"><?= (int) $u['total_pending'] ?></span><?php endif; ?>
    <div class="top">
      <span class="avatar"><?= h(strtoupper(substr($nm, 0, 1))) ?></span>
      <div style="min-width:0"><h3 class="ellipsis"><?= h($nm) ?></h3><div class="un">@<?= h($u['username']) ?></div>
        <?php if ($colHp && !empty($u[$colHp])): ?><div class="hp"><i class="fa-solid fa-phone"></i> <?= h($u[$colHp]) ?></div><?php endif; ?></div>
    </div>

    <div class="meta">
      <div><small>Pesanan</small><b><?= (int) $s['total'] ?></b></div>
      <div><small>Terakhir</small><b><?= h(tgl_id($s['terakhir'])) ?></b></div>
      <?php if ($colTotal): ?><div><small>Total belanja</small><b><?= h(rp($s['nilai'])) ?></b></div><?php endif; ?>
    </div>

    <?php if ($s['status']): ?>
    <div class="chips">
      <?php foreach ($s['status'] as $st => $jml): list($lb, $cls) = status_info($st); ?>
        <em class="<?= $cls ?>"><?= h($lb) ?> <b><?= (int) $jml ?></b></em>
      <?php endforeach; ?>
    </div>
    <?php else: ?><p class="kosong">Belum pernah memesan.</p><?php endif; ?>

    <div class="bot">
      <div><span>Pending order</span><b><?= (int) $u['total_pending'] ?></b></div>
      <div class="acts2">
        <?php if ($s['aktif']): ?><a class="lbl-btn" target="_blank" title="Cetak label pesanan aktif (<?= count($s['aktif']) ?>)" href="cetak_label.php?id=<?= h(implode(',', array_slice($s['aktif'], 0, 100))) ?>"><i class="fa-solid fa-barcode"></i></a><?php endif; ?>
        <button type="button" class="btn btn-primary btn-sm" onclick="openUser(<?= (int) $u['id'] ?>)">Lihat pesanan</button>
      </div>
    </div>
  </div>
<?php endforeach; ?>
</div>
<?php if (!$users): ?><div class="panel"><div class="empty"><div class="empty-ico"><i class="fa-solid fa-users"></i></div><h2>Belum ada customer</h2><p>Customer akan tampil di sini setelah mendaftar.</p></div></div><?php endif; ?>

<div class="modal" id="modal">
  <div class="modal-box wide">
    <div class="modal-head"><div><h2>Detail pesanan</h2><p>Ubah status pesanan langsung dari sini</p></div><button type="button" class="modal-x" onclick="closeModal()" aria-label="Tutup">&times;</button></div>
    <div class="modal-body" id="data"></div>
  </div>
</div>

<!-- Invoice melayang (di atas jendela detail pesanan) -->
<div class="modal" id="modalInv">
  <div class="modal-box" id="invBox" style="max-width:860px"></div>
</div>

<script>
var modal = document.getElementById('modal');
var currentUser = 0;
var berubah = false;   // true bila status pesanan diubah, kartu di belakang perlu disegarkan
function openUser(id){
  currentUser = id;
  modal.classList.add('open');
  var box = document.getElementById('data');
  box.innerHTML = '<div class="empty" style="padding:30px">Memuat...</div>';
  fetch('detail_order.php?id=' + id).then(function(r){ return r.text(); })
    .then(function(t){ box.innerHTML = t; tambahLabel(box); })
    .catch(function(){ box.innerHTML = '<div class="empty" style="color:var(--red)">Gagal memuat data</div>'; });
}
/* Tambah tombol "Cetak label" ke tiap pesanan di jendela detail (tanpa mengubah detail_order.php) */
function idOrderDi(node){   // baca "Order #N" per potongan teks, supaya tidak menempel dengan teks lain
  var out = [], w = document.createTreeWalker(node, NodeFilter.SHOW_TEXT), t, m;
  while ((t = w.nextNode())) { m = t.nodeValue.match(/Order\s*#\s*(\d+)/); if (m) out.push(m[1]); }
  return out;
}
function tambahLabel(box){
  var ids = idOrderDi(box).filter(function(v, i, a){ return a.indexOf(v) === i; });
  if (!ids.length) return;
  // tombol per pesanan: di sebelah tombol/tautan "Invoice"
  var kandidat = box.querySelectorAll('a,button');
  Array.prototype.forEach.call(kandidat, function(el){
    if (!/invoice/i.test(el.textContent + ' ' + (el.getAttribute('href') || ''))) return;
    var id = ((el.getAttribute('href') || '').match(/[?&]id=(\d+)/) || [])[1];
    if (!id) { // cari "Order #N" pada kartu terdekat
      var p = el.parentElement;
      while (p && p !== box && !idOrderDi(p).length) p = p.parentElement;
      id = p ? idOrderDi(p)[0] : null;
    }
    if (!id || el.dataset.lbl) return;
    el.dataset.lbl = 1;
    var a = document.createElement('a');
    a.href = 'cetak_label.php?id=' + id; a.target = '_blank'; a.className = el.className;
    a.innerHTML = '<i class="fa-solid fa-barcode"></i> Cetak label';
    el.insertAdjacentElement('afterend', a);
  });
  // tombol massal di atas
  var bar = document.createElement('div'); bar.className = 'mtool';
  bar.innerHTML = '<span><b>' + ids.length + '</b> pesanan</span><a target="_blank" href="cetak_label.php?id=' + ids.join(',') + '"><i class="fa-solid fa-barcode"></i> Cetak semua label</a>';
  box.insertBefore(bar, box.firstChild);
}
/* ---- Invoice melayang: tautan "Invoice" di jendela detail dibuka sebagai jendela, bukan pindah halaman ---- */
var modalInv = document.getElementById('modalInv');
function bukaInvoice(id){
  var box = document.getElementById('invBox');
  modalInv.classList.add('open');
  box.innerHTML = '<div class="empty" style="padding:40px">Memuat invoice...</div>';
  fetch('invoice.php?id=' + id + '&modal=1').then(function(r){ return r.text(); })
    .then(function(t){ box.innerHTML = t; })
    .catch(function(){ box.innerHTML = '<div class="empty" style="color:var(--red);padding:40px">Gagal memuat invoice</div>'; });
}
function closeInv(){ modalInv.classList.remove('open'); }
function cetakInvoice(){
  document.body.classList.add('printing-inv');
  window.print();
  document.body.classList.remove('printing-inv');
}
window.addEventListener('afterprint', function(){ document.body.classList.remove('printing-inv'); });
modalInv.addEventListener('click', function(e){ if (e.target === modalInv) closeInv(); });
document.addEventListener('keydown', function(e){ if (e.key === 'Escape') { if (modalInv.classList.contains('open')) closeInv(); else closeModal(); } });
document.getElementById('data').addEventListener('click', function(e){
  var a = e.target.closest ? e.target.closest('a[href*="invoice.php"]') : null;
  if (!a) return;
  var m = (a.getAttribute('href') || '').match(/[?&]id=(\d+)/);
  if (!m) return;
  e.preventDefault();
  bukaInvoice(m[1]);
});

function closeModal(){ modal.classList.remove('open'); if (berubah) { location.reload(); } }
function updateStatus(orderId, status){ ordKirim('update_status.php', {id: orderId, status: status}); }
<?php
/* dari notifikasi: ?buka=ID_PESANAN -> langsung buka jendela pesanan milik customer tsb */
$bukaId = (int) ($_GET['buka'] ?? 0);
$bukaUser = 0;
if ($bukaId > 0) {
    $rb = mysqli_query($koneksi, "SELECT user_id FROM orders WHERE id = $bukaId LIMIT 1");
    $bukaUser = $rb ? (int) (mysqli_fetch_assoc($rb)['user_id'] ?? 0) : 0;
}
if ($bukaUser > 0): ?>
openUser(<?= $bukaUser ?>);
<?php endif; ?>
document.addEventListener('pesanan:berubah', function(){ berubah = true; openUser(currentUser); });
modal.addEventListener('click', function(e){ if (e.target === modal) closeModal(); });

/* cari + filter pending */
var cari = document.getElementById('cari'), tg = document.getElementById('tgPending');
function saring(){
  var q = cari ? cari.value.trim().toLowerCase() : '', hanyaPending = tg && tg.classList.contains('on');
  document.querySelectorAll('.ucard').forEach(function(c){
    var cocok = c.dataset.cari.indexOf(q) !== -1 && (!hanyaPending || +c.dataset.pending > 0);
    c.classList.toggle('hide', !cocok);
  });
}
if (cari) cari.addEventListener('input', saring);
if (tg) tg.addEventListener('click', function(){ tg.classList.toggle('on'); saring(); });
</script>
<?php include 'components/layout_bottom.php'; ?>