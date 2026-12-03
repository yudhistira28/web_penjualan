<?php
/**
 * includes/order_helper.php
 * Fungsi bersama untuk alur pesanan: status, ongkir, voucher, stok, pelacakan, pembatalan.
 * Dipakai oleh halaman customer (checkout, pesanan) dan admin (order_detail, update_status).
 */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/schema.php';

/* ------------------------------------------------------------------ */
/* Tampilan status                                                     */
/* ------------------------------------------------------------------ */
if (!function_exists('ord_status')) {
    function ord_status($status)
    {
        $m = [
            'pending'    => ['Menunggu',   'chip-amber',  'fa-clock'],
            'diproses'   => ['Dikemas',    'chip-blue',   'fa-box'],
            'dikirim'    => ['Dikirim',    'chip-orange', 'fa-truck-fast'],
            'selesai'    => ['Selesai',    'chip-green',  'fa-circle-check'],
            'dibatalkan' => ['Dibatalkan', 'chip-red',    'fa-ban'],
        ];
        return $m[$status] ?? [ucfirst((string) $status), '', 'fa-circle'];
    }
}

if (!function_exists('is_cod')) {
    function is_cod($metode)
    {
        return stripos((string) $metode, 'cod') === 0;
    }
}

/** Status pembayaran yang mudah dibaca: [label, kelas chip, kode] */
if (!function_exists('pay_info')) {
    function pay_info($o)
    {
        if (($o['status'] ?? '') === 'dibatalkan') {
            return ['Dibatalkan', 'chip-red', 'batal'];
        }
        $ps = $o['payment_status'] ?? 'pending';
        if (in_array($ps, ['lunas', 'paid', 'settlement', 'capture'], true)) return ['Lunas', 'chip-green', 'paid'];
        if ($ps === 'menunggu_verifikasi')  return ['Menunggu verifikasi', 'chip-blue', 'verif'];
        if (is_cod($o['payment_method'] ?? '')) return ['Bayar di tempat (COD)', 'chip-amber', 'cod'];
        return ['Belum dibayar', 'chip-amber', 'belum'];
    }
}

/** Apakah pesanan ini masih menunggu pembayaran dari pembeli? */
if (!function_exists('perlu_bayar')) {
    function perlu_bayar($o)
    {
        return ($o['status'] ?? '') === 'pending'
            && !is_cod($o['payment_method'] ?? '')
            && in_array($o['payment_status'] ?? 'pending', ['pending', ''], true);
    }
}

/* ------------------------------------------------------------------ */
/* Ongkos kirim                                                        */
/* ------------------------------------------------------------------ */
if (!function_exists('metode_kirim')) {
    function metode_kirim($k)
    {
        return [
            'reguler' => ['nama' => 'Reguler', 'estimasi' => '2-4 hari kerja', 'biaya' => (int) setting($k, 'ongkir_reguler', 15000)],
            'express' => ['nama' => 'Express', 'estimasi' => '1-2 hari kerja', 'biaya' => (int) setting($k, 'ongkir_express', 30000)],
        ];
    }
}
if (!function_exists('ongkir_hitung')) {
    function ongkir_hitung($k, $metode, $subtotal)
    {
        $list = metode_kirim($k);
        if (!isset($list[$metode])) {
            $metode = 'reguler';
        }
        $min = (int) setting($k, 'min_gratis_ongkir', 0);
        if ($metode === 'reguler' && $min > 0 && $subtotal >= $min) {
            return 0;
        }
        return $list[$metode]['biaya'];
    }
}

