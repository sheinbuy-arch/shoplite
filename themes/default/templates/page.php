<?php
$page = $page ?? ['title' => '', 'body' => ''];
?>
<section class="section narrow prose<?= !empty($page['is_terms']) ? ' terms-page' : '' ?>">
  <h1 class="page-title"><?= e($page['title'] ?? '') ?></h1>
  <?= sl_render_text($page['body'] ?? '') ?>
  <?php if (isset($metafieldsHtml)): ?><?= $metafieldsHtml ?>
  <?php elseif (function_exists('metafields_front_html') && !empty($page['id'])): ?><?= metafields_front_html('page', $page['id']) ?><?php endif; ?>
</section>
