<?php
// ShopLite v1.2 功能层：迁移、埋点扩展、货币、脚本/元字段、Webhook、API、插件扩展、积木

// ---------- v1.2 迁移（幂等） ----------
function sl_migrate_v12(PDO $db, $driver) {
    $pk = $driver === 'sqlite' ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
    $engine = $driver === 'sqlite' ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC';
    $changes = 0;
    $tables = [
        "CREATE TABLE IF NOT EXISTS email_log (id $pk, type VARCHAR(40), recipient VARCHAR(190), subject TEXT, status VARCHAR(20) DEFAULT 'sent', opened_at DATETIME, clicked_at DATETIME, order_id INT, amount DECIMAL(10,2) DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS phrases (id $pk, group_name VARCHAR(120) DEFAULT '通用', title VARCHAR(255), content TEXT, sort INT DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS custom_scripts (id $pk, name VARCHAR(160), position VARCHAR(30) DEFAULT 'head', pages VARCHAR(255) DEFAULT 'all', code TEXT, active INT DEFAULT 1, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS metafield_defs (id $pk, owner_type VARCHAR(30), name VARCHAR(160), namespace VARCHAR(80), field_key VARCHAR(80), field_type VARCHAR(30) DEFAULT 'text', required INT DEFAULT 0, front_visible INT DEFAULT 1, validation VARCHAR(255), created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS metafield_values (id $pk, def_id INT, owner_type VARCHAR(30), owner_id INT, value TEXT)$engine",
        "CREATE TABLE IF NOT EXISTS webhooks (id $pk, name VARCHAR(160), events TEXT, url TEXT, secret VARCHAR(160), active INT DEFAULT 1, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS webhook_logs (id $pk, webhook_id INT, event VARCHAR(60), payload TEXT, status_code INT DEFAULT 0, response TEXT, success INT DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS api_apps (id $pk, name VARCHAR(160), scopes VARCHAR(255) DEFAULT 'products,orders,customers', active INT DEFAULT 1, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS access_tokens (id $pk, app_id INT, name VARCHAR(160), token_hash VARCHAR(128), scopes VARCHAR(255), expires_at DATETIME, revoked INT DEFAULT 0, last_used_at DATETIME, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS custom_files (id $pk, filename VARCHAR(190), path VARCHAR(255), content TEXT, active INT DEFAULT 1, updated_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS proxy_rules (id $pk, source_path VARCHAR(255), target_url TEXT, mode VARCHAR(20) DEFAULT 'redirect', forward_headers INT DEFAULT 0, active INT DEFAULT 1, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS system_notices (id $pk, title VARCHAR(255), body TEXT, level VARCHAR(20) DEFAULT 'info', active INT DEFAULT 1, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS admin_login_log (id $pk, admin_id INT, admin_name VARCHAR(120), ip VARCHAR(60), device TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS coupon_uses (id $pk, coupon_code VARCHAR(60), email VARCHAR(190), customer_id INT, order_id INT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS promotion_uses (id $pk, promotion_id INT, email VARCHAR(190), customer_id INT, order_id INT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS points_lots (id $pk, customer_id INT, remaining INT DEFAULT 0, expires_at DATETIME, source_log_id INT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
    ];
    foreach ($tables as $sql) {
        if (preg_match('/CREATE TABLE IF NOT EXISTS (\\w+)/', $sql, $m) && !sl_table_exists($db, $driver, $m[1])) $changes++;
        $db->exec($sql);
    }
    if (function_exists('sl_mysql_relax_text_columns')) {
        $changes += sl_mysql_relax_text_columns($db, $driver, [
            ['email_log','subject'], ['webhooks','url'], ['proxy_rules','target_url'], ['admin_login_log','device'],
            ['products','subtitle'], ['products','supplier'], ['products','product_type'], ['products','image'],
            ['variants','image'], ['categories','icon'], ['abandoned_checkouts','device'],
            ['abandoned_checkouts','utm_source'], ['abandoned_checkouts','utm_campaign'],
            ['admins','last_device'], ['blog_posts','tags'], ['blog_categories','cover'], ['blog_categories','seo_desc'], ['pages','seo_desc'],
        ]);
    }
    $cols = [
        // 埋点扩展
        ['events','page_type',"VARCHAR(40) DEFAULT ''"], ['events','duration','INT DEFAULT 0'],
        ['events','is_bounce','INT DEFAULT 0'], ['events','plugin_key',"VARCHAR(60) DEFAULT ''"],
        ['events','meta','TEXT'], ['events','country',"VARCHAR(80) DEFAULT ''"],
        // 商品/变体/分类/标签
        ['products','subtitle','TEXT'], ['products','supplier','TEXT'],
        ['products','product_type','TEXT'], ['products','is_virtual','INT DEFAULT 0'],
        ['products','sort_order','INT DEFAULT 0'], ['products','image','TEXT'],
        ['products','virtual_sales','INT DEFAULT 0'], ['products','virtual_views','INT DEFAULT 0'],
        ['products','virtual_favorites','INT DEFAULT 0'], ['products','virtual_carts','INT DEFAULT 0'],
        ['products','shipping_template_id','INT DEFAULT 0'],
        ['products','option1_display',"VARCHAR(20) DEFAULT 'text'"], ['products','option2_display',"VARCHAR(20) DEFAULT 'text'"],
        ['menu_items','dropdown_style',"VARCHAR(20) DEFAULT 'dropdown'"],
        ['variants','image','TEXT'], ['variants','compare_price','DECIMAL(10,2) DEFAULT 0'],
        ['categories','icon','TEXT'], ['categories','visible','INT DEFAULT 1'],
        ['tags','color',"VARCHAR(20) DEFAULT '#6c4cf1'"],
        ['reviews','images','TEXT'], ['reviews','variant_label',"VARCHAR(160) DEFAULT ''"],
        ['reviews','helpful','INT DEFAULT 0'], ['reviews','tags',"VARCHAR(255) DEFAULT ''"],
        ['products','trend_tag',"VARCHAR(120) DEFAULT ''"], ['products','hot_label',"VARCHAR(60) DEFAULT ''"],
        // 顾客/积分
        ['customers','subscribed','INT DEFAULT 0'], ['customers','group_name',"VARCHAR(80) DEFAULT ''"],
        ['points_log','expires_at','DATETIME'], ['email_log','token',"VARCHAR(80) DEFAULT ''"],
        // 营销
        ['promotions','tiers','TEXT'], ['promotions','scope_type',"VARCHAR(20) DEFAULT 'all'"],
        ['promotions','scope_ids','TEXT'], ['promotions','exclude_ids','TEXT'],
        ['promotions','per_user_limit','INT DEFAULT 0'], ['promotions','total_limit','INT DEFAULT 0'],
        ['promotions','usage_count','INT DEFAULT 0'], ['promotions','qty_threshold','INT DEFAULT 0'],
        ['promotions','countries','TEXT'],
        ['coupons','per_user_limit','INT DEFAULT 0'], ['coupons','first_order_only','INT DEFAULT 0'],
        ['coupons','customer_group',"VARCHAR(80) DEFAULT ''"], ['coupons','batch_id',"VARCHAR(40) DEFAULT ''"],
        // 物流/税费
        ['shipping_zones','postcodes','TEXT'], ['shipping_zones','per_item_fee','DECIMAL(10,2) DEFAULT 0'],
        ['shipping_zones','surcharge','DECIMAL(10,2) DEFAULT 0'], ['shipping_zones','tag_limit',"VARCHAR(120) DEFAULT ''"],
        ['shipping_zones','eta_text',"VARCHAR(160) DEFAULT ''"], ['shipping_zones','warehouse',"VARCHAR(160) DEFAULT ''"],
        ['tax_rates','name',"VARCHAR(160) DEFAULT ''"], ['tax_rates','tiers','TEXT'],
        ['tax_rates','shipping_taxable','INT DEFAULT 0'], ['tax_rates','show_tax_id','INT DEFAULT 0'],
        ['tax_rates','tax_id',"VARCHAR(80) DEFAULT ''"],
        // 支付渠道配置（密钥掩码存，表单不回显）
        ['payment_methods','config','TEXT'], ['payment_methods','countries','TEXT'],
        // 订单/弃单
        ['orders','points_discount','DECIMAL(10,2) DEFAULT 0'], ['orders','points_used','INT DEFAULT 0'],
        ['orders','cod_fee','DECIMAL(10,2) DEFAULT 0'], ['orders','is_test','INT DEFAULT 0'],
        ['orders','attribution','TEXT'], ['orders','carrier','TEXT'],
        ['orders','paid_at','DATETIME'], ['orders','shipped_at','DATETIME'],
        ['abandoned_checkouts','province',"VARCHAR(80) DEFAULT ''"], ['abandoned_checkouts','postcode',"VARCHAR(30) DEFAULT ''"],
        ['abandoned_checkouts','billing_json','TEXT'], ['abandoned_checkouts','payment_method',"VARCHAR(60) DEFAULT ''"],
        ['abandoned_checkouts','shipping_method',"VARCHAR(40) DEFAULT ''"], ['abandoned_checkouts','source',"VARCHAR(60) DEFAULT ''"],
        ['abandoned_checkouts','utm_source','TEXT'], ['abandoned_checkouts','utm_campaign','TEXT'],
        ['abandoned_checkouts','ip',"VARCHAR(60) DEFAULT ''"], ['abandoned_checkouts','device','TEXT'],
        ['abandoned_checkouts','discount','DECIMAL(10,2) DEFAULT 0'], ['abandoned_checkouts','shipping_fee','DECIMAL(10,2) DEFAULT 0'],
        ['abandoned_checkouts','tax_amount','DECIMAL(10,2) DEFAULT 0'], ['abandoned_checkouts','total','DECIMAL(10,2) DEFAULT 0'],
        // 员工
        ['admins','name',"VARCHAR(120) DEFAULT ''"], ['admins','email',"VARCHAR(190) DEFAULT ''"],
        ['admins','mask_data','INT DEFAULT 0'], ['admins','last_ip',"VARCHAR(60) DEFAULT ''"],
        ['admins','last_device','TEXT'],
        // 博客
        ['blog_posts','tags','TEXT'], ['blog_posts','allow_comments','INT DEFAULT 1'],
        ['blog_categories','description','TEXT'], ['blog_categories','cover','TEXT'],
        ['blog_categories','seo_title',"VARCHAR(255) DEFAULT ''"], ['blog_categories','seo_desc','TEXT'],
        ['pages','is_terms','INT DEFAULT 0'], ['pages','seo_title',"VARCHAR(255) DEFAULT ''"], ['pages','seo_desc','TEXT'],
        ['menus','name2',"VARCHAR(120) DEFAULT ''"],
        ['menu_items','target',"VARCHAR(20) DEFAULT '_self'"], ['menu_items','icon',"VARCHAR(80) DEFAULT ''"],
        ['topics','starts_at','DATETIME'], ['topics','ends_at','DATETIME'],
        ['ab_tests','goal',"VARCHAR(40) DEFAULT 'purchase'"], ['ab_tests','starts_at','DATETIME'], ['ab_tests','ends_at','DATETIME'],
        ['materials','file_type',"VARCHAR(30) DEFAULT ''"],
    ];
    $changes += sl_add_columns_grouped($db, $driver, $cols);
    sl_seed_v12($db);
    try { $db->exec("UPDATE products SET option1_display = 'shape' WHERE slug = 'solitaire-diamond-ring'"); } catch (Throwable $e) {}
    try { $db->exec("UPDATE menu_items SET dropdown_style = 'mega' WHERE label = 'Categories'"); } catch (Throwable $e) {}
    return $changes;
}

