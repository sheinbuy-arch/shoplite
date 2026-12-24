<?php
// ShopLite v1.2 前台新增：快速结账/埋点/货币/自定义文件/路径代理/API/邮件回传/店铺门禁

function category_descendant_ids($categoryId) {
    $ids = [(int)$categoryId];
    $queue = [(int)$categoryId];
    while ($queue) {
        $parent = array_shift($queue);
        foreach (db_all("SELECT id FROM categories WHERE parent_id = ?", [$parent]) as $r) {
            $id = (int)$r['id'];
            if (!in_array($id, $ids, true)) { $ids[] = $id; $queue[] = $id; }
        }
    }
    return $ids;
}
function visible_categories() {
    try { return db_all("SELECT * FROM categories WHERE COALESCE(visible,1) = 1 ORDER BY sort ASC, id ASC"); }
    catch (Throwable $ex) { return db_all("SELECT * FROM categories ORDER BY sort ASC, id ASC"); }
}
function attach_product_meta(&$products) {
    foreach ($products as &$p) {
        $p['image'] = product_image($p);
        $stats = review_stats($p['id']);
        $p['rating_avg'] = $stats['avg'];
        $p['rating_count'] = $stats['count'];
        $p['tag_rows'] = product_tags_list($p['id']);
    }
    unset($p);
    return $products;
}
function payment_methods_available($country = '') {
    $rows = db_all("SELECT * FROM payment_methods WHERE enabled = 1
                    AND code IN ('paypal','stripe','stripe_wallet','bank') ORDER BY sort ASC, id ASC");
    $out = [];
    foreach ($rows as $r) {
        $cfg = json_decode($r['config'] ?? '{}', true) ?: [];
        $r['config_arr'] = $cfg;
        $countries = trim((string)($r['countries'] ?? ($cfg['countries'] ?? '')));
        if ($countries !== '' && $country !== '') {
            $list = array_map('trim', explode(',', $countries));
            $ok = in_array('*', $list, true);
            foreach ($list as $c) if ($c !== '' && strcasecmp($c, $country) === 0) $ok = true;
            if (!$ok) continue;
        }
        $out[] = $r;
    }
    return $out;
}
function current_customer() {
    if (empty($_SESSION['customer_id'])) return null;
    if (function_exists('expire_customer_points')) expire_customer_points((int)$_SESSION['customer_id']);
    return db_one("SELECT * FROM customers WHERE id = ?", [$_SESSION['customer_id']]);
}

// 店铺关闭 / 访问密码门禁（后台、API、邮件回传、自定义文件、代理不拦截）
function sf_store_gate($route) {
    if (!empty($_SESSION['admin_id'])) return false;
    $closed = setting('store_open', '1') !== '1';
    $password = (string)setting('store_password', '');
    $needPassword = setting('store_password_enabled', '0') === '1' && $password !== ''
        && (($_SESSION['store_unlocked'] ?? '') !== hash('sha256', $password));
    if (!$closed && !$needPassword) return false;
    if (!$closed && $needPassword && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['_store_password'])) {
        csrf_check();
        if (hash_equals($password, (string)$_POST['_store_password'])) {
            $_SESSION['store_unlocked'] = hash('sha256', $password);
            redirect($route);
        }
        $error = 'Incorrect password.';
    }
    http_response_code($closed ? 503 : 401);
    $store = e(setting('store_name', 'ShopLite'));
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . $store . '</title><style>body{font-family:-apple-system,sans-serif;background:#f6f6f4;color:#1c1c1a;display:grid;place-items:center;min-height:100vh;margin:0;padding:20px}'
        . '.card{background:#fff;border:1px solid #e3e3de;border-radius:14px;padding:36px;max-width:420px;width:100%;text-align:center}input{width:100%;box-sizing:border-box;padding:12px;border:1px solid #ccc;border-radius:8px;margin:12px 0}'
        . 'button{width:100%;padding:12px;background:#1c1c1a;color:#fff;border:0;border-radius:8px;cursor:pointer}.err{color:#b42318}</style></head><body><div class="card">'
        . '<h1>' . $store . '</h1>';
    if ($closed) echo '<p>We are briefly closed for maintenance. Please check back soon.</p>';
    else {
        echo '<p>This store is password protected.</p>'
            . (!empty($error) ? '<p class="err">' . e($error) . '</p>' : '')
            . '<form method="post">' . csrf_field()
            . '<input type="password" name="_store_password" placeholder="Store password" required autofocus>'
            . '<button type="submit">Enter store</button></form>';
    }
    echo '</div></body></html>';
    exit;
}

