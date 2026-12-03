<?php
require_once __DIR__ . '/../includes/session.php';
require_once '../config/koneksi.php';
require_once '../includes/helpers.php';
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$user_id  = (int) $_SESSION['user_id'];
// id admin diambil dari database (admin pertama), bukan angka tetap
$admin_id = (int) (mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT id FROM users WHERE role='admin' ORDER BY id ASC LIMIT 1"))['id'] ?? 1);

/* ---------- KIRIM PESAN ---------- */
if (isset($_POST['send'])) {
    $message = trim($_POST['message'] ?? '');
    if ($message != '') {
        $message = mysqli_real_escape_string($koneksi, $message);
        mysqli_query($koneksi, "
            INSERT INTO chats(sender_id, receiver_id, message, is_read, created_at)
            VALUES('$user_id', '$admin_id', '$message', 0, NOW())
        ");
    }
    if (isset($_POST['ajax'])) {
        echo "OK";
        exit();
    }
    header("Location: help_center.php");
    exit();
}

/* ---------- AMBIL CHAT (dipakai juga untuk polling AJAX) ---------- */
function ambilChat($koneksi, $user_id, $admin_id)
{
    return mysqli_query($koneksi, "
        SELECT * FROM chats
        WHERE (sender_id='$user_id' AND receiver_id='$admin_id')
           OR (sender_id='$admin_id' AND receiver_id='$user_id')
        ORDER BY id ASC
    ");
}

function tampilkanChat($chat, $user_id)
{
    while ($c = mysqli_fetch_assoc($chat)) {
        $isMe = $c['sender_id'] == $user_id;
        ?>
        <div class="bub-row <?= $isMe ? 'me' : 'in' ?>">
            <div class="bub <?= $isMe ? 'me' : 'in' ?>">
                <?= nl2br(htmlspecialchars($c['message'])) ?>
                <time><?= date('H:i', strtotime($c['created_at'])) ?></time>
            </div>
        </div>
        <?php
    }
}

// halaman chat sedang dibuka: pesan dari admin dianggap sudah dibaca
mysqli_query($koneksi, "UPDATE chats SET is_read = 1 WHERE receiver_id='$user_id' AND sender_id='$admin_id' AND is_read = 0");

/* ---------- MODE AJAX: kirim ulang isi chat box saja ---------- */
if (isset($_GET['ajax'])) {
    $chat = ambilChat($koneksi, $user_id, $admin_id);
    if (mysqli_num_rows($chat) == 0) {
        echo '<p class="chat-empty">Belum ada pesan. Mulai chat dengan admin!</p>';
    } else {
        tampilkanChat($chat, $user_id);
    }
    exit();
}

$chat = ambilChat($koneksi, $user_id, $admin_id);

$akun = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT username, foto FROM users WHERE id = $user_id"));
$page_title = 'Pusat Bantuan';
include 'components/head.php';
include 'components/navbar.php';
?>
<style>
/* chat bergaya sama dengan halaman akun lain; tinggi pas layar supaya kotak ketik terlihat */
.mk .chat{height:calc(100vh - 175px);min-height:360px;max-height:680px;margin:0;border:0;border-radius:3px;box-shadow:0 1px 2px rgba(0,0,0,.07)}
.mk .chat-box{min-height:0}
.mk .chat-form .input{min-width:0;border-radius:2px;padding:0 14px}
.mk .chat-form .mk-btn{height:46px;min-width:110px}
</style>
<div class="mk" style="padding-bottom:30px"><div class="container mk-acc">
  <?php $menu = 'chat'; include 'components/account_nav.php'; ?>

  <div class="card chat" style="min-width:0">
    <div class="chat-head">
      <div class="av"><i class="fa-solid fa-headset"></i></div>
      <div><b>Admin Sport Berkah</b><span><i class="fa-solid fa-circle" style="font-size:7px"></i> Siap membantu</span></div>
    </div>
    <div class="chat-box" id="chat-box">
      <?php if (mysqli_num_rows($chat) == 0): ?>
        <p class="chat-empty">Belum ada pesan. Mulai chat dengan admin!</p>
      <?php else: ?>
        <?php tampilkanChat($chat, $user_id); ?>
      <?php endif; ?>
    </div>
    <form class="chat-form" id="chat-form">
      <input class="input" type="text" name="message" id="message" placeholder="Tulis pesan..." required autocomplete="off">
      <button type="submit" id="btn-send" class="mk-btn primary"><i class="fa-solid fa-paper-plane"></i> Kirim</button>
    </form>
  </div>
</div></div>
<?php include 'components/footer.php'; ?>

<script>
const chatBox  = document.getElementById('chat-box');
const chatForm = document.getElementById('chat-form');
const msgInput = document.getElementById('message');
const btnSend  = document.getElementById('btn-send');

function scrollBottom(){ chatBox.scrollTop = chatBox.scrollHeight; }

// auto-scroll hanya jika user sedang di dasar chat
function isNearBottom(){ return chatBox.scrollHeight - chatBox.scrollTop - chatBox.clientHeight < 100; }

function refreshChat(){
    const stay = isNearBottom();
    fetch('help_center.php?ajax=1')
        .then(res => res.text())
        .then(html => { chatBox.innerHTML = html; if (stay) scrollBottom(); })
        .catch(() => console.error('Gagal memuat pesan terbaru'));
}

chatForm.addEventListener('submit', function(e){
    e.preventDefault();
    const message = msgInput.value.trim();
    if (message === '') return;
    btnSend.disabled = true;
    const fd = new FormData();
    fd.append('send', '1'); fd.append('message', message); fd.append('ajax', '1');
    fetch('help_center.php', { method: 'POST', body: fd })
        .then(() => { msgInput.value = ''; refreshChat(); setTimeout(scrollBottom, 150); })
        .catch(() => alert('Gagal mengirim pesan, silakan coba lagi.'))
        .finally(() => { btnSend.disabled = false; msgInput.focus(); });
});

setInterval(refreshChat, 2000);
window.addEventListener('load', scrollBottom);
</script>
</body>
</html>