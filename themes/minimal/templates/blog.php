<?php
// 博客列表：分类封面/描述、文章标签防御式输出
$posts = $posts ?? [];
$categories = $categories ?? [];
$category = $category ?? null;
$slPostTags = function ($post) {
    if (!empty($post['tags_list']) && is_array($post['tags_list'])) return $post['tags_list'];
    if (!empty($post['tags'])) return array_map(function ($n) { return ['name' => trim($n), 'slug' => trim($n)]; }, array_filter(explode(',', $post['tags'])));
    return [];
};
?>
<section class="section">
  <h1 class="page-title">Blog<?= $category ? ' · ' . e($category['name'] ?? '') : '' ?></h1>
  <?php if ($category && !empty($category['cover'])): ?><div class="collection-banner blog-cat-cover"><img src="<?= e(img_src($category['cover'])) ?>" alt="<?= e($category['name'] ?? '') ?>"></div><?php endif; ?>
  <?php if ($category && !empty($category['description'])): ?><p class="muted"><?= e($category['description']) ?></p><?php endif; ?>
  <?php if ($categories): ?>
  <div class="chip-row">
    <a class="chip<?= !$category ? ' on' : '' ?>" href="<?= url('blog') ?>">All</a>
    <?php foreach ($categories as $c): ?>
    <a class="chip<?= $category && ($category['id'] ?? null) == ($c['id'] ?? null) ? ' on' : '' ?>" href="<?= url('blog?category=' . urlencode($c['slug'] ?? '')) ?>"><?php if (!empty($c['cover'])): ?><img class="cat-icon" src="<?= e(img_src($c['cover'])) ?>" alt="" loading="lazy"><?php endif; ?><?= e($c['name'] ?? '') ?></a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <?php if (!$posts): ?><div class="empty"><p>No articles yet.</p></div>
  <?php else: ?>
  <div class="blog-grid">
    <?php foreach ($posts as $post): ?>
    <article class="blog-card">
      <?php if (!empty($post['cover'])): ?><a href="<?= url('blog/' . ($post['slug'] ?? '')) ?>"><img src="<?= e(img_src($post['cover'])) ?>" alt="<?= e($post['title'] ?? '') ?>" loading="lazy"></a><?php endif; ?>
      <div class="blog-card-body">
        <?php if (!empty($post['cat_name'])): ?><span class="tag-chip"><?= e($post['cat_name']) ?></span><?php endif; ?>
        <?php foreach ($slPostTags($post) as $t): $slColor = preg_match('/^#[0-9a-fA-F]{3,8}$/', trim((string)($t['color'] ?? ''))) ? trim($t['color']) : ''; ?><span class="tag-chip<?= $slColor ? ' tag-colored' : '' ?>"<?= $slColor ? ' style="background:' . e($slColor) . ';border-color:' . e($slColor) . ';color:#fff"' : '' ?>><?= e($t['name'] ?? '') ?></span><?php endforeach; ?>
        <h3><a href="<?= url('blog/' . ($post['slug'] ?? '')) ?>"><?= e($post['title'] ?? '') ?></a></h3>
        <p><?= e($post['excerpt'] ?? '') ?></p>
        <span class="muted"><?= e($post['author'] ?? '') ?> · <?= e(substr((string)($post['published_at'] ?? $post['created_at'] ?? ''), 0, 10)) ?></span>
      </div>
    </article>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>
