<?php
// ShopLite v1.3.1 - Shopify 商品导入（单向导入工具，非渠道同步）
// 三种方式：店铺域名批量拉取 /products.json、单个商品链接、Shopify 导出 CSV。
// 流程：拉取/解析 -> 预览勾选 -> 分批导入 -> 结果报告。
// v1.3.8 兼容模式：有些服务器（宝塔 WAF/mod_security）会拦截 fetch+FormData 的 AJAX POST（HTTP 403），
// 但普通表单 POST（预览拉取）能通。导入默认「自动」：先 AJAX，遇 403 自动降级为普通表单分段导入
// （每段 50 件、输出进度页并自动提交下一段，与预览同为普通 urlencoded 表单请求）；
// 也可在导入页手动选兼容模式，或用连通性测试分别测普通表单/AJAX 两种 POST 定位拦截层。
// 大批量健壮性：图片默认先远程入库、导入后分批补下载，避免图片下载拖死整批；
// 单件失败不中断整批；进度存服务端任务，中断/刷新后可断点续传。
// 安全：SSRF 防护（仅 http/https、拒绝内网/localhost、DNS 解析校验 + curl resolve 钉 IP、
// 重定向逐跳复检、响应大小上限、超时）；导入需管理员登录 + CSRF。
// 请仅导入自己店铺或已获授权的商品。

define('SI_MAX_PRODUCTS', 1000);     // 单次批量拉取上限
define('SI_PAGE_LIMIT', 250);        // products.json 每页
define('SI_JSON_MAX_BYTES', 8388608);  // 8MB
define('SI_IMAGE_MAX_BYTES', 10485760); // 10MB
define('SI_CSV_MAX_BYTES', 20971520);   // 20MB
define('SI_BATCH_SIZE', 5);            // 旧分批接口默认每批件数（兼容保留）
define('SI_JOB_STEP', 50);             // 服务端任务每步处理件数（1000 件约 20 个请求，避免高频请求触发 WAF）
define('SI_CACHE_TTL', 7200);          // 预览缓存有效期（秒）
define('SI_BATCH_TIME_BUDGET', 18);    // 单请求图片下载时间预算（秒），超了先保留远程图
define('SI_IMAGE_TIMEOUT', 8);         // 单张图片下载超时（秒）

/* ================= 安全抓取 ================= */

// 校验 URL 可抓取：返回 [ok, 错误信息, 解析出的公网 IP]
function si_url_check($url) {
    $parts = parse_url((string)$url);
    if (!$parts || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])) {
        return [false, '链接格式不对，需要以 http:// 或 https:// 开头。', null];
    }
    if (!empty($parts['user']) || !empty($parts['pass'])) {
        return [false, '链接里不能带账号密码，请去掉后重试。', null];
    }
    $port = $parts['port'] ?? null;
    if ($port !== null && !in_array((int)$port, [80, 443], true)) {
        return [false, '只支持标准端口（80/443）的店铺链接。', null];
    }
    $host = strtolower(trim($parts['host'], '[]'));
    if ($host === 'localhost' || substr($host, -6) === '.local' || substr($host, -9) === '.internal') {
        return [false, '不能导入内网/localhost 地址，请填公网可访问的店铺域名。', null];
    }
    $ips = [];
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        $ips = [$host];
    } else {
        $v4 = gethostbynamel($host);
        if (is_array($v4)) $ips = array_merge($ips, $v4);
        if (function_exists('dns_get_record')) {
            $aaaa = @dns_get_record($host, DNS_AAAA);
            if (is_array($aaaa)) foreach ($aaaa as $r) if (!empty($r['ipv6'])) $ips[] = $r['ipv6'];
        }
    }
    if (!$ips) return [false, '域名「' . $host . '」解析不到 IP，请检查拼写，或确认该域名已生效。', null];
    foreach ($ips as $ip) {
        $flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
        if (strpos($ip, ':') !== false) $flags |= FILTER_FLAG_IPV6; else $flags |= FILTER_FLAG_IPV4;
        if (filter_var($ip, FILTER_VALIDATE_IP, $flags) === false) {
            return [false, '该域名指向内网/保留地址，已拒绝（防 SSRF）。请填公网店铺域名。', null];
        }
    }
    return [true, '', $ips[0]];
}

// 安全 GET：手动跟随重定向并逐跳复检；返回 [ok, body, httpCode, error, finalUrl, contentType]
function si_http_get($url, $maxBytes, $timeout = 25) {
    $current = (string)$url;
    for ($hop = 0; $hop <= 3; $hop++) {
        list($ok, $err, $ip) = si_url_check($current);
        if (!$ok) return [false, '', 0, $err, $current, ''];
        if (!function_exists('curl_init')) {
            return [false, '', 0, '服务器未启用 PHP curl 扩展，无法在线拉取。请在宝塔 PHP 设置里启用 curl，或改用 CSV 导入。', $current, ''];
        }
        $body = '';
        $tooBig = false;
        $ch = curl_init($current);
        $parts = parse_url($current);
        $host = strtolower(trim($parts['host'], '[]'));
        $port = (int)($parts['port'] ?? (strtolower($parts['scheme']) === 'https' ? 443 : 80));
        $opts = [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; ShopLiteImporter/1.3)',
            CURLOPT_HTTPHEADER => ['Accept: application/json, text/plain, */*'],
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$body, &$tooBig, $maxBytes) {
                if (strlen($body) + strlen($chunk) > $maxBytes) { $tooBig = true; return 0; }
                $body .= $chunk;
                return strlen($chunk);
            },
        ];
        // DNS 钉 IP：防校验后 DNS 被换成内网地址（rebinding）
        if (!filter_var($host, FILTER_VALIDATE_IP) && $ip) {
            $opts[CURLOPT_RESOLVE] = [$host . ':' . $port . ':' . $ip];
        }
        curl_setopt_array($ch, $opts);
        $execOk = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ctype = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $redirect = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        $curlErr = curl_error($ch);
        curl_close($ch);
        if ($tooBig) return [false, '', $code, '返回内容超过大小上限（' . round($maxBytes / 1048576) . 'MB），已中止。商品太多时请改用 Shopify 后台导出 CSV 再导入。', $current, $ctype];
        if ($execOk === false && $code === 0) {
            return [false, '', 0, '连接失败：' . ($curlErr !== '' ? $curlErr : '无法连接目标站点') . '。请确认店铺能正常打开，或稍后再试。', $current, $ctype];
        }
        if (in_array($code, [301, 302, 303, 307, 308], true) && $redirect !== '') {
            $current = $redirect;
            continue;
        }
        return [true, $body, $code, '', $current, $ctype];
    }
    return [false, '', 0, '重定向次数太多（超过 3 次），请直接填店铺最终域名。', $current, ''];
}

// HTTP 状态 -> 说人话的失败原因
function si_http_error_text($code, $what) {
    if ($code === 401 || $code === 403) {
        return $what . '被对方拒绝（HTTP ' . $code . '）：店铺可能开了访问密码、地区限制或防爬拦截。'
            . '请先在浏览器无痕窗口打开该链接确认能看；若是自己的店，可临时关闭店铺密码，或在 Shopify 后台导出 CSV 用下方 CSV 方式导入。';
    }
    if ($code === 404) {
        return $what . '不存在（HTTP 404）：这个站可能不是 Shopify 店铺，或对方关闭了商品数据接口。'
            . '请确认域名无误；若是自己的店，请用 Shopify 后台导出 CSV 导入。';
    }
    if ($code === 429) return $what . '被限流（HTTP 429）：请求太频繁，请等几分钟再试，或改用 CSV 导入。';
    if ($code >= 500) return $what . '对方服务器出错（HTTP ' . $code . '），请稍后再试。';
    return $what . '失败（HTTP ' . $code . '），请确认链接能在浏览器正常打开后重试，或改用 CSV 导入。';
}

/* ================= 数据规范化 ================= */

function si_money($v, $cents = false) {
    $n = is_numeric($v) ? (float)$v : 0.0;
    if ($cents) $n = $n / 100;
    return round(max(0, $n), 2);
}
function si_weight_kg($grams, $weight, $unit) {
    if (is_numeric($grams) && (float)$grams > 0) return round((float)$grams / 1000, 3);
    if (!is_numeric($weight) || (float)$weight <= 0) return 0;
    $w = (float)$weight;
    switch (strtolower((string)$unit)) {
        case 'g': return round($w / 1000, 3);
        case 'lb': return round($w * 0.453592, 3);
        case 'oz': return round($w * 0.0283495, 3);
        default: return round($w, 3); // kg
    }
}
function si_tags_array($tags) {
    if (is_array($tags)) $list = $tags;
    else $list = explode(',', (string)$tags);
    $out = [];
    foreach ($list as $t) { $t = trim((string)$t); if ($t !== '' && !in_array($t, $out, true)) $out[] = $t; }
    return $out;
}

// Shopify 单个商品（products.json 条目 / 单商品 .json / .js）-> 统一结构
function si_normalize_product($p, $cents = false) {
    if (!is_array($p) || empty($p['title'])) return null;
    $handle = trim((string)($p['handle'] ?? ''));
    if ($handle === '') $handle = slugify($p['title']);
    // 图片
    $images = [];
    $imageById = [];
    $imageByVariantId = [];
    if (!empty($p['images']) && is_array($p['images'])) {
        foreach ($p['images'] as $img) {
            if (is_string($img)) { $src = $img; $id = null; $pos = count($images); }
            else { $src = (string)($img['src'] ?? ''); $id = $img['id'] ?? null; $pos = (int)($img['position'] ?? count($images)); }
            $src = si_fix_image_url($src);
            if ($src === '') continue;
            $images[] = ['src' => $src, 'position' => $pos, 'id' => $id];
            if ($id !== null) $imageById[(string)$id] = $src;
            // 新版 products.json：变体图映射在 images[].variant_ids 里
            if (is_array($img) && !empty($img['variant_ids']) && is_array($img['variant_ids'])) {
                foreach ($img['variant_ids'] as $vid) {
                    if (!isset($imageByVariantId[(string)$vid])) $imageByVariantId[(string)$vid] = $src;
                }
            }
        }
    }
    if (!$images && !empty($p['image'])) {
        $src = is_array($p['image']) ? (string)($p['image']['src'] ?? '') : (string)$p['image'];
        $src = si_fix_image_url($src);
        if ($src !== '') $images[] = ['src' => $src, 'position' => 0, 'id' => null];
    }
    if (!$images && !empty($p['featured_image'])) {
        $src = si_fix_image_url((string)$p['featured_image']);
        if ($src !== '') $images[] = ['src' => $src, 'position' => 0, 'id' => null];
    }
    usort($images, function ($a, $b) { return $a['position'] <=> $b['position']; });
    // 选项
    $options = [];
    if (!empty($p['options']) && is_array($p['options'])) {
        foreach (array_slice($p['options'], 0, 3) as $opt) {
            if (is_string($opt)) { $name = $opt; $values = []; }
            else { $name = (string)($opt['name'] ?? ''); $values = array_values(array_filter(array_map('strval', (array)($opt['values'] ?? [])))); }
            if (trim($name) !== '') $options[] = ['name' => trim($name), 'values' => $values];
        }
    }
    // 变体
    $variants = [];
    foreach ((array)($p['variants'] ?? []) as $v) {
        if (!is_array($v)) continue;
        $imgSrc = '';
        if (!empty($v['image_id']) && isset($imageById[(string)$v['image_id']])) $imgSrc = $imageById[(string)$v['image_id']];
        if ($imgSrc === '' && !empty($v['id']) && isset($imageByVariantId[(string)$v['id']])) $imgSrc = $imageByVariantId[(string)$v['id']];
        if ($imgSrc === '' && !empty($v['featured_image'])) {
            $imgSrc = si_fix_image_url(is_array($v['featured_image']) ? (string)($v['featured_image']['src'] ?? '') : (string)$v['featured_image']);
        }
        $qty = null;
        if (isset($v['inventory_quantity']) && is_numeric($v['inventory_quantity'])) $qty = (int)$v['inventory_quantity'];
        elseif (isset($v['inventory']) && is_numeric($v['inventory'])) $qty = (int)$v['inventory'];
        $available = array_key_exists('available', $v) ? (bool)$v['available'] : ($qty === null || $qty > 0);
        if ($qty === null) $qty = $available ? 999 : 0; // 来源未给数量：有货按 999 入库，导入后可改
        $variants[] = [
            'o1' => trim((string)($v['option1'] ?? '')), 'o2' => trim((string)($v['option2'] ?? '')),
            'o3' => trim((string)($v['option3'] ?? '')),
            'sku' => trim((string)($v['sku'] ?? '')),
            'price' => si_money($v['price'] ?? 0, $cents),
            'compare_price' => si_money($v['compare_at_price'] ?? 0, $cents),
            'cost_price' => si_money($v['cost'] ?? 0, $cents),
            'stock' => max(0, $qty), 'available' => $available,
            'weight' => si_weight_kg($v['grams'] ?? null, $v['weight'] ?? null, $v['weight_unit'] ?? 'kg'),
            'barcode' => trim((string)($v['barcode'] ?? '')),
            'image' => $imgSrc,
        ];
    }
    if (!$variants) {
        $variants[] = ['o1' => '', 'o2' => '', 'o3' => '', 'sku' => '', 'price' => si_money($p['price'] ?? 0, $cents),
            'compare_price' => si_money($p['compare_at_price'] ?? 0, $cents), 'cost_price' => 0,
            'stock' => !empty($p['available']) ? 999 : 0, 'available' => !empty($p['available']),
            'weight' => 0, 'barcode' => '', 'image' => ''];
    }
    // 单一 Default Title 变体 -> 无规格商品
    $isDefaultOnly = count($variants) === 1
        && (count($options) === 0 || (count($options) === 1 && strtolower($options[0]['name']) === 'title'))
        && in_array(strtolower($variants[0]['o1']), ['', 'default title'], true)
        && $variants[0]['o2'] === '' && $variants[0]['o3'] === '';
    if ($isDefaultOnly) $options = [];
    // 选项值补全（.js 的 options 可能只有名字）
    foreach ($options as $i => $opt) {
        if (!$opt['values']) {
            $key = 'o' . ($i + 1);
            foreach ($variants as $v) if ($v[$key] !== '' && !in_array($v[$key], $options[$i]['values'], true)) $options[$i]['values'][] = $v[$key];
        }
    }
    $body = (string)($p['body_html'] ?? ($p['description'] ?? ''));
    return [
        'handle' => slugify($handle),
        'title' => trim((string)$p['title']),
        'body_html' => $body,
        'vendor' => trim((string)($p['vendor'] ?? '')),
        'type' => trim((string)($p['product_type'] ?? ($p['type'] ?? ''))),
        'tags' => si_tags_array($p['tags'] ?? []),
        'source_status' => isset($p['published_at']) && $p['published_at'] ? 'active' : (isset($p['status']) ? (string)$p['status'] : 'active'),
        'options' => $options,
        'variants' => $variants,
        'is_default_only' => $isDefaultOnly,
        'images' => array_map(function ($i) { return $i['src']; }, $images),
        'seo_title' => trim((string)($p['seo_title'] ?? '')),
        'seo_desc' => trim((string)($p['seo_desc'] ?? '')),
    ];
}