function sl_seed_v12(PDO $db) {
    $ins = function ($sql, $p = []) use ($db) { $db->prepare($sql)->execute($p); return $db->lastInsertId(); };
    $one = function ($sql, $p = []) use ($db) { $s = $db->prepare($sql); $s->execute($p); return $s->fetch(PDO::FETCH_ASSOC); };
    $defaults = [
        // 评论设置
        'review_enabled' => '1', 'review_require_approval' => '1', 'review_buyers_only' => '1',
        'review_show_rating' => '1', 'review_per_page' => '10', 'review_sensitive_words' => '',
        'review_auto_approve_stars' => '0',
        // 积分设置
        'points_enabled' => '1', 'points_register_bonus' => '0', 'points_review_bonus' => '0',
        'points_redeem_rate' => '100', 'points_redeem_max_pct' => '30', 'points_expiry_days' => '0',
        'points_name' => 'Points',
        // 优惠码横幅
        'coupon_banner_enabled' => '0', 'coupon_banner_text' => 'Have a discount code? Enter it below.',
        'coupon_banner_bg' => '#f3efff', 'coupon_banner_color' => '#3b2a7a', 'coupon_banner_position' => 'top',
        // 归因
        'attribution_model' => 'last', 'attribution_window_days' => '30',
        'store_open' => '1', 'store_password_enabled' => '0', 'store_password' => '',
        'store_language' => 'en', 'store_timezone' => 'Asia/Shanghai', 'contact_phone' => '', 'store_address' => '',
        'habit_address_format' => 'standard', 'habit_abandoned_email_hours' => '0', 'habit_cart_drawer' => 'drawer',
        'email_order_enabled' => '1', 'email_ship_enabled' => '1',
        'pixel_snapchat' => '', 'pixel_pinterest' => '', 'pixel_twitter' => '', 'pixel_bing' => '',
        // 货币
        'currencies_json' => '', 'currency_markup_pct' => '0', 'currency_rounding' => 'none',
        'currency_switcher_style' => 'select',
        // 测试模式 / 条款
        'test_mode' => '0', 'terms_text' => '', 'terms_checkbox_text' => 'I agree to the Terms of Service',
        // 全局配置
        'global_config_json' => '',
        // 积木
        'home_blocks_draft' => '', 'home_blocks_published' => '',
        // 订单表头偏好
        'order_columns_json' => '',
    ];
    foreach ($defaults as $k => $v) {
        if (!$one("SELECT k FROM settings WHERE k = ?", [$k])) $ins("INSERT INTO settings (k, v) VALUES (?, ?)", [$k, $v]);
    }
    // 集成模块：现有 6 个 + 新增 4 个（系统集成形态，不做可安装应用/市场）
    $moduleSeed = [
        ['coupon_popup', '优惠券弹窗', '进站弹窗展示优惠码，可一键复制', 0, '{"code":"WELCOME10","title":"10% off your first order","delay":3}'],
        ['bundle', '捆绑组合优惠', '同时购买指定两件商品立减，结账逐行显示', 0, '{"product_a":0,"product_b":0,"discount":10}'],
        ['sticky_atc', '详情页漂浮加购按钮', '详情页滚动后底部固定加购条', 0, '{"text":"Add to cart"}'],
        ['exit_intent', '离开意图弹窗', '鼠标移出顶部时弹出挽留文案/优惠码', 0, '{"title":"Before you go","body":"Use code WELCOME10 for 10% off.","code":"WELCOME10"}'],
    ];
    foreach ($moduleSeed as $p) {
        if (!$one("SELECT id FROM plugins WHERE pkey = ?", [$p[0]])) {
            $ins("INSERT INTO plugins (pkey, name, description, enabled, config) VALUES (?, ?, ?, ?, ?)", $p);
        }
    }
    // 自定义文件：robots.txt
    if (!$one("SELECT id FROM custom_files WHERE path = 'robots.txt'")) {
        $ins("INSERT INTO custom_files (filename, path, content, active) VALUES ('robots.txt', 'robots.txt', ?, 1)",
            ["User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /checkout\nDisallow: /cart\n"]);
    }
    // 常用话术示例
    if (!$one("SELECT id FROM phrases LIMIT 1")) {
        $ins("INSERT INTO phrases (group_name, title, content, sort) VALUES ('物流', '发货通知', 'Hi {{name}}, your order {{order_no}} has shipped. Tracking: {{tracking_no}}', 1)");
        $ins("INSERT INTO phrases (group_name, title, content, sort) VALUES ('售后', '退货指引', 'Hi {{name}}, you can return unused items within 30 days. Please reply with your order number {{order_no}}.', 2)");
        $ins("INSERT INTO phrases (group_name, title, content, sort) VALUES ('付款', '付款提醒', 'Hi {{name}}, your order {{order_no}} is awaiting payment. Please use the order number as payment reference.', 3)");
    }
    // 货币默认：仅基础货币
    $cur = $one("SELECT v FROM settings WHERE k = 'currencies_json'");
    if (!$cur || trim((string)$cur['v']) === '') {
        $base = $one("SELECT v FROM settings WHERE k = 'currency'");
        $code = ($base && $base['v']) ? $base['v'] : 'USD';
        $json = json_encode([['code' => $code, 'rate' => 1, 'enabled' => 1]]);
        if ($cur) $db->prepare("UPDATE settings SET v = ? WHERE k = 'currencies_json'")->execute([$json]);
        else $ins("INSERT INTO settings (k, v) VALUES ('currencies_json', ?)", [$json]);
    }
    try {
        $db->exec("DELETE FROM plugins WHERE pkey IN ('stage_discount','festival','content_protect','multi_popup','cart_wake','danmaku','badge_label','bulk_add')");
        $db->exec("DELETE FROM settings WHERE substr(k, 1, 4) = 'cod_'");
        // 消息中心只保留真实业务消息：清掉旧版种子里的版本公告
        $db->exec("DELETE FROM system_notices WHERE title LIKE 'ShopLite v%已就绪'");
    } catch (Throwable $ex) {}
    try {
        foreach ($db->query("SELECT id, points FROM customers WHERE points > 0") as $c) {
            $has = $one("SELECT id FROM points_lots WHERE customer_id = ? LIMIT 1", [$c['id']]);
            if (!$has) $ins("INSERT INTO points_lots (customer_id, remaining, expires_at) VALUES (?, ?, NULL)", [$c['id'], (int)$c['points']]);
        }
    } catch (Throwable $ex) {}
}

// ---------- 订单状态映射（v1.2 页签口径） ----------
// 页签：待发货=paid（已付未发），支付中=pending（未付款，归弃单列表），已发货=shipped，已完成=completed，已作废=cancelled
function order_tab_map() {
    return [
        'to_ship' => ['label' => '待发货', 'statuses' => ['paid']],
        'paying' => ['label' => '支付中', 'statuses' => ['pending']],
        'shipped' => ['label' => '已发货', 'statuses' => ['shipped']],
        'completed' => ['label' => '已完成', 'statuses' => ['completed']],
        'voided' => ['label' => '已作废', 'statuses' => ['cancelled']],
        'all' => ['label' => '全部', 'statuses' => []],
    ];
}

// ---------- 货币 ----------
function currencies_list() {
    $rows = json_decode(setting('currencies_json', '[]'), true) ?: [];
    $base = setting('currency', 'USD');
    $hasBase = false;
    foreach ($rows as $r) if (($r['code'] ?? '') === $base) $hasBase = true;
    if (!$hasBase) array_unshift($rows, ['code' => $base, 'rate' => 1, 'enabled' => 1]);
    return $rows;
}
function display_currency() {
    $code = $_SESSION['display_currency'] ?? setting('currency', 'USD');
    foreach (currencies_list() as $r) {
        if (($r['code'] ?? '') === $code && !empty($r['enabled'])) return $code;
    }
    return setting('currency', 'USD');
}
function currency_rate($code) {
    $base = setting('currency', 'USD');
    if ($code === $base) return 1.0;
    foreach (currencies_list() as $r) {
        if (($r['code'] ?? '') === $code) {
            $rate = (float)($r['rate'] ?? 1);
            $markup = (float)setting('currency_markup_pct', 0);
            return $rate * (1 + $markup / 100);
        }
    }
    return 1.0;
}
function money_convert($amount, $code) {
    $v = (float)$amount * currency_rate($code);
    $rounding = setting('currency_rounding', 'none');
    if ($v <= 0) return 0.0;
    if ($rounding === 'whole') $v = round($v);
    elseif ($rounding === 'point99') $v = max(0.99, floor($v) + 0.99);
    elseif ($rounding === 'point95') $v = max(0.95, floor($v) + 0.95);
    return round($v, 2);
}
function currency_symbol($code) {
    $symbols = ['USD' => '$', 'EUR' => '€', 'GBP' => '£', 'CNY' => '¥', 'JPY' => '¥', 'AUD' => 'A$',
                'CAD' => 'C$', 'HKD' => 'HK$', 'SGD' => 'S$', 'CHF' => 'CHF ', 'KRW' => '₩', 'INR' => '₹'];
    return $symbols[$code] ?? ($code . ' ');
}
function money_display($amount) {
    $code = display_currency();
    return currency_symbol($code) . number_format(money_convert($amount, $code), 2);
}
function is_admin_route() {
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    return strpos($uri, '/admin') !== false || (($_GET['r'] ?? '') !== '' && strpos(trim($_GET['r'], '/'), 'admin') === 0);
}

