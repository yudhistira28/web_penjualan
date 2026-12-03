<?php
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    exit();
}

$sender_id   = (int) $_SESSION['user_id'];
$receiver_id = (int) ($_POST['receiver_id'] ?? 0);
$message     = trim($_POST['message'] ?? '');

if ($receiver_id == 0 || $message == '') {
    exit();
}

$message = mysqli_real_escape_string($koneksi, $message);

mysqli_query($koneksi, "
    INSERT INTO chats (sender_id, receiver_id, message, is_read, created_at)
    VALUES ('$sender_id', '$receiver_id', '$message', '0', NOW())
");

echo "success";
