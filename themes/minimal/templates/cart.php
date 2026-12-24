<section class="section narrow">
  <h1 class="page-title">Your cart</h1>
  <?php if (!$items): ?>
    <div class="empty"><p>Your cart is empty.</p><a class="btn primary" href="<?= url('products') ?>">Continue shopping</a></div>
  <?php else: ?>
    <?php $threshold = (float)setting('free_shipping_threshold', 0); ?>
    <?php if ($threshold > 0): ?>
    <div class="free-ship-box">
      <?php if ($subtotal >= $threshold): ?><p>🎉 You've unlocked <strong>free standard shipping</strong>!</p>
      <?php else: ?><p>Add <strong><?= money($threshold - $subtotal) ?></strong> more for free standard shipping.</p><?php endif; ?>
      <div class="progress"><span style="width:<?= min(100, $threshold > 0 ? $subtotal / $threshold * 100 : 100) ?>%"></span></div>
    </div>
    <?php endif; ?>
    <form method="post"><?= csrf_field() ?>
    <table class="cart-table">
      <tr><th>Product</th><th>Price</th><th>Quantity</th><th>Total</th><th></th></tr>
      <?php foreach ($items as $i): ?>
      <tr>
        <td class="cart-prod"><img src="<?= e(img_src($i['image'])) ?>" alt="">
          <div><a href="<?= url('product/' . $i['product']['slug']) ?>"><?= e($i['product']['title']) ?></a>
          <?php if ($i['variant_label']): ?><span class="muted"><?= e($i['variant_label']) ?></span><?php endif; ?></div></td>
        <td><?= money($i['price']) ?></td>
        <td><input class="qty-input" type="number" name="qty[<?= e($i['key']) ?>]" value="<?= $i['qty'] ?>" min="0"></td>
        <td><?= money($i['line_total']) ?></td>
        <td><button class="link-btn" type="submit" name="qty[<?= e($i['key']) ?>]" value="0">Remove</button></td>
      </tr>
      <?php endforeach; ?>
      <?php $gift = gift_product_for_subtotal($subtotal); if ($gift): ?>
      <tr class="gift-row">
        <td class="cart-prod"><img src="<?= e(img_src(product_image($gift))) ?>" alt="">
          <div><a href="<?= url('product/' . $gift['slug']) ?>"><?= e($gift['title']) ?></a><?= gift_badge_html() ?></div></td>
        <td><?= money(0) ?></td><td>1</td><td><?= money(0) ?></td><td></td>
      </tr>
      <?php endif; ?>
    </table>
    <div class="cart-foot">
      <button class="btn" type="submit">Update cart</button>
      <div class="cart-summary">
        <p>Subtotal <strong><?= money($subtotal) ?></strong></p>
        <p class="muted">Shipping &amp; discounts calculated at checkout.</p>
        <a class="btn primary large block" href="<?= url('checkout') ?>">Check out</a>
        <a href="<?= url('products') ?>">Continue shopping</a>
      </div>
    </div>
    </form>
  <?php endif; ?>
</section>
