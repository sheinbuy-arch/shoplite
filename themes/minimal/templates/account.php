<?php
// ShopLite v1.2 账户：积分/等级/地址簿开关、注册赠分、订单查询、积分过期、地址保存表单
$mode = $mode ?? 'login';
$customer = $customer ?? null;
$orders = $orders ?? [];
$favorites = $favorites ?? [];
$errors = $errors ?? [];
$level = $level ?? 'Member';
$spent = $spent ?? 0;
$slG = function_exists('global_config') ? global_config() : [];
if (isset($globalConfig) && is_array($globalConfig)) $slG = array_merge($slG, $globalConfig);
$slPointsName = setting('points_name', 'Points') ?: 'Points';
$slPointsOn = setting('points_enabled', '1') === '1' && !empty($slG['account_points_entry']);
$slRegisterBonus = (int)setting('points_register_bonus', 0);
$slExpiryDays = (int)setting('points_expiry_days', 0);
$slLookup = $lookupOrder ?? $orderLookup ?? null;
$slLookupForm = function () use ($slG) {
    if (empty($slG['account_order_lookup'])) return;
    ?>
    <section class="box account-lookup"><h2>Track your order</h2>
      <form method="post" action="<?= url('account') ?>" class="lookup-form"><?= csrf_field() ?>
        <input type="hidden" name="action" value="order_lookup">
        <div class="grid2">
          <label>Order number<input name="order_no" required placeholder="SL2026…" value="<?= e($_POST['order_no'] ?? '') ?>"></label>
          <label>Email<input type="email" name="email" required placeholder="you@example.com" value="<?= e($_POST['email'] ?? '') ?>"></label>
        </div>
        <button class="btn" type="submit">Look up order</button>
      </form>
    </section>
    <?php
};
?>
<section class="section narrow">
  <?php foreach ($errors as $err): ?><div class="flash error"><?= e($err) ?></div><?php endforeach; ?>
  <?php if (is_array($slLookup) && !empty($slLookup['order_no'])): ?>
  <section class="box account-lookup-result"><h2>Order <?= e($slLookup['order_no']) ?></h2>
    <?php if (!empty($slLookup['note'])): ?><p>Your order note: <strong><?= e($slLookup['note']) ?></strong></p><?php endif; ?>
    <p>Status: <strong><?= e(order_status_en($slLookup['status'] ?? '')) ?></strong>
    <?php if (isset($slLookup['total'])): ?> · Total: <strong><?= money($slLookup['total']) ?></strong><?php endif; ?>
    <?php if (!empty($slLookup['tracking_no'])): ?> · Tracking: <strong><?= e($slLookup['tracking_no']) ?></strong><?php endif; ?>
    <?php if (!empty($slLookup['token'])): ?> · <a href="<?= url('order-success?no=' . urlencode($slLookup['order_no']) . '&t=' . urlencode($slLookup['token'])) ?>">View details</a><?php endif; ?></p>
  </section>
  <?php endif; ?>

  <?php if ($mode === 'orders' && $customer): ?>
    <h1 class="page-title">My account</h1>
    <p><?= e($customer['name'] ?: $customer['email']) ?> · <?= e($customer['email']) ?>
       · <a href="<?= url('logout') ?>">Log out</a></p>
    <div class="account-stats">
      <div><span>Membership</span><strong><?= e($level) ?></strong></div>
      <?php if ($slPointsOn): ?><div><span><?= e($slPointsName) ?></span><strong><?= (int)($customer['points'] ?? 0) ?></strong></div><?php endif; ?>
      <div><span>Total spent</span><strong><?= money($spent) ?></strong></div>
    </div>
    <?php if ($slPointsOn): ?>
    <section class="box account-points"><h2><?= e($slPointsName) ?></h2>
      <p>You have <strong><?= (int)($customer['points'] ?? 0) ?> <?= e($slPointsName) ?></strong>.
      Redeem at checkout: <?= (int)max(1, (float)setting('points_redeem_rate', 100)) ?> <?= e($slPointsName) ?> = <?= money_base(1) ?>,
      up to <?= e(setting('points_redeem_max_pct', 30)) ?>% of your order subtotal.</p>
      <?php if ($slExpiryDays > 0): ?><p class="muted"><?= e($slPointsName) ?> expire <?= $slExpiryDays ?> days after they are earned — use them before they lapse.</p><?php endif; ?>
      <?php if (!empty($pointsLog) && is_array($pointsLog)): ?>
      <table class="cart-table"><tr><th>Date</th><th>Change</th><th>Balance</th><th>Reason</th></tr>
        <?php foreach ($pointsLog as $slPl): ?>
        <tr><td><?= e(substr((string)($slPl['created_at'] ?? ''), 0, 10)) ?></td>
          <td><?= ((int)($slPl['change_points'] ?? 0)) > 0 ? '+' : '' ?><?= (int)($slPl['change_points'] ?? 0) ?></td>
          <td><?= (int)($slPl['balance'] ?? 0) ?></td><td><?= e($slPl['reason'] ?? '') ?></td></tr>
        <?php endforeach; ?>
      </table>
      <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if (!empty($slG['account_address_book'])): ?>
    <section class="box account-address"><h2>Address book</h2>
      <?php if (!empty($customer['address'])): ?>
      <p class="muted">Saved address: <?= e(trim(($customer['name'] ?? '') . ', ' . $customer['address'] . ', ' . ($customer['city'] ?? '') . ' ' . ($customer['province'] ?? '') . ' ' . ($customer['postcode'] ?? '') . ', ' . ($customer['country'] ?? ''))) ?></p>
      <?php endif; ?>
      <form method="post" action="<?= url('account') ?>" class="address-form"><?= csrf_field() ?>
        <input type="hidden" name="action" value="address">
        <div class="grid2">
          <label>Full name<input name="name" value="<?= e($customer['name'] ?? '') ?>" autocomplete="name"></label>
          <label>Phone<input name="phone" value="<?= e($customer['phone'] ?? '') ?>" autocomplete="tel"></label>
        </div>
        <label>Address<input name="address" value="<?= e($customer['address'] ?? '') ?>" placeholder="Street, building, apt" autocomplete="street-address"></label>
        <div class="grid2">
          <label>City<input name="city" value="<?= e($customer['city'] ?? '') ?>" autocomplete="address-level2"></label>
          <label>State / Province<input name="province" value="<?= e($customer['province'] ?? '') ?>" autocomplete="address-level1"></label>
        </div>
        <div class="grid2">
          <label>Country<input name="country" value="<?= e($customer['country'] ?? '') ?>" autocomplete="country-name"></label>
          <label>Postal code<input name="postcode" value="<?= e($customer['postcode'] ?? '') ?>" autocomplete="postal-code"></label>
        </div>
        <button class="btn primary" type="submit">Save address</button>
      </form>
    </section>
    <?php endif; ?>

    <?php if (function_exists('metafields_front_html') && !empty($customer['id'])): ?><?= metafields_front_html('customer', $customer['id']) ?><?php endif; ?>

    <?php if (!empty($favorites)): ?>
    <h2>My favorites</h2>
    <div class="product-grid">
      <?php foreach ($favorites as $p) include __DIR__ . '/card.php'; ?>
    </div>
    <?php endif; ?>
    <h2>Order history</h2>
    <?php if (!$orders): ?><div class="empty"><p>You haven't placed any orders yet.</p>
      <a class="btn primary" href="<?= url('products') ?>">Start shopping</a></div>
    <?php else: ?>
    <table class="cart-table"><tr><th>Order</th><th>Date</th><th>Status</th><th>Total</th><th></th></tr>
      <?php foreach ($orders as $o): ?>
      <tr><td><?= e($o['order_no']) ?><?php if (!empty($o['note'])): ?> <span title="Your note: <?= e($o['note']) ?>">📝</span><?php endif; ?></td><td><?= e(substr((string)($o['created_at'] ?? ''), 0, 10)) ?></td>
        <td><?= e(order_status_en($o['status'] ?? '')) ?></td><td><?= money($o['total'] ?? 0) ?></td>
        <td><?php if (!empty($o['token'])): ?><a href="<?= url('order-success?no=' . urlencode($o['order_no']) . '&t=' . urlencode($o['token'])) ?>">View</a><?php endif; ?></td></tr>
      <?php endforeach; ?>
    </table>
    <?php endif; ?>
    <?php $slLookupForm(); ?>
  <?php else: ?>
    <div class="login-wrap">
    <?php $slAuthStep = $authStep ?? 'email'; $slAuthEmail = $authEmail ?? ''; ?>
    <?php if ($mode === 'forgot'): ?>
    <h1 class="page-title">Forgot password</h1>
    <p class="muted">Enter your account email and we will send a reset link (valid for 1 hour).</p>
    <?php if (!empty($notice)): ?><div class="flash"><?= e($notice) ?></div><?php endif; ?>
    <form method="post" class="auth-form"><?= csrf_field() ?>
      <label>Email<input type="email" name="email" required autocomplete="email" value="<?= e($slAuthEmail) ?>"></label>
      <button class="login-continue" type="submit">Send reset link</button>
    </form>
    <p class="center muted"><a href="<?= url('login') ?>">Back to sign in</a></p>
    <?php elseif ($mode === 'reset'): ?>
    <h1 class="page-title">Reset password</h1>
    <form method="post" class="auth-form"><?= csrf_field() ?>
      <input type="hidden" name="token" value="<?= e($resetToken ?? '') ?>">
      <label>New password<input type="password" name="password" required autocomplete="new-password" minlength="6"></label>
      <button class="login-continue" type="submit">Set new password</button>
    </form>
    <p class="center muted"><a href="<?= url('forgot-password') ?>">Request a new reset link</a></p>
    <?php else: ?>
    <h1 class="page-title">Sign In / Register</h1>
    <p class="muted">🔒 Your data is protected — we never share your personal information.</p>
    <?php if (!isset($globalConfig['login_benefits']) || !empty($globalConfig['login_benefits'])): ?>
    <div class="login-benefits"><div>🎁<br><strong>Get 30% Off</strong><br>First Order</div><div>🚚<br><strong>Free Shipping</strong><br>*Conditions Apply</div><div>↩️<br><strong>Free Returns</strong><br>*Conditions Apply</div></div>
    <?php endif; ?>
    <?php if ($slAuthStep === 'password' && $mode === 'register' && $slPointsOn && $slRegisterBonus > 0): ?>
    <p class="points-bonus-hint">🎁 Create an account and get <strong><?= $slRegisterBonus ?> <?= e($slPointsName) ?></strong> welcome bonus<?php if ($slExpiryDays > 0): ?> (valid for <?= $slExpiryDays ?> days)<?php endif; ?>.</p>
    <?php endif; ?>
    <?php if ($slAuthStep !== 'password'): ?>
    <form method="post" class="auth-form"><?= csrf_field() ?>
      <input type="hidden" name="step" value="email">
      <label>Mobile number or email address:<input type="text" name="email" required autocomplete="email" value="<?= e($slAuthEmail) ?>" placeholder="you@example.com"></label>
      <button class="login-continue" type="submit">CONTINUE</button>
      <p class="muted" style="font-size:13px">New here? Continue with your email to create an account. Phone sign-in is available once SMS service is configured by the store.</p>
    </form>
    <?php else: ?>
    <form method="post" class="auth-form"><?= csrf_field() ?>
      <p class="muted"><?= $mode === 'register' ? 'Create your account for' : 'Welcome back,' ?> <strong><?= e($slAuthEmail) ?></strong> · <a href="<?= url('login') ?>">Use a different email</a></p>
      <input type="hidden" name="email" value="<?= e($slAuthEmail) ?>">
      <input type="hidden" name="auth_action" value="<?= e($mode === 'register' ? 'register' : 'login') ?>">
      <?php if ($mode === 'register'): ?><label>Name<input name="name" autocomplete="name"></label><?php endif; ?>
      <label><?= $mode === 'register' ? 'Create password' : 'Password' ?><input type="password" name="password" required autocomplete="<?= $mode === 'register' ? 'new-password' : 'current-password' ?>"></label>
      <button class="login-continue" type="submit"><?= $mode === 'register' ? 'CREATE ACCOUNT' : 'SIGN IN' ?></button>
    </form>
    <?php endif; ?>
    <?php if (!empty($slG['account_login_entry'])): ?>
    <p class="center muted"><a href="<?= url('forgot-password') ?>">Can't access your account?</a></p>
    <?php endif; ?>
    <?php endif; ?>
    <?php $slLookupForm(); ?>
  <?php endif; ?>
</section>
