# SportBerkah - Toko Olahraga (PHP + MySQL)

Toko online perlengkapan olahraga: sisi pembeli (`customer/`), panel admin (`admin/`), login (`auth/`).
Terakhir diperbarui: 3 Desember 2026.

## Daftar isi
1. Menjalankan di localhost
2. Struktur proyek
3. Pembaruan terbaru (Desember 2026)
4. Fitur pembeli
5. Fitur admin
6. Pengembalian barang (retur)
7. Desain dan tema
8. Catatan teknis dan keamanan

---

## 1. Menjalankan di localhost (Laragon / XAMPP)
1. Ekstrak proyek ke `C:\laragon\www\sport_olahraga\` (XAMPP: `C:\xampp\htdocs\sport_olahraga\`).
2. Jalankan Apache + MySQL, buka phpMyAdmin (user `root`, password kosong).
3. **Import** `db_sport_olahraga.sql`. File ini membuat database `db_sport_olahraga` sendiri dan
   **menimpa semua tabel** bila sudah ada (data terbaru dari hosting). Ekspor dulu bila ada data lokal penting.
4. Buka `http://localhost/sport_olahraga` (atau `localhost:8081/sport_olahraga`).
   `config/koneksi.php` otomatis memakai database lokal saat alamat `localhost` / `127.0.0.1`,
   dan kredensial hosting InfinityFree selain itu.
5. Setelah menimpa file, tekan **Ctrl+F5** agar CSS/JS lama tidak tersimpan di browser.

Semua tabel memakai `utf8mb4_general_ci` supaya jalan di MySQL maupun MariaDB.
Tabel/kolom tambahan dibuat otomatis saat halaman dibuka (aman diulang), jadi tidak perlu migrasi manual.

## 2. Struktur proyek
```
admin/        panel admin (layout di admin/components/layout_top.php + layout_bottom.php, boot.php)
customer/     halaman pembeli (komponen di customer/components/: head, navbar, footer, order_card, account_nav)
auth/         login, register, Google login, captcha
includes/     helper bersama: order_helper, akun_helper, retur_helper, admin_ext, store_header, store_home, product_card, ...
config/       koneksi.php (deteksi localhost / hosting), midtrans, google
assets/       css (theme, store, admin, auth, market, mobile), js, gambar
uploads/      produk, banner, bukti bayar/kirim, foto profil, retur, ulasan
```
Beranda publik (`index.php`) dan beranda customer (`customer/index.php`) memakai `includes/store_home.php`.
Kontak footer: edit array `$kontak` di `includes/store_footer.php`.

## 3. Pembaruan terbaru (Desember 2026)

### Pelacakan pesanan: admin dan customer selalu singkron
- `includes/order_helper.php` punya fungsi bersama: `lacak_tahap` (7 tahap ekspedisi), `lacak_baris` (riwayat),
  `ord_langkah` (stepper 5 langkah). Admin dan customer memakai data yang sama.
- **Admin > Lacak Pesanan:** panel "Tampilan di sisi pelanggan"; tahap yang sudah terlewati terkunci
  (server juga menolak tahap mundur); nama/HP kurir diisi saat tahap kurir; unggah foto bukti
  menyelesaikan pesanan dan memberi notifikasi ke pelanggan.
- **Customer > Detail Pesanan:** pelacak 7 tahap, kotak biru mengikuti tahap aktif, riwayat memakai nama tahap yang sama.

### Detail pesanan gaya marketplace (customer)
- Stepper 5 langkah: Pesanan Dibuat, Dibayarkan, Dikemas/Dikirimkan, Selesai, Belum/Sudah Dinilai.
- Baris tombol: Nilai Pesanan, Nilai Kurir, Hubungi Penjual, Beli Lagi, Nota, Pengembalian.
- Alamat + riwayat pelacakan, link "Lihat Bukti Pengiriman", lencana Star+.
- **Popup Nilai Produk / Nilai Kurir:** bintang + label, komentar berpanduan, maks. 3 foto @ 2 MB.
  Tenggat menilai 90 hari sejak pesanan selesai (ubah di `order_card.php` dan `ulasan_aksi.php`).
- Koin per ulasan produk **25** (`KOIN_ULASAN` di `includes/akun_helper.php`); ulasan yang ditolak tidak dihitung.
- Menu akun gaya Shopee: Akun Saya, Pesanan Saya, Log Out (`includes/store_header.php`, `store_header_shopee.php`).
- Foto profil: peringatan ukuran/format tampil sebagai toast, bukan alert browser.

### Admin
- **Kelola User:** tombol **Profil** (atau klik nama) membuka profil lengkap customer (`admin/profil_user.php`):
  data akun, ringkasan belanja, koin, alamat, bank/kartu (nomor disamarkan), pesanan terbaru, ulasan, retur,
  preferensi notifikasi. Tabel dipadatkan (kolom Kontak, tombol ikon).
- **Kelola Pesanan:** kartu customer dirapikan (statistik 3 kolom, tinggi kartu sama).
- **Detail Order admin:** stepper sama dengan customer + bagian Penilaian pelanggan (produk dan kurir).
- **Ulasan:** moderasi ulasan produk dan penilaian kurir.
- **Dashboard:** label "Diproses" diganti "Dikemas".

