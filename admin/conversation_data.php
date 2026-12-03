<?php
/**
 * admin/conversation_data.php
 * Fragmen isi percakapan admin <-> satu customer (di-polling oleh support_center.php).
 */
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    exit();
}

$admin_id = (int) $_SESSION['user_id'];
$user_id  = (int) ($_GET['user_id'] ?? 0);

// pesan dari customer yang sedang dibuka dianggap sudah dibaca
mysqli_query($koneksi, "UPDATE chats SET is_read=1 WHERE sender_id='$user_id' AND receiver_id='$admin_id'");

$chats = mysqli_query($koneksi, "
    SELECT * FROM chats
    WHERE (sender_id='$admin_id' AND receiver_id='$user_id')
       OR (sender_id='$user_id' AND receiver_id='$admin_id')
    ORDER BY id ASC
");

if (mysqli_num_rows($chats) === 0) {
    echo '<p class="chat-empty">Belum ada percakapan. Mulai kirim pesan.</p>';
    exit();
}

while ($c = mysqli_fetch_assoc($chats)):
    $isAdmin = $c['sender_id'] == $admin_id;
?>
<div class="bub-row <?= $isAdmin ? 'me' : 'in' ?>">
  <div class="bub <?= $isAdmin ? 'me' : 'in' ?>">
    <?= nl2br(htmlspecialchars($c['message'])) ?>
    <time><?= date('H:i', strtotime($c['created_at'])) ?></time>
  </div>
</div>
<?php endwhile; ?>
