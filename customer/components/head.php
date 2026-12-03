<?php
/**
 * customer/components/head.php
 * Pembuka dokumen HTML untuk semua halaman customer.
 * Variabel: $page_title (wajib), $body_class (opsional)
 */
require_once __DIR__ . '/../../includes/helpers.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($page_title ?? 'Sport Berkah') ?> | Sport Berkah</title>
<link rel="icon" type="image/png" href="../assets/img/favicon.png?v=2">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;700;900&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= h(asset_v('../', 'assets/css/theme.css')) ?>">
<link rel="stylesheet" href="<?= h(asset_v('../', 'assets/css/store.css')) ?>">
<link rel="stylesheet" href="<?= h(asset_v('../', 'assets/css/market.css')) ?>">
</head>
<body<?= !empty($body_class) ? ' class="' . h($body_class) . '"' : '' ?>>
