<?php
// ShopLite 独立站 - 购物车（session 存储，价格永远以数据库为准）

function cart_items() {
    $cart = $_SESSION['cart'] ?? [];
    $items = [];
    foreach ($cart as $key => $qty) {
        list($pid, $vid) = array_map('intval', explode(':', $key) + [0, 0]);
        $product = db_one("SELECT * FROM products WHERE id = ? AND status = 'active'", [$pid]);
        if (!$product) continue;
        $variant = null;
        $price = (float)$product['price'];
        $stock = (int)$product['stock'];
        $label = '';
        if ($vid) {
            $variant = db_one("SELECT * FROM variants WHERE id = ? AND product_id = ?", [$vid, $pid]);
            if (!$variant) continue;
            $price = (float)$variant['price'];
            $stock = (int)$variant['stock'];
            $label = implode(' / ', array_filter([$variant['option1'] ?? '', $variant['option2'] ?? '', $variant['option3'] ?? '']));
        }
        $qty = max(1, min((int)$qty, max(1, $stock)));
        $items[] = [
            'key' => $key, 'product' => $product, 'variant' => $variant,
            'variant_label' => $label, 'price' => $price, 'stock' => $stock,
            'qty' => $qty, 'line_total' => $price * $qty,
            'image' => ($variant && !empty($variant['image'])) ? $variant['image'] : product_image($product),
        ];
    }
    return $items;
}
function cart_subtotal($items = null) {
    $items = $items === null ? cart_items() : $items;
    $sum = 0;
    foreach ($items as $i) $sum += $i['line_total'];
    return round($sum, 2);
}
function cart_count() {
    $n = 0;
    foreach (($_SESSION['cart'] ?? []) as $qty) $n += (int)$qty;
    return $n;
}
function cart_add($pid, $vid, $qty) {
    $key = (int)$pid . ':' . (int)$vid;
    $_SESSION['cart'][$key] = ($_SESSION['cart'][$key] ?? 0) + max(1, (int)$qty);
}
function cart_set($key, $qty) {
    if ((int)$qty <= 0) unset($_SESSION['cart'][$key]);
    else $_SESSION['cart'][$key] = (int)$qty;
}
function cart_clear() { $_SESSION['cart'] = []; unset($_SESSION['coupon']); }

