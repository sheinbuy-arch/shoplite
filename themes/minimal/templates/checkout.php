<?php
// ShopLite v1.4.2 结账页按参考页结构对齐：两栏57/43、左Logo居中+步骤、优惠码卡片、摘要框、支付单选容器、Billing Address、政策链接；多步 Information/Shipping/Payment；配色柔和主色紫。保留：优惠码横幅/积分/逐行明细/条款/三步事件/弃单全字段/地址格式
$items = $items ?? [];
$calc = $calc ?? [];
$errors = $errors ?? [];
$old = $old ?? [];
$customer = $customer ?? null;
$paymentMethods = $paymentMethods ?? [];
$couponCode = $couponCode ?? '';
$couponError = $couponError ?? ($calc['coupon_error'] ?? null);
$shipping = $shipping ?? ($calc['shipping_options'] ?? []);
$shipMethod = $shipMethod ?? ($calc['shipping_method'] ?? 'standard');
$subtotal = $subtotal ?? ($calc['subtotal'] ?? 0);
$discount = $discount ?? ($calc['coupon_discount'] ?? 0);
$total = $total ?? ($calc['total'] ?? 0);
$slG = function_exists('global_config') ? global_config() : [];
if (isset($globalConfig) && is_array($globalConfig)) $slG = array_merge($slG, $globalConfig);
$slCalc = function ($k, $d = 0) use ($calc) { return $calc[$k] ?? $d; };
$slOld = function ($k) use ($old, $customer) {
    if (isset($old[$k]) && $old[$k] !== '') return $old[$k];
    if (is_array($customer) && isset($customer[$k])) return $customer[$k];
    return $old[$k] ?? '';
};
$slBaseCur = setting('currency', 'USD');
$slDisplayCur = function_exists('display_currency') ? display_currency() : $slBaseCur;

// 优惠码横幅：优先控制器 couponBanner（数组/字符串），否则读设置
$slBanner = ['enabled' => setting('coupon_banner_enabled', '0') === '1',
             'text' => setting('coupon_banner_text', 'Have a discount code? Enter it below.'),
             'bg' => setting('coupon_banner_bg', '#f3efff'), 'color' => setting('coupon_banner_color', '#3b2a7a'),
             'position' => setting('coupon_banner_position', 'top')];
if (isset($couponBanner)) {
    if (is_array($couponBanner)) $slBanner = array_merge($slBanner, $couponBanner);
    elseif (is_string($couponBanner) && trim($couponBanner) !== '') { $slBanner['enabled'] = true; $slBanner['text'] = $couponBanner; }
    elseif ($couponBanner === false) $slBanner['enabled'] = false;
}
if (!in_array($slBanner['position'] ?? 'top', ['top', 'summary'], true)) $slBanner['position'] = 'top';
$slHex = function ($c, $d) { return preg_match('/^#[0-9a-fA-F]{3,8}$/', trim((string)$c)) ? trim((string)$c) : $d; };
$slBannerHtml = function () use ($slBanner, $slHex) {
    if (empty($slBanner['enabled']) || trim((string)($slBanner['text'] ?? '')) === '') return '';
    return '<div class="coupon-banner" style="background:' . e($slHex($slBanner['bg'] ?? '', '#f3efff'))
        . ';color:' . e($slHex($slBanner['color'] ?? '', '#3b2a7a')) . '">' . e($slBanner['text']) . '</div>';
};

// 积分
$slPointsOn = setting('points_enabled', '1') === '1';
$slPointsName = setting('points_name', 'Points') ?: 'Points';
$slPointsBalance = isset($pointsBalance) ? (int)$pointsBalance : (int)($customer['points'] ?? 0);
$slPointsRate = max(1, (float)setting('points_redeem_rate', 100));
$slPointsMaxPct = max(0, min(100, (float)setting('points_redeem_max_pct', 30)));
$slPointsMax = min($slPointsBalance, (int)floor((float)$subtotal * $slPointsMaxPct / 100 * $slPointsRate));
$slPointsValue = isset($old['points']) ? (int)$old['points'] : (int)$slCalc('points_used', 0);

