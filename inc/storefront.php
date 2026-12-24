<?php
// ShopLite 独立站 - 前台控制器（v1.2）

function sf_home() {
    track_event('pageview');
    $featured = db_all("SELECT * FROM products WHERE status = 'active' AND featured = 1 ORDER BY sort_order ASC, id ASC LIMIT 8");
    if (!$featured) $featured = db_all("SELECT * FROM products WHERE status = 'active' ORDER BY sort_order ASC, id ASC LIMIT 8");
    attach_product_meta($featured);
    $categories = visible_categories();
    $collections = db_all("SELECT * FROM collections WHERE status = 'active' ORDER BY sort_order ASC, id ASC LIMIT 6");
    foreach ($collections as &$col) {
        $cp = collection_products($col);
        $col['count'] = count($cp);
        $col['image'] = $col['image'] ?: ($cp ? product_image($cp[0]) : 'assets/demo/placeholder.svg');
        $col['metafieldsHtml'] = metafields_front_html('collection', $col['id']);
    }
    unset($col);
    $posts = db_all("SELECT * FROM blog_posts WHERE status = 'published' ORDER BY published_at DESC, id DESC LIMIT 3");
    $previewDraft = (($_GET['preview'] ?? '') === 'draft' && !empty($_SESSION['admin_id']));
    $data = [
        'pageTitle' => setting('home_seo_title') ?: setting('store_name'),
        'seoDesc' => setting('home_seo_desc'),
        'featured' => $featured, 'categories' => $categories,
        'collections' => $collections, 'posts' => $posts,
        'previewDraft' => $previewDraft, 'globalConfig' => global_config(),
    ];
    $data['blocksData'] = $data;
    render('home', $data);
}