/* ------------------------------------------------------------------ */
/* Voucher                                                             */
/* ------------------------------------------------------------------ */
if (!function_exists('voucher_cek')) {
    /** @return array ['ok'=>bool, 'msg'=>string, 'diskon'=>float, 'v'=>array|null] */
    function voucher_cek($k, $kode, $subtotal, $uid)
    {
        $kode = strtoupper(trim((string) $kode));
        if ($kode === '') {
            return ['ok' => false, 'msg' => 'Masukkan kode voucher.', 'diskon' => 0, 'v' => null];
        }
        $st = mysqli_prepare($k, "SELECT * FROM vouchers WHERE code = ? AND aktif = 1 LIMIT 1");
        mysqli_stmt_bind_param($st, "s", $kode);
        mysqli_stmt_execute($st);
        $v = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
        mysqli_stmt_close($st);

        $gagal = function ($pesan) {
            return ['ok' => false, 'msg' => $pesan, 'diskon' => 0, 'v' => null];
        };
        if (!$v) return $gagal('Kode voucher tidak ditemukan atau sudah tidak aktif.');

        $hari = date('Y-m-d');
        if (!empty($v['mulai']) && $hari < $v['mulai'])       return $gagal('Voucher belum berlaku.');
        if (!empty($v['berakhir']) && $hari > $v['berakhir']) return $gagal('Voucher sudah kedaluwarsa.');
        if ((int) $v['kuota'] > 0 && (int) $v['terpakai'] >= (int) $v['kuota']) return $gagal('Kuota voucher sudah habis.');
        if ($subtotal < (float) $v['min_belanja']) {
            return $gagal('Minimal belanja Rp' . rp($v['min_belanja']) . ' untuk memakai voucher ini.');
        }

        $uid = (int) $uid;
        $st = mysqli_prepare($k, "SELECT COUNT(*) FROM orders WHERE user_id = ? AND voucher_code = ? AND status <> 'dibatalkan'");
        mysqli_stmt_bind_param($st, "is", $uid, $kode);
        mysqli_stmt_execute($st);
        mysqli_stmt_bind_result($st, $sudah);
        mysqli_stmt_fetch($st);
        mysqli_stmt_close($st);
        if ((int) $sudah > 0) return $gagal('Voucher ini sudah pernah kamu pakai.');

        if ($v['tipe'] === 'persen') {
            $diskon = floor($subtotal * (float) $v['nilai'] / 100);
            if ((float) $v['maks_diskon'] > 0) $diskon = min($diskon, (float) $v['maks_diskon']);
        } else {
            $diskon = (float) $v['nilai'];
        }
        $diskon = max(0, min($diskon, $subtotal));

        return ['ok' => true, 'msg' => 'Voucher dipakai: hemat Rp' . rp($diskon), 'diskon' => $diskon, 'v' => $v];
    }
}

