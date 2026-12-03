<?php
/**
 * auth/captcha.php
 * Membuat gambar captcha (SVG, tanpa library GD) dan menyimpan kodenya di sesi.
 * Dipakai di <img src="captcha.php"> pada halaman login.
 * Kode 6 karakter, huruf besar/kecil dibedakan.
 */
require_once __DIR__ . '/../includes/session.php';

// karakter yang mudah tertukar (0 O o 1 l I i) sengaja dibuang
$huruf = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
$kode  = '';
for ($i = 0; $i < 6; $i++) {
    $kode .= $huruf[random_int(0, strlen($huruf) - 1)];
}
$_SESSION['captcha_code'] = $kode;

$w = 190; $h = 58;
$warna = ['#4da3ff', '#ff9f1c', '#ffd23f', '#b57bff', '#3ddc97', '#ff5d73', '#2ec4e6'];

$svg  = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . '" height="' . $h . '" viewBox="0 0 ' . $w . ' ' . $h . '">';
$svg .= '<rect width="' . $w . '" height="' . $h . '" rx="8" fill="#1a1d27"/>';

// garis pengganggu di belakang huruf
for ($i = 0; $i < 5; $i++) {
    $svg .= '<line x1="' . random_int(0, $w) . '" y1="' . random_int(0, $h) . '" x2="' . random_int(0, $w) . '" y2="' . random_int(0, $h)
          . '" stroke="' . $warna[array_rand($warna)] . '" stroke-width="1.4" opacity=".55"/>';
}
// huruf: warna, ukuran, kemiringan, dan posisi acak
$step = ($w - 30) / 6;
for ($i = 0; $i < 6; $i++) {
    $x = 18 + $i * $step + random_int(-3, 3);
    $y = 38 + random_int(-5, 6);
    $rot = random_int(-24, 24);
    $size = random_int(30, 38);
    $svg .= '<text x="' . $x . '" y="' . $y . '" font-family="Verdana,Arial,sans-serif" font-weight="700" font-size="' . $size
          . '" fill="' . $warna[array_rand($warna)] . '" transform="rotate(' . $rot . ' ' . $x . ' ' . $y . ')">' . $kode[$i] . '</text>';
}
// garis pengganggu di depan huruf
for ($i = 0; $i < 3; $i++) {
    $svg .= '<path d="M' . random_int(0, 30) . ' ' . random_int(8, $h - 8) . ' Q' . random_int(60, 130) . ' ' . random_int(0, $h)
          . ' ' . random_int($w - 30, $w) . ' ' . random_int(8, $h - 8) . '" stroke="' . $warna[array_rand($warna)]
          . '" stroke-width="1.3" fill="none" opacity=".7"/>';
}
// titik noise
for ($i = 0; $i < 30; $i++) {
    $svg .= '<circle cx="' . random_int(0, $w) . '" cy="' . random_int(0, $h) . '" r="1" fill="#ffffff" opacity=".35"/>';
}
$svg .= '</svg>';

header('Content-Type: image/svg+xml; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
echo $svg;