function sf_products() {
    track_event('pageview');
    $catSlug = $_GET['category'] ?? '';
    $q = trim($_GET['q'] ?? '');
    $tagSlug = trim($_GET['tag'] ?? '');
    $tag = $tagSlug ? db_one("SELECT * FROM tags WHERE slug = ?", [$tagSlug]) : null;
    $sort = $_GET['sort'] ?? 'featured';
    $where = ["status = 'active'"];
    $params = [];
    $category = null;
    if ($catSlug) {
        $category = db_one("SELECT * FROM categories WHERE slug = ?", [$catSlug]);
        if ($category && (int)($category['visible'] ?? 1) === 1) {
            $ids = category_descendant_ids((int)$category['id']);
            $where[] = 'category_id IN (' . implode(',', array_map('intval', $ids)) . ')';
        } elseif ($category) {
            $where[] = '1 = 0';
        }
    }
    if ($q !== '') { $where[] = '(title LIKE ? OR description LIKE ? OR subtitle LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%"; }
    if (!empty($_GET['color'])) { $where[] = 'id IN (SELECT v.product_id FROM variants v JOIN products p2 ON p2.id = v.product_id WHERE (LOWER(p2.option1_name) IN (\'color\',\'colour\') AND v.option1 = ?) OR (LOWER(p2.option2_name) IN (\'color\',\'colour\') AND v.option2 = ?))'; $params[] = $_GET['color']; $params[] = $_GET['color']; }
    if (!empty($_GET['size'])) { $where[] = 'id IN (SELECT v.product_id FROM variants v JOIN products p2 ON p2.id = v.product_id WHERE (LOWER(p2.option1_name) = \'size\' AND v.option1 = ?) OR (LOWER(p2.option2_name) = \'size\' AND v.option2 = ?))'; $params[] = $_GET['size']; $params[] = $_GET['size']; }
    if (!empty($_GET['rating'])) { $where[] = '(SELECT COALESCE(AVG(rating),0) FROM reviews WHERE product_id = products.id AND status = \'approved\') >= ?'; $params[] = (float)$_GET['rating']; }
    if (isset($_GET['min_price']) && $_GET['min_price'] !== '') { $where[] = 'price >= ?'; $params[] = (float)$_GET['min_price']; }
    if (isset($_GET['max_price']) && $_GET['max_price'] !== '') { $where[] = 'price <= ?'; $params[] = (float)$_GET['max_price']; }
    if (!empty($_GET['sale'])) $where[] = 'compare_price > price';
    $orderMap = ['featured' => 'featured DESC, sort_order ASC, id ASC', 'newest' => 'id DESC',
                 'price-asc' => 'price ASC', 'price-desc' => 'price DESC', 'title' => 'title ASC',
                 'rating' => '(SELECT COALESCE(AVG(rating),0) FROM reviews WHERE product_id = products.id AND status = \'approved\') DESC',
                 'sales' => '(SELECT COALESCE(SUM(qty),0) FROM order_items WHERE product_id = products.id) DESC'];
    $order = $orderMap[$sort] ?? $orderMap['featured'];
    if ($tag) {
        $where[] = 'id IN (SELECT product_id FROM product_tags WHERE tag_id = ?)';
        $params[] = $tag['id'];
    }
    $totalProducts = (int)db_one("SELECT COUNT(*) c FROM products WHERE " . implode(' AND ', $where), $params)['c'];
    $pg = sl_pagination($totalProducts);
    $limit = $pg['mode'] === 'loadmore' ? $pg['per_page'] * $pg['page'] : $pg['per_page'];
    $offset = $pg['mode'] === 'loadmore' ? 0 : ($pg['page'] - 1) * $pg['per_page'];
    $products = db_all("SELECT * FROM products WHERE " . implode(' AND ', $where) . " ORDER BY $order LIMIT $limit OFFSET $offset", $params);
    attach_product_meta($products);
    $categories = visible_categories();
    $title = $category ? $category['name'] : ($tag ? 'Tag: ' . $tag['name'] : ($q !== '' ? 'Search: ' . $q : 'All Products'));
    $allTags = db_all("SELECT t.*, COUNT(pt.id) AS cnt FROM tags t LEFT JOIN product_tags pt ON pt.tag_id = t.id GROUP BY t.id ORDER BY cnt DESC, t.name");
    render('list', ['pageTitle' => $title . ' · ' . setting('store_name'), 'products' => $products,
                    'categories' => $categories, 'category' => $category, 'q' => $q, 'sort' => $sort, 'listTitle' => $title,
                    'tag' => $tag, 'allTags' => $allTags, 'pagination' => $pg, 'totalProducts' => $totalProducts, 'globalConfig' => global_config()]);
}

function sf_product($slug) {
    $product = db_one("SELECT * FROM products WHERE slug = ? AND status = 'active'", [$slug]);
    if (!$product) { http_response_code(404); render('page', ['pageTitle' => 'Not found', 'page' => ['title' => 'Product not found', 'body' => 'This product may have been removed.']]); return; }
    track_event('pageview');
    track_event('view_product', $product['id'], $product['price']);
    $images = db_all("SELECT * FROM product_images WHERE product_id = ? ORDER BY sort ASC, id ASC", [$product['id']]);
    $variants = db_all("SELECT * FROM variants WHERE product_id = ? ORDER BY id ASC", [$product['id']]);
    if (plugin_on('recommend')) {
        track_event('plugin_view', $product['id'], 0, null, ['plugin_key' => 'recommend']);
        $related = db_all("SELECT p.*, COALESCE(SUM(oi.qty),0) AS sold FROM products p
                           LEFT JOIN order_items oi ON oi.product_id = p.id
                           WHERE p.status = 'active' AND p.id != ?
                           GROUP BY p.id
                           ORDER BY (CASE WHEN p.category_id = ? THEN 2 ELSE 0 END)
                                  + (CASE WHEN p.id IN (SELECT product_id FROM product_tags WHERE tag_id IN
                                        (SELECT tag_id FROM product_tags WHERE product_id = ?)) THEN 2 ELSE 0 END) DESC,
                                    sold DESC, p.featured DESC, p.sort_order ASC, p.id ASC LIMIT 4",
                          [$product['id'], $product['category_id'], $product['id']]);
    } else {
        $related = db_all("SELECT * FROM products WHERE status = 'active' AND category_id = ? AND id != ? ORDER BY sort_order ASC, id ASC LIMIT 4",
                          [$product['category_id'], $product['id']]);
    }
    $g = global_config();
    $reviewsEnabled = setting('review_enabled', '1') === '1' && !empty($g['review_section']);
    $reviewSort = $g['review_sort'] ?? 'newest';
    $order = $reviewSort === 'highest' ? 'rating DESC, id DESC' : ($reviewSort === 'lowest' ? 'rating ASC, id DESC' : 'id DESC');
    $perPage = max(1, (int)setting('review_per_page', 10));
    $reviews = $reviewsEnabled
        ? db_all("SELECT * FROM reviews WHERE product_id = ? AND status = 'approved' ORDER BY $order LIMIT ?", [$product['id'], $perPage])
        : [];
    $reviewStats = review_stats($product['id']);
    $productTags = product_tags_list($product['id']);
    attach_product_meta($related);
    $product['image'] = product_image($product);
    render('product', [
        'pageTitle' => ($product['seo_title'] ?: $product['title']) . ' · ' . setting('store_name'),
        'seoDesc' => $product['seo_desc'] ?? '',
        'product' => $product, 'images' => $images, 'variants' => $variants, 'related' => $related,
        'reviews' => $reviews, 'reviewStats' => $reviewStats, 'productTags' => $productTags,
        'metafieldsHtml' => metafields_front_html('product', $product['id']),
        'pluginProductHtml' => plugin_product_html($product, $variants),
        'globalConfig' => $g, 'reviewsEnabled' => $reviewsEnabled,
        'showRating' => setting('review_show_rating', '1') === '1' && !empty($g['show_rating']),
    ]);
}

function sf_cart_page() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        foreach (($_POST['qty'] ?? []) as $key => $qty) cart_set($key, $qty);
        redirect('cart');
    }
    track_event('pageview');
    $items = cart_items();
    render('cart', ['pageTitle' => 'Your Cart · ' . setting('store_name'), 'items' => $items,
                    'subtotal' => cart_subtotal($items), 'globalConfig' => global_config()]);
}