// 优惠码校验，返回 [discount, error, couponRow]（$opts: email/customer_id/shipping_base）
function coupon_discount($code, $subtotal, $opts = []) {
    if (!$code) return [0, null, null];
    $coupon = db_one("SELECT * FROM coupons WHERE code = ? AND active = 1", [strtoupper(trim($code))]);
    if (!$coupon) return [0, 'Invalid discount code.', null];
    $now = date('Y-m-d H:i:s');
    if (!empty($coupon['starts_at']) && $coupon['starts_at'] > $now) return [0, 'This code is not active yet.', $coupon];
    if (!empty($coupon['expires_at']) && $coupon['expires_at'] < $now) return [0, 'This code has expired.', $coupon];
    if (!empty($coupon['usage_limit']) && (int)$coupon['usage_count'] >= (int)$coupon['usage_limit']) return [0, 'This code has reached its usage limit.', $coupon];
    if ($subtotal < (float)$coupon['min_amount']) {
        return [0, 'This code requires a minimum order of ' . money_base($coupon['min_amount']) . '.', $coupon];
    }
    $email = strtolower(trim($opts['email'] ?? ''));
    $customerId = $opts['customer_id'] ?? ($_SESSION['customer_id'] ?? null);
    if (!empty($coupon['per_user_limit'])) {
        $used = 0;
        if ($email !== '') {
            $r = db_one("SELECT COUNT(*) c FROM coupon_uses WHERE coupon_code = ? AND LOWER(email) = ?", [$coupon['code'], $email]);
            $used = (int)$r['c'];
            $r2 = db_one("SELECT COUNT(*) c FROM orders WHERE coupon_code = ? AND LOWER(email) = ? AND status != 'cancelled'", [$coupon['code'], $email]);
            $used = max($used, (int)$r2['c']);
        } elseif ($customerId) {
            $r = db_one("SELECT COUNT(*) c FROM coupon_uses WHERE coupon_code = ? AND customer_id = ?", [$coupon['code'], $customerId]);
            $used = (int)$r['c'];
        }
        if ($used >= (int)$coupon['per_user_limit']) return [0, 'You have already used this code the maximum number of times.', $coupon];
    }
    if (!empty($coupon['first_order_only'])) {
        $hasOrder = false;
        if ($email !== '') {
            $hasOrder = (bool)db_one("SELECT id FROM orders WHERE LOWER(email) = ? AND status != 'cancelled' LIMIT 1", [$email]);
        } elseif ($customerId) {
            $hasOrder = (bool)db_one("SELECT id FROM orders WHERE customer_id = ? AND status != 'cancelled' LIMIT 1", [$customerId]);
        }
        if ($hasOrder) return [0, 'This code is for first orders only.', $coupon];
    }
    if (!empty($coupon['customer_group'])) {
        $group = '';
        if ($customerId) {
            $c = db_one("SELECT group_name FROM customers WHERE id = ?", [$customerId]);
            $group = $c['group_name'] ?? '';
        }
        if (strcasecmp(trim($group), trim($coupon['customer_group'])) !== 0) {
            return [0, 'This code is limited to a specific customer group. Please log in with an eligible account.', $coupon];
        }
    }
    if ($coupon['type'] === 'free_shipping') {
        return [0, null, $coupon]; // 运费减免在 calc_checkout 处理
    }
    // 适用范围：指定商品/专辑时只按范围内金额打折
    $base = $subtotal;
    if (!empty($opts['items']) && (($coupon['scope_type'] ?? 'all') !== 'all' || trim((string)($coupon['exclude_ids'] ?? '')) !== '')) {
        list($base) = promo_scope_subtotal($coupon, $opts['items'], $subtotal);
        if ($base <= 0) return [0, 'This code does not apply to the items in your cart.', $coupon];
    }
    $discount = $coupon['type'] === 'percent'
        ? round($base * (float)$coupon['value'] / 100, 2)
        : min((float)$coupon['value'], $base);
    return [$discount, null, $coupon];
}

function shipping_options($subtotalAfterDiscount, $country = '') {
    $calc = calc_checkout(cart_items(), ['country' => $country]);
    $opts = $calc['shipping_options'];
    // 兼容旧调用：按传入金额判断免邮
    $zone = shipping_zone_for($country);
    $thr = $zone ? (float)$zone['free_threshold'] : (float)setting('free_shipping_threshold', 0);
    if ($thr > 0 && $subtotalAfterDiscount >= $thr) $opts['standard']['fee'] = 0;
    return $opts;
}

function cart_json() {
    $items = cart_items();
    $subtotal = cart_subtotal($items);
    $threshold = (float)setting('free_shipping_threshold', 0);
    $out = ['items' => [], 'subtotal' => $subtotal, 'subtotal_fmt' => money($subtotal),
            'count' => cart_count(), 'free_threshold' => $threshold,
            'free_remaining' => $threshold > 0 ? max(0, round($threshold - $subtotal, 2)) : 0,
            'free_remaining_fmt' => money(max(0, $threshold - $subtotal))];
    foreach ($items as $i) {
        $out['items'][] = [
            'key' => $i['key'], 'title' => $i['product']['title'],
            'variant_label' => $i['variant_label'], 'qty' => $i['qty'],
            'price_fmt' => money($i['price']), 'line_total_fmt' => money($i['line_total']),
            'image' => img_src($i['image']),
            'url' => url('product/' . $i['product']['slug']),
        ];
    }
    $gift = gift_product_for_subtotal($subtotal);
    $out['gift'] = $gift ? ['title' => $gift['title'], 'image' => img_src(product_image($gift)),
        'url' => url('product/' . $gift['slug']), 'price_fmt' => money(0)] : null;
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($out);
    exit;
}