function si_fix_image_url($src) {
    $src = trim((string)$src);
    if ($src === '') return '';
    if (strpos($src, '//') === 0) $src = 'https:' . $src;
    if (!preg_match('#^https?://#i', $src)) return '';
    return function_exists('sl_large_image_url') ? sl_large_image_url($src) : $src;
}

/* ================= 三种来源拉取 ================= */

// 输入域名/店铺链接 -> [scheme://host, 错误]
function si_store_base($input) {
    $input = trim((string)$input);
    if ($input === '') return [null, '请填 Shopify 店铺域名，例如 your-store.myshopify.com 或 www.yourbrand.com。'];
    if (!preg_match('#^https?://#i', $input)) $input = 'https://' . $input;
    $parts = parse_url($input);
    if (!$parts || empty($parts['host'])) return [null, '域名格式不对，请填类似 your-store.myshopify.com 的地址。'];
    $host = strtolower($parts['host']);
    // 若粘贴的是商品链接，提示改用单个商品方式（但仍按店铺处理也可，取域名即可）
    return ['https://' . $host, ''];
}

// 店铺批量：分页拉 /products.json
function si_fetch_store($input) {
    list($base, $err) = si_store_base($input);
    if ($base === null) return [false, $err, [], ''];
    $products = [];
    $truncated = false;
    for ($page = 1; $page <= 20; $page++) {
        $url = $base . '/products.json?limit=' . SI_PAGE_LIMIT . '&page=' . $page;
        list($ok, $body, $code, $fetchErr) = si_http_get($url, SI_JSON_MAX_BYTES);
        if (!$ok) return [false, $fetchErr, [], $base];
        if ($code !== 200) {
            if ($page > 1 && $products) break;
            return [false, si_http_error_text($code, '拉取商品列表'), [], $base];
        }
        $data = json_decode($body, true);
        if (!is_array($data) || !isset($data['products']) || !is_array($data['products'])) {
            return [false, '对方返回的不是 Shopify 商品数据（products.json 格式不对）。这个站可能不是 Shopify 店铺，或被防火墙返回了验证页。'
                . '请在浏览器打开 ' . $base . '/products.json 看看；若是自己的店，请用 Shopify 后台导出 CSV 导入。', [], $base];
        }
        if (!$data['products']) break;
        foreach ($data['products'] as $p) {
            $n = si_normalize_product($p, false);
            if ($n) $products[] = $n;
            if (count($products) >= SI_MAX_PRODUCTS) { $truncated = true; break 2; }
        }
        if (count($data['products']) < SI_PAGE_LIMIT) break;
    }
    if (!$products) {
        return [false, '拉取成功但店铺里没有可导入的商品（products.json 为空）。若商品是草稿/未上架，公开接口拉不到，请用 Shopify 后台导出 CSV 导入。', [], $base];
    }
    $note = $truncated ? '店铺商品超过 ' . SI_MAX_PRODUCTS . ' 件，本次只拉了前 ' . SI_MAX_PRODUCTS . ' 件；其余请分批或用 CSV 导入。' : '';
    return [true, $note, $products, $base];
}

// 单个商品链接
function si_fetch_single($input) {
    $input = trim((string)$input);
    if ($input === '') return [false, '请粘贴商品页链接，例如 https://your-store.com/products/xxx。', [], ''];
    if (!preg_match('#^https?://#i', $input)) $input = 'https://' . $input;
    $parts = parse_url($input);
    if (!$parts || empty($parts['host'])) return [false, '链接格式不对，请粘贴完整的商品页链接。', [], ''];
    $path = (string)($parts['path'] ?? '');
    if (!preg_match('#/products/([A-Za-z0-9\-_]+)#', $path, $m)) {
        return [false, '链接里没找到 /products/商品名，这看起来不是 Shopify 商品页链接。若要整店导入，请用上方「店铺域名批量」；单个商品请粘贴商品详情页链接。', [], ''];
    }
    $base = 'https://' . strtolower($parts['host']);
    $handle = $m[1];
    // 先试 .json（字段全、含库存），再试 .js（价格为分）
    $lastErr = '';
    foreach ([['.json', false], ['.js', true]] as $try) {
        $url = $base . '/products/' . $handle . $try[0];
        list($ok, $body, $code, $fetchErr) = si_http_get($url, SI_JSON_MAX_BYTES);
        if (!$ok) { $lastErr = $fetchErr; continue; }
        if ($code !== 200) { $lastErr = si_http_error_text($code, '拉取该商品'); continue; }
        $data = json_decode($body, true);
        if (!is_array($data)) { $lastErr = '对方返回的不是商品数据，可能被防火墙拦截返回了验证页。请用 CSV 方式导入。'; continue; }
        $raw = isset($data['product']) && is_array($data['product']) ? $data['product'] : $data;
        $n = si_normalize_product($raw, $try[1]);
        if ($n) return [true, '', [$n], $base];
        $lastErr = '商品数据不完整（缺标题），无法导入。';
    }
    return [false, $lastErr !== '' ? $lastErr : '拉取失败，请确认链接能在浏览器正常打开。', [], $base];
}

// Shopify CSV 解析（按 Handle 分组）
function si_parse_csv($path) {
    $fh = @fopen($path, 'r');
    if (!$fh) return [false, 'CSV 文件读取失败，请重新上传。', []];
    $header = fgetcsv($fh);
    if (!$header) { fclose($fh); return [false, 'CSV 是空的，请确认选的是 Shopify 导出的商品 CSV。', []]; }
    $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$header[0]);
    $col = [];
    foreach ($header as $i => $h) $col[strtolower(trim((string)$h))] = $i;
    if (!isset($col['handle']) || !isset($col['title'])) {
        fclose($fh);
        return [false, '这不像 Shopify 商品 CSV：缺少 Handle / Title 列。请在 Shopify 后台「商品 → 导出」下载 CSV 后再上传。', []];
    }
    $get = function ($row, $name) use ($col) {
        $k = strtolower($name);
        return isset($col[$k]) && isset($row[$col[$k]]) ? trim((string)$row[$col[$k]]) : '';
    };
    $grouped = [];
    $order = [];
    $lineNo = 1;
    while (($row = fgetcsv($fh)) !== false) {
        $lineNo++;
        if ($row === [null] || $row === false) continue;
        $handle = slugify($get($row, 'Handle'));
        if ($handle === '' || $handle === 'item-' . substr(md5(''), 0, 6)) continue;
        if (!isset($grouped[$handle])) {
            $grouped[$handle] = ['handle' => $handle, 'title' => '', 'body_html' => '', 'vendor' => '', 'type' => '',
                'tags' => [], 'source_status' => 'active', 'options' => [], 'variants' => [], 'images' => [],
                'seo_title' => '', 'seo_desc' => '', 'is_default_only' => false, '_optNames' => ['', '', '']];
            $order[] = $handle;
        }
        $g = &$grouped[$handle];
        if ($g['title'] === '' && $get($row, 'Title') !== '') {
            $g['title'] = $get($row, 'Title');
            $g['body_html'] = $get($row, 'Body (HTML)');
            $g['vendor'] = $get($row, 'Vendor');
            $g['type'] = $get($row, 'Type');
            $g['tags'] = si_tags_array($get($row, 'Tags'));
            $status = strtolower($get($row, 'Status'));
            $published = strtoupper($get($row, 'Published'));
            $g['source_status'] = ($status === 'draft' || $status === 'archived' || $published === 'FALSE') ? 'draft' : 'active';
            $g['seo_title'] = $get($row, 'SEO Title');
            $g['seo_desc'] = $get($row, 'SEO Description');
        }
        for ($i = 1; $i <= 3; $i++) {
            $name = $get($row, 'Option' . $i . ' Name');
            if ($name !== '' && $g['_optNames'][$i - 1] === '') $g['_optNames'][$i - 1] = $name;
        }
        $imgSrc = si_fix_image_url($get($row, 'Image Src'));
        if ($imgSrc !== '' && !in_array($imgSrc, $g['images'], true)) $g['images'][] = $imgSrc;
        $varImgSrc = si_fix_image_url($get($row, 'Variant Image'));
        if ($varImgSrc !== '' && !in_array($varImgSrc, $g['images'], true)) $g['images'][] = $varImgSrc;
        $hasVariant = $get($row, 'Option1 Value') !== '' || $get($row, 'Variant SKU') !== ''
            || $get($row, 'Variant Price') !== '' || $get($row, 'Variant Inventory Qty') !== '';
        if ($hasVariant) {
            $qtyRaw = $get($row, 'Variant Inventory Qty');
            $qty = is_numeric($qtyRaw) ? max(0, (int)$qtyRaw) : 999;
            $g['variants'][] = [
                'o1' => $get($row, 'Option1 Value'), 'o2' => $get($row, 'Option2 Value'), 'o3' => $get($row, 'Option3 Value'),
                'sku' => $get($row, 'Variant SKU'),
                'price' => si_money($get($row, 'Variant Price')),
                'compare_price' => si_money($get($row, 'Variant Compare At Price')),
                'cost_price' => si_money($get($row, 'Cost per item')),
                'stock' => $qty, 'available' => $qty > 0,
                'weight' => si_weight_kg(is_numeric($get($row, 'Variant Grams')) ? $get($row, 'Variant Grams') : null, null, 'kg'),
                'barcode' => $get($row, 'Variant Barcode'),
                'image' => si_fix_image_url($get($row, 'Variant Image')),
            ];
        }
        unset($g);
        if (count($order) > SI_MAX_PRODUCTS + 50) break;
    }
    fclose($fh);
    $products = [];
    $skipped = 0;
    foreach ($order as $handle) {
        $g = $grouped[$handle];
        if ($g['title'] === '') { $skipped++; continue; }
        if (!$g['variants']) {
            $g['variants'][] = ['o1' => '', 'o2' => '', 'o3' => '', 'sku' => '', 'price' => 0, 'compare_price' => 0,
                'cost_price' => 0, 'stock' => 0, 'available' => false, 'weight' => 0, 'barcode' => '', 'image' => ''];
        }
        $isDefaultOnly = count($g['variants']) === 1
            && in_array(strtolower($g['_optNames'][0]), ['', 'title'], true)
            && in_array(strtolower($g['variants'][0]['o1']), ['', 'default title'], true)
            && $g['variants'][0]['o2'] === '' && $g['variants'][0]['o3'] === '';
        $g['is_default_only'] = $isDefaultOnly;
        $options = [];
        if (!$isDefaultOnly) {
            for ($i = 0; $i < 3; $i++) {
                if ($g['_optNames'][$i] === '') continue;
                $values = [];
                $key = 'o' . ($i + 1);
                foreach ($g['variants'] as $v) if ($v[$key] !== '' && !in_array($v[$key], $values, true)) $values[] = $v[$key];
                $options[] = ['name' => $g['_optNames'][$i], 'values' => $values];
            }
        }
        $g['options'] = $options;
        unset($g['_optNames']);
        $products[] = $g;
        if (count($products) >= SI_MAX_PRODUCTS) break;
    }
    if (!$products) return [false, 'CSV 里没有解析到商品，请确认是 Shopify 导出的商品 CSV（每行一个变体、按 Handle 分组）。', []];
    $note = $skipped ? '有 ' . $skipped . ' 个 Handle 缺标题已跳过。' : '';
    if (count($order) > SI_MAX_PRODUCTS) $note .= '商品超过 ' . SI_MAX_PRODUCTS . ' 件，本次只处理前 ' . SI_MAX_PRODUCTS . ' 件。';
    return [true, $note, $products];
}