function sf_checkout() {
    $items = cart_items();
    if (!$items) { flash('Your cart is empty.', 'error'); redirect('cart'); }
    $customer = current_customer();
    if (setting('habit_guest_checkout', '1') !== '1' && !$customer) {
        flash('Please log in to complete your order.', 'error');
        redirect('login');
    }
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        track_event('pageview');
        track_event('begin_checkout', null, cart_subtotal($items), null,
            ['ab_test_id' => $_SESSION['ab_test_id'] ?? null, 'ab_variant' => $_SESSION['ab_variant'] ?? null]);
    }
    $old = $_POST;
    if (!$old && $customer) {
        $old = ['email' => $customer['email'], 'name' => $customer['name'], 'phone' => $customer['phone'] ?? '',
                'country' => $customer['country'] ?? '', 'city' => $customer['city'] ?? '',
                'address' => $customer['address'] ?? '', 'postcode' => $customer['postcode'] ?? ''];
    }
    $couponCode = strtoupper(trim($_POST['coupon'] ?? ($_SESSION['coupon'] ?? '')));
    $country = trim($_POST['country'] ?? ($old['country'] ?? ($_SESSION['checkout_country'] ?? '')));
    if ($country !== '') $_SESSION['checkout_country'] = $country;
    $postcode = trim($_POST['postcode'] ?? ($old['postcode'] ?? ''));
    $email = strtolower(trim($_POST['email'] ?? ($old['email'] ?? '')));
    $method = $_POST['shipping_method'] ?? 'standard';
    $tipPct = (float)($_POST['tip_pct'] ?? 0);
    $points = max(0, (int)($_POST['points'] ?? 0));
    $paymentMethods = payment_methods_available($country);
    $payment = trim($_POST['payment_method'] ?? '');
    $validCodes = array_column($paymentMethods, 'code');
    if (!in_array($payment, $validCodes, true)) $payment = $validCodes[0] ?? '';
    $calc = calc_checkout($items, [
        'coupon' => $couponCode, 'country' => $country, 'postcode' => $postcode,
        'shipping_method' => $method, 'tip_pct' => $tipPct, 'email' => $email,
        'customer_id' => $customer['id'] ?? null, 'payment_method' => $payment, 'points' => $points,
        'phone' => trim($_POST['phone'] ?? ''),
    ]);
    if ($calc['coupon_error']) $couponCode = '';
    $errors = [];
    // v1.4.2 多步结账：Information / Shipping / Payment 分步（服务端校验，Change 跳回）
    $checkoutStep = 'information';
    $slAction = $_POST['action'] ?? '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($slAction === 'to_shipping') $checkoutStep = 'shipping';
        elseif ($slAction === 'to_payment') $checkoutStep = 'payment';
        elseif ($slAction === 'back_information') $checkoutStep = 'information';
        elseif ($slAction === 'back_shipping') $checkoutStep = 'shipping';
        elseif (in_array($_POST['checkout_step'] ?? '', ['information', 'shipping', 'payment'], true)) $checkoutStep = $_POST['checkout_step'];
    } elseif (in_array($_GET['step'] ?? '', ['information', 'shipping', 'payment'], true)) {
        $checkoutStep = $_GET['step'];
    }
    $slInfoErrors = function () use ($email) {
        $errs = [];
        foreach (['email', 'name', 'country', 'city', 'address'] as $f) {
            if (trim($_POST[$f] ?? '') === '') $errs[] = ucfirst($f) . ' is required.';
        }
        if (setting('habit_phone_required', '0') === '1' && trim($_POST['phone'] ?? '') === '') $errs[] = 'Phone is required.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errs[] = 'Please enter a valid email.';
        return $errs;
    };
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($slAction, ['to_shipping', 'to_payment'], true)) {
        csrf_check();
        $errors = $slInfoErrors();
        if ($errors) $checkoutStep = 'information';
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $slAction === 'place') {
        csrf_check();
        $checkoutStep = 'payment';
        $errors = $slInfoErrors();
        if ($errors) $checkoutStep = 'information';
        if (($_POST['billing_same'] ?? 'same') === 'different') {
            foreach (['billing_name', 'billing_address', 'billing_city', 'billing_country'] as $f) {
                if (trim($_POST[$f] ?? '') === '') { $errors[] = 'Billing ' . str_replace('billing_', '', $f) . ' is required.'; $checkoutStep = 'payment'; }
            }
        }
        if (setting('habit_agree_terms', '0') === '1' && empty($_POST['agree_terms'])) $errors[] = 'Please agree to the Terms of Service.';
        if (!$paymentMethods) $errors[] = 'No payment method is available yet. Please contact the store.';
        if ($calc['coupon_error'] && trim($_POST['coupon'] ?? '') !== '') $errors[] = $calc['coupon_error'];
        if (!empty($calc['tag_limited_out'])) $errors[] = 'The selected shipping zone does not cover items in your cart.';
        foreach ($items as $i) if ($i['stock'] < $i['qty']) $errors[] = $i['product']['title'] . ' does not have enough stock.';
        if (!$errors) {
            $orderNo = 'SL' . date('Ymd') . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
            $token = bin2hex(random_bytes(16));
            $discountTotal = round($calc['coupon_discount'] + $calc['promo_discount'] + $calc['bundle_discount'] + $calc['points_discount'], 2);
            $attribution = attribution_for_order();
            $utmSource = $attribution['touch']['utm_source'] ?? ($_SESSION['utm_source'] ?? null);
            $utmCampaign = $attribution['touch']['utm_campaign'] ?? ($_SESSION['utm_campaign'] ?? null);
            $source = $utmSource ?: 'storefront';
            $promoName = trim(($calc['promo_name'] ?? '') . ($calc['bundle_discount'] > 0 ? ' / Bundle' : ''));
            db_exec("INSERT INTO orders (order_no, token, customer_id, email, name, phone, country, province, city, address, postcode,
                     shipping_method, shipping_fee, subtotal, discount, total, coupon_code, payment_method, status, note,
                     tax_amount, tip_amount, promo_discount, shipping_discount, source, utm_source, utm_campaign, promo_name,
                     points_discount, points_used, is_test, attribution, billing_json)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$orderNo, $token, $customer['id'] ?? null,
                 $email, trim($_POST['name']), trim($_POST['phone'] ?? ''),
                 trim($_POST['country']), trim($_POST['province'] ?? ''), trim($_POST['city']),
                 trim($_POST['address']), trim($_POST['postcode'] ?? ''),
                 $calc['shipping_method'], $calc['shipping'], $calc['subtotal'], $discountTotal, $calc['total'],
                 $couponCode ?: null, $payment, mb_substr(trim($_POST['note'] ?? ''), 0, 500),
                 $calc['tax_amount'], $calc['tip'], $calc['promo_discount'] + $calc['bundle_discount'], $calc['shipping_discount'],
                 $source, $utmSource, $utmCampaign, $promoName ?: null,
                 $calc['points_discount'], $calc['points_used'], setting('test_mode', '0') === '1' ? 1 : 0,
                 json_encode($attribution, JSON_UNESCAPED_UNICODE),
                 json_encode((($_POST['billing_same'] ?? 'same') === 'different')
                     ? ['name' => trim($_POST['billing_name'] ?? ''), 'email' => $email, 'phone' => trim($_POST['billing_phone'] ?? ''),
                        'country' => trim($_POST['billing_country'] ?? ''), 'province' => trim($_POST['billing_province'] ?? ''),
                        'city' => trim($_POST['billing_city'] ?? ''), 'address' => trim($_POST['billing_address'] ?? ''),
                        'postcode' => trim($_POST['billing_postcode'] ?? '')]
                     : ['name' => trim($_POST['name']), 'email' => $email, 'phone' => trim($_POST['phone'] ?? ''),
                        'country' => trim($_POST['country']), 'province' => trim($_POST['province'] ?? ''),
                        'city' => trim($_POST['city']), 'address' => trim($_POST['address']),
                        'postcode' => trim($_POST['postcode'] ?? '')], JSON_UNESCAPED_UNICODE)]);
            global $DB;
            $orderId = $DB->lastInsertId();
            foreach ($items as $i) {
                db_exec("INSERT INTO order_items (order_id, product_id, variant_id, title, variant_label, price, qty) VALUES (?, ?, ?, ?, ?, ?, ?)",
                    [$orderId, $i['product']['id'], $i['variant']['id'] ?? null, $i['product']['title'], $i['variant_label'], $i['price'], $i['qty']]);
                if ($i['variant']) db_exec("UPDATE variants SET stock = stock - ? WHERE id = ?", [$i['qty'], $i['variant']['id']]);
                else db_exec("UPDATE products SET stock = stock - ? WHERE id = ?", [$i['qty'], $i['product']['id']]);
            }
            if ($calc['gift']) {
                db_exec("INSERT INTO order_items (order_id, product_id, variant_id, title, variant_label, price, qty) VALUES (?, ?, NULL, ?, 'Free gift', 0, 1)",
                    [$orderId, $calc['gift']['id'], $calc['gift']['title']]);
                track_event('plugin_view', $calc['gift']['id'], 0, $orderId, ['plugin_key' => 'gift']);
            }
            if ($calc['bundle_discount'] > 0) track_event('plugin_view', null, $calc['bundle_discount'], $orderId, ['plugin_key' => 'bundle']);
            if ($couponCode) {
                db_exec("UPDATE coupons SET usage_count = usage_count + 1 WHERE code = ?", [$couponCode]);
                try { db_exec("INSERT INTO coupon_uses (coupon_code, email, customer_id, order_id) VALUES (?, ?, ?, ?)",
                    [$couponCode, $email, $customer['id'] ?? null, $orderId]); } catch (Throwable $ex) {}
            }
            foreach (array_unique(array_filter([$calc['promo_id'] ?? null, $calc['shipping_promo_id'] ?? null])) as $promoId) {
                db_exec("UPDATE promotions SET usage_count = usage_count + 1 WHERE id = ?", [$promoId]);
                try { db_exec("INSERT INTO promotion_uses (promotion_id, email, customer_id, order_id) VALUES (?, ?, ?, ?)",
                    [$promoId, $email, $customer['id'] ?? null, $orderId]); } catch (Throwable $ex) {}
            }
            if (!empty($_SESSION['abandoned_token'])) {
                db_exec("UPDATE abandoned_checkouts SET status = 'recovered', order_id = ?, updated_at = CURRENT_TIMESTAMP WHERE token = ?",
                    [$orderId, $_SESSION['abandoned_token']]);
                unset($_SESSION['abandoned_token']);
            }
            if ($customer) {
                if ($calc['points_used'] > 0) award_points($customer['id'], -$calc['points_used'], 'Redeemed on order ' . $orderNo, $orderId);
                if (setting('points_enabled', '1') === '1') {
                    $pts = (int)floor($calc['total'] * (float)setting('points_per_dollar', 1));
                    if ($pts > 0) award_points($customer['id'], $pts, 'Order ' . $orderNo, $orderId);
                }
            }
            $order = db_one("SELECT * FROM orders WHERE id = ?", [$orderId]);
            webhook_fire('order_created', ['id' => (int)$orderId, 'order_no' => $orderNo, 'email' => $email,
                'total' => $calc['total'], 'status' => 'pending', 'payment_method' => $payment,
                'is_test' => (int)($order['is_test'] ?? 0)]);
            if ($order) send_order_email($order, 'order');
            track_event('purchase', null, $calc['total'], $orderId,
                ['ab_test_id' => $_SESSION['ab_test_id'] ?? null, 'ab_variant' => $_SESSION['ab_variant'] ?? null, 'country' => $country]);
            cart_clear();
            redirect('order-success?no=' . $orderNo . '&t=' . $token);
        }
    }
    if ($couponCode) $_SESSION['coupon'] = $couponCode;
    $couponBanner = [
        'enabled' => setting('coupon_banner_enabled', '0') === '1',
        'text' => setting('coupon_banner_text', 'Have a discount code? Enter it below.'),
        'bg' => setting('coupon_banner_bg', '#f3efff'),
        'color' => setting('coupon_banner_color', '#3b2a7a'),
        'position' => setting('coupon_banner_position', 'top'),
    ];
    $availableCoupons = [];
    try {
        $now = date('Y-m-d H:i:s');
        $availableCoupons = db_all("SELECT code, name, type, value, min_amount FROM coupons WHERE active = 1 AND show_in_list = 1
            AND (starts_at IS NULL OR starts_at = '' OR starts_at <= ?) AND (expires_at IS NULL OR expires_at = '' OR expires_at >= ?)
            ORDER BY id DESC LIMIT 10", [$now, $now]);
    } catch (Throwable $ex) {}
    render('checkout', ['pageTitle' => 'Checkout · ' . setting('store_name'), 'items' => $items, 'availableCoupons' => $availableCoupons,
        'subtotal' => $calc['subtotal'], 'discount' => $calc['coupon_discount'], 'couponCode' => $couponCode,
        'couponError' => $calc['coupon_error'], 'shipping' => $calc['shipping_options'], 'shipMethod' => $calc['shipping_method'],
        'total' => $calc['total'], 'errors' => $errors, 'old' => $old, 'calc' => $calc,
        'paymentMethods' => $paymentMethods, 'selectedPayment' => $payment,
        'customer' => $customer, 'pointsBalance' => $customer ? (int)$customer['points'] : 0,
        'pointsName' => setting('points_name', 'Points'), 'pointsEnabled' => setting('points_enabled', '1') === '1',
        'couponBanner' => $couponBanner, 'checkoutStep' => $checkoutStep, 'globalConfig' => global_config()]);
}

