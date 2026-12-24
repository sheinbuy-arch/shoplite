<?php
// ShopLite v1.2 header：全局配置（Logo/favicon/公告/粘性/图标开关/货币/语言占位）+ global CSS + custom head + pixel
$navItems = function_exists('menu_items_tree') ? menu_items_tree('main') : [];
$primary = theme_setting('primary_color', '#1c1c1a');
$slG = function_exists('global_config') ? global_config() : [];
if (isset($globalConfig) && is_array($globalConfig)) $slG = array_merge($slG, $globalConfig);
$slPageKey = function_exists('current_page_key') ? current_page_key() : 'home';
$isHome = $slPageKey === 'home';
$pageTitle = $pageTitle ?? setting('store_name', 'ShopLite');
$seoDesc = $seoDesc ?? '';
$slCurrencies = [];
if (!empty($slG['show_currency_switcher']) && function_exists('currencies_list')) {
    foreach (currencies_list() as $slCur) {
        if (is_array($slCur) && !empty($slCur['code']) && !empty($slCur['enabled'])) $slCurrencies[] = $slCur;
    }
}
$slDisplayCur = function_exists('display_currency') ? display_currency() : setting('currency', 'USD');
$slBack = $_SERVER['REQUEST_URI'] ?? '/';
$slCurStyle = setting('currency_switcher_style', 'select');
// v1.3 大菜单数据：分类树三栏
$slMegaCats = [];
try {
    $slAllCats = db_all("SELECT * FROM categories WHERE COALESCE(visible,1) = 1 ORDER BY sort ASC, id ASC");
    $slByParent = [];
    foreach ($slAllCats as $c) $slByParent[(int)($c['parent_id'] ?? 0)][] = $c;
    foreach (($slByParent[0] ?? []) as $top) {
        $top['children'] = $slByParent[(int)$top['id']] ?? [];
        foreach ($top['children'] as &$ch) $ch['children'] = $slByParent[(int)$ch['id']] ?? [];
        unset($ch);
        $slMegaCats[] = $top;
    }
} catch (Throwable $e) { $slMegaCats = []; }
$slMegaCircle = function ($c) {
    $icon = trim((string)($c['icon'] ?? ''));
    $img = $icon !== '' ? '<img src="' . e(img_src($icon)) . '" alt="" loading="lazy">'
        : '<span class="mega-ph">' . e(mb_strtoupper(mb_substr($c['name'], 0, 1, 'UTF-8'), 'UTF-8')) . '</span>';
    return '<a class="mega-circle" href="' . url('products?category=' . urlencode($c['slug'])) . '">' . $img . '<span>' . e($c['name']) . '</span></a>';
};
?><!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?></title>
<?php if (!empty($seoDesc)): ?><meta name="description" content="<?= e($seoDesc) ?>"><?php endif; ?>
<?php if ($isHome && setting('home_seo_keywords')): ?><meta name="keywords" content="<?= e(setting('home_seo_keywords')) ?>"><?php endif; ?>
<?php if ($isHome && setting('home_seo_image')): ?><meta property="og:image" content="<?= e(img_src(setting('home_seo_image'))) ?>"><?php endif; ?>
<meta property="og:title" content="<?= e($pageTitle) ?>">
<?php if (!empty($slG['favicon'])): ?><link rel="icon" href="<?= e(img_src($slG['favicon'])) ?>"><?php endif; ?>
<?= function_exists('pixel_head_html') ? pixel_head_html() : '' ?>
<link rel="stylesheet" href="<?= theme_asset('assets/style.css') ?>">
<style>:root{--primary:<?= e($primary) ?>}</style>
<?php if (function_exists('global_config_css')): ?><style><?= global_config_css() ?></style><?php endif; ?>
<script>window.SL={base:<?= json_encode(base_path()) ?>,csrf:<?= json_encode(csrf_token()) ?>,pageKey:<?= json_encode($slPageKey) ?>,currency:<?= json_encode($slDisplayCur) ?>,baseCurrency:<?= json_encode(setting('currency', 'USD')) ?>};
window.SL_CART_DRAWER=<?= json_encode(setting('habit_cart_drawer', 'drawer') ?: 'drawer') ?>;window.SL.cartDrawer=window.SL_CART_DRAWER;</script>
<?= function_exists('custom_scripts_html') ? custom_scripts_html('head', $slPageKey) : '' ?>
</head><body class="page-<?= e($slPageKey) ?>">
<?= function_exists('plugin_top_html') ? plugin_top_html() : '' ?>
<?php if (setting('test_mode', '0') === '1'): ?><div class="test-mode-bar" role="status">Test mode is on — orders placed now are marked as test orders.</div><?php endif; ?>
<?php if (!empty($slG['announcement_enabled']) && setting('announcement') && !(function_exists('plugin_on') && plugin_on('marquee'))): ?><div class="announce"><?= e(setting('announcement')) ?></div><?php endif; ?>
<header class="site-header header-<?= e($slG['header_style'] ?? 'classic') ?><?= !empty($slG['sticky_header']) ? ' is-sticky' : ' not-sticky' ?>">
  <button class="icon-btn nav-toggle" aria-label="Menu" onclick="document.body.classList.toggle('nav-open')">☰</button>
  <a class="logo" href="<?= url('') ?>" aria-label="<?= e(setting('store_name')) ?>">
    <?php if (!empty($slG['logo_image'])): ?><img class="logo-img" src="<?= e(img_src($slG['logo_image'])) ?>" alt="<?= e(setting('logo_text', setting('store_name'))) ?>">
    <?php else: ?><?= e(setting('logo_text', setting('store_name'))) ?><?php endif; ?>
  </a>
  <?php if (($slG['header_style'] ?? 'classic') === 'dark-search'): ?><form class="header-search" action="<?= url('products') ?>" method="get"><input name="q" placeholder="<?= e($slG['search_placeholder'] ?? 'Search products…') ?>"><button type="submit" aria-label="Search">🔍</button></form><?php endif; ?>
  <nav class="main-nav">
    <?php foreach ($navItems as $item): ?>
      <?php $slIcon = trim((string)($item['icon'] ?? '')); $slTarget = (($item['target'] ?? '_self') === '_blank') ? ' target="_blank" rel="noopener"' : ''; ?>
      <?php if (!empty($item['children']) || (($item['dropdown_style'] ?? '') === 'mega')): ?>
      <?php $slMega = (($item['dropdown_style'] ?? '') === 'mega'); ?>
      <span class="nav-has-sub<?= $slMega ? ' mega-wrap' : '' ?>"><a href="<?= e(menu_link_url($item)) ?>"<?= $slTarget ?> aria-haspopup="true" aria-expanded="false"><?= e($item['label']) ?> <span class="nav-caret">▾</span></a>
        <?php if ($slMega && $slMegaCats): ?>
        <div class="mega-menu" role="menu"><div class="mega-cols">
          <div class="mega-left">
            <?php foreach ($slMegaCats as $i => $top): ?><a href="<?= url('products?category=' . urlencode($top['slug'])) ?>" class="mega-left-item<?= $i === 0 ? ' on' : '' ?>" data-mega="<?= $i ?>"><?= e($top['name']) ?><span>›</span></a><?php endforeach; ?>
          </div>
          <div class="mega-mid"><h4>SHOP BY CATEGORY</h4><div class="mega-circles">
            <?php foreach ($slMegaCats as $top): ?><?= $slMegaCircle($top) ?><?php endforeach; ?>
            <a class="mega-circle" href="<?= url('products') ?>"><span class="mega-ph">→</span><span>View All</span></a>
          </div></div>
          <div class="mega-right">
            <?php foreach ($slMegaCats as $i => $top): ?>
            <div class="mega-panel" data-mega-panel="<?= $i ?>"<?= $i === 0 ? '' : ' hidden' ?>>
              <?php if (!empty($top['children'])): foreach ($top['children'] as $group): ?>
              <div class="mega-group"><h4><?= e(strtoupper($group['name'])) ?></h4><div class="mega-circles">
                <?php if (!empty($group['children'])): foreach ($group['children'] as $sub): ?><?= $slMegaCircle($sub) ?><?php endforeach; else: ?><?= $slMegaCircle($group) ?><?php endif; ?>
              </div></div>
              <?php endforeach; else: ?><div class="mega-circles"><?= $slMegaCircle($top) ?></div><?php endif; ?>
            </div>
            <?php endforeach; ?>
          </div>
        </div></div>
        <?php else: ?>
        <span class="nav-sub" role="menu">
          <?php foreach ($item['children'] as $sub): ?><a href="<?= e(menu_link_url($sub)) ?>"<?= (($sub['target'] ?? '_self') === '_blank') ? ' target="_blank" rel="noopener"' : '' ?>><?= e($sub['label']) ?></a><?php endforeach; ?>
        </span>
        <?php endif; ?>
      </span>
      <?php else: ?><a href="<?= e(menu_link_url($item)) ?>"<?= $slTarget ?>><?php if ($slIcon !== ''): ?><?php if (preg_match('#^(https?://|/|assets/|uploads/)#', $slIcon)): ?><img class="nav-icon" src="<?= e(img_src($slIcon)) ?>" alt=""><?php else: ?><span class="nav-icon-text"><?= e($slIcon) ?></span><?php endif; ?><?php endif; ?><?= e($item['label']) ?></a><?php endif; ?>
    <?php endforeach; ?>
  </nav>
  <div class="header-actions">
    <?php if ($slCurrencies): ?>
      <?php if ($slCurStyle === 'buttons'): ?>
      <span class="currency-switcher currency-buttons" aria-label="Currency">
        <?php foreach ($slCurrencies as $slCur): ?><a class="currency-btn<?= $slCur['code'] === $slDisplayCur ? ' on' : '' ?>" href="<?= url('currency?code=' . urlencode($slCur['code']) . '&back=' . urlencode($slBack)) ?>"><?= e($slCur['code']) ?></a><?php endforeach; ?>
      </span>
      <?php else: ?>
      <form class="currency-switcher" method="get" action="<?= url('currency') ?>" aria-label="Currency">
        <input type="hidden" name="back" value="<?= e($slBack) ?>">
        <select name="code" aria-label="Display currency" onchange="this.form.submit()">
          <?php foreach ($slCurrencies as $slCur): ?><option value="<?= e($slCur['code']) ?>"<?= $slCur['code'] === $slDisplayCur ? ' selected' : '' ?>><?= e($slCur['code']) ?></option><?php endforeach; ?>
        </select>
      </form>
      <?php endif; ?>
    <?php endif; ?>
    <?php if (!empty($slG['show_language_switcher'])): ?>
    <span class="lang-switcher" title="Language"><button type="button" class="lang-btn on" aria-current="true">EN</button></span>
    <?php endif; ?>
    <?php if (!empty($slG['show_search'])): ?>
    <form class="search-form" action="<?= url('products') ?>" method="get">
      <input type="search" name="q" placeholder="Search products…" value="<?= e($_GET['q'] ?? '') ?>">
      <button aria-label="Search">⌕</button>
    </form>
    <?php endif; ?>
    <?php if (!empty($slG['show_account'])): ?><a class="icon-btn" href="<?= url('account') ?>" aria-label="Account">👤</a><?php endif; ?>
    <?php if (!empty($slG['show_cart'])): ?><button class="icon-btn cart-btn" aria-label="Cart" onclick="openCart()">🛒<span class="cart-count" id="cartCount"><?= cart_count() ?></span></button><?php endif; ?>
  </div>
