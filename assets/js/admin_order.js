/* assets/js/admin_order.js — aksi pesanan admin (dipakai kelola_pesanan.php & orders.php) */
function ordKirim(url, data) {
  var b = new URLSearchParams(data);
  return fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: b.toString() })
    .then(function (r) { return r.text(); })
    .then(function (t) {
      t = (t || '').trim();
      if (t === 'SUCCESS') { document.dispatchEvent(new Event('pesanan:berubah')); return true; }
      Swal.fire({ icon: 'error', title: 'Gagal', text: t.replace(/^ERROR:\s*/, '') || 'Terjadi kesalahan.' });
      return false;
    })
    .catch(function () { Swal.fire({ icon: 'error', title: 'Gagal', text: 'Koneksi bermasalah.' }); return false; });
}
function ordBayarOk(id) {
  Swal.fire({ title: 'Konfirmasi pembayaran?', text: 'Tandai pesanan #' + id + ' sebagai lunas.', icon: 'question', showCancelButton: true, confirmButtonColor: '#2d6a4f', confirmButtonText: 'Ya, lunas', cancelButtonText: 'Batal' })
    .then(function (r) { if (r.isConfirmed) ordKirim('update_status.php', { id: id, aksi: 'bayar_ok' }); });
}
function ordBayarTolak(id) {
  Swal.fire({ title: 'Tolak bukti pembayaran?', input: 'text', inputLabel: 'Alasan (dikirim ke pembeli)', inputPlaceholder: 'mis. nominal tidak sesuai / gambar buram', showCancelButton: true, confirmButtonColor: '#e8281a', confirmButtonText: 'Tolak', cancelButtonText: 'Batal' })
    .then(function (r) { if (r.isConfirmed) ordKirim('update_status.php', { id: id, aksi: 'bayar_tolak', alasan: r.value || '' }); });
}
function ordBatal(id) {
  Swal.fire({ title: 'Batalkan pesanan #' + id + '?', input: 'text', inputLabel: 'Alasan pembatalan', inputPlaceholder: 'mis. stok habis / pembeli meminta batal', showCancelButton: true, confirmButtonColor: '#e8281a', confirmButtonText: 'Batalkan pesanan', cancelButtonText: 'Kembali', icon: 'warning',
    text: 'Stok barang dan kuota voucher akan dikembalikan.' })
    .then(function (r) { if (r.isConfirmed) ordKirim('update_status.php', { id: id, aksi: 'batal', alasan: r.value || '' }); });
}
function ordKirimBarang(id) {
  Swal.fire({
    title: 'Kirim pesanan #' + id,
    html: '<input id="sw_kurir" class="swal2-input" placeholder="Kurir (JNE / J&T / SiCepat / Kurir toko)" list="dl_kurir">' +
          '<datalist id="dl_kurir"><option>JNE</option><option>J&T</option><option>SiCepat</option><option>AnterAja</option><option>Pos Indonesia</option><option>Kurir toko</option></datalist>' +
          '<input id="sw_resi" class="swal2-input" placeholder="Nomor resi (opsional)">',
    showCancelButton: true, confirmButtonColor: '#e8281a', confirmButtonText: 'Tandai dikirim', cancelButtonText: 'Batal', focusConfirm: false,
    preConfirm: function () { return { courier: document.getElementById('sw_kurir').value, resi: document.getElementById('sw_resi').value }; }
  }).then(function (r) { if (r.isConfirmed) ordKirim('update_status.php', { id: id, status: 'dikirim', courier: r.value.courier, resi: r.value.resi }); });
}
