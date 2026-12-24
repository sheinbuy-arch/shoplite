<?php
// 专辑页：元字段 / 标签颜色防御式输出
$collection = $collection ?? [];
$products = $products ?? [];
$slColTags = $collectionTags ?? ($collection['tags_list'] ?? []);
$slTagColor = function ($t) {
    $c = trim((string)($t['color'] ?? ''));
    return preg_match('/^#[0-9a-fA-F]{3,8}$/', $c) ? $c : '';
};
?>
<section class="section">
  <nav class="breadcrumb"><a href="<?= url('') ?>">Home</a> / <span><?= e($collection['title'] ?? '') ?></span></nav>
  <h1 class="page-title"><?= e($collection['title'] ?? '') ?></h1>
  <?php if (!empty($collection['description'])): ?><p class="muted collection-desc"><?= e($collection['description']) ?></p><?php endif; ?>
  <?php if (!empty($collection['image'])): ?><div class="collection-banner"><img src="<?= e(img_src($collection['image'])) ?>" alt="<?= e($collection['title'] ?? '') ?>"></div><?php endif; ?>
  <?php if (isset($metafieldsHtml)): ?><?= $metafieldsHtml ?>
  <?php elseif (function_exists('metafields_front_html') && !empty($collection['id'])): ?><?= metafields_front_html('collection', $collection['id']) ?><?php endif; ?>
  <p class="muted"><?= ($totalProducts ?? count($products)) ?> product<?= ($totalProducts ?? count($products)) === 1 ? '' : 's' ?></p>
  <?php if (!$products): ?>
    <div class="empty"><p>No products in this collection yet.</p><a class="btn primary" href="<?= url('products') ?>">Browse all products</a></div>
  <?php else: ?>
  <div class="product-grid">
    <?php foreach ($products as $p) include __DIR__ . '/card.php'; ?>
  </div>
  <?php if (!empty($pagination)) echo sl_pagination_html($pagination); ?>
  <?php endif; ?>
</section>