function sf_quick_checkout() {
    $slug = trim($_GET['slug'] ?? '');
    $pid = (int)($_GET['product_id'] ?? $_GET['id'] ?? 0);
    $product = $slug ? db_one("SELECT * FROM products WHERE slug = ? AND status = 'active'", [$slug])
                     : db_one("SELECT * FROM products WHERE id = ? AND status = 'active'", [$pid]);
    if (!$product) { flash('This product is no longer available.', 'error'); redirect('products'); }
    $variants = db_all("SELECT * FROM variants WHERE product_id = ? ORDER BY id ASC", [$product['id']]);
    $vid = (int)($_GET['variant'] ?? $_GET['variant_id'] ?? $_GET['v'] ?? 0);
    $variant = null;
    if ($variants) {
        foreach ($variants as $v) if ((int)$v['id'] === $vid) $variant = $v;
        if (!$variant) $variant = $variants[0];
        $vid = (int)$variant['id'];
        $stock = (int)$variant['stock'];
    } else { $vid = 0; $stock = (int)$product['stock']; }
    if ($stock <= 0) { flash('This product is out of stock.', 'error'); redirect('product/' . $product['slug']); }
    $qty = max(1, min($stock, (int)($_GET['qty'] ?? 1)));
    cart_add((int)$product['id'], $vid, $qty);
    if (!empty($_GET['coupon'])) $_SESSION['coupon'] = strtoupper(trim($_GET['coupon']));
    track_event('add_to_cart', $product['id'], (float)($variant['price'] ?? $product['price']) * $qty);
    redirect('checkout');
}

function sf_api_track() {
    header('Content-Type: application/json; charset=utf-8');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); echo json_encode(['ok' => false]); exit; }
    csrf_check();
    $event = trim($_POST['event'] ?? '');
    $allowed = ['page_leave', 'checkout_address', 'checkout_shipping', 'checkout_payment', 'plugin_view', 'plugin_click'];
    if (!in_array($event, $allowed, true)) { http_response_code(422); echo json_encode(['ok' => false]); exit; }
    $path = trim((string)($_POST['path'] ?? ''));
    if ($path === '') $path = parse_url($_SERVER['HTTP_REFERER'] ?? '/', PHP_URL_PATH) ?: '/';
    $path = '/' . ltrim(substr(parse_url($path, PHP_URL_PATH) ?: '/', 0, 500), '/');
    $base = base_path();
    if ($base !== '' && strpos($path, $base . '/') === 0) $path = substr($path, strlen($base));
    if ($path === '') $path = '/';
    $pageType = preg_replace('/[^a-z0-9_-]/', '', strtolower(trim($_POST['page_type'] ?? '')));
    if ($pageType === '') {
        $seg = trim($path, '/');
        $pageType = $seg === '' ? 'home' : explode('/', $seg)[0];
    }
    $pluginKey = preg_replace('/[^a-z_]/', '', trim($_POST['plugin_key'] ?? ''));
    if (strpos($event, 'plugin_') === 0) {
        $modules = ['countdown','gift','recommend','recent_purchase','marquee','float_button','coupon_popup','bundle','sticky_atc','exit_intent'];
        if (!in_array($pluginKey, $modules, true) || !plugin_on($pluginKey)) { echo json_encode(['ok' => true, 'ignored' => true]); exit; }
    }
    $duration = max(0, min(86400, (int)($_POST['duration'] ?? 0)));
    $isBounce = 0;
    if ($event === 'page_leave') {
        $sid = sl_session_id();
        $pv = db_one("SELECT COUNT(*) c FROM events WHERE session_id = ? AND event = 'pageview'", [$sid]);
        $isBounce = ((int)($pv['c'] ?? 0) <= 1 && $duration < 10) ? 1 : 0;
        // 回写最近一次同页 pageview 的停留时长，页面访问统计按 pageview 口径出数
        $last = db_one("SELECT id FROM events WHERE session_id = ? AND event = 'pageview' AND path = ? ORDER BY id DESC LIMIT 1", [$sid, $path]);
        if ($last) {
            try { db_exec("UPDATE events SET duration = ?, is_bounce = ? WHERE id = ?", [$duration, $isBounce, $last['id']]); }
            catch (Throwable $ex) {}
        }
    }
    track_event($event, !empty($_POST['product_id']) ? (int)$_POST['product_id'] : null, 0, null, [
        'path' => $path, 'page_type' => $pageType, 'duration' => $duration,
        'is_bounce' => $isBounce, 'plugin_key' => $pluginKey,
        'country' => $_SESSION['checkout_country'] ?? '',
        'ab_test_id' => $_SESSION['ab_test_id'] ?? null, 'ab_variant' => $_SESSION['ab_variant'] ?? null,
    ]);
    echo json_encode(['ok' => true]);
    exit;
}

