<?php
// Konfigurasi Database
// File ini otomatis mendeteksi apakah dijalankan di localhost (XAMPP)
// atau di hosting InfinityFree, lalu memakai kredensial yang sesuai.

$host = $_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? '');
$is_localhost = in_array($host, ['localhost', '127.0.0.1'])
    || strpos($host, 'localhost:') === 0
    || strpos($host, '127.0.0.1:') === 0;

if ($is_localhost) {
    // ---- Kredensial untuk XAMPP di komputer lokal ----
    if (!defined('DB_HOST')) define('DB_HOST', 'localhost');
    if (!defined('DB_NAME')) define('DB_NAME', 'db_sport_olahraga');
    if (!defined('DB_USER')) define('DB_USER', 'root');
    if (!defined('DB_PASS')) define('DB_PASS', '');
} else {
    // ---- Kredensial untuk hosting InfinityFree ----
    if (!defined('DB_HOST')) define('DB_HOST', 'sql300.infinityfree.com');
    if (!defined('DB_NAME')) define('DB_NAME', 'if0_42746426_db_sport_olahraga');
    if (!defined('DB_USER')) define('DB_USER', 'if0_42746426');
    if (!defined('DB_PASS')) define('DB_PASS', 'e3FDcLA4Muyw2t5');
}

// Buat koneksi (hanya sekali, walau file ini ke-include berkali-kali)
if (!isset($koneksi)) {
    $koneksi = mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME);

    if (!$koneksi) {
        die("Koneksi gagal: " . mysqli_connect_error());
    }

    mysqli_set_charset($koneksi, "utf8mb4");
}

// Error reporting untuk development (matikan di production)
if ($is_localhost) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
}