/* ================= 预览缓存 ================= */

function si_cache_dir() {
    $dir = SL_ROOT . '/data';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    return $dir;
}
function si_cache_save($products, $sourceLabel) {
    $token = bin2hex(random_bytes(16));
    $file = si_cache_dir() . '/import-' . $token . '.json';
    file_put_contents($file, json_encode(['source' => $sourceLabel, 'products' => $products,
        'created_at' => time(), 'expires_at' => time() + SI_CACHE_TTL], JSON_UNESCAPED_UNICODE));
    @chmod($file, 0644);
    $_SESSION['si_token'] = $token;
    // 清理一天前的旧缓存
    foreach ((array)glob(si_cache_dir() . '/import-*.json') as $old) {
        if (filemtime($old) < time() - 86400) @unlink($old);
    }
    return $token;
}
function si_cache_load($token) {
    $token = preg_replace('/[^a-f0-9]/', '', (string)$token);
    if ($token === '' || ($_SESSION['si_token'] ?? '') !== $token) return null;
    $file = si_cache_dir() . '/import-' . $token . '.json';
    if (!is_file($file)) return null;
    $data = json_decode((string)file_get_contents($file), true);
    if (!is_array($data) || !isset($data['products'])) return null;
    if (!empty($data['expires_at']) && time() > (int)$data['expires_at']) { @unlink($file); return null; }
    return $data;
}


/* ================= 服务端导入任务 =================
   预览商品数据只存服务端缓存；浏览器只传 token + 选中范围（全选时只传排除项），
   建任务后每步只传 job_id，服务端一次处理 SI_JOB_STEP 件。
   请求体极小、请求次数少，避免大 payload / 高频请求触发宝塔 WAF、mod_security 403。 */

