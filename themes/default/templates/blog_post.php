<?php
// 博客文章：标签 / 元字段 / 评论（有变量才显示）防御式输出
$post = $post ?? [];
$more = $more ?? [];
$slTags = [];
if (!empty($post['tags_list']) && is_array($post['tags_list'])) $slTags = $post['tags_list'];
elseif (!empty($postTags) && is_array($postTags)) $slTags = $postTags;
elseif (!empty($post['tags'])) $slTags = array_map(function ($n) { return ['name' => trim($n), 'slug' => trim($n)]; }, array_filter(explode(',', $post['tags'])));
$slComments = $comments ?? null;
?>
<section class="section narrow prose">
  <nav class="breadcrumb"><a href="<?= url('') ?>">Home</a> / <a href="<?= url('blog') ?>">Blog</a> / <span><?= e($post['title'] ?? '') ?></span></nav>
  <h1 class="page-title"><?= e($post['title'] ?? '') ?></h1>
  <p class="muted"><?= e($post['author'] ?? '') ?> · <?= e(substr((string)($post['published_at'] ?? $post['created_at'] ?? ''), 0, 10)) ?><?php if (!empty($post['cat_name'])): ?> · <?= e($post['cat_name']) ?><?php endif; ?></p>
  <?php if ($slTags): ?><p class="tag-row"><?php foreach ($slTags as $t): $slColor = preg_match('/^#[0-9a-fA-F]{3,8}$/', trim((string)($t['color'] ?? ''))) ? trim($t['color']) : ''; ?><span class="tag-chip<?= $slColor ? ' tag-colored' : '' ?>"<?= $slColor ? ' style="background:' . e($slColor) . ';border-color:' . e($slColor) . ';color:#fff"' : '' ?>><?= e($t['name'] ?? '') ?></span><?php endforeach; ?></p><?php endif; ?>
  <?php if (!empty($post['cover'])): ?><div class="blog-cover"><img src="<?= e(img_src($post['cover'])) ?>" alt="<?= e($post['title'] ?? '') ?>"></div><?php endif; ?>
  <?= sl_render_text($post['body'] ?? '') ?>
  <?php if (isset($metafieldsHtml)): ?><?= $metafieldsHtml ?>
  <?php elseif (function_exists('metafields_front_html') && !empty($post['id'])): ?><?= metafields_front_html('blog', $post['id']) ?><?php endif; ?>
  <?php if (is_array($slComments) && (!isset($post['allow_comments']) || !empty($post['allow_comments']))): ?>
  <section class="reviews blog-comments"><h2>Comments</h2>
    <?php if (!$slComments): ?><p class="muted">No comments yet.</p><?php endif; ?>
    <?php foreach ($slComments as $slC): ?>
    <article class="review"><div class="review-head"><strong><?= e($slC['name'] ?? '') ?></strong>
      <span class="muted"><?= e(substr((string)($slC['created_at'] ?? ''), 0, 10)) ?></span></div>
      <p><?= e($slC['content'] ?? '') ?></p></article>
    <?php endforeach; ?>
  </section>
  <?php endif; ?>
  <?php if ($more): ?>
  <h2>More from the blog</h2>
  <div class="blog-grid">
    <?php foreach ($more as $m): ?>
    <article class="blog-card">
      <?php if (!empty($m['cover'])): ?><a href="<?= url('blog/' . ($m['slug'] ?? '')) ?>"><img src="<?= e(img_src($m['cover'])) ?>" alt="" loading="lazy"></a><?php endif; ?>
      <div class="blog-card-body"><h3><a href="<?= url('blog/' . ($m['slug'] ?? '')) ?>"><?= e($m['title'] ?? '') ?></a></h3><p><?= e($m['excerpt'] ?? '') ?></p></div>
    </article>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>
