/* Lonceng notifikasi + bunyi, mode gelap, pencarian cepat Ctrl+K */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var esc = function (t) { return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); };
  var st = function (k, v) { try { if (v === undefined) return localStorage.getItem(k); localStorage.setItem(k, v); } catch (e) {} return null; };

  /* ---------- Mode gelap ---------- */
  var themeBtn = $('#adTheme');
  function setTheme(t) {
    document.documentElement.setAttribute('data-theme', t);
    st('sb_admin_theme', t);
    if (themeBtn) themeBtn.innerHTML = '<i class="fa-solid ' + (t === 'dark' ? 'fa-sun' : 'fa-moon') + '"></i>';
  }
  setTheme(document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light');
  if (themeBtn) themeBtn.addEventListener('click', function () {
    setTheme(document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark');
  });

  /* ---------- Bunyi "ting" ---------- */
  var actx = null;
  function ting() {
    if (st('sb_admin_mute') === '1') return;
    try {
      actx = actx || new (window.AudioContext || window.webkitAudioContext)();
      var t = actx.currentTime;
      [880, 1320].forEach(function (f, i) {
        var o = actx.createOscillator(), g = actx.createGain();
        o.type = 'sine'; o.frequency.value = f;
        g.gain.setValueAtTime(0.0001, t + i * 0.12);
        g.gain.exponentialRampToValueAtTime(0.25, t + i * 0.12 + 0.02);
        g.gain.exponentialRampToValueAtTime(0.0001, t + i * 0.12 + 0.5);
        o.connect(g); g.connect(actx.destination); o.start(t + i * 0.12); o.stop(t + i * 0.12 + 0.55);
      });
    } catch (e) {}
  }
  // browser baru hanya mengizinkan bunyi setelah ada klik pertama
  document.addEventListener('click', function () { try { actx = actx || new (window.AudioContext || window.webkitAudioContext)(); if (actx.state === 'suspended') actx.resume(); } catch (e) {} }, { once: true });

  /* ---------- Lonceng ---------- */
  var bell = $('#adBell'), pop = $('#adPop'), toastBox = $('#adToast');
  var lastOrder = null, lastChat = null;
  function toast(ico, judul, sub, href) {
    if (!toastBox) return;
    var a = document.createElement('a'); a.href = href || '#';
    a.innerHTML = '<i class="fa-solid ' + ico + '"></i><div><b>' + esc(judul) + '</b><small>' + esc(sub) + '</small></div>';
    toastBox.appendChild(a); setTimeout(function () { a.remove(); }, 7000);
  }
  function badge(sel, n) {
    document.querySelectorAll(sel).forEach(function (el) { el.textContent = n; el.style.display = n > 0 ? 'grid' : 'none'; });
  }
  /* status notifikasi (dibaca / dihapus) disimpan di browser admin */
  function load(k) { try { var v = JSON.parse(st(k) || '[]'); return Array.isArray(v) ? v : []; } catch (e) { return []; } }
  function save(k, a) { st(k, JSON.stringify(a.slice(-300))); }
  var lastData = null;
  function tampil() {
    var d = lastData; if (!d) return;
    var dibaca = load('sb_notif_read'), dihapus = load('sb_notif_del');
    var items = (d.items || []).filter(function (i) { return dihapus.indexOf(i.key) < 0; });
    var belum = items.filter(function (i) { return dibaca.indexOf(i.key) < 0; });
    var nO = belum.filter(function (i) { return i.tipe === 'o'; }).length;
    var nC = belum.filter(function (i) { return i.tipe === 'c'; }).length;
    var total = belum.length;
    badge('#adBell .dot', total);
    var tab = document.title.replace(/^\(\d+\)\s*/, '');
    document.title = total > 0 ? '(' + total + ') ' + tab : tab;
    // badge merah di menu samping: hilang bila notifikasinya sudah dibaca
    function sisi(href, n) {
      document.querySelectorAll('.ad-item[href="' + href + '"] .ad-badge').forEach(function (e) { e.textContent = n; e.style.display = n > 0 ? '' : 'none'; });
    }
    sisi('kelola_pesanan.php', Math.min(d.pending || 0, nO));
    sisi('support_center.php', Math.min(d.chat || 0, nC));
    var l = $('#adPopL');
    if (l) l.innerHTML = items.map(function (i) {
      var baru = dibaca.indexOf(i.key) < 0;
      return '<div class="ni' + (baru ? ' new' : '') + '"><a href="' + esc(i.href) + '" data-k="' + esc(i.key) + '"><i class="fa-solid ' + esc(i.ico) + '"></i><div><b>' + esc(i.judul) + '</b><small>' + esc(i.sub) + ' &middot; ' + esc(i.waktu) + '</small></div></a>'
        + '<button type="button" class="ni-x" data-k="' + esc(i.key) + '" title="Hapus" aria-label="Hapus notifikasi"><i class="fa-solid fa-xmark"></i></button></div>';
    }).join('') || '<div class="ad-pop-e">Belum ada notifikasi.</div>';
  }
  function tandai(key) { var a = load('sb_notif_read'); if (a.indexOf(key) < 0) { a.push(key); save('sb_notif_read', a); } }
  function hapus(key) { var a = load('sb_notif_del'); if (a.indexOf(key) < 0) { a.push(key); save('sb_notif_del', a); } }
  function poll() {
    fetch('api_notif.php', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) {
        if (!d) return;
        lastData = d;
        var baruO = lastOrder !== null && d.last_order > lastOrder;
        var baruC = lastChat !== null && d.last_chat > lastChat;
        if (baruO || baruC) {
          ting(); if (bell) { bell.classList.remove('ring'); void bell.offsetWidth; bell.classList.add('ring'); }
          if (baruO) toast('fa-cart-shopping', 'Pesanan baru masuk', 'Cek halaman Kelola Pesanan', 'kelola_pesanan.php');
          if (baruC) toast('fa-comment-dots', 'Pesan baru dari pelanggan', 'Buka Chat Customer', 'support_center.php');
        }
        lastOrder = d.last_order; lastChat = d.last_chat;
        tampil();
        var s = $('#adStokInfo'); if (s) s.innerHTML = d.stok > 0 ? '<a href="stok_menipis.php" style="color:var(--cta);font-weight:600">' + d.stok + ' produk stok menipis</a>' : '';
      }).catch(function () {});
  }
  if (bell && pop) {
    bell.addEventListener('click', function (e) { e.stopPropagation(); pop.classList.toggle('open'); });
    pop.addEventListener('click', function (e) {
      var x = e.target.closest ? e.target.closest('.ni-x') : null;
      if (x) { e.preventDefault(); e.stopPropagation(); hapus(x.getAttribute('data-k')); tampil(); return; }
      var a = e.target.closest ? e.target.closest('.ni a') : null;
      if (a) { tandai(a.getAttribute('data-k')); tampil(); }          // diklik -> dibaca, merahnya hilang
    });
    var ra = $('#adReadAll'), ca = $('#adClearAll');
    if (ra) ra.addEventListener('click', function (e) { e.stopPropagation(); if (lastData) (lastData.items || []).forEach(function (i) { tandai(i.key); }); tampil(); });
    if (ca) ca.addEventListener('click', function (e) { e.stopPropagation(); if (lastData) (lastData.items || []).forEach(function (i) { hapus(i.key); }); tampil(); });
    document.addEventListener('click', function (e) { if (!pop.contains(e.target)) pop.classList.remove('open'); });
    var mute = $('#adMute');
    if (mute) { var upd = function () { mute.innerHTML = '<i class="fa-solid ' + (st('sb_admin_mute') === '1' ? 'fa-volume-xmark' : 'fa-volume-high') + '"></i>'; }; upd();
      mute.addEventListener('click', function (e) { e.stopPropagation(); st('sb_admin_mute', st('sb_admin_mute') === '1' ? '0' : '1'); upd(); ting(); }); }
    poll(); setInterval(poll, 15000);
  }

  /* ---------- Ctrl+K ---------- */
  var ck = $('#ck'), ckIn = $('#ckIn'), ckL = $('#ckL');
  var menu = window.SB_MENU || [], items = [], sel = 0, tmr = null;
  function render(list) {
    items = list; sel = 0; var g = '', h = '';
    list.forEach(function (i, n) {
      if (i.grup !== g) { g = i.grup; h += '<div class="ck-g">' + esc(g) + '</div>'; }
      h += '<a href="' + esc(i.href) + '" data-n="' + n + '" class="' + (n === 0 ? 'sel' : '') + '"><i class="fa-solid ' + esc(i.ico) + '"></i><span>' + esc(i.judul) + '</span><small>' + esc(i.sub || '') + '</small></a>';
    });
    ckL.innerHTML = h || '<div class="ad-pop-e">Tidak ada hasil.</div>';
  }
  function menuMatch(q) {
    q = q.toLowerCase();
    return menu.filter(function (m) { return !q || m.judul.toLowerCase().indexOf(q) > -1; }).slice(0, 8)
      .map(function (m) { return { grup: 'Menu', ico: m.ico, judul: m.judul, sub: 'Buka halaman', href: m.href }; });
  }
  function cari() {
    var q = ckIn.value.trim(), m = menuMatch(q);
    if (q.length < 2) { render(m); return; }
    fetch('api_search.php?q=' + encodeURIComponent(q), { credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : []; })
      .then(function (d) { if (ckIn.value.trim() === q) render(d.concat(m)); })
      .catch(function () { render(m); });
  }
  function bukaCk() { if (!ck) return; ck.classList.add('open'); ckIn.value = ''; render(menuMatch('')); setTimeout(function () { ckIn.focus(); }, 30); }
  function tutupCk() { if (ck) ck.classList.remove('open'); }
  if (ck) {
    ck.addEventListener('click', function (e) { if (e.target === ck) tutupCk(); });
    ckIn.addEventListener('input', function () { clearTimeout(tmr); tmr = setTimeout(cari, 180); });
    ckIn.addEventListener('keydown', function (e) {
      var as = ckL.querySelectorAll('a'); if (!as.length) return;
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault(); as[sel].classList.remove('sel');
        sel = (sel + (e.key === 'ArrowDown' ? 1 : -1) + as.length) % as.length;
        as[sel].classList.add('sel'); as[sel].scrollIntoView({ block: 'nearest' });
      } else if (e.key === 'Enter') { e.preventDefault(); location.href = as[sel].getAttribute('href'); }
    });
  }
  document.addEventListener('keydown', function (e) {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); bukaCk(); }
    else if (e.key === 'Escape') tutupCk();
  });
  var kb = $('#adKbd'); if (kb) kb.addEventListener('click', bukaCk);
})();
