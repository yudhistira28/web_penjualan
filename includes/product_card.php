<?php
/**
 * includes/product_card.php
 * Kartu produk gaya marketplace (gambar persegi penuh, 6 kolom di layar lebar).
 *
 * kartu_produk($p, $ROOT, $CUST, $is_customer)
 *   $p            baris produk (id, name, price, stock, image, category_name, sold)
 *   $ROOT         prefix ke folder utama proyek ('' atau '../')
 *   $CUST         prefix ke folder customer ('customer/' atau '')
 *   $is_customer  true jika yang melihat sudah login sebagai customer
 */
require_once __DIR__ . '/helpers.php';

if (!function_exists('kartu_produk')) {
    function kartu_produk($p, $ROOT, $CUST, $is_customer)
    {
        $id    = (int) $p['id'];
        $img   = !empty($p['image']) ? $p['image'] : 'no-image.png';
        $stok  = (int) $p['stock'];
        $kat   = !empty($p['category_name']) ? $p['category_name'] : 'Lainnya';
        $sold  = (int) ($p['sold'] ?? 0);
        $ravg  = (float) ($p['avg_rating'] ?? 0);
        $rcount = (int) ($p['review_count'] ?? 0);
        $asli  = (float) ($p['original_price'] ?? 0);
        $diskon = ($asli > (float) $p['price']) ? (int) floor(($asli - (float) $p['price']) / $asli * 100) : 0;
        $href  = $is_customer ? $CUST . 'detail.php?id=' . $id : $ROOT . 'auth/login.php';

        // CSS kartu dicetak sekali saja, tepat sebelum kartu pertama
        static $css_done = false;
        $css = '';
        if (!$css_done) {
            $css_done = true;
            $css = <<<'CSS'
<style>
/* ===== Kartu produk gaya marketplace ===== */
.pgrid{grid-template-columns:repeat(6,minmax(0,1fr));gap:10px}
@media (max-width:1200px){.pgrid{grid-template-columns:repeat(5,minmax(0,1fr))}}
@media (max-width:960px){.pgrid{grid-template-columns:repeat(4,minmax(0,1fr))}}
@media (max-width:700px){.pgrid{grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}}
@media (max-width:520px){.pgrid{grid-template-columns:repeat(2,minmax(0,1fr))}}
.pc{border-radius:4px;border:1px solid #efefef;box-shadow:0 1px 2px rgba(0,0,0,.08);transition:border-color .15s,box-shadow .15s}
.pc:hover{transform:none;border-color:var(--primary,#e8281a);box-shadow:0 3px 10px rgba(0,0,0,.14)}
.pc-img{aspect-ratio:1/1;background:#f5f5f5}
.pc-img img{width:100%;height:100%;object-fit:cover;padding:0;transition:transform .3s}
.pc:hover .pc-img img{transform:scale(1.03)}
.pc-cat{left:0;top:8px;max-width:80%;padding:2px 9px 2px 7px;border-radius:0 3px 3px 0;font-size:10.5px;font-weight:600;letter-spacing:0}
.pc-sold-out{font-size:13px}
.pc-body{padding:8px 10px 12px}
.pc-name{min-height:2.7em;margin:0;font-family:inherit;font-size:13.5px;font-weight:400;line-height:1.35;color:#222}
.pc-label{display:inline-block;max-width:100%;margin-top:6px;padding:1px 6px;border:1px solid var(--primary,#e8281a);border-radius:2px;color:var(--primary,#e8281a);font-size:10.5px;font-weight:500;letter-spacing:0;text-transform:none;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.pc-price{margin-top:8px;font-family:inherit;font-size:17px;font-weight:600;line-height:1.1;color:var(--primary,#e8281a)}
.pc-price small{margin-right:2px;font-size:12px;font-weight:500}
.pc-price del{margin-left:6px;font-size:11.5px;font-weight:400;color:#999}
.pc-off{position:absolute;right:0;top:0;z-index:1;padding:3px 7px;background:#ffe8e5;color:var(--primary,#e8281a);font-size:11px;font-weight:700}
.pc-meta{display:flex;flex-wrap:wrap;align-items:center;gap:2px 10px;min-height:16px;margin-top:6px;font-size:11.5px;color:#757575}
.pc-meta .rt i{margin-right:3px;font-size:10.5px;color:#fbbf24}
.pc-meta .low{color:var(--red,#d0021b);font-weight:600}
@media (max-width:520px){.pc-body{padding:7px 8px 10px}.pc-name{font-size:13px}.pc-price{font-size:15.5px}}
</style>
CSS;
        }

        ob_start();
        echo $css;
        ?>
<article class="pc">
  <a class="pc-cover" href="<?= h($href) ?>" aria-label="Lihat <?= h($p['name']) ?>"></a>
  <div class="pc-imgwrap">
    <a class="pc-img" href="<?= h($href) ?>">
      <?php if ($stok <= 0): ?>
        <span class="pc-cat" style="background:var(--red)">Habis</span>
      <?php elseif ($sold > 0): ?>
        <span class="pc-cat">Terlaris</span>
      <?php elseif ($stok < 5): ?>
        <span class="pc-cat" style="background:var(--secondary)">Stok terbatas</span>
      <?php else: ?>
        <span class="pc-cat" style="background:var(--primary)">Original</span>
      <?php endif; ?>
      <img src="<?= h(img_url($ROOT, $img)) ?>" loading="lazy" alt="<?= h($p['name']) ?>"
           onerror="this.onerror=null;this.src='<?= h($ROOT) ?>uploads/no-image.png'">
      <?php if ($stok <= 0): ?><span class="pc-sold-out">HABIS</span><?php endif; ?>
      <?php if ($diskon > 0): ?><span class="pc-off">-<?= $diskon ?>%</span><?php endif; ?>
    </a>
  </div>
  <div class="pc-body">
    <a class="pc-name" href="<?= h($href) ?>" title="<?= h($p['name']) ?>"><?= h($p['name']) ?></a>
    <span class="pc-label"><?= h($kat) ?></span>
    <div class="pc-price"><small>Rp</small><?= rp($p['price']) ?><?php if ($diskon > 0): ?><del>Rp<?= rp($asli) ?></del><?php endif; ?></div>
    <div class="pc-meta">
      <?php if ($rcount > 0): ?><span class="rt"><i class="fa-solid fa-star"></i><?= number_format($ravg, 1) ?></span><?php endif; ?>
      <?php if ($sold > 0): ?><span><?= $sold ?> terjual</span><?php endif; ?>
      <?php if ($stok > 0 && $stok < 5): ?><span class="low">Sisa <?= $stok ?></span><?php endif; ?>
    </div>
  </div>
</article>
        <?php
        return ob_get_clean();
    }
}