function si_job_file($jobId) {
    $jobId = preg_replace('/[^a-f0-9]/', '', (string)$jobId);
    return $jobId === '' ? null : si_cache_dir() . '/import-job-' . $jobId . '.json';
}
function si_job_save($job) {
    $file = si_job_file($job['id'] ?? '');
    if (!$file) return false;
    $job['updated_at'] = time();
    return file_put_contents($file, json_encode($job, JSON_UNESCAPED_UNICODE), LOCK_EX) !== false;
}
function si_job_load($jobId) {
    $file = si_job_file($jobId);
    if (!$file || !is_file($file)) return null;
    $job = json_decode((string)file_get_contents($file), true);
    if (!is_array($job) || empty($job['id'])) return null;
    if (!empty($job['expires_at']) && time() > (int)$job['expires_at']) { @unlink($file); return null; }
    return $job;
}
function si_job_create($token, $indexes, $opts) {
    $job = [
        'id' => bin2hex(random_bytes(16)),
        'token' => $token,
        'queue' => array_values(array_map('intval', $indexes)),
        'total' => count($indexes),
        'done' => 0,
        'counts' => ['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0],
        'items' => [],
        'opts' => $opts,
        'created_at' => time(),
        'expires_at' => time() + SI_CACHE_TTL,
    ];
    si_job_save($job);
    // 清理过期任务文件
    foreach ((array)glob(si_cache_dir() . '/import-job-*.json') as $old) {
        if (filemtime($old) < time() - SI_CACHE_TTL) @unlink($old);
    }
    return $job;
}
// 处理一步：从队列取至多 SI_JOB_STEP 件（带时间预算，至少处理 1 件），更新任务并返回进度
function si_job_step($job, $cache) {
    $stepIndexes = [];
    $started = time();
    $imageCache = [];
    $opts = $job['opts'];
    $opts['_deadline'] = time() + SI_BATCH_TIME_BUDGET;
    $newItems = [];
    while (!empty($job['queue']) && count($stepIndexes) < SI_JOB_STEP) {
        if ($stepIndexes && time() - $started >= 20) break;
        $i = array_shift($job['queue']);
        $stepIndexes[] = $i;
        if (!isset($cache['products'][$i])) {
            $job['counts']['failed']++;
            $newItems[] = ['title' => '商品 #' . $i, 'handle' => '', 'result' => 'failed',
                           'message' => '预览数据中找不到该商品，已跳过', 'warnings' => []];
            continue;
        }
        $prod = $cache['products'][$i];
        try {
            list($result, $msg, $warnings) = si_import_one($prod, $opts, $imageCache);
        } catch (Throwable $ex) {
            $result = 'failed'; $msg = '导入异常：' . $ex->getMessage(); $warnings = [];
        }
        if (count($warnings) > 4) {
            $warnings = array_merge(array_slice($warnings, 0, 4),
                ['另有 ' . (count($warnings) - 4) . ' 条图片警告已省略（多为下载失败保留远程链接）']);
        }
        $job['counts'][$result === 'created' ? 'created' : ($result === 'updated' ? 'updated' : ($result === 'skipped' ? 'skipped' : 'failed'))]++;
        $newItems[] = ['title' => $prod['title'], 'handle' => $prod['handle'], 'result' => $result,
                       'message' => $msg, 'warnings' => $warnings];
    }
    $job['done'] += count($stepIndexes);
    $job['items'] = array_merge($job['items'], $newItems);
    si_job_save($job);
    return [$job, $newItems];
}

// 从 POST 解析选中范围：sel_mode=all+exclude / sel_mode=list+indexes（AJAX 与兼容表单共用，请求体极小）；
// 无 sel_mode 时回退到预览表单的 sel[] 勾选（无 JS 直接提交兼容导入）。
function si_indexes_from_post($cache) {
    $total = count($cache['products']);
    if (($_POST['sel_mode'] ?? '') === 'all') {
        $exclude = array_flip(array_map('intval', (array)json_decode((string)($_POST['exclude'] ?? '[]'), true)));
        $indexes = [];
        for ($i = 0; $i < $total; $i++) if (!isset($exclude[$i])) $indexes[] = $i;
        return $indexes;
    }
    if (($_POST['sel_mode'] ?? '') === 'list') {
        $indexes = [];
        foreach ((array)json_decode((string)($_POST['indexes'] ?? '[]'), true) as $i) {
            $i = (int)$i;
            if ($i >= 0 && $i < $total && !in_array($i, $indexes, true)) $indexes[] = $i;
        }
        return $indexes;
    }
    $indexes = [];
    foreach ((array)($_POST['sel'] ?? []) as $i) {
        $i = (int)$i;
        if ($i >= 0 && $i < $total && !in_array($i, $indexes, true)) $indexes[] = $i;
    }
    return $indexes;
}

/* ================= 兼容模式（普通表单分段） =================
   每段是一个普通 urlencoded 表单 POST（与预览拉取同特征，不用 fetch/FormData），
   服务端处理 50 件后输出进度页，页面自动提交下一段；可暂停，进度在服务端任务里可续传。 */

// 兼容模式进度页：$nextFormHtml 非空时自动提交下一段（JS 定时 + 手动按钮兜底）
function si_compat_page($title, $done, $total, $countsHtml, $itemsHtml, $nextFormHtml, $note = '') {
    adm_header($title, '<a class="btn" href="' . url('admin/shopify-import') . '">返回导入页</a>');
    $pct = $total > 0 ? (int)round($done / $total * 100) : 100;
    echo '<style>.si-progress{height:12px;background:#eef1f6;border-radius:6px;overflow:hidden;margin:12px 0}'
        . '.si-progress>div{height:100%;background:var(--purple,#7c5cff);transition:width .3s}'
        . '.si-badge{display:inline-block;padding:1px 8px;border-radius:10px;font-size:12px;background:#eef1f6;color:#606266}'
        . '.si-badge.exist{background:#fff4e0;color:#8a5a00}.si-badge.ok{background:#e7f6ec;color:#146c2e}</style>';
    echo '<section class="adm-box"><h2>' . e($title) . '（兼容模式）</h2>'
        . '<p>已处理 <strong>' . $done . ' / ' . $total . '</strong>（' . $pct . '%）' . $countsHtml . '</p>'
        . '<div class="si-progress"><div style="width:' . $pct . '%"></div></div>';
    if ($note !== '') echo '<p class="muted">' . $note . '</p>';
    if ($nextFormHtml !== null) {
        echo '<p class="muted" id="siCompatHint">正在自动处理下一段，请不要关闭本页…（每段 ' . SI_JOB_STEP . ' 件，普通表单提交）</p>'
            . $nextFormHtml
            . '<p><button class="btn" type="button" id="siCompatPause">暂停</button> '
            . '<span class="muted">暂停后进度保留，回到导入页点「继续兼容导入」即可断点续传，已导入的不会重复。</span></p>'
            . '<script>(function(){var t=setTimeout(function(){var f=document.getElementById("siCompatForm");'
            . 'if(f)f.submit();},700);'
            . 'document.getElementById("siCompatPause").addEventListener("click",function(){clearTimeout(t);'
            . 'document.getElementById("siCompatHint").textContent="已暂停。点下方「继续处理下一段」或回导入页续传。";'
            . 'this.disabled=true;});})();</script>';
    }
    if ($itemsHtml !== '') echo $itemsHtml;
    echo '</section>';
    adm_footer();
    exit;
}

function si_compat_next_form($action, $hidden) {
    $h = '<form method="post" id="siCompatForm" class="adm-form">' . csrf_field()
        . '<input type="hidden" name="action" value="' . e($action) . '">';
    foreach ($hidden as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    return $h . '<p><button class="btn primary" type="submit">继续处理下一段</button></p></form>';
}

function si_items_table_html($items, $heading) {
    if (!$items) return '';
    $labels = ['created' => '新建', 'updated' => '覆盖更新', 'skipped' => '跳过', 'failed' => '失败'];
    $h = '<h3>' . e($heading) . '</h3><div class="table-scroll"><table class="adm-table">'
        . '<tr><th>商品</th><th>结果</th><th>说明</th></tr>';
    foreach ($items as $item) {
        $h .= '<tr><td>' . e($item['title']) . '<br><span class="muted">' . e($item['handle']) . '</span></td>'
            . '<td><span class="si-badge' . ($item['result'] === 'failed' ? ' exist' : ' ok') . '">'
            . ($labels[$item['result']] ?? $item['result']) . '</span></td><td>' . e($item['message']);
        foreach ($item['warnings'] as $w) $h .= '<br><span class="muted">⚠ ' . e($w) . '</span>';
        $h .= '</td></tr>';
    }
    return $h . '</table></div>';
}

// 处理兼容导入的一段并输出进度页（start/step 共用）；任务完成时输出完整报告
function si_compat_import_segment($job, $cache) {
    @set_time_limit(120);
    list($job, $newItems) = si_job_step($job, $cache);
    $_SESSION['si_job_id'] = $job['id'];
    adm_task('import', 'Shopify 导入（兼容模式）',
        '进度 ' . $job['done'] . '/' . $job['total'] . '，新建 ' . $job['counts']['created']
        . '，更新 ' . $job['counts']['updated'] . '，跳过 ' . $job['counts']['skipped'] . '，失败 ' . $job['counts']['failed']);
    adm_log('商品管理', 'Shopify 导入兼容模式进度 ' . $job['done'] . '/' . $job['total']);
    $counts = '　新建 <strong>' . $job['counts']['created'] . '</strong> · 覆盖更新 <strong>' . $job['counts']['updated']
        . '</strong> · 跳过 <strong>' . $job['counts']['skipped'] . '</strong> · 失败 <strong>' . $job['counts']['failed'] . '</strong>';
    if (!empty($job['queue'])) {
        si_compat_page('Shopify 导入进度', $job['done'], $job['total'], $counts,
            si_items_table_html($newItems, '本段结果（' . count($newItems) . ' 件）'),
            si_compat_next_form('import_compat_step', ['job_id' => $job['id']]),
            '若下一段出现 403 页面，说明普通表单也被服务器安全规则拦截：回导入页用连通性测试确认，'
            . '再到宝塔网站防火墙拦截日志把 /admin/shopify-import 加入白名单或关闭命中规则，然后点「继续兼容导入」续传。');
    }
    unset($_SESSION['si_job_id']);
    $report = ['created' => $job['counts']['created'], 'updated' => $job['counts']['updated'],
               'skipped' => $job['counts']['skipped'], 'failed' => $job['counts']['failed'], 'items' => $job['items']];
    si_compat_page('Shopify 导入完成', $job['done'], $job['total'], $counts,
        si_report_html($report)
        . '<p><a class="btn primary" href="' . url('admin/products?status=draft') . '">去商品列表检查草稿</a> '
        . '<a class="btn" href="' . url('admin/shopify-import') . '">返回导入页（补下载图片）</a></p>',
        null, '图片若选了先远程入库，回到导入页点「补下载远程图片」本地化。');
}

/* ================= 图片处理 ================= */

// 下载远程图到 uploads/shopify/，失败返回 [远程链接, 错误说明]
function si_download_image($src, $handle, &$cache) {
    if (isset($cache[$src])) return $cache[$src];
    $result = [$src, ''];
    list($ok, $body, $code, $err, $finalUrl, $ctype) = si_http_get($src, SI_IMAGE_MAX_BYTES, SI_IMAGE_TIMEOUT);
    if (!$ok || $code !== 200 || $body === '') {
        $result = [$src, '图片下载失败（' . ($err !== '' ? $err : 'HTTP ' . $code) . '），已保留远程链接：' . $src];
        $cache[$src] = $result;
        return $result;
    }
    $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp',
               'image/avif' => 'avif', 'image/svg+xml' => 'svg'];
    $mime = strtolower(trim(explode(';', $ctype)[0]));
    $ext = $extMap[$mime] ?? '';
    if ($ext === '') {
        $pathExt = strtolower(pathinfo((string)parse_url($finalUrl, PHP_URL_PATH), PATHINFO_EXTENSION));
        if (in_array($pathExt, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'], true)) $ext = $pathExt === 'jpeg' ? 'jpg' : $pathExt;
    }
    if ($ext === '') {
        $result = [$src, '图片类型无法识别（' . ($ctype ?: '未知') . '），已保留远程链接：' . $src];
        $cache[$src] = $result;
        return $result;
    }
    $dir = SL_ROOT . '/uploads/shopify';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $name = slugify($handle) . '-' . substr(sha1($src), 0, 12) . '.' . $ext;
    $dest = $dir . '/' . $name;
    if (!is_file($dest)) {
        if (@file_put_contents($dest, $body) === false) {
            $result = [$src, '图片写入 uploads 失败（请检查目录权限 755、所有者 www），已保留远程链接：' . $src];
            $cache[$src] = $result;
            return $result;
        }
        @chmod($dest, 0644);
    }
    $result = ['uploads/shopify/' . $name, ''];
    $cache[$src] = $result;
    return $result;
}

/* ================= 导入落库 ================= */

function si_option_display($name, $values, $hasVariantImages) {
    $shapeNames = ['round', 'oval', 'radiant', 'emerald', 'cushion', 'princess', 'pear', 'marquise', 'asscher', 'heart'];
    $match = 0;
    foreach ($values as $v) if (in_array(strtolower(trim((string)$v)), $shapeNames, true)) $match++;
    $nameLow = strtolower((string)$name);
    if ($match >= 2 || ($match >= 1 && (strpos($nameLow, 'shape') !== false || strpos((string)$name, '形状') !== false))) return 'shape';
    if ($hasVariantImages && in_array($nameLow, ['color', 'colour', '颜色'], true)) return 'swatch';
    return 'text';
}

// 预览用批量判重：一次查全部 slug/SKU，避免 1000 件逐件查询拖慢预览
function si_existing_map($products) {
    $bySlug = []; $bySku = [];
    foreach (db_all("SELECT id, slug, sku FROM products") as $r) {
        $bySlug[$r['slug']] = (int)$r['id'];
        if (!empty($r['sku'])) $bySku[$r['sku']] = (int)$r['id'];
    }
    foreach (db_all("SELECT product_id, sku FROM variants WHERE sku <> ''") as $r) {
        if (!isset($bySku[$r['sku']])) $bySku[$r['sku']] = (int)$r['product_id'];
    }
    $map = [];
    foreach ($products as $i => $p) {
        if (isset($bySlug[$p['handle']])) { $map[$i] = $bySlug[$p['handle']]; continue; }
        foreach ($p['variants'] as $v) {
            if ($v['sku'] !== '' && isset($bySku[$v['sku']])) { $map[$i] = $bySku[$v['sku']]; break; }
        }
    }
    return $map;
}

function si_find_existing($p) {
    $row = db_one("SELECT id, slug, title FROM products WHERE slug = ?", [$p['handle']]);
    if ($row) return $row;
    foreach ($p['variants'] as $v) {
        if ($v['sku'] === '') continue;
        $row = db_one("SELECT p.id, p.slug, p.title FROM products p JOIN variants vv ON vv.product_id = p.id WHERE vv.sku = ? LIMIT 1", [$v['sku']]);
        if ($row) return $row;
        $row = db_one("SELECT id, slug, title FROM products WHERE sku = ? AND sku <> '' LIMIT 1", [$v['sku']]);
        if ($row) return $row;
    }
    return null;
}

// 导入单个商品；$opts: dedupe skip|update|copy, status draft|active|source,
// image_mode download|remote, category_id, collection_id
// 返回 [结果 created|updated|skipped|failed, 说明, 警告数组]
function si_import_one($p, $opts, &$imageCache) {
    global $DB;
    $warnings = [];
    if (trim((string)($p['title'] ?? '')) === '') return ['failed', '缺标题，无法导入', $warnings];
    $existing = si_find_existing($p);
    $dedupe = $opts['dedupe'] ?? 'skip';
    if ($existing && $dedupe === 'skip') {
        return ['skipped', '已存在同 handle/SKU 商品「' . $existing['title'] . '」（#' . $existing['id'] . '），按策略跳过', $warnings];
    }
    $status = ($opts['status'] ?? 'draft') === 'source'
        ? (($p['source_status'] ?? 'active') === 'draft' ? 'draft' : 'active')
        : (($opts['status'] ?? 'draft') === 'active' ? 'active' : 'draft');
    // 图片：先处理映射（下载失败保留远程 + 警告）
    $imageMap = [];
    $allSrcs = $p['images'];
    foreach ($p['variants'] as $v) if ($v['image'] !== '' && !in_array($v['image'], $allSrcs, true)) $allSrcs[] = $v['image'];
    $deadlineWarned = false;
    foreach ($allSrcs as $src) {
        if (($opts['image_mode'] ?? 'defer') === 'download') {
            // 单请求时间预算：超了就先保留远程图，导入后在导入页点「补下载远程图片」
            if (!empty($opts['_deadline']) && time() >= $opts['_deadline']) {
                $imageMap[$src] = $src;
                if (!$deadlineWarned) {
                    $warnings[] = '本批图片下载时间预算用完，其余图片先保留远程链接，导入完成后在导入页点「补下载远程图片」即可本地化';
                    $deadlineWarned = true;
                }
                continue;
            }
            list($final, $warn) = si_download_image($src, $p['handle'], $imageCache);
            $imageMap[$src] = $final;
            if ($warn !== '') $warnings[] = $warn;
        } else {
            // defer（默认）/ remote：先用远程图入库，不让图片下载拖死大批量导入
            $imageMap[$src] = $src;
        }
    }
    $gallery = [];
    foreach ($p['images'] as $src) if (isset($imageMap[$src]) && !in_array($imageMap[$src], $gallery, true)) $gallery[] = $imageMap[$src];
    $variants = $p['variants'];
    $prices = array_map(function ($v) { return (float)$v['price']; }, $variants);
    $price = $prices ? min($prices) : 0;
    $compare = 0;
    foreach ($variants as $v) $compare = max($compare, (float)$v['compare_price']);
    $stock = 0;
    foreach ($variants as $v) $stock += (int)$v['stock'];
    $first = $variants[0];
    $desc = function_exists('sl_sanitize_html') ? sl_sanitize_html((string)$p['body_html'])
        : strip_tags((string)$p['body_html'], '<p><br><strong><em><ul><ol><li><a><img><h2><h3><blockquote><table><tr><td><th>');
    $seoTitle = $p['seo_title'] !== '' ? $p['seo_title'] : $p['title'];
    $seoDesc = $p['seo_desc'] !== '' ? $p['seo_desc']
        : mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags((string)$p['body_html']))), 0, 140, 'UTF-8');
    $optNames = ['', '', ''];
    $optDisplays = ['text', 'text', 'text'];
    $hasVarImages = false;
    foreach ($variants as $v) if ($v['image'] !== '') $hasVarImages = true;
    foreach ($p['options'] as $i => $opt) {
        if ($i > 2) break;
        $optNames[$i] = $opt['name'];
        $optDisplays[$i] = si_option_display($opt['name'], $opt['values'], $hasVarImages);
    }
    $categoryId = (int)($opts['category_id'] ?? 0) ?: null;
    $isUpdate = $existing && $dedupe === 'update';
    try {
        $DB->beginTransaction();
        if ($isUpdate) {
            $pid = (int)$existing['id'];
            if ($categoryId === null) {
                $cur = db_one("SELECT category_id FROM products WHERE id = ?", [$pid]);
                $categoryId = $cur['category_id'] ?? null;
            }
            db_exec("UPDATE products SET title = ?, description = ?, price = ?, compare_price = ?, cost_price = ?,
                     stock = ?, sku = ?, barcode = ?, weight = ?, status = ?, category_id = ?,
                     option1_name = ?, option2_name = ?, option3_name = ?,
                     option1_display = ?, option2_display = ?, option3_display = ?,
                     seo_title = ?, seo_desc = ?, supplier = ?, product_type = ?, image = ?
                     WHERE id = ?",
                [$p['title'], $desc, $price, $compare, $first['cost_price'], $stock, $first['sku'], $first['barcode'],
                 $first['weight'], $status, $categoryId, $optNames[0] ?: null, $optNames[1] ?: null, $optNames[2] ?: null,
                 $optDisplays[0], $optDisplays[1], $optDisplays[2], $seoTitle, $seoDesc, $p['vendor'], $p['type'],
                 $gallery[0] ?? '', $pid]);
            db_exec("DELETE FROM variants WHERE product_id = ?", [$pid]);
            db_exec("DELETE FROM product_images WHERE product_id = ?", [$pid]);
        } else {
            $slug = $p['handle'];
            if (db_one("SELECT id FROM products WHERE slug = ?", [$slug])) {
                $base = $slug . '-copy';
                $slug = $base;
                $n = 2;
                while (db_one("SELECT id FROM products WHERE slug = ?", [$slug])) $slug = $base . '-' . $n++;
            }
            db_exec("INSERT INTO products (slug, title, subtitle, description, price, compare_price, cost_price, stock, sku,
                     barcode, weight, status, category_id, featured, option1_name, option2_name, option3_name,
                     option1_display, option2_display, option3_display, seo_title, seo_desc, supplier, product_type, image)
                     VALUES (?, ?, '', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$slug, $p['title'], $desc, $price, $compare, $first['cost_price'], $stock, $first['sku'],
                 $first['barcode'], $first['weight'], $status, $categoryId,
                 $optNames[0] ?: null, $optNames[1] ?: null, $optNames[2] ?: null,
                 $optDisplays[0], $optDisplays[1], $optDisplays[2], $seoTitle, $seoDesc, $p['vendor'], $p['type'],
                 $gallery[0] ?? '']);
            $pid = (int)$DB->lastInsertId();
        }
        foreach ($gallery as $i => $path) {
            db_exec("INSERT INTO product_images (product_id, path, sort) VALUES (?, ?, ?)", [$pid, $path, $i]);
        }
        if (empty($p['is_default_only'])) {
            foreach ($variants as $v) {
                db_exec("INSERT INTO variants (product_id, option1, option2, option3, price, compare_price, cost_price, stock, sku, barcode, weight, image)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [$pid, $v['o1'] ?: null, $v['o2'] ?: null, $v['o3'] ?: null, $v['price'], $v['compare_price'],
                     $v['cost_price'], $v['stock'], $v['sku'], $v['barcode'], $v['weight'],
                     $v['image'] !== '' ? ($imageMap[$v['image']] ?? $v['image']) : '']);
            }
        }
        if (function_exists('sync_product_tags')) sync_product_tags($pid, implode(',', $p['tags']));
        else db_exec("UPDATE products SET tags = ? WHERE id = ?", [implode(',', array_map('slugify', $p['tags'])), $pid]);
        $collectionId = (int)($opts['collection_id'] ?? 0);
        if ($collectionId) {
            $col = db_one("SELECT id, title, mode FROM collections WHERE id = ?", [$collectionId]);
            if ($col && ($col['mode'] ?? 'manual') === 'manual') {
                if (!db_one("SELECT id FROM collection_products WHERE collection_id = ? AND product_id = ?", [$collectionId, $pid])) {
                    $sortRow = db_one("SELECT COALESCE(MAX(sort), -1) + 1 s FROM collection_products WHERE collection_id = ?", [$collectionId]);
                    db_exec("INSERT INTO collection_products (collection_id, product_id, sort) VALUES (?, ?, ?)",
                        [$collectionId, $pid, (int)$sortRow['s']]);
                }
            } elseif ($col) {
                $warnings[] = '专辑「' . $col['title'] . '」是自动规则专辑，未手动加入（成员由规则决定）';
            }
        }
        $DB->commit();
    } catch (Throwable $ex) {
        if ($DB->inTransaction()) $DB->rollBack();
        return ['failed', '入库失败：' . $ex->getMessage(), $warnings];
    }
    return [$isUpdate ? 'updated' : 'created',
        ($isUpdate ? '已覆盖更新' : '已导入') . '（#' . $pid . '，' . ($status === 'active' ? '已上架' : '草稿') . '，'
        . count($variants) . ' 个变体，' . count($gallery) . ' 张图）', $warnings];
}