function sf_order_success() {
    $order = db_one("SELECT * FROM orders WHERE order_no = ? AND token = ?", [$_GET['no'] ?? '', $_GET['t'] ?? '']);
    if (!$order) { http_response_code(404); render('page', ['pageTitle' => 'Not found', 'page' => ['title' => 'Order not found', 'body' => 'Please check your order link.']]); return; }
    track_event('pageview');
    $items = db_all("SELECT * FROM order_items WHERE order_id = ?", [$order['id']]);
    $paymentMethod = db_one("SELECT * FROM payment_methods WHERE code = ?", [$order['payment_method']]);
    if ($paymentMethod) $paymentMethod['config_arr'] = json_decode($paymentMethod['config'] ?? '{}', true) ?: [];
    render('success', ['pageTitle' => 'Order confirmed · ' . setting('store_name'), 'order' => $order, 'items' => $items,
                       'paymentMethod' => $paymentMethod, 'globalConfig' => global_config()]);
}

function sf_page($slug) {
    $page = db_one("SELECT * FROM pages WHERE slug = ?", [$slug]);
    if (!$page) { http_response_code(404); $page = ['title' => 'Page not found', 'body' => 'The page you are looking for does not exist.']; }
    track_event('pageview');
    render('page', ['pageTitle' => ($page['seo_title'] ?? '') ?: ($page['title'] . ' · ' . setting('store_name')),
                    'seoDesc' => $page['seo_desc'] ?? '', 'page' => $page,
                    'metafieldsHtml' => !empty($page['id']) ? metafields_front_html('page', $page['id']) : '',
                    'globalConfig' => global_config()]);
}

