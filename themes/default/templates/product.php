<?php
// ShopLite v1.2 商品详情：副标题 / 变体图切换 / 插件区 / 元字段 / 评论设置 / 分享 / 库存信任 / pill-select / 布局左右
$product = $product ?? [];
$images = $images ?? [];
$variants = $variants ?? [];
$related = $related ?? [];
$reviews = $reviews ?? [];
$reviewStats = $reviewStats ?? ['count' => 0, 'avg' => 0];
$productTags = $productTags ?? [];
if (function_exists('sl_is_system_tag')) $productTags = array_values(array_filter($productTags, function ($t) { return !sl_is_system_tag($t); }));
$slG = function_exists('global_config') ? global_config() : [];
if (isset($globalConfig) && is_array($globalConfig)) $slG = array_merge($slG, $globalConfig);

$optValues = [1 => [], 2 => [], 3 => []]; $optImages = [1 => [], 2 => [], 3 => []];
foreach ($variants as $v) {
    for ($oi = 1; $oi <= 3; $oi++) {
        $ov = $v['option' . $oi] ?? '';
        if (!empty($ov) && !in_array($ov, $optValues[$oi], true)) $optValues[$oi][] = $ov;
        if (!empty($v['image']) && !empty($ov) && empty($optImages[$oi][$ov])) $optImages[$oi][$ov] = sl_detail_image_url($v['image']);
    }
}
$firstVariant = $variants[0] ?? null;
$displayPrice = $firstVariant ? $firstVariant['price'] : ($product['price'] ?? 0);
$displayCompare = ($firstVariant && !empty($firstVariant['compare_price'])) ? $firstVariant['compare_price'] : ($product['compare_price'] ?? 0);
$displayStock = $firstVariant ? $firstVariant['stock'] : ($product['stock'] ?? 0);
$slVariantStyle = (($slG['variant_style'] ?? 'pill') === 'select') ? 'select' : 'pill';
$slDetailRatio = (($slG['detail_image_ratio'] ?? 'same') === 'same') ? ($slG['image_ratio'] ?? '') : $slG['detail_image_ratio'];
$slLayout = (($slG['product_layout'] ?? 'gallery-left') === 'gallery-right') ? 'gallery-right' : 'gallery-left';
$slReviewsOn = setting('review_enabled', '1') === '1' && !empty($slG['review_section']);
$slShowRating = setting('review_show_rating', '1') === '1' && !empty($slG['show_rating']);
$slReviewImagesOn = !empty($slG['review_images']);
$slBuyersOnly = setting('review_buyers_only', '1') === '1';
$slSortLabels = ['newest' => 'Newest first', 'highest' => 'Highest rated first', 'lowest' => 'Lowest rated first'];
$slReviewSort = $slG['review_sort'] ?? 'newest';
if (!isset($slSortLabels[$slReviewSort])) $slReviewSort = 'newest';
$slSortedReviews = $reviews;
usort($slSortedReviews, function ($a, $b) use ($slReviewSort) {
    if ($slReviewSort === 'highest') return ((int)($b['rating'] ?? 0)) <=> ((int)($a['rating'] ?? 0));
    if ($slReviewSort === 'lowest') return ((int)($a['rating'] ?? 0)) <=> ((int)($b['rating'] ?? 0));
    return strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? ''));
});
$slPerPage = max(1, (int)setting('review_per_page', 10));
$slReviewTagCounts = [];
foreach ($slSortedReviews as $slR) {
    foreach (array_filter(array_map('trim', explode(',', (string)($slR['tags'] ?? '')))) as $slT) {
        $slReviewTagCounts[$slT] = ($slReviewTagCounts[$slT] ?? 0) + 1;
    }
}
arsort($slReviewTagCounts);
$slMaskName = function ($name) {
    $name = trim((string)$name);
    if ($name === '') return 'Customer';
    $first = mb_substr($name, 0, 1, 'UTF-8');
    return $first . '***';
};
$slTagColor = function ($t) {
    $c = trim((string)($t['color'] ?? ''));
    return preg_match('/^#[0-9a-fA-F]{3,8}$/', $c) ? $c : '';
};
$slReviewImgs = function ($r) {
    $raw = trim((string)($r['images'] ?? ''));
    if ($raw === '') return [];
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) return array_values(array_filter(array_map('trim', $decoded)));
    return array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $raw))));
};
$slShareUrl = (isset($_SERVER['HTTP_HOST']) ? ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] : '') . ($_SERVER['REQUEST_URI'] ?? url('product/' . ($product['slug'] ?? '')));
$slPluginHtml = isset($pluginProductHtml) ? $pluginProductHtml
    : (function_exists('plugin_product_html') ? plugin_product_html($product, $variants) : '');
