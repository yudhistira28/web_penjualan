<?php
/**
 * admin/customer_list.php
 * Fragmen daftar customer untuk panel kiri chat (di-polling oleh support_center.php).
 */
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    exit();
}

$admin_id    = (int) $_SESSION['user_id'];
$active_user = (int) ($_GET['active'] ?? 0);

$users = mysqli_query($koneksi, "
    SELECT u.*,
      (SELECT COUNT(*) FROM chats c WHERE c.sender_id = u.id AND c.receiver_id = '$admin_id' AND c.is_read = 0) AS unread
    FROM users u
    WHERE u.role != 'admin'
    ORDER BY unread DESC, u.id DESC
");

if (mysqli_num_rows($users) === 0) {
    echo '<p class="chat-empty" style="padding:30px">Belum ada customer.</p>';
    exit();
}

while ($u = mysqli_fetch_assoc($users)):
    $nm = $u['nama_lengkap'] ?: ($u['name'] ?: $u['username']);
?>
<a href="support_center.php?user=<?= (int) $u['id'] ?>" class="<?= $active_user === (int) $u['id'] ? 'on' : '' ?>">
  <span class="avatar"><?= htmlspecialchars(strtoupper(substr($nm, 0, 1))) ?></span>
  <div style="min-width:0;flex:1">
    <b class="ellipsis"><?= htmlspecialchars($nm) ?></b>
    <small class="ellipsis" style="display:block">@<?= htmlspecialchars($u['username']) ?></small>
  </div>
  <?php if ($u['unread'] > 0): ?><span class="ad-badge"><?= (int) $u['unread'] ?></span><?php endif; ?>
</a>
<?php endwhile; ?>