$slSimpleAddress = setting('habit_address_format', 'standard') === 'simple';
$slTermsText = trim((string)setting('terms_text', ''));
$slTermsCheckbox = trim((string)setting('terms_checkbox_text', 'I agree to the Terms of Service')) ?: 'I agree to the Terms of Service';
$slAgreeTerms = setting('habit_agree_terms', '0') === '1';
$slSelectedPay = $old['payment_method'] ?? ($paymentMethods[0]['code'] ?? '');
$slUtm = [
    'source' => $_SESSION['utm_source'] ?? ($_GET['utm_source'] ?? 'storefront'),
    'utm_source' => $_SESSION['utm_source'] ?? ($_GET['utm_source'] ?? ''),
    'utm_medium' => $_SESSION['utm_medium'] ?? ($_GET['utm_medium'] ?? ''),
    'utm_campaign' => $_SESSION['utm_campaign'] ?? ($_GET['utm_campaign'] ?? ''),
];
// v1.4.1 展示辅助
$slTotalQty = 0; foreach ($items as $slI) $slTotalQty += (int)($slI['qty'] ?? 1);
$slWeight = isset($calc['weight']) ? (float)$calc['weight'] : 0;
$slDiscountAll = round((float)$discount + (float)$slCalc('promo_discount') + (float)$slCalc('bundle_discount') + (float)$slCalc('points_discount'), 2);
$slCouponHelp = trim((string)setting('checkout_coupon_help', 'Copy a code or tap Apply on a card. One code per order; some codes need a minimum order amount.'));
$slShipLabel = $shipping[$shipMethod]['label'] ?? $shipMethod;
$slAddrLine = trim(implode(', ', array_filter([$slOld('address'), $slOld('city'), $slOld('province'), $slOld('postcode'), $slOld('country')])));
$slCouponLabel = function ($ac) {
    if (($ac['type'] ?? '') === 'free_shipping') return 'Free shipping';
    if (($ac['type'] ?? '') === 'percent') return rtrim(rtrim(number_format((float)$ac['value'], 2), '0'), '.') . '% OFF';
    return money_base($ac['value']) . ' OFF';
};
$slPayBadge = function ($code) {
    return ['paypal' => 'PayPal', 'stripe' => 'Card', 'stripe_wallet' => 'Apple / Google Pay', 'bank' => 'Bank'][$code] ?? 'Pay';
};


// v1.4.2 多步与柔和配色
$slStep = in_array($checkoutStep ?? '', ['information', 'shipping', 'payment'], true) ? $checkoutStep : 'information';
$slAccent = trim((string)($slG['color_primary'] ?? ''));
if ($slAccent === '' && function_exists('theme_setting')) $slAccent = trim((string)theme_setting('primary_color', ''));
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $slAccent)) $slAccent = '#6c4cf1';
else {
    $slRgb = [hexdec(substr($slAccent,1,2)), hexdec(substr($slAccent,3,2)), hexdec(substr($slAccent,5,2))];
    // 主色近黑/灰时改用店铺紫，避免全黑刺眼
    if (max($slRgb) - min($slRgb) < 24 && array_sum($slRgb) / 3 < 90) $slAccent = '#6c4cf1';
}
$slBillingSame = ($old['billing_same'] ?? 'same') !== 'different';
$slStepBtn = function ($step, $label) use ($slStep) {
    if ($slStep === $step) return '<strong aria-current="step">' . $label . '</strong>';
    $act = $step === 'information' ? 'back_information' : 'back_shipping';
    return '<button type="submit" class="step-link" name="action" value="' . $act . '" formnovalidate>' . $label . '</button>';
};
?>

