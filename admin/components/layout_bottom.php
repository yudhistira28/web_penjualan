    </main>
  </div>
</div>
<div class="ad-toast" id="adToast"></div>
<div class="ck" id="ck"><div class="ck-box"><input id="ckIn" type="text" placeholder="Cari pesanan, produk, pelanggan, atau menu..." autocomplete="off"><div class="ck-l" id="ckL"></div><div class="ck-f">&uarr;&darr; pilih &middot; Enter buka &middot; Esc tutup</div></div></div>
<script>window.SB_MENU = <?= json_encode(array_values($sb_menu_js ?? []), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="<?= h(asset_v('../', 'assets/js/admin_order.js')) ?>"></script>
<script src="<?= h(asset_v('../', 'assets/js/admin_ext.js')) ?>"></script>
<script>
(function(){
  var side = document.getElementById('adSide');
  var ov = document.getElementById('adOverlay');
  var burger = document.getElementById('adBurger');
  var KEY = 'sb_sidebar_collapsed';
  try { if (localStorage.getItem(KEY) === '1' && window.innerWidth > 1024) document.body.classList.add('sb-collapsed'); } catch(e){}
  burger.addEventListener('click', function(){
    if (window.innerWidth <= 1024) { side.classList.toggle('open'); ov.classList.toggle('open'); }
    else {
      var c = document.body.classList.toggle('sb-collapsed');
      try { localStorage.setItem(KEY, c ? '1' : '0'); } catch(e){}
    }
  });
  ov.addEventListener('click', function(){ side.classList.remove('open'); ov.classList.remove('open'); });
})();
</script>
</body>
</html>