function sf_currency_switch() {
    $code = strtoupper(trim($_REQUEST['code'] ?? ''));
    $ok = false;
    foreach (currencies_list() as $r) if (($r['code'] ?? '') === $code && !empty($r['enabled'])) $ok = true;
    if ($ok) $_SESSION['display_currency'] = $code;
    $back = trim((string)($_REQUEST['back'] ?? ''));
    if ($back === '' && !empty($_SERVER['HTTP_REFERER'])) {
        $ref = parse_url($_SERVER['HTTP_REFERER']);
        if (($ref['host'] ?? '') === ($_SERVER['HTTP_HOST'] ?? '')) $back = ($ref['path'] ?? '/') . (isset($ref['query']) ? '?' . $ref['query'] : '');
    }
    if ($back === '' || preg_match('#^https?://#', $back) || strpos($back, '//') === 0) $back = '';
    $base = base_path();
    if ($base !== '' && strpos($back, $base . '/') === 0) $back = substr($back, strlen($base) + 1);
    redirect(ltrim($back, '/'));
}

function sf_custom_file($route) {
    try { $row = db_one("SELECT * FROM custom_files WHERE path = ? AND active = 1", [$route]); }
    catch (Throwable $ex) { return false; }
    if (!$row) return false;
    $ext = strtolower(pathinfo($route, PATHINFO_EXTENSION));
    $types = ['txt' => 'text/plain', 'xml' => 'application/xml', 'json' => 'application/json',
              'html' => 'text/html', 'htm' => 'text/html', 'md' => 'text/markdown'];
    header('Content-Type: ' . ($types[$ext] ?? 'text/plain') . '; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo $row['content'];
    exit;
}

function sf_proxy_rule($route) {
    try { $row = db_one("SELECT * FROM proxy_rules WHERE source_path = ? AND active = 1", [$route]); }
    catch (Throwable $ex) { return false; }
    if (!$row) return false;
    $target = $row['target_url'];
    if (!proxy_target_allowed($target)) { http_response_code(502); echo 'Proxy target is not allowed.'; exit; }
    $qs = $_SERVER['QUERY_STRING'] ?? '';
    if ($qs !== '') $target .= (strpos($target, '?') === false ? '?' : '&') . $qs;
    if (($row['mode'] ?? 'redirect') !== 'proxy') {
        header('Location: ' . $target, true, 302);
        exit;
    }
    $headers = [];
    if (!empty($row['forward_headers'])) {
        if (!empty($_SERVER['HTTP_USER_AGENT'])) $headers[] = 'User-Agent: ' . $_SERVER['HTTP_USER_AGENT'];
        if (!empty($_SERVER['HTTP_ACCEPT_LANGUAGE'])) $headers[] = 'Accept-Language: ' . $_SERVER['HTTP_ACCEPT_LANGUAGE'];
        if (!empty($_SERVER['HTTP_REFERER'])) $headers[] = 'Referer: ' . $_SERVER['HTTP_REFERER'];
    }
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $body = ($method === 'POST') ? file_get_contents('php://input') : null;
    if ($method === 'POST' && !empty($_SERVER['CONTENT_TYPE'])) $headers[] = 'Content-Type: ' . $_SERVER['CONTENT_TYPE'];
    $status = 502; $contentType = 'text/plain; charset=utf-8'; $response = 'Proxy request failed.';
    if (function_exists('curl_init')) {
        $ch = curl_init($target);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 15,
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        ]);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        $response = (string)curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE) ?: 502;
        $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?: $contentType;
        $redirectUrl = curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        curl_close($ch);
        if ($status >= 300 && $status < 400 && $redirectUrl) {
            if (!proxy_target_allowed($redirectUrl)) { http_response_code(502); echo 'Proxy redirect is not allowed.'; exit; }
            header('Location: ' . $redirectUrl, true, $status);
            exit;
        }
    } else {
        $ctx = stream_context_create(['http' => [
            'method' => $method, 'timeout' => 15, 'ignore_errors' => true, 'follow_location' => 0,
            'header' => implode("\r\n", $headers), 'content' => $body,
        ]]);
        $response = (string)@file_get_contents($target, false, $ctx);
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) $status = (int)$m[1];
        foreach (($http_response_header ?? []) as $h) if (stripos($h, 'Content-Type:') === 0) $contentType = trim(substr($h, 13));
    }
    http_response_code($status);
    header('Content-Type: ' . $contentType);
    header('X-Content-Type-Options: nosniff');
    echo substr($response, 0, 2 * 1024 * 1024);
    exit;
}

