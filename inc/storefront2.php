<?php
// ShopLite 前台：专辑 / 博客 / 专题 / 落地页A/B / 评论 / 收藏 / 弃单保存（v1.2）

function sf_collection($slug) {
    $collection = db_one("SELECT * FROM collections WHERE slug = ? AND status = 'active'", [$slug]);
    if (!$collection) { http_response_code(404); render('page', ['pageTitle' => 'Not found', 'page' => ['title' => 'Collection not found', 'body' => 'This collection may have been removed.']]); return; }
    track_event('pageview');
    $allProducts = collection_products($collection);
    $pg = sl_pagination(count($allProducts));
    $products = $pg['mode'] === 'loadmore'
        ? array_slice($allProducts, 0, $pg['per_page'] * $pg['page'])
        : array_slice($allProducts, ($pg['page'] - 1) * $pg['per_page'], $pg['per_page']);
    attach_product_meta($products);
    render('collection', [
        'pageTitle' => ($collection['seo_title'] ?: $collection['title']) . ' · ' . setting('store_name'),
        'seoDesc' => $collection['seo_desc'] ?? '',
        'collection' => $collection, 'products' => $products, 'pagination' => $pg, 'totalProducts' => count($allProducts),
        'metafieldsHtml' => metafields_front_html('collection', $collection['id']),
        'globalConfig' => global_config(),
    ]);
}