function sf_account($action) {
    $errors = [];
    $g = global_config();
    if ($action === 'logout') { unset($_SESSION['customer_id']); redirect(''); }
    if (in_array($action, ['login', 'register'], true) && empty($g['account_login_entry']) && empty($_SESSION['customer_id'])) {
        flash('Account login is currently unavailable.', 'error');
        redirect('');
    }
    $lookupOrder = null; $lookupItems = [];
    $authStep = 'email'; $authEmail = ''; $notice = ''; $resetToken = trim($_GET['token'] ?? '');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';
        $authEmail = $email;
        if (in_array($_POST['auth_action'] ?? '', ['login', 'register'], true)) $action = $_POST['auth_action'];
        // 登录/注册合一两步：第一步只填邮箱，已注册进登录步、未注册进注册步
        if (in_array($action, ['login', 'register'], true) && ($_POST['step'] ?? '') === 'email') {
            if ($email !== '' && strpos($email, '@') === false) {
                $errors[] = 'Phone sign-in is not available yet (SMS service is not configured). Please use your email address.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Please enter a valid email address.';
            } else {
                $action = db_one("SELECT id FROM customers WHERE email = ?", [$email]) ? 'login' : 'register';
                $authStep = 'password';
            }
        } elseif ($action === 'forgot') {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Please enter a valid email address.';
            } else {
                $customer = db_one("SELECT * FROM customers WHERE email = ?", [$email]);
                $smtpReady = trim((string)setting('smtp_host')) !== '';
                if ($customer && $smtpReady) {
                    $token = bin2hex(random_bytes(24));
                    try {
                        db_exec("INSERT INTO password_resets (customer_id, token_hash, expires_at) VALUES (?, ?, ?)",
                            [$customer['id'], hash('sha256', $token), date('Y-m-d H:i:s', time() + 3600)]);
                        $link = (function_exists('sl_absolute_url') ? sl_absolute_url('reset-password?token=' . $token) : url('reset-password?token=' . $token));
                        send_store_email('password_reset', $email, 'Reset your password',
                            "Hi,\n\nUse this link within 1 hour to reset your password:\n" . $link . "\n\nIf you did not request this, ignore this email.");
                    } catch (Throwable $ex) {}
                    $notice = 'If an account exists for this email, a password reset link has been sent.';
                } elseif (!$smtpReady) {
                    $notice = 'Password reset by email is not available yet (the store has not configured email sending). Please contact ' . setting('contact_email', 'support') . ' for help.';
                } else {
                    $notice = 'If an account exists for this email, a password reset link has been sent.';
                }
            }
        } elseif ($action === 'reset') {
            $resetToken = trim($_POST['token'] ?? $resetToken);
            $row = $resetToken !== '' ? db_one("SELECT * FROM password_resets WHERE token_hash = ? AND used = 0 AND expires_at >= ?", [hash('sha256', $resetToken), date('Y-m-d H:i:s')]) : null;
            if (!$row) $errors[] = 'This reset link is invalid or has expired. Please request a new one.';
            elseif (strlen($password) < 6) $errors[] = 'Password must be at least 6 characters.';
            else {
                db_exec("UPDATE customers SET password_hash = ? WHERE id = ?", [password_hash($password, PASSWORD_DEFAULT), $row['customer_id']]);
                db_exec("UPDATE password_resets SET used = 1 WHERE id = ?", [$row['id']]);
                flash('Password updated. Please log in with your new password.');
                redirect('login');
            }
        } elseif ($action === 'register') {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email.';
            if (strlen($password) < 6) $errors[] = 'Password must be at least 6 characters.';
            if (db_one("SELECT id FROM customers WHERE email = ?", [$email])) $errors[] = 'This email is already registered. Please log in.';
            if (!$errors) {
                db_exec("INSERT INTO customers (email, password_hash, name, subscribed) VALUES (?, ?, ?, ?)",
                    [$email, password_hash($password, PASSWORD_DEFAULT), trim($_POST['name'] ?? ''), isset($_POST['subscribed']) ? 1 : 0]);
                global $DB;
                $customerId = $DB->lastInsertId();
                $_SESSION['customer_id'] = $customerId;
                try { db_exec("UPDATE customers SET last_visit_at = CURRENT_TIMESTAMP WHERE id = ?", [$customerId]); } catch (Throwable $ex) {}
                if (setting('points_enabled', '1') === '1' && (int)setting('points_register_bonus', 0) > 0) {
                    award_points($customerId, (int)setting('points_register_bonus', 0), 'Registration bonus');
                }
                webhook_fire('customer_registered', ['id' => (int)$customerId, 'email' => $email, 'name' => trim($_POST['name'] ?? '')]);
                redirect('account');
            }
        } elseif ($action === 'login') {
            $customer = db_one("SELECT * FROM customers WHERE email = ?", [$email]);
            if ($customer && password_verify($password, $customer['password_hash'])) {
                $_SESSION['customer_id'] = $customer['id'];
                try { db_exec("UPDATE customers SET last_visit_at = CURRENT_TIMESTAMP WHERE id = ?", [$customer['id']]); } catch (Throwable $ex) {}
                if (function_exists('expire_customer_points')) expire_customer_points((int)$customer['id']);
                redirect('account');
            }
            $errors[] = 'Invalid email or password.';
        } elseif ($action === 'account' && !empty($_SESSION['customer_id'])) {
            $formAction = $_POST['action'] ?? '';
            if ($formAction === 'address' && !empty($g['account_address_book'])) {
                db_exec("UPDATE customers SET name = ?, phone = ?, country = ?, city = ?, address = ?, postcode = ?, subscribed = ? WHERE id = ?",
                    [trim($_POST['name'] ?? ''), trim($_POST['phone'] ?? ''), trim($_POST['country'] ?? ''),
                     trim($_POST['city'] ?? ''), trim($_POST['address'] ?? ''), trim($_POST['postcode'] ?? ''),
                     isset($_POST['subscribed']) ? 1 : 0, $_SESSION['customer_id']]);
                flash('Address saved.');
                redirect('account');
            } elseif ($formAction === 'order_lookup' && !empty($g['account_order_lookup'])) {
                $lookupOrder = db_one("SELECT * FROM orders WHERE order_no = ? AND LOWER(email) = ?",
                    [trim($_POST['order_no'] ?? ''), strtolower(trim($_POST['lookup_email'] ?? ($_POST['email'] ?? '')))]);
                if ($lookupOrder) $lookupItems = db_all("SELECT * FROM order_items WHERE order_id = ?", [$lookupOrder['id']]);
                else $errors[] = 'Order not found. Check the order number and email.';
            }
        }
    }
    if ($action === 'account' && !empty($_SESSION['customer_id'])) {
        track_event('pageview');
        $customer = current_customer();
        $orders = db_all("SELECT * FROM orders WHERE customer_id = ? OR email = ? ORDER BY id DESC", [$customer['id'], $customer['email']]);
        $spent = 0; foreach ($orders as $o) if ($o['status'] !== 'cancelled') $spent += (float)$o['total'];
        $favorites = db_all("SELECT p.* FROM favorites f JOIN products p ON p.id = f.product_id WHERE f.customer_id = ? ORDER BY f.id DESC", [$customer['id']]);
        attach_product_meta($favorites);
        $nextExpiry = null;
        try { $nextExpiry = db_one("SELECT MIN(expires_at) e FROM points_lots WHERE customer_id = ? AND remaining > 0 AND expires_at IS NOT NULL", [$customer['id']]); }
        catch (Throwable $ex) {}
        render('account', ['pageTitle' => 'My Account · ' . setting('store_name'), 'customer' => $customer, 'orders' => $orders,
                           'errors' => $errors, 'mode' => 'orders', 'spent' => $spent, 'level' => customer_level($spent),
                           'favorites' => $favorites, 'globalConfig' => $g, 'pointsName' => setting('points_name', 'Points'),
                           'pointsNextExpiry' => $nextExpiry['e'] ?? null,
                           'lookupOrder' => $lookupOrder, 'lookupItems' => $lookupItems,
                           'metafieldsHtml' => metafields_front_html('customer', $customer['id'])]);
        return;
    }
    if ($action === 'account') $action = 'login';
    track_event('pageview');
    render('account', ['pageTitle' => ucfirst($action) . ' · ' . setting('store_name'), 'errors' => $errors,
                       'mode' => $action, 'customer' => null, 'orders' => [], 'favorites' => [],
                       'globalConfig' => $g, 'pointsName' => setting('points_name', 'Points'),
                       'authStep' => $authStep, 'authEmail' => $authEmail, 'notice' => $notice, 'resetToken' => $resetToken,
                       'registerBonus' => (int)setting('points_register_bonus', 0)]);
}