if (!function_exists('voucher_aktif_list')) {
    /** Voucher yang sedang berlaku (untuk ditampilkan sebagai promo). */
    function voucher_aktif_list($k, $limit = 3)
    {
        $limit = (int) $limit;
        $rs = @mysqli_query($k, "
            SELECT * FROM vouchers
            WHERE aktif = 1
              AND (mulai IS NULL OR mulai <= CURDATE())
              AND (berakhir IS NULL OR berakhir >= CURDATE())
              AND (kuota = 0 OR terpakai < kuota)
            ORDER BY id DESC LIMIT $limit
        ");
        return $rs ? mysqli_fetch_all($rs, MYSQLI_ASSOC) : [];
    }
}
if (!function_exists('voucher_label')) {
    function voucher_label($v)
    {
        $t = $v['tipe'] === 'persen' ? 'Diskon ' . (float) $v['nilai'] . '%' : 'Potongan Rp' . rp($v['nilai']);
        if ($v['tipe'] === 'persen' && (float) $v['maks_diskon'] > 0) $t .= ' (maks. Rp' . rp($v['maks_diskon']) . ')';
        if ((float) $v['min_belanja'] > 0) $t .= ' &bull; min. belanja Rp' . rp($v['min_belanja']);
        return $t;
    }
}

/* ------------------------------------------------------------------ */
/* Stok                                                                */
/* ------------------------------------------------------------------ */
/**
 * Ubah stok SATU produk/varian dan catat ke riwayat stok (stock_movements).
 * $delta  : positif = bertambah, negatif = berkurang
 * $tipe   : awal | masuk | keluar | retur | penyesuaian
 * @return array|false [stok_sebelum, stok_sesudah] atau false bila baris tidak ditemukan
 */
if (!function_exists('stok_ubah')) {
    function stok_ubah($k, $product_id, $variant_id, $delta, $tipe, $ref_type = null, $ref_id = null, $catatan = null, $harga_beli = null, $supplier = null, $waktu = null)
    {
        $product_id = (int) $product_id; $variant_id = (int) $variant_id; $delta = (int) $delta;
        if ($variant_id > 0) {
            $r = mysqli_query($k, "SELECT stok AS s FROM product_variants WHERE id = $variant_id AND product_id = $product_id");
        } else {
            $r = mysqli_query($k, "SELECT stock AS s FROM products WHERE id = $product_id");
        }
        $row = $r ? mysqli_fetch_assoc($r) : null;
        if (!$row) return false;

        $sebelum = (int) $row['s'];
        $sesudah = max(0, $sebelum + $delta);
        $nyata   = $sesudah - $sebelum;           // perubahan sebenarnya (stok tidak pernah negatif)

        if ($variant_id > 0) {
            mysqli_query($k, "UPDATE product_variants SET stok = $sesudah WHERE id = $variant_id");
        } else {
            mysqli_query($k, "UPDATE products SET stock = $sesudah WHERE id = $product_id");
        }
        if ($nyata === 0 && $tipe !== 'awal') {
            return [$sebelum, $sesudah];
        }

        $uid = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
        $st = mysqli_prepare($k, "INSERT INTO stock_movements
            (product_id, variant_id, tipe, qty, stok_sebelum, stok_sesudah, harga_beli, supplier, ref_type, ref_id, catatan, user_id, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, COALESCE(?, NOW()))");
        $catatan = $catatan !== null ? mb_substr($catatan, 0, 250) : null;
        mysqli_stmt_bind_param($st, "iisiiidssisis", $product_id, $variant_id, $tipe, $nyata, $sebelum, $sesudah, $harga_beli, $supplier, $ref_type, $ref_id, $catatan, $uid, $waktu);
        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
        return [$sebelum, $sesudah];
    }
}

if (!function_exists('stok_kurangi')) {
    /** Barang terjual: stok berkurang + tercatat sebagai "keluar" (ref = nomor pesanan). */
    function stok_kurangi($k, $product_id, $variant_id, $qty, $order_id = 0)
    {
        return stok_ubah($k, $product_id, $variant_id, -abs((int) $qty), 'keluar', 'order', (int) $order_id ?: null,
            $order_id ? 'Terjual pada pesanan #' . (int) $order_id : 'Terjual');
    }
}
if (!function_exists('stok_kembali')) {
    /** Pesanan batal: stok kembali + tercatat sebagai "retur". */
    function stok_kembali($k, $product_id, $variant_id, $qty, $order_id = 0)
    {
        return stok_ubah($k, $product_id, $variant_id, abs((int) $qty), 'retur', 'order', (int) $order_id ?: null,
            $order_id ? 'Pesanan #' . (int) $order_id . ' dibatalkan, stok kembali' : 'Stok kembali');
    }
}

/* ------------------------------------------------------------------ */
/* Pelacakan & perubahan status                                        */
/* ------------------------------------------------------------------ */
if (!function_exists('catat_tracking')) {
    function catat_tracking($k, $order_id, $status, $note)
    {
        $order_id = (int) $order_id;
        $st = mysqli_prepare($k, "INSERT INTO order_tracking (order_id, status, note) VALUES (?, ?, ?)");
        mysqli_stmt_bind_param($st, "iss", $order_id, $status, $note);
        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
    }
}

if (!function_exists('pesanan_ambil')) {
    function pesanan_ambil($k, $order_id)
    {
        $order_id = (int) $order_id;
        $r = mysqli_query($k, "SELECT * FROM orders WHERE id = $order_id LIMIT 1");
        return $r ? mysqli_fetch_assoc($r) : null;
    }
}

if (!function_exists('pesanan_batalkan')) {
    /**
     * Batalkan pesanan: kembalikan stok & kuota voucher, catat riwayat.
     * @param array $boleh status yang boleh dibatalkan (customer: ['pending'], admin: ['pending','diproses','dikirim'])
     * @return array [bool ok, string pesan]
     */
    function pesanan_batalkan($k, $order_id, $alasan, $boleh = ['pending'])
    {
        $o = pesanan_ambil($k, $order_id);
        if (!$o) return [false, 'Pesanan tidak ditemukan.'];
        if (!in_array($o['status'], $boleh, true)) return [false, 'Pesanan tidak bisa dibatalkan pada status ini.'];

        $order_id = (int) $order_id;
        $items = mysqli_query($k, "SELECT product_id, quantity, variant_id FROM order_items WHERE order_id = $order_id");
        while ($it = mysqli_fetch_assoc($items)) {
            stok_kembali($k, $it['product_id'], $it['variant_id'], $it['quantity'], $order_id);
        }
        if (!empty($o['voucher_code'])) {
            $kode = $o['voucher_code'];
            $st = mysqli_prepare($k, "UPDATE vouchers SET terpakai = GREATEST(0, terpakai - 1) WHERE code = ?");
            mysqli_stmt_bind_param($st, "s", $kode);
            mysqli_stmt_execute($st);
            mysqli_stmt_close($st);
        }
        $alasan = mb_substr(trim((string) $alasan), 0, 250);
        $perluRefund = in_array($o['payment_status'], ['lunas', 'paid'], true) ? 'perlu_refund' : $o['payment_status'];
        $st = mysqli_prepare($k, "UPDATE orders SET status = 'dibatalkan', cancel_reason = ?, payment_status = ? WHERE id = ?");
        mysqli_stmt_bind_param($st, "ssi", $alasan, $perluRefund, $order_id);
        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);

        catat_tracking($k, $order_id, 'dibatalkan', 'Pesanan dibatalkan' . ($alasan !== '' ? ': ' . $alasan : ''));
        return [true, 'Pesanan dibatalkan.'];
    }
}

if (!function_exists('pesanan_ubah_status')) {
    /**
     * Ubah status pesanan oleh admin (diproses | dikirim | selesai) + catat riwayat.
     * $extra: ['courier'=>..., 'resi'=>...] untuk status dikirim.
     */
    function pesanan_ubah_status($k, $order_id, $status, $extra = [])
    {
        $o = pesanan_ambil($k, $order_id);
        if (!$o) return [false, 'Pesanan tidak ditemukan.'];
        if (!in_array($status, ['pending', 'diproses', 'dikirim', 'selesai'], true)) return [false, 'Status tidak valid.'];
        if ($o['status'] === 'dibatalkan') return [false, 'Pesanan sudah dibatalkan.'];

        $order_id = (int) $order_id;
        $note = [
            'pending'  => 'Pesanan dibuat',
            'diproses' => 'Pesanan sedang dikemas oleh penjual',
            'dikirim'  => 'Pesanan dikirim',
            'selesai'  => 'Pesanan selesai',
        ][$status];

        mysqli_query($k, "UPDATE orders SET status = '$status' WHERE id = $order_id");

        if ($status === 'dikirim') {
            $kurir = mb_substr(trim((string) ($extra['courier'] ?? '')), 0, 40);
            $resi  = mb_substr(trim((string) ($extra['resi'] ?? '')), 0, 80);
            if ($kurir !== '' || $resi !== '') {
                $st = mysqli_prepare($k, "UPDATE orders SET courier = ?, tracking_number = ? WHERE id = ?");
                mysqli_stmt_bind_param($st, "ssi", $kurir, $resi, $order_id);
                mysqli_stmt_execute($st);
                mysqli_stmt_close($st);
                $note .= ' via ' . ($kurir !== '' ? $kurir : 'kurir') . ($resi !== '' ? ' (resi ' . $resi . ')' : '');
            }
        }
        if ($status === 'selesai') {
            mysqli_query($k, "UPDATE orders SET received_at = COALESCE(received_at, NOW()) WHERE id = $order_id");
            // COD dianggap lunas saat pesanan selesai
            mysqli_query($k, "UPDATE orders SET payment_status = 'lunas', paid_at = COALESCE(paid_at, NOW()) WHERE id = $order_id AND payment_status NOT IN ('lunas', 'paid')");
        }
        catat_tracking($k, $order_id, $status, $note);
        return [true, 'Status diperbarui.'];
    }
}


/* ------------------------------------------------------------------ */
/* Tampilan pelacakan BERSAMA (customer + admin selalu singkron)        */
/* ------------------------------------------------------------------ */
if (!function_exists('lacak_tahap')) {
    /**
     * 7 tahap pengiriman ekspedisi. $track = baris order_tracking (terbaru dulu).
     * @return array [$tahap, $waktu, $catat, $tinggi]
     */
    function lacak_tahap($o, $track)
    {
        $tahap = [
            ['Diserahkan ke ekspedisi',       'fa-box-archive',   null],
            ['Dikirim menuju kota tujuan',    'fa-truck-fast',    'menuju kota tujuan'],
            ['Tiba di kota tujuan',           'fa-city',          'tiba di kota tujuan'],
            ['Disortir di gudang ekspedisi',  'fa-boxes-stacked', 'disortir'],
            ['Diserahkan ke kurir pengantar', 'fa-user-check',    'kurir pengantar'],
            ['Kurir mengantar ke alamatmu',   'fa-motorcycle',    'mengantar paket'],
            ['Paket telah tiba',              'fa-circle-check',  null],
        ];
        $waktu = []; $catat = [];
        foreach (array_reverse($track) as $t) {
            $n = (string) $t['note'];
            foreach ($tahap as $ix => $th) {
                if ($th[2] !== null && stripos($n, $th[2]) !== false && !isset($waktu[$ix])) { $waktu[$ix] = $t['created_at']; $catat[$ix] = $n; }
            }
            if ($t['status'] === 'dikirim' && !isset($waktu[0])) { $waktu[0] = $t['created_at']; $catat[0] = $n; }
            if ($t['status'] === 'selesai') { $waktu[6] = $t['created_at']; $catat[6] = $n; }
        }
        $waktu[0] = $waktu[0] ?? $o['created_at'];
        if ($o['status'] === 'selesai') { $waktu[6] = $o['delivered_at'] ?? ($waktu[6] ?? $o['received_at']); }
        return [$tahap, $waktu, $catat, max(array_keys($waktu))];
    }
}

if (!function_exists('lacak_baris')) {
    /** Baris riwayat (terbaru dulu): [waktu, judul, keterangan]. Dibuat dari tahap yang sama dengan pelacak. */
    function lacak_baris($o, $track)
    {
        $rows = [];
        if (in_array($o['status'], ['dikirim', 'selesai'], true)) {
            [$tahap, $waktu, $catat, $tinggi] = lacak_tahap($o, $track);
            for ($ix = $tinggi; $ix >= 0; $ix--) {
                if (!isset($waktu[$ix])) { continue; }
                $rows[] = [$waktu[$ix], $tahap[$ix][0], (string) ($catat[$ix] ?? '')];
            }
            foreach ($track as $t) {                        // tahap sebelum dikirim (dibuat, dikemas)
                if (in_array($t['status'], ['dikirim', 'selesai'], true)) { continue; }
                $rows[] = [$t['created_at'], (string) ($t['note'] ?: ord_status($t['status'])[0]), ''];
            }
        } else {
            foreach ($track as $i => $t) {
                $rows[] = [$t['created_at'], $i === 0 ? ord_status($t['status'])[0] : (string) ($t['note'] ?: ord_status($t['status'])[0]), $i === 0 ? (string) $t['note'] : ''];
            }
        }
        if (!$rows) { $rows[] = [$o['created_at'], 'Pesanan dibuat', '']; }
        return $rows;
    }
}

if (!function_exists('ord_langkah')) {
    /** Stepper 5 langkah (Dibuat, Dibayarkan, Dikemas/Dikirimkan, Selesai, Dinilai): [label, ikon, selesai?, waktu, sub] */
    function ord_langkah($o, $track, $sudahNilai = false)
    {
        $stIdx = ['pending' => 0, 'diproses' => 1, 'dikirim' => 2, 'selesai' => 3][$o['status']] ?? 0;
        $cod = is_cod($o['payment_method'] ?? '');
        $bayarOk = pay_info($o)[2] === 'paid';
        $selesai = $o['status'] === 'selesai';
        $tm = [];
        foreach (array_reverse($track) as $t) { if (!isset($tm[$t['status']])) { $tm[$t['status']] = $t['created_at']; } }
        $dibayar = $bayarOk || $cod || $selesai;
        return [
            ['Pesanan Dibuat', 'fa-receipt', true, $o['created_at'], ''],
            [$cod ? 'Bayar di Tempat' : 'Pesanan Dibayarkan', 'fa-money-bill-wave', $dibayar, $dibayar ? (($o['paid_at'] ?? null) ?: $o['created_at']) : null, '(Rp' . rp($o['total']) . ')'],
            $stIdx < 2
                ? ['Pesanan Dikemas', 'fa-box', $stIdx >= 1, $tm['diproses'] ?? null, '']
                : ['Pesanan Dikirimkan', 'fa-truck-fast', true, $tm['dikirim'] ?? null, ''],
            ['Pesanan Selesai', 'fa-inbox', $stIdx >= 3, $tm['selesai'] ?? ($o['received_at'] ?? null), ''],
            [$sudahNilai ? 'Sudah Dinilai' : 'Belum Dinilai', 'fa-star', $stIdx >= 3, null, ''],
        ];
    }
}

/* ------------------------------------------------------------------ */
/* Upload gambar (bukti bayar, foto produk): validasi ketat            */
/* ------------------------------------------------------------------ */
if (!function_exists('simpan_upload_gambar')) {
    /**
     * @return string|null nama file tersimpan, atau null jika gagal ($err berisi alasan)
     */
    function simpan_upload_gambar($field, $dirAbs, $prefix, &$err, $maxMB = 4)
    {
        $err = '';
        if (empty($_FILES[$field]['name']) || $_FILES[$field]['error'] !== UPLOAD_ERR_OK) {
            $err = 'Pilih file gambar terlebih dahulu.';
            return null;
        }
        if ($_FILES[$field]['size'] > $maxMB * 1024 * 1024) {
            $err = "Ukuran gambar maksimal {$maxMB} MB.";
            return null;
        }
        $info = @getimagesize($_FILES[$field]['tmp_name']);
        $ok = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
        if (!$info || !isset($ok[$info['mime']])) {
            $err = 'File harus berupa gambar JPG, PNG, WEBP, atau GIF.';
            return null;
        }
        if (!is_dir($dirAbs)) { @mkdir($dirAbs, 0777, true); }
        $nama = $prefix . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $ok[$info['mime']];
        if (!move_uploaded_file($_FILES[$field]['tmp_name'], rtrim($dirAbs, '/\\') . DIRECTORY_SEPARATOR . $nama)) {
            $err = 'Gagal menyimpan file. Periksa izin folder uploads.';
            return null;
        }
        return $nama;
    }
}
