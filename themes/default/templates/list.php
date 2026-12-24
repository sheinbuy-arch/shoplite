<?php
// 商品列表：分类图标 / 标签颜色（防御 undefined）
$products = $products ?? [];
$categories = $categories ?? [];
$category = $category ?? null;
$tag = $tag ?? null;
$allTags = $allTags ?? [];
$q = $q ?? '';
$sort = $sort ?? 'featured';
$listTitle = $listTitle ?? 'All Products';
$slTagColor = function ($t) {
    $c = trim((string)($t['color'] ?? ''));
    return preg_match('/^#[0-9a-fA-F]{3,8}$/', $c) ? $c : '';
};
$slCatIcon = function ($c) {
    if (empty($c['icon'])) return '';
    return '<img class="cat-icon" src="' . e(img_src($c['icon'])) . '" alt="" loading="lazy">';
};
?>
<section class="section">
  <nav class="breadcrumb"><a href="<?= url('') ?>">Home</a> / <span><?= e($listTitle) ?></span></nav>
  <div class="list-layout">
  <aside class="filter-side">
    <button type="button" class="btn filter-toggle" onclick="document.body.classList.remove('filters-open')">Close ✕</button>
    <details class="filter-group" data-filter-group="category" open><summary>Category</summary>
    <label><input type="radio" name="fcat" <?= !$category ? 'checked' : '' ?> onchange="location.href='<?= url('products') ?>'"> All</label>
    <?php foreach ($categories as $c): if (isset($c['visible']) && !$c['visible']) continue; ?>
    <label style="padding-left:<?= ((int)($c['parent_id'] ?? 0) ? 16 : 0) ?>px"><input type="radio" name="fcat" <?= $category && ($category['id'] ?? null) == ($c['id'] ?? null) ? 'checked' : '' ?> onchange="location.href='<?= url('products?category=' . urlencode($c['slug'] ?? '')) ?>'"> <?= e($c['name'] ?? '') ?></label>
    <?php endforeach; ?>
    </details>
    <?php
    $slOptValues = function ($names) {
        $vals = [];
        try {
            $in = implode(',', array_map(function ($n) { return "'" . $n . "'"; }, $names));
            foreach (db_all("SELECT DISTINCT v.option1 v FROM variants v JOIN products p ON p.id = v.product_id WHERE LOWER(p.option1_name) IN ($in) AND v.option1 != ''") as $r) $vals[] = $r['v'];
            foreach (db_all("SELECT DISTINCT v.option2 v FROM variants v JOIN products p ON p.id = v.product_id WHERE LOWER(p.option2_name) IN ($in) AND v.option2 != ''") as $r) if (!in_array($r['v'], $vals, true)) $vals[] = $r['v'];
        } catch (Throwable $e) {}
        return array_slice($vals, 0, 24);
    };
    $slColors = $slOptValues(['color', 'colour']);
    $slSizes = $slOptValues(['size']);
    $slColorDot = function ($name) {
        $map = ['black'=>'#222','white'=>'#fff','red'=>'#d33','blue'=>'#36c','green'=>'#3a7','pink'=>'#f2a7c3','grey'=>'#999','gray'=>'#999','yellow'=>'#ec3','brown'=>'#864','orange'=>'#e83','purple'=>'#85a','oat'=>'#d9c7a7','sage'=>'#9db29a','terracotta'=>'#c96f4a','natural'=>'#e8dcc8','olive'=>'#6b7a3f','sand'=>'#d6c29a','slate'=>'#5a6a7a','forest'=>'#2f5d3a'];
        return $map[strtolower(trim($name))] ?? '#c9c5ba';
    };
    ?>
    <?php if ($slColors): ?><details class="filter-group" data-filter-group="color"<?= !empty($_GET['color']) ? ' open data-active="1"' : '' ?>><summary>Color</summary><div class="color-dots">
      <?php foreach ($slColors as $col): ?><label><input type="checkbox" <?= (($_GET['color'] ?? '') === $col) ? 'checked' : '' ?> onchange="location.href='<?= url('products?color=' . urlencode($col)) ?>'"> <span class="color-dot" style="background:<?= e($slColorDot($col)) ?>"></span> <?= e($col) ?></label><?php endforeach; ?>
    </div></details><?php endif; ?>
    <?php if ($slSizes): ?><details class="filter-group" data-filter-group="size"<?= !empty($_GET['size']) ? ' open data-active="1"' : '' ?>><summary>Size</summary><div class="color-dots">
      <?php foreach ($slSizes as $sz): ?><label><input type="checkbox" <?= (($_GET['size'] ?? '') === $sz) ? 'checked' : '' ?> onchange="location.href='<?= url('products?size=' . urlencode($sz)) ?>'"> <?= e($sz) ?></label><?php endforeach; ?>
    </div></details><?php endif; ?>
    <?php $slSideTags = array_values(array_filter($allTags, function ($t) { return (int)($t['cnt'] ?? 0) > 0 && !(function_exists('sl_is_system_tag') && sl_is_system_tag($t)); })); ?>
    <?php if ($slSideTags): ?><details class="filter-group" data-filter-group="tags"<?= $tag ? ' open data-active="1"' : '' ?>><summary>Occasion / Tags</summary>
      <?php foreach (array_slice($slSideTags, 0, 10) as $t): ?><label><input type="checkbox" <?= $tag && ($tag['id'] ?? null) == ($t['id'] ?? null) ? 'checked' : '' ?> onchange="location.href='<?= url('products?tag=' . urlencode($t['slug'] ?? '')) ?>'"> <?= e($t['name'] ?? '') ?> <span class="muted">(<?= (int)($t['cnt'] ?? 0) ?>)</span></label><?php endforeach; ?>
      <?php if (count($slSideTags) > 10): ?><div class="filter-more" hidden>
      <?php foreach (array_slice($slSideTags, 10) as $t): ?><label><input type="checkbox" <?= $tag && ($tag['id'] ?? null) == ($t['id'] ?? null) ? 'checked' : '' ?> onchange="location.href='<?= url('products?tag=' . urlencode($t['slug'] ?? '')) ?>'"> <?= e($t['name'] ?? '') ?> <span class="muted">(<?= (int)($t['cnt'] ?? 0) ?>)</span></label><?php endforeach; ?>
      </div><button type="button" class="filter-more-btn" onclick="var m=this.previousElementSibling;var open=m.hidden;m.hidden=!open;this.textContent=open?'Show less':'Show all <?= count($slSideTags) ?> tags'">Show all <?= count($slSideTags) ?> tags</button><?php endif; ?>
    </details><?php endif; ?>
    <details class="filter-group" data-filter-group="price"<?= (!empty($_GET['min_price']) || !empty($_GET['max_price'])) ? ' open data-active="1"' : '' ?>><summary>Price</summary>
    <form method="get" action="<?= url('products') ?>" style="display:flex;gap:6px;align-items:center">
      <input name="min_price" type="number" min="0" placeholder="Min" value="<?= e($_GET['min_price'] ?? '') ?>" style="width:76px">
      <span>–</span><input name="max_price" type="number" min="0" placeholder="Max" value="<?= e($_GET['max_price'] ?? '') ?>" style="width:76px">
      <button class="btn small" type="submit">Go</button>
    </form></details>
    <details class="filter-group" data-filter-group="rating"<?= (($_GET['rating'] ?? '') === '4') ? ' open data-active="1"' : '' ?>><summary>Rating</summary>
    <label><input type="checkbox" <?= (($_GET['rating'] ?? '') === '4') ? 'checked' : '' ?> onchange="location.href='<?= url('products?rating=4') ?>'"> ★★★★ &amp; up</label></details>
    <p><a href="<?= url('products') ?>">Clear all filters</a></p>
  </aside>
  <div class="list-main">
  <h1 class="page-title"><?php if ($category) echo $slCatIcon($category); ?><?= e($listTitle) ?></h1>
  <?php if ($category && !empty($category['description'])): ?><p class="muted"><?= e($category['description']) ?></p><?php endif; ?>
  <?php if ($tag): $slColor = $slTagColor($tag); ?><p><span class="tag-chip<?= $slColor ? ' tag-colored' : '' ?>"<?= $slColor ? ' style="background:' . e($slColor) . ';border-color:' . e($slColor) . ';color:#fff"' : '' ?>><?= e($tag['name'] ?? '') ?></span> <a class="chip" href="<?= url('products') ?>">Clear tag ✕</a></p><?php endif; ?>
  <?php $slChildren = $category ? array_values(array_filter($categories, function ($c) use ($category) {
      return (int)($c['parent_id'] ?? 0) === (int)($category['id'] ?? 0) && !(isset($c['visible']) && !$c['visible']);
  })) : []; ?>
  <div class="list-toolbar">
    <?php if ($slChildren): ?>
    <div class="chip-row">
      <?php foreach ($slChildren as $c): ?>
      <a class="chip" href="<?= url('products?category=' . urlencode($c['slug'] ?? '')) ?>"><?= $slCatIcon($c) ?><?= e($c['name'] ?? '') ?></a>
      <?php endforeach; ?>
    </div>
    <?php else: ?><span class="muted list-count"><?= ($totalProducts ?? count($products)) ?> product<?= ($totalProducts ?? count($products)) === 1 ? '' : 's' ?></span><?php endif; ?>
    <form method="get" action="<?= url('products') ?>" class="sort-form">
      <?php if ($category): ?><input type="hidden" name="category" value="<?= e($category['slug'] ?? '') ?>"><?php endif; ?>
      <?php if ($q): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>
      <?php if ($tag): ?><input type="hidden" name="tag" value="<?= e($tag['slug'] ?? '') ?>"><?php endif; ?>
      <label>Sort
        <select name="sort" onchange="this.form.submit()">
          <?php foreach (['featured' => 'Recommend', 'newest' => 'Newest', 'price-asc' => 'Price: low to high', 'price-desc' => 'Price: high to low', 'title' => 'Alphabetical', 'rating' => 'Top rated', 'sales' => 'Best selling'] as $k => $v): ?>
          <option value="<?= $k ?>"<?= $sort === $k ? ' selected' : '' ?>><?= $v ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    </form>
  </div>
  <div class="list-toolbar quick-row">
    <button type="button" class="btn filter-toggle" onclick="document.body.classList.add('filters-open')">Filter</button>
    <a class="quick-chip<?= !empty($_GET['sale']) ? ' on' : '' ?>" href="<?= url('products?sale=1') ?>">Clearance Sale</a>
    <a class="quick-chip" href="<?= url('products?sort=newest') ?>">New In</a>
    <a class="quick-chip" href="<?= url('products?sort=rating') ?>">Top Rated</a>
  </div>
  <?php if (!$products): ?>
    <div class="empty"><p>No products found.</p><a class="btn primary" href="<?= url('products') ?>">Browse all products</a></div>
  <?php else: ?>
  <div class="product-grid">
    <?php $slPromoImg = trim((string)($globalConfig['list_promo_image'] ?? '')); $slPromoPos = max(1, (int)($globalConfig['list_promo_position'] ?? 6)); ?>
    <?php foreach ($products as $slIdx => $p): ?>
      <?php if ($slPromoImg !== '' && $slIdx === $slPromoPos - 1): ?><a class="grid-promo" href="<?= e(preg_match('#^https?://#', (string)($globalConfig['list_promo_link'] ?? 'products')) ? $globalConfig['list_promo_link'] : url($globalConfig['list_promo_link'] ?? 'products')) ?>"><img src="<?= e(img_src($slPromoImg)) ?>" alt="Promotion" loading="lazy"></a><?php endif; ?>
      <?php include __DIR__ . '/card.php'; ?>
    <?php endforeach; ?>
  </div>
  <?php if (!empty($pagination)) echo sl_pagination_html($pagination); ?>
  <?php endif; ?>
  </div></div>
</section>
<script>(function(){try{document.querySelectorAll('.filter-group').forEach(function(g){var k='sl_filter_'+g.getAttribute('data-filter-group');if(!g.hasAttribute('data-active')){var v=localStorage.getItem(k);if(v!==null)g.open=(v==='1');}g.addEventListener('toggle',function(){try{localStorage.setItem(k,g.open?'1':'0');}catch(e){}});});}catch(e){}})();</script>