</header>
<script>(function(){
document.querySelectorAll('.mega-left-item').forEach(function(a){['mouseenter','focus'].forEach(function(ev){a.addEventListener(ev,function(){
  var wrap=a.closest('.mega-menu');if(!wrap)return;
  wrap.querySelectorAll('.mega-left-item').forEach(function(x){x.classList.toggle('on',x===a);});
  wrap.querySelectorAll('[data-mega-panel]').forEach(function(p){p.hidden=p.dataset.megaPanel!==a.dataset.mega;});
});});});
document.addEventListener('keydown',function(e){if(e.key==='Escape'){document.querySelectorAll('.nav-has-sub.open').forEach(function(p){p.classList.remove('open');var a=p.querySelector(':scope > a');if(a){a.setAttribute('aria-expanded','false');a.focus();}});if(document.activeElement&&document.activeElement.closest('.mega-menu')){var w=document.activeElement.closest('.mega-wrap');var t=w&&w.querySelector(':scope > a');if(t)t.focus();}}});
document.querySelectorAll('.mega-wrap').forEach(function(w){var a=w.querySelector(':scope > a');if(!a)return;
 w.addEventListener('mouseenter',function(){a.setAttribute('aria-expanded','true');});
 w.addEventListener('mouseleave',function(){a.setAttribute('aria-expanded','false');});
 w.addEventListener('focusin',function(){a.setAttribute('aria-expanded','true');});
 w.addEventListener('focusout',function(){setTimeout(function(){if(!w.contains(document.activeElement))a.setAttribute('aria-expanded','false');},0);});});
document.querySelectorAll('.nav-has-sub > a').forEach(function(a){a.addEventListener('click',function(e){
  if(window.innerWidth<=900){var p=a.parentElement;if(!p.classList.contains('open')){e.preventDefault();p.classList.add('open');a.setAttribute('aria-expanded','true');}}
});});
})();</script>
<?php $f = flash(); if ($f): ?><div class="flash <?= e($f['type']) ?>"><?= e($f['msg']) ?></div><?php endif; ?>
<main>
