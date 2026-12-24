<?php
// ShopLite v1.2 footer：社交链接 / 账户入口开关 / plugin bottom / custom body / tracking beacon
$slG = function_exists('global_config') ? global_config() : [];
if (isset($globalConfig) && is_array($globalConfig)) $slG = array_merge($slG, $globalConfig);
$slPageKey = function_exists('current_page_key') ? current_page_key() : 'home';
$slSocials = [
    'social_facebook' => 'Facebook', 'social_instagram' => 'Instagram', 'social_tiktok' => 'TikTok',
    'social_youtube' => 'YouTube', 'social_twitter' => 'Twitter / X', 'social_pinterest' => 'Pinterest',
];
$slHasSocial = false;
foreach ($slSocials as $slKey => $slLabel) if (!empty($slG[$slKey])) $slHasSocial = true;
?>
</main>
<footer class="site-footer">
  <div class="footer-grid">
    <div>
      <div class="logo"><?php if (!empty($slG['logo_image'])): ?><img class="logo-img" src="<?= e(img_src($slG['logo_image'])) ?>" alt="<?= e(setting('logo_text', setting('store_name'))) ?>"><?php else: ?><?= e(setting('logo_text', setting('store_name'))) ?><?php endif; ?></div>
      <p>Thoughtfully made everyday goods, shipped worldwide.</p>
      <?php if (setting('contact_email')): ?><p><a href="mailto:<?= e(setting('contact_email')) ?>"><?= e(setting('contact_email')) ?></a></p><?php endif; ?>
      <?php if ($slHasSocial): ?>
      <div class="social-links">
        <?php foreach ($slSocials as $slKey => $slLabel): if (empty($slG[$slKey])) continue; ?>
        <a class="social-link" data-social="<?= e(str_replace('social_', '', $slKey)) ?>" href="<?= e($slG[$slKey]) ?>" target="_blank" rel="noopener" aria-label="<?= e($slLabel) ?>"><?= e($slLabel) ?></a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
    <div><h4><?= e($slG['footer_shop_title'] ?? 'Shop') ?></h4>
      <?php $slShopMenu = menu_items_tree('footer_shop'); if ($slShopMenu): ?>
      <?php foreach ($slShopMenu as $item): ?>
      <a href="<?= e(menu_link_url($item)) ?>"<?= (($item['target'] ?? '_self') === '_blank') ? ' target="_blank" rel="noopener"' : '' ?>><?= e($item['label']) ?></a><?php endforeach; ?>
      <?php else: ?>
      <a href="<?= url('products') ?>">All Products</a>
      <?php foreach (db_all("SELECT * FROM categories WHERE parent_id = 0 AND (visible IS NULL OR visible = 1) ORDER BY sort, id LIMIT " . max(1, min(12, (int)($slG['footer_shop_limit'] ?? 6)))) as $c): ?>
      <a href="<?= url('products?category=' . urlencode($c['slug'])) ?>"><?= e($c['name']) ?></a><?php endforeach; ?>
      <?php endif; ?>
    </div>
    <div><h4><?= e($slG['footer_help_title'] ?? 'Help') ?></h4>
      <?php foreach (menu_items_tree('footer') as $item): ?>
      <a href="<?= e(menu_link_url($item)) ?>"<?= (($item['target'] ?? '_self') === '_blank') ? ' target="_blank" rel="noopener"' : '' ?>><?= e($item['label']) ?></a><?php endforeach; ?>
    </div>
    <div><h4><?= e($slG['footer_account_title'] ?? 'Account') ?></h4>
      <?php $slAccountMenu = menu_items_tree('footer_account'); if ($slAccountMenu): ?>
      <?php foreach ($slAccountMenu as $item): ?>
      <a href="<?= e(menu_link_url($item)) ?>"<?= (($item['target'] ?? '_self') === '_blank') ? ' target="_blank" rel="noopener"' : '' ?>><?= e($item['label']) ?></a><?php endforeach; ?>
      <?php else: ?>
      <?php if (!empty($slG['account_login_entry'])): ?>
      <a href="<?= url('account') ?>">My Orders</a>
      <a href="<?= url('login') ?>">Log in</a>
      <a href="<?= url('register') ?>">Create account</a>
      <?php endif; ?>
      <a href="<?= url('cart') ?>">Cart</a>
      <?php endif; ?>
    </div>
  </div>
  <div class="footer-bottom">© <?= date('Y') ?> <?= e(setting('store_name')) ?> · Powered by ShopLite</div>
</footer>

<!-- 购物车抽屉 -->
<div class="drawer-overlay" id="drawerOverlay" onclick="closeCart()"></div>
<aside class="cart-drawer" id="cartDrawer" aria-label="Cart">
  <div class="drawer-head"><h3>Your cart (<span id="drawerCount">0</span>)</h3>
    <button class="icon-btn" onclick="closeCart()" aria-label="Close">✕</button></div>
  <div class="free-ship" id="freeShip"></div>
  <div class="drawer-items" id="drawerItems"></div>
  <div class="drawer-foot">
    <div class="drawer-subtotal"><span>Subtotal</span><strong id="drawerSubtotal"></strong></div>
    <p class="muted">Shipping &amp; discount codes calculated at checkout.</p>
    <a class="btn primary block" href="<?= url('checkout') ?>">Checkout</a>
    <a class="btn block" href="<?= url('cart') ?>">View cart</a>
  </div>
</aside>
<div class="toast" id="toast"></div>
<?= function_exists('plugin_bottom_html') ? plugin_bottom_html() : '' ?>
<script src="<?= theme_asset('assets/app.js') ?>"></script>
<?= function_exists('custom_scripts_html') ? custom_scripts_html('body', $slPageKey) : '' ?>
<?= function_exists('tracking_beacon_html') ? tracking_beacon_html() : '' ?>
</body></html>
