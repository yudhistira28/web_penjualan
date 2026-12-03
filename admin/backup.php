<?php
require_once __DIR__ . '/../includes/session.php';
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../auth/login.php?area=admin");
    exit();
}
require_once '../config/koneksi.php';
require_once '../includes/helpers.php';

if (empty($_SESSION['csrf_backup'])) {
    $_SESSION['csrf_backup'] = bin2hex(random_bytes(16));
}

/* ===== UNDUH BACKUP .SQL (hanya via POST + token) ===== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && hash_equals($_SESSION['csrf_backup'], $_POST['token'] ?? '')) {
    $tabel = [];
    $rs = mysqli_query($koneksi, "SHOW TABLES");
    while ($r = mysqli_fetch_row($rs)) { $tabel[] = $r[0]; }

    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="backup_sport_berkah_' . date('Ymd_His') . '.sql"');

    echo "-- Backup Sport Berkah\n-- Dibuat: " . date('Y-m-d H:i:s') . "\n\nSET FOREIGN_KEY_CHECKS=0;\nSET NAMES utf8mb4;\n\n";
    foreach ($tabel as $t) {
        $c = mysqli_fetch_row(mysqli_query($koneksi, "SHOW CREATE TABLE `$t`"));
        echo "DROP TABLE IF EXISTS `$t`;\n" . $c[1] . ";\n\n";
        $data = mysqli_query($koneksi, "SELECT * FROM `$t`");
        while ($row = mysqli_fetch_assoc($data)) {
            $vals = [];
            foreach ($row as $v) {
                $vals[] = $v === null ? 'NULL' : "'" . mysqli_real_escape_string($koneksi, $v) . "'";
            }
            echo "INSERT INTO `$t` VALUES (" . implode(',', $vals) . ");\n";
        }
        echo "\n";
    }
    echo "SET FOREIGN_KEY_CHECKS=1;\n";
    exit();
}

$page_title = 'Backup';
include 'components/layout_top.php';

$info = [];
$rs = mysqli_query($koneksi, "SHOW TABLES");
while ($r = mysqli_fetch_row($rs)) {
    $n = (int) mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) AS n FROM `{$r[0]}`"))['n'];
    $info[] = [$r[0], $n];
}
$uploadDir = dirname(__DIR__) . '/uploads';
$jmlFoto = is_dir($uploadDir) ? count(glob($uploadDir . '/*.*')) : 0;
?>
<div class="ad-head">
  <div><h1>Backup data</h1><p>Unduh salinan seluruh database sebagai file .sql untuk cadangan atau pindah server.</p></div>
</div>

<div class="grid-2b">
  <div class="panel">
    <div class="panel-h"><div><h2>Isi database</h2><p><?= count($info) ?> tabel</p></div></div>
    <div class="panel-b flush tbl-wrap">
      <table class="tbl">
        <thead><tr><th>Tabel</th><th class="t-right">Jumlah baris</th></tr></thead>
        <tbody>
        <?php foreach ($info as $i): ?><tr><td><code><?= h($i[0]) ?></code></td><td class="t-right"><b><?= number_format($i[1]) ?></b></td></tr><?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="panel" style="align-self:start">
    <div class="panel-h"><div><h2>Unduh backup</h2></div></div>
    <div class="panel-b">
      <form method="POST">
        <input type="hidden" name="token" value="<?= h($_SESSION['csrf_backup']) ?>">
        <button type="submit" class="btn btn-primary btn-lg btn-block"><i class="fa-solid fa-download"></i> Unduh backup (.sql)</button>
      </form>
      <div class="alert alert-info" style="margin:18px 0 0">
        <i class="fa-solid fa-circle-info"></i>
        <div>Backup hanya berisi <b>database</b>. Foto produk (<?= $jmlFoto ?> file di folder <code>uploads/</code>) perlu disalin manual. Simpan file backup di tempat aman karena memuat data pelanggan.</div>
      </div>
    </div>
  </div>
</div>
<?php include 'components/layout_bottom.php'; ?>