// ---------- 全局配置 ----------
function global_config_defaults() {
    return [
        'logo_image' => '', 'favicon' => '', 'announcement_enabled' => 1, 'sticky_header' => 1,
        'show_search' => 1, 'show_account' => 1, 'show_cart' => 1,
        'show_currency_switcher' => 1, 'show_language_switcher' => 0,
        'color_primary' => '', 'color_bg' => '', 'color_text' => '', 'color_button' => '',
        'color_price' => '', 'color_link' => '', 'color_header_bg' => '', 'color_footer_bg' => '',
        'font_heading' => '', 'font_body' => '', 'font_size_base' => '', 'font_weight_heading' => '',
        'line_height' => '',
        'products_per_page' => '20', 'list_pagination_mode' => 'pages', 'card_style' => 'default', 'card_layout' => 'standard', 'grid_cols_desktop' => '4', 'grid_cols_mobile' => '2', 'show_compare_price' => 1, 'discount_badge' => 1,
        'show_rating' => 1, 'quick_add' => 1, 'show_tags' => 0, 'show_favorite' => 1, 'show_bestseller' => 1, 'image_ratio' => '4/3', 'detail_image_ratio' => '1/1', 'detail_gallery_size' => 'large', 'hover_effect' => 'zoom',
        'product_layout' => 'gallery-left', 'variant_style' => 'pill', 'stock_hint' => 1,
        'detail_title_size' => '24', 'card_title_size' => '15',
        'trust_badges' => 1,
        'review_star_style' => 'gold', 'review_section' => 1, 'review_images' => 1, 'review_sort' => 'newest',
        'social_facebook' => '', 'social_instagram' => '', 'social_tiktok' => '', 'social_youtube' => '',
        'social_twitter' => '', 'social_pinterest' => '', 'social_share' => 1,
        'detail_promo_bar' => 1, 'detail_promo_text' => 'Extra 10% off with code WELCOME10', 'detail_bestseller_bar' => 1,
        'detail_low_stock_threshold' => '5', 'detail_points_line' => 1, 'detail_shipping_info' => 1,
        'card_save_bar' => 0, 'card_trend_tag' => 0, 'card_bestseller_rank' => 0, 'card_sold_count' => 0,
        'card_almost_sold_out' => 0, 'card_fast_ship' => 0, 'also_viewed' => 1, 'you_may_like' => 1,
        'header_style' => 'classic', 'header_sticky_mode' => 'sticky', 'search_placeholder' => 'Search products…',
        'list_promo_image' => '', 'list_promo_link' => 'products', 'list_promo_position' => '6',
        'login_benefits' => 1, 'account_login_entry' => 1, 'account_order_lookup' => 1, 'account_points_entry' => 1,
        'account_address_book' => 1,
        'footer_shop_title' => 'Shop', 'footer_help_title' => 'Help', 'footer_account_title' => 'Account', 'footer_shop_limit' => '6',
    ];
}
function global_config() {
    $saved = json_decode(setting('global_config_json', '{}'), true) ?: [];
    return array_merge(global_config_defaults(), $saved);
}
function sl_css_color($v) {
    $v = trim((string)$v);
    return preg_match('/^(#[0-9a-fA-F]{3,8}|rgba?\([0-9., %]+\)|hsla?\([0-9., %]+\)|[a-zA-Z]{3,20})$/', $v) ? $v : '';
}
function sl_css_text($v) { return trim(str_replace([';', '{', '}', '<', '>', '\\'], '', (string)$v)); }
function global_config_css() {
    $g = global_config();
    foreach (['color_primary','color_bg','color_text','color_button','color_price','color_link','color_header_bg','color_footer_bg'] as $ck) $g[$ck] = sl_css_color($g[$ck] ?? '');
    foreach (['font_heading','font_body','font_size_base','font_weight_heading','line_height','image_ratio'] as $tk) $g[$tk] = sl_css_text($g[$tk] ?? '');
    $vars = [];
    if ($g['color_primary']) $vars[] = '--primary:' . $g['color_primary'];
    if ($g['color_bg']) $vars[] = '--bg:' . $g['color_bg'];
    if ($g['color_text']) $vars[] = '--text:' . $g['color_text'];
    if ($g['color_price']) $vars[] = '--price:' . $g['color_price'];
    if ($g['color_link']) $vars[] = '--link:' . $g['color_link'];
    $css = $vars ? ':root{' . implode(';', $vars) . '}' : '';
    if ($g['color_bg']) $css .= 'body{background:' . $g['color_bg'] . '}';
    if ($g['color_text']) $css .= 'body{color:' . $g['color_text'] . '}';
    if ($g['color_button']) $css .= '.btn.primary{background:' . $g['color_button'] . ';border-color:' . $g['color_button'] . '}';
    if ($g['color_price']) $css .= '.price,.card-price{color:' . $g['color_price'] . '}';
    if ($g['color_link']) $css .= 'a{color:' . $g['color_link'] . '}';
    if ($g['color_header_bg']) $css .= '.site-header{background:' . $g['color_header_bg'] . '}';
    if ($g['color_footer_bg']) $css .= '.site-footer,footer{background:' . $g['color_footer_bg'] . '}';
    if ($g['font_heading']) $css .= 'h1,h2,h3{font-family:' . $g['font_heading'] . '}';
    if ($g['font_body']) $css .= 'body{font-family:' . $g['font_body'] . '}';
    if ($g['font_size_base']) $css .= 'body{font-size:' . $g['font_size_base'] . '}';
    if ($g['font_weight_heading']) $css .= 'h1,h2,h3{font-weight:' . $g['font_weight_heading'] . '}';
    if ($g['line_height']) $css .= 'body{line-height:' . $g['line_height'] . '}';
    if (!empty($g['sticky_header'])) $css .= '.site-header{position:sticky;top:0;z-index:50}';
    if (($g['image_ratio'] ?? '') !== '') $css .= '.card img,.product-card img{aspect-ratio:' . $g['image_ratio'] . ';object-fit:cover}';
    if (($g['hover_effect'] ?? '') === 'none') $css .= '.card:hover img,.product-card:hover img{transform:none}';
    if (($g['card_style'] ?? '') === 'bordered') $css .= '.card,.product-card{border:1px solid #e5e5e5;border-radius:10px;padding:10px}';
    if (($g['card_style'] ?? '') === 'shadow') $css .= '.card,.product-card{box-shadow:0 6px 24px rgba(0,0,0,.10);border-radius:12px;padding:10px}';
    if (($g['review_star_style'] ?? '') === 'dark') $css .= '.stars{color:#1c1c1a}';
    $colsD = in_array((string)($g['grid_cols_desktop'] ?? '4'), ['4','5','6'], true) ? $g['grid_cols_desktop'] : '4';
    $colsM = in_array((string)($g['grid_cols_mobile'] ?? '2'), ['2','3'], true) ? $g['grid_cols_mobile'] : '2';
    $css .= '.product-grid{grid-template-columns:repeat(' . $colsD . ',1fr)}@media(max-width:760px){.product-grid{grid-template-columns:repeat(' . $colsM . ',1fr);gap:12px}}';
    // v1.4.1 详情主图放大：图区宽度三档（中/大/特大），桌面主图约 530/650/730px 方形
    $gsize = in_array($g['detail_gallery_size'] ?? 'large', ['medium','large','xlarge'], true) ? $g['detail_gallery_size'] : 'large';
    $gcol = ['medium' => '620px', 'large' => '740px', 'xlarge' => '820px'][$gsize];
    $gpage = ['medium' => '1320px', 'large' => '1460px', 'xlarge' => '1540px'][$gsize];
    $css .= '.product-page{max-width:' . $gpage . '}'
        . '@media(min-width:901px){.product-layout{grid-template-columns:minmax(0,' . $gcol . ') minmax(0,1fr);gap:44px}'
        . '.product-layout.layout-gallery-right{grid-template-columns:minmax(0,1fr) minmax(0,' . $gcol . ')}'
        . '.product-layout>.gallery .gallery-main{width:min(100%,calc(100vh - var(--sl-header-h,76px) - 32px));margin-inline:auto}}'
        . '@media(max-width:900px){.product-page{padding-left:16px;padding-right:16px}.product-layout{grid-template-columns:minmax(0,1fr)}'
        . '.gallery,.gallery-main{width:100%;max-width:100%}}';
    // v1.3.9 标题字号可调（详情桌面默认 24、移动自动收小；卡片默认 15）
    $dts = max(18, min(34, (int)($g['detail_title_size'] ?? 24) ?: 24));
    $cts = max(12, min(20, (int)($g['card_title_size'] ?? 15) ?: 15));
    $css .= '.product-info h1{font-size:' . $dts . 'px;line-height:1.25;overflow-wrap:break-word}'
        . '@media(max-width:760px){.product-info h1{font-size:' . max(17, $dts - 5) . 'px}}'
        . '.product-card h3{font-size:' . $cts . 'px;line-height:1.35}';
    return $css;
}

// ---------- 自定义脚本 ----------
function custom_scripts_html($position, $pageKey = 'all') {
    try {
        $rows = db_all("SELECT * FROM custom_scripts WHERE active = 1 AND position = ? ORDER BY id ASC", [$position]);
    } catch (Throwable $ex) { return ''; }
    $h = '';
    foreach ($rows as $r) {
        $pages = array_map('trim', explode(',', (string)$r['pages']));
        if (!in_array('all', $pages, true) && !in_array($pageKey, $pages, true)) continue;
        $h .= "\n<!-- script:" . e($r['name']) . " -->\n" . $r['code'] . "\n";
    }
    return $h;
}
function current_page_key() {
    $route = trim($_GET['r'] ?? '', '/');
    if ($route === '' && isset($_SERVER['REQUEST_URI'])) {
        $path = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
        $base = trim(base_path(), '/');
        if ($base !== '' && strpos($path, $base) === 0) $path = trim(substr($path, strlen($base)), '/');
        $route = $path === 'index.php' ? '' : $path;
    }
    if ($route === '') return 'home';
    $first = explode('/', $route)[0];
    return $first === '' ? 'home' : $first;
}