function sf_api_v1($resource) {
    header('Content-Type: application/json; charset=utf-8');
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    $token = '';
    if (preg_match('/^Bearer\s+(.+)$/i', $auth, $m)) $token = trim($m[1]);
    elseif (!empty($_SERVER['HTTP_X_API_TOKEN'])) $token = trim($_SERVER['HTTP_X_API_TOKEN']);
    if ($token === '') { http_response_code(401); echo json_encode(['error' => 'missing token']); exit; }
    $row = db_one("SELECT t.*, a.active AS app_active, a.scopes AS app_scopes FROM access_tokens t
                   LEFT JOIN api_apps a ON a.id = t.app_id WHERE t.token_hash = ?", [hash('sha256', $token)]);
    if (!$row || !empty($row['revoked']) || empty($row['app_active'])) {
        http_response_code(401); echo json_encode(['error' => 'invalid token']); exit;
    }
    if (!empty($row['expires_at']) && strtotime($row['expires_at']) < time()) {
        http_response_code(401); echo json_encode(['error' => 'token expired']); exit;
    }
    $scopes = array_map('trim', explode(',', (string)($row['scopes'] ?: $row['app_scopes'])));
    if (!in_array($resource, $scopes, true) && !in_array('*', $scopes, true)) {
        http_response_code(403); echo json_encode(['error' => 'scope not allowed']); exit;
    }
    try { db_exec("UPDATE access_tokens SET last_used_at = CURRENT_TIMESTAMP WHERE id = ?", [$row['id']]); } catch (Throwable $ex) {}
    $limit = max(1, min(100, (int)($_GET['limit'] ?? 50)));
    $offset = max(0, (int)($_GET['offset'] ?? 0));
    if ($resource === 'products') {
        $rows = db_all("SELECT id, slug, title, subtitle, description, price, compare_price, stock, sku, barcode, weight, status,
                        category_id, featured, supplier, product_type, is_virtual, sort_order, tags, created_at
                        FROM products ORDER BY id DESC LIMIT ? OFFSET ?", [$limit, $offset]);
        foreach ($rows as &$r) {
            $r['image'] = product_image($r);
            $r['variants'] = db_all("SELECT id, option1, option2, price, compare_price, stock, sku, barcode, weight, image FROM variants WHERE product_id = ?", [$r['id']]);
        }
        unset($r);
    } elseif ($resource === 'orders') {
        $rows = db_all("SELECT id, order_no, customer_id, email, name, phone, country, province, city, address, postcode,
                        shipping_method, shipping_fee, subtotal, discount, promo_discount, shipping_discount, points_discount, points_used,
                        tax_amount, tip_amount, total, coupon_code, payment_method, status, tracking_no, carrier, source,
                        utm_source, utm_campaign, is_test, created_at, paid_at, shipped_at
                        FROM orders ORDER BY id DESC LIMIT ? OFFSET ?", [$limit, $offset]);
        foreach ($rows as &$r) $r['items'] = db_all("SELECT product_id, variant_id, title, variant_label, price, qty FROM order_items WHERE order_id = ?", [$r['id']]);
        unset($r);
    } elseif ($resource === 'customers') {
        $rows = db_all("SELECT id, email, name, phone, country, city, address, postcode, points, tags, group_name, subscribed, created_at
                        FROM customers ORDER BY id DESC LIMIT ? OFFSET ?", [$limit, $offset]);
    } else {
        http_response_code(404); echo json_encode(['error' => 'not found']); exit;
    }
    echo json_encode(['data' => $rows, 'limit' => $limit, 'offset' => $offset], JSON_UNESCAPED_UNICODE);
    exit;
}

function sf_email_open() {
    $token = trim($_GET['t'] ?? '');
    if ($token !== '') {
        try {
            db_exec("UPDATE email_log SET opened_at = COALESCE(opened_at, CURRENT_TIMESTAMP),
                     status = CASE WHEN status IN ('sent','delivered') THEN 'opened' ELSE status END WHERE token = ?", [$token]);
        } catch (Throwable $ex) {}
    }
    header('Content-Type: image/gif');
    header('Cache-Control: no-store');
    echo base64_decode('R0lGODlhAQABAJAAAP8AAAAAACH5BAUQAAAALAAAAAABAAEAAAICBAEAOw==');
    exit;
}
function sf_email_click() {
    $token = trim($_GET['t'] ?? '');
    $url = trim($_GET['u'] ?? '');
    if ($token !== '') {
        try {
            db_exec("UPDATE email_log SET clicked_at = COALESCE(clicked_at, CURRENT_TIMESTAMP),
                     opened_at = COALESCE(opened_at, CURRENT_TIMESTAMP), status = 'clicked' WHERE token = ?", [$token]);
        } catch (Throwable $ex) {}
    }
    if (!preg_match('#^https?://#', $url)) redirect('');
    header('Location: ' . $url, true, 302);
    exit;
}
