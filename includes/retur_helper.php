<?php
/**
 * includes/retur_helper.php
 * Pengembalian barang (retur) dengan alur lengkap seperti marketplace.
 *
 *   menunggu  -> disetujui -> dikirim -> diterima -> selesai
 *   cabang    : ditolak (admin) | dibatalkan (pelanggan / admin) | kedaluwarsa (lewat batas kirim)
 *
 *   menunggu   : pelanggan mengajukan (maks. RETUR_HARI hari sejak pesanan diterima), admin memeriksa foto bukti
 *   disetujui  : pelanggan memilih cara kirim (antar sendiri ke ekspedisi terdekat / dijemput kurir), lalu mencetak
 *                invoice berbarcode milik toko (alamat toko + nama barang) sebelum kirim_deadline
 *   dikirim    : barcode invoice sudah DIPINDAI di ekspedisi / oleh kurir penjemput; paket dilacak lewat order_return_tracks
 *   diterima   : barcode dipindai di toko (event tiba_toko); dana sedang diproses
 *   selesai    : dana sebesar yang dipesan sudah dikembalikan ke rekening / e-wallet pelanggan
 *
 * Semua perubahan status dicatat di tabel order_return_logs (riwayat yang tampil di sisi pelanggan & admin).
 */
if (!defined('RETUR_HARI'))       { define('RETUR_HARI', 7); }        // batas mengajukan, dihitung sejak pesanan diterima
if (!defined('RETUR_KIRIM_HARI')) { define('RETUR_KIRIM_HARI', 3); }  // batas menyerahkan barang ke ekspedisi, sejak disetujui
if (!defined('RETUR_DANA_HARI'))  { define('RETUR_DANA_HARI', 3); }   // perkiraan dana kembali, hari kerja sejak barang diterima

