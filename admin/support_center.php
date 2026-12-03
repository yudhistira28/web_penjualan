<?php
$page_title = 'Chat Customer';
include 'components/layout_top.php';
$user_id = (int) ($_GET['user'] ?? 0);

$lawan = null;
if ($user_id) {
    $lawan = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT * FROM users WHERE id='$user_id' AND role!='admin'"));
}
$lawan_nama = $lawan ? ($lawan['nama_lengkap'] ?: ($lawan['name'] ?: $lawan['username'])) : '';
?>
<div class="ad-head">
  <div><h1>Chat customer</h1><p>Balas pertanyaan pelanggan secara langsung.</p></div>
</div>

<div class="chat-wrap">
  <div class="chat-users" id="user-list"></div>

  <div class="chat-main">
    <div class="chat-top"><?= $lawan ? h($lawan_nama) : 'Pilih customer di sebelah kiri' ?></div>
    <div class="chat-area" id="chat-box">
      <?php if (!$lawan): ?><p class="chat-empty"><i class="fa-regular fa-comments" style="font-size:36px;display:block;margin-bottom:10px"></i>Pilih customer untuk mulai membalas chat.</p><?php endif; ?>
    </div>
    <?php if ($lawan): ?>
    <div class="chat-in">
      <input type="text" id="message" class="input" placeholder="Tulis pesan..." autocomplete="off">
      <button id="send" class="btn btn-primary"><i class="fa-solid fa-paper-plane"></i> Kirim</button>
    </div>
    <?php endif; ?>
  </div>
</div>

<script>
var user_id = <?= (int) $user_id ?>;

function loadUsers(){ $("#user-list").load("customer_list.php?active=" + user_id); }

function loadChat(){
  if (!user_id) return;
  var box = $("#chat-box");
  var dasar = box[0].scrollHeight - box.scrollTop() - box.innerHeight() < 120;
  box.load("conversation_data.php?user_id=" + user_id, function(){
    if (dasar) box.scrollTop(box[0].scrollHeight);
  });
}

setInterval(loadUsers, 3000);
setInterval(loadChat, 1500);
loadUsers();
loadChat();
setTimeout(function(){ var b = $("#chat-box"); if (b.length && b[0]) b.scrollTop(b[0].scrollHeight); }, 400);

$("#send").click(function(){
  var msg = $("#message").val();
  if (msg.trim() == "") return;
  $.post("store_conversation.php", { receiver_id: user_id, message: msg }, function(){
    $("#message").val("");
    loadChat();
    setTimeout(function(){ var b = $("#chat-box"); b.scrollTop(b[0].scrollHeight); }, 200);
  });
});
$("#message").keypress(function(e){ if (e.which == 13) { $("#send").click(); } });
</script>
<?php include 'components/layout_bottom.php'; ?>