## 4. Fitur pembeli
- **Checkout:** buku alamat, pengiriman Reguler/Express (ongkir dari Pengaturan; Reguler gratis di atas batas),
  kode voucher, pesan untuk penjual; pesanan dibuat dalam satu transaksi database; stok divalidasi.
- **Pembayaran:** instruksi QRIS / transfer bank / e-wallet, hitung mundur batas bayar, salin nominal/rekening, unggah bukti bayar.
- **Pesanan Saya:** tab Semua / Belum Bayar / Sedang Dikemas / Dikirim / Selesai / Dibatalkan; riwayat belanja = tab Selesai.
  Aksi: Pesanan diterima, Batalkan (stok dan voucher kembali), Beli lagi, Nilai.
- **Akun:** Buku Alamat, Favorit, Bank & Kartu, Voucher Saya, Koin Saya, Notifikasi, pengaturan notifikasi/privasi.
- **Produk:** kartu dengan bintang dan jumlah ulasan; detail 3 kolom (galeri, info/varian, panel "Atur pesanan"),
  tab Spesifikasi/Deskripsi/Ulasan/Rekomendasi, bar beli di HP.
- **Ulasan:** hanya pembeli dengan pesanan selesai yang memuat produk itu; 1 ulasan per produk dan bisa diubah;
  tampil di halaman produk setelah disetujui admin.

## 5. Fitur admin
- **Dashboard:** KPI, stok kritis, perbandingan bulan lalu, produk terlaris, ulasan terbaru, pelanggan terbaik.
- **Pesanan:** bukti bayar (Konfirmasi lunas / Tolak), rincian ongkir dan voucher, tombol Kirim (kurir + resi),
  Batalkan, label dan invoice, pesanan massal, filter tanggal dan pembayaran, ekspor CSV.
  Pesanan non-COD wajib lunas sebelum diproses.
- **Produk, Kategori, Varian, Inventori:** CRUD, filter, ubah stok langsung, impor/ekspor.
- **Stok:** Barang Masuk (supplier, faktur, harga beli), Kartu Stok, Laporan Stok, Stok Menipis.
  Stok otomatis berkurang saat terjual (termasuk varian) dan kembali saat pesanan dibatalkan; semua tercatat.
- **Voucher, Flash Sale, Banner:** persen/nominal, minimal belanja, kuota, masa berlaku; harga coret otomatis.
- **Laporan dan Analitik:** rentang tanggal, grafik, per status dan metode bayar, cetak, ekspor CSV. Pesanan dibatalkan
  dan dana retur tidak dihitung.
- **Pengaturan:** nama toko, kontak, sosial media, pengumuman, ongkir, rekening, batas waktu bayar.
- **Peran staf** (Owner / Kasir / Gudang), **Log aktivitas**, **Backup** database, notifikasi lonceng, pencarian Ctrl+K.
  Akun admin yang ada = Owner. Bunyi notifikasi baru terdengar setelah halaman diklik sekali (aturan browser).
- Flash sale kembali ke harga normal otomatis saat waktu habis. PDF dibuat lewat dialog cetak browser.

## 6. Pengembalian barang (retur)
1. Pelanggan mengajukan (pesanan Selesai, maks. 7 hari sejak diterima, foto bukti wajib).
2. Admin menyetujui (nominal dana, batas kirim 1-14 hari, default 3) atau menolak (alasan wajib).
3. Setelah disetujui: alamat toko, invoice pengembalian (barcode), hitung mundur. Lewat batas = Kedaluwarsa.
4. Pelanggan mengisi ekspedisi + resi + rekening tujuan dana.
5. Admin menekan "Barang sudah diterima toko" (opsional kembalikan stok).
6. Admin mentransfer dana lalu menekan "Dana sudah dikembalikan" (no. referensi).

Pelanggan bisa membatalkan sebelum barang dikirim; admin bisa membatalkan persetujuan sebelum barang diterima.
Setiap langkah tercatat di riwayat dan notifikasi. Batas waktu diubah di `includes/retur_helper.php`:
`RETUR_HARI`, `RETUR_KIRIM_HARI`, `RETUR_DANA_HARI`. Alamat tujuan retur = alamat toko di Admin > Pengaturan.

## 7. Desain dan tema
Krem hangat + merah `#e8281a`, aksen amber, judul Playfair Display, teks Poppins, tombol pill, kartu membulat.
Warna/font diubah di `:root` pada `assets/css/theme.css`. Tampilan toko di `store.css`, admin di `admin.css`,
login di `auth.css`. Gambar latar landing: `uploads/hero-latar.jpg` (timpa dengan nama sama, rasio 16:9).

## 8. Catatan teknis dan keamanan
- Login memakai `password_verify()`; edit password admin memakai `password_hash()`.
- `invoice.php` hanya bisa dibuka pemilik pesanan atau admin; endpoint admin wajib login admin.
- Query memakai prepared statement; upload dibatasi ekstensi gambar.
- `config/koneksi.php` berisi kredensial hosting asli dan folder `sessions/` berisi sesi. Jangan dibagikan atau
  di-commit ke repositori publik; sebaiknya ganti password database hosting.
- `TODO.md` berisi catatan perbaikan sistem registrasi lama.
Percobaan update 