function si_import_batch($products, $opts) {
    $report = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0, 'items' => []];
    $imageCache = [];
    $opts['_deadline'] = time() + SI_BATCH_TIME_BUDGET;
    foreach ($products as $p) {
        try {
            list($result, $msg, $warnings) = si_import_one($p, $opts, $imageCache);
        } catch (Throwable $ex) {
            // 单件坏数据/异常只记这一件，不中断整批
            $result = 'failed';
            $msg = '导入异常：' . $ex->getMessage();
            $warnings = [];
        }
        if (count($warnings) > 4) {
            $warnings = array_merge(array_slice($warnings, 0, 4),
                ['另有 ' . (count($warnings) - 4) . ' 条图片警告已省略（多为下载失败保留远程链接）']);
        }
        $report[$result === 'created' ? 'created' : ($result === 'updated' ? 'updated' : ($result === 'skipped' ? 'skipped' : 'failed'))]++;
        $report['items'][] = ['title' => $p['title'], 'handle' => $p['handle'], 'result' => $result,
                              'message' => $msg, 'warnings' => $warnings];
    }
    return $report;
}

function si_opts_from_post() {
    return [
        'dedupe' => in_array($_POST['dedupe'] ?? 'skip', ['skip', 'update', 'copy'], true) ? $_POST['dedupe'] : 'skip',
        'status' => in_array($_POST['status'] ?? 'draft', ['draft', 'active', 'source'], true) ? $_POST['status'] : 'draft',
        'image_mode' => in_array($_POST['image_mode'] ?? 'defer', ['defer', 'download', 'remote'], true) ? $_POST['image_mode'] : 'defer',
        'category_id' => (int)($_POST['category_id'] ?? 0),
        'collection_id' => (int)($_POST['collection_id'] ?? 0),
    ];
}


/* ================= 远程图片补下载 ================= */

// 收集库里仍是远程链接的图片 URL（去重）
function si_remote_image_urls($exclude = []) {
    $urls = [];
    foreach (["SELECT DISTINCT path u FROM product_images WHERE path LIKE 'http%'",
              "SELECT DISTINCT image u FROM variants WHERE image LIKE 'http%'",
              "SELECT DISTINCT image u FROM products WHERE image LIKE 'http%'"] as $sql) {
        foreach (db_all($sql) as $r) {
            $u = trim((string)$r['u']);
            if ($u !== '' && !in_array($u, $exclude, true)) $urls[$u] = true;
        }
    }
    return array_keys($urls);
}
function si_remote_image_count() { return count(si_remote_image_urls()); }

// 分批把远程图下载到本地并回写引用；失败保留远程并报告，前端把失败 URL 加入 exclude 避免死循环
function si_localize_batch($limit = 8, $exclude = []) {
    $urls = si_remote_image_urls($exclude);
    $total = count($urls);
    $cache = [];
    $done = 0; $failed = [];
    $deadline = time() + SI_BATCH_TIME_BUDGET;
    foreach (array_slice($urls, 0, max(1, $limit)) as $src) {
        if (time() >= $deadline) break;
        list($final, $warn) = si_download_image($src, 'img', $cache);
        if ($final === $src) { $failed[] = ['url' => $src, 'error' => $warn]; continue; }
        db_exec("UPDATE product_images SET path = ? WHERE path = ?", [$final, $src]);
        db_exec("UPDATE variants SET image = ? WHERE image = ?", [$final, $src]);
        db_exec("UPDATE products SET image = ? WHERE image = ?", [$final, $src]);
        $done++;
    }
    return ['done' => $done, 'failed' => $failed,
            'remaining' => max(0, $total - $done - count($failed))];
}

/* ================= 后台页面 ================= */

// 未完成导入任务续传横幅（兼容模式暂停/中断/403 后回来继续）
function si_resume_banner_html() {
    $jobId = $_SESSION['si_job_id'] ?? '';
    if ($jobId === '') return '';
    $job = si_job_load($jobId);
    if (!$job || empty($job['queue'])) { unset($_SESSION['si_job_id']); return ''; }
    return '<section class="adm-box"><h2>未完成的导入任务</h2>'
        . '<p>已处理 <strong>' . $job['done'] . ' / ' . $job['total'] . '</strong> 件'
        . '（新建 ' . $job['counts']['created'] . '，跳过 ' . $job['counts']['skipped'] . '，失败 ' . $job['counts']['failed'] . '）。'
        . '点下方按钮用兼容模式（普通表单分段）从断点继续，已导入的不会重复。</p>'
        . '<form method="post" class="adm-form" style="display:inline">' . csrf_field()
        . '<input type="hidden" name="action" value="import_compat_step">'
        . '<input type="hidden" name="job_id" value="' . e($job['id']) . '">'
        . '<button class="btn primary" type="submit">继续兼容导入</button></form> '
        . '<form method="post" class="adm-form" style="display:inline">' . csrf_field()
        . '<input type="hidden" name="action" value="import_compat_abandon">'
        . '<button class="btn" type="submit">放弃该任务</button></form></section>';
}

// 连通性测试：分别测普通表单 POST（隐藏 iframe 真表单提交）与 AJAX POST（fetch+FormData），定位拦截层
function si_ping_html() {
    $h = '<section class="adm-box"><h2>导入连通性测试</h2>'
        . '<p class="muted" style="margin-top:0">导入报 HTTP 403 时先点这里：分别用<strong>普通表单 POST</strong>（与预览拉取相同）和'
        . '<strong>AJAX POST</strong>（fetch）请求本页，看哪一层被服务器安全规则（宝塔 WAF/mod_security）拦截。'
        . '普通表单通、AJAX 不通时，导入会自动切换兼容模式（普通表单分段），无需改服务器设置。</p>'
        . '<p><button class="btn" type="button" id="siPingBtn">开始连通性测试</button> '
        . '<span class="muted" id="siPingText"></span></p>'
        . '<form method="post" id="siPingForm" target="siPingFrame" style="display:none">' . csrf_field()
        . '<input type="hidden" name="action" value="ping_form"></form>'
        . '<iframe name="siPingFrame" id="siPingFrame" style="display:none" title="连通性测试"></iframe></section>';
    $h .= <<<'SIJS'
<script>(function(){
var btn=document.getElementById("siPingBtn");if(!btn)return;
var txt=document.getElementById("siPingText");
var form=document.getElementById("siPingForm"),frame=document.getElementById("siPingFrame");
btn.addEventListener("click",function(){
btn.disabled=true;txt.textContent="测试中…";
var formResult=null,ajaxResult=null;
var done=function(){
if(formResult===null||ajaxResult===null)return;
btn.disabled=false;
var verdict;
if(formResult.ok&&ajaxResult.ok)verdict="结论：两种请求都通，导入可用自动/AJAX 模式。";
else if(formResult.ok&&!ajaxResult.ok)verdict="结论：AJAX 被拦截、普通表单通——导入请用兼容模式（自动模式遇 403 会自动切换），不用改服务器设置。";
else if(!formResult.ok&&ajaxResult.ok)verdict="结论：普通表单被拦截、AJAX 通——导入请选 AJAX 模式（不要选兼容模式）。";
else verdict="结论：两种请求都被拦截——请到宝塔网站防火墙拦截日志确认规则，把 /admin/shopify-import 加入白名单或关闭命中规则后重试。";
txt.textContent="普通表单 POST："+formResult.text+"；AJAX POST："+ajaxResult.text+"。"+verdict;};
// 普通表单：真表单提交到隐藏 iframe，读返回页标记判断是否到达（iframe 拿不到状态码，被拦时显示拦截页）
var formTimer=setTimeout(function(){if(formResult===null){formResult={ok:false,text:"超时无响应"};done();}},15000);
frame.onload=function(){
try{var body=frame.contentDocument&&frame.contentDocument.body?frame.contentDocument.body.textContent:"";
if(body.indexOf("SI_PING_FORM_OK")>-1)formResult={ok:true,text:"正常（HTTP 200）"};
else if(body.trim()==="")return; // 初始空白页
else formResult={ok:false,text:"被拦截/异常（返回："+body.replace(/\s+/g," ").trim().slice(0,80)+"）"};
}catch(e){formResult={ok:false,text:"被拦截（无法读取返回页）"};}
clearTimeout(formTimer);done();};
form.submit();
// AJAX：与导入相同的 fetch+FormData 特征
var fd=new FormData();fd.set("action","ping_ajax");
fd.set("_csrf",form.querySelector('input[name="_csrf"]').value);
fetch(location.href,{method:"POST",body:fd,credentials:"same-origin"})
.then(function(r){return r.text().then(function(t){var d=null;try{d=JSON.parse(t);}catch(e){}
ajaxResult=(r.ok&&d&&d.ok)?{ok:true,text:"正常（HTTP "+r.status+"）"}
:{ok:false,text:"被拦截/异常（HTTP "+r.status+"）"};done();});})
.catch(function(err){ajaxResult={ok:false,text:"请求失败（"+err.message+"）"};done();});
});})();
</script>
SIJS;
    return $h;
}