$slMetaHtml = isset($metafieldsHtml) ? $metafieldsHtml
    : (function_exists('metafields_front_html') && !empty($product['id']) ? metafields_front_html('product', $product['id']) : '');
$slStockText = $displayStock > 0
    ? ($displayStock <= 5 ? 'Only ' . (int)$displayStock . ' left in stock' : '✓ In stock, ready to ship')
    : '✕ Sold out';
?>
<section class="section product-page">
  <?php $slCrumbCat = !empty($product['category_id']) ? db_one("SELECT * FROM categories WHERE id = ?", [$product['category_id']]) : null;
$slCrumbParent = ($slCrumbCat && !empty($slCrumbCat['parent_id'])) ? db_one("SELECT * FROM categories WHERE id = ?", [$slCrumbCat['parent_id']]) : null; ?>
  <nav class="breadcrumb"><a href="<?= url('') ?>">Home</a><?php if ($slCrumbParent): ?> / <a href="<?= url('products?category=' . urlencode($slCrumbParent['slug'])) ?>"><?= e($slCrumbParent['name']) ?></a><?php endif; ?><?php if ($slCrumbCat): ?> / <a href="<?= url('products?category=' . urlencode($slCrumbCat['slug'])) ?>"><?= e($slCrumbCat['name']) ?></a><?php endif; ?> / <span><?= e($product['title'] ?? '') ?></span></nav>
  <div class="product-layout layout-<?= e($slLayout) ?>">
    <div class="gallery<?= count($images) > 1 ? ' has-thumbs' : '' ?>">
      <div class="gallery-main zoom-wrap" id="zoomWrap"<?php if (preg_match('#^\d+/\d+$#', (string)$slDetailRatio)): ?> style="aspect-ratio:<?= e($slDetailRatio) ?>"<?php elseif ($slDetailRatio === 'auto'): ?> style="aspect-ratio:auto"<?php endif; ?>><img id="mainImg" src="<?= e(sl_detail_image_url($images[0]['path'] ?? ($firstVariant['image'] ?? 'assets/demo/placeholder.svg'))) ?>" width="1000" height="1000" alt="<?= e($product['title'] ?? '') ?>"><?php if (count($images) > 1): ?><button type="button" class="gallery-arrow prev" aria-label="Previous image" onclick="galleryStep(-1)">‹</button><button type="button" class="gallery-arrow next" aria-label="Next image" onclick="galleryStep(1)">›</button><?php endif; ?></div>
      <div class="gallery-dots"><?php foreach ($images as $i => $img): ?><button type="button" class="gallery-dot<?= $i === 0 ? ' on' : '' ?>" aria-label="Image <?= $i + 1 ?>" onclick="switchImg(document.querySelectorAll('.gallery-thumbs .thumb')[<?= $i ?>],'<?= e(sl_detail_image_url($img['path'])) ?>')"></button><?php endforeach; ?></div>
      <?php if (count($images) > 1): ?>
      <div class="thumbs-wrap">
      <?php if (count($images) > 5): ?><button type="button" class="thumbs-nav prev" aria-label="Scroll thumbnails up" onclick="thumbsStep(-1)">⌃</button><?php endif; ?>
      <div class="gallery-thumbs" id="galleryThumbs">
        <?php foreach ($images as $i => $img): ?>
        <button class="thumb<?= $i === 0 ? ' on' : '' ?>" onclick="switchImg(this,'<?= e(sl_detail_image_url($img['path'])) ?>')">
          <img src="<?= e(img_src($img['path'])) ?>" alt=""></button>
        <?php endforeach; ?>
      </div>
      <?php if (count($images) > 5): ?><button type="button" class="thumbs-nav next" aria-label="Scroll thumbnails down" onclick="thumbsStep(1)">⌄</button><?php endif; ?>
      </div>
      <?php endif; ?>
    </div>
    <div class="product-info">
      <h1><?= e($product['title'] ?? '') ?>
        <button type="button" class="fav-btn inline<?= is_favorite($product['id'] ?? 0) ? ' on' : '' ?>" data-fav="<?= (int)($product['id'] ?? 0) ?>" onclick="toggleFavorite(this)" aria-label="Add to favorites" title="Favorite">♥</button>
      </h1>
      <?php if (!empty($product['subtitle'])): ?><p class="product-subtitle"><?= e($product['subtitle']) ?></p><?php endif; ?>
      <?php if (!empty($product['sku']) || !empty($firstVariant['sku'])): ?><p class="muted sku-line">SKU: <span id="skuNow"><?= e($firstVariant['sku'] ?? $product['sku']) ?></span> <button type="button" class="sku-copy" onclick="navigator.clipboard&&navigator.clipboard.writeText(document.getElementById('skuNow').textContent);this.textContent='Copied'">Copy</button></p><?php endif; ?>
      <?php if (!empty($product['product_type'])): ?><p class="muted product-type"><?= e($product['product_type']) ?></p><?php endif; ?>
      <?php if ($slReviewsOn && $slShowRating && ($reviewStats['count'] ?? 0) > 0): ?><p class="card-rating"><span class="stars"><?= stars_html($reviewStats['avg']) ?></span> <?= $reviewStats['avg'] ?> · <a href="#reviews"><?= $reviewStats['count'] ?> review<?= $reviewStats['count'] === 1 ? '' : 's' ?></a></p><?php endif; ?>
      <p class="price big"><span id="priceNow"><?= money($displayPrice) ?></span>
        <?php if (!empty($slG['show_compare_price'])): ?><s id="compareNow"<?= (float)$displayCompare > (float)$displayPrice ? '' : ' hidden' ?>><?= money($displayCompare) ?></s><?php endif; ?>
        <?php if ((float)$displayCompare > (float)$displayPrice && !empty($slG['discount_badge'])): ?><span class="badge-sale badge-inline" id="discountBadge">-<?= (int)round((1 - (float)$displayPrice / (float)$displayCompare) * 100) ?>%</span><?php endif; ?>
      </p>
      <?php if (!empty($slG['detail_promo_bar']) && !empty($slG['detail_promo_text'])): ?><div class="detail-promo"><?= e($slG['detail_promo_text']) ?></div><?php endif; ?>
      <?php $slIsBest = false; foreach ($productTags as $slPt) { if (strtolower((string)($slPt['slug'] ?? $slPt['name'] ?? '')) === 'bestseller') $slIsBest = true; }
      if (!empty($slG['detail_bestseller_bar']) && $slIsBest && $slCrumbCat): ?><div class="detail-bestseller">Bestseller in <?= e($slCrumbCat['name']) ?></div><?php endif; ?>
      <p class="stock-line<?= $displayStock > 0 ? '' : ' out' ?>" id="stockLine"<?= empty($slG['stock_hint']) ? ' hidden' : '' ?>><?= e($slStockText) ?></p>

      <?php if ($variants): ?>
        <?php foreach ([['option1_name', $optValues[1], $optImages[1], 'opt1'], ['option2_name', $optValues[2], $optImages[2], 'opt2'], ['option3_name', $optValues[3], $optImages[3], 'opt3']] as $slOpt): ?>
          <?php if (!empty($product[$slOpt[0]]) && $slOpt[1]): ?>
          <div class="option-group variant-style-<?= e($slVariantStyle) ?>">
            <span class="option-label"><?= e($product[$slOpt[0]]) ?>: <strong id="<?= $slOpt[3] ?>Chosen"><?= e($slOpt[1][0]) ?></strong></span>
            <?php if ($slVariantStyle === 'select'): ?>
            <select class="variant-select" id="<?= $slOpt[3] ?>Select" data-option="<?= 'o' . substr($slOpt[3], 3) ?>" aria-label="<?= e($product[$slOpt[0]]) ?>">
              <?php foreach ($slOpt[1] as $val): ?>
              <option value="<?= e($val) ?>"<?= !empty($slOpt[2][$val]) ? ' data-image="' . e($slOpt[2][$val]) . '"' : '' ?>><?= e($val) ?></option>
              <?php endforeach; ?>
            </select>
            <?php else: ?>
            <div class="option-row<?= (($product['option' . substr($slOpt[3], 3) . '_display'] ?? 'text') === 'shape') ? ' shape-row' : '' ?>" id="<?= $slOpt[3] ?>Row">
              <?php foreach ($slOpt[1] as $i => $val): ?>
              <?php $slDisp = $product['option' . substr($slOpt[3], 3) . '_display'] ?? 'text';
              $slShape = ($slDisp === 'shape' && function_exists('diamond_shape_svg')) ? diamond_shape_svg($val) : ''; ?>
              <?php if ($slShape !== ''): ?><button type="button" class="option-btn shape-opt<?= $i === 0 ? ' on' : '' ?>" data-value="<?= e($val) ?>" title="<?= e($val) ?>" aria-label="<?= e($val) ?>"<?= !empty($slOpt[2][$val]) ? ' data-image="' . e($slOpt[2][$val]) . '"' : '' ?>><?= $slShape ?></button>
              <?php elseif ($slDisp === 'swatch' && !empty($slOpt[2][$val])): ?><button type="button" class="option-btn swatch-opt<?= $i === 0 ? ' on' : '' ?>" data-value="<?= e($val) ?>" title="<?= e($val) ?>" data-image="<?= e($slOpt[2][$val]) ?>"><img src="<?= e($slOpt[2][$val]) ?>" alt="<?= e($val) ?>"><?php if (!empty($product['hot_label'])): ?><span class="hot-badge"><?= e($product['hot_label']) ?></span><?php endif; ?></button>
              <?php else: ?><button type="button" class="option-btn<?= $i === 0 ? ' on' : '' ?>" data-value="<?= e($val) ?>"<?= !empty($slOpt[2][$val]) ? ' data-image="' . e($slOpt[2][$val]) . '"' : '' ?>><?php if (!empty($slOpt[2][$val])): ?><img class="opt-thumb" src="<?= e($slOpt[2][$val]) ?>" alt=""><?php endif; ?><?= e($val) ?></button><?php endif; ?>
              <?php endforeach; ?>
            </div>
            <?php endif; ?>
          </div>
          <?php endif; ?>
        <?php endforeach; ?>
      <?php endif; ?>

      <div class="buy-row">
        <div class="qty-picker">
          <button type="button" onclick="stepQty(-1)">−</button>
          <input id="qtyInput" type="number" value="1" min="1">
          <button type="button" onclick="stepQty(1)">+</button>
        </div>
        <button class="btn primary grow add-cart-btn" id="addBtn" onclick="addToCart(false)"<?= $displayStock > 0 ? '' : ' disabled' ?>>Add to cart</button>
      </div>
      <button class="btn block buy-now" id="buyBtn" onclick="addToCart(true)"<?= $displayStock > 0 ? '' : ' disabled' ?>>Buy it now</button>
      <p class="muted center">Free shipping over <?= money(setting('free_shipping_threshold', 75)) ?> · 30-day returns</p>

      <?php if (!empty($slG['trust_badges'])): ?>
      <div class="trust-badges product-trust">
        <span>🔒 Secure checkout</span><span>↩️ 30-day returns</span><span>🚚 Tracked shipping</span><span>💬 Real support</span>
      </div>
      <?php endif; ?>

      <?php if (!empty($slG['social_share'])): ?>
      <div class="share-row">
        <span class="muted">Share:</span>
        <a class="share-btn" data-share="facebook" target="_blank" rel="noopener" href="https://www.facebook.com/sharer/sharer.php?u=<?= urlencode($slShareUrl) ?>">Facebook</a>
        <a class="share-btn" data-share="twitter" target="_blank" rel="noopener" href="https://twitter.com/intent/tweet?url=<?= urlencode($slShareUrl) ?>&text=<?= urlencode($product['title'] ?? '') ?>">X</a>
        <a class="share-btn" data-share="pinterest" target="_blank" rel="noopener" href="https://pinterest.com/pin/create/button/?url=<?= urlencode($slShareUrl) ?>&description=<?= urlencode($product['title'] ?? '') ?>">Pinterest</a>
        <button type="button" class="share-btn" data-share="copy" onclick="copyShareLink(this)" data-url="<?= e($slShareUrl) ?>">Copy link</button>
      </div>
      <?php endif; ?>

      <?php if (!empty($slG['detail_shipping_info'])): ?>
      <div class="detail-shipping">
        <p>🚚 Shipping to <strong><?= e(setting('ship_to_country', 'United States')) ?></strong> · Free shipping over <?= money(setting('free_shipping_threshold', 75)) ?></p>
        <p>Estimated delivery: <?= date('M j', strtotime('+5 days')) ?> – <?= date('M j', strtotime('+10 days')) ?></p>
        <p>↩️ 30-day returns · 🔒 Secure payments · Ships from <?= e(setting('ship_from', 'our warehouse')) ?></p>
      </div>
      <details class="detail-acc"><summary>Description</summary><div><?= function_exists('sl_description_html') ? sl_description_html($product['description'] ?? '') : sl_render_text($product['description'] ?? '') ?></div></details>
      <details class="detail-acc"><summary>Size &amp; Fit</summary><div><p>True to size. See the size chart in the product images, or contact us for measurements.</p></div></details>
      <?php endif; ?>
      <?php if ($slPluginHtml !== '' && $slPluginHtml !== null): ?><div class="plugin-product"><?= $slPluginHtml ?></div><?php endif; ?>
      <?php if ($slMetaHtml !== '' && $slMetaHtml !== null): ?><?= $slMetaHtml ?><?php endif; ?>

      <div class="product-desc"><?= function_exists('sl_description_html') ? sl_description_html($product['description'] ?? '') : (preg_match('/<\s*(p|br|strong|em|u|s|span|a|ul|ol|li|table|img|h2|h3|blockquote)\b/i', (string)($product['description'] ?? '')) ? sl_render_text(strip_tags((string)$product['description'])) : sl_render_text($product['description'] ?? '')) ?></div>
    </div>
  <?php if ($slReviewsOn): ?>
  <section class="reviews" id="reviews">
    <h2>Customer Reviews<?php if (($reviewStats['count'] ?? 0) > 0): ?> (<?= (int)$reviewStats['count'] ?>)<?php endif; ?></h2>
    <?php if ($slShowRating && ($reviewStats['count'] ?? 0) > 0): ?><div class="review-summary"><strong><?= number_format((float)$reviewStats['avg'], 2) ?></strong><span class="stars"><?= stars_html($reviewStats['avg']) ?></span><span class="muted">Based on <?= (int)$reviewStats['count'] ?> review<?= $reviewStats['count'] === 1 ? '' : 's' ?></span></div><?php endif; ?>
    <?php if ($slReviewTagCounts): ?><div class="review-chips"><button type="button" class="review-chip on" data-review-tag="">All</button><?php foreach ($slReviewTagCounts as $slT => $slC): ?><button type="button" class="review-chip" data-review-tag="<?= e($slT) ?>"><?= e($slT) ?> (<?= (int)$slC ?>)</button><?php endforeach; ?></div><?php endif; ?>
    <p class="muted review-sort-hint">Sorted by: <?= e($slSortLabels[$slReviewSort]) ?><?php if ($slBuyersOnly): ?> · Only registered customers who bought this product can leave a review.<?php endif; ?></p>
    <?php if (!$slSortedReviews): ?><p class="muted">No reviews yet. Be the first to review this product.</p><?php endif; ?>
    <?php foreach ($slSortedReviews as $slRi => $r): ?>
    <article class="review" data-tags="<?= e($r['tags'] ?? '') ?>"<?= $slRi >= $slPerPage ? ' hidden data-review-more="1"' : '' ?>>
      <div class="review-head"><strong><?= e($slMaskName($r['name'] ?? '')) ?></strong>
        <?php if ($slShowRating): ?><span class="stars"><?= stars_html($r['rating'] ?? 0) ?></span><?php endif; ?>
        <span class="muted"><?= e(substr((string)($r['created_at'] ?? ''), 0, 10)) ?></span></div>
      <?php if (!empty($r['variant_label'])): ?><p class="muted review-variant"><?= e($r['variant_label']) ?></p><?php endif; ?>
      <p><?= e($r['content'] ?? '') ?></p>
      <?php if ($slReviewImagesOn): $slImgs = $slReviewImgs($r); if ($slImgs): ?>
      <div class="review-images">
        <?php foreach ($slImgs as $slImg): ?><a href="<?= e(img_src($slImg)) ?>" target="_blank" rel="noopener"><img src="<?= e(img_src($slImg)) ?>" alt="Customer review photo" loading="lazy"></a><?php endforeach; ?>
      </div>
      <?php endif; endif; ?>
      <p class="review-helpful"><button type="button" data-helpful="<?= (int)($r['id'] ?? 0) ?>" onclick="slHelpful(this)">👍 Helpful (<span><?= (int)($r['helpful'] ?? 0) ?></span>)</button></p>
      <?php if (!empty($r['reply'])): ?><p class="review-reply"><strong>Store reply:</strong> <?= e($r['reply']) ?></p><?php endif; ?>
    </article>
    <?php endforeach; ?>
    <?php if (count($slSortedReviews) > $slPerPage): ?><p class="center"><button type="button" class="btn" id="reviewMoreBtn" onclick="document.querySelectorAll('[data-review-more]').forEach(function(el){el.hidden=false;});this.remove();">View More Reviews</button></p><?php endif; ?>
    <script>
    document.querySelectorAll('[data-review-tag]').forEach(function(chip){chip.addEventListener('click',function(){
      document.querySelectorAll('[data-review-tag]').forEach(function(c){c.classList.toggle('on',c===chip);});
      var t=chip.dataset.reviewTag;
      document.querySelectorAll('.review[data-tags]').forEach(function(el){
        var tags=(el.dataset.tags||'').split(',').map(function(x){return x.trim();});
        el.hidden = t !== '' && tags.indexOf(t) === -1;
      });
      var more=document.getElementById('reviewMoreBtn'); if(more) more.remove();
    });});
    function slHelpful(btn){if(btn.disabled)return;btn.disabled=true;
      fetch(<?= json_encode(url('api/review-helpful')) ?>,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body:'_csrf='+encodeURIComponent((window.SL&&window.SL.csrf)||'')+'&id='+encodeURIComponent(btn.dataset.helpful)})
      .then(function(r){return r.json();}).then(function(d){if(d&&d.ok){btn.querySelector('span').textContent=d.helpful;}})
      .catch(function(){});}
    </script>
    <?php
    $slCustId = $_SESSION['customer_id'] ?? null;
    $slBought = false; $slCust = null;
    if ($slCustId) {
        try {
            $slCust = db_one("SELECT name, email FROM customers WHERE id = ?", [$slCustId]);
            $slBought = (bool)db_one("SELECT o.id FROM orders o JOIN order_items oi ON oi.order_id = o.id WHERE oi.product_id = ? AND o.customer_id = ? AND o.status IN ('paid','shipped','completed') LIMIT 1", [(int)($product['id'] ?? 0), $slCustId]);
        } catch (Throwable $ex) {}
    }
    $slCanReview = !$slBuyersOnly || ($slCustId && $slBought);
    ?>
    <div class="write-review-row">
    <?php if ($slBuyersOnly && !$slCustId): ?>
    <a class="btn primary write-review-btn" href="<?= url('login') ?>">Write a review</a>
    <span class="muted">Sign in to write a review. Only registered customers who bought this product can review it.</span>
    </div>
    <?php elseif ($slBuyersOnly && !$slBought): ?>
    <button type="button" class="btn primary write-review-btn" aria-expanded="false" onclick="var h=document.getElementById('reviewBuyHint');h.hidden=!h.hidden;this.setAttribute('aria-expanded',String(!h.hidden));">Write a review</button>
    <span class="muted" id="reviewBuyHint" hidden>You can review this product after purchasing it.</span>
    </div>
    <?php else: ?>
    <button type="button" class="btn primary write-review-btn" id="writeReviewBtn" aria-expanded="false" aria-controls="reviewForm" onclick="var f=document.getElementById('reviewForm');f.hidden=!f.hidden;this.setAttribute('aria-expanded',String(!f.hidden));this.textContent=f.hidden?'Write a review':'Close';if(!f.hidden){var n=f.querySelector('input[name=name]');if(n)n.focus();}">Write a review</button>
    </div>
    <form method="post" enctype="multipart/form-data" action="<?= url('review-submit') ?>" class="review-form" id="reviewForm" hidden><?= csrf_field() ?>
      <input type="hidden" name="product_id" value="<?= (int)($product['id'] ?? 0) ?>">
      <div class="grid2">
        <label>Your name<input name="name" required value="<?= e($slCust['name'] ?? '') ?>"></label>
        <label>Email<?= $slBuyersOnly ? '' : ' (optional)' ?><input type="email" name="email" value="<?= e($slCust['email'] ?? '') ?>"<?= $slBuyersOnly ? ' required' : '' ?>></label>
      </div>
      <label>Rating
        <select name="rating"><option value="5">★★★★★ (5)</option><option value="4">★★★★☆ (4)</option><option value="3">★★★☆☆ (3)</option><option value="2">★★☆☆☆ (2)</option><option value="1">★☆☆☆☆ (1)</option></select>
      </label>
      <label>Review<textarea name="content" rows="3" required placeholder="How was the quality, fit, delivery?"></textarea></label>
      <?php if ($slReviewImagesOn): ?>
      <label>Photos (optional, up to 3, 2MB each)<input type="file" name="review_photos[]" id="reviewPhotos" accept="image/jpeg,image/png,image/webp,image/gif" multiple></label>
      <div class="review-photo-preview" id="reviewPhotoPreview"></div>
      <?php endif; ?>
      <button class="btn primary" type="submit">Submit review</button>
      <?php if (setting('review_require_approval', '1') === '1'): ?><span class="muted">Reviews appear after a quick check.</span><?php endif; ?>
    </form>
    <?php endif; ?>
    <script>
    (function(){var input=document.getElementById('reviewPhotos'),box=document.getElementById('reviewPhotoPreview');if(!input||!box)return;
      var files=[];
      function render(){box.innerHTML='';files.forEach(function(f,i){var d=document.createElement('span');d.className='review-photo-item';
        var img=document.createElement('img');img.src=URL.createObjectURL(f);img.alt='';
        var b=document.createElement('button');b.type='button';b.textContent='✕';b.setAttribute('aria-label','Remove photo');
        b.addEventListener('click',function(){files.splice(i,1);sync();render();});
        d.appendChild(img);d.appendChild(b);box.appendChild(d);});}
      function sync(){try{var dt=new DataTransfer();files.forEach(function(f){dt.items.add(f);});input.files=dt.files;}catch(e){}}
      input.addEventListener('change',function(){
        var picked=[].slice.call(input.files||[]);
        for(var i=0;i<picked.length;i++){
          if(files.length>=3){alert('You can upload up to 3 photos.');break;}
          if(picked[i].size>2*1024*1024){alert('Each photo must be 2MB or smaller: '+picked[i].name);continue;}
          if(!/^image\/(jpeg|png|webp|gif)$/.test(picked[i].type)){alert('Only JPG, PNG, WebP or GIF photos are allowed.');continue;}
          files.push(picked[i]);
        }
        sync();render();
      });})();
    </script>
  </section>
  <?php endif; ?>
  </div>

  <?php if ($related): ?>
  <?php if (!isset($slG['also_viewed']) || !empty($slG['also_viewed'])): ?><h2 class="related-title">Customers Also Viewed</h2>
  <div class="product-grid"><?php foreach ($related as $p) include __DIR__ . '/card.php'; ?></div><?php endif; ?>
  <?php if (!empty($slG['you_may_like'])): ?><h2 class="related-title">You May Also Like</h2>
  <div class="product-grid"><?php foreach (array_reverse($related) as $p) include __DIR__ . '/card.php'; ?></div><?php endif; ?>
  <?php endif; ?>
