<?php
// ShopLite v1.2 下单成功：支付说明（paymentMethod instructions/config merchant_email）/ 积分优惠捆绑明细 / custom order_success
$order = $order ?? [];
$items = $items ?? [];
$slPm = $paymentMethod ?? null;
if (is_string($slPm)) $slPm = ['code' => $slPm];
if (!is_array($slPm)) $slPm = [];
$slPmCode = $slPm['code'] ?? ($order['payment_method'] ?? '');
$slPmCfg = $slPm['config'] ?? [];
if (is_string($slPmCfg)) $slPmCfg = json_decode($slPmCfg, true) ?: [];
$slMerchant = $slPmCfg['merchant_email'] ?? ($slPmCode === 'paypal' ? setting('paypal_email') : '');
$slInstructions = trim((string)($slPm['instructions'] ?? ''));
$slPointsName = setting('points_name', 'Points') ?: 'Points';
$slBaseCur = setting('currency', 'USD');
$slDisplayCur = function_exists('display_currency') ? display_currency() : $slBaseCur;
?>
<section class="section narrow">
  <div class="success-hero">
    <div class="success-icon">✓</div>
    <h1>Thank you! Your order is confirmed.</h1>
    <p>Order <strong><?= e($order['order_no'] ?? '') ?></strong> · A confirmation will be sent to <?= e($order['email'] ?? '') ?>.</p>
    <?php if (!empty($order['is_test'])): ?><p class="test-mode-bar">This is a test order.</p><?php endif; ?>
  </div>
  <section class="box"><h2>Order details</h2>
    <?php foreach ($items as $i): ?>
    <div class="summary-item"><div><span><?= e($i['title'] ?? '') ?></span>
      <?php if (!empty($i['variant_label'])): ?><small><?= e($i['variant_label']) ?></small><?php endif; ?>
      <small>Qty <?= (int)($i['qty'] ?? 1) ?></small></div><strong><?= money(($i['price'] ?? 0) * ($i['qty'] ?? 1)) ?></strong></div>
    <?php endforeach; ?>
    <dl class="totals">
      <dt>Subtotal</dt><dd><?= money($order['subtotal'] ?? 0) ?></dd>
      <?php if ((float)($order['discount'] ?? 0) > 0): ?><dt>Discount<?= !empty($order['coupon_code']) ? ' (' . e($order['coupon_code']) . ')' : '' ?></dt><dd>-<?= money($order['discount']) ?></dd><?php endif; ?>
      <?php if ((float)($order['promo_discount'] ?? 0) > 0): ?><dt><?= e($order['promo_name'] ?? 'Promotion') ?></dt><dd>-<?= money($order['promo_discount']) ?></dd><?php endif; ?>
      <?php if ((float)($order['bundle_discount'] ?? 0) > 0): ?><dt>Bundle discount</dt><dd>-<?= money($order['bundle_discount']) ?></dd><?php endif; ?>
      <?php if ((float)($order['points_discount'] ?? 0) > 0): ?><dt><?= e($slPointsName) ?><?= !empty($order['points_used']) ? ' (' . (int)$order['points_used'] . ')' : '' ?></dt><dd>-<?= money($order['points_discount']) ?></dd><?php endif; ?>
      <dt>Shipping</dt><dd><?= (float)($order['shipping_fee'] ?? 0) > 0 ? money($order['shipping_fee']) : 'Free' ?></dd>
      <?php if ((float)($order['shipping_discount'] ?? 0) > 0): ?><dt class="muted">Shipping discount</dt><dd class="muted">-<?= money($order['shipping_discount']) ?></dd><?php endif; ?>
      <?php if ((float)($order['tax_amount'] ?? 0) > 0): ?><dt>Tax</dt><dd><?= money($order['tax_amount']) ?></dd><?php endif; ?>
      <?php if ((float)($order['tip_amount'] ?? 0) > 0): ?><dt>Tip</dt><dd><?= money($order['tip_amount']) ?></dd><?php endif; ?>
      <dt class="grand">Total</dt><dd class="grand"><?= money($order['total'] ?? 0) ?></dd>
    </dl>
    <?php if ($slDisplayCur !== $slBaseCur): ?>
    <p class="muted currency-note">Shown in <?= e($slDisplayCur) ?> for reference; charged in <?= e($slBaseCur) ?>: <strong><?= money_base($order['total'] ?? 0) ?></strong>.</p>
    <?php endif; ?>
    <p>Status: <strong><?= e(order_status_en($order['status'] ?? '')) ?></strong> · Payment: <?= e($slPm['name'] ?? $slPmCode) ?>
    <?php if (!empty($order['tracking_no'])): ?> · Tracking: <strong><?= e($order['tracking_no']) ?></strong><?php endif; ?></p>
    <?php if (!empty($order['note'])): ?><p>Your order note: <strong><?= e($order['note']) ?></strong></p><?php endif; ?>
    <p>Ship to: <?= e($order['name'] ?? '') ?>, <?= e(trim(($order['address'] ?? '') . ', ' . ($order['city'] ?? '') . ' ' . ($order['province'] ?? '') . ' ' . ($order['postcode'] ?? '') . ', ' . ($order['country'] ?? ''))) ?></p>
    <?php if (function_exists('metafields_front_html') && !empty($order['id'])): ?><?= metafields_front_html('order', $order['id']) ?><?php endif; ?>
  </section>
  <section class="box"><h2>Payment instructions</h2>
    <?php if ($slInstructions !== ''): ?>
      <?= sl_render_text($slInstructions) ?>
    <?php endif; ?>
    <?php if ($slPmCode === 'paypal' && $slMerchant): ?>
      <p>Please send <strong><?= money_base($order['total'] ?? 0) ?></strong> via PayPal to <strong><?= e($slMerchant) ?></strong>, using order number <strong><?= e($order['order_no'] ?? '') ?></strong> as the reference.</p>
    <?php elseif (strpos((string)$slPmCode, 'stripe') === 0): ?>
      <?php if ($slInstructions === ''): ?><p><?= e(setting('stripe_note') ?: 'Please complete your card payment as instructed. We will confirm your order once payment is received.') ?></p><?php endif; ?>
    <?php elseif ($slPmCode === 'bank' || !empty($slPmCfg['account_no']) || !empty($slPmCfg['bank_name'])): ?>
      <?php if (!empty($slPmCfg['account_name'])): ?><p>Account name: <strong><?= e($slPmCfg['account_name']) ?></strong></p><?php endif; ?>
      <?php if (!empty($slPmCfg['bank_name'])): ?><p>Bank: <strong><?= e($slPmCfg['bank_name']) ?></strong></p><?php endif; ?>
      <?php if (!empty($slPmCfg['account_no'])): ?><p>Account / IBAN: <strong><?= e($slPmCfg['account_no']) ?></strong></p><?php endif; ?>
      <?php if (!empty($slPmCfg['swift'])): ?><p>SWIFT / BIC: <strong><?= e($slPmCfg['swift']) ?></strong></p><?php endif; ?>
      <p>Please transfer <strong><?= money_base($order['total'] ?? 0) ?></strong> using order number <strong><?= e($order['order_no'] ?? '') ?></strong> as the reference.</p>
    <?php elseif ($slInstructions === ''): ?>
      <?= sl_render_text(setting('payment_manual_instructions')) ?>
    <?php endif; ?>
  </section>
  <p class="center"><a class="btn primary" href="<?= url('products') ?>">Continue shopping</a></p>
</section>
<?= function_exists('pixel_event_html') ? pixel_event_html('purchase', ['value' => $order['total'] ?? 0, 'transaction_id' => $order['order_no'] ?? '']) : '' ?>
<?= function_exists('custom_scripts_html') ? custom_scripts_html('order_success', 'order-success') : '' ?>
