<?php
$test = $test ?? [];
$variant = $variant ?? 'A';
$featured = $featured ?? [];
$v = strtolower((string)$variant) === 'b' ? 'b' : 'a';
$title = $test['title_' . $v] ?? '';
$body = $test['body_' . $v] ?? '';
$image = $test['image_' . $v] ?? '';
$slBtnTarget = $test['button_url'] ?? 'products';
$btnUrl = preg_match('#^https?://#', (string)$slBtnTarget) ? $slBtnTarget : url($slBtnTarget ?: 'products');
?>
<section class="hero landing-hero">
  <?php if ($image): ?><div class="landing-img"><img src="<?= e(img_src($image)) ?>" alt=""></div><?php endif; ?>
  <div class="hero-inner">
    <h1><?= e($title) ?></h1>
    <p><?= e($body) ?></p>
    <a class="btn primary large" href="<?= e($btnUrl) ?>"><?= e($test['button_text'] ?? 'Shop now') ?></a>
  </div>
</section>
<?php if (isset($metafieldsHtml)): ?><?= $metafieldsHtml ?><?php endif; ?>
<?php if ($featured): ?>
<section class="section">
  <div class="section-head"><h2>Featured products</h2><a href="<?= url('products') ?>">View all →</a></div>
  <div class="product-grid">
    <?php foreach ($featured as $p) include __DIR__ . '/card.php'; ?>
  </div>
</section>
<?php endif; ?>
