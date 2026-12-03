<?php
/**
 * includes/akun_helper.php
 * Pendukung menu akun: Bank & Kartu, Pengaturan Notifikasi/Privasi, Notifikasi, Voucher Saya, Koin Saya.
 */
if (!defined('KOIN_PER_RP')) { define('KOIN_PER_RP', 10000); }   // 1 koin tiap Rp10.000 pesanan selesai
if (!defined('KOIN_ULASAN')) { define('KOIN_ULASAN', 25); }       // koin per ulasan produk

if (!function_exists('ensure_akun_tables')) {
    function ensure_akun_tables($k)
    {
        if (!empty($_SESSION['akun_tbl'])) { return; }
        mysqli_query($k, "
            CREATE TABLE IF NOT EXISTS user_banks (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                jenis VARCHAR(8) NOT NULL DEFAULT 'bank',
                nama_bank VARCHAR(40) NOT NULL,
                atas_nama VARCHAR(80) NOT NULL,
                nomor VARCHAR(30) NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_user (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        mysqli_query($k, "
            CREATE TABLE IF NOT EXISTS user_prefs (
                user_id INT NOT NULL,
                k VARCHAR(40) NOT NULL,
                v VARCHAR(255) NOT NULL DEFAULT '',
                PRIMARY KEY (user_id, k)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $_SESSION['akun_tbl'] = 1;
    }
}
if (!function_exists('akun_pref')) {
    function akun_pref($k, $uid, $key, $def = '')
    {
        $uid = (int) $uid;
        $st = mysqli_prepare($k, "SELECT v FROM user_prefs WHERE user_id = ? AND k = ?");
        if (!$st) { return $def; }
        mysqli_stmt_bind_param($st, "is", $uid, $key);
        mysqli_stmt_execute($st);
        $r = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
        mysqli_stmt_close($st);
        return $r ? $r['v'] : $def;
    }
}
if (!function_exists('akun_pref_set')) {
    function akun_pref_set($k, $uid, $key, $val)
    {
        $uid = (int) $uid; $val = (string) $val;
        $st = mysqli_prepare($k, "INSERT INTO user_prefs (user_id, k, v) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)");
        mysqli_stmt_bind_param($st, "iss", $uid, $key, $val);
        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
    }
}

if (!function_exists('akun_notif_list')) {
    /** Notifikasi dibentuk dari riwayat pesanan, pengembalian, dan voucher baru. Urut terbaru. */
    function akun_notif_list($k, $uid, $limit = 60)
    {
        $uid = (int) $uid;
        $pesanan = akun_pref($k, $uid, 'notif_pesanan', '1') === '1';
        $promo   = akun_pref($k, $uid, 'notif_promo', '1') === '1';
        $out = [];

        if ($pesanan) {
            $rs = @mysqli_query($k, "
                SELECT t.order_id, t.status, t.note, t.created_at
                FROM order_tracking t JOIN orders o ON o.id = t.order_id
                WHERE o.user_id = $uid ORDER BY t.created_at DESC, t.id DESC LIMIT 80");
            while ($rs && ($r = mysqli_fetch_assoc($rs))) {
                [$lbl, , $ico] = ord_status($r['status']);
                $out[] = ['t' => $r['created_at'], 'ico' => $ico, 'jenis' => 'pesanan',
                          'judul' => 'Pesanan #' . (int) $r['order_id'] . ' - ' . $lbl,
                          'isi' => (trim((string) $r['note']) !== '' ? $r['note'] : 'Status pesanan diperbarui menjadi ' . $lbl . '.'),
                          'link' => 'pesanan_detail.php?id=' . (int) $r['order_id']];
            }
            if (function_exists('retur_status_label')) {
                try {
                    ensure_returns_table($k);
                    retur_sinkron($k);
                    // setiap kejadian dari toko / sistem pada retur = satu notifikasi
                    $rs = mysqli_query($k, "
                        SELECT l.created_at AS t, l.judul, l.catatan, r.order_id
                        FROM order_return_logs l JOIN order_returns r ON r.id = l.return_id
                        WHERE r.user_id = $uid AND l.aktor <> 'pelanggan' ORDER BY l.id DESC LIMIT 30");
                    while ($rs && ($r = mysqli_fetch_assoc($rs))) {
                        $out[] = ['t' => $r['t'], 'ico' => 'fa-rotate-left', 'jenis' => 'pesanan',
                                  'judul' => 'Pengembalian pesanan #' . (int) $r['order_id'] . ': ' . $r['judul'],
                                  'isi' => trim((string) $r['catatan']) !== '' ? $r['catatan'] : 'Buka halaman pengembalian untuk melihat detailnya.',
                                  'link' => 'retur.php?id=' . (int) $r['order_id']];
                    }
                    // retur lama (sebelum ada riwayat) tetap tampil satu notifikasi
                    $rs = mysqli_query($k, "
                        SELECT r.order_id, r.status, r.admin_note, COALESCE(r.updated_at, r.created_at) AS t FROM order_returns r
                        WHERE r.user_id = $uid AND r.status <> 'menunggu' AND NOT EXISTS (SELECT 1 FROM order_return_logs l WHERE l.return_id = r.id)
                        ORDER BY t DESC LIMIT 10");
                    while ($rs && ($r = mysqli_fetch_assoc($rs))) {
                        $out[] = ['t' => $r['t'], 'ico' => 'fa-rotate-left', 'jenis' => 'pesanan',
                                  'judul' => 'Pengembalian pesanan #' . (int) $r['order_id'] . ': ' . retur_status_label($r['status'])[0],
                                  'isi' => trim((string) $r['admin_note']) !== '' ? $r['admin_note'] : 'Pengajuan pengembalian barangmu sedang diproses.',
                                  'link' => 'retur.php?id=' . (int) $r['order_id']];
                    }
                } catch (Throwable $e) {
                }
            }
        }
        if ($promo) {
            $rs = @mysqli_query($k, "
                SELECT * FROM vouchers
                WHERE aktif = 1 AND created_at >= (NOW() - INTERVAL 30 DAY)
                  AND (mulai IS NULL OR mulai <= CURDATE()) AND (berakhir IS NULL OR berakhir >= CURDATE())
                  AND (kuota = 0 OR terpakai < kuota)
                ORDER BY id DESC LIMIT 10");
            while ($rs && ($v = mysqli_fetch_assoc($rs))) {
                $out[] = ['t' => $v['created_at'], 'ico' => 'fa-ticket', 'jenis' => 'promo',
                          'judul' => 'Voucher baru: ' . $v['code'],
                          'isi' => strip_tags(html_entity_decode(voucher_label($v))),
                          'link' => 'voucher_saya.php'];
            }
        }
        usort($out, function ($a, $b) { return strcmp($b['t'], $a['t']); });
        return array_slice($out, 0, (int) $limit);
    }
}
if (!function_exists('akun_notif_unread')) {
    function akun_notif_unread($k, $uid)
    {
        $seen = akun_pref($k, $uid, 'notif_seen', '');
        $n = 0;
        foreach (akun_notif_list($k, $uid, 60) as $x) { if ($seen === '' || strcmp($x['t'], $seen) > 0) { $n++; } }
        return $n;
    }
}

if (!function_exists('akun_koin')) {
    /** Koin dihitung dari pesanan selesai dan ulasan produk. @return array [total, riwayat[]] */
    function akun_koin($k, $uid)
    {
        $uid = (int) $uid; $riw = [];
        $rs = @mysqli_query($k, "SELECT id, total, COALESCE(received_at, created_at) AS t FROM orders WHERE user_id = $uid AND status = 'selesai'" . (function_exists('retur_sql_dikembalikan') ? ' AND NOT ' . retur_sql_dikembalikan($k, 'orders') : ''));
        while ($rs && ($o = mysqli_fetch_assoc($rs))) {
            $n = (int) floor(((float) $o['total']) / KOIN_PER_RP);
            if ($n > 0) { $riw[] = ['t' => $o['t'], 'n' => $n, 'ket' => 'Pesanan #' . (int) $o['id'] . ' selesai']; }
        }
        $rs = @mysqli_query($k, "SELECT r.created_at AS t, p.name FROM product_reviews r LEFT JOIN products p ON p.id = r.product_id WHERE r.user_id = $uid AND COALESCE(r.status, 'tampil') <> 'ditolak'");
        while ($rs && ($r = mysqli_fetch_assoc($rs))) {
            $riw[] = ['t' => $r['t'], 'n' => KOIN_ULASAN, 'ket' => 'Ulasan produk: ' . ($r['name'] ?: 'Produk')];
        }
        usort($riw, function ($a, $b) { return strcmp($b['t'], $a['t']); });
        $tot = 0; foreach ($riw as $x) { $tot += $x['n']; }
        return [$tot, $riw];
    }
}
