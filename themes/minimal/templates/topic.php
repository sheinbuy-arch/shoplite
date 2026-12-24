<?php
$topic = $topic ?? [];
$products = $products ?? [];
?>
<section class="section">
  <div class="topic-hero">
    <?php if (!empty($topic['banner'])): ?><img src="<?= e(img_src($topic['banner'])) ?>" alt="<?= e($topic['title'] ?? '') ?>"><?php endif; ?>
    <div class="topic-hero-text">
      <h1><?= e($topic['title'] ?? '') ?></h1>
      <?php if (!empty($topic['subtitle'])): ?><p><?= e($topic['subtitle']) ?></p><?php endif; ?>
      <?php if (!empty($topic['starts_at']) || !empty($topic['ends_at'])): ?>
      <p class="muted topic-dates"><?php if (!empty($topic['starts_at'])): ?>From <?= e(substr((string)$topic['starts_at'], 0, 10)) ?><?php endif; ?><?php if (!empty($topic['ends_at'])): ?> until <?= e(substr((string)$topic['ends_at'], 0, 10)) ?><?php endif; ?></p>
      <?php endif; ?>
    </div>
  </div>
  <?php if (!empty($topic['body'])): ?><div class="prose topic-body"><?= sl_render_text($topic['body']) ?></div><?php endif; ?>
  <?php if (isset($metafieldsHtml)): ?><?= $metafieldsHtml ?>
  <?php elseif (function_exists('metafields_front_html') && !empty($topic['id'])): ?><?= metafields_front_html('topic', $topic['id']) ?><?php endif; ?>
  <?php if ($products): ?>
  <div class="product-grid">
    <?php foreach ($products as $p) include __DIR__ . '/card.php'; ?>
  </div>
  <?php endif; ?>
</section>