function adm_shopify_import() {
    adm_require_perm('products');
    $error = '';
    $note = '';
    $preview = null;
    $report = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? '';
        if (in_array($action, ['import_batch', 'localize_images', 'import_start', 'import_step', 'ping_ajax'], true)) {
            // AJAX 分批导入/补下载：任何失败都回 JSON 并带真实原因，前端不再只报「网络出错」
            header('Content-Type: application/json; charset=utf-8');
            @set_time_limit(90);
            if (($_POST['_csrf'] ?? '') !== ($_SESSION['csrf'] ?? '')) {
                http_response_code(419);
                echo json_encode(['ok' => false, 'error' => '登录状态/CSRF 已过期（HTTP 419），请刷新页面后重新导入（已导入的会按判重跳过）。'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            try {
                if ($action === 'ping_ajax') {
                    // 连通性测试：AJAX（fetch+FormData）POST 能否到达本页
                    echo json_encode(['ok' => true, 'ping' => 'ajax'], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                if ($action === 'localize_images') {
                    $exclude = json_decode((string)($_POST['exclude'] ?? '[]'), true);
                    $rep = si_localize_batch(8, is_array($exclude) ? $exclude : []);
                    echo json_encode(['ok' => true, 'report' => $rep], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                if ($action === 'import_start') {
                    // 建服务端任务：只传 token + 选中范围（全选只传排除项），商品内容不回传浏览器
                    $cache = si_cache_load($_POST['token'] ?? '');
                    if (!$cache) { echo json_encode(['ok' => false, 'error' => '预览数据已过期，请重新拉取后再导入（已导入的会按判重跳过，不会重复）。'], JSON_UNESCAPED_UNICODE); exit; }
                    $indexes = si_indexes_from_post($cache);
                    if (!$indexes) { echo json_encode(['ok' => false, 'error' => '请至少勾选一个商品再导入。'], JSON_UNESCAPED_UNICODE); exit; }
                    $job = si_job_create($_POST['token'], $indexes, si_opts_from_post());
                    $_SESSION['si_job_id'] = $job['id'];
                    echo json_encode(['ok' => true, 'job_id' => $job['id'], 'total' => $job['total']], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                if ($action === 'import_step') {
                    // 每步只传 job_id，服务端从缓存取商品处理一批
                    $job = si_job_load($_POST['job_id'] ?? '');
                    if (!$job) { echo json_encode(['ok' => false, 'error' => '导入任务已过期，请重新拉取预览后再导入（已导入的会按判重跳过，不会重复）。'], JSON_UNESCAPED_UNICODE); exit; }
                    $cache = si_cache_load($job['token']);
                    if (!$cache) { echo json_encode(['ok' => false, 'error' => '预览数据已过期，请重新拉取后再导入（已导入的会按判重跳过，不会重复）。'], JSON_UNESCAPED_UNICODE); exit; }
                    list($job, $newItems) = si_job_step($job, $cache);
                    adm_task('import', 'Shopify 导入（服务端任务）',
                        '进度 ' . $job['done'] . '/' . $job['total'] . '，新建 ' . $job['counts']['created']
                        . '，更新 ' . $job['counts']['updated'] . '，跳过 ' . $job['counts']['skipped'] . '，失败 ' . $job['counts']['failed']);
                    adm_log('商品管理', 'Shopify 导入任务进度 ' . $job['done'] . '/' . $job['total']);
                    echo json_encode(['ok' => true, 'job_id' => $job['id'], 'total' => $job['total'],
                        'done' => $job['done'], 'remaining' => count($job['queue']),
                        'counts' => $job['counts'], 'items' => $newItems], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $cache = si_cache_load($_POST['token'] ?? '');
                if (!$cache) { echo json_encode(['ok' => false, 'error' => '预览数据已过期，请重新拉取后再导入（已导入的会按判重跳过）。'], JSON_UNESCAPED_UNICODE); exit; }
                $indexes = json_decode((string)($_POST['indexes'] ?? '[]'), true);
                $batch = [];
                foreach ((array)$indexes as $i) {
                    if (isset($cache['products'][(int)$i])) $batch[] = $cache['products'][(int)$i];
                }
                $rep = si_import_batch($batch, si_opts_from_post());
                adm_task('import', 'Shopify 导入（分批）',
                    '新建 ' . $rep['created'] . '，更新 ' . $rep['updated'] . '，跳过 ' . $rep['skipped'] . '，失败 ' . $rep['failed']);
                adm_log('商品管理', 'Shopify 导入分批 ' . count($batch) . ' 件');
                echo json_encode(['ok' => true, 'report' => $rep], JSON_UNESCAPED_UNICODE);
            } catch (Throwable $ex) {
                http_response_code(500);
                echo json_encode(['ok' => false, 'error' => '服务器处理本批时出错（HTTP 500）：' . $ex->getMessage()], JSON_UNESCAPED_UNICODE);
            }
            exit;
        }
        csrf_check();
        adm_guard_action('products', 'edit', 'admin/shopify-import');
        if ($action === 'ping_form') {
            // 连通性测试：普通表单 POST（提交到隐藏 iframe），返回标记页
            header('Content-Type: text/html; charset=utf-8');
            echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8"><title>连通性测试</title></head>'
                . '<body>SI_PING_FORM_OK 普通表单 POST 正常到达导入页（HTTP 200）。</body></html>';
            exit;
        } elseif ($action === 'import_compat_start') {
            // 兼容模式建任务并立即处理第一段（普通表单，与预览拉取同特征）
            $cache = si_cache_load($_POST['token'] ?? '');
            if (!$cache) $error = '预览数据已过期，请重新拉取后再导入（已导入的会按判重跳过，不会重复）。';
            else {
                $indexes = si_indexes_from_post($cache);
                if (!$indexes) $error = '请至少勾选一个商品再导入。';
                else {
                    $job = si_job_create($_POST['token'], $indexes, si_opts_from_post());
                    si_compat_import_segment($job, $cache);
                }
            }
            if ($error !== '') $preview = si_cache_load($_POST['token'] ?? '');
        } elseif ($action === 'import_compat_step' || $action === 'import_compat_abandon') {
            $jobId = $_POST['job_id'] ?? ($_SESSION['si_job_id'] ?? '');
            if ($action === 'import_compat_abandon') {
                unset($_SESSION['si_job_id']);
                $note = '已放弃未完成的导入任务（已导入的商品保留，重新导入会按判重跳过）。';
            } else {
                $job = si_job_load($jobId);
                $cache = $job ? si_cache_load($job['token']) : null;
                if (!$job || !$cache) {
                    unset($_SESSION['si_job_id']);
                    $error = '导入任务/预览数据已过期，请重新拉取预览后再导入（已导入的会按判重跳过，不会重复）。';
                } else {
                    si_compat_import_segment($job, $cache);
                }
            }
        } elseif ($action === 'localize_compat_start' || $action === 'localize_compat_step') {
            // 兼容模式补下载：普通表单分段，与导入兼容模式同理
            if ($action === 'localize_compat_start' || empty($_SESSION['si_localize'])) {
                $_SESSION['si_localize'] = ['exclude' => [], 'done' => 0, 'failed' => 0,
                                            'total' => si_remote_image_count()];
            }
            $st = $_SESSION['si_localize'];
            @set_time_limit(120);
            $rep = si_localize_batch(20, $st['exclude']);
            $st['done'] += $rep['done'];
            foreach ($rep['failed'] as $f) { $st['exclude'][] = $f['url']; $st['failed']++; }
            $_SESSION['si_localize'] = $st;
            $processed = $st['done'] + $st['failed'];
            $counts = '　已本地化 <strong>' . $st['done'] . '</strong> 张 · 失败保留远程 <strong>' . $st['failed'] . '</strong> 张';
            $failHtml = '';
            if ($rep['failed']) {
                $failHtml = '<h3>本段失败（保留远程链接）</h3><ul>';
                foreach ($rep['failed'] as $f) $failHtml .= '<li>' . e($f['url']) . '<br><span class="muted">' . e($f['error']) . '</span></li>';
                $failHtml .= '</ul>';
            }
            if ($rep['remaining'] > 0 && ($rep['done'] > 0 || $rep['failed'])) {
                si_compat_page('补下载远程图片进度', $processed, max($st['total'], $processed + $rep['remaining']),
                    $counts, $failHtml, si_compat_next_form('localize_compat_step', []),
                    '若下一段出现 403 页面，说明普通表单也被拦截：回导入页连通性测试确认后加白名单，再点继续补下载。');
            }
            unset($_SESSION['si_localize']);
            si_compat_page('补下载远程图片完成', $processed, max($st['total'], $processed), $counts,
                $failHtml . '<p><a class="btn primary" href="' . url('admin/shopify-import') . '">返回导入页</a></p>',
                null, '失败的图片保留远程链接，可稍后回导入页再次补下载。');
        } elseif ($action === 'fetch_store' || $action === 'fetch_single') {
            if ($action === 'fetch_store') {
                list($ok, $msg, $products, $base) = si_fetch_store($_POST['store'] ?? '');
                $label = '店铺 ' . $base;
            } else {
                list($ok, $msg, $products, $base) = si_fetch_single($_POST['product_url'] ?? '');
                $label = '单品 ' . $base;
            }
            if (!$ok) $error = $msg;
            else {
                $note = $msg;
                si_cache_save($products, $label);
                $preview = ['source' => $label, 'products' => $products];
            }
        } elseif ($action === 'upload_csv') {
            if (empty($_FILES['csv']['tmp_name']) || ($_FILES['csv']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                $error = '请选择要上传的 Shopify CSV 文件。';
            } elseif ((int)($_FILES['csv']['size'] ?? 0) > SI_CSV_MAX_BYTES) {
                $error = 'CSV 超过 20MB，请拆分后再导入。';
            } else {
                list($ok, $msg, $products) = si_parse_csv($_FILES['csv']['tmp_name']);
                if (!$ok) $error = $msg;
                else {
                    $note = $msg;
                    si_cache_save($products, 'CSV 文件');
                    $preview = ['source' => 'CSV 文件', 'products' => $products];
                }
            }
        } elseif ($action === 'import_all') {
            // 无 JS 兜底：一次导入全部勾选
            $cache = si_cache_load($_POST['token'] ?? '');
            if (!$cache) $error = '预览数据已过期，请重新拉取后再导入。';
            else {
                $batch = [];
                foreach ((array)($_POST['sel'] ?? []) as $i) {
                    if (isset($cache['products'][(int)$i])) $batch[] = $cache['products'][(int)$i];
                }
                if (!$batch) $error = '请至少勾选一个商品再导入。';
                else {
                    $report = si_import_batch($batch, si_opts_from_post());
                    adm_task('import', 'Shopify 导入',
                        '新建 ' . $report['created'] . '，更新 ' . $report['updated'] . '，跳过 ' . $report['skipped'] . '，失败 ' . $report['failed']);
                    adm_log('商品管理', 'Shopify 导入 ' . count($batch) . ' 件');
                    $preview = $cache;
                }
            }
        } elseif ($action === 'clear') {
            unset($_SESSION['si_token']);
        }
    }
    if ($preview === null && !empty($_SESSION['si_token'])) {
        $preview = si_cache_load($_SESSION['si_token']);
    }
    $categories = db_all("SELECT * FROM categories ORDER BY sort ASC, id ASC");
    $collections = db_all("SELECT * FROM collections ORDER BY sort_order ASC, id ASC");
    adm_header('Shopify 商品导入', '<a class="btn" href="' . url('admin/products') . '">返回商品列表</a>');
    echo '<style>.si-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:12px}'
        . '.si-grid .adm-box{margin-bottom:0}.si-thumb{width:52px;height:52px;object-fit:cover;border-radius:6px;background:#f0f2f7}'
        . '.si-badge{display:inline-block;padding:1px 8px;border-radius:10px;font-size:12px;background:#eef1f6;color:#606266}'
        . '.si-badge.exist{background:#fff4e0;color:#8a5a00}.si-badge.ok{background:#e7f6ec;color:#146c2e}'
        . '.si-progress{height:10px;background:#eef1f6;border-radius:6px;overflow:hidden;margin:10px 0}'
        . '.si-progress>div{height:100%;width:0;background:var(--purple);transition:width .3s}</style>';
    if ($error !== '') echo '<div class="adm-flash error">' . e($error) . '</div>';
    if ($note !== '') echo '<div class="adm-flash">' . e($note) . '</div>';
    echo '<section class="adm-box"><p class="muted" style="margin:0">把 Shopify 商品搬进 ShopLite：标题、描述、标签、最多 3 维规格、变体 SKU/价格/库存/重量/条码、全部图片与变体绑图都会带过来，形状规格（Round/Oval 等）自动用形状选择器展示。'
        . '默认导入为<strong>草稿</strong>，检查无误后再上架。来源未提供库存数量时，有货按 999 入库，导入后可改。<br>'
        . '<strong>请仅导入自己店铺或已获授权的商品。</strong>这是单向导入工具，不会与 Shopify 保持同步。</p></section>';
    echo si_resume_banner_html();
    echo si_ping_html();
    $remoteCount = 0;
    try { $remoteCount = si_remote_image_count(); } catch (Throwable $ex) {}
    if ($remoteCount > 0) {
        echo '<section class="adm-box"><h2>补下载远程图片</h2>'
            . '<p class="muted">库里还有 <strong id="siRemoteCount">' . $remoteCount . '</strong> 张图片是远程链接（大批量导入时先远程入库保速度）。'
            . '点下方按钮分批下载到本地 uploads 并自动回写引用；下载失败的保留远程链接并报告原因，可重复点继续。</p>'
            . '<form method="post" id="siLocalizeForm" class="adm-form">' . csrf_field()
            . '<p><button class="btn primary" type="submit" id="siLocalizeBtn">开始补下载</button> '
            . '<span class="muted" id="siLocalizeText"></span></p></form>'
            . '<form method="post" id="siLocalizeCompatForm" class="adm-form">' . csrf_field()
            . '<input type="hidden" name="action" value="localize_compat_start">'
            . '<p><button class="btn" type="submit">兼容模式补下载（普通表单分段）</button> '
            . '<span class="muted">AJAX 被服务器 403 拦截时用这个；上方按钮遇 403 也会自动切换到兼容模式。</span></p></form></section>'
            . '<script>(function(){var form=document.getElementById("siLocalizeForm");if(!form)return;'
            . 'var btn=document.getElementById("siLocalizeBtn"),txt=document.getElementById("siLocalizeText");'
            . 'form.addEventListener("submit",function(ev){ev.preventDefault();btn.disabled=true;'
            . 'var exclude=[],doneTotal=0,failedTotal=0;'
            . 'var step=function(){var fd=new FormData(form);fd.set("action","localize_images");fd.set("exclude",JSON.stringify(exclude));'
            . 'fetch(location.href,{method:"POST",body:fd,credentials:"same-origin"})'
            . '.then(function(r){return r.text().then(function(t){var d=null;try{d=JSON.parse(t);}catch(e){}'
            . 'if(!d)throw new Error("HTTP "+r.status+"："+t.replace(/<[^>]+>/g," ").slice(0,160));'
            . 'if(!d.ok)throw new Error(d.error||("HTTP "+r.status));return d.report;});})'
            . '.then(function(rep){doneTotal+=rep.done;rep.failed.forEach(function(f){exclude.push(f.url);failedTotal++;});'
            . 'txt.textContent="已本地化 "+doneTotal+" 张，失败 "+failedTotal+" 张（保留远程），剩余约 "+rep.remaining+" 张…";'
            . 'if(rep.remaining>0&&(rep.done>0||rep.failed.length>0)){step();}'
            . 'else{btn.disabled=false;txt.textContent="补下载结束：本地化 "+doneTotal+" 张，失败 "+failedTotal+" 张（保留远程链接，可稍后再点继续）。刷新页面看最新数量。";}})'
            . '.catch(function(err){if(/HTTP 403/.test(err.message)){txt.textContent="AJAX 被服务器 403 拦截，正在自动切换兼容模式（普通表单分段）补下载…";'
            . 'var cf=document.getElementById("siLocalizeCompatForm");if(cf){cf.submit();return;}}'
            . 'btn.disabled=false;var tip=/HTTP 40[13]|HTTP 419|HTTP 429/.test(err.message)?" 疑似服务器安全规则拦截：可用下方兼容模式补下载；兼容模式也 403 时再到宝塔防火墙拦截日志把 /admin/shopify-import 加入白名单。":"";txt.textContent="补下载中断："+err.message+tip+" 已本地化 "+doneTotal+" 张，可重新点击继续。";});};'
            . 'step();});})();</script>';
    }
    echo '<div class="si-grid">'
        . '<section class="adm-box"><h2>① 店铺域名批量导入</h2>'
        . '<p class="muted">填 Shopify 店铺域名，自动拉取全部在售商品（最多 ' . SI_MAX_PRODUCTS . ' 件），预览勾选后导入。</p>'
        . '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="action" value="fetch_store">'
        . '<label>店铺域名<input name="store" placeholder="your-store.myshopify.com 或 www.yourbrand.com" required></label>'
        . '<p><button class="btn primary" type="submit">拉取商品预览</button></p></form></section>'
        . '<section class="adm-box"><h2>② 单个商品链接</h2>'
        . '<p class="muted">粘贴 Shopify 商品详情页链接，只导入这一件。</p>'
        . '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="action" value="fetch_single">'
        . '<label>商品链接<input name="product_url" placeholder="https://your-store.com/products/xxx" required></label>'
        . '<p><button class="btn primary" type="submit">拉取预览</button></p></form></section>'
        . '<section class="adm-box"><h2>③ Shopify CSV 文件</h2>'
        . '<p class="muted">在 Shopify 后台「商品 → 导出」下载 CSV 后上传。店铺开了密码/接口被关时用这个最稳。</p>'
        . '<form method="post" enctype="multipart/form-data" class="adm-form">' . csrf_field() . '<input type="hidden" name="action" value="upload_csv">'
        . '<label>CSV 文件<input type="file" name="csv" accept=".csv,text/csv" required></label>'
        . '<p><button class="btn primary" type="submit">上传并预览</button></p></form></section>'
        . '</div>';
    if ($report !== null) {
        echo si_report_html($report);
    }
    if ($preview !== null && !empty($preview['products'])) {
        echo si_preview_html($preview, $categories, $collections);
    }
    adm_footer();
}

function si_report_html($report) {
    $labels = ['created' => '新建', 'updated' => '覆盖更新', 'skipped' => '跳过', 'failed' => '失败'];
    $h = '<section class="adm-box" id="siReport"><h2>导入结果</h2>'
        . '<p>新建 <strong>' . $report['created'] . '</strong> · 覆盖更新 <strong>' . $report['updated'] . '</strong>'
        . ' · 跳过 <strong>' . $report['skipped'] . '</strong> · 失败 <strong>' . $report['failed'] . '</strong>'
        . '　<a class="btn" href="' . url('admin/products?status=draft') . '">去商品列表检查草稿</a></p>'
        . '<div class="table-scroll"><table class="adm-table"><tr><th>商品</th><th>结果</th><th>说明</th></tr>';
    foreach ($report['items'] as $item) {
        $h .= '<tr><td>' . e($item['title']) . '<br><span class="muted">' . e($item['handle']) . '</span></td>'
            . '<td><span class="si-badge' . ($item['result'] === 'failed' ? ' exist' : ' ok') . '">' . $labels[$item['result']] . '</span></td>'
            . '<td>' . e($item['message']);
        foreach ($item['warnings'] as $w) $h .= '<br><span class="muted">⚠ ' . e($w) . '</span>';
        $h .= '</td></tr>';
    }
    return $h . '</table></div></section>';
}

function si_preview_html($preview, $categories, $collections) {
    $products = $preview['products'];
    $token = $_SESSION['si_token'] ?? '';
    $existingMap = si_existing_map($products);
    $h = '<section class="adm-box" id="siPreview"><h2>预览：' . e($preview['source']) . '（共 ' . count($products) . ' 件）</h2>'
        . '<form method="post" id="siImportForm" class="adm-form">' . csrf_field()
        . '<input type="hidden" name="action" value="import_compat_start"><input type="hidden" name="token" value="' . e($token) . '">'
        . '<div class="si-grid" style="grid-template-columns:repeat(auto-fit,minmax(200px,1fr))">'
        . '<label>已存在时（按 handle/SKU 判重）<select name="dedupe">'
        . '<option value="skip" selected>跳过已存在（默认）</option><option value="update">覆盖更新</option><option value="copy">新建副本</option></select></label>'
        . '<label>导入状态<select name="status"><option value="draft" selected>草稿（默认，检查后再上架）</option>'
        . '<option value="active">直接上架</option><option value="source">跟随来源状态</option></select></label>'
        . '<label>图片处理<select name="image_mode"><option value="defer" selected>先远程入库，导入后补下载（推荐，大批量最稳）</option>'
        . '<option value="download">导入时下载到本地（小批量）</option>'
        . '<option value="remote">一直引用远程链接</option></select></label>'
        . '<label>目标分类<select name="category_id"><option value="0">不指定分类</option>';
    if (function_exists('adm_category_select_options')) {
        $h .= str_replace('<option value="">未分类</option>', '', adm_category_select_options($categories, 0));
    } else {
        foreach ($categories as $c) $h .= '<option value="' . $c['id'] . '">' . e($c['name']) . '</option>';
    }
    $h .= '</select></label><label>目标专辑<select name="collection_id"><option value="0">不加入专辑</option>';
    foreach ($collections as $c) {
        $h .= '<option value="' . $c['id'] . '">' . e($c['title']) . (($c['mode'] ?? 'manual') === 'auto' ? '（自动规则）' : '') . '</option>';
    }
    $h .= '</select></label>'
        . '<label>导入方式<select name="import_mode" id="siImportMode">'
        . '<option value="auto" selected>自动（先 AJAX，遇 403 自动切换兼容模式）</option>'
        . '<option value="compat">兼容模式（普通表单分段，被 403 拦截时用）</option>'
        . '<option value="ajax">AJAX 模式（不自动切换）</option></select></label></div>'
        . '<p class="muted">覆盖更新时状态也会按上方设置；图片下载失败的会保留远程链接并在结果里报告。'
        . '兼容模式每段 ' . SI_JOB_STEP . ' 件自动提交下一段，进度页可暂停，断点可续传。</p>'
        . '<div class="toolbar"><label class="check"><input type="checkbox" id="siCheckAll" checked> 全选</label>'
        . '<input type="search" id="siSearch" placeholder="搜索标题 / handle 过滤" style="width:240px">'
        . '<span class="muted" id="siSelCount"></span><span class="spacer"></span>'
        . '<button class="btn primary" type="submit" id="siImportBtn">导入所选商品</button></div>'
        . '<div class="si-progress" id="siProgressWrap" hidden><div id="siProgressBar"></div></div>'
        . '<p class="muted" id="siProgressText"></p>'
        . '<div class="table-scroll"><table class="adm-table" id="siTable"><tr><th></th><th>图片</th><th>标题</th><th>价格</th><th>变体</th><th>库存</th><th>状态</th></tr>';
    foreach ($products as $i => $p) {
        $prices = array_map(function ($v) { return (float)$v['price']; }, $p['variants']);
        $min = $prices ? min($prices) : 0;
        $max = $prices ? max($prices) : 0;
        $stock = 0;
        foreach ($p['variants'] as $v) $stock += (int)$v['stock'];
        $existing = isset($existingMap[$i]) ? ['id' => $existingMap[$i]] : null;
        $h .= '<tr data-search="' . e(strtolower($p['title'] . ' ' . $p['handle'])) . '"'
            . ($i >= 100 ? ' class="si-row-more" style="display:none"' : '') . '>'
            . '<td><input type="checkbox" class="si-sel" name="sel[]" value="' . $i . '" checked></td>'
            . '<td>' . (!empty($p['images'][0]) ? '<img class="si-thumb" src="' . e($p['images'][0]) . '" alt="" loading="lazy">' : '<span class="muted">无图</span>') . '</td>'
            . '<td>' . e($p['title']) . '<br><span class="muted">' . e($p['handle'])
            . ($p['vendor'] !== '' ? ' · ' . e($p['vendor']) : '') . ($p['type'] !== '' ? ' · ' . e($p['type']) : '') . '</span></td>'
            . '<td>' . money_base($min) . ($max > $min ? ' – ' . money_base($max) : '') . '</td>'
            . '<td>' . count($p['variants']) . ' 个'
            . ($p['options'] ? '<br><span class="muted">' . e(implode(' / ', array_map(function ($o) { return $o['name']; }, $p['options']))) . '</span>' : '') . '</td>'
            . '<td>' . ($stock > 0 ? $stock : '<span class="muted">缺货</span>') . '</td>'
            . '<td>' . ($existing ? '<span class="si-badge exist">已存在 #' . $existing['id'] . '</span>' : '<span class="si-badge ok">新商品</span>') . '</td></tr>';
    }
    $h .= '</table></div>'
        . (count($products) > 100
            ? '<p><button type="button" class="btn" id="siShowMore">显示更多（已显示 100 / ' . count($products) . '，勾选状态不受影响）</button></p>'
            : '')
        . '</form><div id="siReportSlot"></div></section>';
    $h .= <<<'SIJS'
<script>(function(){
var form=document.getElementById("siImportForm");if(!form)return;
var boxes=function(){return Array.prototype.slice.call(document.querySelectorAll(".si-sel"));};
var count=function(){var n=boxes().filter(function(b){return b.checked;}).length;
document.getElementById("siSelCount").textContent="已选 "+n+" / "+boxes().length+" 件";return n;};
boxes().forEach(function(b){b.addEventListener("change",count);});count();
document.getElementById("siCheckAll").addEventListener("change",function(){
var on=this.checked;document.querySelectorAll("#siTable tr[data-search]").forEach(function(tr){
if(tr.style.display!=="none"){var b=tr.querySelector(".si-sel");if(b)b.checked=on;}});count();});
var shown=100;
var showMore=document.getElementById("siShowMore");
if(showMore)showMore.addEventListener("click",function(){
var rows=document.querySelectorAll("#siTable tr.si-row-more"),n=0;
rows.forEach(function(tr){if(n<100&&tr.style.display==="none"){tr.style.display="";n++;}});
shown+=n;var total=boxes().length;
if(shown>=total)showMore.style.display="none";
else showMore.textContent="显示更多（已显示 "+shown+" / "+total+"，勾选状态不受影响）";});
document.getElementById("siSearch").addEventListener("input",function(){var q=this.value.toLowerCase();
document.querySelectorAll("#siTable tr[data-search]").forEach(function(tr){
if(q){tr.style.display=(tr.dataset.search.indexOf(q)>-1)?"":"none";}
else{tr.style.display=tr.classList.contains("si-row-more")?"none":"";}});
if(showMore)showMore.style.display=q?"none":"";});
// 服务端任务导入：浏览器只传 token + 选中范围（全选只传排除项），之后每步只传 job_id。
// 商品内容全程留在服务端缓存，请求体极小、请求次数少。
// 导入方式：自动（先 AJAX fetch，遇 HTTP 403 自动降级兼容模式）/ 兼容（普通表单分段）/ AJAX（不降级）。
// 有些服务器 WAF 只拦 fetch+FormData 的 AJAX POST、普通表单 POST 能通，兼容模式与预览拉取同特征。
var tokenInput=form.querySelector('input[name="token"]');
var modeSel=document.getElementById("siImportMode");
try{var savedMode=localStorage.getItem("si-import-mode");
if(modeSel&&savedMode)modeSel.value=savedMode;}catch(e){}
if(modeSel)modeSel.addEventListener("change",function(){
try{localStorage.setItem("si-import-mode",modeSel.value);}catch(e){}});
var importMode=function(){return modeSel?modeSel.value:"auto";};
// 普通表单提交（urlencoded，与预览拉取同特征，不用 fetch/FormData）
var compatSubmit=function(fields){
var f=document.createElement("form");f.method="post";f.action=form.getAttribute("action")||location.href;
fields._csrf=form.querySelector('input[name="_csrf"]').value;
Object.keys(fields).forEach(function(k){var i=document.createElement("input");
i.type="hidden";i.name=k;i.value=fields[k];f.appendChild(i);});
document.body.appendChild(f);f.submit();};
var selectionFields=function(selAll){
var all=boxes().map(function(b){return parseInt(b.value,10);});
var fields={token:tokenInput.value};
["dedupe","status","image_mode","category_id","collection_id"].forEach(function(n){
var el=form.querySelector('[name="'+n+'"]');if(el)fields[n]=el.value;});
if(selAll.length>all.length/2){var selSet={};selAll.forEach(function(i){selSet[i]=1;});
fields.sel_mode="all";fields.exclude=JSON.stringify(all.filter(function(i){return !selSet[i];}));}
else{fields.sel_mode="list";fields.indexes=JSON.stringify(selAll);}
return fields;};
var storeKey="si-job-"+(tokenInput?tokenInput.value:"");
var saved=null;try{saved=JSON.parse(localStorage.getItem(storeKey)||"null");}catch(e){}
var btn=document.getElementById("siImportBtn"),txt=document.getElementById("siProgressText");
if(saved&&saved.job_id&&saved.done<saved.total){
txt.textContent="检测到上次未完成的导入：已处理 "+saved.done+" / "+saved.total+" 件。点下方按钮将从断点继续（已处理的不会重复）。";
btn.textContent="继续导入（断点续传）";}
var WAF_TIP="疑似被服务器安全规则拦截（宝塔网站防火墙 / Apache mod_security）。先把导入方式切到「兼容模式（普通表单分段）」再点继续（自动模式遇 403 会自动切换）；兼容模式也 403 时，再到宝塔面板 → 安全/网站防火墙 → 查看拦截日志，把本站 /admin/shopify-import 加入白名单或关闭命中的规则（常见为 SQL 注入/XSS/频繁请求拦截），没有防火墙插件时查 Apache error_log 里的 mod_security 记录。已导入的不会重复。";
form.addEventListener("submit",function(ev){
var selAll=boxes().filter(function(b){return b.checked;}).map(function(b){return parseInt(b.value,10);});
if(!selAll.length&&!(saved&&saved.job_id)){ev.preventDefault();alert("请至少勾选一个商品再导入。");return;}
if(importMode()==="compat"){ev.preventDefault();
if(saved&&saved.job_id)compatSubmit({action:"import_compat_step",job_id:saved.job_id});
else{var cf=selectionFields(selAll);cf.action="import_compat_start";compatSubmit(cf);}
return;}
if(!window.fetch){if(saved&&saved.job_id){ev.preventDefault();
compatSubmit({action:"import_compat_step",job_id:saved.job_id});}return;}
ev.preventDefault();
btn.disabled=true;btn.textContent="导入中…";
var wrap=document.getElementById("siProgressWrap"),bar=document.getElementById("siProgressBar");
wrap.hidden=false;
var labels={created:"新建",updated:"覆盖更新",skipped:"跳过",failed:"失败"};
var esc=function(s){var d=document.createElement("div");d.textContent=s;return d.innerHTML;};
var total={created:0,updated:0,skipped:0,failed:0,items:[]};
var doneCount=0,totalCount=selAll.length,jobId=null;
if(saved&&saved.job_id){jobId=saved.job_id;doneCount=saved.done||0;totalCount=saved.total||selAll.length;
["created","updated","skipped","failed"].forEach(function(k){total[k]=(saved.counts&&saved.counts[k])||0;});
total.items=saved.items||[];}
var render=function(){var h='<section class="adm-box"><h2>导入结果</h2><p>新建 <strong>'+total.created+'</strong> · 覆盖更新 <strong>'+total.updated+'</strong> · 跳过 <strong>'+total.skipped+'</strong> · 失败 <strong>'+total.failed+'</strong></p>';
h+='<div class="table-scroll"><table class="adm-table"><tr><th>商品</th><th>结果</th><th>说明</th></tr>';
total.items.forEach(function(it){h+="<tr><td>"+esc(it.title)+'<br><span class="muted">'+esc(it.handle)+"</span></td><td>"+labels[it.result]+"</td><td>"+esc(it.message);
(it.warnings||[]).forEach(function(w){h+='<br><span class="muted">⚠ '+esc(w)+"</span>";});h+="</td></tr>";});
h+="</table></div></section>";document.getElementById("siReportSlot").innerHTML=h;};
var persist=function(){try{localStorage.setItem(storeKey,JSON.stringify({job_id:jobId,done:doneCount,total:totalCount,
counts:{created:total.created,updated:total.updated,skipped:total.skipped,failed:total.failed},
items:total.items.slice(-200)}));}catch(e){}};
var progress=function(note){bar.style.width=Math.round(doneCount/Math.max(1,totalCount)*100)+"%";
txt.textContent="已处理 "+doneCount+" / "+totalCount+" 件（新建 "+total.created+"，跳过 "+total.skipped+"，失败 "+total.failed+"）"+(note?"。"+note:"…");};
var stopWith=function(msg){txt.textContent="导入已停止（已处理 "+doneCount+" / "+totalCount+" 件，未处理的没有记失败）："+msg;
btn.disabled=false;btn.textContent="继续导入（断点续传）";persist();render();};
var post=function(fields){
var fd=new FormData();
fd.set("_csrf",form.querySelector('input[name="_csrf"]').value);
Object.keys(fields).forEach(function(k){fd.set(k,fields[k]);});
return fetch(form.getAttribute("action")||location.href,{method:"POST",body:fd,credentials:"same-origin"})
.then(function(r){return r.text().then(function(t){var d=null;try{d=JSON.parse(t);}catch(e){}
if(r.status===401||r.status===403||r.status===419||r.status===429){
var err=new Error("服务器返回 HTTP "+r.status+" 拦截了导入请求。"+WAF_TIP);
err.fatal=true;err.status=r.status;throw err;}
if(!d){var snip=t.replace(/<[^>]+>/g," ").replace(/\s+/g," ").trim().slice(0,180);
throw new Error("HTTP "+r.status+(r.status===504||r.status===502?"（网关超时）":"")+(snip?"："+snip:""));}
if(!d.ok){var err2=new Error(d.error||("HTTP "+r.status));err2.fatal=true;throw err2;}
return d;});});};
var finish=function(){bar.style.width="100%";
txt.textContent="导入完成：新建 "+total.created+"，更新 "+total.updated+"，跳过 "+total.skipped+"，失败 "+total.failed+"。去商品列表检查草稿；图片若选了先远程入库，刷新本页点「补下载远程图片」本地化。";
btn.disabled=false;btn.textContent="导入所选商品";
try{localStorage.removeItem(storeKey);}catch(e){}saved=null;jobId=null;render();};
var retries=0;
// 自动模式遇 403：降级兼容模式（普通表单分段）继续同一任务/同一选中范围，并记住以后默认兼容
var degradeIf403=function(err){
if(err.status!==403||importMode()!=="auto")return false;
try{localStorage.setItem("si-import-mode","compat");}catch(e){}
if(modeSel)modeSel.value="compat";
txt.textContent="AJAX 导入被服务器 HTTP 403 拦截，正在自动切换兼容模式（普通表单分段）继续，已处理 "+doneCount+" / "+totalCount+" 件不会重复…";
persist();
if(jobId)compatSubmit({action:"import_compat_step",job_id:jobId});
else{var cf=selectionFields(selAll);cf.action="import_compat_start";compatSubmit(cf);}
return true;};
var step=function(){
post({action:"import_step",job_id:jobId}).then(function(d){
retries=0;doneCount=d.done;totalCount=d.total;
["created","updated","skipped","failed"].forEach(function(k){total[k]=d.counts[k]||0;});
total.items=total.items.concat(d.items||[]);
persist();progress();
if(d.remaining>0)step();else finish();
}).catch(function(err){
if(degradeIf403(err))return;
if(err.fatal){stopWith(err.message);return;}
// 临时网络/网关错误：任务进度在服务端，稍等重试本步即可，不记失败、不空跑
if(retries<3){retries++;progress("本步请求失败（"+err.message+"），"+(retries*2)+" 秒后自动重试（第 "+retries+" 次）");
setTimeout(step,retries*2000);return;}
stopWith("连续请求失败（"+err.message+"）。进度已保存在服务端，网络恢复后点按钮继续。");});};
if(jobId){progress();step();return;}
// 建任务：全选（或勾选过半）只传排除项，请求体保持极小
var fields=selectionFields(selAll);fields.action="import_start";
post(fields).then(function(d){jobId=d.job_id;totalCount=d.total;doneCount=0;persist();progress();step();})
.catch(function(err){if(degradeIf403(err))return;stopWith(err.message);});});})();
</script>
SIJS;
    return $h;
}