<section class="checkout-shell" style="--co-accent:<?= e($slAccent) ?>">
  <form method="post" class="checkout-layout" id="checkoutForm"><?= csrf_field() ?>
    <input type="hidden" name="checkout_step" value="<?= e($slStep) ?>">
    <div class="checkout-main">
      <div class="checkout-logo">
        <a href="<?= url('') ?>" aria-label="<?= e(setting('store_name')) ?>">
        <?php if (!empty($slG['logo_image'])): ?><img src="<?= e(img_src($slG['logo_image'])) ?>" alt="<?= e(setting('logo_text', setting('store_name'))) ?>">
        <?php else: ?><?= e(setting('logo_text', setting('store_name'))) ?><?php endif; ?></a>
      </div>
      <nav class="checkout-steps" aria-label="Checkout steps">
        <a href="<?= url('cart') ?>">Cart</a><span aria-hidden="true">›</span>
        <?= $slStepBtn('information', 'Information') ?><span aria-hidden="true">›</span>
        <?= $slStepBtn('shipping', 'Shipping') ?><span aria-hidden="true">›</span>
        <?php if ($slStep === 'payment'): ?><strong aria-current="step">Payment</strong><?php else: ?><span class="step-todo">Payment</span><?php endif; ?>
      </nav>
      <details class="checkout-mobile-summary">
        <summary><span>Order summary · <?= $slTotalQty ?> item<?= $slTotalQty === 1 ? '' : 's' ?></span><strong><?= money($total) ?></strong></summary>
        <div class="cms-body">
          <?php foreach ($items as $i): ?>
          <div class="summary-item"><span class="summary-thumb"><img src="<?= e(img_src($i['image'] ?? 'assets/demo/placeholder.svg')) ?>" alt=""><b><?= (int)($i['qty'] ?? 1) ?></b></span>
            <div><span><?= e($i['product']['title'] ?? $i['title'] ?? '') ?></span>
            <?php if (!empty($i['variant_label'])): ?><small><?= e($i['variant_label']) ?></small><?php endif; ?></div>
            <strong><?= money($i['line_total'] ?? 0) ?></strong></div>
          <?php endforeach; ?>
          <dl class="totals"><dt>Subtotal</dt><dd><?= money($subtotal) ?></dd>
          <?php if ($slDiscountAll > 0): ?><dt>Discount</dt><dd>-<?= money($slDiscountAll) ?></dd><?php endif; ?>
          <dt>Shipping Cost</dt><dd><?= (float)$slCalc('shipping') > 0 ? money($slCalc('shipping')) : 'Free' ?></dd>
          <dt class="grand">Total Price</dt><dd class="grand"><?= money($total) ?></dd></dl>
        </div>
      </details>
      <?php if (($slBanner['position'] ?? 'top') === 'top') echo $slBannerHtml(); ?>
      <?php foreach ($errors as $err): ?><div class="flash error"><?= e($err) ?></div><?php endforeach; ?>
      <?php if ($couponError): ?><div class="flash error"><?= e($couponError) ?></div><?php endif; ?>
      <?php if (!empty($calc['tag_limited_out'])): ?><div class="flash error">Some items in your cart cannot be shipped to the selected zone.</div><?php endif; ?>

      <?php if ($slStep === 'information'): ?>
      <section class="box" id="checkout-contact"><h2>Contact</h2>
        <label>Email<input type="email" name="email" required value="<?= e($slOld('email')) ?>" placeholder="you@example.com" autocomplete="email"></label>
        <label>Phone<?= setting('habit_phone_required', '0') === '1' ? '' : ' (optional)' ?><input name="phone" <?= setting('habit_phone_required', '0') === '1' ? 'required' : '' ?> value="<?= e($slOld('phone')) ?>" autocomplete="tel"></label>
      </section>
      <section class="box" id="checkout-address"><h2>Shipping address</h2>
        <label>Full name<input name="name" required value="<?= e($slOld('name')) ?>" autocomplete="name"></label>
        <label>Address<input name="address" required value="<?= e($slOld('address')) ?>" placeholder="Street, building, apt" autocomplete="street-address"></label>
        <?php if ($slSimpleAddress): ?>
        <div class="grid2">
          <label>City<input name="city" required value="<?= e($slOld('city')) ?>" autocomplete="address-level2"></label>
          <label>Country<input name="country" required value="<?= e($slOld('country')) ?>" placeholder="United States" autocomplete="country-name"></label>
        </div>
        <input type="hidden" name="province" value="<?= e($slOld('province')) ?>">
        <input type="hidden" name="postcode" value="<?= e($slOld('postcode')) ?>">
        <?php else: ?>
        <div class="grid2">
          <label>City<input name="city" required value="<?= e($slOld('city')) ?>" autocomplete="address-level2"></label>
          <label>State / Province<input name="province" value="<?= e($slOld('province')) ?>" autocomplete="address-level1"></label>
        </div>
        <div class="grid2">
          <label>Country<input name="country" required value="<?= e($slOld('country')) ?>" placeholder="United States" autocomplete="country-name"></label>
          <label>Postal code<input name="postcode" value="<?= e($slOld('postcode')) ?>" autocomplete="postal-code"></label>
        </div>
        <?php endif; ?>
        <?php if (setting('habit_order_note', '1') === '1'): ?>
        <label>Order note (optional)<textarea name="note" rows="2" maxlength="500" placeholder="Anything we should know about your order?"><?= e($old['note'] ?? '') ?></textarea></label>
        <?php endif; ?>
      </section>
      <div class="checkout-nav">
        <a class="return-link" href="<?= url('cart') ?>">‹ Return to cart</a>
        <button class="btn primary checkout-continue" type="submit" name="action" value="to_shipping">Continue to shipping</button>
      </div>
      <?php else: ?>
      <?php foreach (['email','phone','name','address','city','province','country','postcode','note'] as $slF): ?>
      <input type="hidden" name="<?= $slF ?>" value="<?= e($old[$slF] ?? $slOld($slF)) ?>">
      <?php endforeach; ?>
      <?php endif; ?>

      <?php if ($slStep === 'shipping'): ?>
      <section class="box checkout-review" aria-label="Contact and delivery summary">
        <div class="review-row"><span>Email</span><p><?= e($slOld('email') ?: 'Not provided yet') ?></p>
          <button type="submit" class="change-link" name="action" value="back_information" formnovalidate>Change</button></div>
        <div class="review-row"><span>Ship to</span><p><?= e($slAddrLine ?: 'Add your shipping address') ?></p>
          <button type="submit" class="change-link" name="action" value="back_information" formnovalidate>Change</button></div>
      </section>
      <section class="box" id="checkout-shipping-method"><h2>Shipping method<?= !empty($calc['zone_name']) ? ' <span class="muted">(' . e($calc['zone_name']) . ')</span>' : '' ?></h2>
        <div class="radio-stack">
        <?php foreach ($shipping as $key => $opt): ?>
        <label class="radio-row"><input type="radio" name="shipping_method" value="<?= e($key) ?>"
          <?= $shipMethod === $key ? 'checked' : '' ?> data-recalc data-step="shipping">
          <span><?= e($opt['label'] ?? $key) ?></span><strong><?= ($opt['fee'] ?? 0) > 0 ? money($opt['fee']) : 'Free' ?></strong></label>
        <?php endforeach; ?>
        </div>
        <?php if ((float)$slCalc('shipping_discount') > 0): ?><p class="coupon-ok">✓ <?= e($slCalc('shipping_promo_name', 'Shipping discount')) ?>: -<?= money($slCalc('shipping_discount')) ?></p><?php endif; ?>
      </section>
      <?php if (setting('habit_tip', '0') === '1'): ?>
      <section class="box"><h2>Add a tip</h2>
        <div class="tip-row">
          <?php foreach ([0, 5, 10, 15] as $pct): ?>
          <label class="radio-row tip-option"><input type="radio" name="tip_pct" value="<?= $pct ?>"
            <?= (float)$slCalc('tip_pct') === (float)$pct ? 'checked' : '' ?> data-recalc>
            <span><?= $pct === 0 ? 'No tip' : $pct . '%' ?></span></label>
          <?php endforeach; ?>
        </div>
      </section>
      <?php endif; ?>
      <div class="checkout-nav">
        <button type="submit" class="return-link" name="action" value="back_information" formnovalidate>‹ Return to information</button>
        <button class="btn primary checkout-continue" type="submit" name="action" value="to_payment">Continue to payment</button>
      </div>
      <?php else: ?>
      <input type="hidden" name="shipping_method" value="<?= e($shipMethod) ?>">
      <?php if (isset($old['tip_pct'])): ?><input type="hidden" name="tip_pct" value="<?= e($old['tip_pct']) ?>"><?php endif; ?>
      <?php endif; ?>

      <?php if ($slStep === 'payment'): ?>
      <?php if (!empty($availableCoupons)): ?>
      <section class="box coupon-cards-box" aria-label="Available discount codes">
        <div class="coupon-cards-head"><h2>Discount codes</h2><span>Tap Apply to use one on this order</span></div>
        <div class="coupon-cards">
          <?php foreach ($availableCoupons as $ac): $slApplied = $couponCode !== '' && strcasecmp($couponCode, $ac['code']) === 0; ?>
          <article class="coupon-card<?= $slApplied ? ' applied' : '' ?>">
            <div class="coupon-card-main"><strong><?= e($slCouponLabel($ac)) ?></strong>
              <span><?= !empty($ac['name']) ? e($ac['name']) : 'Discount code' ?></span>
              <small><?= (float)($ac['min_amount'] ?? 0) > 0 ? 'Order amount: ' . money_base($ac['min_amount']) . ' +' : 'No minimum order amount' ?></small></div>
            <div class="coupon-card-code"><code><?= e($ac['code']) ?></code>
              <button type="button" class="coupon-copy" data-copy="<?= e($ac['code']) ?>" aria-label="Copy code <?= e($ac['code']) ?>">Copy</button>
              <button type="submit" class="coupon-apply" name="action" value="apply" formnovalidate data-apply-code="<?= e($ac['code']) ?>"><?= $slApplied ? 'Applied ✓' : 'Apply' ?></button></div>
          </article>
          <?php endforeach; ?>
        </div>
        <?php if ($slCouponHelp !== ''): ?><details class="coupon-how"><summary>How to Use</summary><p><?= e($slCouponHelp) ?></p></details><?php endif; ?>
      </section>
      <?php endif; ?>
      <section class="box checkout-review" aria-label="Contact and delivery summary">
        <div class="review-row"><span>Email</span><p><?= e($slOld('email') ?: 'Not provided yet') ?></p>
          <button type="submit" class="change-link" name="action" value="back_information" formnovalidate>Change</button></div>
        <div class="review-row"><span>Ship to</span><p><?= e($slAddrLine ?: 'Add your shipping address') ?></p>
          <button type="submit" class="change-link" name="action" value="back_information" formnovalidate>Change</button></div>
        <div class="review-row"><span>Method</span><p><?= e($slShipLabel) ?> · <?= (float)$slCalc('shipping') > 0 ? money($slCalc('shipping')) : 'Free' ?></p>
          <button type="submit" class="change-link" name="action" value="back_shipping" formnovalidate>Change</button></div>
      </section>
      <section class="payment-box" id="checkout-payment"><h2>Payment Method</h2>
        <p class="muted payment-sub"><?= e(setting('checkout_payment_subtitle', 'Secure and Reliable Checkout.') ?: 'Secure and Reliable Checkout.') ?></p>
        <?php if (!$paymentMethods): ?>
        <p class="muted">No payment methods are available right now. Please contact us to complete your order.</p>
        <?php endif; ?>
        <div class="radio-stack pay-stack">
        <?php foreach ($paymentMethods as $pm): ?>
        <?php
          $slPmCfg = $pm['config'] ?? [];
          if (is_string($slPmCfg)) $slPmCfg = json_decode($slPmCfg, true) ?: [];
          $slMerchant = $slPmCfg['merchant_email'] ?? (($pm['code'] ?? '') === 'paypal' ? setting('paypal_email') : '');
        ?>
        <div class="pay-card<?= $slSelectedPay === ($pm['code'] ?? '') ? ' selected' : '' ?>">
        <label class="radio-row pay-head"><input type="radio" name="payment_method" value="<?= e($pm['code'] ?? '') ?>"
          <?= $slSelectedPay === ($pm['code'] ?? '') ? 'checked' : '' ?> data-step="payment">
          <span><?= e($pm['name'] ?? $pm['code'] ?? '') ?></span>
          <em class="pay-badge"><?= e($slPayBadge($pm['code'] ?? '')) ?></em></label>
        <div class="pay-expand">
        <?php if (!empty($pm['instructions'])): ?><div class="pay-note"><?= sl_render_text($pm['instructions']) ?></div><?php endif; ?>
        <?php if ($slMerchant): ?>
        <div class="pay-note"><p>Send payment to <strong><?= e($slMerchant) ?></strong> with your order number as the reference.</p></div>
        <?php endif; ?>
        <?php if (!empty($slPmCfg['account_name']) || !empty($slPmCfg['bank_name']) || !empty($slPmCfg['account_no'])): ?>
        <div class="pay-note">
          <?php if (!empty($slPmCfg['account_name'])): ?><p>Account name: <strong><?= e($slPmCfg['account_name']) ?></strong></p><?php endif; ?>
          <?php if (!empty($slPmCfg['bank_name'])): ?><p>Bank: <strong><?= e($slPmCfg['bank_name']) ?></strong></p><?php endif; ?>
          <?php if (!empty($slPmCfg['account_no'])): ?><p>Account / IBAN: <strong><?= e($slPmCfg['account_no']) ?></strong></p><?php endif; ?>
          <?php if (!empty($slPmCfg['swift'])): ?><p>SWIFT / BIC: <strong><?= e($slPmCfg['swift']) ?></strong></p><?php endif; ?>
        </div>
        <?php endif; ?>
        <?php if (empty($pm['instructions']) && !$slMerchant && empty($slPmCfg['account_name']) && empty($slPmCfg['bank_name']) && empty($slPmCfg['account_no'])): ?><div class="pay-note"><p>After clicking “Continue to Payment”, follow the payment instructions shown on the confirmation page and use your order number as the reference. Payment is completed manually — we never charge you automatically.</p></div><?php endif; ?>
        </div></div>
        <?php endforeach; ?>
        </div>
      </section>
      <section class="billing-box"><h2>Billing Address</h2>
        <div class="radio-stack">
          <label class="radio-row"><input type="radio" name="billing_same" value="same"<?= $slBillingSame ? ' checked' : '' ?>>
            <span>Same as shipping address</span></label>
          <label class="radio-row"><input type="radio" name="billing_same" value="different"<?= $slBillingSame ? '' : ' checked' ?>>
            <span>Use a different billing address</span></label>
        </div>
        <div class="billing-fields" id="billingFields"<?= $slBillingSame ? ' hidden' : '' ?>>
          <label>Full name<input name="billing_name" value="<?= e($old['billing_name'] ?? '') ?>" autocomplete="billing name"></label>
          <label>Address<input name="billing_address" value="<?= e($old['billing_address'] ?? '') ?>" placeholder="Street, building, apt" autocomplete="billing street-address"></label>
          <div class="grid2">
            <label>City<input name="billing_city" value="<?= e($old['billing_city'] ?? '') ?>" autocomplete="billing address-level2"></label>
            <label>State / Province<input name="billing_province" value="<?= e($old['billing_province'] ?? '') ?>" autocomplete="billing address-level1"></label>
          </div>
          <div class="grid2">
            <label>Country<input name="billing_country" value="<?= e($old['billing_country'] ?? '') ?>" placeholder="United States" autocomplete="billing country-name"></label>
            <label>Postal code<input name="billing_postcode" value="<?= e($old['billing_postcode'] ?? '') ?>" autocomplete="billing postal-code"></label>
          </div>
          <label>Phone (optional)<input name="billing_phone" value="<?= e($old['billing_phone'] ?? '') ?>" autocomplete="billing tel"></label>
        </div>
      </section>
      <?php if ($slTermsText !== ''): ?>
      <details class="terms-box"><summary>Terms of Service</summary><div class="terms-body"><?= sl_render_text($slTermsText) ?></div></details>
      <?php endif; ?>
      <?php if ($slAgreeTerms): ?>
      <label class="check agree-row"><input type="checkbox" name="agree_terms" value="1" required<?= !empty($old['agree_terms']) ? ' checked' : '' ?>>
        <?= e($slTermsCheckbox) ?><?php if ($slTermsText === ''): ?> (<a href="<?= url('page/terms') ?>" target="_blank">read terms</a>)<?php endif; ?></label>
      <?php endif; ?>
      <div class="checkout-nav">
        <button type="submit" class="return-link" name="action" value="back_shipping" formnovalidate>‹ Return to shipping</button>
        <button class="btn primary checkout-continue" type="submit" name="action" value="place" id="placeOrderBtn"<?= $paymentMethods ? '' : ' disabled' ?>>Continue to Payment</button>
      </div>
      <?php endif; ?>
      <nav class="checkout-policies" aria-label="Store policies">
        <a href="<?= url('page/terms') ?>">Terms of Service</a>
        <a href="<?= url('page/shipping') ?>">Shipping Policy</a>
        <a href="<?= url('page/returns') ?>">Return &amp; Exchange</a>
        <a href="<?= url('page/privacy') ?>">Privacy Policy</a>
      </nav>
    </div>
    <aside class="checkout-side">
      <?php if (($slBanner['position'] ?? 'top') === 'summary') echo $slBannerHtml(); ?>
      <div class="summary-inner">
        <?php foreach ($items as $i): ?>
        <div class="summary-item"><span class="summary-thumb"><img src="<?= e(img_src($i['image'] ?? 'assets/demo/placeholder.svg')) ?>" alt=""><b><?= (int)($i['qty'] ?? 1) ?></b></span>
          <div><span><?= e($i['product']['title'] ?? $i['title'] ?? '') ?></span>
          <?php if (!empty($i['variant_label'])): ?><small><?= e($i['variant_label']) ?></small><?php endif; ?></div>
          <strong><?= money($i['line_total'] ?? 0) ?></strong></div>
        <?php endforeach; ?>
        <?php if (!empty($calc['gift'])): ?>
        <div class="summary-item gift-item"><span class="summary-thumb"><img src="<?= e(img_src(product_image($calc['gift']))) ?>" alt=""><b>1</b></span>
          <div><span><?= e($calc['gift']['title']) ?></span><?= gift_badge_html() ?></div>
          <strong><?= money(0) ?></strong></div>
        <?php endif; ?>
        <div class="coupon-row">
          <input name="coupon" id="couponInput" value="<?= e($couponCode) ?>" placeholder="Coupon Code" aria-label="Coupon Code">
          <button class="coupon-apply-btn" type="submit" name="action" value="apply" formnovalidate>APPLY</button>
        </div>
        <?php if ((float)$discount > 0): ?><p class="coupon-ok">✓ Code <?= e($couponCode) ?> applied: -<?= money($discount) ?></p><?php endif; ?>
        <?php if (!empty($calc['coupon_free_shipping'])): ?><p class="coupon-ok">✓ Code <?= e($couponCode) ?> includes free shipping</p><?php endif; ?>
        <?php if ($slPointsOn): ?>
        <div class="points-box">
          <?php if ($customer || $slPointsBalance > 0): ?>
          <label><?= e($slPointsName) ?> to redeem
            <span class="muted">(balance <?= $slPointsBalance ?>, max <?= $slPointsMax ?> · <?= (int)$slPointsRate ?> <?= e($slPointsName) ?> = <?= money_base(1) ?>)</span>
            <span class="points-row">
              <input type="number" name="points" id="pointsInput" min="0" max="<?= $slPointsMax ?>" step="1" value="<?= $slPointsValue ?>">
              <button class="coupon-apply-btn" type="submit" name="action" value="apply" formnovalidate>Apply</button>
            </span>
          </label>
          <input type="hidden" name="points_used" id="pointsUsedField" value="<?= $slPointsValue ?>">
          <?php if ((float)$slCalc('points_discount') > 0): ?><p class="coupon-ok">✓ <?= (int)$slCalc('points_used') ?> <?= e($slPointsName) ?> applied: -<?= money($slCalc('points_discount')) ?></p><?php endif; ?>
          <?php else: ?>
          <p class="muted">Have <?= e($slPointsName) ?>? <a href="<?= url('login') ?>">Log in</a> to redeem them on this order.</p>
          <?php endif; ?>
        </div>
        <?php endif; ?>
        <dl class="totals">
          <dt>Total Quantity</dt><dd><?= $slTotalQty ?></dd>
          <dt>Weight</dt><dd><?= $slWeight > 0 ? e(rtrim(rtrim(number_format($slWeight, 3), '0'), '.')) . ' kg' : '—' ?></dd>
          <dt>Subtotal</dt><dd><?= money($subtotal) ?></dd>
          <?php if ((float)$discount > 0): ?><dt>Discount code<?= $couponCode ? ' (' . e($couponCode) . ')' : '' ?></dt><dd>-<?= money($discount) ?></dd><?php endif; ?>
          <?php if ((float)$slCalc('promo_discount') > 0): ?><dt><?= e($slCalc('promo_name', 'Promotion')) ?></dt><dd>-<?= money($slCalc('promo_discount')) ?></dd><?php endif; ?>
          <?php if ((float)$slCalc('bundle_discount') > 0): ?><dt>Bundle discount</dt><dd>-<?= money($slCalc('bundle_discount')) ?></dd><?php endif; ?>
          <?php if ((float)$slCalc('points_discount') > 0): ?><dt><?= e($slPointsName) ?> (<?= (int)$slCalc('points_used') ?>)</dt><dd>-<?= money($slCalc('points_discount')) ?></dd><?php endif; ?>
          <?php if ((float)$slCalc('shipping_discount') > 0): ?>
          <dt>Shipping Cost</dt><dd><?= (float)$slCalc('shipping_base') > 0 ? money($slCalc('shipping_base')) : 'Free' ?></dd>
          <dt class="muted"><?= e($slCalc('shipping_promo_name', 'Shipping discount')) ?></dt><dd class="muted">-<?= money($slCalc('shipping_discount')) ?></dd>
          <?php else: ?>
          <dt>Shipping Cost</dt><dd><?= (float)$slCalc('shipping') > 0 ? money($slCalc('shipping')) : 'Free' ?></dd>
          <?php endif; ?>
          <?php if ((float)$slCalc('tax_amount') > 0 || (float)$slCalc('tax_rate') > 0): ?>
          <dt>Tax (<?= e($slCalc('tax_rate')) ?>%<?= !empty($calc['tax_included']) ? ', included' : '' ?>)</dt><dd><?= money($slCalc('tax_amount')) ?></dd>
          <?php endif; ?>
          <?php if (!empty($calc['tax_id'])): ?><dt class="muted">Tax ID</dt><dd class="muted"><?= e($calc['tax_id']) ?></dd><?php endif; ?>
          <?php if ((float)$slCalc('tip') > 0): ?><dt>Tip</dt><dd><?= money($slCalc('tip')) ?></dd><?php endif; ?>
          <dt class="grand">Total Price</dt><dd class="grand"><?= money($total) ?></dd>
        </dl>
        <?php if ($slDisplayCur !== $slBaseCur): ?>
        <p class="muted currency-note">Prices are shown in <?= e($slDisplayCur) ?> for reference. You will be charged in <?= e($slBaseCur) ?>: <strong><?= money_base($total) ?></strong>.</p>
        <?php endif; ?>
      </div>
    </aside>
  </form>
