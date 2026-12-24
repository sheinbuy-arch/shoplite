<?php
// ShopLite 独立站 - 通用函数
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function base_path() {
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    return ($dir === '/' || $dir === '.') ? '' : rtrim($dir, '/');
}
function url($path = '') {
    return base_path() . '/' . ltrim($path, '/');
}
function asset_url($path) { return url($path); }

function redirect($path) {
    header('Location: ' . (preg_match('#^https?://#', $path) ? $path : url($path)));
    exit;
}

function csrf_token() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_field() { return '<input type="hidden" name="_csrf" value="' . csrf_token() . '">'; }
function csrf_check() {
    if (($_POST['_csrf'] ?? '') !== ($_SESSION['csrf'] ?? '')) {
        http_response_code(419);
        exit('CSRF token mismatch. Please go back and retry.');
    }
}

function flash($msg = null, $type = 'ok') {
    if ($msg !== null) { $_SESSION['flash'] = ['msg' => $msg, 'type' => $type]; return null; }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function slugify($text) {
    $text = strtolower(trim((string)$text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    $text = trim($text, '-');
    return $text !== '' ? $text : 'item-' . substr(md5(uniqid('', true)), 0, 6);
}

// 安全除法：分母为 0（含 MySQL 返回的 "0.00" 字符串）时返回默认值，避免 DivisionByZeroError
function safe_div($num, $den, $default = 0) {
    $den = (float)$den;
    return $den == 0.0 ? $default : (float)$num / $den;
}
function money($amount) {
    // 前台按访客所选展示货币换算；后台与结算口径始终为基础货币
    if (function_exists('money_display') && function_exists('is_admin_route') && !is_admin_route()
        && !empty($_SESSION['display_currency']) && $_SESSION['display_currency'] !== setting('currency', 'USD')) {
        return money_display($amount);
    }
    $cur = setting('currency', 'USD');
    $symbols = ['USD' => '$', 'EUR' => '€', 'GBP' => '£', 'CNY' => '¥', 'JPY' => '¥', 'AUD' => 'A$', 'CAD' => 'C$'];
    $sym = $symbols[$cur] ?? ($cur . ' ');
    return $sym . number_format((float)$amount, 2);
}
function money_base($amount) {
    $cur = setting('currency', 'USD');
    $symbols = ['USD' => '$', 'EUR' => '€', 'GBP' => '£', 'CNY' => '¥', 'JPY' => '¥', 'AUD' => 'A$', 'CAD' => 'C$'];
    $sym = $symbols[$cur] ?? ($cur . ' ');
    return $sym . number_format((float)$amount, 2);
}

function setting($key, $default = '') {
    global $SETTINGS;
    return (isset($SETTINGS[$key]) && $SETTINGS[$key] !== '') ? $SETTINGS[$key] : $default;
}
function save_setting($key, $value) {
    global $DB, $SETTINGS;
    $stmt = $DB->prepare("SELECT k FROM settings WHERE k = ?");
    $stmt->execute([$key]);
    if ($stmt->fetch()) {
        $DB->prepare("UPDATE settings SET v = ? WHERE k = ?")->execute([(string)$value, $key]);
    } else {
        $DB->prepare("INSERT INTO settings (k, v) VALUES (?, ?)")->execute([$key, (string)$value]);
    }
    $SETTINGS[$key] = (string)$value;
}

function db_all($sql, $params = []) {
    global $DB;
    $stmt = $DB->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
function db_one($sql, $params = []) {
    $rows = db_all($sql, $params);
    return $rows ? $rows[0] : null;
}
function db_exec($sql, $params = []) {
    global $DB;
    $stmt = $DB->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function product_image($product) {
    if (!empty($product['image'])) return $product['image'];
    $row = db_one("SELECT path FROM product_images WHERE product_id = ? ORDER BY sort ASC, id ASC LIMIT 1", [$product['id']]);
    return $row ? $row['path'] : 'assets/demo/placeholder.svg';
}
// Shopify CDN 图片 URL 规范化为大图：去掉 _small/_medium/_300x 等尺寸后缀，
// width 参数小于 1200 时提升到 1600（去掉 height 避免裁切）。非 Shopify 远程图原样返回。
function sl_large_image_url($src) {
    $src = trim((string)$src);
    if ($src === '' || !preg_match('#^https?://#i', $src)) return $src;
    $host = strtolower((string)parse_url($src, PHP_URL_HOST));
    if (strpos($host, 'cdn.shopify.com') === false && strpos($host, 'shopifycdn') === false) return $src;
    $parts = parse_url($src);
    $path = $parts['path'] ?? '';
    // 尺寸后缀：_pico/_icon/_thumb/_small/_compact/_medium/_large/_grande/_original/_master/_300x/_300x300/_x300（可带 _crop_center 等）
    $path = preg_replace('#_(?:pico|icon|thumb|small|compact|medium|large|grande|original|master|\d+x\d*|x\d+)(?:_crop_(?:top|bottom|left|right|center))?(\.[a-zA-Z0-9]+)$#', '$1', $path);
    $query = [];
    if (!empty($parts['query'])) parse_str($parts['query'], $query);
    $w = isset($query['width']) ? (int)$query['width'] : 0;
    if ($w > 0 && $w < 1200) $query['width'] = 1600;
    unset($query['height']);
    $url = ($parts['scheme'] ?? 'https') . '://' . $host . (isset($parts['port']) ? ':' . $parts['port'] : '') . $path;
    if ($query) $url .= '?' . http_build_query($query);
    return $url;
}
// 系统类标签（导入/喂给/过滤用）前台默认隐藏：feed、filter-*、exclude-*、hidden、_ 前缀等
function sl_is_system_tag($t) {
    $name = strtolower(trim((string)(is_array($t) ? ($t['name'] ?? '') : $t)));
    $slug = strtolower(trim((string)(is_array($t) ? ($t['slug'] ?? '') : '')));
    foreach ([$name, $slug] as $v) {
        if ($v === '') continue;
        if ($v[0] === '_') return true;
        if (preg_match('/^(feed|filter|exclude|hidden|internal|system|sync|import|google|facebook|meta)([-_ ]|$)/', $v)) return true;
        if (preg_match('/(^|[-_ ])(filter|exclude|hidden)[-_]/', $v)) return true;
    }
    return false;
}
// 详情主图源图请求 1000x1000（Shopify CDN 裁切参数；非 Shopify 原样）
function sl_detail_image_url($src) {
    $src = img_src($src);
    if (!preg_match('#^https?://#i', (string)$src)) return $src;
    $host = strtolower((string)parse_url($src, PHP_URL_HOST));
    if (strpos($host, 'cdn.shopify.com') === false && strpos($host, 'shopifycdn') === false) return $src;
    $parts = parse_url($src);
    $query = [];
    if (!empty($parts['query'])) parse_str($parts['query'], $query);
    $query['width'] = 1000; $query['height'] = 1000; $query['crop'] = 'center';
    return ($parts['scheme'] ?? 'https') . '://' . $host . (isset($parts['port']) ? ':' . $parts['port'] : '')
        . ($parts['path'] ?? '') . '?' . http_build_query($query);
}
function img_src($path) {
    if (preg_match('#^https?://#', (string)$path)) return sl_large_image_url($path);
    return url($path);
}
// 后台缩略图：Shopify CDN 只请求 200px 小图，避免列表每行拉 1600 大图导致图片列长时间空白
function sl_thumb_src($path) {
    $src = trim((string)$path);
    if (!preg_match('#^https?://#i', $src)) return url($src);
    $host = strtolower((string)parse_url($src, PHP_URL_HOST));
    if (strpos($host, 'cdn.shopify.com') === false && strpos($host, 'shopifycdn') === false) return $src;
    $parts = parse_url($src);
    $pathOnly = preg_replace('#_(?:pico|icon|thumb|small|compact|medium|large|grande|original|master|\d+x\d*|x\d+)(?:_crop_(?:top|bottom|left|right|center))?(\.[a-zA-Z0-9]+)$#', '$1', $parts['path'] ?? '');
    $query = [];
    if (!empty($parts['query'])) parse_str($parts['query'], $query);
    $query['width'] = 200;
    unset($query['height'], $query['crop']);
    return ($parts['scheme'] ?? 'https') . '://' . $host . (isset($parts['port']) ? ':' . $parts['port'] : '')
        . $pathOnly . '?' . http_build_query($query);
}

// 纯文本渲染：空行分段，- 开头为列表（描述/政策页共用）
function sl_render_text($text) {
    $html = ''; $inList = false;
    foreach (preg_split('/\r?\n/', trim((string)$text)) as $line) {
        $line = trim($line);
        if ($line === '') { if ($inList) { $html .= '</ul>'; $inList = false; } continue; }
        if (strpos($line, '- ') === 0) {
            if (!$inList) { $html .= '<ul>'; $inList = true; }
            $html .= '<li>' . e(substr($line, 2)) . '</li>';
        } else {
            if ($inList) { $html .= '</ul>'; $inList = false; }
            $html .= '<p>' . e($line) . '</p>';
        }
    }
    if ($inList) $html .= '</ul>';
    return $html;
}

function order_status_label($status) {
    $map = ['pending' => '支付中', 'paid' => '待发货', 'shipped' => '已发货',
            'completed' => '已完成', 'cancelled' => '已作废', 'refunding' => '支付中（退款）'];
    return $map[$status] ?? $status;
}
function order_status_en($status) {
    $map = ['pending' => 'Pending payment', 'paid' => 'Paid', 'shipped' => 'Shipped',
            'completed' => 'Completed', 'cancelled' => 'Cancelled', 'refunding' => 'Refunding'];
    return $map[$status] ?? $status;
}
