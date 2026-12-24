<?php
/* 商品卡片，期望 $p（v1.2：快速加购 / 评分原价折扣开关 / 标签颜色 / 图片比例 / 卡片样式类） */
$slCardG = function_exists('global_config') ? global_config() : [];
if (isset($globalConfig) && is_array($globalConfig)) $slCardG = array_merge($slCardG, $globalConfig);
$slCardPrice = (float)($p['price'] ?? 0);
$slCardCompare = (float)($p['compare_price'] ?? 0);
$slCardOnSale = $slCardCompare > $slCardPrice && $slCardPrice > 0;
$slCardRatio = (isset($slCardG['image_ratio']) && preg_match('#^\d+/\d+$#', (string)$slCardG['image_ratio'])) ? $slCardG['image_ratio'] : '';
$slCardAuto = (($slCardG['image_ratio'] ?? '') === 'auto');
$slCardStyle = in_array($slCardG['card_style'] ?? 'default', ['default', 'bordered', 'shadow'], true) ? $slCardG['card_style'] : 'default';
$slCardTags = [];
if (!empty($p['tags_list']) && is_array($p['tags_list'])) $slCardTags = $p['tags_list'];
elseif (!empty($p['product_tags']) && is_array($p['product_tags'])) $slCardTags = $p['product_tags'];
elseif (!empty($p['id']) && function_exists('product_tags_list')) {
    try { $slCardTags = product_tags_list($p['id']); } catch (Throwable $slEx) { $slCardTags = []; }
}
if (function_exists('sl_is_system_tag')) $slCardTags = array_values(array_filter($slCardTags, function ($t) { return !sl_is_system_tag(is_array($t) ? $t : ['name' => $t]); }));
// v1.4.4 快速加购：无变体/单变体直接加默认变体，多变体进详情选规格
$slCardVariantCount = 0; $slCardDefaultVariant = 0; $slCardVariantStock = null;
if (!empty($p['id'])) {
    try {
        $slCardRow = db_one("SELECT COUNT(*) AS c, COALESCE(SUM(CASE WHEN stock > 0 THEN 1 ELSE 0 END),0) AS in_stock, MIN(CASE WHEN stock > 0 THEN id END) AS first_in_stock FROM variants WHERE product_id = ?", [$p['id']]);
        if ($slCardRow) {
            $slCardVariantCount = (int)$slCardRow['c'];
            $slCardVariantStock = (int)$slCardRow['in_stock'];
            $slCardDefaultVariant = (int)($slCardRow['first_in_stock'] ?? 0);
        }
    } catch (Throwable $slEx) { $slCardVariantCount = 2; }
}
$slCardMultiVariant = $slCardVariantCount > 1;
$slCardSoldOut = $slCardVariantCount > 0 ? ($slCardVariantStock <= 0) : ((int)($p['stock'] ?? 0) <= 0);
$slCartIcon = '<svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="20" r="1.6"/><circle cx="17" cy="20" r="1.6"/><path d="M2.5 3h2l2.6 12.4a1.5 1.5 0 0 0 1.5 1.1h8.9a1.5 1.5 0 0 0 1.5-1.2L20.5 7H6"/></svg>';
$slCardTagColor = function ($slTag) {
    $slColor = trim((string)($slTag['color'] ?? ''));
    return preg_match('/^#[0-9a-fA-F]{3,8}$/', $slColor) ? $slColor : '';
};
?>
<article class="product-card card-style-<?= e($slCardStyle) ?><?= (($slCardG['card_layout'] ?? 'standard') === 'minimal') ? ' card-minimal' : '' ?><?= $slCardRatio ? ' ratio-' . e(str_replace('/', '-', $slCardRatio)) : '' ?><?= (($slCardG['hover_effect'] ?? 'zoom') === 'none') ? ' hover-none' : ' hover-zoom' ?>">
  <a class="card-media" href="<?= url('product/' . ($p['slug'] ?? '')) ?>"<?= $slCardRatio ? ' style="aspect-ratio:' . e($slCardRatio) . '"' : ($slCardAuto ? ' style="aspect-ratio:auto"' : '') ?>>
    <img src="<?= e(img_src($p['image'] ?? product_image($p))) ?>" alt="<?= e($p['title'] ?? '') ?>" loading="lazy">
    <?php if ($slCardOnSale && !empty($slCardG['discount_badge'])): ?><span class="badge-sale">-<?= (int)round((1 - $slCardPrice / $slCardCompare) * 100) ?>%</span><?php endif; ?>
  </a>
  <?php if (!isset($slCardG['show_favorite']) || !empty($slCardG['show_favorite'])): ?><button type="button" class="fav-btn<?= is_favorite($p['id']) ? ' on' : '' ?>" data-fav="<?= (int)$p['id'] ?>" onclick="toggleFavorite(this)" aria-label="Add to favorites" title="Favorite">♥</button><?php endif; ?>
  <h3><a href="<?= url('product/' . ($p['slug'] ?? '')) ?>"><?= e($p['title'] ?? '') ?></a></h3>
  <?php if (!empty($p['subtitle'])): ?><p class="card-subtitle muted"><?= e($p['subtitle']) ?></p><?php endif; ?>
  <?php if (function_exists('badge_label_html')) { $slBadge = badge_label_html($p); if ($slBadge !== '') echo '<p class="card-badge-row">' . $slBadge . '</p>'; } ?>
  <?php if ($slCardTags && (!isset($slCardG['show_tags']) || !empty($slCardG['show_tags']))): ?>
  <p class="tag-row card-tags">
    <?php foreach (array_slice($slCardTags, 0, 3) as $slTag): $slColor = $slCardTagColor($slTag); ?>
    <a class="tag-chip<?= $slColor ? ' tag-colored' : '' ?>"<?= $slColor ? ' style="background:' . e($slColor) . ';border-color:' . e($slColor) . ';color:#fff"' : '' ?> href="<?= url('products?tag=' . urlencode($slTag['slug'] ?? $slTag['name'] ?? '')) ?>"><?= e($slTag['name'] ?? '') ?></a>
    <?php endforeach; ?>
  </p>
  <?php endif; ?>
  <?php if (!empty($slCardG['show_rating']) && setting('review_enabled', '1') === '1' && setting('review_show_rating', '1') === '1'):
      $slRs = review_stats($p['id']);
      if ($slRs['count'] > 0): ?><p class="card-rating"><span class="stars"><?= stars_html($slRs['avg']) ?></span> <?= $slRs['avg'] ?> (<?= $slRs['count'] ?>)</p><?php endif;
  endif; ?>
  <?php if (!empty($slCardG['card_save_bar']) && $slCardOnSale): ?><div class="card-save-bar">Save <?= money($slCardCompare - $slCardPrice) ?></div><?php endif; ?>
  <?php if (!empty($slCardG['card_trend_tag']) && !empty($p['trend_tag'])): ?><p class="card-meta-row">Trends #<?= e($p['trend_tag']) ?></p><?php endif; ?>
  <?php if (!empty($slCardG['card_bestseller_rank']) && function_exists('badge_label_html') && badge_label_html($p) !== ''): ?><p class="card-meta-row"><span class="hot">Bestseller</span></p><?php endif; ?>
  <?php if (!empty($slCardG['card_sold_count'])): $slSold = isset($p['sold']) ? (int)$p['sold'] : 0;
      if (!isset($p['sold']) && !empty($p['id'])) { try { $slSoldRow = db_one("SELECT COALESCE(SUM(qty),0) AS s FROM order_items WHERE product_id = ?", [$p['id']]); $slSold = (int)($slSoldRow['s'] ?? 0); } catch (Throwable $slEx) {} }
      if ($slSold > 0): ?><p class="card-meta-row"><?= $slSold ?>+ sold</p><?php endif; endif; ?>
  <?php if (!empty($slCardG['card_almost_sold_out']) && (int)($p['stock'] ?? 0) > 0 && (int)($p['stock'] ?? 0) <= 5): ?><p class="card-meta-row"><span class="hot">Almost sold out</span></p><?php endif; ?>
  <?php if (!empty($slCardG['card_fast_ship'])): ?><p class="card-meta-row">Local · Fast shipping</p><?php endif; ?>
  <div class="card-foot"><p class="price"><?= money($slCardPrice) ?>
    <?php if ($slCardOnSale && !empty($slCardG['show_compare_price'])): ?><s><?= money($slCardCompare) ?></s><?php endif; ?>
  </p>
  <?php if (!isset($slCardG['quick_add']) || !empty($slCardG['quick_add'])): ?>
    <?php if ($slCardSoldOut): ?>
    <button type="button" class="quick-add-btn is-sold-out" disabled aria-label="Sold out" title="Sold out"><?= $slCartIcon ?></button>
    <?php elseif ($slCardMultiVariant): ?>
    <a class="quick-add-btn quick-add-choose" href="<?= url('product/' . ($p['slug'] ?? '')) ?>" aria-label="Choose options" title="Choose options"><?= $slCartIcon ?></a>
    <?php else: ?>
    <button type="button" class="quick-add-btn" data-quick-add="<?= (int)$p['id'] ?>" data-variant-id="<?= $slCardDefaultVariant ?>" onclick="quickAdd(this)" aria-label="Add to cart" title="Add to cart"><?= $slCartIcon ?></button>
    <?php endif; ?>
  <?php endif; ?></div>
</article>