// ---------- 元字段 ----------
function metafield_defs_for($ownerType) {
    try { return db_all("SELECT * FROM metafield_defs WHERE owner_type = ? ORDER BY id ASC", [$ownerType]); }
    catch (Throwable $ex) { return []; }
}
function metafield_values_for($ownerType, $ownerId) {
    try {
        $rows = db_all("SELECT d.*, v.value FROM metafield_defs d
                        LEFT JOIN metafield_values v ON v.def_id = d.id AND v.owner_type = ? AND v.owner_id = ?
                        WHERE d.owner_type = ? ORDER BY d.id ASC", [$ownerType, $ownerId, $ownerType]);
        return $rows;
    } catch (Throwable $ex) { return []; }
}
function metafield_save($ownerType, $ownerId, $values) {
    $errors = [];
    foreach (metafield_defs_for($ownerType) as $def) {
        $val = trim((string)($values[$def['id']] ?? ''));
        if (!empty($def['required']) && $val === '') { $errors[] = $def['name'] . ' 为必填'; continue; }
        if ($val !== '' && !empty($def['validation']) && @preg_match('/' . str_replace('/', '\/', $def['validation']) . '/', $val) !== 1) {
            $errors[] = $def['name'] . ' 格式不正确'; continue;
        }
        if ($val !== '' && $def['field_type'] === 'number' && !is_numeric($val)) { $errors[] = $def['name'] . ' 需为数字'; continue; }
        if ($val !== '' && $def['field_type'] === 'url' && !preg_match('#^https?://#', $val)) { $errors[] = $def['name'] . ' 需为 http/https URL'; continue; }
        $exists = db_one("SELECT id FROM metafield_values WHERE def_id = ? AND owner_type = ? AND owner_id = ?",
            [$def['id'], $ownerType, $ownerId]);
        if ($exists) db_exec("UPDATE metafield_values SET value = ? WHERE id = ?", [$val, $exists['id']]);
        else db_exec("INSERT INTO metafield_values (def_id, owner_type, owner_id, value) VALUES (?, ?, ?, ?)",
            [$def['id'], $ownerType, $ownerId, $val]);
    }
    return $errors;
}
function metafields_front_html($ownerType, $ownerId) {
    $rows = array_filter(metafield_values_for($ownerType, $ownerId), function ($r) {
        return !empty($r['front_visible']) && trim((string)$r['value']) !== '';
    });
    if (!$rows) return '';
    $h = '<div class="metafields">';
    foreach ($rows as $r) {
        $val = $r['value'];
        if ($r['field_type'] === 'image') $valHtml = '<img src="' . e(img_src($val)) . '" alt="' . e($r['name']) . '" style="max-width:220px">';
        elseif ($r['field_type'] === 'boolean') $valHtml = ($val === '1' || strtolower($val) === 'yes') ? 'Yes' : 'No';
        else $valHtml = e($val);
        $h .= '<div class="metafield-row"><strong>' . e($r['name']) . '</strong><span>' . $valHtml . '</span></div>';
    }
    return $h . '</div>';
}
function metafields_admin_fields($ownerType, $ownerId) {
    $rows = metafield_values_for($ownerType, $ownerId);
    if (!$rows) return '<p class="muted">暂无元字段定义，可在「系统设置 → 元字段」添加。</p>';
    $h = '';
    foreach ($rows as $r) {
        $type = $r['field_type'] === 'number' ? 'number' : ($r['field_type'] === 'date' ? 'date' : 'text');
        if ($r['field_type'] === 'boolean') {
            $h .= '<label>' . e($r['name']) . '（' . e($r['namespace'] . '.' . $r['field_key']) . '）'
                . '<select name="metafield[' . $r['id'] . ']"><option value="0"' . ($r['value'] !== '1' ? ' selected' : '') . '>否</option>'
                . '<option value="1"' . ($r['value'] === '1' ? ' selected' : '') . '>是</option></select></label>';
        } else {
            $h .= '<label>' . e($r['name']) . '（' . e($r['namespace'] . '.' . $r['field_key']) . '）'
                . '<input type="' . $type . '" name="metafield[' . $r['id'] . ']" value="' . e($r['value'] ?? '') . '"></label>';
        }
    }
    return $h;
}

// ---------- Webhook ----------
function webhook_fire($event, $payload) {
    try {
        $hooks = db_all("SELECT * FROM webhooks WHERE active = 1");
    } catch (Throwable $ex) { return; }
    foreach ($hooks as $hook) {
        $events = array_map('trim', explode(',', (string)$hook['events']));
        if (!in_array($event, $events, true) && !in_array('*', $events, true)) continue;
        webhook_send($hook, $event, $payload);
    }
}
function webhook_send($hook, $event, $payload) {
    $body = json_encode(['event' => $event, 'data' => $payload, 'sent_at' => date('c')], JSON_UNESCAPED_UNICODE);
    $sig = hash_hmac('sha256', $body, (string)($hook['secret'] ?? ''));
    $status = 0; $response = ''; $success = 0;
    if (function_exists('curl_init')) {
        $ch = curl_init($hook['url']);
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-ShopLite-Event: ' . $event,
                                   'X-ShopLite-Signature: sha256=' . $sig],
        ]);
        $response = (string)curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if (curl_errno($ch)) $response = 'curl error: ' . curl_error($ch);
        curl_close($ch);
    } else {
        $ctx = stream_context_create(['http' => [
            'method' => 'POST', 'timeout' => 8, 'ignore_errors' => true,
            'header' => "Content-Type: application/json\r\nX-ShopLite-Event: $event\r\nX-ShopLite-Signature: sha256=$sig\r\n",
            'content' => $body,
        ]]);
        $response = (string)@file_get_contents($hook['url'], false, $ctx);
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) $status = (int)$m[1];
    }
    $success = ($status >= 200 && $status < 300) ? 1 : 0;
    try {
        db_exec("INSERT INTO webhook_logs (webhook_id, event, payload, status_code, response, success) VALUES (?, ?, ?, ?, ?, ?)",
            [$hook['id'], $event, $body, $status, substr($response, 0, 1000), $success]);
    } catch (Throwable $ex) {}
    return [$status, $success];
}