if (!function_exists('ensure_returns_table')) {
    function ensure_returns_table($k)
    {
        if (!empty($_SESSION['returns_tbl_v3'])) { return; }
        try {
            mysqli_query($k, "
                CREATE TABLE IF NOT EXISTS order_returns (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    order_id INT NOT NULL,
                    user_id INT NOT NULL,
                    reason VARCHAR(100) NOT NULL,
                    detail TEXT,
                    photos TEXT,
                    status VARCHAR(20) NOT NULL DEFAULT 'menunggu',
                    admin_note TEXT,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME NULL,
                    UNIQUE KEY uniq_order (order_id),
                    KEY idx_user (user_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");

            // ---- tabel lama (hanya 4 status) -> tambahkan kolom alur lengkap ----
            $ada = [];
            $tipeStatus = '';
            $rs = mysqli_query($k, "SHOW COLUMNS FROM order_returns");
            while ($rs && ($c = mysqli_fetch_assoc($rs))) {
                $ada[$c['Field']] = true;
                if ($c['Field'] === 'status') { $tipeStatus = strtolower((string) $c['Type']); }
            }
            $baru = [
                'refund_amount'  => 'DECIMAL(12,2) NULL',
                'approved_at'    => 'DATETIME NULL',
                'kirim_deadline' => 'DATETIME NULL',
                'ship_courier'   => 'VARCHAR(40) NULL',
                'ship_resi'      => 'VARCHAR(80) NULL',
                'ship_proof'     => 'VARCHAR(255) NULL',
                'shipped_at'     => 'DATETIME NULL',
                'received_at'    => 'DATETIME NULL',
                'restocked'      => 'TINYINT(1) NOT NULL DEFAULT 0',
                'refund_bank'    => 'VARCHAR(40) NULL',
                'refund_rek'     => 'VARCHAR(40) NULL',
                'refund_nama'    => 'VARCHAR(100) NULL',
                'refunded_at'    => 'DATETIME NULL',
                'refund_ref'     => 'VARCHAR(100) NULL',
                'cancelled_by'   => 'VARCHAR(10) NULL',
                'closed_at'      => 'DATETIME NULL',
                'ship_method'    => 'VARCHAR(12) NULL',      // antar | jemput
                'ship_drop'      => 'VARCHAR(255) NULL',     // lokasi ekspedisi terdekat (antar sendiri)
                'pickup_addr'    => 'TEXT NULL',             // alamat penjemputan (jemput kurir)
                'pickup_date'    => 'DATE NULL',
                'pickup_note'    => 'VARCHAR(255) NULL',
                'method_at'      => 'DATETIME NULL',
            ];
            $upgrade = !isset($ada['approved_at']);
            foreach ($baru as $kol => $def) {
                if (!isset($ada[$kol])) { mysqli_query($k, "ALTER TABLE order_returns ADD COLUMN $kol $def"); }
            }
            if ($tipeStatus !== 'varchar(20)') {
                mysqli_query($k, "ALTER TABLE order_returns MODIFY status VARCHAR(20) NOT NULL DEFAULT 'menunggu'");
            }
            if ($upgrade) {
                // data lama: yang sudah "disetujui" diberi waktu kirim baru supaya tidak langsung kedaluwarsa
                mysqli_query($k, "UPDATE order_returns SET approved_at = COALESCE(updated_at, created_at),
                                  kirim_deadline = TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL " . (int) RETUR_KIRIM_HARI . " DAY), '23:59:59')
                                  WHERE status = 'disetujui'");
                mysqli_query($k, "UPDATE order_returns SET approved_at = COALESCE(updated_at, created_at), received_at = COALESCE(updated_at, created_at),
                                  refunded_at = COALESCE(updated_at, created_at), closed_at = COALESCE(updated_at, created_at)
                                  WHERE status = 'selesai'");
                mysqli_query($k, "UPDATE order_returns SET closed_at = COALESCE(updated_at, created_at) WHERE status = 'ditolak'");
            }

            mysqli_query($k, "
                CREATE TABLE IF NOT EXISTS order_return_logs (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    return_id INT NOT NULL,
                    aktor VARCHAR(10) NOT NULL DEFAULT 'sistem',
                    oleh VARCHAR(80) NULL,
                    status VARCHAR(20) NOT NULL,
                    judul VARCHAR(150) NOT NULL,
                    catatan TEXT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    KEY idx_return (return_id, id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
            mysqli_query($k, "
                CREATE TABLE IF NOT EXISTS order_return_tracks (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    return_id INT NOT NULL,
                    event VARCHAR(20) NOT NULL,
                    lokasi VARCHAR(150) NULL,
                    catatan VARCHAR(255) NULL,
                    oleh VARCHAR(80) NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    KEY idx_return (return_id, id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
            $_SESSION['returns_tbl_v3'] = 1;
        } catch (Throwable $e) {
            // jangan merusak halaman bila hak akses database terbatas
        }
    }
}

/* ------------------------------------------------------------------ */
/* Status, label, nomor                                                */
/* ------------------------------------------------------------------ */
if (!function_exists('retur_status_label')) {
    /** @return array [label, kelas chip] */
    function retur_status_label($s)
    {
        $m = [
            'menunggu'    => ['Menunggu persetujuan', 'chip-amber'],
            'disetujui'   => ['Disetujui - pilih cara pengiriman', 'chip-blue'],
            'dikirim'     => ['Dalam pengiriman ke toko', 'chip-orange'],
            'diterima'    => ['Diterima toko - dana diproses', 'chip-blue'],
            'selesai'     => ['Selesai - dana dikembalikan', 'chip-green'],
            'ditolak'     => ['Ditolak', 'chip-red'],
            'dibatalkan'  => ['Dibatalkan', 'chip-red'],
            'kedaluwarsa' => ['Kedaluwarsa', 'chip-red'],
        ];
        return $m[$s] ?? $m['menunggu'];
    }
}
if (!function_exists('retur_aktif')) {
    /** masih berjalan (belum selesai / belum ditutup) */
    function retur_aktif($s) { return in_array($s, ['menunggu', 'disetujui', 'dikirim', 'diterima'], true); }
}
if (!function_exists('retur_nomor')) {
    function retur_nomor($r)
    {
        return 'RTR-' . date('ymd', strtotime((string) $r['created_at'])) . '-' . str_pad((string) (int) $r['id'], 4, '0', STR_PAD_LEFT);
    }
}
if (!function_exists('retur_batas')) {
    /** batas waktu pengajuan retur (timestamp) */
    function retur_batas($o)
    {
        $t = strtotime((string) (!empty($o['received_at']) ? $o['received_at'] : $o['created_at']));
        return $t + RETUR_HARI * 86400;
    }
}
if (!function_exists('retur_boleh')) {
    function retur_boleh($o)
    {
        return ($o['status'] ?? '') === 'selesai' && time() <= retur_batas($o);
    }
}
if (!function_exists('retur_alasan_list')) {
    function retur_alasan_list()
    {
        return ['Barang rusak / cacat', 'Barang tidak sesuai pesanan', 'Ukuran tidak sesuai', 'Barang tidak lengkap', 'Barang berbeda dari foto', 'Lainnya'];
    }
}
if (!function_exists('retur_kurir_list')) {
    function retur_kurir_list()
    {
        return ['JNE', 'J&T Express', 'SiCepat', 'AnterAja', 'Ninja Xpress', 'SPX Express', 'POS Indonesia', 'Lion Parcel', 'Lainnya'];
    }
}
if (!function_exists('retur_lacak_url')) {
    function retur_lacak_url($resi) { return 'https://cekresi.com/?noresi=' . rawurlencode((string) $resi); }
}
if (!function_exists('retur_bank_list')) {
    function retur_bank_list() { return ['BCA', 'BRI', 'BNI', 'Mandiri', 'BSI', 'CIMB Niaga', 'Permata', 'Danamon', 'Jago', 'SeaBank']; }
}
if (!function_exists('retur_ewallet_list')) {
    function retur_ewallet_list() { return ['DANA', 'OVO', 'GoPay', 'ShopeePay', 'LinkAja']; }
}
if (!function_exists('retur_tujuan_list')) {
    function retur_tujuan_list() { return array_merge(retur_bank_list(), retur_ewallet_list()); }
}

/* ------------------------------------------------------------------ */
/* Format                                                              */
/* ------------------------------------------------------------------ */
if (!function_exists('retur_tgl')) {
    /** "02 Des 2026" atau "02 Des 2026, 01:09 WIB" */
    function retur_tgl($dt, $jam = false)
    {
        $t = is_numeric($dt) ? (int) $dt : strtotime((string) $dt);
        if (!$t) { return '-'; }
        $bln = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];
        return date('d', $t) . ' ' . $bln[(int) date('n', $t)] . ' ' . date('Y', $t) . ($jam ? ', ' . date('H:i', $t) . ' WIB' : '');
    }
}
if (!function_exists('retur_masker')) {
    function retur_masker($no)
    {
        $no = (string) $no;
        $n = strlen($no);
        return $n <= 4 ? $no : str_repeat('•', min(8, $n - 4)) . substr($no, -4);
    }
}
if (!function_exists('retur_rekening_label')) {
    /** "BCA •••• 7890 a.n. Budi" ; $penuh = true menampilkan nomor lengkap (untuk admin yang mentransfer) */
    function retur_rekening_label($r, $penuh = false)
    {
        if (trim((string) ($r['refund_bank'] ?? '')) === '') { return ''; }
        $no = (string) ($r['refund_rek'] ?? '');
        return $r['refund_bank'] . ' ' . ($penuh ? $no : retur_masker($no)) . ' a.n. ' . ($r['refund_nama'] ?? '');
    }
}
if (!function_exists('retur_nominal')) {
    /** nominal pengembalian dana: yang ditetapkan admin, jika belum ada = total pesanan */
    function retur_nominal($r, $total = null)
    {
        if (isset($r['refund_amount']) && $r['refund_amount'] !== null && (float) $r['refund_amount'] > 0) { return (float) $r['refund_amount']; }
        if ($total !== null) { return (float) $total; }
        return (float) ($r['order_total'] ?? $r['total'] ?? 0);
    }
}
if (!function_exists('retur_ringkas')) {
    /** satu kalimat status untuk daftar pesanan / notifikasi */
    function retur_ringkas($r, $total = null)
    {
        $nom = 'Rp' . number_format(retur_nominal($r, $total), 0, ',', '.');
        switch ($r['status']) {
            case 'menunggu':    return 'Menunggu persetujuan toko';
            case 'disetujui':   return empty($r['ship_method'])
                                    ? 'Pilih cara pengiriman sebelum ' . retur_tgl($r['kirim_deadline'] ?? null, true)
                                    : (($r['ship_method'] === 'jemput' ? 'Menunggu kurir menjemput paket' : 'Antar paket ke ekspedisi') . ' sebelum ' . retur_tgl($r['kirim_deadline'] ?? null, true));
            case 'dikirim':     return 'Paket dalam perjalanan ke toko' . (($p = retur_posisi($r)) !== '' ? ' - ' . $p : '');
            case 'diterima':    return 'Barang diterima toko, dana ' . $nom . ' sedang diproses';
            case 'selesai':     return 'Dana ' . $nom . ' sudah dikembalikan';
            case 'ditolak':     return 'Pengajuan ditolak toko';
            case 'dibatalkan':  return 'Pengembalian dibatalkan';
            case 'kedaluwarsa': return 'Batas pengiriman barang terlewat';
        }
        return '';
    }
}
if (!function_exists('retur_toko')) {
    /** alamat tujuan pengiriman barang retur = alamat toko (admin > Pengaturan) */
    function retur_toko($k)
    {
        $g = function ($key) use ($k) { return function_exists('setting') ? trim((string) setting($k, $key)) : ''; };
        return ['nama' => $g('nama_toko'), 'alamat' => $g('alamat'), 'telepon' => $g('telepon'), 'jam' => $g('jam'), 'email' => $g('email')];
    }
}

/* ------------------------------------------------------------------ */
/* Riwayat                                                             */
/* ------------------------------------------------------------------ */
if (!function_exists('retur_log')) {
    /** catat satu kejadian di riwayat retur. $aktor: pelanggan | admin | sistem */
    function retur_log($k, $rid, $aktor, $status, $judul, $catatan = '', $oleh = '')
    {
        if ($oleh === '' && $aktor === 'admin') { $oleh = (string) ($_SESSION['name'] ?? ($_SESSION['username'] ?? 'Admin')); }
        $rid     = (int) $rid;
        $judul   = mb_substr((string) $judul, 0, 150);
        $catatan = mb_substr((string) $catatan, 0, 1000);
        $oleh    = mb_substr((string) $oleh, 0, 80);
        $st = mysqli_prepare($k, "INSERT INTO order_return_logs (return_id, aktor, oleh, status, judul, catatan) VALUES (?, ?, NULLIF(?, ''), ?, ?, NULLIF(?, ''))");
        if (!$st) { return; }
        mysqli_stmt_bind_param($st, 'isssss', $rid, $aktor, $oleh, $status, $judul, $catatan);
        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
    }
}
if (!function_exists('retur_logs')) {
    /** riwayat satu retur, terbaru di atas */
    function retur_logs($k, $rid)
    {
        $rid = (int) $rid;
        $rs = mysqli_query($k, "SELECT * FROM order_return_logs WHERE return_id = $rid ORDER BY id DESC");
        return $rs ? mysqli_fetch_all($rs, MYSQLI_ASSOC) : [];
    }
}

/* ------------------------------------------------------------------ */
/* Cara kirim, tracking & pemindaian barcode                           */
/* ------------------------------------------------------------------ */
if (!function_exists('retur_metode_list')) {
    function retur_metode_list()
    {
        return ['antar' => 'Antar sendiri ke ekspedisi terdekat', 'jemput' => 'Dijemput kurir di alamat saya'];
    }
}
if (!function_exists('retur_event_info')) {
    /** @return array [judul, ikon FontAwesome] ; urutan event = urutan perjalanan paket */
    function retur_event_info($e)
    {
        $m = [
            'metode'     => ['Cara pengiriman dipilih',            'fa-hand-pointer'],
            'dijemput'   => ['Paket diambil kurir',                'fa-person-walking-luggage'],
            'diserahkan' => ['Paket diterima ekspedisi (discan)',  'fa-barcode'],
            'transit'    => ['Paket dalam perjalanan',             'fa-truck-fast'],
            'tiba_kota'  => ['Paket tiba di kota tujuan',          'fa-city'],
            'disortir'   => ['Paket disortir di gudang ekspedisi', 'fa-boxes-stacked'],
            'kurir_tugas'=> ['Paket diserahkan ke kurir pengantar','fa-user-check'],
            'menuju'     => ['Kurir mengantar paket ke toko',      'fa-motorcycle'],
            'tiba_toko'  => ['Paket tiba di toko (discan)',        'fa-warehouse'],
        ];
        return $m[$e] ?? [$e, 'fa-circle'];
    }
}
if (!function_exists('retur_track_add')) {
    function retur_track_add($k, $rid, $event, $lokasi = '', $catatan = '', $oleh = '')
    {
        $rid = (int) $rid;
        $lokasi  = mb_substr(trim((string) $lokasi), 0, 150);
        $catatan = mb_substr(trim((string) $catatan), 0, 255);
        $oleh    = mb_substr(trim((string) $oleh), 0, 80);
        $st = mysqli_prepare($k, "INSERT INTO order_return_tracks (return_id, event, lokasi, catatan, oleh) VALUES (?, ?, NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, ''))");
        if (!$st) { return; }
        mysqli_stmt_bind_param($st, 'issss', $rid, $event, $lokasi, $catatan, $oleh);
        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
    }
}
if (!function_exists('retur_tracks')) {
    /** riwayat posisi paket, terbaru di atas */
    function retur_tracks($k, $rid)
    {
        $rs = mysqli_query($k, "SELECT * FROM order_return_tracks WHERE return_id = " . (int) $rid . " ORDER BY id DESC");
        return $rs ? mysqli_fetch_all($rs, MYSQLI_ASSOC) : [];
    }
}
if (!function_exists('retur_posisi')) {
    /** posisi terakhir paket sebagai satu kalimat, '' bila belum ada */
    function retur_posisi($r)
    {
        global $koneksi;
        if (empty($r['id']) || !isset($koneksi)) { return ''; }
        $t = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT event, lokasi FROM order_return_tracks WHERE return_id = " . (int) $r['id'] . " ORDER BY id DESC LIMIT 1"));
        if (!$t) { return ''; }
        return retur_event_info($t['event'])[0] . (!empty($t['lokasi']) ? ' - ' . $t['lokasi'] : '');
    }
}
if (!function_exists('retur_kode')) {
    /** isi barcode invoice = nomor retur (RTR-yymmdd-0000) */
    function retur_kode($r) { return retur_nomor($r); }
}
if (!function_exists('retur_cari_kode')) {
    /** cari retur dari hasil pindai barcode (RTR-... , atau angka id) */
    function retur_cari_kode($k, $kode)
    {
        $kode = strtoupper(trim((string) $kode));
        if (!preg_match('/^RTR-(\d{6})-(\d{1,8})$/', $kode, $m)) { return null; }
        $rid = (int) $m[2];
        $r = mysqli_fetch_assoc(mysqli_query($k, "SELECT * FROM order_returns WHERE id = $rid LIMIT 1"));
        return ($r && retur_nomor($r) === $kode) ? $r : null;
    }
}
if (!function_exists('retur_scan_proses')) {
    /**
     * Catat satu pindaian barcode dan geser status retur.
     *   dijemput | diserahkan : disetujui -> dikirim (shipped_at)
     *   transit | tiba_kota | disortir | kurir_tugas | menuju : tetap dikirim (hanya riwayat posisi)
     *   tiba_toko             : dikirim -> diterima (received_at)
     * @return string pesan galat, '' bila berhasil
     */
    function retur_scan_proses($k, $r, $event, $lokasi = '', $catatan = '', $oleh = '')
    {
        $rid = (int) $r['id'];
        $s   = (string) $r['status'];
        $tahap = ['transit', 'tiba_kota', 'disortir', 'kurir_tugas', 'menuju'];
        if (!in_array($event, array_merge(['dijemput', 'diserahkan', 'tiba_toko'], $tahap), true)) { return 'Jenis pindaian tidak dikenal.'; }
        if (!in_array($s, ['disetujui', 'dikirim'], true)) { return 'Retur ' . retur_nomor($r) . ' berstatus "' . retur_status_label($s)[0] . '", tidak bisa dipindai.'; }
        if ($event === 'tiba_toko' && $s === 'disetujui') { return 'Paket belum pernah dipindai di ekspedisi, jadi belum bisa ditandai tiba di toko.'; }
        if (in_array($event, ['dijemput', 'diserahkan'], true) && $s !== 'disetujui') { return 'Paket ini sudah pernah dipindai di ekspedisi.'; }
        if (in_array($event, $tahap, true) && $s !== 'dikirim') { return 'Paket belum dipindai di ekspedisi.'; }
        $oleh = $oleh !== '' ? $oleh : (string) ($_SESSION['name'] ?? ($_SESSION['username'] ?? 'Petugas'));
        [$judul] = retur_event_info($event);

        if ($event === 'dijemput' || $event === 'diserahkan') {
            mysqli_query($k, "UPDATE order_returns SET status = 'dikirim', shipped_at = IF(shipped_at IS NULL, NOW(), shipped_at), updated_at = NOW() WHERE id = $rid AND status = 'disetujui'");
            if (mysqli_affected_rows($k) < 1) { return 'Status retur sudah berubah, muat ulang halaman.'; }
            retur_log($k, $rid, 'sistem', 'dikirim', $judul, ($lokasi !== '' ? $lokasi . '. ' : '') . 'Paket sedang menuju alamat toko.', $oleh);
        } elseif ($event === 'tiba_toko') {
            mysqli_query($k, "UPDATE order_returns SET status = 'diterima', received_at = NOW(), updated_at = NOW() WHERE id = $rid AND status = 'dikirim'");
            if (mysqli_affected_rows($k) < 1) { return 'Status retur sudah berubah, muat ulang halaman.'; }
            retur_log($k, $rid, 'admin', 'diterima', 'Barang diterima toko', 'Barcode dipindai di toko. Barang akan diperiksa, lalu dana dikembalikan (maksimal ' . RETUR_DANA_HARI . ' hari kerja).', $oleh);
        }
        retur_track_add($k, $rid, $event, $lokasi, $catatan, $oleh);
        return '';
    }
}

/* ------------------------------------------------------------------ */
/* Langkah (stepper) & batas waktu                                     */
/* ------------------------------------------------------------------ */
if (!function_exists('retur_langkah')) {
    /** @return array daftar 5 langkah: judul, sub, waktu, state (done|now|todo) */
    function retur_langkah($r)
    {
        $s = (string) $r['status'];
        $w = [
            ['Diajukan',      'Pengajuan terkirim',       $r['created_at'] ?? null],
            ['Disetujui',     'Disetujui toko',           $r['approved_at'] ?? null],
            ['Dikirim',       'Diserahkan ke ekspedisi',  $r['shipped_at'] ?? null],
            ['Diterima toko', 'Barang tiba di toko',      $r['received_at'] ?? null],
            ['Dana kembali',  'Dana dikembalikan',        $r['refunded_at'] ?? null],
        ];
        $gagal = in_array($s, ['ditolak', 'dibatalkan', 'kedaluwarsa'], true);
        $aktifIdx = ['menunggu' => 1, 'disetujui' => 2, 'dikirim' => 3, 'diterima' => 4];
        $capai = 0;
        if ($gagal) { foreach ($w as $i => $x) { if (!empty($x[2])) { $capai = $i; } } }
        $out = [];
        foreach ($w as $i => $x) {
            if ($gagal)                { $st = $i <= $capai ? 'done' : 'todo'; }
            elseif ($s === 'selesai')  { $st = 'done'; }
            else {
                $a  = $aktifIdx[$s] ?? 1;
                $st = $i < $a ? 'done' : ($i === $a ? 'now' : 'todo');
            }
            $out[] = ['judul' => $x[0], 'sub' => $x[1], 'waktu' => $x[2], 'state' => $st];
        }
        return $out;
    }
}
if (!function_exists('retur_sinkron')) {
    /**
     * Retur "disetujui" yang melewati batas kirim ditutup otomatis (kedaluwarsa). Dibatasi 1x/menit per sesi.
     */
    function retur_sinkron($k, $paksa = false)
    {
        $t = time();
        if (!$paksa && isset($_SESSION['retur_sync_t']) && ($t - (int) $_SESSION['retur_sync_t']) < 60) { return; }
        $_SESSION['retur_sync_t'] = $t;
        ensure_returns_table($k);
        try {
            $rs = mysqli_query($k, "SELECT id FROM order_returns WHERE status = 'disetujui' AND kirim_deadline IS NOT NULL AND kirim_deadline < NOW()");
            while ($rs && ($r = mysqli_fetch_assoc($rs))) {
                $id = (int) $r['id'];
                mysqli_query($k, "UPDATE order_returns SET status = 'kedaluwarsa', cancelled_by = 'sistem', closed_at = NOW(), updated_at = NOW()
                                  WHERE id = $id AND status = 'disetujui'");
                if (mysqli_affected_rows($k) > 0) {
                    retur_log($k, $id, 'sistem', 'kedaluwarsa', 'Batas pengiriman terlewat',
                        'Barang tidak diserahkan ke ekspedisi sebelum batas waktu, sehingga pengembalian ditutup otomatis. Hubungi toko jika masih ingin mengembalikan barang.', 'Sistem');
                }
            }
        } catch (Throwable $e) {
        }
    }
}
if (!function_exists('retur_sql_dikembalikan')) {
    /** potongan SQL: pesanan yang dananya SUDAH dikembalikan lewat retur (tidak dihitung sebagai penjualan) */
    function retur_sql_dikembalikan($k, $alias = 'orders')
    {
        ensure_returns_table($k);
        return "EXISTS (SELECT 1 FROM order_returns rr_x WHERE rr_x.order_id = $alias.id AND rr_x.status = 'selesai')";
    }
}

/* ------------------------------------------------------------------ */
/* Rekening / e-wallet tujuan pengembalian dana                        */
/* ------------------------------------------------------------------ */
if (!function_exists('retur_baca_rekening')) {
    /**
     * Baca & validasi tujuan dana dari form: rek_pilih (id rekening tersimpan | 'baru'), rek_bank, rek_nomor, rek_nama.
     * @return array|null [bank, nomor, nama] ; null + $err bila tidak valid
     */
    function retur_baca_rekening($k, $uid, $p, &$err)
    {
        $err   = '';
        $pilih = (string) ($p['rek_pilih'] ?? '');
        if ($pilih !== '' && $pilih !== 'baru') {
            $bid = (int) $pilih;
            $r = mysqli_fetch_assoc(mysqli_query($k, "SELECT * FROM user_banks WHERE id = $bid AND user_id = " . (int) $uid . " AND jenis = 'bank'"));
            if (!$r) { $err = 'Rekening yang dipilih tidak ditemukan.'; return null; }
            return [$r['nama_bank'], $r['nomor'], $r['atas_nama']];
        }
        $bank  = (string) ($p['rek_bank'] ?? '');
        $nomor = preg_replace('/\D+/', '', (string) ($p['rek_nomor'] ?? ''));
        $nama  = mb_substr(trim((string) ($p['rek_nama'] ?? '')), 0, 80);
        if (!in_array($bank, retur_tujuan_list(), true)) { $err = 'Pilih bank atau e-wallet tujuan pengembalian dana.'; return null; }
        $ew = in_array($bank, retur_ewallet_list(), true);
        if ($ew  && (strlen($nomor) < 9 || strlen($nomor) > 15)) { $err = 'Nomor e-wallet harus 9-15 digit (nomor HP yang terdaftar di e-wallet).'; return null; }
        if (!$ew && (strlen($nomor) < 6 || strlen($nomor) > 20)) { $err = 'Nomor rekening harus 6-20 digit angka.'; return null; }
        if ($nama === '') { $err = 'Isi nama pemilik rekening / e-wallet.'; return null; }
        return [$bank, $nomor, $nama];
    }
}

/* ------------------------------------------------------------------ */
/* Barcode Code 128 (subset B) -> SVG, untuk invoice pengembalian      */
/* ------------------------------------------------------------------ */
if (!function_exists('retur_code128_svg')) {
    function retur_code128_svg($text, $height = 60)
    {
        static $P = ['212222','222122','222221','121223','121322','131222','122213','122312','132212','221213','221312','231212','112232','122132','122231','113222','123122','123221','223211','221132','221231','213212','223112','312131','311222','321122','321221','312212','322112','322211','212123','212321','232121','111323','131123','131321','112313','132113','132311','211313','231113','231311','112133','112331','132131','113123','113321','133121','313121','211331','231131','213113','213311','213131','311123','311321','331121','312113','312311','332111','314111','221411','431111','111224','111422','121124','121421','141122','141221','112214','112412','122114','122411','142112','142211','241211','221114','413111','241112','134111','111242','121142','121241','114212','124112','124211','411212','421112','421211','212141','214121','412121','111143','111341','131141','114113','114311','411113','411311','113141','114131','311141','411131','211412','211214','211232','2331112'];
        $codes = [104]; $sum = 104; $i = 1;
        foreach (str_split((string) $text) as $ch) {
            $v = ord($ch) - 32;
            if ($v < 0 || $v > 94) { $v = 0; }
            $codes[] = $v; $sum += $v * $i++;
        }
        $codes[] = $sum % 103; $codes[] = 106;
        $x = 10; $rects = '';
        foreach ($codes as $c) {
            $bar = true;
            foreach (str_split($P[$c]) as $w) {
                if ($bar) { $rects .= '<rect x="' . $x . '" y="0" width="' . $w . '" height="100"/>'; }
                $x += (int) $w; $bar = !$bar;
            }
        }
        $total = $x + 10;
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $total . ' 100" preserveAspectRatio="none" style="width:100%;height:' . (int) $height . 'px" shape-rendering="crispEdges" role="img" aria-label="Barcode ' . htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8') . '"><rect width="' . $total . '" height="100" fill="#fff"/><g fill="#000">' . $rects . '</g></svg>';
    }
}
