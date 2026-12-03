-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Waktu pembuatan: 03 Des 2026 pada 04.07
-- Versi server: 8.0.30
-- Versi PHP: 8.5.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Basis data: `db_sport_olahraga`
--

-- --------------------------------------------------------

--
-- Struktur dari tabel `admin_logs`
--

CREATE TABLE `admin_logs` (
  `id` int NOT NULL,
  `user_id` int DEFAULT NULL,
  `user_name` varchar(120) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `aksi` varchar(60) COLLATE utf8mb4_general_ci NOT NULL,
  `detail` varchar(500) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `ip` varchar(45) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `admin_logs`
--

INSERT INTO `admin_logs` (`id`, `user_id`, `user_name`, `aksi`, `detail`, `ip`, `created_at`) VALUES
(1, 3, 'Ammar Hayyan', 'Ubah status pesanan', 'pesanan #1 -> diproses', '182.8.249.233', '2026-12-02 18:40:26'),
(2, 3, 'Ammar Hayyan', 'Ubah status pesanan', 'pesanan #1 -> dikirim', '182.8.249.233', '2026-12-02 18:40:39');

-- --------------------------------------------------------

--
-- Struktur dari tabel `auth_tokens`
--

CREATE TABLE `auth_tokens` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `selector` char(18) COLLATE utf8mb4_general_ci NOT NULL,
  `token_hash` char(64) COLLATE utf8mb4_general_ci NOT NULL,
  `user_agent` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `last_used_at` datetime NOT NULL,
  `expires_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `auth_tokens`
--

INSERT INTO `auth_tokens` (`id`, `user_id`, `selector`, `token_hash`, `user_agent`, `created_at`, `last_used_at`, `expires_at`) VALUES
(5, 5, '4aaa47660e2046470f', '29a1bb0669e31927df722577e969b01b343e279cbe63660884bb7dfc0712bef0', 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Mobile Safari/537.36', '2026-12-01 20:24:40', '2026-12-01 20:24:40', '2026-12-31 23:24:40'),
(6, 6, 'adfd6f94914b45ebf9', '603948c74bc537db146f8b658880a7257de47e84a1286ce43bc68d2a40ee0c42', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', '2026-12-02 17:37:43', '2026-12-02 18:45:49', '2027-01-01 21:49:34');

-- --------------------------------------------------------

--
-- Struktur dari tabel `banners`
--

CREATE TABLE `banners` (
  `id` int NOT NULL,
  `judul` varchar(120) COLLATE utf8mb4_general_ci NOT NULL,
  `subjudul` varchar(200) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `tombol_teks` varchar(40) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `link` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `gambar` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `warna` varchar(9) COLLATE utf8mb4_general_ci DEFAULT '#e8281a',
  `urutan` int NOT NULL DEFAULT '0',
  `aktif` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `banners`
--

INSERT INTO `banners` (`id`, `judul`, `subjudul`, `tombol_teks`, `link`, `gambar`, `warna`, `urutan`, `aktif`, `created_at`) VALUES
(1, 'Promo Ahkir Tahun', 'Hemat hingga 50%', 'Belanja sekarang', 'index.php', 'bn_1796178029_f19093.png', '#e8281a', 1, 1, '2026-12-02 02:02:24'),
(2, 'Produk Terlaris', 'Pilihat Terbaik', 'Lihat sekarang', 'index.php', 'bn_1796178247_c00483.png', '#e8281a', 2, 1, '2026-12-02 02:24:07');

-- --------------------------------------------------------

--
-- Struktur dari tabel `cart_items`
--

CREATE TABLE `cart_items` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `product_id` int NOT NULL,
  `variant_id` int NOT NULL DEFAULT '0',
  `qty` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `categories`
--

CREATE TABLE `categories` (
  `id` int NOT NULL,
  `category_name` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `parent_id` int DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `categories`
--

INSERT INTO `categories` (`id`, `category_name`, `parent_id`) VALUES
(1, 'Pakaian Renang', NULL),
(3, 'Sepak Bola & Futsal', NULL),
(4, 'Bulu Tangkis', NULL),
(5, 'Basket', NULL),
(6, 'Bola Voli', NULL),
(7, 'Lari & Sepatu Olahraga', NULL),
(8, 'Fitness & Gym', NULL),
(9, 'Jersey & Pakaian Olahraga', NULL),
(10, 'Bela Diri', NULL),
(12, 'Tenis & Tenis Meja', NULL),
(13, 'Tas & Aksesoris Olahraga', NULL),
(14, 'Baju Renang Wanita', 1),
(15, 'Baju Renang Pria', 1),
(16, 'Baju Renang Anak', 1),
(17, 'Celana Renang', 1),
(18, 'Jammer & Rash Guard', 1),
(19, 'Baju Renang Muslimah', 1),
(20, 'Wetsuit & Pakaian Selam', 1),
(21, 'Sepatu Bola', 3),
(22, 'Sepatu Futsal', 3),
(23, 'Bola Sepak & Futsal', 3),
(24, 'Jersey Bola', 3),
(25, 'Kaos Kaki Bola', 3),
(26, 'Pelindung Kaki (Shinguard)', 3),
(27, 'Sarung Tangan Kiper', 3),
(28, 'Gawang & Alat Latihan', 3),
(29, 'Raket Bulu Tangkis', 4),
(30, 'Shuttlecock', 4),
(31, 'Sepatu Badminton', 4),
(32, 'Grip & Senar', 4),
(33, 'Tas Raket', 4),
(34, 'Net & Perlengkapan Lapangan', 4),
(35, 'Bola Basket', 5),
(36, 'Sepatu Basket', 5),
(37, 'Jersey Basket', 5),
(38, 'Ring & Papan Basket', 5),
(39, 'Aksesoris Basket', 5),
(40, 'Bola Voli Pertandingan', 6),
(41, 'Sepatu Voli', 6),
(42, 'Jersey Voli', 6),
(43, 'Net Voli', 6),
(44, 'Pelindung Lutut Voli', 6),
(45, 'Sepatu Lari', 7),
(46, 'Sepatu Training', 7),
(47, 'Pakaian Lari', 7),
(48, 'Sabuk & Armband Lari', 7),
(49, 'Kaos Kaki Olahraga', 7),
(50, 'Dumbbell & Barbel', 8),
(51, 'Matras Yoga & Pilates', 8),
(52, 'Resistance Band', 8),
(53, 'Alat Fitness Rumahan', 8),
(54, 'Sarung Tangan Gym', 8),
(55, 'Botol & Shaker', 8),
(56, 'Tali Skipping', 8),
(57, 'Kaos Olahraga', 9),
(58, 'Celana Olahraga', 9),
(59, 'Jaket & Hoodie Olahraga', 9),
(60, 'Setelan Training', 9),
(61, 'Legging & Pakaian Ketat', 9),
(62, 'Pakaian Olahraga Anak', 9),
(63, 'Pelindung Tubuh Bela Diri', 10),
(64, 'Sarung Tinju & Samsak', 10),
(65, 'Seragam Karate & Judo', 10),
(66, 'Seragam Silat', 10),
(67, 'Sabuk & Aksesoris Bela Diri', 10),
(68, 'Raket Tenis', 12),
(69, 'Bola Tenis', 12),
(70, 'Bet Pingpong', 12),
(71, 'Bola Pingpong', 12),
(72, 'Meja & Net Tenis Meja', 12),
(73, 'Sepatu Tenis', 12),
(74, 'Tas Gym & Duffel', 13),
(75, 'Ransel Olahraga', 13),
(76, 'Botol Minum Olahraga', 13),
(77, 'Topi & Headband', 13),
(78, 'Handuk Olahraga', 13),
(79, 'Tas Sepatu', 13),
(80, 'Kacamata Olahraga', 13),
(81, 'Kacamata Renang', 1),
(82, 'Aksesoris & Alat Renang', 1);

-- --------------------------------------------------------

--
-- Struktur dari tabel `chats`
--

CREATE TABLE `chats` (
  `id` int NOT NULL,
  `sender_id` int NOT NULL,
  `receiver_id` int NOT NULL,
  `message` text COLLATE utf8mb4_general_ci NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `is_read` tinyint(1) DEFAULT '0',
  `status` enum('sent','delivered','seen') COLLATE utf8mb4_general_ci DEFAULT 'sent'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `courier_reviews`
--

CREATE TABLE `courier_reviews` (
  `id` int NOT NULL,
  `order_id` int NOT NULL,
  `user_id` int NOT NULL,
  `courier` varchar(60) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `rating` tinyint NOT NULL,
  `comment` text COLLATE utf8mb4_general_ci,
  `status` varchar(12) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `messages`
--

CREATE TABLE `messages` (
  `id` int NOT NULL,
  `nama` varchar(100) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `pesan` text COLLATE utf8mb4_general_ci,
  `status` varchar(20) COLLATE utf8mb4_general_ci DEFAULT 'unread',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `orders`
--

CREATE TABLE `orders` (
  `id` int NOT NULL,
  `user_id` int DEFAULT NULL,
  `total` decimal(12,2) DEFAULT NULL,
  `payment_method` varchar(50) COLLATE utf8mb4_general_ci DEFAULT 'qris',
  `payment_status` varchar(50) COLLATE utf8mb4_general_ci DEFAULT 'pending',
  `status` enum('pending','diproses','dikirim','selesai','dibatalkan') COLLATE utf8mb4_general_ci DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `customer_name` varchar(150) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `phone` varchar(20) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `address` text COLLATE utf8mb4_general_ci,
  `subtotal` decimal(12,2) NOT NULL DEFAULT '0.00',
  `shipping_cost` decimal(12,2) NOT NULL DEFAULT '0.00',
  `shipping_method` varchar(30) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `discount` decimal(12,2) NOT NULL DEFAULT '0.00',
  `voucher_code` varchar(40) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `note` text COLLATE utf8mb4_general_ci,
  `payment_proof` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `pay_deadline` datetime DEFAULT NULL,
  `paid_at` datetime DEFAULT NULL,
  `courier` varchar(40) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `tracking_number` varchar(80) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `cancel_reason` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `received_at` datetime DEFAULT NULL,
  `delivery_proof` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `delivered_at` datetime DEFAULT NULL,
  `delivered_to` varchar(80) COLLATE utf8mb4_general_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `orders`
--

INSERT INTO `orders` (`id`, `user_id`, `total`, `payment_method`, `payment_status`, `status`, `created_at`, `customer_name`, `phone`, `address`, `subtotal`, `shipping_cost`, `shipping_method`, `discount`, `voucher_code`, `note`, `payment_proof`, `pay_deadline`, `paid_at`, `courier`, `tracking_number`, `cancel_reason`, `received_at`, `delivery_proof`, `delivered_at`, `delivered_to`) VALUES
(1, 6, 1250500.00, 'COD', 'lunas', 'selesai', '2026-12-03 02:39:39', 'dedi riyanto', '082811480021', 'derman mulyodadi bambanglipuro bantul', 2500999.00, 0.00, 'reguler', 1250499.00, 'HEMAT', '', NULL, NULL, '2026-12-02 18:54:55', 'J&T', 'TES-001', NULL, '2026-12-02 18:54:55', NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Struktur dari tabel `order_items`
--

CREATE TABLE `order_items` (
  `id` int NOT NULL,
  `order_id` int DEFAULT NULL,
  `product_id` int DEFAULT NULL,
  `quantity` int DEFAULT NULL,
  `price` decimal(12,2) DEFAULT NULL,
  `variant_id` int NOT NULL DEFAULT '0',
  `variant_name` varchar(80) COLLATE utf8mb4_general_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `order_items`
--

INSERT INTO `order_items` (`id`, `order_id`, `product_id`, `quantity`, `price`, `variant_id`, `variant_name`) VALUES
(1, 1, 86, 1, 2500999.00, 0, NULL);

-- --------------------------------------------------------

--
-- Struktur dari tabel `order_returns`
--

CREATE TABLE `order_returns` (
  `id` int NOT NULL,
  `order_id` int NOT NULL,
  `user_id` int NOT NULL,
  `reason` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `detail` text COLLATE utf8mb4_general_ci,
  `photos` text COLLATE utf8mb4_general_ci,
  `status` varchar(20) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'menunggu',
  `admin_note` text COLLATE utf8mb4_general_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT NULL,
  `refund_amount` decimal(12,2) DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `kirim_deadline` datetime DEFAULT NULL,
  `ship_courier` varchar(40) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `ship_resi` varchar(80) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `ship_proof` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `shipped_at` datetime DEFAULT NULL,
  `received_at` datetime DEFAULT NULL,
  `restocked` tinyint(1) NOT NULL DEFAULT '0',
  `refund_bank` varchar(40) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `refund_rek` varchar(40) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `refund_nama` varchar(100) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `refunded_at` datetime DEFAULT NULL,
  `refund_ref` varchar(100) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `cancelled_by` varchar(10) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `closed_at` datetime DEFAULT NULL,
  `ship_method` varchar(12) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `ship_drop` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `pickup_addr` text COLLATE utf8mb4_general_ci,
  `pickup_date` date DEFAULT NULL,
  `pickup_note` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `method_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `order_return_logs`
--

CREATE TABLE `order_return_logs` (
  `id` int NOT NULL,
  `return_id` int NOT NULL,
  `aktor` varchar(10) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'sistem',
  `oleh` varchar(80) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_general_ci NOT NULL,
  `judul` varchar(150) COLLATE utf8mb4_general_ci NOT NULL,
  `catatan` text COLLATE utf8mb4_general_ci,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `order_return_tracks`
--

CREATE TABLE `order_return_tracks` (
  `id` int NOT NULL,
  `return_id` int NOT NULL,
  `event` varchar(20) COLLATE utf8mb4_general_ci NOT NULL,
  `lokasi` varchar(150) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `catatan` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `oleh` varchar(80) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `order_tracking`
--

CREATE TABLE `order_tracking` (
  `id` int NOT NULL,
  `order_id` int NOT NULL,
  `status` enum('pending','diproses','dikirim','selesai','dibatalkan') COLLATE utf8mb4_general_ci NOT NULL,
  `note` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `order_tracking`
--

INSERT INTO `order_tracking` (`id`, `order_id`, `status`, `note`, `created_at`) VALUES
(1, 1, 'pending', 'Pesanan dibuat (bayar di tempat)', '2026-12-03 02:39:39'),
(2, 1, 'diproses', 'Pesanan sedang dikemas oleh penjual', '2026-12-03 02:40:26'),
(3, 1, 'dikirim', 'Pesanan dikirim via J&T (resi TES-001)', '2026-12-03 02:40:39'),
(4, 1, 'selesai', 'Pesanan selesai', '2026-12-03 02:54:55');

-- --------------------------------------------------------

--
-- Struktur dari tabel `products`
--

CREATE TABLE `products` (
  `id` int NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_general_ci NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `stock` int DEFAULT '0',
  `image` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `category_id` int DEFAULT NULL,
  `description` text COLLATE utf8mb4_general_ci,
  `specs` text COLLATE utf8mb4_general_ci,
  `original_price` decimal(12,2) DEFAULT NULL,
  `stock_min` int NOT NULL DEFAULT '5',
  `flash_price` decimal(12,2) DEFAULT NULL,
  `flash_start` datetime DEFAULT NULL,
  `flash_end` datetime DEFAULT NULL,
  `flash_state` tinyint(1) NOT NULL DEFAULT '0',
  `flash_normal` decimal(12,2) DEFAULT NULL,
  `flash_orig` decimal(12,2) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `products`
--

INSERT INTO `products` (`id`, `name`, `price`, `stock`, `image`, `category_id`, `description`, `specs`, `original_price`, `stock_min`, `flash_price`, `flash_start`, `flash_end`, `flash_state`, `flash_normal`, `flash_orig`) VALUES
(40, 'ORIGINAL JAPAN- ARENA COBRA', 624000.00, 70, '1787467387_1787280900_Screenshot 2026-08-21 095413.png', 81, NULL, NULL, 800000.00, 5, 624000.00, '2026-12-01 03:06:00', '2026-12-05 03:06:00', 1, 800000.00, NULL),
(41, 'Arena Kacamata renang Dewasa Pria Wanita', 85000.00, 1000, '1787467453_1787281023_Screenshot 2026-08-21 095645.png', 81, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(42, 'Kacamata Renang Speedo Pria , wanita Terbaik', 200000.00, 499, '1787467668_1787281097_Screenshot 2026-08-21 095746.png', 81, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(43, 'TYR Tracer X RZR Mirrored', 156000.00, 200, '1787467813_1787281482_Screenshot 2026-08-21 100350.png', 81, NULL, NULL, 200000.00, 5, 156000.00, '2026-12-01 03:06:00', '2026-12-05 03:06:00', 1, 200000.00, NULL),
(44, 'Kacamata Renang Terbaik, Paling Bening', 300000.00, 60, '1787467957_1787282049_Screenshot 2026-08-21 101321.png', 81, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(45, 'Celana Renang Pria ARENA', 100000.00, 15000, '1787468059_1787281354_Screenshot 2026-08-21 100132.png', 17, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(46, 'BAJU RENANG PRIA WANITA DIVING ARENA', 90000.00, 800, '1787468151_1787281227_Screenshot 2026-08-21 095954.png', 14, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(47, 'BAJU RENANG PRIA WANITA DIVING PENDEK POLOS SPANDEK PREMIUM JUMBO', 60000.00, 400, '1787468219_1787279863_Screenshot 2026-08-21 093711.png', 15, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(48, 'BAJU RENANG JAMMER Perempuan', 180000.00, 400, '1787468268_1787281792_Screenshot 2026-08-21 100910.png', 18, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(49, 'KAKI KATAK SILICON ATAU FIN RENANG', 400000.00, 200, '1787468368_1787281584_Screenshot 2026-08-21 100542.png', 82, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(50, 'Papan Luncur speedo ', 50000.00, 1000, '1787468421_1787281695_Screenshot 2026-08-21 100744.png', 82, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(51, 'Jual Topi renang silikon ARENA', 30000.00, 2500, '1787468517_1787281882_Screenshot 2026-08-21 101052.png', 82, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(52, 'Baju Renang pria dan celana murah bagus', 150000.00, 2000, '1787468769_1787282250_Screenshot 2026-08-21 101610.png', 15, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(53, 'RAKET BULUTANGKIS YONEX ARCSABER', 1000000.00, 100, '1795397341_Screenshot_2026-11-19_103838.png', 29, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(54, 'Senar Raket Bulutangkis Yonex BG 65', 80000.00, 500, '1795397323_Screenshot_2026-11-19_104205.png', 32, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(55, 'Shuttlecock  Bulu Tangkis Isi 12', 40000.00, 399, '1795397355_Screenshot_2026-11-19_104337.png', 30, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(56, 'Tas serut badminton tas raket bulu tangkis  lining', 30000.00, 400, '1795397369_Screenshot_2026-11-19_104545.png', 33, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(57, 'SEPATU BOLA ADIDAS PREDATOR 25 ELITE FG', 2990000.00, 60, '1795397410_Screenshot_2026-11-19_105056.png', 21, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(58, 'BOLA SEPAK SPECS ILLUZION II', 300000.00, 668, '1795397430_Screenshot_2026-11-19_104824.png', 23, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(59, 'Bola Basket - Size 8', 250000.00, 280, '1795397446_Screenshot_2026-11-20_134312.png', 35, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(60, 'Bola Voli Mikasa Youth', 26000.00, 200, '1795397462_Screenshot_2026-11-20_134611.png', 40, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(61, 'Sarung Tangan Kiper Specs Xponent 2', 100000.00, 400, '1795397547_Screenshot_2026-11-20_134951.png', 27, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(62, 'SPEEDS Cone Sepak Bola Kerucut', 27000.00, 150, '1795397596_Screenshot_2026-11-20_135116.png', 28, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(63, 'Sepatu Lari Running Ortuseight Ortus', 1500000.00, 8999, '1795397616_Screenshot_2026-11-20_135542.png', 45, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(64, 'tali fitness  stretching', 54986.00, 600, '1795397564_Screenshot_2026-11-20_140127.png', 52, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(65, 'Alat Latihan Tendangan Kick Pad Double Foot Target Karate', 26000.00, 500, '1795397523_Screenshot_2026-11-20_140430.png', 67, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(66, 'Sarung Tangan Karate PU Arawaza Hand', 152000.00, 100, '1795397503_Screenshot_2026-11-20_140552.png', 63, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(67, 'Bat PingPong Import', 40000.00, 566, '1795397483_Screenshot_2026-11-20_140820.png', 70, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(68, 'Raket Padel Ianoni Force Pro 3K Carbon PREMIUM Diamond', 500000.00, 400, '1795397385_Screenshot_2026-11-20_141021.png', 68, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(69, 'Bola Tenis Frasser BN 01 BLTNS 929 PK3', 56000.00, 900, '1795397216_Screenshot_2026-11-20_141132.png', 69, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(70, 'BOLA TENIS MEJA HARGA PER KOTAK ISI 3 PCS', 23000.00, 400, '1795397196_Screenshot_2026-11-20_141313.png', 71, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(71, 'RING BASKET BESI COR BUKAN PIPA KOSONG TEBAL KUAT DIAMETER 40CM', 200000.00, 399, '1795397180_Screenshot_2026-11-20_153353.png', 38, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(72, 'aring Net Badminton Takraw Katun BN 01 NTKTN TBL PK3', 240000.00, 100, '1795397160_Screenshot_2026-11-20_153551.png', 34, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(73, 'Deker Kaki Lakop Non Embos Pelindung Tulang Kering Shin Guard Olahraga Sepakbola Futsal  4.9  3,5RB penilaian', 30000.00, 340, '1795397128_Screenshot_2026-11-20_153705.png', 26, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(74, 'Body Protector  Pungug Tali ( Sepasang )', 400000.00, 470, '1795397105_Screenshot_2026-11-20_153811.png', 63, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(75, 'Raket Badminton Yonex Original Voltric Lite 40i i-Series NC White', 2000000.00, 100, '1795587863_Screenshot_2026-11-25_132335.png', 29, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(76, 'Raket badminton Yonex Nanoflare 1000 Z 1000Z Red Merah China', 3000000.00, 100, '1795587980_Screenshot_2026-11-25_132458.png', 29, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(77, 'Senar Bulutangkis Yonex Senar Badminton Yonex BG 5 MATCH SP', 80000.00, 200, '1795588087_Screenshot_2026-11-25_132728.png', 32, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(78, 'SENAR BULUTANGKIS BADMINTON Y EXBOLT 65 ORIGINAL', 85000.00, 100, '1795588211_Screenshot_2026-11-25_132930.png', 32, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(79, 'JP Gold Shuttlecock Kok Badminton', 30000.00, 800, '1795588386_Screenshot_2026-11-25_133240.png', 30, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(80, 'New Tas Raket Badminton Yonex BT6 ACE Series 2326 ...', 65000.00, 500, '1795588457_Screenshot_2026-11-25_133347.png', 33, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(81, 'Sepatu Futsal Nike Mercurial', 1000000.00, 600, '1795588587_Screenshot_2026-11-25_133602.png', 22, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(82, 'KING OF DRIBBLE Sepatu Futsal Adidas F50 Club IN IE1221 Original ...', 1500000.00, 700, '1795588676_Screenshot_2026-11-25_133724.png', 22, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(83, 'Sepatu Futsal Nike Mercurial Superfly 7 Elite White Flash Crimson', 1200000.00, 400, '1795588768_Screenshot_2026-11-25_133900.png', 22, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(84, 'Sepatu Bola Adidas Copa Pure III League FG', 2000000.00, 800, '1795588826_Screenshot_2026-11-25_134001.png', 21, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(85, 'Sepatu Bola Nike Tiempo Legend 10 Academy FG', 1800000.00, 600, '1795588885_Screenshot_2026-11-25_134055.png', 21, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(86, 'Sepatu Lari Adidas Adizero', 2500999.00, 299, '1795589044_Screenshot_2026-11-25_134334.png', 45, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(87, 'New Alat Olahraga Fitness Sport Gym Dumbbell Set', 900999.00, 100, '1795589247_Screenshot_2026-11-25_134652.png', 50, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(88, 'Tas Padel Thermal Waterproof Premium Custom', 70000.00, 700, '1795589359_Screenshot_2026-11-25_134843.png', 74, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL),
(89, 'Kaki Katak Original Mad Wave Model Pendek Short Fin 42-43', 200099.00, 300, '1795589540_Screenshot_2026-11-25_135149.png', 82, NULL, NULL, NULL, 5, NULL, NULL, NULL, 0, NULL, NULL);

-- --------------------------------------------------------

--
-- Struktur dari tabel `product_favorites`
--

CREATE TABLE `product_favorites` (
  `product_id` int NOT NULL,
  `user_id` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `product_images`
--

CREATE TABLE `product_images` (
  `id` int NOT NULL,
  `product_id` int NOT NULL,
  `image` varchar(255) COLLATE utf8mb4_general_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `product_reviews`
--

CREATE TABLE `product_reviews` (
  `id` int NOT NULL,
  `product_id` int NOT NULL,
  `user_id` int NOT NULL,
  `rating` tinyint NOT NULL,
  `comment` text COLLATE utf8mb4_general_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `photos` text COLLATE utf8mb4_general_ci,
  `reply` text COLLATE utf8mb4_general_ci,
  `replied_at` datetime DEFAULT NULL,
  `status` varchar(12) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'tampil',
  `order_id` int DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `product_variants`
--

CREATE TABLE `product_variants` (
  `id` int NOT NULL,
  `product_id` int NOT NULL,
  `nama_rasa` varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
  `stok` int NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `review_likes`
--

CREATE TABLE `review_likes` (
  `review_id` int NOT NULL,
  `user_id` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `settings`
--

CREATE TABLE `settings` (
  `k` varchar(60) COLLATE utf8mb4_general_ci NOT NULL,
  `v` text COLLATE utf8mb4_general_ci
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `settings`
--

INSERT INTO `settings` (`k`, `v`) VALUES
('alamat', 'Jl. Contoh No. 1, Sanden, Bantul, DI Yogyakarta'),
('bank_rekening', 'BCA 1234567890 a.n. Sport Berkah Sahabat'),
('batas_bayar_jam', '24'),
('email', 'ammarhayyan80@gmail.com'),
('facebook', 'https://facebook.com/'),
('hemat_jumlah', '5'),
('hero_lencana', 'Toko olahraga terpercaya'),
('instagram', 'https://instagram.com/'),
('jam', 'Senin - Sabtu, 08.00 - 17.00 WIB'),
('kartu1_judul', 'Produk Terlaris'),
('kartu1_label', 'Pilihan pembeli'),
('kartu1_tombol', 'Lihat sekarang'),
('kartu1_warna_a', '#111827'),
('kartu1_warna_b', '#3f72c6'),
('kartu2_judul', 'Mulai Rp {harga}'),
('kartu2_label', 'Harga hemat'),
('kartu2_tombol', 'Cek promo'),
('kartu2_warna_a', '#a64eef'),
('kartu2_warna_b', '#f97316'),
('kartu_ganti_detik', '4'),
('min_gratis_ongkir', '150000'),
('nama_toko', 'Sport Berkah Sahabat'),
('ongkir_express', '30000'),
('ongkir_reguler', '15000'),
('pengumuman', 'Gratis ongkir min. belanja Rp150.000'),
('strip1_judul', '100% Original'),
('strip1_sub', 'Dijamin asli'),
('strip2_judul', 'QRIS & COD'),
('strip2_sub', 'Bayar mudah'),
('strip3_judul', 'Siap Kirim'),
('strip3_sub', 'Bisa dilacak'),
('tagline', 'Perlengkapan Olahraga Original'),
('telepon', '0857-2637-4971'),
('terlaris_jumlah', '2'),
('tiktok', 'https://tiktok.com/'),
('whatsapp', 'https://wa.me/085726374971');

-- --------------------------------------------------------

--
-- Struktur dari tabel `stock_movements`
--

CREATE TABLE `stock_movements` (
  `id` int NOT NULL,
  `product_id` int NOT NULL,
  `variant_id` int NOT NULL DEFAULT '0',
  `tipe` enum('awal','masuk','keluar','retur','penyesuaian') COLLATE utf8mb4_general_ci NOT NULL,
  `qty` int NOT NULL,
  `stok_sebelum` int NOT NULL DEFAULT '0',
  `stok_sesudah` int NOT NULL DEFAULT '0',
  `harga_beli` decimal(12,2) DEFAULT NULL,
  `supplier` varchar(120) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `ref_type` varchar(20) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `ref_id` int DEFAULT NULL,
  `catatan` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `user_id` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `stock_movements`
--

INSERT INTO `stock_movements` (`id`, `product_id`, `variant_id`, `tipe`, `qty`, `stok_sebelum`, `stok_sesudah`, `harga_beli`, `supplier`, `ref_type`, `ref_id`, `catatan`, `user_id`, `created_at`) VALUES
(1, 86, 0, 'keluar', -1, 300, 299, NULL, NULL, 'order', 1, 'Terjual pada pesanan #1', 6, '2026-12-02 18:39:39');

-- --------------------------------------------------------

--
-- Struktur dari tabel `users`
--

CREATE TABLE `users` (
  `id` int NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `nama_lengkap` varchar(150) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `no_telepon` varchar(20) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `username` varchar(100) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `email` varchar(150) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `role` enum('admin','user','customer') COLLATE utf8mb4_general_ci DEFAULT 'user',
  `foto` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `last_active` datetime DEFAULT NULL,
  `foto_profil` varchar(255) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `failed_login_attempts` int NOT NULL DEFAULT '0',
  `locked_until` datetime DEFAULT NULL,
  `last_login_at` datetime DEFAULT NULL,
  `admin_role` varchar(20) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'owner'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `users`
--

INSERT INTO `users` (`id`, `name`, `nama_lengkap`, `no_telepon`, `username`, `email`, `password`, `role`, `foto`, `last_active`, `foto_profil`, `failed_login_attempts`, `locked_until`, `last_login_at`, `admin_role`) VALUES
(3, 'Ammar Hayyan', 'Ammar Hayyan', '085726374971', 'yudhis', 'ammarhayyan80@gmail.com', '$2y$10$7VsqnX6pZJB3z7BRo/CYgu/Vlo5yHrHHS.8biUxAm9R2eEJVPfA56', 'admin', NULL, NULL, 'profile_3_1787470238.jpg', 0, NULL, '2026-12-02 18:46:24', 'owner'),
(5, 'hayyanpadma', 'hayyan', '0', 'hayyan', 'hayyan01@gmaiol.com', '$2y$10$i0iXcD9CGvHKwsjjLhLvnOnVobOMY.CwEqePeiQaQDcdzhC.mpvxu', 'customer', 'profile_5_1795404638.jpg', NULL, NULL, 0, NULL, '2026-12-01 20:24:40', 'owner'),
(6, 'dedi riyanto', 'dedi riyanto', '082811480021', 'dedi', 'dediriyanto@gmail.com', '$2y$12$OZ9I/OtmMN6DWj413WRzM.4JCK6OA0csjvht0X2n6vPMYZgKQ6H.6', 'customer', 'profile_6_1796267574.jpg', NULL, NULL, 0, NULL, '2026-12-02 17:37:43', 'owner');

-- --------------------------------------------------------

--
-- Struktur dari tabel `user_addresses`
--

CREATE TABLE `user_addresses` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `label` varchar(40) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `nama` varchar(150) COLLATE utf8mb4_general_ci NOT NULL,
  `telepon` varchar(25) COLLATE utf8mb4_general_ci NOT NULL,
  `alamat` text COLLATE utf8mb4_general_ci NOT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `user_addresses`
--

INSERT INTO `user_addresses` (`id`, `user_id`, `label`, `nama`, `telepon`, `alamat`, `is_default`, `created_at`) VALUES
(2, 5, 'Alamat 1', 'hayyan', '085736374971', 'jl ledjen suprapto', 1, '2026-11-30 08:39:02'),
(3, 6, 'Alamat 1', 'dedi riyanto', '082811480021', 'derman mulyodadi bambanglipuro bantul', 1, '2026-12-02 03:15:01');

-- --------------------------------------------------------

--
-- Struktur dari tabel `user_banks`
--

CREATE TABLE `user_banks` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `jenis` varchar(8) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'bank',
  `nama_bank` varchar(40) COLLATE utf8mb4_general_ci NOT NULL,
  `atas_nama` varchar(80) COLLATE utf8mb4_general_ci NOT NULL,
  `nomor` varchar(30) COLLATE utf8mb4_general_ci NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `user_prefs`
--

CREATE TABLE `user_prefs` (
  `user_id` int NOT NULL,
  `k` varchar(40) COLLATE utf8mb4_general_ci NOT NULL,
  `v` varchar(255) COLLATE utf8mb4_general_ci NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `user_prefs`
--

INSERT INTO `user_prefs` (`user_id`, `k`, `v`) VALUES
(6, 'notif_seen', '2026-12-02 21:41:16');

-- --------------------------------------------------------

--
-- Struktur dari tabel `vouchers`
--

CREATE TABLE `vouchers` (
  `id` int NOT NULL,
  `code` varchar(40) COLLATE utf8mb4_general_ci NOT NULL,
  `deskripsi` varchar(160) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `tipe` enum('persen','nominal') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'persen',
  `nilai` decimal(12,2) NOT NULL DEFAULT '0.00',
  `min_belanja` decimal(12,2) NOT NULL DEFAULT '0.00',
  `maks_diskon` decimal(12,2) NOT NULL DEFAULT '0.00',
  `kuota` int NOT NULL DEFAULT '0',
  `terpakai` int NOT NULL DEFAULT '0',
  `mulai` date DEFAULT NULL,
  `berakhir` date DEFAULT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `vouchers`
--

INSERT INTO `vouchers` (`id`, `code`, `deskripsi`, `tipe`, `nilai`, `min_belanja`, `maks_diskon`, `kuota`, `terpakai`, `mulai`, `berakhir`, `aktif`, `created_at`) VALUES
(1, 'HEMAT', 'Penguna baru', 'persen', 50.00, 100000.00, 0.00, 0, 1, '2026-11-30', '2026-12-30', 1, '2026-11-30 08:27:46');

--
-- Indeks untuk tabel yang dibuang
--

--
-- Indeks untuk tabel `admin_logs`
--
ALTER TABLE `admin_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_waktu` (`created_at`),
  ADD KEY `idx_user` (`user_id`);

--
-- Indeks untuk tabel `auth_tokens`
--
ALTER TABLE `auth_tokens`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_selector` (`selector`),
  ADD KEY `idx_user` (`user_id`),
  ADD KEY `idx_exp` (`expires_at`);

--
-- Indeks untuk tabel `banners`
--
ALTER TABLE `banners`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `cart_items`
--
ALTER TABLE `cart_items`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_cart_item` (`user_id`,`product_id`,`variant_id`);

--
-- Indeks untuk tabel `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `chats`
--
ALTER TABLE `chats`
  ADD PRIMARY KEY (`id`),
  ADD KEY `sender_id` (`sender_id`),
  ADD KEY `receiver_id` (`receiver_id`);

--
-- Indeks untuk tabel `courier_reviews`
--
ALTER TABLE `courier_reviews`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_order` (`order_id`),
  ADD KEY `idx_user` (`user_id`);

--
-- Indeks untuk tabel `messages`
--
ALTER TABLE `messages`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `orders`
--
ALTER TABLE `orders`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indeks untuk tabel `order_items`
--
ALTER TABLE `order_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `order_id` (`order_id`),
  ADD KEY `product_id` (`product_id`);

--
-- Indeks untuk tabel `order_returns`
--
ALTER TABLE `order_returns`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_order` (`order_id`),
  ADD KEY `idx_user` (`user_id`);

--
-- Indeks untuk tabel `order_return_logs`
--
ALTER TABLE `order_return_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_return` (`return_id`,`id`);

--
-- Indeks untuk tabel `order_return_tracks`
--
ALTER TABLE `order_return_tracks`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_return` (`return_id`,`id`);

--
-- Indeks untuk tabel `order_tracking`
--
ALTER TABLE `order_tracking`
  ADD PRIMARY KEY (`id`),
  ADD KEY `order_id` (`order_id`);

--
-- Indeks untuk tabel `products`
--
ALTER TABLE `products`
  ADD PRIMARY KEY (`id`),
  ADD KEY `category_id` (`category_id`);

--
-- Indeks untuk tabel `product_favorites`
--
ALTER TABLE `product_favorites`
  ADD PRIMARY KEY (`product_id`,`user_id`);

--
-- Indeks untuk tabel `product_images`
--
ALTER TABLE `product_images`
  ADD PRIMARY KEY (`id`),
  ADD KEY `product_id` (`product_id`);

--
-- Indeks untuk tabel `product_reviews`
--
ALTER TABLE `product_reviews`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_user_product` (`product_id`,`user_id`),
  ADD KEY `idx_product` (`product_id`);

--
-- Indeks untuk tabel `product_variants`
--
ALTER TABLE `product_variants`
  ADD PRIMARY KEY (`id`),
  ADD KEY `product_id` (`product_id`);

--
-- Indeks untuk tabel `review_likes`
--
ALTER TABLE `review_likes`
  ADD PRIMARY KEY (`review_id`,`user_id`);

--
-- Indeks untuk tabel `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`k`);

--
-- Indeks untuk tabel `stock_movements`
--
ALTER TABLE `stock_movements`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_prod` (`product_id`,`variant_id`),
  ADD KEY `idx_waktu` (`created_at`),
  ADD KEY `idx_tipe` (`tipe`);

--
-- Indeks untuk tabel `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indeks untuk tabel `user_addresses`
--
ALTER TABLE `user_addresses`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user` (`user_id`);

--
-- Indeks untuk tabel `user_banks`
--
ALTER TABLE `user_banks`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user` (`user_id`);

--
-- Indeks untuk tabel `user_prefs`
--
ALTER TABLE `user_prefs`
  ADD PRIMARY KEY (`user_id`,`k`);

--
-- Indeks untuk tabel `vouchers`
--
ALTER TABLE `vouchers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_code` (`code`);

--
-- AUTO_INCREMENT untuk tabel yang dibuang
--

--
-- AUTO_INCREMENT untuk tabel `admin_logs`
--
ALTER TABLE `admin_logs`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT untuk tabel `auth_tokens`
--
ALTER TABLE `auth_tokens`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT untuk tabel `banners`
--
ALTER TABLE `banners`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT untuk tabel `cart_items`
--
ALTER TABLE `cart_items`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=21;

--
-- AUTO_INCREMENT untuk tabel `categories`
--
ALTER TABLE `categories`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=83;

--
-- AUTO_INCREMENT untuk tabel `chats`
--
ALTER TABLE `chats`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT untuk tabel `courier_reviews`
--
ALTER TABLE `courier_reviews`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `messages`
--
ALTER TABLE `messages`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `orders`
--
ALTER TABLE `orders`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT untuk tabel `order_items`
--
ALTER TABLE `order_items`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT untuk tabel `order_returns`
--
ALTER TABLE `order_returns`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `order_return_logs`
--
ALTER TABLE `order_return_logs`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `order_return_tracks`
--
ALTER TABLE `order_return_tracks`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `order_tracking`
--
ALTER TABLE `order_tracking`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT untuk tabel `products`
--
ALTER TABLE `products`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=90;

--
-- AUTO_INCREMENT untuk tabel `product_images`
--
ALTER TABLE `product_images`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `product_reviews`
--
ALTER TABLE `product_reviews`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `product_variants`
--
ALTER TABLE `product_variants`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT untuk tabel `stock_movements`
--
ALTER TABLE `stock_movements`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT untuk tabel `users`
--
ALTER TABLE `users`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT untuk tabel `user_addresses`
--
ALTER TABLE `user_addresses`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT untuk tabel `user_banks`
--
ALTER TABLE `user_banks`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `vouchers`
--
ALTER TABLE `vouchers`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- Ketidakleluasaan untuk tabel pelimpahan (Dumped Tables)
--

--
-- Ketidakleluasaan untuk tabel `chats`
--
ALTER TABLE `chats`
  ADD CONSTRAINT `chats_ibfk_1` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `chats_ibfk_2` FOREIGN KEY (`receiver_id`) REFERENCES `users` (`id`);

--
-- Ketidakleluasaan untuk tabel `orders`
--
ALTER TABLE `orders`
  ADD CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Ketidakleluasaan untuk tabel `order_items`
--
ALTER TABLE `order_items`
  ADD CONSTRAINT `order_items_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`),
  ADD CONSTRAINT `order_items_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`);

--
-- Ketidakleluasaan untuk tabel `order_tracking`
--
ALTER TABLE `order_tracking`
  ADD CONSTRAINT `order_tracking_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`);

--
-- Ketidakleluasaan untuk tabel `products`
--
ALTER TABLE `products`
  ADD CONSTRAINT `products_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`);

--
-- Ketidakleluasaan untuk tabel `product_variants`
--
ALTER TABLE `product_variants`
  ADD CONSTRAINT `product_variants_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