</section>
<?= function_exists('pixel_event_html') ? pixel_event_html('begincheckout', ['value' => $total]) : '' ?>
<?= function_exists('custom_scripts_html') ? custom_scripts_html('checkout', 'checkout') : '' ?>
<script>
// 结账三步事件上报 + 弃单保存（全字段）
(function(){
  var form=document.getElementById('checkoutForm');
  if(!form)return;

  document.querySelectorAll('[data-copy]').forEach(function(b){b.addEventListener('click',function(){
    var done=function(){var t=b.textContent;b.textContent='Copied ✓';setTimeout(function(){b.textContent=t;},1600);};
    if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(b.dataset.copy).then(done).catch(done);}
    else{var ta=document.createElement('textarea');ta.value=b.dataset.copy;document.body.appendChild(ta);ta.select();try{document.execCommand('copy');}catch(e){}ta.remove();done();}
  });});
  document.querySelectorAll('[data-apply-code]').forEach(function(b){b.addEventListener('click',function(){
    var i=document.getElementById('couponInput');if(i)i.value=b.dataset.applyCode;
  });});
  function syncPayCards(){document.querySelectorAll('.pay-card').forEach(function(c){
    var r=c.querySelector('input[name=payment_method]');c.classList.toggle('selected',!!(r&&r.checked));});}
  form.querySelectorAll('input[name=payment_method]').forEach(function(r){r.addEventListener('change',syncPayCards);});
  syncPayCards();
  var amounts=<?= json_encode([
      'subtotal' => (float)$subtotal, 'discount' => round((float)$discount + (float)$slCalc('promo_discount') + (float)$slCalc('bundle_discount') + (float)$slCalc('points_discount'), 2),
      'shipping_fee' => (float)$slCalc('shipping'), 'tax_amount' => (float)$slCalc('tax_amount'), 'total' => (float)$total,
      'coupon_code' => $couponCode, 'points_used' => (int)$slCalc('points_used'),
  ]) ?>;
  var utm=<?= json_encode($slUtm) ?>;
  function trackStep(event){
    var key='sl_co_'+event;
    try{ if(sessionStorage.getItem(key))return; sessionStorage.setItem(key,'1'); }catch(e){}
    var body=new URLSearchParams({_csrf:window.SL.csrf,event:event,path:location.pathname,page_type:'checkout'});
    fetch(slUrl('api/track'),{method:'POST',body:body,keepalive:true}).catch(function(){});
  }
  function fieldVal(name){var el=form.querySelector('[name='+name+']');return el?el.value:'';}
  function checkedVal(name){var el=form.querySelector('[name='+name+']:checked');return el?el.value:fieldVal(name);}
  function saveAbandoned(){
    var email=fieldVal('email');
    if(!email||email.indexOf('@')<0)return;
    var body=new URLSearchParams({_csrf:window.SL.csrf});
    ['email','name','phone','country','province','city','address','postcode'].forEach(function(f){body.append(f,fieldVal(f));});
    body.append('payment_method',checkedVal('payment_method'));
    body.append('shipping_method',checkedVal('shipping_method'));
    body.append('source',utm.source||'storefront');
    body.append('utm_source',utm.utm_source||'');
    body.append('utm_medium',utm.utm_medium||'');
    body.append('utm_campaign',utm.utm_campaign||'');
    Object.keys(amounts).forEach(function(k){body.append(k,amounts[k]);});
    fetch(slUrl('api/abandoned'),{method:'POST',body:body,keepalive:true}).catch(function(){});
  }
  function maybeAddressStep(){
    if(fieldVal('email').indexOf('@')>=0&&fieldVal('name')&&fieldVal('address')&&fieldVal('city')&&fieldVal('country')){
      trackStep('checkout_address');
    }
  }
  form.querySelectorAll('input,textarea,select').forEach(function(el){
    el.addEventListener('blur',function(){maybeAddressStep();saveAbandoned();});
    el.addEventListener('change',function(){
      if(el.name==='payment_method'){trackStep('checkout_payment');saveAbandoned();}
      if(el.name==='shipping_method'){trackStep('checkout_shipping');saveAbandoned();}
    });
  });
  // 需要重算的字段：先上报/保存（keepalive），再提交重算
  form.querySelectorAll('[data-recalc]').forEach(function(el){
    el.addEventListener('change',function(){
      if(el.name==='shipping_method')trackStep('checkout_shipping');
      saveAbandoned();
      form.submit();
    });
  });
  var pts=document.getElementById('pointsInput'),ptsHidden=document.getElementById('pointsUsedField');
  if(pts&&ptsHidden){
    var syncPts=function(){
      var max=parseInt(pts.max,10),v=parseInt(pts.value,10)||0;
      if(v<0)v=0; if(!isNaN(max)&&v>max)v=max;
      pts.value=v; ptsHidden.value=v;
    };
    pts.addEventListener('change',syncPts);
    form.addEventListener('submit',syncPts);
  }
  var place=document.getElementById('placeOrderBtn');
  if(place)place.addEventListener('click',function(){maybeAddressStep();trackStep('checkout_payment');saveAbandoned();});
  var billFields=document.getElementById('billingFields');
  function syncBilling(){if(!billFields)return;var d=form.querySelector('input[name=billing_same]:checked');
    var diff=d&&d.value==='different';billFields.hidden=!diff;
    ['billing_name','billing_address','billing_city','billing_country'].forEach(function(n){
      var el=form.querySelector('[name='+n+']');if(el)el.required=!!diff;});}
  form.querySelectorAll('input[name=billing_same]').forEach(function(r){r.addEventListener('change',syncBilling);});
  syncBilling();
  maybeAddressStep();
})();
</script>
