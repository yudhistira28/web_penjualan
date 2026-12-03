<?php
/**
 * customer/components/footer.php
 * Pembungkus tipis untuk footer toko bersama + tombol chat melayang.
 */
$ROOT = '../';
$CUST = '';
include __DIR__ . '/../../includes/store_footer.php';

$ft_uid = (int) ($_SESSION['user_id'] ?? 0);
if ($ft_uid > 0 && basename($_SERVER['SCRIPT_FILENAME']) !== 'help_center.php'):
    $ft_rs = mysqli_query($koneksi, "SELECT COUNT(*) AS n FROM chats WHERE receiver_id = $ft_uid AND is_read = 0");
    $ft_n  = $ft_rs ? (int) mysqli_fetch_assoc($ft_rs)['n'] : 0;
?>
<a href="help_center.php" class="mk-chat no-print"><i class="fa-solid fa-comment-dots"></i> Chat<?php if ($ft_n > 0): ?><em><?= $ft_n ?></em><?php endif; ?></a>
<?php endif; ?>
