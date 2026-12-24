<?php
// ShopLite v1.1 功能层：迁移、埋点、定价引擎、插件、菜单、积分、权限、日志

define('SL_VERSION', '1.5.2');
define('SL_SCHEMA_VERSION', 10);

// ---------- 数据库迁移（幂等，可重复运行） ----------
function sl_table_exists(PDO $db, $driver, $table) {
    if ($driver === 'sqlite') {
        $s = $db->prepare("SELECT name FROM sqlite_master WHERE type='table' AND name=?");
    } else {
        $s = $db->prepare("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
    }
    $s->execute([$table]);
    return (bool)$s->fetch();
}
function sl_column_exists(PDO $db, $driver, $table, $col) {
    if ($driver === 'sqlite') {
        foreach ($db->query("PRAGMA table_info($table)") as $r) if ($r['name'] === $col) return true;
        return false;
    }
    $s = $db->prepare("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    $s->execute([$table, $col]);
    return (bool)$s->fetch();
}
function sl_add_column(PDO $db, $driver, $table, $col, $def) {
    if (!sl_column_exists($db, $driver, $table, $col)) {
        $db->exec("ALTER TABLE $table ADD COLUMN $col $def");
        return 1;
    }
    return 0;
}
// MySQL utf8mb4 下宽表多个 VARCHAR(255/500) 会超过 InnoDB 行大小（errno 135）。
// 把长文本/URL 类列放宽为 TEXT（保留原数据），再添加 v1.2 新列；SQLite 无此限制。
function sl_mysql_relax_text_columns(PDO $db, $driver, $cols) {
    if ($driver === 'sqlite') return 0;
    $want = [];
    foreach ($cols as $c) $want[$c[0]][$c[1]] = true;
    $rows = $db->query("SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE()")->fetchAll(PDO::FETCH_ASSOC);
    $byTable = [];
    foreach ($rows as $r) {
        $t = $r['TABLE_NAME']; $col = $r['COLUMN_NAME']; $type = strtolower((string)$r['DATA_TYPE']);
        if (!empty($want[$t][$col]) && ($type === 'varchar' || $type === 'char')) $byTable[$t][] = $col;
    }
    $changes = 0;
    foreach ($byTable as $table => $list) {
        $parts = [];
        foreach ($list as $col) $parts[] = "MODIFY COLUMN $col TEXT";
        $db->exec("ALTER TABLE $table " . implode(', ', $parts));
        $changes += count($list);
    }
    return $changes;
}
// 批量加列：MySQL 按表合并成一条 ALTER，避免全新安装几十次 ALTER 超时；SQLite 逐列。
function sl_add_columns_grouped(PDO $db, $driver, $cols) {
    if ($driver === 'sqlite') {
        $changes = 0;
        foreach ($cols as $c) if (sl_table_exists($db, $driver, $c[0])) $changes += sl_add_column($db, $driver, $c[0], $c[1], $c[2]);
        return $changes;
    }
    $existing = [];
    foreach ($db->query("SELECT TABLE_NAME, COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE()")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $existing[$r['TABLE_NAME']][$r['COLUMN_NAME']] = true;
    }
    $byTable = [];
    foreach ($cols as $c) {
        if (empty($existing[$c[0]]) || !empty($existing[$c[0]][$c[1]])) continue;
        $byTable[$c[0]][] = "ADD COLUMN {$c[1]} {$c[2]}";
    }
    $changes = 0;
    foreach ($byTable as $table => $parts) {
        $db->exec("ALTER TABLE $table " . implode(', ', $parts));
        $changes += count($parts);
    }
    return $changes;
}

function sl_migrate(PDO $db, $driver) {
    $pk = $driver === 'sqlite' ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
    $engine = $driver === 'sqlite' ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC';
    $changes = 0;
    $tables = [
        "CREATE TABLE IF NOT EXISTS collections (id $pk, title VARCHAR(255), slug VARCHAR(180) UNIQUE, description TEXT, image TEXT, mode VARCHAR(20) DEFAULT 'manual', rule_type VARCHAR(30), rule_value TEXT, sort_order INT DEFAULT 0, status VARCHAR(20) DEFAULT 'active', seo_title VARCHAR(255), seo_desc TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS collection_products (id $pk, collection_id INT, product_id INT, sort INT DEFAULT 0)$engine",
        "CREATE TABLE IF NOT EXISTS tags (id $pk, name VARCHAR(120), slug VARCHAR(140) UNIQUE)$engine",
        "CREATE TABLE IF NOT EXISTS product_tags (id $pk, product_id INT, tag_id INT)$engine",
        "CREATE TABLE IF NOT EXISTS reviews (id $pk, product_id INT, customer_id INT, name VARCHAR(120), email VARCHAR(190), rating INT DEFAULT 5, content TEXT, status VARCHAR(20) DEFAULT 'pending', reply TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS favorites (id $pk, customer_id INT, product_id INT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS points_log (id $pk, customer_id INT, change_points INT, balance INT, reason VARCHAR(255), order_id INT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS promotions (id $pk, name VARCHAR(255), type VARCHAR(30), threshold DECIMAL(10,2) DEFAULT 0, value_type VARCHAR(20) DEFAULT 'fixed', value DECIMAL(10,2) DEFAULT 0, active INT DEFAULT 1, starts_at DATETIME, expires_at DATETIME, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS abandoned_checkouts (id $pk, token VARCHAR(64) UNIQUE, email VARCHAR(190), name VARCHAR(120), phone VARCHAR(60), country VARCHAR(80), city VARCHAR(80), address TEXT, cart_json TEXT, subtotal DECIMAL(10,2) DEFAULT 0, status VARCHAR(20) DEFAULT 'open', order_id INT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS events (id $pk, session_id VARCHAR(64), event VARCHAR(40), product_id INT, order_id INT, amount DECIMAL(10,2) DEFAULT 0, referer TEXT, utm_source TEXT, utm_medium TEXT, utm_campaign TEXT, path TEXT, ab_test_id INT, ab_variant VARCHAR(4), created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS blog_categories (id $pk, name VARCHAR(120), slug VARCHAR(140) UNIQUE, sort INT DEFAULT 0)$engine",
        "CREATE TABLE IF NOT EXISTS blog_posts (id $pk, title VARCHAR(255), slug VARCHAR(180) UNIQUE, cover TEXT, author VARCHAR(120), excerpt TEXT, body TEXT, status VARCHAR(20) DEFAULT 'draft', category_id INT, seo_title VARCHAR(255), seo_desc TEXT, views INT DEFAULT 0, published_at DATETIME, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS menus (id $pk, name VARCHAR(120), location VARCHAR(30) UNIQUE)$engine",
        "CREATE TABLE IF NOT EXISTS menu_items (id $pk, menu_id INT, parent_id INT DEFAULT 0, label VARCHAR(160), link_type VARCHAR(30) DEFAULT 'custom', link_value TEXT, sort INT DEFAULT 0)$engine",
        "CREATE TABLE IF NOT EXISTS topics (id $pk, title VARCHAR(255), slug VARCHAR(180) UNIQUE, banner TEXT, subtitle TEXT, body TEXT, product_ids TEXT, status VARCHAR(20) DEFAULT 'active', seo_title VARCHAR(255), seo_desc TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS ab_tests (id $pk, name VARCHAR(255), slug VARCHAR(180) UNIQUE, title_a VARCHAR(255), body_a TEXT, image_a TEXT, title_b VARCHAR(255), body_b TEXT, image_b TEXT, button_text VARCHAR(120), button_url TEXT, traffic_b INT DEFAULT 50, active INT DEFAULT 1, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS shipping_zones (id $pk, name VARCHAR(160), countries TEXT, standard_fee DECIMAL(10,2) DEFAULT 0, express_fee DECIMAL(10,2) DEFAULT 0, free_threshold DECIMAL(10,2) DEFAULT 0, weight_tiers TEXT, sort INT DEFAULT 0)$engine",
        "CREATE TABLE IF NOT EXISTS tax_rates (id $pk, country VARCHAR(80), rate DECIMAL(6,3) DEFAULT 0, active INT DEFAULT 1)$engine",
        "CREATE TABLE IF NOT EXISTS payment_methods (id $pk, code VARCHAR(40) UNIQUE, name VARCHAR(160), enabled INT DEFAULT 1, sort INT DEFAULT 0, instructions TEXT)$engine",
        "CREATE TABLE IF NOT EXISTS plugins (id $pk, pkey VARCHAR(60) UNIQUE, name VARCHAR(160), description TEXT, enabled INT DEFAULT 0, config TEXT)$engine",
        "CREATE TABLE IF NOT EXISTS materials (id $pk, path VARCHAR(500) UNIQUE, group_name VARCHAR(120) DEFAULT '默认分组', created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS tasks (id $pk, type VARCHAR(60), title VARCHAR(255), status VARCHAR(20) DEFAULT 'done', detail TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, finished_at DATETIME)$engine",
        "CREATE TABLE IF NOT EXISTS admin_logs (id $pk, admin_id INT, admin_name VARCHAR(120), module VARCHAR(80), action TEXT, ip VARCHAR(60), created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS order_adjustments (id $pk, order_id INT, kind VARCHAR(40), old_value DECIMAL(10,2) DEFAULT 0, new_value DECIMAL(10,2) DEFAULT 0, note TEXT, admin_name VARCHAR(120), created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS password_resets (id $pk, customer_id INT, token_hash VARCHAR(128), expires_at DATETIME, used INT DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
    ];
    foreach ($tables as $sql) {
        if (preg_match('/CREATE TABLE IF NOT EXISTS (\w+)/', $sql, $m) && !sl_table_exists($db, $driver, $m[1])) $changes++;
        $db->exec($sql);
    }
    $changes += sl_mysql_relax_text_columns($db, $driver, [
        ['products','seo_desc'], ['products','tags'], ['products','subtitle'], ['products','supplier'], ['products','product_type'], ['products','image'],
        ['customers','tags'], ['customers','address'],
        ['orders','address'], ['orders','promo_name'], ['orders','utm_source'], ['orders','utm_campaign'], ['orders','carrier'],
        ['abandoned_checkouts','address'], ['abandoned_checkouts','device'], ['abandoned_checkouts','utm_source'], ['abandoned_checkouts','utm_campaign'],
        ['collections','image'], ['collections','rule_value'], ['collections','seo_desc'],
        ['events','referer'], ['events','path'], ['events','utm_source'], ['events','utm_medium'], ['events','utm_campaign'],
        ['blog_posts','cover'], ['blog_posts','seo_desc'], ['blog_posts','tags'],
        ['blog_categories','cover'], ['blog_categories','seo_desc'], ['pages','seo_desc'],
        ['menu_items','link_value'], ['topics','banner'], ['topics','subtitle'], ['topics','seo_desc'],
        ['ab_tests','image_a'], ['ab_tests','image_b'], ['ab_tests','button_url'],
        ['plugins','description'], ['admin_logs','action'], ['variants','image'], ['categories','icon'], ['admins','last_device'],
    ]);
    $cols = [
        ['admins', 'role', "VARCHAR(30) DEFAULT 'super'"],
        ['admins', 'permissions', 'TEXT'],
        ['admins', 'active', 'INT DEFAULT 1'],
        ['admins', 'last_login', 'DATETIME'],
        ['admins', 'display_title', "VARCHAR(60) DEFAULT ''"],
        ['customers', 'points', 'INT DEFAULT 0'],
        ['customers', 'tags', 'TEXT'],
        ['customers', 'note', 'TEXT'],
        ['customers', 'phone', 'VARCHAR(60)'],
        ['customers', 'country', 'VARCHAR(80)'],
        ['customers', 'city', 'VARCHAR(80)'],
        ['customers', 'address', 'TEXT'],
        ['customers', 'postcode', 'VARCHAR(30)'],
        ['categories', 'parent_id', 'INT DEFAULT 0'],
        ['products', 'cost_price', 'DECIMAL(10,2) DEFAULT 0'],
        ['products', 'barcode', 'VARCHAR(80)'],
        ['products', 'weight', 'DECIMAL(8,3) DEFAULT 0'],
        ['products', 'tags', 'TEXT'],
        ['variants', 'cost_price', 'DECIMAL(10,2) DEFAULT 0'],
        ['variants', 'barcode', 'VARCHAR(80)'],
        ['variants', 'weight', 'DECIMAL(8,3) DEFAULT 0'],
        // v1.3.1 Shopify 导入：第 3 维规格
        ['products', 'option3_name', 'VARCHAR(60)'],
        ['products', 'option3_display', "VARCHAR(20) DEFAULT 'text'"],
        ['variants', 'option3', 'VARCHAR(120)'],
        // v1.3.2 营销：7 种满减 / 优惠码叠加策略 / 运费折扣细化
        ['promotions', 'promo_kind', "VARCHAR(30) DEFAULT ''"],
        ['promotions', 'uncapped', 'INT DEFAULT 0'],
        ['promotions', 'seo_title', 'VARCHAR(255)'],
        ['promotions', 'seo_desc', 'TEXT'],
        ['promotions', 'member_day_only', 'INT DEFAULT 0'],
        ['promotions', 'member_day', 'INT DEFAULT 1'],
        ['promotions', 'ship_limit_type', "VARCHAR(20) DEFAULT 'none'"],
        ['promotions', 'ship_limit_value', 'DECIMAL(10,2) DEFAULT 0'],
        ['coupons', 'name', 'VARCHAR(255)'],
        ['coupons', 'stack_strategy', "VARCHAR(20) DEFAULT 'none'"],
        ['coupons', 'scope_type', "VARCHAR(20) DEFAULT 'all'"],
        ['coupons', 'scope_ids', 'TEXT'],
        ['coupons', 'exclude_ids', 'TEXT'],
        ['coupons', 'show_in_list', 'INT DEFAULT 0'],
        ['coupons', 'starts_at', 'DATETIME'],
        ['coupons', 'expires_at', 'DATETIME'],
        ['coupons', 'usage_limit', 'INT DEFAULT 0'],
        ['orders', 'tracking_no', 'VARCHAR(120)'],
        ['orders', 'admin_note', 'TEXT'],
        ['orders', 'tax_amount', 'DECIMAL(10,2) DEFAULT 0'],
        ['orders', 'tip_amount', 'DECIMAL(10,2) DEFAULT 0'],
        ['orders', 'promo_discount', 'DECIMAL(10,2) DEFAULT 0'],
        ['orders', 'shipping_discount', 'DECIMAL(10,2) DEFAULT 0'],
        ['orders', 'source', "VARCHAR(60) DEFAULT 'storefront'"],
        ['orders', 'utm_source', 'TEXT'],
        ['orders', 'utm_campaign', 'TEXT'],
        ['orders', 'promo_name', 'TEXT'],
        // v1.4.1 订单详情：账单地址/运费险/手续费/改价累计；顾客最后访问
        ['orders', 'billing_json', 'TEXT'],
        ['orders', 'shipping_insurance', 'DECIMAL(10,2) DEFAULT 0'],
        ['orders', 'handling_fee', 'DECIMAL(10,2) DEFAULT 0'],
        ['orders', 'price_adjustment', 'DECIMAL(10,2) DEFAULT 0'],
        ['customers', 'last_visit_at', 'DATETIME'],
    ];
    $changes += sl_add_columns_grouped($db, $driver, $cols);
    // 旧管理员默认超级管理员
    $db->exec("UPDATE admins SET role = 'super' WHERE role IS NULL OR role = ''");
    $db->exec("UPDATE admins SET active = 1 WHERE active IS NULL");
    sl_seed_v2($db);
    sl_demo_image_fixups($db);
    // v1.2 范围：旧 manual/COD 支付升级后关闭并从结账隐藏（保留旧订单数据）
    try {
        $db->exec("UPDATE payment_methods SET enabled = 0 WHERE code IN ('manual','cod','manual_cod')");
        $allowed = (int)$db->query("SELECT COUNT(*) FROM payment_methods WHERE enabled = 1 AND code IN ('paypal','stripe','stripe_wallet','bank')")->fetchColumn();
        if ($allowed === 0) $db->exec("UPDATE payment_methods SET enabled = 1 WHERE code = 'bank'");
    } catch (Throwable $ex) {}
    // v1.2.1：默认配送区域名中英混排改英文（仅改旧默认名，用户改过的名字不动）
    try { $db->exec("UPDATE shipping_zones SET name = 'Worldwide' WHERE name = '全球（默认区域）'"); } catch (Throwable $ex) {}
    if (function_exists('sl_migrate_v12')) $changes += sl_migrate_v12($db, $driver);
    // v1.3.9：已有商品远程图 URL 规范化为大图（Shopify 缩略图后缀/小 width），幂等
    $changes += sl_fix_remote_image_urls($db);
    // v1.3.9 一次性：评论默认仅购买者可评、商品卡标签行默认关（升级到 schema 7 时）
    try {
        $curVer = (int)$db->query("SELECT v FROM settings WHERE k = 'schema_version'")->fetchColumn();
        if ($curVer < 7) {
            if ($driver === 'sqlite') $db->exec("INSERT INTO settings (k, v) VALUES ('review_buyers_only', '1') ON CONFLICT(k) DO UPDATE SET v = '1'");
            else $db->exec("INSERT INTO settings (k, v) VALUES ('review_buyers_only', '1') ON DUPLICATE KEY UPDATE v = '1'");
        }
    } catch (Throwable $ex) {}
    try {
        $curVer = (int)$db->query("SELECT v FROM settings WHERE k = 'schema_version'")->fetchColumn();
        if ($curVer < 7) {
            $row = $db->query("SELECT v FROM settings WHERE k = 'global_config_json'")->fetchColumn();
            $cfg = $row ? (json_decode($row, true) ?: []) : [];
            $cfg['show_tags'] = 0;
            $stmt = $db->prepare("UPDATE settings SET v = ? WHERE k = 'global_config_json'");
            $stmt->execute([json_encode($cfg, JSON_UNESCAPED_UNICODE)]);
            if ($stmt->rowCount() === 0) $db->prepare("INSERT INTO settings (k, v) VALUES ('global_config_json', ?)")->execute([json_encode($cfg, JSON_UNESCAPED_UNICODE)]);
        }
    } catch (Throwable $ex) {}
    // v1.4.1 一次性：详情主图默认放大为 1:1 + 大图区（用户已明确选过其他比例则保留）
    try {
        $curVer = (int)$db->query("SELECT v FROM settings WHERE k = 'schema_version'")->fetchColumn();
        if ($curVer < 8) {
            $row = $db->query("SELECT v FROM settings WHERE k = 'global_config_json'")->fetchColumn();
            $cfg = $row ? (json_decode($row, true) ?: []) : [];
            if (empty($cfg['detail_image_ratio']) || $cfg['detail_image_ratio'] === 'same') $cfg['detail_image_ratio'] = '1/1';
            if (empty($cfg['detail_gallery_size'])) $cfg['detail_gallery_size'] = 'large';
            $stmt = $db->prepare("UPDATE settings SET v = ? WHERE k = 'global_config_json'");
            $stmt->execute([json_encode($cfg, JSON_UNESCAPED_UNICODE)]);
            if ($stmt->rowCount() === 0) $db->prepare("INSERT INTO settings (k, v) VALUES ('global_config_json', ?)")->execute([json_encode($cfg, JSON_UNESCAPED_UNICODE)]);
        }
    } catch (Throwable $ex) {}
    // v1.4.5 一次性：商品列表卡购物车按钮默认开启（装修→全局配置可关）
    try {
        $curVer = (int)$db->query("SELECT v FROM settings WHERE k = 'schema_version'")->fetchColumn();
        if ($curVer < 9) {
            $row = $db->query("SELECT v FROM settings WHERE k = 'global_config_json'")->fetchColumn();
            $cfg = $row ? (json_decode($row, true) ?: []) : [];
            $cfg['quick_add'] = 1;
            $stmt = $db->prepare("UPDATE settings SET v = ? WHERE k = 'global_config_json'");
            $stmt->execute([json_encode($cfg, JSON_UNESCAPED_UNICODE)]);
            if ($stmt->rowCount() === 0) $db->prepare("INSERT INTO settings (k, v) VALUES ('global_config_json', ?)") ->execute([json_encode($cfg, JSON_UNESCAPED_UNICODE)]);
        }
    } catch (Throwable $ex) {}
    // schema 版本标记
    $s = $db->prepare("SELECT k FROM settings WHERE k = 'schema_version'");
    $s->execute();
    if ($s->fetch()) $db->prepare("UPDATE settings SET v = ? WHERE k = 'schema_version'")->execute([(string)SL_SCHEMA_VERSION]);
    else $db->prepare("INSERT INTO settings (k, v) VALUES ('schema_version', ?)")->execute([(string)SL_SCHEMA_VERSION]);
    return $changes;
}

// v1.3.9 已有远程图片 URL 修复：product_images / variants / products 里的 Shopify CDN
// 缩略图 URL 规范化为大图。只改含 cdn.shopify.com/shopifycdn 的行，幂等。
function sl_fix_remote_image_urls(PDO $db) {
    if (!function_exists('sl_large_image_url')) return 0;
    $changes = 0;
    foreach ([['product_images', 'path'], ['variants', 'image'], ['products', 'image']] as $tc) {
        list($table, $col) = $tc;
        try {
            $rows = $db->query("SELECT id, $col AS v FROM $table WHERE $col LIKE '%shopify%'")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $ex) { continue; }
        $upd = $db->prepare("UPDATE $table SET $col = ? WHERE id = ?");
        foreach ($rows as $r) {
            $nv = sl_large_image_url((string)$r['v']);
            if ($nv !== (string)$r['v'] && $nv !== '') { $upd->execute([$nv, $r['id']]); $changes++; }
        }
    }
    return $changes;
}

// v1.3 演示数据图片修正：戒指不再用咖啡杯图、分类图标各配各的、banner 换宽幅图。
// 只改仍指向旧演示占位路径的演示 slug，用户自己换过的图不动。幂等。
function sl_demo_image_fixups(PDO $db) {
    try {
        $ring = $db->query("SELECT id FROM products WHERE slug = 'solitaire-diamond-ring'")->fetch(PDO::FETCH_ASSOC);
        if ($ring) {
            $db->prepare("UPDATE product_images SET path = 'assets/demo/ring.svg' WHERE product_id = ? AND path = 'assets/demo/p1.svg'")->execute([$ring['id']]);
            $db->prepare("UPDATE product_images SET path = 'assets/demo/ring-silver.svg' WHERE product_id = ? AND path = 'assets/demo/p1b.svg'")->execute([$ring['id']]);
            $db->prepare("UPDATE variants SET image = 'assets/demo/ring.svg' WHERE product_id = ? AND image = 'assets/demo/p1.svg'")->execute([$ring['id']]);
            $db->prepare("UPDATE variants SET image = 'assets/demo/ring-silver.svg' WHERE product_id = ? AND image = 'assets/demo/p1b.svg'")->execute([$ring['id']]);
        }
        $catIcons = [
            'home-living' => 'assets/demo/cat-home.svg', 'apparel' => 'assets/demo/cat-apparel.svg',
            'everyday-gear' => 'assets/demo/cat-gear.svg', 'jewelry' => 'assets/demo/cat-jewelry.svg',
            'women' => 'assets/demo/cat-women.svg', 'women-tops' => 'assets/demo/cat-tops.svg',
            'women-blouses' => 'assets/demo/cat-tops.svg', 'women-dresses' => 'assets/demo/cat-dresses.svg',
            'maxi-dresses' => 'assets/demo/cat-dresses.svg', 'party-dresses' => 'assets/demo/cat-women.svg',
            'women-knitwear' => 'assets/demo/cat-knit.svg', 'women-sweaters' => 'assets/demo/cat-knit.svg',
            'women-cardigans' => 'assets/demo/cat-knit.svg',
        ];
        $stmt = $db->prepare("UPDATE categories SET icon = ? WHERE slug = ? AND (icon IS NULL OR icon = '' OR icon LIKE 'assets/demo/p%.svg')");
        foreach ($catIcons as $slug => $icon) $stmt->execute([$icon, $slug]);
        // 首页积木里仍是默认演示 banner 的，换成宽幅 banner 图
        foreach (['home_blocks_published', 'home_blocks_draft'] as $k) {
            $row = $db->prepare("SELECT v FROM settings WHERE k = ?");
            $row->execute([$k]);
            $v = $row->fetchColumn();
            if (is_string($v) && $v !== '') {
                $nv = str_replace(
                    ['assets/demo/p1.svg|Thoughtful goods', 'assets/demo/p2.svg|New season'],
                    ['assets/demo/banner1.svg|Thoughtful goods', 'assets/demo/banner2.svg|New season'], $v);
                if ($nv !== $v) $db->prepare("UPDATE settings SET v = ? WHERE k = ?")->execute([$nv, $k]);
            }
        }
        // 主导航 Shop 无子项时补一级分类下拉（种子顺序所致；已有子项不动）
        $shop = $db->query("SELECT mi.id FROM menu_items mi JOIN menus m ON m.id = mi.menu_id WHERE m.location = 'main' AND mi.label = 'Shop' AND COALESCE(mi.parent_id,0) = 0 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if ($shop && (int)$db->query("SELECT COUNT(*) FROM menu_items WHERE parent_id = " . (int)$shop['id'])->fetchColumn() === 0) {
            $menuId = (int)$db->query("SELECT id FROM menus WHERE location = 'main'")->fetchColumn();
            $ins = $db->prepare("INSERT INTO menu_items (menu_id, parent_id, label, link_type, link_value, sort) VALUES (?, ?, ?, 'category', ?, ?)");
            $sort = 0;
            foreach ($db->query("SELECT name, slug FROM categories WHERE COALESCE(parent_id,0) = 0 ORDER BY sort, id") as $c) {
                $ins->execute([$menuId, (int)$shop['id'], $c['name'], $c['slug'], $sort++]);
            }
        }
        // 升级站点补演示戒指/服装分类树/带图评论（仅当演示商品还在，避免污染真实目录）
        $hasDemo = $db->query("SELECT id FROM products WHERE slug = 'aurora-ceramic-mug-set-4-pcs'")->fetchColumn();
        if ($hasDemo) {
            $catId = function ($slug) use ($db) {
                $v = $db->prepare("SELECT id FROM categories WHERE slug = ?");
                $v->execute([$slug]);
                return $v->fetchColumn() ?: null;
            };
            $mkCat = function ($name, $slug, $parent, $icon) use ($db, $catId) {
                $id = $catId($slug);
                if ($id) return (int)$id;
                $db->prepare("INSERT INTO categories (name, slug, sort, parent_id, icon) VALUES (?, ?, 0, ?, ?)")
                   ->execute([$name, $slug, (int)$parent, $icon]);
                return (int)$db->lastInsertId();
            };
            $apparel = $catId('apparel');
            if ($apparel && !$catId('women')) {
                $women = $mkCat('Women', 'women', $apparel, 'assets/demo/cat-women.svg');
                $tops = $mkCat('Tops', 'women-tops', $women, 'assets/demo/cat-tops.svg');
                $mkCat('T-Shirts', 'women-tshirts', $tops, 'assets/demo/p4.svg');
                $mkCat('Blouses', 'women-blouses', $tops, 'assets/demo/cat-tops.svg');
                $dresses = $mkCat('Dresses', 'women-dresses', $women, 'assets/demo/cat-dresses.svg');
                $mkCat('Maxi Dresses', 'maxi-dresses', $dresses, 'assets/demo/cat-dresses.svg');
                $mkCat('Party Dresses', 'party-dresses', $dresses, 'assets/demo/cat-women.svg');
                $knit = $mkCat('Knitwear', 'women-knitwear', $women, 'assets/demo/cat-knit.svg');
                $mkCat('Sweaters', 'women-sweaters', $knit, 'assets/demo/cat-knit.svg');
                $mkCat('Cardigans', 'women-cardigans', $knit, 'assets/demo/cat-knit.svg');
            }
            if (!$db->query("SELECT id FROM products WHERE slug = 'solitaire-diamond-ring'")->fetchColumn()) {
                $jewel = $mkCat('Jewelry', 'jewelry', 0, 'assets/demo/cat-jewelry.svg');
                $db->prepare("INSERT INTO products (slug, title, description, price, compare_price, stock, sku, status, category_id, featured, option1_name, option2_name, seo_title, seo_desc, tags, option1_display)
                    VALUES ('solitaire-diamond-ring', 'Solitaire Diamond Ring', ?, 899, 1299, 0, 'RING-001', 'active', ?, 1, 'Shapes', 'Metal', 'Solitaire Diamond Ring', 'Choose your diamond shape and metal.', 'bestseller,gift', 'shape')")
                   ->execute(["A timeless solitaire ring, made to order in your choice of diamond shape and metal.\n\n- Conflict-free lab-grown diamond\n- Hand-finished band\n- Free resizing within 60 days", $jewel]);
                $ringId = (int)$db->lastInsertId();
                $db->prepare("INSERT INTO product_images (product_id, path, sort) VALUES (?, 'assets/demo/ring.svg', 0), (?, 'assets/demo/ring-silver.svg', 1)")
                   ->execute([$ringId, $ringId]);
                $vIns = $db->prepare("INSERT INTO variants (product_id, option1, option2, price, compare_price, stock, sku, image) VALUES (?, ?, ?, ?, 1299, ?, ?, ?)");
                foreach (['Round','Oval','Radiant','Emerald','Cushion','Princess','Pear','Marquise','Asscher','Heart'] as $i => $shape) {
                    foreach (['Yellow Gold','White Gold'] as $j => $metal) {
                        $vIns->execute([$ringId, $shape, $metal, 899 + $i * 20 + $j * 50, 5 + $i,
                            'RING-' . strtoupper(substr($shape, 0, 3)) . '-' . ($j ? 'WG' : 'YG'),
                            $j ? 'assets/demo/ring-silver.svg' : 'assets/demo/ring.svg']);
                    }
                }
            }
            $teeId = $db->query("SELECT id FROM products WHERE slug = 'everyday-cotton-tee'")->fetchColumn();
            if ($teeId && (int)$db->query("SELECT COUNT(*) FROM reviews WHERE product_id = " . (int)$teeId)->fetchColumn() === 0) {
                $rIns = $db->prepare("INSERT INTO reviews (product_id, name, email, rating, content, status, images, variant_label, helpful, tags) VALUES (?, ?, '', ?, ?, 'approved', ?, ?, ?, ?)");
                foreach ([
                    ['Emma L.', 5, 'Love the fit, true to picture and the fabric feels premium.', 'assets/demo/p4.svg', 'Color: White / Size: M', 12, 'Love,True to Picture'],
                    ['Sophia M.', 5, 'Soft, pre-shrunk as promised. Already ordered the black one too.', 'assets/demo/p4b.svg', 'Color: Black / Size: S', 8, 'Love,Comfortable'],
                    ['Ava R.', 4, 'Great everyday tee, sizing runs true. Shipping took a week.', '', 'Color: White / Size: L', 3, 'True to Size'],
                ] as $r) $rIns->execute([$teeId, $r[0], $r[1], $r[2], $r[3], $r[4], $r[5], $r[6]]);
            }
        }
        // 旧版主导航没有大菜单项时补一个 Categories（只补一次，删掉后不再加回）
        $flag = $db->query("SELECT v FROM settings WHERE k = 'mega_menu_seeded'")->fetchColumn();
        if (!$flag) {
            $menuId = (int)$db->query("SELECT id FROM menus WHERE location = 'main'")->fetchColumn();
            if ($menuId) {
                $hasMega = (int)$db->query("SELECT COUNT(*) FROM menu_items WHERE menu_id = $menuId AND dropdown_style = 'mega'")->fetchColumn();
                if (!$hasMega) {
                    $db->exec("UPDATE menu_items SET sort = sort + 1 WHERE menu_id = $menuId AND COALESCE(parent_id,0) = 0 AND sort >= 2");
                    $db->prepare("INSERT INTO menu_items (menu_id, parent_id, label, link_type, link_value, sort, dropdown_style) VALUES (?, 0, 'Categories', 'products', '', 2, 'mega')")->execute([$menuId]);
                }
            }
            if ($db->query("SELECT k FROM settings WHERE k = 'mega_menu_seeded'")->fetchColumn()) {
                $db->exec("UPDATE settings SET v = '1' WHERE k = 'mega_menu_seeded'");
            } else {
                $db->exec("INSERT INTO settings (k, v) VALUES ('mega_menu_seeded', '1')");
            }
        }
    } catch (Throwable $ex) {}
}

function sl_seed_v2(PDO $db) {
    $ins = function ($sql, $p = []) use ($db) { $db->prepare($sql)->execute($p); return $db->lastInsertId(); };
    $one = function ($sql, $p = []) use ($db) { $s = $db->prepare($sql); $s->execute($p); return $s->fetch(PDO::FETCH_ASSOC); };
    $defaults = [
        'schema_version' => (string)SL_SCHEMA_VERSION,
        'home_seo_title' => '', 'home_seo_desc' => '', 'home_seo_keywords' => '', 'home_seo_image' => '',
        'primary_domain' => '',
        'pixel_meta' => '', 'pixel_google_ads' => '', 'pixel_tiktok' => '', 'pixel_ga4' => '', 'pixel_gtm' => '',
        'habit_guest_checkout' => '1', 'habit_phone_required' => '0', 'habit_order_note' => '1',
        'habit_tip' => '0', 'habit_agree_terms' => '0',
        'smtp_host' => '', 'smtp_port' => '465', 'smtp_user' => '', 'smtp_pass' => '', 'smtp_from' => '',
        'email_order_subject' => 'Your order {{order_no}} is confirmed',
        'email_order_body' => "Hi {{name}},\n\nThanks for your order {{order_no}} (total {{total}}). We will email you again when it ships.\n\n{{store_name}}",
        'email_ship_subject' => 'Your order {{order_no}} has shipped',
        'email_ship_body' => "Hi {{name}},\n\nYour order {{order_no}} has shipped. Tracking number: {{tracking_no}}\n\n{{store_name}}",
        'points_per_dollar' => '1', 'tax_included' => '0',
        'checkout_coupon_help' => 'Copy a code or tap Apply on a card. One code per order; some codes need a minimum order amount.',
        'checkout_payment_subtitle' => 'Secure and Reliable Checkout.',
        'checkout_guarantee_text' => 'Your order is confirmed by email. Payment is completed manually using the method you select — we never charge you automatically.',
        'level_silver' => '200', 'level_gold' => '500', 'level_vip' => '1000',
    ];
    foreach ($defaults as $k => $v) {
        if (!$one("SELECT k FROM settings WHERE k = ?", [$k])) $ins("INSERT INTO settings (k, v) VALUES (?, ?)", [$k, $v]);
    }
    // 支付方式
    $paySeed = [
        ['paypal', 'PayPal', 0, 1, 'After placing your order, send payment via PayPal with your order number as the reference.'],
        ['stripe', 'Card (Stripe)', 0, 2, 'A secure card payment link will be emailed to you after checkout.'],
        ['stripe_wallet', 'Stripe (Apple Pay / Google Pay)', 0, 3, 'A secure wallet payment link will be emailed to you after checkout.'],
        ['bank', 'Bank transfer', 1, 4, 'Transfer to our bank account and use your order number as the reference.'],
    ];
    foreach ($paySeed as $p) {
        if (!$one("SELECT id FROM payment_methods WHERE code = ?", [$p[0]])) {
            $ins("INSERT INTO payment_methods (code, name, enabled, sort, instructions) VALUES (?, ?, ?, ?, ?)", $p);
        }
    }
    // 插件
    $pluginSeed = [
        ['countdown', '限时倒计时条', '前台顶部显示活动倒计时，营造紧迫感', 0, '{"text":"Sale ends in","hours":24}'],
        ['gift', '赠品活动', '购物车满额自动加入赠品（0 元行）', 0, '{"threshold":100,"product_id":0}'],
        ['recommend', '商品智能推荐', '详情页按同分类+同标签+销量增强相关推荐', 1, '{}'],
        ['recent_purchase', '最近购买弹窗', '前台左下角轮播真实订单购买提示（无订单不显示）', 1, '{}'],
        ['marquee', '公告跑马灯', '公告栏文字滚动播放', 0, '{"text":"Free shipping worldwide · 30-day returns · Secure checkout"}'],
        ['float_button', '客服悬浮按钮', '前台右下角 WhatsApp / 邮箱悬浮按钮 + 回到顶部', 1, '{"whatsapp":"","email":""}'],
    ];
    foreach ($pluginSeed as $p) {
        if (!$one("SELECT id FROM plugins WHERE pkey = ?", [$p[0]])) {
            $ins("INSERT INTO plugins (pkey, name, description, enabled, config) VALUES (?, ?, ?, ?, ?)", $p);
        }
    }
    // 物流区域：全球默认区（沿用旧运费设置数值）
    if (!$one("SELECT id FROM shipping_zones LIMIT 1")) {
        $fee = $one("SELECT v FROM settings WHERE k = 'shipping_fee'");
        $exp = $one("SELECT v FROM settings WHERE k = 'express_fee'");
        $thr = $one("SELECT v FROM settings WHERE k = 'free_shipping_threshold'");
        $ins("INSERT INTO shipping_zones (name, countries, standard_fee, express_fee, free_threshold, weight_tiers, sort) VALUES (?, ?, ?, ?, ?, ?, 0)",
            ['Worldwide', '*', (float)($fee['v'] ?? 6.90), (float)($exp['v'] ?? 14.90), (float)($thr['v'] ?? 75), '']);
    }
    // 示例税率（默认停用，避免改变现有结账金额）
    if (!$one("SELECT id FROM tax_rates LIMIT 1")) {
        $ins("INSERT INTO tax_rates (country, rate, active) VALUES ('United States', 0, 0)");
    }
    // 示例促销（默认停用，后台启用即生效）
    if (!$one("SELECT id FROM promotions LIMIT 1")) {
        $ins("INSERT INTO promotions (name, type, threshold, value_type, value, active) VALUES ('满 $100 减 $10（示例，启用后生效）', 'full_reduction', 100, 'fixed', 10, 0)");
        $ins("INSERT INTO promotions (name, type, threshold, value_type, value, active) VALUES ('满 $75 免标准运费（示例）', 'shipping_discount', 75, 'free_shipping', 0, 0)");
    }
    // 菜单：主导航 + 页脚
    if (!$one("SELECT id FROM menus WHERE location = 'main'")) {
        $mid = $ins("INSERT INTO menus (name, location) VALUES ('主导航', 'main')");
        $items = [['Home', 'home', ''], ['Shop', 'products', ''], ['Categories', 'products', ''], ['Blog', 'blog', '']];
        $ids = [];
        foreach ($items as $i => $it) $ids[$it[0]] = $ins("INSERT INTO menu_items (menu_id, parent_id, label, link_type, link_value, sort) VALUES (?, 0, ?, ?, ?, ?)", [$mid, $it[0], $it[1], $it[2], $i]);
        try { $db->exec("UPDATE menu_items SET dropdown_style = 'mega' WHERE id = " . (int)$ids['Categories']); } catch (Throwable $e) {}
        $sort = 0;
        foreach ($db->query("SELECT name, slug FROM categories WHERE COALESCE(parent_id,0) = 0 ORDER BY sort, id") as $c) {
            $ins("INSERT INTO menu_items (menu_id, parent_id, label, link_type, link_value, sort) VALUES (?, ?, ?, 'category', ?, ?)",
                [$mid, $ids['Shop'], $c['name'], $c['slug'], $sort++]);
        }
    }
    if (!$one("SELECT id FROM menus WHERE location = 'footer'")) {
        $mid = $ins("INSERT INTO menus (name, location) VALUES ('页脚菜单', 'footer')");
        $items = [['About Us', 'page', 'about'], ['Shipping Policy', 'page', 'shipping'], ['Returns & Refunds', 'page', 'returns'], ['Privacy Policy', 'page', 'privacy'], ['Terms of Service', 'page', 'terms'], ['Blog', 'blog', '']];
        foreach ($items as $i => $it) $ins("INSERT INTO menu_items (menu_id, parent_id, label, link_type, link_value, sort) VALUES (?, 0, ?, ?, ?, ?)", [$mid, $it[0], $it[1], $it[2], $i]);
    }
    // 专辑示例：手动精选 + 自动低价
    if (!$one("SELECT id FROM collections LIMIT 1")) {
        $cid = $ins("INSERT INTO collections (title, slug, description, mode, status, seo_title, seo_desc) VALUES ('Bestsellers', 'bestsellers', 'Our most loved everyday essentials.', 'manual', 'active', 'Bestsellers', 'Shop our bestsellers')");
        $sort = 0;
        foreach ($db->query("SELECT id FROM products WHERE featured = 1 ORDER BY id LIMIT 8") as $p) {
            $ins("INSERT INTO collection_products (collection_id, product_id, sort) VALUES (?, ?, ?)", [$cid, $p['id'], $sort++]);
        }
        $ins("INSERT INTO collections (title, slug, description, mode, rule_type, rule_value, status, seo_title, seo_desc) VALUES ('Under $30', 'under-30', 'Great picks under thirty dollars.', 'auto', 'price_max', '30', 'active', 'Under $30', 'Everyday goods under $30')");
    }
    // 标签示例 + 给演示商品打标（仅当商品无标签时）
    $tagSeed = ['new', 'bestseller', 'gift', 'eco'];
    foreach ($tagSeed as $t) {
        if (!$one("SELECT id FROM tags WHERE slug = ?", [$t])) $ins("INSERT INTO tags (name, slug) VALUES (?, ?)", [ucfirst($t), $t]);
    }
    // 演示商品标签映射（只动演示 slug，绝不给用户真实商品乱打标；bestseller 只标少数）
    $demoTags = [
        'aurora-ceramic-mug-set-4-pcs' => ['bestseller', 'gift'],
        'linen-throw-blanket' => ['eco'],
        'minimalist-canvas-tote' => ['eco', 'new'],
        'everyday-cotton-tee' => ['bestseller'],
        'insulated-steel-bottle-750ml' => ['new'],
        'soy-candle-cedar-amber' => ['gift'],
        'merino-wool-socks-3-pairs' => ['eco'],
        'bamboo-desk-organizer' => ['new', 'gift'],
        'solitaire-diamond-ring' => ['bestseller', 'gift'],
    ];
    foreach ($demoTags as $slug => $names) {
        $p = $one("SELECT id, tags FROM products WHERE slug = ?", [$slug]);
        if (!$p) continue;
        if (trim((string)($p['tags'] ?? '')) === '') {
            $db->prepare("UPDATE products SET tags = ? WHERE id = ?")->execute([implode(',', $names), $p['id']]);
            $p['tags'] = implode(',', $names);
        }
        foreach (array_filter(array_map('trim', explode(',', (string)$p['tags']))) as $n) {
            $t = $one("SELECT id FROM tags WHERE slug = ?", [strtolower($n)]);
            if ($t && !$one("SELECT id FROM product_tags WHERE product_id = ? AND tag_id = ?", [$p['id'], $t['id']])) {
                $ins("INSERT INTO product_tags (product_id, tag_id) VALUES (?, ?)", [$p['id'], $t['id']]);
            }
        }
    }
    // 博客示例
    if (!$one("SELECT id FROM blog_categories LIMIT 1")) {
        $bc = $ins("INSERT INTO blog_categories (name, slug, sort) VALUES ('Guides', 'guides', 1)");
        $ins("INSERT INTO blog_categories (name, slug, sort) VALUES ('Behind the Brand', 'behind-the-brand', 2)");
        if (!$one("SELECT id FROM blog_posts LIMIT 1")) {
            $ins("INSERT INTO blog_posts (title, slug, cover, author, excerpt, body, status, category_id, seo_title, seo_desc, published_at)
                  VALUES (?, ?, ?, ?, ?, ?, 'published', ?, ?, ?, CURRENT_TIMESTAMP)",
                ['How to choose everyday essentials that last', 'choose-essentials-that-last', 'assets/demo/p1.svg', 'Store Team',
                 'A short guide to buying fewer, better things for daily life.',
                 "Buying well beats buying often.\n\n- Check the materials first\n- Prefer repairable, washable designs\n- Start with the items you touch every day\n\nSmall upgrades to daily essentials pay off every single morning.",
                 $bc, 'How to choose everyday essentials that last', 'A short guide to buying fewer, better everyday essentials.']);
            $ins("INSERT INTO blog_posts (title, slug, cover, author, excerpt, body, status, category_id, seo_title, seo_desc, published_at)
                  VALUES (?, ?, ?, ?, ?, ?, 'published', ?, ?, ?, CURRENT_TIMESTAMP)",
                ['Our 30-day returns, explained', '30-day-returns-explained', 'assets/demo/p6.svg', 'Store Team',
                 'How returns and refunds work in our store, step by step.',
                 "Changed your mind? No problem.\n\n- Email us your order number within 30 days\n- Send the unused item back\n- Refund lands within 5 business days of arrival\n\nThat is it — no forms, no phone queues.",
                 $bc, 'Our 30-day returns, explained', 'How returns and refunds work, step by step.']);
        }
    }
    // 专题示例
    if (!$one("SELECT id FROM topics LIMIT 1")) {
        $ids = [];
        foreach ($db->query("SELECT id FROM products WHERE featured = 1 ORDER BY id LIMIT 4") as $p) $ids[] = $p['id'];
        $ins("INSERT INTO topics (title, slug, banner, subtitle, body, product_ids, status, seo_title, seo_desc) VALUES (?, ?, ?, ?, ?, ?, 'active', ?, ?)",
            ['Seasonal Picks', 'seasonal-picks', 'assets/demo/p2.svg', 'Limited-time favourites for the season',
             "A hand-picked edit for the season.\n\nFree standard shipping on orders over the threshold shown at checkout.",
             implode(',', $ids), 'Seasonal Picks', 'Seasonal favourites, hand picked.']);
    }
    // A/B 示例（默认停用）
    if (!$one("SELECT id FROM ab_tests LIMIT 1")) {
        $ins("INSERT INTO ab_tests (name, slug, title_a, body_a, image_a, title_b, body_b, image_b, button_text, button_url, traffic_b, active)
              VALUES ('首页横幅文案测试（示例）', 'hero-test', 'Thoughtful goods for everyday living', 'Small-batch essentials, shipped worldwide with care.', '', 'Everyday essentials, made to last', 'Free shipping over $75 · 30-day easy returns', '', 'Shop bestsellers', 'products', 50, 0)");
    }
}

// ---------- 埋点 ----------
function sl_session_id() {
    if (empty($_COOKIE['sl_sid'])) {
        $sid = bin2hex(random_bytes(12));
        if (!headers_sent()) setcookie('sl_sid', $sid, ['expires' => time() + 86400 * 180, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
        $_COOKIE['sl_sid'] = $sid;
    }
    return $_COOKIE['sl_sid'];
}
function sl_capture_utm() {
    foreach (['utm_source', 'utm_medium', 'utm_campaign'] as $k) {
        if (!empty($_GET[$k])) $_SESSION[$k] = substr(trim($_GET[$k]), 0, 160);
    }
}
function track_event($event, $productId = null, $amount = 0, $orderId = null, $extra = []) {
    try {
        $rawPath = (string)($extra['path'] ?? ($_SERVER['REQUEST_URI'] ?? '/'));
        $path = parse_url($rawPath, PHP_URL_PATH) ?: '/';
        $base = base_path();
        if ($base !== '' && strpos($path, $base . '/') === 0) $path = substr($path, strlen($base));
        if ($path === '/index.php' || $path === 'index.php') {
            $r = trim($_GET['r'] ?? '', '/');
            $path = $r === '' ? '/' : '/' . $r;
        }
        $path = substr('/' . ltrim($path, '/'), 0, 500);
        $pageType = $extra['page_type'] ?? (function_exists('current_page_key') ? current_page_key() : '');
        db_exec("INSERT INTO events (session_id, event, product_id, order_id, amount, referer, utm_source, utm_medium, utm_campaign, path, ab_test_id, ab_variant, page_type, duration, is_bounce, plugin_key, meta, country)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [sl_session_id(), $event, $productId, $orderId, (float)$amount,
             substr($_SERVER['HTTP_REFERER'] ?? '', 0, 500),
             $_SESSION['utm_source'] ?? null, $_SESSION['utm_medium'] ?? null, $_SESSION['utm_campaign'] ?? null,
             $path,
             $extra['ab_test_id'] ?? null, $extra['ab_variant'] ?? null,
             $pageType, (int)($extra['duration'] ?? 0), (int)($extra['is_bounce'] ?? 0),
             $extra['plugin_key'] ?? '', isset($extra['meta']) ? json_encode($extra['meta']) : null,
             $extra['country'] ?? '']);
    } catch (Throwable $ex) { /* 埋点失败不影响购物 */ }
}

// ---------- 插件 ----------
function plugin_row($key) { return db_one("SELECT * FROM plugins WHERE pkey = ?", [$key]); }
function plugin_on($key) { $p = plugin_row($key); return $p && (int)$p['enabled'] === 1; }
function plugin_config($key) {
    $p = plugin_row($key);
    return $p ? (json_decode($p['config'] ?? '{}', true) ?: []) : [];
}

// ---------- 定价引擎（结账汇总唯一口径） ----------
// 叠加规则：小计 → 优惠码 → 满减活动（取最优一档，不叠加多档）→ 运费（分区/重量/免邮门槛）
//           → 运费折扣活动 → 税费（按国家，未含税时加收）→ 小费。赠品为 0 元行，不计金额。
function active_promotions($type) {
    $now = date('Y-m-d H:i:s');
    $rows = db_all("SELECT * FROM promotions WHERE type = ? AND active = 1
                    AND (starts_at IS NULL OR starts_at = '' OR starts_at <= ?)
                    AND (expires_at IS NULL OR expires_at = '' OR expires_at >= ?)", [$type, $now, $now]);
    return $rows;
}
function shipping_zone_for($country) {
    $country = trim((string)$country);
    $zones = db_all("SELECT * FROM shipping_zones ORDER BY sort ASC, id ASC");
    $fallback = null;
    foreach ($zones as $z) {
        $list = array_map('trim', explode(',', (string)$z['countries']));
        if (in_array('*', $list, true)) { $fallback = $z; continue; }
        foreach ($list as $c) {
            if ($c !== '' && strcasecmp($c, $country) === 0) return $z;
        }
    }
    return $fallback;
}
function cart_weight($items) {
    $w = 0;
    foreach ($items as $i) {
        $unit = $i['variant'] ? (float)($i['variant']['weight'] ?? 0) : (float)($i['product']['weight'] ?? 0);
        $w += $unit * $i['qty'];
    }
    return round($w, 3);
}
function promo_scope_subtotal($promo, $items, $subtotal) {
    $scope = $promo['scope_type'] ?? 'all';
    $ids = array_filter(array_map('intval', explode(',', (string)($promo['scope_ids'] ?? ''))));
    $exclude = array_filter(array_map('intval', explode(',', (string)($promo['exclude_ids'] ?? ''))));
    $sum = 0; $qty = 0;
    foreach ($items as $i) {
        $pid = (int)$i['product']['id'];
        if (in_array($pid, $exclude, true)) continue;
        if ($scope === 'products' && !in_array($pid, $ids, true)) continue;
        if ($scope === 'collections') {
            $inCol = false;
            foreach ($ids as $cid) {
                $col = db_one("SELECT * FROM collections WHERE id = ?", [$cid]);
                if (!$col) continue;
                foreach (collection_products($col) as $cp) if ((int)$cp['id'] === $pid) { $inCol = true; break; }
                if ($inCol) break;
            }
            if (!$inCol) continue;
        }
        $sum += $i['line_total']; $qty += $i['qty'];
    }
    return [round($sum, 2), $qty];
}
function promo_usage_ok($promo, $opts) {
    if (!empty($promo['total_limit']) && (int)($promo['usage_count'] ?? 0) >= (int)$promo['total_limit']) return false;
    if (!empty($promo['per_user_limit'])) {
        $email = strtolower(trim($opts['email'] ?? ''));
        $customerId = $opts['customer_id'] ?? ($_SESSION['customer_id'] ?? null);
        $used = 0;
        if ($email !== '') {
            $r = db_one("SELECT COUNT(*) c FROM promotion_uses WHERE promotion_id = ? AND LOWER(email) = ?", [$promo['id'], $email]);
            $used = (int)$r['c'];
        } elseif ($customerId) {
            $r = db_one("SELECT COUNT(*) c FROM promotion_uses WHERE promotion_id = ? AND customer_id = ?", [$promo['id'], $customerId]);
            $used = (int)$r['c'];
        }
        if ($used >= (int)$promo['per_user_limit']) return false;
    }
    return true;
}

// v1.3.2：满减 7 种类型。promo_kind 为空时按旧 value_type 推导（兼容旧活动）。
function promo_kind_of($p) {
    $k = trim((string)($p['promo_kind'] ?? ''));
    if ($k !== '') return $k;
    if (($p['type'] ?? '') === 'shipping_discount') {
        return ($p['value_type'] ?? '') === 'free_shipping' ? 'ship_free'
            : ((($p['value_type'] ?? '') === 'percent') ? 'ship_percent' : 'ship_fixed');
    }
    if (!empty($p['qty_threshold'])) return ($p['value_type'] ?? '') === 'percent' ? 'qty_percent' : 'qty_fixed';
    return ($p['value_type'] ?? '') === 'percent' ? 'amount_percent' : 'amount_fixed';
}
function promo_kind_labels() {
    return [
        'amount_fixed' => '满额减元', 'amount_percent' => '满额打折',
        'qty_fixed' => '满件减元', 'qty_percent' => '满件打折',
        'nth_item' => '第X件Y折', 'qty_fixed_price' => '满件一口价',
        'amount_free_item' => '满X免Y',
        'ship_fixed' => '运费减元', 'ship_percent' => '运费打折', 'ship_free' => '免运费',
    ];
}
// 适用范围内商品：[金额, 件数, 单价数组(降序)]
function promo_scope_items($promo, $items) {
    list($sum, $qty) = promo_scope_subtotal($promo, $items, 0);
    $scope = $promo['scope_type'] ?? 'all';
    $ids = array_filter(array_map('intval', explode(',', (string)($promo['scope_ids'] ?? ''))));
    $exclude = array_filter(array_map('intval', explode(',', (string)($promo['exclude_ids'] ?? ''))));
    $units = [];
    foreach ($items as $i) {
        $pid = (int)$i['product']['id'];
        if (in_array($pid, $exclude, true)) continue;
        if ($scope === 'products' && !in_array($pid, $ids, true)) continue;
        if ($scope === 'collections') {
            $inCol = false;
            foreach ($ids as $cid) {
                $col = db_one("SELECT * FROM collections WHERE id = ?", [$cid]);
                if (!$col) continue;
                foreach (collection_products($col) as $cp) if ((int)$cp['id'] === $pid) { $inCol = true; break; }
                if ($inCol) break;
            }
            if (!$inCol) continue;
        }
        for ($n = 0; $n < (int)$i['qty']; $n++) $units[] = (float)$i['price'];
    }
    rsort($units);
    return [$sum, $qty, $units];
}
// 单档优惠计算。$tier: threshold(金额门槛或件数/第X件), value, uncapped
function promo_tier_discount($kind, $tier, $scopeSum, $scopeQty, $units) {
    $thr = (float)($tier['threshold'] ?? 0);
    $val = (float)($tier['value'] ?? 0);
    $uncapped = !empty($tier['uncapped']);
    if ($scopeSum <= 0 || $scopeQty <= 0) return 0;
    switch ($kind) {
        case 'amount_fixed':
            if ($thr <= 0 || $scopeSum < $thr) return 0;
            return round($val * ($uncapped ? floor($scopeSum / $thr) : 1), 2);
        case 'amount_percent':
            if ($thr > 0 && $scopeSum < $thr) return 0;
            return round($scopeSum * min(100, max(0, $val)) / 100, 2);
        case 'qty_fixed':
            $q = (int)$thr;
            if ($q <= 0 || $scopeQty < $q) return 0;
            return round($val * ($uncapped ? floor($scopeQty / $q) : 1), 2);
        case 'qty_percent':
            $q = (int)$thr;
            if ($q <= 0 || $scopeQty < $q) return 0;
            return round($scopeSum * min(100, max(0, $val)) / 100, 2);
        case 'nth_item': // 第 X 件 Y 折（val=折数，如 5 = 五折；按单价降序每组第 X 件）
            $x = (int)$thr;
            if ($x < 2 || $scopeQty < $x || $val <= 0 || $val >= 10) return 0;
            $d = 0;
            for ($i = $x - 1; $i < count($units); $i += $x) {
                $d += $units[$i] * (1 - $val / 10);
                if (!$uncapped) break;
            }
            return round($d, 2);
        case 'qty_fixed_price': // 满 X 件一口价 val 元（按单价降序分组）
            $x = (int)$thr;
            if ($x <= 0 || $scopeQty < $x || $val < 0) return 0;
            $d = 0; $groups = $uncapped ? (int)floor($scopeQty / $x) : 1;
            for ($g = 0; $g < $groups; $g++) {
                $groupSum = array_sum(array_slice($units, $g * $x, $x));
                if ($groupSum > $val) $d += $groupSum - $val;
            }
            return round($d, 2);
        case 'amount_free_item': // 满 X 元免 Y 件（免最便宜的 Y 件）
            $y = (int)$val;
            if ($thr <= 0 || $scopeSum < $thr || $y <= 0) return 0;
            $free = $y * ($uncapped ? (int)floor($scopeSum / $thr) : 1);
            $free = min($free, $scopeQty);
            $asc = $units; sort($asc);
            return round(array_sum(array_slice($asc, 0, $free)), 2);
    }
    return 0;
}
function promo_discount_for($p, $items) {
    list($scopeSum, $scopeQty, $units) = promo_scope_items($p, $items);
    if ($scopeSum <= 0) return 0;
    $kind = promo_kind_of($p);
    $tiers = json_decode($p['tiers'] ?? '', true);
    $d = 0;
    if (is_array($tiers) && $tiers) {
        foreach ($tiers as $t) {
            // 旧阶梯格式 {threshold,qty,value_type,value} 兼容转换
            if (!isset($t['kind']) && isset($t['qty']) && (int)$t['qty'] > 0 && (float)($t['threshold'] ?? 0) <= 0) {
                $t = ['threshold' => (int)$t['qty'], 'value' => (float)($t['value'] ?? 0), 'uncapped' => !empty($t['uncapped'])];
                $k = (($t['value_type'] ?? 'fixed') === 'percent') ? 'qty_percent' : 'qty_fixed';
                $d = max($d, promo_tier_discount($k, $t, $scopeSum, $scopeQty, $units));
                continue;
            }
            if (!isset($t['uncapped'])) $t['uncapped'] = !empty($p['uncapped']) ? 1 : 0;
            $d = max($d, promo_tier_discount($kind, $t, $scopeSum, $scopeQty, $units));
        }
    } else {
        $qtyKinds = ['qty_fixed', 'qty_percent', 'nth_item', 'qty_fixed_price'];
        $thr = in_array($kind, $qtyKinds, true)
            ? (float)(!empty($p['qty_threshold']) ? $p['qty_threshold'] : $p['threshold'])
            : (float)$p['threshold'];
        $d = promo_tier_discount($kind, ['threshold' => $thr, 'value' => (float)$p['value'], 'uncapped' => !empty($p['uncapped'])], $scopeSum, $scopeQty, $units);
    }
    return min(round($d, 2), $scopeSum);
}

// 赠品：满额自动赠送的商品（结账/购物车抽屉/购物车页共用同一口径）
function gift_product_for_subtotal($subtotal) {
    if (!plugin_on('gift')) return null;
    $cfg = plugin_config('gift');
    $thr = (float)($cfg['threshold'] ?? 0);
    $gid = (int)($cfg['product_id'] ?? 0);
    if (!$gid || $thr <= 0 || $subtotal < $thr) return null;
    return db_one("SELECT * FROM products WHERE id = ? AND status = 'active'", [$gid]) ?: null;
}
// 礼盒氛围徽章（inline SVG，不遮挡商品图）：$label 前台英文 Free gift / 后台中文赠品
function gift_badge_html($label = 'Free gift') {
    $svg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M5 12v8a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-8"/>'
        . '<path d="M12 8v13"/><path d="M12 8s-4.5.2-4.5-2.3C7.5 3.9 9.6 3 10.8 4 12 5 12 8 12 8z"/>'
        . '<path d="M12 8s4.5.2 4.5-2.3C16.5 3.9 14.4 3 13.2 4 12 5 12 8 12 8z"/></svg>';
    return '<span class="gift-badge">' . $svg . e($label) . '</span>';
}
function calc_checkout($items, $opts = []) {
    $subtotal = cart_subtotal($items);
    $totalQty = 0;
    foreach ($items as $i) $totalQty += $i['qty'];
    $country = trim($opts['country'] ?? '');
    $postcode = trim($opts['postcode'] ?? '');
    $method = ($opts['shipping_method'] ?? 'standard') === 'express' ? 'express' : 'standard';
    // 优惠码
    $opts['items'] = $items;
    list($couponDiscount, $couponError, $couponRow) = coupon_discount($opts['coupon'] ?? '', $subtotal, $opts);
    if ($couponError) { $couponDiscount = 0; $couponRow = null; }
    $couponFreeShipping = $couponRow && ($couponRow['type'] ?? '') === 'free_shipping';
    // 满减活动（7 种类型/阶梯/范围/排除/限用，多活动取最优一档）
    $promoDiscount = 0; $promoName = ''; $promoId = null;
    foreach (active_promotions('full_reduction') as $p) {
        if (!promo_usage_ok($p, $opts)) continue;
        $d = promo_discount_for($p, $items);
        if ($d > $promoDiscount) { $promoDiscount = $d; $promoName = $p['name']; $promoId = (int)$p['id']; }
    }
    // 优惠码与满减叠加策略：stack=叠加 / replace=优惠码替换满减 / none=不叠加取优惠大者
    $stackStrategy = $couponRow ? ($couponRow['stack_strategy'] ?? 'none') : 'none';
    if ($couponRow && $promoDiscount > 0 && $couponDiscount > 0) {
        if ($stackStrategy === 'replace') { $promoDiscount = 0; $promoName = ''; $promoId = null; }
        elseif ($stackStrategy !== 'stack') {
            if ($couponDiscount >= $promoDiscount) { $promoDiscount = 0; $promoName = ''; $promoId = null; }
            else { $couponDiscount = 0; }
        }
    }
    // 捆绑组合模块
    $bundleDiscount = 0;
    if (plugin_on('bundle')) {
        $cfg = plugin_config('bundle');
        $a = (int)($cfg['product_a'] ?? 0); $b = (int)($cfg['product_b'] ?? 0);
        if ($a && $b) {
            $hasA = false; $hasB = false;
            foreach ($items as $i) {
                if ((int)$i['product']['id'] === $a) $hasA = true;
                if ((int)$i['product']['id'] === $b) $hasB = true;
            }
            if ($hasA && $hasB) $bundleDiscount = min((float)($cfg['discount'] ?? 0), $subtotal);
        }
    }
    $promoDiscount = min($promoDiscount, max(0, $subtotal - $couponDiscount - $bundleDiscount));
    // 积分抵扣（登录顾客）
    $pointsDiscount = 0; $pointsUsed = 0;
    $customerId = $opts['customer_id'] ?? ($_SESSION['customer_id'] ?? null);
    $wantPoints = (int)($opts['points'] ?? 0);
    if ($wantPoints > 0 && $customerId && setting('points_enabled', '1') === '1') {
        $cust = db_one("SELECT points FROM customers WHERE id = ?", [$customerId]);
        $balance = $cust ? (int)$cust['points'] : 0;
        $rate = max(1, (float)setting('points_redeem_rate', 100)); // 多少积分 = 1 元
        $maxPct = max(0, min(100, (float)setting('points_redeem_max_pct', 30)));
        $maxByPct = floor($subtotal * $maxPct / 100 * $rate);
        $pointsUsed = max(0, min($wantPoints, $balance, (int)$maxByPct));
        $pointsDiscount = round($pointsUsed / $rate, 2);
    }
    $afterDiscount = round(max(0, $subtotal - $couponDiscount - $promoDiscount - $bundleDiscount - $pointsDiscount), 2);
    // 运费：分区（邮编/标签限定）+ 重量阶梯 + 按件数 + 附加费 + 免邮门槛
    $zone = shipping_zone_for($country);
    if ($zone && trim((string)($zone['postcodes'] ?? '')) !== '' && $postcode !== '') {
        $prefixes = array_filter(array_map('trim', explode(',', $zone['postcodes'])));
        $match = false;
        foreach ($prefixes as $pre) if (strpos($postcode, $pre) === 0) { $match = true; break; }
        if (!$match) {
            // 邮编不在该区：尝试找其他区，否则用默认区
            $alt = null;
            foreach (db_all("SELECT * FROM shipping_zones ORDER BY sort ASC, id ASC") as $z) {
                if ((int)$z['id'] === (int)$zone['id']) continue;
                $list = array_map('trim', explode(',', (string)$z['countries']));
                $countryOk = in_array('*', $list, true);
                foreach ($list as $c) if ($c !== '' && strcasecmp($c, $country) === 0) $countryOk = true;
                if (!$countryOk) continue;
                $pres = array_filter(array_map('trim', explode(',', (string)($z['postcodes'] ?? ''))));
                if (!$pres) { $alt = $alt ?: $z; continue; }
                foreach ($pres as $pre) if (strpos($postcode, $pre) === 0) { $alt = $z; break 2; }
            }
            if ($alt) $zone = $alt;
        }
    }
    $weight = cart_weight($items);
    $tagLimitedOut = false;
    if ($zone) {
        $std = (float)$zone['standard_fee']; $exp = (float)$zone['express_fee']; $freeThr = (float)$zone['free_threshold'];
        $tiers = json_decode($zone['weight_tiers'] ?? '', true);
        if (is_array($tiers) && $weight > 0) {
            foreach ($tiers as $t) {
                if (isset($t['max_kg'], $t['fee']) && $weight <= (float)$t['max_kg']) { $std = (float)$t['fee']; break; }
            }
        }
        if (!empty($zone['per_item_fee'])) { $std += (float)$zone['per_item_fee'] * $totalQty; $exp += (float)$zone['per_item_fee'] * $totalQty; }
        if (!empty($zone['surcharge'])) { $std += (float)$zone['surcharge']; $exp += (float)$zone['surcharge']; }
        if (trim((string)($zone['tag_limit'] ?? '')) !== '') {
            $needTag = trim($zone['tag_limit']);
            $hasTag = false;
            foreach ($items as $i) {
                foreach (product_tags_list($i['product']['id']) as $t) {
                    if (strcasecmp($t['slug'], $needTag) === 0 || strcasecmp($t['name'], $needTag) === 0) $hasTag = true;
                }
            }
            if (!$hasTag) $tagLimitedOut = true;
        }
    } else {
        $std = (float)setting('shipping_fee', 0); $exp = (float)setting('express_fee', 0);
        $freeThr = (float)setting('free_shipping_threshold', 0);
    }
    $eta = trim((string)($zone['eta_text'] ?? ''));
    $shippingOptions = [
        'standard' => ['label' => 'Standard shipping' . ($eta ? ' (' . $eta . ')' : ' (5–10 business days)'), 'fee' => round($std, 2)],
        'express'  => ['label' => 'Express shipping (2–5 business days)', 'fee' => round($exp, 2)],
    ];
    if ($freeThr > 0 && $afterDiscount >= $freeThr) $shippingOptions['standard']['fee'] = 0;
    $shippingBase = $shippingOptions[$method]['fee'];
    // 运费折扣活动（国家/商品/件数限定）+ 免运费优惠码
    $shippingDiscount = 0; $shippingPromoName = ''; $shippingPromoId = null;
    if ($couponFreeShipping) { $shippingDiscount = $shippingBase; $shippingPromoName = 'Discount code free shipping'; }
    foreach (active_promotions('shipping_discount') as $p) {
        if (!promo_usage_ok($p, $opts)) continue;
        // 仅会员日：每月 member_day 号生效
        if (!empty($p['member_day_only']) && (int)date('j') !== max(1, min(31, (int)($p['member_day'] ?? 1)))) continue;
        if (trim((string)($p['countries'] ?? '')) !== '') {
            $list = array_map('trim', explode(',', $p['countries']));
            $ok = in_array('*', $list, true);
            foreach ($list as $c) if ($c !== '' && strcasecmp($c, $country) === 0) $ok = true;
            if (!$ok) continue;
        }
        list($scopeSum, $scopeQty) = promo_scope_subtotal($p, $items, $subtotal);
        if ($scopeSum <= 0) continue;
        // 订单限制：金额 / 件数 / 无限制（旧 threshold/qty_threshold 兼容）
        $limitType = $p['ship_limit_type'] ?? 'none';
        $limitVal = (float)($p['ship_limit_value'] ?? 0);
        if ($limitType === 'amount' && $scopeSum < $limitVal) continue;
        if ($limitType === 'qty' && $scopeQty < (int)$limitVal) continue;
        if ($limitType === 'none' || $limitType === '' || $limitType === null) {
            if (!empty($p['qty_threshold']) && $scopeQty < (int)$p['qty_threshold']) continue;
            if ($scopeSum < (float)$p['threshold']) continue;
        }
        $kind = promo_kind_of($p);
        $tiers = json_decode($p['tiers'] ?? '', true);
        $d = 0;
        if (is_array($tiers) && $tiers) {
            // 限时阶梯：按订单金额取满足的最高档
            foreach ($tiers as $t) {
                if ($scopeSum < (float)($t['threshold'] ?? 0)) continue;
                $td = $kind === 'ship_free' ? $shippingBase
                    : ($kind === 'ship_percent' ? round($shippingBase * (float)($t['value'] ?? 0) / 100, 2)
                    : min((float)($t['value'] ?? 0), $shippingBase));
                if ($td > $d) $d = $td;
            }
        } else {
            if ($kind === 'ship_free') $d = $shippingBase;
            elseif ($kind === 'ship_percent') $d = round($shippingBase * (float)$p['value'] / 100, 2);
            else $d = min((float)$p['value'], $shippingBase);
        }
        if ($d > $shippingDiscount) { $shippingDiscount = $d; $shippingPromoName = $p['name']; $shippingPromoId = (int)$p['id']; }
    }
    $shipping = round(max(0, $shippingBase - $shippingDiscount), 2);
    // 税费（阶梯税率 + 运费计税 + 含税开关）
    $taxRate = 0; $taxAmount = 0; $taxIncluded = setting('tax_included', '0') === '1';
    $taxRow = null;
    if ($country !== '') {
        $taxRow = db_one("SELECT * FROM tax_rates WHERE active = 1 AND LOWER(country) = LOWER(?) LIMIT 1", [$country]);
        if ($taxRow) {
            $taxRate = (float)$taxRow['rate'];
            $tiers = json_decode($taxRow['tiers'] ?? '', true);
            if (is_array($tiers) && $tiers) {
                foreach ($tiers as $t) {
                    $min = (float)($t['min'] ?? 0); $max = (float)($t['max'] ?? 0);
                    if ($afterDiscount >= $min && ($max <= 0 || $afterDiscount <= $max)) { $taxRate = (float)($t['rate'] ?? $taxRate); break; }
                }
            }
        }
    }
    $taxBase = $afterDiscount + (($taxRow && !empty($taxRow['shipping_taxable'])) ? $shipping : 0);
    if ($taxRate > 0) {
        $taxAmount = $taxIncluded
            ? round($taxBase - $taxBase / max(0.0001, 1 + $taxRate / 100), 2)
            : round($taxBase * $taxRate / 100, 2);
    }
    $codFee = 0; $codError = null; // v1.2 不做 COD，保留返回键兼容旧模板
    // 小费
    $tipPct = (float)($opts['tip_pct'] ?? 0);
    $tip = (setting('habit_tip', '0') === '1' && $tipPct > 0) ? round($subtotal * $tipPct / 100, 2) : 0;
    $total = round($afterDiscount + $shipping + ($taxIncluded ? 0 : $taxAmount) + $tip, 2);
    // 赠品插件
    $gift = gift_product_for_subtotal($subtotal);
    return [
        'subtotal' => $subtotal, 'coupon_discount' => round($couponDiscount, 2), 'coupon_error' => $couponError,
        'coupon_free_shipping' => $couponFreeShipping,
        'promo_discount' => round($promoDiscount, 2), 'promo_name' => $promoName, 'promo_id' => $promoId,
        'bundle_discount' => round($bundleDiscount, 2),
        'points_discount' => round($pointsDiscount, 2), 'points_used' => $pointsUsed,
        'after_discount' => $afterDiscount, 'shipping_options' => $shippingOptions, 'shipping_method' => $method,
        'shipping_base' => $shippingBase, 'shipping_discount' => round($shippingDiscount, 2),
        'shipping_promo_name' => $shippingPromoName, 'shipping_promo_id' => $shippingPromoId, 'shipping' => $shipping,
        'tax_rate' => $taxRate, 'tax_amount' => $taxAmount, 'tax_included' => $taxIncluded,
        'tax_id' => ($taxRow && !empty($taxRow['show_tax_id'])) ? ($taxRow['tax_id'] ?? '') : '',
        'tip' => $tip, 'tip_pct' => $tipPct, 'cod_fee' => round($codFee, 2), 'cod_error' => $codError,
        'total' => $total, 'weight' => $weight, 'total_qty' => $totalQty,
        'zone_name' => $zone['name'] ?? '', 'gift' => $gift, 'tag_limited_out' => $tagLimitedOut,
    ];
}
// ---------- 专辑 / 标签 / 评论 / 收藏 ----------
function collection_products($collection) {
    if (($collection['mode'] ?? 'manual') === 'auto') {
        $type = $collection['rule_type'] ?? '';
        $val = trim($collection['rule_value'] ?? '');
        if ($type === 'category') {
            $cat = db_one("SELECT * FROM categories WHERE slug = ?", [$val]);
            if (!$cat) return [];
            $ids = function_exists('category_descendant_ids') ? category_descendant_ids((int)$cat['id']) : [(int)$cat['id']];
            return db_all("SELECT * FROM products WHERE status = 'active' AND category_id IN (" . implode(',', array_map('intval', $ids)) . ")
                           ORDER BY sort_order ASC, id ASC");
        }
        if ($type === 'tag') {
            return db_all("SELECT p.* FROM products p JOIN product_tags pt ON pt.product_id = p.id
                           JOIN tags t ON t.id = pt.tag_id WHERE p.status = 'active' AND t.slug = ? ORDER BY p.id ASC", [$val]);
        }
        if ($type === 'price_max') {
            return db_all("SELECT * FROM products WHERE status = 'active' AND price <= ? ORDER BY price ASC", [(float)$val]);
        }
        if ($type === 'price_min') {
            return db_all("SELECT * FROM products WHERE status = 'active' AND price >= ? ORDER BY price ASC", [(float)$val]);
        }
        if ($type === 'featured') {
            return db_all("SELECT * FROM products WHERE status = 'active' AND featured = 1 ORDER BY id ASC");
        }
        return [];
    }
    return db_all("SELECT p.* FROM collection_products cp JOIN products p ON p.id = cp.product_id
                   WHERE cp.collection_id = ? AND p.status = 'active' ORDER BY cp.sort ASC, cp.id ASC", [$collection['id']]);
}
function product_tags_list($productId) {
    return db_all("SELECT t.* FROM product_tags pt JOIN tags t ON t.id = pt.tag_id WHERE pt.product_id = ? ORDER BY t.name", [$productId]);
}
function sync_product_tags($productId, $namesCsv) {
    db_exec("DELETE FROM product_tags WHERE product_id = ?", [$productId]);
    $names = [];
    foreach (explode(',', (string)$namesCsv) as $n) {
        $slugCheck = slugify(trim($n));
        if (trim($n) !== '' && in_array($slugCheck, $names, true)) continue;
        $n = trim($n);
        if ($n === '') continue;
        $slug = slugify($n);
        $tag = db_one("SELECT * FROM tags WHERE slug = ?", [$slug]);
        if (!$tag) {
            db_exec("INSERT INTO tags (name, slug) VALUES (?, ?)", [$n, $slug]);
            global $DB;
            $tag = ['id' => $DB->lastInsertId()];
        }
        db_exec("INSERT INTO product_tags (product_id, tag_id) VALUES (?, ?)", [$productId, $tag['id']]);
        $names[] = $slug;
    }
    db_exec("UPDATE products SET tags = ? WHERE id = ?", [implode(',', $names), $productId]);
    return implode(',', $names);
}
function review_stats($productId) {
    $r = db_one("SELECT COUNT(*) c, COALESCE(AVG(rating),0) a FROM reviews WHERE product_id = ? AND status = 'approved'", [$productId]);
    return ['count' => (int)$r['c'], 'avg' => round((float)$r['a'], 1)];
}
function stars_html($avg) {
    $full = (int)round($avg);
    return str_repeat('★', max(0, min(5, $full))) . str_repeat('☆', max(0, 5 - $full));
}
function is_favorite($productId) {
    if (!empty($_SESSION['customer_id'])) {
        return (bool)db_one("SELECT id FROM favorites WHERE customer_id = ? AND product_id = ?", [$_SESSION['customer_id'], $productId]);
    }
    return false;
}

// ---------- 菜单 ----------
function menu_link_url($item) {
    switch ($item['link_type']) {
        case 'home': return url('');
        case 'products': return url('products');
        case 'category': return url('products?category=' . urlencode($item['link_value']));
        case 'collection': return url('collections/' . $item['link_value']);
        case 'product': return url('product/' . $item['link_value']);
        case 'page': return url('page/' . $item['link_value']);
        case 'blog': return url('blog');
        case 'blog_post': return url('blog/' . $item['link_value']);
        case 'topic': return url('topics/' . $item['link_value']);
        case 'custom': return $item['link_value'] ?: '#';
        default: return '#';
    }
}
function menu_items_tree($location) {
    $menu = db_one("SELECT * FROM menus WHERE location = ?", [$location]);
    if (!$menu) return [];
    $rows = db_all("SELECT * FROM menu_items WHERE menu_id = ? ORDER BY sort ASC, id ASC", [$menu['id']]);
    $tree = [];
    foreach ($rows as $r) if ((int)$r['parent_id'] === 0) { $r['children'] = []; $tree[$r['id']] = $r; }
    foreach ($rows as $r) {
        if ((int)$r['parent_id'] !== 0 && isset($tree[$r['parent_id']])) $tree[$r['parent_id']]['children'][] = $r;
    }
    return array_values($tree);
}

// ---------- 积分 / 等级 ----------
function customer_level($spent) {
    if ($spent >= (float)setting('level_vip', 1000)) return 'VIP';
    if ($spent >= (float)setting('level_gold', 500)) return 'Gold';
    if ($spent >= (float)setting('level_silver', 200)) return 'Silver';
    return 'Member';
}
function award_points($customerId, $change, $reason, $orderId = null) {
    if (!$customerId || $change === 0) return;
    $c = db_one("SELECT points FROM customers WHERE id = ?", [$customerId]);
    if (!$c) return;
    $oldBalance = (int)$c['points'];
    $balance = max(0, $oldBalance + (int)$change);
    $actual = $balance - $oldBalance;
    db_exec("UPDATE customers SET points = ? WHERE id = ?", [$balance, $customerId]);
    $expiresAt = null;
    if ($actual > 0 && (int)setting('points_expiry_days', 0) > 0) {
        $expiresAt = date('Y-m-d H:i:s', time() + (int)setting('points_expiry_days', 0) * 86400);
    }
    try {
        db_exec("INSERT INTO points_log (customer_id, change_points, balance, reason, order_id, expires_at) VALUES (?, ?, ?, ?, ?, ?)",
            [$customerId, $actual, $balance, $reason, $orderId, $expiresAt]);
    } catch (Throwable $ex) {
        db_exec("INSERT INTO points_log (customer_id, change_points, balance, reason, order_id) VALUES (?, ?, ?, ?, ?)",
            [$customerId, $actual, $balance, $reason, $orderId]);
    }
    // 积分批次：正积分建批次，负积分按最早到期优先消耗，供过期清理准确扣减
    try {
        global $DB;
        if ($actual > 0) {
            db_exec("INSERT INTO points_lots (customer_id, remaining, expires_at, source_log_id) VALUES (?, ?, ?, ?)",
                [$customerId, $actual, $expiresAt, $DB->lastInsertId()]);
        } elseif ($actual < 0) {
            $need = -$actual;
            $lots = db_all("SELECT * FROM points_lots WHERE customer_id = ? AND remaining > 0
                            ORDER BY (expires_at IS NULL) ASC, expires_at ASC, id ASC", [$customerId]);
            foreach ($lots as $lot) {
                if ($need <= 0) break;
                $take = min($need, (int)$lot['remaining']);
                db_exec("UPDATE points_lots SET remaining = remaining - ? WHERE id = ?", [$take, $lot['id']]);
                $need -= $take;
            }
        }
    } catch (Throwable $ex) { /* 旧库未迁移时不阻断积分 */ }
}
function expire_customer_points($customerId) {
    if (!$customerId) return 0;
    try {
        $lots = db_all("SELECT * FROM points_lots WHERE customer_id = ? AND remaining > 0
                        AND expires_at IS NOT NULL AND expires_at <= ?", [$customerId, date('Y-m-d H:i:s')]);
    } catch (Throwable $ex) { return 0; }
    if (!$lots) return 0;
    $sum = 0;
    foreach ($lots as $lot) { $sum += (int)$lot['remaining']; db_exec("UPDATE points_lots SET remaining = 0 WHERE id = ?", [$lot['id']]); }
    $c = db_one("SELECT points FROM customers WHERE id = ?", [$customerId]);
    if (!$c) return 0;
    $deduct = min($sum, (int)$c['points']);
    if ($deduct > 0) {
        $balance = (int)$c['points'] - $deduct;
        db_exec("UPDATE customers SET points = ? WHERE id = ?", [$balance, $customerId]);
        try {
            db_exec("INSERT INTO points_log (customer_id, change_points, balance, reason, order_id, expires_at) VALUES (?, ?, ?, 'Points expired', NULL, NULL)",
                [$customerId, -$deduct, $balance]);
        } catch (Throwable $ex) {
            db_exec("INSERT INTO points_log (customer_id, change_points, balance, reason, order_id) VALUES (?, ?, ?, 'Points expired', NULL)",
                [$customerId, -$deduct, $balance]);
        }
    }
    return $deduct;
}

// ---------- 后台权限 / 日志 / 任务 ----------
function adm_greeting_name() {
    $id = (int)($_SESSION['admin_id'] ?? 0);
    if ($id) {
        try { $a = db_one("SELECT username, name, display_title, role FROM admins WHERE id = ?", [$id]); } catch (Throwable $ex) { $a = null; }
        if ($a) {
            if (!empty($a['display_title'])) return $a['display_title'];
            if (!empty($a['name'])) return $a['name'];
            if (($a['role'] ?? '') === 'super') return setting('boss_title', '董事长') ?: '董事长';
            return $a['username'];
        }
    }
    return setting('boss_title', '董事长') ?: '董事长';
}
function adm_is_super() { return ($_SESSION['admin_role'] ?? 'super') === 'super'; }
function adm_can($key) {
    if (function_exists('adm_can_action')) return adm_can_action($key, 'view');
    if (adm_is_super()) return true;
    $perms = $_SESSION['admin_perms'] ?? [];
    return in_array($key, $perms, true) || in_array('*', $perms, true);
}
function adm_require_perm($key, $action = null) {
    adm_require_login();
    if ($action === null) {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $posted = (string)($_POST['action'] ?? '');
            $action = (strpos($posted, 'delete') !== false || $posted === 'remove') ? 'delete' : 'edit';
        } else $action = 'view';
    }
    $allowed = function_exists('adm_can_action') ? adm_can_action($key, $action) : adm_can($key);
    if (!$allowed) {
        http_response_code(403);
        adm_header('无权限');
        echo '<section class="adm-box"><p>你的账号（角色：' . e($_SESSION['admin_role'] ?? '') . '）没有访问该模块的权限，请联系超级管理员在「员工管理」里调整。</p></section>';
        adm_footer();
        exit;
    }
}
function adm_log($module, $action) {
    try {
        db_exec("INSERT INTO admin_logs (admin_id, admin_name, module, action, ip) VALUES (?, ?, ?, ?, ?)",
            [$_SESSION['admin_id'] ?? null, $_SESSION['admin_name'] ?? '', $module, $action, $_SERVER['REMOTE_ADDR'] ?? '']);
    } catch (Throwable $ex) {}
}
function adm_task($type, $title, $detail = '', $status = 'done') {
    try {
        db_exec("INSERT INTO tasks (type, title, status, detail, finished_at) VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP)",
            [$type, $title, $status, $detail]);
    } catch (Throwable $ex) {}
}

// ---------- CSV ----------
function csv_download($filename, $rows) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo "\xEF\xBB\xBF"; // Excel 中文 BOM
    $out = fopen('php://output', 'w');
    foreach ($rows as $r) fputcsv($out, $r);
    fclose($out);
    exit;
}

// ---------- 前台插件/像素输出（header/footer 调用） ----------
function pixel_head_html() {
    $h = '';
    $ga4 = trim(setting('pixel_ga4'));
    $gtm = trim(setting('pixel_gtm'));
    $meta = trim(setting('pixel_meta'));
    $tiktok = trim(setting('pixel_tiktok'));
    $gads = trim(setting('pixel_google_ads'));
    if ($gtm) $h .= "<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s);j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer'," . json_encode($gtm) . ");</script>";
    if ($ga4 || $gads) {
        $first = $ga4 ?: $gads;
        $h .= '<script async src="https://www.googletagmanager.com/gtag/js?id=' . e($first) . '"></script>'
            . '<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag("js",new Date());';
        if ($ga4) $h .= 'gtag("config",' . json_encode($ga4) . ');';
        if ($gads) $h .= 'gtag("config",' . json_encode($gads) . ');';
        $h .= '</script>';
    }
    if ($meta) {
        $h .= "<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');"
            . 'fbq("init",' . json_encode($meta) . ');fbq("track","PageView");</script>';
    }
    if ($tiktok) {
        $h .= "<script>!function(w,d,t){w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];ttq.methods=[\"page\",\"track\",\"identify\",\"instances\",\"debug\",\"on\",\"off\",\"once\",\"ready\",\"alias\",\"group\",\"enableCookie\",\"disableCookie\"];ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);ttq.instance=function(t){for(var e=ttq._i[t]||[],n=0;n<ttq.methods.length;n++)ttq.setAndDefer(e,ttq.methods[n]);return e};ttq.load=function(e){var i=document.createElement(\"script\");i.async=!0;i.src=\"https://analytics.tiktok.com/i18n/pixel/events.js?sdkid=\"+e+\"&lib=ttq\";document.head.appendChild(i)};ttq.load(" . json_encode($tiktok) . ");ttq.page();}(window,document,'ttq');</script>";
    }
    $snap = trim(setting('pixel_snapchat'));
    if ($snap) $h .= "<script>!function(e,t,n){if(e.snaptr)return;var a=e.snaptr=function(){a.handleRequest?a.handleRequest.apply(a,arguments):a.queue.push(arguments)};a.queue=[];var s='script',r=t.createElement(s);r.async=!0;r.src=n;var u=t.getElementsByTagName(s)[0];u.parentNode.insertBefore(r,u);}(window,document,'https://sc-static.net/scevent.min.js');"
        . 'snaptr("init",' . json_encode($snap) . ');snaptr("track","PAGE_VIEW");</script>';
    $pinterest = trim(setting('pixel_pinterest'));
    if ($pinterest) $h .= "<script>!function(e){if(!window.pintrk){window.pintrk=function(){window.pintrk.queue.push(Array.prototype.slice.call(arguments))};var n=window.pintrk;n.queue=[],n.version='3.0';var t=document.createElement('script');t.async=!0,t.src=e;var r=document.getElementsByTagName('script')[0];r.parentNode.insertBefore(t,r)}}('https://s.pinimg.com/ct/core.js');"
        . 'pintrk("load",' . json_encode($pinterest) . ');pintrk("page");</script>';
    $twitter = trim(setting('pixel_twitter'));
    if ($twitter) $h .= "<script>!function(e,t,n,s,u,a){e.twq||(s=e.twq=function(){s.exe?s.exe.apply(s,arguments):s.queue.push(arguments);},s.version='1.1',s.queue=[],u=t.createElement(n),u.async=!0,u.src='https://static.ads-twitter.com/uwt.js',a=t.getElementsByTagName(n)[0],a.parentNode.insertBefore(u,a))}(window,document,'script');"
        . 'twq("config",' . json_encode($twitter) . ');</script>';
    $bing = trim(setting('pixel_bing'));
    if ($bing) $h .= '<script>(function(w,d,t,r,u){var f,n,i;w[u]=w[u]||[],f=function(){var o={ti:' . json_encode($bing) . '};o.q=w[u],w[u]=new UET(o),w[u].push("pageLoad")},n=d.createElement(t),n.src=r,n.async=1,n.onload=n.onreadystatechange=function(){var s=this.readyState;s&&s!=="loaded"&&s!=="complete"||(f(),n.onload=n.onreadystatechange=null)},i=d.getElementsByTagName(t)[0],i.parentNode.insertBefore(n,i)})(window,document,"script","//bat.bing.com/bat.js","uetq");</script>';
    return $h;
}
function pixel_event_html($event, $data = []) {
    // $event: viewcontent / addtocart / purchase / begincheckout
    $h = '';
    $value = isset($data['value']) ? (float)$data['value'] : null;
    $cur = setting('currency', 'USD');
    if (trim(setting('pixel_meta'))) {
        $map = ['viewcontent' => 'ViewContent', 'addtocart' => 'AddToCart', 'purchase' => 'Purchase', 'begincheckout' => 'InitiateCheckout'];
        if (isset($map[$event])) {
            $params = ['currency' => $cur];
            if ($value !== null) $params['value'] = $value;
            if (!empty($data['content_ids'])) { $params['content_ids'] = $data['content_ids']; $params['content_type'] = 'product'; }
            $h .= '<script>if(window.fbq)fbq("track",' . json_encode($map[$event]) . ',' . json_encode($params) . ');</script>';
        }
    }
    if (trim(setting('pixel_ga4'))) {
        $map = ['viewcontent' => 'view_item', 'addtocart' => 'add_to_cart', 'purchase' => 'purchase', 'begincheckout' => 'begin_checkout'];
        if (isset($map[$event])) {
            $params = ['currency' => $cur];
            if ($value !== null) $params['value'] = $value;
            if (!empty($data['transaction_id'])) $params['transaction_id'] = $data['transaction_id'];
            $h .= '<script>if(window.gtag)gtag("event",' . json_encode($map[$event]) . ',' . json_encode($params) . ');</script>';
        }
    }
    if (trim(setting('pixel_tiktok'))) {
        $map = ['viewcontent' => 'ViewContent', 'addtocart' => 'AddToCart', 'purchase' => 'CompletePayment', 'begincheckout' => 'InitiateCheckout'];
        if (isset($map[$event])) {
            $params = ['currency' => $cur];
            if ($value !== null) $params['value'] = $value;
            $h .= '<script>if(window.ttq)ttq.track(' . json_encode($map[$event]) . ',' . json_encode($params) . ');</script>';
        }
    }
    return $h;
}
function plugin_top_html() {
    $h = function_exists('plugin_top_html_v12') ? plugin_top_html_v12() : '';
    if (plugin_on('countdown')) {
        $cfg = plugin_config('countdown');
        $hours = max(1, (int)($cfg['hours'] ?? 24));
        $h .= '<div class="plugin-countdown"><span>' . e($cfg['text'] ?? 'Sale ends in') . '</span> <strong id="slCountdown" data-hours="' . $hours . '">--:--:--</strong></div>'
            . '<script>(function(){var el=document.getElementById("slCountdown");if(!el)return;var end=Date.now()+parseInt(el.dataset.hours)*3600*1000;'
            . 'try{var saved=localStorage.getItem("sl_countdown_end");if(saved&&+saved>Date.now())end=+saved;else localStorage.setItem("sl_countdown_end",end);}catch(e){}'
            . 'function tick(){var s=Math.max(0,Math.floor((end-Date.now())/1000));var h=String(Math.floor(s/3600)).padStart(2,"0"),m=String(Math.floor(s%3600/60)).padStart(2,"0"),ss=String(s%60).padStart(2,"0");el.textContent=h+":"+m+":"+ss;}tick();setInterval(tick,1000);})();</script>'
            . (function_exists('plugin_track_js') ? '<script>' . plugin_track_js('countdown') . '</script>' : '');
    }
    if (plugin_on('marquee')) {
        $cfg = plugin_config('marquee');
        $text = e($cfg['text'] ?? setting('announcement'));
        $h .= '<div class="plugin-marquee"><div class="marquee-track"><span>' . $text . '</span><span>' . $text . '</span><span>' . $text . '</span><span>' . $text . '</span></div></div>'
            . (function_exists('plugin_track_js') ? '<script>' . plugin_track_js('marquee') . '</script>' : '');
    }
    return $h;
}
function plugin_bottom_html() {
    // 装修草稿预览里不弹营销弹窗/最近购买，避免遮挡积木预览
    if ((($_GET['preview'] ?? '') === 'draft') && !empty($_SESSION['admin_id'])) return '';
    $h = function_exists('plugin_bottom_html_v12') ? plugin_bottom_html_v12() : '';
    if (plugin_on('recent_purchase')) {
        $rows = db_all("SELECT o.name, o.country, oi.title, o.created_at FROM orders o JOIN order_items oi ON oi.order_id = o.id
                        WHERE o.status != 'cancelled' ORDER BY o.id DESC LIMIT 8");
        if ($rows) {
            $data = [];
            foreach ($rows as $r) {
                $first = trim(explode(' ', trim($r['name']))[0]);
                $data[] = ['who' => $first . ($r['country'] ? ' from ' . $r['country'] : ''), 'what' => $r['title']];
            }
            $h .= '<div class="plugin-recent" id="slRecent"></div>'
                . '<script>(function(){var data=' . json_encode($data, JSON_UNESCAPED_UNICODE) . ';var el=document.getElementById("slRecent");var i=0;'
                . 'function show(){var d=data[i%data.length];el.innerHTML="<strong>"+d.who+"</strong> purchased<br><span>"+d.what+"</span>";el.classList.add("show");'
                . 'setTimeout(function(){el.classList.remove("show");},4500);i++;}setTimeout(show,2500);setInterval(show,14000);})();</script>'
                . (function_exists('plugin_track_js') ? '<script>' . plugin_track_js('recent_purchase') . '</script>' : '');
        }
    }
    if (plugin_on('float_button')) {
        $cfg = plugin_config('float_button');
        $wa = preg_replace('/[^0-9]/', '', $cfg['whatsapp'] ?? '');
        $email = trim($cfg['email'] ?? '') ?: setting('contact_email');
        $h .= '<div class="plugin-float">';
        if ($wa) $h .= '<a class="float-btn wa" href="https://wa.me/' . e($wa) . '" target="_blank" rel="noopener" title="WhatsApp">✆</a>';
        if ($email) $h .= '<a class="float-btn" href="mailto:' . e($email) . '" title="Email us">✉</a>';
        $h .= '<button class="float-btn" data-plugin="float_button" onclick="window.scrollTo({top:0,behavior:\'smooth\'})" title="Back to top">↑</button></div>'
            . (function_exists('plugin_track_js') ? '<script>' . plugin_track_js('float_button') . '</script>' : '');
    }
    return $h;
}