// ---- 购物车 API（抽屉用） ----
function sf_api_cart($action) {
    if ($action === 'add' || $action === 'update') csrf_check();
    if ($action === 'add') {
        $pid = (int)($_POST['product_id'] ?? 0);
        $vid = (int)($_POST['variant_id'] ?? 0);
        $qty = max(1, (int)($_POST['qty'] ?? 1));
        $product = db_one("SELECT * FROM products WHERE id = ? AND status = 'active'", [$pid]);
        if (!$product) { http_response_code(404); header('Content-Type: application/json'); exit(json_encode(['error' => 'Product not found'])); }
        $hasVariants = db_one("SELECT id FROM variants WHERE product_id = ? LIMIT 1", [$pid]);
        if ($hasVariants && !$vid) { http_response_code(422); header('Content-Type: application/json'); exit(json_encode(['error' => 'Please choose an option first.'])); }
        if ($vid && !db_one("SELECT id FROM variants WHERE id = ? AND product_id = ?", [$vid, $pid])) {
            http_response_code(422); header('Content-Type: application/json'); exit(json_encode(['error' => 'Invalid option.']));
        }
        cart_add($pid, $vid, $qty);
        track_event('add_to_cart', $pid, $product['price'] * $qty, null,
            ['ab_test_id' => $_SESSION['ab_test_id'] ?? null, 'ab_variant' => $_SESSION['ab_variant'] ?? null]);
        if (!empty($_POST['buy_now'])) redirect('checkout');
    } elseif ($action === 'update') {
        cart_set($_POST['key'] ?? '', (int)($_POST['qty'] ?? 0));
    }
    cart_json();
}