// ---------- 邮件日志 / SMTP 发送 ----------
function email_log_add($type, $recipient, $subject, $status = 'sent', $orderId = null, $amount = 0, $token = '') {
    try {
        db_exec("INSERT INTO email_log (type, recipient, subject, status, order_id, amount, token) VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$type, $recipient, $subject, $status, $orderId, (float)$amount, $token]);
        global $DB; return $DB->lastInsertId();
    } catch (Throwable $ex) { return 0; }
}
function email_template_render($text, $vars) {
    foreach ($vars as $k => $v) $text = str_replace('{{' . $k . '}}', (string)$v, (string)$text);
    return $text;
}
function sl_absolute_url($path) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . url($path);
}
// 真实 SMTP 发送：未配置主机/发件人直接返回 false 且不写 sent 日志；配置后成功/失败都写 email_log。
function send_store_email($type, $to, $subject, $body, $orderId = null, $amount = 0) {
    $host = trim(setting('smtp_host'));
    $from = trim(setting('smtp_from')) ?: trim(setting('contact_email'));
    if ($host === '' || !filter_var($from, FILTER_VALIDATE_EMAIL) || !filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
    $port = max(1, (int)setting('smtp_port', 465));
    $user = trim(setting('smtp_user'));
    $pass = (string)setting('smtp_pass');
    $token = bin2hex(random_bytes(16));
    $logId = email_log_add($type, $to, $subject, 'queued', $orderId, $amount, $token);
    $openUrl = sl_absolute_url('email/open?t=' . $token);
    $htmlBody = nl2br(e($body));
    $htmlBody = preg_replace_callback('#https?://[^\s<]+#', function ($m) use ($token) {
        $u = html_entity_decode($m[0], ENT_QUOTES, 'UTF-8');
        return '<a href="' . e(sl_absolute_url('email/click?t=' . $token . '&u=' . urlencode($u))) . '">' . e($u) . '</a>';
    }, $htmlBody);
    $htmlBody .= '<img src="' . e($openUrl) . '" width="1" height="1" alt="" style="display:none">';
    $boundary = 'sl_' . bin2hex(random_bytes(8));
    $headers = [
        'From: =?UTF-8?B?' . base64_encode(setting('store_name', 'ShopLite')) . '?= <' . $from . '>',
        'To: <' . $to . '>',
        'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        'X-ShopLite-Email-Token: ' . $token,
    ];
    $message = implode("\r\n", $headers) . "\r\n\r\n"
        . '--' . $boundary . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($body)) . "\r\n"
        . '--' . $boundary . "\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode('<div>' . $htmlBody . '</div>')) . "\r\n"
        . '--' . $boundary . "--\r\n";
    $ok = false; $fp = null;
    try {
        $remote = ($port === 465 ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $fp = @stream_socket_client($remote, $errno, $errstr, 10, STREAM_CLIENT_CONNECT);
        if (!$fp) throw new RuntimeException($errstr ?: 'connect failed');
        stream_set_timeout($fp, 10);
        $read = function () use ($fp) {
            $data = '';
            while (($line = fgets($fp, 515)) !== false) {
                $data .= $line;
                if (strlen($line) < 4 || $line[3] === ' ') break;
            }
            return $data;
        };
        $cmd = function ($line, $expect) use ($fp, $read) {
            fwrite($fp, $line . "\r\n");
            $resp = $read();
            if (strpos($resp, (string)$expect) !== 0) throw new RuntimeException(trim($resp));
            return $resp;
        };
        $greeting = $read();
        if (strpos($greeting, '220') !== 0) throw new RuntimeException(trim($greeting));
        $ehloHost = parse_url(sl_absolute_url(''), PHP_URL_HOST) ?: 'localhost';
        $cmd('EHLO ' . $ehloHost, '250');
        if ($port === 587) {
            $cmd('STARTTLS', '220');
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('STARTTLS failed');
            $cmd('EHLO ' . $ehloHost, '250');
        }
        if ($user !== '') {
            $cmd('AUTH LOGIN', '334');
            $cmd(base64_encode($user), '334');
            $cmd(base64_encode($pass), '235');
        }
        $cmd('MAIL FROM:<' . $from . '>', '250');
        $cmd('RCPT TO:<' . $to . '>', '250');
        $cmd('DATA', '354');
        fwrite($fp, preg_replace('/^\./m', '..', $message) . "\r\n.\r\n");
        $resp = $read();
        if (strpos($resp, '250') !== 0) throw new RuntimeException(trim($resp));
        $cmd('QUIT', '221');
        fclose($fp); $fp = null;
        $ok = true;
    } catch (Throwable $ex) {
        if ($fp && is_resource($fp)) fclose($fp);
    }
    if ($logId) {
        try { db_exec("UPDATE email_log SET status = ? WHERE id = ?", [$ok ? 'sent' : 'failed', $logId]); } catch (Throwable $ex) {}
    }
    return $ok;
}
function send_order_email($order, $kind = 'order') {
    if ($kind === 'ship') {
        if (setting('email_ship_enabled', '1') !== '1') return false;
        $subjectTpl = setting('email_ship_subject', 'Your order {{order_no}} has shipped');
        $bodyTpl = setting('email_ship_body', "Hi {{name}},\n\nYour order {{order_no}} has shipped. Tracking: {{tracking_no}}");
    } else {
        if (setting('email_order_enabled', '1') !== '1') return false;
        $subjectTpl = setting('email_order_subject', 'Your order {{order_no}} is confirmed');
        $bodyTpl = setting('email_order_body', "Hi {{name}},\n\nThanks for your order {{order_no}} (total {{total}}).");
    }
    $vars = [
        'name' => $order['name'] ?? '', 'order_no' => $order['order_no'] ?? '',
        'total' => money_base($order['total'] ?? 0), 'tracking_no' => $order['tracking_no'] ?? '',
        'carrier' => $order['carrier'] ?? '', 'store_name' => setting('store_name', 'ShopLite'),
        'email' => $order['email'] ?? '',
    ];
    return send_store_email('order', $order['email'] ?? '', email_template_render($subjectTpl, $vars),
        email_template_render($bodyTpl, $vars), $order['id'] ?? null, (float)($order['total'] ?? 0));
}
// ---------- 数据脱敏 ----------
function mask_email($email) {
    if (!adm_mask_enabled()) return $email;
    $parts = explode('@', (string)$email);
    if (count($parts) !== 2) return '***';
    $name = $parts[0];
    $keep = mb_substr($name, 0, 1);
    return $keep . '***@' . $parts[1];
}
function mask_phone($phone) {
    if (!adm_mask_enabled() || !$phone) return $phone;
    $p = (string)$phone;
    return strlen($p) > 4 ? substr($p, 0, 2) . '****' . substr($p, -2) : '****';
}
function adm_mask_enabled() {
    if (adm_is_super()) return false;
    return !empty($_SESSION['admin_mask']);
}
// 权限粒度：perms 存 key 或 key:view/edit/delete
function adm_can_action($key, $action = 'view') {
    if (adm_is_super()) return true;
    $perms = $_SESSION['admin_perms'] ?? [];
    if (in_array('*', $perms, true) || in_array($key, $perms, true)) return true;
    if (in_array($key . ':' . $action, $perms, true)) return true;
    if ($action === 'view' && (in_array($key . ':edit', $perms, true) || in_array($key . ':delete', $perms, true))) return true;
    return false;
}

// ---------- 归因 ----------
function attribution_touch() {
    $utm = [];
    foreach (['utm_source', 'utm_medium', 'utm_campaign'] as $k) {
        if (!empty($_GET[$k])) $utm[$k] = substr(trim($_GET[$k]), 0, 160);
    }
    $referer = substr($_SERVER['HTTP_REFERER'] ?? '', 0, 300);
    $refHost = $referer ? parse_url($referer, PHP_URL_HOST) : '';
    if ($refHost && isset($_SERVER['HTTP_HOST']) && strcasecmp($refHost, $_SERVER['HTTP_HOST']) === 0) $referer = '';
    if (!$utm && $referer === '') return;
    $touch = $utm + ['referer' => $referer, 'at' => time()];
    $window = max(1, (int)setting('attribution_window_days', 30)) * 86400;
    $first = $_SESSION['attr_first'] ?? null;
    if (!$first || (time() - (int)($first['at'] ?? 0)) > $window) $_SESSION['attr_first'] = $touch;
    $_SESSION['attr_last'] = $touch;
    // 兼容旧 utm session
    foreach ($utm as $k => $v) $_SESSION[$k] = $v;
}
function attribution_for_order() {
    $model = setting('attribution_model', 'last');
    $touch = $model === 'first' ? ($_SESSION['attr_first'] ?? $_SESSION['attr_last'] ?? [])
                                 : ($_SESSION['attr_last'] ?? $_SESSION['attr_first'] ?? []);
    $window = max(1, (int)setting('attribution_window_days', 30)) * 86400;
    if ($touch && (time() - (int)($touch['at'] ?? 0)) > $window) $touch = [];
    return ['model' => $model, 'touch' => $touch];
}

// ---------- QR 码（纯 PHP，Byte 模式 / ECC M / 版本 1-6） ----------
function qr_gf_tables() {
    static $t = null;
    if ($t) return $t;
    $exp = array_fill(0, 512, 0); $log = array_fill(0, 256, 0);
    $x = 1;
    for ($i = 0; $i < 255; $i++) { $exp[$i] = $x; $log[$x] = $i; $x <<= 1; if ($x & 0x100) $x ^= 0x11d; }
    for ($i = 255; $i < 512; $i++) $exp[$i] = $exp[$i - 255];
    return $t = [$exp, $log];
}
function qr_rs_divisor($degree) {
    list($exp, $log) = qr_gf_tables();
    $result = array_fill(0, $degree, 0);
    $result[$degree - 1] = 1;
    $root = 1;
    for ($i = 0; $i < $degree; $i++) {
        for ($j = 0; $j < count($result); $j++) {
            $result[$j] = $result[$j] === 0 ? 0 : $exp[$log[$result[$j]] + $log[$root]];
            if ($j + 1 < count($result)) $result[$j] ^= $result[$j + 1];
        }
        $root = $exp[$log[$root] + $log[2]];
    }
    return $result;
}
function qr_rs_remainder($data, $divisor) {
    list($exp, $log) = qr_gf_tables();
    $result = array_fill(0, count($divisor), 0);
    foreach ($data as $b) {
        $factor = $b ^ array_shift($result);
        $result[] = 0;
        foreach ($divisor as $i => $coef) {
            if ($coef !== 0 && $factor !== 0) $result[$i] ^= $exp[$log[$coef] + $log[$factor]];
        }
    }
    return $result;
}
function qr_matrix($text) {
    // [版本 => [数据码字数, 每块纠错码字, 块数, 对齐中心]]
    $specs = [
        1 => [16, 10, 1, []], 2 => [28, 16, 1, [6, 18]], 3 => [44, 26, 1, [6, 22]],
        4 => [64, 18, 2, [6, 26]], 5 => [86, 24, 2, [6, 30]], 6 => [108, 16, 4, [6, 34]],
    ];
    $len = strlen($text);
    $version = 6;
    foreach ($specs as $v => $s) { if ($len + 2 <= $s[0]) { $version = $v; break; } }
    list($dataCw, $ecPerBlock, $numBlocks, $align) = $specs[$version];
    if ($len + 2 > $dataCw) $text = substr($text, 0, $dataCw - 2);
    $len = strlen($text);
    // 位流：模式 0100 + 8 位长度 + 数据 + 终止 + 对齐 + 填充
    $bits = '';
    $append = function ($val, $n) use (&$bits) { $bits .= str_pad(decbin($val), $n, '0', STR_PAD_LEFT); };
    $append(0b0100, 4); $append($len, 8);
    for ($i = 0; $i < $len; $i++) $append(ord($text[$i]), 8);
    $capacity = $dataCw * 8;
    $bits .= str_repeat('0', min(4, $capacity - strlen($bits)));
    $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
    $pads = ['11101100', '00010001'];
    for ($i = 0; strlen($bits) < $capacity; $i++) $bits .= $pads[$i % 2];
    $data = [];
    for ($i = 0; $i < $capacity; $i += 8) $data[] = bindec(substr($bits, $i, 8));
    // 分块 + 纠错 + 交织
    $blockLen = intdiv($dataCw, $numBlocks);
    $blocks = []; $ecBlocks = [];
    $divisor = qr_rs_divisor($ecPerBlock);
    for ($b = 0; $b < $numBlocks; $b++) {
        $block = array_slice($data, $b * $blockLen, $blockLen);
        $blocks[] = $block;
        $ecBlocks[] = qr_rs_remainder($block, $divisor);
    }
    $codewords = [];
    for ($i = 0; $i < $blockLen; $i++) foreach ($blocks as $block) $codewords[] = $block[$i];
    for ($i = 0; $i < $ecPerBlock; $i++) foreach ($ecBlocks as $ec) $codewords[] = $ec[$i];
    $allBits = '';
    foreach ($codewords as $cw) $allBits .= str_pad(decbin($cw), 8, '0', STR_PAD_LEFT);
    $allBits .= str_repeat('0', $version === 1 ? 0 : 7); // remainder bits

    $size = $version * 4 + 17;
    $mod = array_fill(0, $size, array_fill(0, $size, null));
    $set = function ($x, $y, $v) use (&$mod, $size) {
        if ($x >= 0 && $x < $size && $y >= 0 && $y < $size) $mod[$y][$x] = $v;
    };
    // 定位图案
    $finder = function ($cx, $cy) use ($set) {
        for ($dy = -4; $dy <= 4; $dy++) for ($dx = -4; $dx <= 4; $dx++) {
            $d = max(abs($dx), abs($dy));
            $set($cx + $dx, $cy + $dy, ($d !== 2 && $d !== 4) ? 1 : 0);
        }
    };
    $finder(3, 3); $finder($size - 4, 3); $finder(3, $size - 4);
    // 对齐图案
    foreach ($align as $cy) foreach ($align as $cx) {
        if (($cx === 6 && $cy === 6) || ($cx === 6 && $cy === $size - 7) || ($cx === $size - 7 && $cy === 6)) continue;
        for ($dy = -2; $dy <= 2; $dy++) for ($dx = -2; $dx <= 2; $dx++) {
            $set($cx + $dx, $cy + $dy, max(abs($dx), abs($dy)) !== 1 ? 1 : 0);
        }
    }
    // 时序图案
    for ($i = 0; $i < $size; $i++) {
        if ($mod[6][$i] === null) $mod[6][$i] = $i % 2 === 0 ? 1 : 0;
        if ($mod[$i][6] === null) $mod[$i][6] = $i % 2 === 0 ? 1 : 0;
    }
    // 预留格式信息 + 暗模块
    for ($i = 0; $i < 9; $i++) {
        if ($mod[8][$i] === null) $mod[8][$i] = 0;
        if ($mod[$i][8] === null) $mod[$i][8] = 0;
    }
    for ($i = 0; $i < 8; $i++) {
        if ($mod[8][$size - 1 - $i] === null) $mod[8][$size - 1 - $i] = 0;
        if ($mod[$size - 1 - $i][8] === null) $mod[$size - 1 - $i][8] = 0;
    }
    $mod[$size - 8][8] = 1;
    // 填数据（之字形，掩码 2：列 % 3 == 0 翻转）
    $mask = 2;
    $bitIdx = 0; $totalBits = strlen($allBits);
    for ($right = $size - 1; $right >= 1; $right -= 2) {
        if ($right === 6) $right = 5;
        for ($vert = 0; $vert < $size; $vert++) {
            for ($j = 0; $j < 2; $j++) {
                $x = $right - $j;
                $upward = (($right + 1) & 2) === 0;
                $y = $upward ? $size - 1 - $vert : $vert;
                if ($mod[$y][$x] !== null) continue;
                $bit = $bitIdx < $totalBits ? (int)$allBits[$bitIdx] : 0;
                $bitIdx++;
                if ($x % 3 === 0) $bit ^= 1;
                $mod[$y][$x] = $bit;
            }
        }
    }
    // 格式信息：ECC M = 00，掩码 2
    $data5 = (0b00 << 3) | $mask;
    $rem = $data5;
    for ($i = 0; $i < 10; $i++) $rem = ($rem << 1) ^ ((($rem >> 9) & 1) * 0x537);
    $format = (($data5 << 10) | $rem) ^ 0x5412;
    $getBit = function ($i) use ($format) { return ($format >> $i) & 1; };
    // 格式信息位（注意 $mod[行][列]，勿写反行列，否则扫不出）
    for ($i = 0; $i <= 5; $i++) $mod[$i][8] = $getBit($i);
    $mod[7][8] = $getBit(6); $mod[8][8] = $getBit(7); $mod[8][7] = $getBit(8);
    for ($i = 9; $i < 15; $i++) $mod[8][14 - $i] = $getBit($i);
    for ($i = 0; $i < 8; $i++) $mod[8][$size - 1 - $i] = $getBit($i);
    for ($i = 8; $i < 15; $i++) $mod[$size - 15 + $i][8] = $getBit($i);
    $mod[$size - 8][8] = 1;
    return $mod;
}
function qr_svg($text, $px = 180) {
    $mod = qr_matrix($text);
    $size = count($mod);
    $quiet = 4; // 标准静区 4 模块
    $dim = $size + $quiet * 2;
    $rects = '';
    foreach ($mod as $y => $row) {
        foreach ($row as $x => $v) {
            if ($v) $rects .= '<rect x="' . ($x + $quiet) . '" y="' . ($y + $quiet) . '" width="1" height="1"/>';
        }
    }
    return '<svg class="sl-qr-svg" xmlns="http://www.w3.org/2000/svg" width="' . $px . '" height="' . $px . '" viewBox="0 0 ' . $dim . ' ' . $dim . '" role="img" aria-label="QR code">'
        . '<rect width="' . $dim . '" height="' . $dim . '" fill="#fff"/><g fill="#000">' . $rects . '</g></svg>';
}

// ---------- 首页积木 ----------
function block_types() {
    return [
        'announcement' => '公告栏', 'hero' => '横幅 Hero', 'carousel' => '轮播横幅',
        'featured_products' => '精选商品', 'product_grid' => '商品网格', 'collection_grid' => '专辑网格',
        'image_text' => '图文', 'video' => '视频', 'countdown' => '倒计时', 'reviews' => '评论',
        'brand_wall' => '品牌墙', 'faq' => 'FAQ', 'blog_list' => '博客列表', 'trust_badges' => '信任徽章',
        'coupon' => '优惠券', 'popup' => '弹窗', 'float_button' => '悬浮按钮', 'support' => '客服',
        'size_chart' => '尺码表', 'custom_html' => '自定义 HTML', 'header_note' => '页头说明', 'footer_note' => '页脚说明',
        'newsletter' => '订阅区', 'perks' => '卖点条',
    ];
}
function default_home_blocks() {
    return [
        ['id' => 'b1', 'type' => 'carousel', 'hidden' => 0, 'props' => ['effect' => 'slide', 'autoplay' => '1', 'interval' => '5', 'speed' => '600', 'arrows' => '1', 'dots' => '1', 'loop' => '1', 'pause_hover' => '1',
            'slides' => "assets/demo/banner1.svg|Thoughtful goods for everyday living|Small-batch essentials, shipped worldwide with care.|Shop bestsellers|products|center|25\nassets/demo/banner2.svg|New season essentials|Natural fibres, honest prices.|Shop new in|products|center|25"]],
        ['id' => 'b2', 'type' => 'perks', 'hidden' => 0, 'props' => []],
        ['id' => 'b3', 'type' => 'collection_grid', 'hidden' => 0, 'props' => ['title' => 'Shop by category', 'source' => 'categories']],
        ['id' => 'b4', 'type' => 'featured_products', 'hidden' => 0, 'props' => ['title' => 'Featured products', 'limit' => 8]],
        ['id' => 'b5', 'type' => 'collection_grid', 'hidden' => 0, 'props' => ['title' => 'Shop by collection', 'source' => 'collections']],
        ['id' => 'b6', 'type' => 'blog_list', 'hidden' => 0, 'props' => ['title' => 'From the blog', 'limit' => 3]],
        ['id' => 'b7', 'type' => 'newsletter', 'hidden' => 0, 'props' => ['title' => 'Get 10% off your first order', 'body' => 'Use code WELCOME10 at checkout. No spam, ever.']],
    ];
}
function home_blocks($which = 'published') {
    $json = setting($which === 'draft' ? 'home_blocks_draft' : 'home_blocks_published', '');
    if (trim((string)$json) === '') return default_home_blocks();
    $blocks = json_decode($json, true);
    return is_array($blocks) ? $blocks : default_home_blocks();
}
function render_home_blocks($data) {
    global $ACTIVE_THEME;
    $useDraft = !empty($data['previewDraft']) && !empty($_SESSION['admin_id']);
    $blocks = home_blocks($useDraft ? 'draft' : 'published');
    $html = '';
    foreach ($blocks as $block) {
        if (!empty($block['hidden'])) continue;
        $html .= $useDraft
            ? '<div data-sl-block="' . e($block['id'] ?? '') . '" style="display:contents">' . render_block($block, $data) . '</div>'
            : render_block($block, $data);
    }
    return $html;
}
function block_products($props, $limit) {
    $source = $props['source'] ?? 'featured';
    if ($source === 'manual') {
        $ids = array_values(array_filter(array_map('intval', explode(',', (string)($props['product_ids'] ?? '')))));
        $rows = [];
        if ($ids) {
            $found = db_all("SELECT * FROM products WHERE status = 'active' AND id IN (" . implode(',', $ids) . ")");
            $byId = [];
            foreach ($found as $r) $byId[(int)$r['id']] = $r;
            foreach ($ids as $id) if (isset($byId[$id])) $rows[] = $byId[$id];
            $rows = array_slice($rows, 0, (int)$limit);
        }
    } elseif ($source === 'newest') {
        $rows = db_all("SELECT * FROM products WHERE status = 'active' ORDER BY id DESC LIMIT ?", [(int)$limit]);
    } elseif (strpos($source, 'collection:') === 0) {
        $col = db_one("SELECT * FROM collections WHERE slug = ? AND status = 'active'", [substr($source, 11)]);
        $rows = $col ? array_slice(collection_products($col), 0, (int)$limit) : [];
    } elseif (strpos($source, 'category:') === 0) {
        $cat = db_one("SELECT * FROM categories WHERE slug = ?", [substr($source, 9)]);
        if (!$cat) $rows = [];
        else {
            $ids = function_exists('category_descendant_ids') ? category_descendant_ids((int)$cat['id']) : [(int)$cat['id']];
            $rows = db_all("SELECT * FROM products WHERE status = 'active' AND category_id IN (" . implode(',', array_map('intval', $ids)) . ")
                            ORDER BY sort_order ASC, id ASC LIMIT ?", [(int)$limit]);
        }
    } else {
        $rows = db_all("SELECT * FROM products WHERE status = 'active' AND featured = 1 ORDER BY sort_order ASC, id ASC LIMIT ?", [(int)$limit]);
        if (!$rows) $rows = db_all("SELECT * FROM products WHERE status = 'active' ORDER BY id ASC LIMIT ?", [(int)$limit]);
    }
    foreach ($rows as &$p) $p['image'] = product_image($p);
    unset($p);
    return $rows;
}
function render_block($block, $data) {
    global $ACTIVE_THEME;
    $type = $block['type'] ?? '';
    $props = $block['props'] ?? [];
    $title = trim($props['title'] ?? '');
    $bg = trim($props['bg'] ?? '');
    $style = $bg ? ' style="background:' . e($bg) . '"' : '';
    $cardFile = theme_dir($ACTIVE_THEME) . '/templates/card.php';
    switch ($type) {
        case 'hero':
            $hTitle = $title ?: theme_setting('hero_title');
            $hSub = trim($props['subtitle'] ?? '') ?: theme_setting('hero_subtitle');
            $hBtn = trim($props['button_text'] ?? '') ?: theme_setting('hero_button');
            $hUrl = trim($props['button_url'] ?? 'products');
            $img = trim($props['image'] ?? '');
            $h = '<section class="hero"' . $style . '><div class="hero-inner">';
            if ($img) $h .= '<img class="hero-img" src="' . e(img_src($img)) . '" alt="">';
            $h .= '<h1>' . e($hTitle) . '</h1><p>' . e($hSub) . '</p>'
                . '<a class="btn primary large" href="' . e(preg_match('#^https?://#', $hUrl) ? $hUrl : url($hUrl)) . '">' . e($hBtn) . '</a></div></section>';
            return $h;
        case 'announcement':
            return '<div class="announce block-announce"' . $style . '>' . e($title ?: setting('announcement')) . '</div>';
        case 'header_note':
            return '<div class="block-note"' . $style . '>' . e($title) . '</div>';
        case 'footer_note':
            return '<section class="section block-note"' . $style . '><p>' . e($title) . '</p></section>';
        case 'perks':
            return '<section class="perks"><div>🚚<strong>Free shipping</strong><span>On orders over ' . money(setting('free_shipping_threshold', 75)) . '</span></div>'
                . '<div>↩️<strong>30-day returns</strong><span>No-questions-asked refunds</span></div>'
                . '<div>🔒<strong>Secure checkout</strong><span>Your data stays private</span></div>'
                . '<div>💬<strong>Real support</strong><span>Replies within 1 business day</span></div></section>';
        case 'carousel':
            $slides = array_filter(array_map('trim', explode("\n", $props['slides'] ?? '')));
            if (!$slides && !empty($props['image'])) $slides = [$props['image']];
            if (!$slides) $slides = ['assets/demo/banner1.svg|Thoughtful goods|Shop bestsellers', 'assets/demo/banner2.svg|New season|Shop now'];
            $effect = in_array($props['effect'] ?? 'slide', ['slide','fade','zoom','parallax','kenburns'], true) ? $props['effect'] : 'slide';
            $autoplay = !isset($props['autoplay']) || $props['autoplay'] === '1' || $props['autoplay'] === 1;
            $interval = max(2, min(30, (int)($props['interval'] ?? 5))) * 1000;
            $speed = max(200, min(2000, (int)($props['speed'] ?? 600)));
            $arrows = !isset($props['arrows']) || $props['arrows'] === '1';
            $dots = !isset($props['dots']) || $props['dots'] === '1';
            $loop = !isset($props['loop']) || $props['loop'] === '1';
            $pause = !isset($props['pause_hover']) || $props['pause_hover'] === '1';
            $h = '<section class="block-carousel fx-' . $effect . '" data-carousel data-effect="' . $effect . '" data-autoplay="' . ($autoplay ? 1 : 0)
                . '" data-interval="' . $interval . '" data-speed="' . $speed . '" data-loop="' . ($loop ? 1 : 0) . '" data-pause="' . ($pause ? 1 : 0) . '" style="--car-speed:' . $speed . 'ms">';
            foreach ($slides as $i => $s2) {
                $parts = array_map('trim', explode('|', $s2));
                $align = in_array($parts[5] ?? 'center', ['left','center','right'], true) ? $parts[5] : 'center';
                $overlay = max(0, min(80, (int)($parts[6] ?? 25))) / 100;
                $h .= '<div class="carousel-slide' . ($i === 0 ? ' on' : '') . '"><img src="' . e(img_src($parts[0])) . '" alt="">'
                    . '<div class="carousel-shade" style="background:rgba(0,0,0,' . $overlay . ')"></div>'
                    . '<div class="carousel-cap align-' . $align . '">'
                    . (!empty($parts[1]) ? '<h2>' . e($parts[1]) . '</h2>' : '')
                    . (!empty($parts[2]) ? '<p>' . e($parts[2]) . '</p>' : '')
                    . (!empty($parts[3]) ? '<a class="btn primary large" href="' . e(preg_match('#^https?://#', $parts[4] ?? 'products') ? $parts[4] : url($parts[4] ?? 'products')) . '">' . e($parts[3]) . '</a>' : '')
                    . '</div></div>';
            }
            if ($arrows) $h .= '<button class="carousel-prev" aria-label="Previous">‹</button><button class="carousel-next" aria-label="Next">›</button>';
            if ($dots) { $h .= '<div class="carousel-dots">'; foreach ($slides as $i => $s2) $h .= '<button class="carousel-dot' . ($i === 0 ? ' on' : '') . '" data-i="' . $i . '" aria-label="Slide ' . ($i + 1) . '"></button>'; $h .= '</div>'; }
            $h .= '</section><script>(function(){document.querySelectorAll("[data-carousel]").forEach(function(c){'
                . 'if(c.dataset.init)return;c.dataset.init=1;var s=c.querySelectorAll(".carousel-slide"),dots=c.querySelectorAll(".carousel-dot"),i=0,timer=null;'
                . 'function go(n){if(c.dataset.loop!=="1"){n=Math.max(0,Math.min(s.length-1,n));}s[i].classList.remove("on");if(dots[i])dots[i].classList.remove("on");'
                . 'i=((n%s.length)+s.length)%s.length;s[i].classList.add("on");if(dots[i])dots[i].classList.add("on");c.dataset.index=i;}'
                . 'function play(){if(c.dataset.autoplay==="1"&&s.length>1){clearInterval(timer);timer=setInterval(function(){go(i+1);},parseInt(c.dataset.interval)||5000);}}'
                . 'var pv=c.querySelector(".carousel-prev"),nx=c.querySelector(".carousel-next");'
                . 'if(pv)pv.onclick=function(){go(i-1);play();};if(nx)nx.onclick=function(){go(i+1);play();};'
                . 'dots.forEach(function(d){d.onclick=function(){go(parseInt(d.dataset.i));play();};});'
                . 'if(c.dataset.pause==="1"){c.addEventListener("mouseenter",function(){clearInterval(timer);});c.addEventListener("mouseleave",play);}'
                . 'var tx=null;c.addEventListener("touchstart",function(e){tx=e.touches[0].clientX;},{passive:true});'
                . 'c.addEventListener("touchend",function(e){if(tx===null)return;var dx=e.changedTouches[0].clientX-tx;if(Math.abs(dx)>40)go(i+(dx<0?1:-1));tx=null;play();},{passive:true});'
                . 'if(c.dataset.effect==="parallax"){var tick=function(){var r=c.getBoundingClientRect();var off=(r.top+r.height/2-innerHeight/2)*-0.12;'
                . 'c.querySelectorAll(".carousel-slide img").forEach(function(im){im.style.transform="translateY("+off+"px) scale(1.15)";});};'
                . 'addEventListener("scroll",function(){requestAnimationFrame(tick);},{passive:true});tick();}'
                . 'play();});})();</script>';
            return $h;
        case 'featured_products':
        case 'product_grid':
            $limit = max(1, min(24, (int)($props['limit'] ?? 8)));
            $products = block_products($props, $limit);
            ob_start();
            $cols = max(2, min(6, (int)($props['columns'] ?? 4)));
            $viewAll = !isset($props['view_all']) || $props['view_all'] === '1' || $props['view_all'] === 1;
            $viewUrl = trim($props['view_all_url'] ?? 'products') ?: 'products';
            echo '<section class="section"' . $style . '><div class="section-head"><h2>' . e($title ?: 'Featured products') . '</h2>'
               . ($viewAll ? '<a href="' . e(preg_match('#^https?://#', $viewUrl) ? $viewUrl : url($viewUrl)) . '">View all →</a>' : '')
               . '</div><div class="product-grid" style="grid-template-columns:repeat(' . $cols . ',minmax(0,1fr))">';
            foreach ($products as $p) include $cardFile;
            echo '</div></section>';
            return ob_get_clean();
        case 'collection_grid':
            $source = $props['source'] ?? 'collections';
            $fullW = ($props['full_width'] ?? '0') === '1';
            $h = '<section class="section' . ($fullW ? ' section-full' : '') . '"' . $style . '>'
                . (($props['show_title'] ?? '1') === '0' ? '' : '<h2>' . e($title ?: 'Shop by collection') . '</h2>')
                . (!empty($props['body']) ? '<div class="block-desc">' . strip_tags($props['body'], '<b><strong><i><em><a><code><span><br><img>') . '</div>' : '')
                . '<div class="cat-grid" style="grid-template-columns:repeat(' . max(2, min(8, (int)($props['columns'] ?? 4))) . ',minmax(0,1fr))">';
            if ($source === 'categories') {
                $slTopCats = array_slice(array_values(array_filter(($data['categories'] ?? []), function ($c) { return empty($c['parent_id']); })), 0, max(1, min(80, (int)($props['limit'] ?? 12))));
                if (!$slTopCats) $slTopCats = ($data['categories'] ?? []);
                foreach ($slTopCats as $c) {
                    $h .= '<a class="cat-card" href="' . url('products?category=' . urlencode($c['slug'])) . '">'
                        . (!empty($c['icon']) ? '<img src="' . e(img_src($c['icon'])) . '" alt="" loading="lazy">' : '')
                        . '<span>' . e($c['name']) . '</span><em>Shop now →</em></a>';
                }
            } elseif ($source === 'specified') {
                $slugs = array_filter(array_map('trim', explode(',', (string)($props['collection_slugs'] ?? ''))));
                $bySlug = [];
                foreach (($data['collections'] ?? []) as $col) $bySlug[$col['slug']] = $col;
                foreach ($slugs as $slug) {
                    if (!isset($bySlug[$slug])) continue;
                    $col = $bySlug[$slug];
                    $h .= '<a class="cat-card collection-card" href="' . url('collections/' . $col['slug']) . '">'
                        . '<img src="' . e(img_src($col['image'])) . '" alt="' . e($col['title']) . '" loading="lazy">'
                        . '<span>' . e($col['title']) . '</span><em>' . (int)$col['count'] . ' products →</em></a>';
                }
            } else {
                foreach (($data['collections'] ?? []) as $col) {
                    $h .= '<a class="cat-card collection-card" href="' . url('collections/' . $col['slug']) . '">'
                        . '<img src="' . e(img_src($col['image'])) . '" alt="' . e($col['title']) . '" loading="lazy">'
                        . '<span>' . e($col['title']) . '</span><em>' . (int)$col['count'] . ' products →</em></a>';
                }
            }
            return $h . '</div></section>';
        case 'image_text':
            $img = trim($props['image'] ?? 'assets/demo/p3.svg');
            return '<section class="section block-image-text"' . $style . '><img src="' . e(img_src($img)) . '" alt="" loading="lazy">'
                . '<div><h2>' . e($title) . '</h2><p>' . e($props['body'] ?? '') . '</p>'
                . (!empty($props['button_text']) ? '<a class="btn primary" href="' . e(url($props['button_url'] ?? 'products')) . '">' . e($props['button_text']) . '</a>' : '')
                . '</div></section>';
        case 'video':
            $src = trim($props['video_url'] ?? '');
            if (!$src) return '';
            if (preg_match('#youtube\.com/watch\?v=([\w\-]+)|youtu\.be/([\w\-]+)#', $src, $m)) {
                $id = $m[1] ?: $m[2];
                return '<section class="section"><h2>' . e($title) . '</h2><div class="block-video"><iframe src="https://www.youtube.com/embed/' . e($id) . '" allowfullscreen loading="lazy"></iframe></div></section>';
            }
            return '<section class="section"><h2>' . e($title) . '</h2><video class="block-video-el" src="' . e($src) . '" controls preload="metadata"></video></section>';
        case 'countdown':
            $hours = max(1, (int)($props['hours'] ?? 24));
            return '<section class="section block-countdown"' . $style . '><h2>' . e($title ?: 'Sale ends soon') . '</h2>'
                . '<strong class="block-countdown-time" data-hours="' . $hours . '">--:--:--</strong></section>'
                . '<script>(function(){document.querySelectorAll(".block-countdown-time").forEach(function(el){var end=Date.now()+parseInt(el.dataset.hours)*3600000;'
                . 'function t(){var s=Math.max(0,Math.floor((end-Date.now())/1000));el.textContent=String(Math.floor(s/3600)).padStart(2,"0")+":"+String(Math.floor(s%3600/60)).padStart(2,"0")+":"+String(s%60).padStart(2,"0");}t();setInterval(t,1000);});})();</script>';
        case 'reviews':
            $rows = db_all("SELECT r.*, p.title AS ptitle, p.slug AS pslug FROM reviews r JOIN products p ON p.id = r.product_id
                            WHERE r.status = 'approved' ORDER BY r.id DESC LIMIT ?", [max(1, min(12, (int)($props['limit'] ?? 6)))]);
            $h = '<section class="section"><h2>' . e($title ?: 'What customers say') . '</h2>';
            if (!$rows) $h .= '<p class="muted">No reviews yet.</p>';
            else {
                $h .= '<div class="review-grid">';
                foreach ($rows as $r) {
                    $h .= '<article class="review-card"><div class="stars">' . stars_html($r['rating']) . '</div><p>' . e($r['content']) . '</p>'
                        . '<footer>' . e($r['name']) . ' · <a href="' . url('product/' . $r['pslug']) . '">' . e($r['ptitle']) . '</a></footer></article>';
                }
                $h .= '</div>';
            }
            return $h . '</section>';
        case 'brand_wall':
            $brands = array_filter(array_map('trim', explode(',', $props['brands'] ?? 'Brand A,Brand B,Brand C,Brand D')));
            $h = '<section class="section"><h2>' . e($title ?: 'As featured in') . '</h2><div class="brand-wall">';
            foreach ($brands as $b) $h .= '<span>' . e($b) . '</span>';
            return $h . '</div></section>';
        case 'faq':
            $items = array_filter(array_map('trim', explode("\n", $props['items'] ?? "How long is shipping?|5–10 business days standard.\nCan I return?|Yes, within 30 days.")));
            $h = '<section class="section block-faq"><h2>' . e($title ?: 'FAQ') . '</h2>';
            foreach ($items as $it) {
                $parts = explode('|', $it, 2);
                $h .= '<details><summary>' . e(trim($parts[0])) . '</summary><p>' . e(trim($parts[1] ?? '')) . '</p></details>';
            }
            return $h . '</section>';
        case 'blog_list':
            $posts = array_slice($data['posts'] ?? [], 0, max(1, (int)($props['limit'] ?? 3)));
            if (!$posts) return '';
            $h = '<section class="section"><div class="section-head"><h2>' . e($title ?: 'From the blog') . '</h2><a href="' . url('blog') . '">All articles →</a></div><div class="blog-grid">';
            foreach ($posts as $post) {
                $h .= '<article class="blog-card">'
                    . ($post['cover'] ? '<a href="' . url('blog/' . $post['slug']) . '"><img src="' . e(img_src($post['cover'])) . '" alt="" loading="lazy"></a>' : '')
                    . '<div class="blog-card-body"><h3><a href="' . url('blog/' . $post['slug']) . '">' . e($post['title']) . '</a></h3><p>' . e($post['excerpt']) . '</p></div></article>';
            }
            return $h . '</div></section>';
        case 'trust_badges':
            return '<section class="section trust-badges"><span>🔒 Secure checkout</span><span>↩️ 30-day returns</span><span>🚚 Tracked shipping</span><span>💬 Real support</span></section>';
        case 'coupon':
            $code = trim($props['code'] ?? 'WELCOME10');
            return '<section class="section block-coupon"' . $style . '><h2>' . e($title ?: 'Special offer') . '</h2>'
                . '<p>' . e($props['body'] ?? 'Use this code at checkout:') . '</p>'
                . '<button class="coupon-code" onclick="navigator.clipboard&&navigator.clipboard.writeText(' . e(json_encode($code)) . ');this.textContent=\'Copied!\';">' . e($code) . '</button></section>';
        case 'popup':
            return '<div class="block-popup" id="blockPopup" hidden><div class="block-popup-card"><button class="block-popup-close" aria-label="Close">×</button>'
                . '<h2>' . e($title ?: 'Welcome!') . '</h2><p>' . e($props['body'] ?? '') . '</p></div></div>'
                . '<script>(function(){try{if(sessionStorage.getItem("sl_block_popup"))return;}catch(e){}var p=document.getElementById("blockPopup");'
                . 'setTimeout(function(){p.hidden=false;},1500);p.querySelector(".block-popup-close").onclick=function(){p.hidden=true;try{sessionStorage.setItem("sl_block_popup","1");}catch(e){}};})();</script>';
        case 'float_button':
        case 'support':
            $link = trim($props['button_url'] ?? '');
            $label = trim($props['button_text'] ?? 'Chat with us');
            if (!$link) $link = 'mailto:' . setting('contact_email');
            return '<a class="block-float-btn" href="' . e($link) . '" target="_blank" rel="noopener">' . e($label) . '</a>';
        case 'size_chart':
            $rows = array_filter(array_map('trim', explode("\n", $props['items'] ?? "S|86 cm|68 cm\nM|92 cm|72 cm\nL|98 cm|76 cm")));
            $h = '<section class="section"><h2>' . e($title ?: 'Size chart') . '</h2><table class="size-chart"><tr><th>Size</th><th>Chest</th><th>Waist</th></tr>';
            foreach ($rows as $r) {
                $c = array_map('trim', explode('|', $r));
                $h .= '<tr><td>' . e($c[0] ?? '') . '</td><td>' . e($c[1] ?? '') . '</td><td>' . e($c[2] ?? '') . '</td></tr>';
            }
            return $h . '</table></section>';
        case 'custom_html':
            return '<section class="section block-custom"' . $style . '>' . ($props['html'] ?? '') . '</section>';
        case 'newsletter':
            return '<section class="section newsletter"' . $style . '><h2>' . e($title ?: 'Get 10% off your first order') . '</h2>'
                . '<p>' . e($props['body'] ?? 'Use code WELCOME10 at checkout. No spam, ever.') . '</p>'
                . '<a class="btn primary" href="' . url('products') . '">Start shopping</a></section>';
    }
    return '';
}

// ---------- 插件前台扩展（v1.2 新增插件） ----------
function plugin_track_js($key) {
    return 'fetch(' . json_encode(url('api/track')) . ',{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},'
        . 'body:"_csrf="+encodeURIComponent((window.SL&&window.SL.csrf)||"")+"&event=plugin_view&plugin_key=' . $key . '"}).catch(function(){});';
}
function plugin_top_html_v12() { return ''; }
function plugin_bottom_html_v12() {
    $h = '';
    $popup = function ($key, $title, $body, $extra = '') {
        return '<div class="plugin-popup" id="pluginPopup_' . $key . '" hidden><div class="plugin-popup-card">'
            . '<button class="plugin-popup-close" aria-label="Close">×</button><h2>' . e($title) . '</h2><p>' . e($body) . '</p>' . $extra . '</div></div>';
    };
    if (plugin_on('coupon_popup')) {
        $cfg = plugin_config('coupon_popup');
        $code = trim($cfg['code'] ?? 'WELCOME10');
        $delay = max(0, (int)($cfg['delay'] ?? 3)) * 1000;
        $h .= $popup('coupon_popup', $cfg['title'] ?? 'Special offer', 'Use this code at checkout:',
                '<button class="coupon-code" onclick="navigator.clipboard&&navigator.clipboard.writeText(' . e(json_encode($code)) . ');this.textContent=\'Copied!\';">' . e($code) . '</button>')
            . '<script>(function(){try{if(sessionStorage.getItem("sl_coupon_popup"))return;}catch(e){}'
            . 'setTimeout(function(){var p=document.getElementById("pluginPopup_coupon_popup");p.hidden=false;' . plugin_track_js('coupon_popup')
            . 'p.querySelector(".plugin-popup-close").onclick=function(){p.hidden=true;try{sessionStorage.setItem("sl_coupon_popup","1");}catch(e){}};},' . $delay . ');})();</script>';
    }
    if (plugin_on('exit_intent')) {
        $cfg = plugin_config('exit_intent');
        $code = trim($cfg['code'] ?? '');
        $h .= $popup('exit_intent', $cfg['title'] ?? 'Before you go', $cfg['body'] ?? '',
                $code ? '<button class="coupon-code" onclick="navigator.clipboard&&navigator.clipboard.writeText(' . e(json_encode($code)) . ');this.textContent=\'Copied!\';">' . e($code) . '</button>' : '')
            . '<script>(function(){var shown=false;document.addEventListener("mouseleave",function(e){'
            . 'if(e.clientY>8||shown)return;shown=true;var p=document.getElementById("pluginPopup_exit_intent");p.hidden=false;' . plugin_track_js('exit_intent')
            . 'p.querySelector(".plugin-popup-close").onclick=function(){p.hidden=true;};});})();</script>';
    }
    return $h;
}
// 详情页模块：批量加购 / 漂浮加购 / 氛围标签
function plugin_product_html($product, $variants) {
    $h = '';
    if (plugin_on('sticky_atc')) {
        $cfg = plugin_config('sticky_atc');
        $h .= '<div class="sticky-atc" id="stickyAtc" hidden><span>' . e($product['title']) . ' · ' . money($product['price']) . '</span>'
            . '<button class="btn primary" type="button" onclick="var b=document.querySelector(\'.add-cart-btn\');if(b)b.click();">' . e($cfg['text'] ?? 'Add to cart') . '</button></div>'
            . '<script>(function(){var bar=document.getElementById("stickyAtc");window.addEventListener("scroll",function(){'
            . 'bar.hidden=window.scrollY<600;});' . plugin_track_js('sticky_atc') . '})();</script>';
    }
    if (plugin_on('bundle')) {
        $cfg = plugin_config('bundle');
        $a = (int)($cfg['product_a'] ?? 0); $b = (int)($cfg['product_b'] ?? 0);
        if ($a && $b && ($product['id'] == $a || $product['id'] == $b)) {
            $other = db_one("SELECT * FROM products WHERE id = ? AND status = 'active'", [$product['id'] == $a ? $b : $a]);
            if ($other) {
                $h .= '<div class="bundle-box"><strong>Bundle &amp; save ' . money($cfg['discount'] ?? 0) . '</strong>'
                    . '<p>Add <a href="' . url('product/' . $other['slug']) . '">' . e($other['title']) . '</a> together and save '
                    . money($cfg['discount'] ?? 0) . ' automatically at checkout.</p></div>'
                    . '<script>' . plugin_track_js('bundle') . '</script>';
            }
        }
    }
    return $h;
}
function badge_label_html($product) {
    // v1.3：折扣徽章只由商品卡左上 .badge-sale 一处渲染；这里只出 BESTSELLER 标签（标题下方标签行）
    $g = function_exists('global_config') ? global_config() : [];
    if (isset($g['show_bestseller']) && empty($g['show_bestseller'])) return '';
    $tags = [];
    if (!empty($product['tags'])) $tags = array_map(function ($t) { return strtolower(trim($t)); }, explode(',', (string)$product['tags']));
    if (!empty($product['tags_list']) && is_array($product['tags_list'])) {
        foreach ($product['tags_list'] as $t) $tags[] = strtolower((string)($t['slug'] ?? $t['name'] ?? ''));
    }
    if (in_array('bestseller', $tags, true)) return '<span class="badge-label alt badge-inline">BESTSELLER</span>';
    return '';
}
// 页面停留 beacon + 结账步骤上报脚本
function tracking_beacon_html() {
    $pageKey = current_page_key();
    return '<script>(function(){var start=Date.now();var sent=false;'
        . 'function send(){if(sent)return;sent=true;var d=Math.round((Date.now()-start)/1000);'
        . 'var body="_csrf="+encodeURIComponent((window.SL&&window.SL.csrf)||"")+"&event=page_leave&page_type=' . $pageKey . '&duration="+d'
        . '+"&path="+encodeURIComponent(location.pathname);'
        . 'if(navigator.sendBeacon){navigator.sendBeacon(' . json_encode(url('api/track')) . ',new Blob([body],{type:"application/x-www-form-urlencoded"}));}'
        . 'else{fetch(' . json_encode(url('api/track')) . ',{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:body,keepalive:true}).catch(function(){});}}'
        . 'window.addEventListener("pagehide",send);document.addEventListener("visibilitychange",function(){if(document.visibilityState==="hidden")send();});})();</script>';
}

// ---------- 商品列表分页（默认 20/页） ----------
function sl_pagination($total) {
    $g = global_config();
    $per = (int)($g['products_per_page'] ?? 20);
    if (!in_array($per, [12, 20, 24, 40], true)) $per = 20;
    $mode = ($g['list_pagination_mode'] ?? 'pages') === 'loadmore' ? 'loadmore' : 'pages';
    $pages = max(1, (int)ceil(max(0, (int)$total) / $per));
    $page = max(1, min($pages, (int)($_GET['page'] ?? 1)));
    return ['per_page' => $per, 'page' => $page, 'pages' => $pages, 'mode' => $mode, 'total' => (int)$total];
}
function sl_page_url($page) {
    $params = $_GET;
    unset($params['r']);
    if ($page > 1) $params['page'] = $page; else unset($params['page']);
    $path = trim(parse_url($_SERVER['REQUEST_URI'] ?? 'products', PHP_URL_PATH), '/');
    $base = trim(base_path(), '/');
    if ($base !== '' && strpos($path, $base) === 0) $path = trim(substr($path, strlen($base)), '/');
    if ($path === '') $path = 'products';
    return url($path . ($params ? '?' . http_build_query($params) : ''));
}
function sl_pagination_html($pg) {
    if (($pg['pages'] ?? 1) <= 1) return '';
    $page = (int)$pg['page']; $pages = (int)$pg['pages'];
    if (($pg['mode'] ?? 'pages') === 'loadmore') {
        if ($page >= $pages) return '<nav class="sl-pagination"><span class="muted">Showing all ' . (int)$pg['total'] . ' products</span></nav>';
        return '<nav class="sl-pagination"><a class="btn sl-load-more" href="' . e(sl_page_url($page + 1)) . '">Load more products</a>'
             . '<span class="muted">Page ' . $page . ' of ' . $pages . ' · ' . (int)$pg['total'] . ' products</span></nav>';
    }
    $h = '<nav class="sl-pagination" aria-label="Pagination">';
    $h .= $page > 1 ? '<a href="' . e(sl_page_url($page - 1)) . '">‹ Prev</a>' : '<span class="disabled">‹ Prev</span>';
    $from = max(1, $page - 2); $to = min($pages, $page + 2);
    if ($from > 1) { $h .= '<a href="' . e(sl_page_url(1)) . '">1</a>'; if ($from > 2) $h .= '<span class="muted">…</span>'; }
    for ($i = $from; $i <= $to; $i++) {
        $h .= $i === $page ? '<span class="current">' . $i . '</span>' : '<a href="' . e(sl_page_url($i)) . '">' . $i . '</a>';
    }
    if ($to < $pages) { if ($to < $pages - 1) $h .= '<span class="muted">…</span>'; $h .= '<a href="' . e(sl_page_url($pages)) . '">' . $pages . '</a>'; }
    $h .= $page < $pages ? '<a href="' . e(sl_page_url($page + 1)) . '">Next ›</a>' : '<span class="disabled">Next ›</span>';
    return $h . '</nav>';
}