function sf_blog() {
    track_event('pageview');
    $catSlug = $_GET['category'] ?? '';
    $where = ["p.status = 'published'"]; $params = [];
    $category = null;
    if ($catSlug) {
        $category = db_one("SELECT * FROM blog_categories WHERE slug = ?", [$catSlug]);
        if ($category) { $where[] = 'p.category_id = ?'; $params[] = $category['id']; }
    }
    $posts = db_all("SELECT p.*, c.name AS cat_name FROM blog_posts p LEFT JOIN blog_categories c ON c.id = p.category_id
                     WHERE " . implode(' AND ', $where) . " ORDER BY p.published_at DESC, p.id DESC", $params);
    $categories = db_all("SELECT * FROM blog_categories ORDER BY sort, id");
    render('blog', ['pageTitle' => 'Blog · ' . setting('store_name'), 'posts' => $posts,
                    'categories' => $categories, 'category' => $category, 'globalConfig' => global_config()]);
}

function sf_blog_post($slug) {
    $post = db_one("SELECT p.*, c.name AS cat_name FROM blog_posts p LEFT JOIN blog_categories c ON c.id = p.category_id
                    WHERE p.slug = ? AND p.status = 'published'", [$slug]);
    if (!$post) { http_response_code(404); render('page', ['pageTitle' => 'Not found', 'page' => ['title' => 'Article not found', 'body' => 'This article may have been removed.']]); return; }
    db_exec("UPDATE blog_posts SET views = views + 1 WHERE id = ?", [$post['id']]);
    track_event('pageview');
    $more = db_all("SELECT * FROM blog_posts WHERE status = 'published' AND id != ? ORDER BY published_at DESC LIMIT 3", [$post['id']]);
    render('blog_post', [
        'pageTitle' => ($post['seo_title'] ?: $post['title']) . ' · ' . setting('store_name'),
        'seoDesc' => $post['seo_desc'] ?: $post['excerpt'],
        'post' => $post, 'more' => $more,
        'metafieldsHtml' => metafields_front_html('blog', $post['id']),
        'globalConfig' => global_config(),
    ]);
}

function sf_topic($slug) {
    $topic = db_one("SELECT * FROM topics WHERE slug = ? AND status = 'active'", [$slug]);
    if (!$topic) { http_response_code(404); render('page', ['pageTitle' => 'Not found', 'page' => ['title' => 'Page not found', 'body' => 'This page may have been removed.']]); return; }
    track_event('pageview');
    $products = [];
    foreach (array_filter(array_map('intval', explode(',', (string)$topic['product_ids']))) as $pid) {
        $p = db_one("SELECT * FROM products WHERE id = ? AND status = 'active'", [$pid]);
        if ($p) $products[] = $p;
    }
    attach_product_meta($products);
    render('topic', [
        'pageTitle' => ($topic['seo_title'] ?: $topic['title']) . ' · ' . setting('store_name'),
        'seoDesc' => $topic['seo_desc'] ?? '', 'topic' => $topic, 'products' => $products,
        'globalConfig' => global_config(),
    ]);
}

function sf_landing($slug) {
    $test = db_one("SELECT * FROM ab_tests WHERE slug = ? AND active = 1", [$slug]);
    if (!$test) { http_response_code(404); render('page', ['pageTitle' => 'Not found', 'page' => ['title' => 'Page not found', 'body' => 'This page may have been removed.']]); return; }
    $cookie = 'sl_ab_' . $test['id'];
    $variant = $_COOKIE[$cookie] ?? '';
    if ($variant !== 'A' && $variant !== 'B') {
        $variant = (mt_rand(1, 100) <= (int)$test['traffic_b']) ? 'B' : 'A';
        if (!headers_sent()) setcookie($cookie, $variant, ['expires' => time() + 86400 * 30, 'path' => '/', 'samesite' => 'Lax']);
        $_COOKIE[$cookie] = $variant;
    }
    $_SESSION['ab_test_id'] = $test['id'];
    $_SESSION['ab_variant'] = $variant;
    track_event('pageview', null, 0, null, ['ab_test_id' => $test['id'], 'ab_variant' => $variant]);
    $featured = db_all("SELECT * FROM products WHERE status = 'active' AND featured = 1 ORDER BY sort_order ASC, id ASC LIMIT 4");
    attach_product_meta($featured);
    render('landing', [
        'pageTitle' => $test['name'] . ' · ' . setting('store_name'),
        'test' => $test, 'variant' => $variant, 'featured' => $featured,
        'globalConfig' => global_config(),
    ]);
}

function sf_review_submit() {
    csrf_check();
    $pid = (int)($_POST['product_id'] ?? 0);
    $product = db_one("SELECT * FROM products WHERE id = ? AND status = 'active'", [$pid]);
    if (!$product) redirect('products');
    $g = global_config();
    if (setting('review_enabled', '1') !== '1' || empty($g['review_section'])) {
        flash('Reviews are currently closed.', 'error');
        redirect('product/' . $product['slug'] . '#reviews');
    }
    $rating = max(1, min(5, (int)($_POST['rating'] ?? 5)));
    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $content = trim($_POST['content'] ?? '');
    if ($content === '' || ($name === '' && empty($_SESSION['customer_id']))) {
        flash('Please add your name and a short review.', 'error');
        redirect('product/' . $product['slug'] . '#reviews');
    }
    $words = array_filter(array_map('trim', explode(',', setting('review_sensitive_words', ''))));
    foreach ($words as $w) {
        if ($w !== '' && mb_stripos($content . ' ' . $name, $w) !== false) {
            flash('Your review contains a blocked word and was not submitted.', 'error');
            redirect('product/' . $product['slug'] . '#reviews');
        }
    }
    $customerId = $_SESSION['customer_id'] ?? null;
    if (setting('review_buyers_only', '1') === '1') {
        if (!$customerId) {
            flash('Please sign in to write a review. Only registered customers who bought this product can review it.', 'error');
            redirect('account');
        }
        $bought = (bool)db_one("SELECT o.id FROM orders o JOIN order_items oi ON oi.order_id = o.id
            WHERE oi.product_id = ? AND o.customer_id = ? AND o.status IN ('paid','shipped','completed') LIMIT 1", [$pid, $customerId]);
        if (!$bought) {
            flash('You can review this product after purchasing it.', 'error');
            redirect('product/' . $product['slug'] . '#reviews');
        }
        $cust = db_one("SELECT name, email FROM customers WHERE id = ?", [$customerId]);
        if ($cust) { if ($name === '') $name = $cust['name'] ?: $name; $email = strtolower($cust['email'] ?? $email); }
    }
    $autoStars = (int)setting('review_auto_approve_stars', 0);
    $status = 'approved';
    if (setting('review_require_approval', '1') === '1' && !($autoStars > 0 && $rating >= $autoStars)) $status = 'pending';
    $images = [];
    if (!empty($g['review_images']) && !empty($_FILES['review_photos']) && is_array($_FILES['review_photos']['name'] ?? null)) {
        $files = $_FILES['review_photos'];
        $count = count(array_filter($files['name']));
        if ($count > 3) {
            flash('You can upload up to 3 photos.', 'error');
            redirect('product/' . $product['slug'] . '#reviews');
        }
        $dir = SL_ROOT . '/uploads/reviews';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $mimeExt = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
        foreach ($files['name'] as $i => $orig) {
            if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
            if (($files['error'][$i] ?? 1) !== UPLOAD_ERR_OK) {
                flash('Photo upload failed. Each photo must be 2MB or smaller.', 'error');
                redirect('product/' . $product['slug'] . '#reviews');
            }
            if ((int)($files['size'][$i] ?? 0) > 2 * 1024 * 1024) {
                flash('Each photo must be 2MB or smaller.', 'error');
                redirect('product/' . $product['slug'] . '#reviews');
            }
            $info = @getimagesize($files['tmp_name'][$i]);
            $mime = $info['mime'] ?? '';
            if (!isset($mimeExt[$mime])) {
                flash('Only JPG, PNG, WebP or GIF photos are allowed.', 'error');
                redirect('product/' . $product['slug'] . '#reviews');
            }
            $fn = date('YmdHis') . '-' . bin2hex(random_bytes(6)) . '.' . $mimeExt[$mime];
            if (!move_uploaded_file($files['tmp_name'][$i], $dir . '/' . $fn)) {
                flash('Photo upload failed, please try again.', 'error');
                redirect('product/' . $product['slug'] . '#reviews');
            }
            $images[] = 'uploads/reviews/' . $fn;
        }
    }
    try {
        db_exec("INSERT INTO reviews (product_id, customer_id, name, email, rating, content, status, images) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [$pid, $customerId, $name, $email, $rating, $content, $status, json_encode($images)]);
    } catch (Throwable $ex) {
        db_exec("INSERT INTO reviews (product_id, customer_id, name, email, rating, content, status) VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$pid, $customerId, $name, $email, $rating, $content, $status]);
    }
    global $DB;
    $reviewId = $DB->lastInsertId();
    if ($status === 'approved' && $customerId && setting('points_enabled', '1') === '1' && (int)setting('points_review_bonus', 0) > 0) {
        $already = db_one("SELECT id FROM points_log WHERE customer_id = ? AND reason = ?", [$customerId, 'Review bonus #' . $reviewId]);
        if (!$already) award_points($customerId, (int)setting('points_review_bonus', 0), 'Review bonus #' . $reviewId);
    }
    flash($status === 'approved' ? 'Thanks for your review!' : 'Thanks! Your review will appear after a quick check.');
    redirect('product/' . $product['slug'] . '#reviews');
}

function sf_api_favorite() {
    csrf_check();
    header('Content-Type: application/json; charset=utf-8');
    $pid = (int)($_POST['product_id'] ?? 0);
    if (empty($_SESSION['customer_id'])) { echo json_encode(['guest' => true]); exit; }
    $exists = db_one("SELECT id FROM favorites WHERE customer_id = ? AND product_id = ?", [$_SESSION['customer_id'], $pid]);
    if ($exists) {
        db_exec("DELETE FROM favorites WHERE id = ?", [$exists['id']]);
        echo json_encode(['favorite' => false]);
    } else {
        db_exec("INSERT INTO favorites (customer_id, product_id) VALUES (?, ?)", [$_SESSION['customer_id'], $pid]);
        echo json_encode(['favorite' => true]);
    }
    exit;
}

function sf_api_review_helpful() {
    csrf_check();
    header('Content-Type: application/json; charset=utf-8');
    $id = (int)($_POST['id'] ?? 0);
    $key = 'helpful_' . $id;
    if ($id > 0 && empty($_SESSION[$key])) {
        $_SESSION[$key] = 1;
        try { db_exec("UPDATE reviews SET helpful = COALESCE(helpful,0) + 1 WHERE id = ? AND status = 'approved'", [$id]); } catch (Throwable $ex) {}
    }
    $row = $id > 0 ? db_one("SELECT helpful FROM reviews WHERE id = ?", [$id]) : null;
    echo json_encode(['ok' => (bool)$row, 'helpful' => (int)($row['helpful'] ?? 0)]);
    exit;
}
function sf_api_abandoned() {
    csrf_check();
    header('Content-Type: application/json; charset=utf-8');
    $items = cart_items();
    $email = strtolower(trim($_POST['email'] ?? ''));
    if (!$items || !filter_var($email, FILTER_VALIDATE_EMAIL)) { echo json_encode(['ok' => false]); exit; }
    $token = $_SESSION['abandoned_token'] ?? bin2hex(random_bytes(16));
    $_SESSION['abandoned_token'] = $token;
    $cart = [];
    foreach ($items as $i) {
        $cart[] = ['product_id' => $i['product']['id'], 'variant_id' => $i['variant']['id'] ?? 0,
                   'title' => $i['product']['title'], 'variant_label' => $i['variant_label'],
                   'price' => $i['price'], 'qty' => $i['qty']];
    }
    $country = trim($_POST['country'] ?? '');
    if ($country !== '') $_SESSION['checkout_country'] = $country;
    $calc = calc_checkout($items, [
        'coupon' => strtoupper(trim($_POST['coupon'] ?? ($_SESSION['coupon'] ?? ''))),
        'country' => $country, 'postcode' => trim($_POST['postcode'] ?? ''),
        'shipping_method' => $_POST['shipping_method'] ?? 'standard',
        'email' => $email, 'customer_id' => $_SESSION['customer_id'] ?? null,
        'payment_method' => trim($_POST['payment_method'] ?? ''),
        'points' => (int)($_POST['points'] ?? 0),
    ]);
    $attribution = attribution_for_order();
    $billing = [
        'name' => trim($_POST['billing_name'] ?? $_POST['name'] ?? ''),
        'email' => $email,
        'phone' => trim($_POST['billing_phone'] ?? $_POST['phone'] ?? ''),
        'country' => trim($_POST['billing_country'] ?? $country),
        'province' => trim($_POST['billing_province'] ?? $_POST['province'] ?? ''),
        'city' => trim($_POST['billing_city'] ?? $_POST['city'] ?? ''),
        'address' => trim($_POST['billing_address'] ?? $_POST['address'] ?? ''),
        'postcode' => trim($_POST['billing_postcode'] ?? $_POST['postcode'] ?? ''),
    ];
    $fields = [
        $email, trim($_POST['name'] ?? ''), trim($_POST['phone'] ?? ''), $country,
        trim($_POST['city'] ?? ''), trim($_POST['address'] ?? ''), json_encode($cart, JSON_UNESCAPED_UNICODE),
        $calc['subtotal'], trim($_POST['province'] ?? ''), trim($_POST['postcode'] ?? ''),
        json_encode($billing, JSON_UNESCAPED_UNICODE), trim($_POST['payment_method'] ?? ''),
        trim($_POST['shipping_method'] ?? 'standard'), $attribution['touch']['utm_source'] ?? 'storefront',
        $attribution['touch']['utm_source'] ?? ($_SESSION['utm_source'] ?? ''),
        $attribution['touch']['utm_campaign'] ?? ($_SESSION['utm_campaign'] ?? ''),
        $_SERVER['REMOTE_ADDR'] ?? '', substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
        round($calc['coupon_discount'] + $calc['promo_discount'] + $calc['bundle_discount'] + $calc['points_discount'], 2),
        $calc['shipping'], $calc['tax_amount'], $calc['total'],
    ];
    $exists = db_one("SELECT id, status FROM abandoned_checkouts WHERE token = ?", [$token]);
    if ($exists && $exists['status'] !== 'recovered') {
        db_exec("UPDATE abandoned_checkouts SET email=?, name=?, phone=?, country=?, city=?, address=?, cart_json=?, subtotal=?,
                 province=?, postcode=?, billing_json=?, payment_method=?, shipping_method=?, source=?, utm_source=?, utm_campaign=?,
                 ip=?, device=?, discount=?, shipping_fee=?, tax_amount=?, total=?, updated_at=CURRENT_TIMESTAMP WHERE token=?",
            array_merge($fields, [$token]));
    } elseif (!$exists) {
        db_exec("INSERT INTO abandoned_checkouts (token, email, name, phone, country, city, address, cart_json, subtotal,
                 province, postcode, billing_json, payment_method, shipping_method, source, utm_source, utm_campaign,
                 ip, device, discount, shipping_fee, tax_amount, total, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'open')",
            array_merge([$token], $fields));
    }
    echo json_encode(['ok' => true]);
    exit;
}

function sf_recover_cart() {
    $row = db_one("SELECT * FROM abandoned_checkouts WHERE token = ?", [$_GET['t'] ?? '']);
    if (!$row) { flash('This recovery link is no longer valid.', 'error'); redirect('cart'); }
    $cart = json_decode($row['cart_json'] ?? '[]', true) ?: [];
    $_SESSION['cart'] = [];
    foreach ($cart as $i) cart_add((int)$i['product_id'], (int)($i['variant_id'] ?? 0), (int)$i['qty']);
    $_SESSION['abandoned_token'] = $row['token'];
    flash('Welcome back! Your cart has been restored.');
    redirect('checkout');
}