// 活动落地页：SEO 标题/描述 + 适用商品
function sf_promotion_page($id) {
    $promo = $id ? db_one("SELECT * FROM promotions WHERE id = ? AND active = 1", [$id]) : null;
    if (!$promo) { http_response_code(404); render('page', ['pageTitle' => 'Page not found', 'page' => ['title' => 'Page not found', 'body' => 'This promotion is not available.']]); return; }
    $products = db_all("SELECT * FROM products WHERE status = 'active' ORDER BY sort_order, id LIMIT 24");
    if (($promo['scope_type'] ?? 'all') === 'products' && !empty($promo['scope_ids'])) {
        $ids = array_filter(array_map('intval', explode(',', $promo['scope_ids'])));
        if ($ids) $products = db_all("SELECT * FROM products WHERE status = 'active' AND id IN (" . implode(',', $ids) . ") ORDER BY sort_order, id");
    }
    foreach ($products as &$pr) $pr['image'] = product_image($pr);
    unset($pr);
    $title = trim($promo['seo_title'] ?? '') ?: $promo['name'];
    render('list', ['pageTitle' => $title . ' · ' . setting('store_name'),
        'seoDesc' => trim($promo['seo_desc'] ?? ''), 'heading' => $title,
        'products' => $products, 'categories' => [], 'collections' => []]);
}