</section>
<div class="mobile-buy-bar"><span class="price"><?= money($displayPrice) ?></span><button class="btn primary" onclick="addToCart(false)">ADD TO CART</button></div>
<?= function_exists('pixel_event_html') ? pixel_event_html('viewcontent', ['value' => $displayPrice, 'content_ids' => [(string)($product['id'] ?? '')]]) : '' ?>
<script>
window.SL_PRODUCT = {
  id: <?= (int)($product['id'] ?? 0) ?>,
  currencySymbol: <?= json_encode(preg_replace('/[0-9.,\s]/', '', money(0))) ?>,
  currencyRate: <?= json_encode(function_exists('currency_rate') && function_exists('display_currency') ? currency_rate(display_currency()) : 1) ?>,
  comparePrice: <?= json_encode((float)($product['compare_price'] ?? 0)) ?>,
  variants: <?= json_encode(array_map(function ($v) {
      return ['id' => (int)$v['id'], 'o1' => $v['option1'] ?? '', 'o2' => $v['option2'] ?? '', 'o3' => $v['option3'] ?? '',
              'price' => (float)$v['price'], 'compare_price' => (float)($v['compare_price'] ?? 0),
              'stock' => (int)$v['stock'], 'sku' => $v['sku'] ?? '',
              'image' => !empty($v['image']) ? img_src($v['image']) : ''];
  }, $variants)) ?>
};
</script>
