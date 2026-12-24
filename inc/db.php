<?php
// ShopLite 独立站 - 数据库结构与种子数据（MySQL / SQLite 双支持）

function sl_schema($driver) {
    $pk = $driver === 'sqlite'
        ? 'INTEGER PRIMARY KEY AUTOINCREMENT'
        : 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
    $engine = $driver === 'sqlite' ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC';
    return [
        "CREATE TABLE IF NOT EXISTS settings (k VARCHAR(120) PRIMARY KEY, v TEXT)$engine",
        "CREATE TABLE IF NOT EXISTS admins (id $pk, username VARCHAR(60) UNIQUE, password_hash VARCHAR(255), created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS customers (id $pk, email VARCHAR(190) UNIQUE, password_hash VARCHAR(255), name VARCHAR(120), created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS categories (id $pk, name VARCHAR(120), slug VARCHAR(140) UNIQUE, sort INT DEFAULT 0)$engine",
        "CREATE TABLE IF NOT EXISTS products (
            id $pk, slug VARCHAR(180) UNIQUE, title VARCHAR(255), description TEXT,
            price DECIMAL(10,2) DEFAULT 0, compare_price DECIMAL(10,2) DEFAULT 0,
            stock INT DEFAULT 0, sku VARCHAR(80), status VARCHAR(20) DEFAULT 'active',
            category_id INT, featured INT DEFAULT 0,
            option1_name VARCHAR(60), option2_name VARCHAR(60),
            seo_title VARCHAR(255), seo_desc TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS product_images (id $pk, product_id INT, path VARCHAR(500), sort INT DEFAULT 0)$engine",
        "CREATE TABLE IF NOT EXISTS variants (
            id $pk, product_id INT, option1 VARCHAR(120), option2 VARCHAR(120),
            price DECIMAL(10,2) DEFAULT 0, stock INT DEFAULT 0, sku VARCHAR(80))$engine",
        "CREATE TABLE IF NOT EXISTS coupons (
            id $pk, code VARCHAR(60) UNIQUE, type VARCHAR(20) DEFAULT 'percent',
            value DECIMAL(10,2) DEFAULT 0, min_amount DECIMAL(10,2) DEFAULT 0,
            active INT DEFAULT 1, usage_count INT DEFAULT 0)$engine",
        "CREATE TABLE IF NOT EXISTS orders (
            id $pk, order_no VARCHAR(40) UNIQUE, token VARCHAR(64), customer_id INT,
            email VARCHAR(190), name VARCHAR(120), phone VARCHAR(60),
            country VARCHAR(80), province VARCHAR(80), city VARCHAR(80),
            address TEXT, postcode VARCHAR(30),
            shipping_method VARCHAR(40), shipping_fee DECIMAL(10,2) DEFAULT 0,
            subtotal DECIMAL(10,2) DEFAULT 0, discount DECIMAL(10,2) DEFAULT 0,
            total DECIMAL(10,2) DEFAULT 0, coupon_code VARCHAR(60),
            payment_method VARCHAR(60), status VARCHAR(20) DEFAULT 'pending',
            note TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
        "CREATE TABLE IF NOT EXISTS order_items (
            id $pk, order_id INT, product_id INT, variant_id INT,
            title VARCHAR(255), variant_label VARCHAR(255),
            price DECIMAL(10,2), qty INT)$engine",
        "CREATE TABLE IF NOT EXISTS pages (
            id $pk, slug VARCHAR(120) UNIQUE, title VARCHAR(255), body TEXT,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP)$engine",
    ];
}

function sl_seed(PDO $db, $storeName) {
    // 幂等：已有商品则不重复种子
    $count = (int)$db->query("SELECT COUNT(*) FROM products")->fetchColumn();
    if ($count > 0) return false;

    $ins = function ($sql, $p = []) use ($db) { $db->prepare($sql)->execute($p); return $db->lastInsertId(); };

    $defaults = [
        'store_name' => $storeName, 'logo_text' => $storeName, 'currency' => 'USD',
        'contact_email' => 'support@example.com',
        'announcement' => 'Free shipping on orders over $75 · 30-day easy returns',
        'shipping_fee' => '6.90', 'express_fee' => '14.90', 'free_shipping_threshold' => '75',
        'payment_manual_instructions' => "After placing your order, please complete payment using the selected method and include your order number as the payment reference.",
        'paypal_email' => '', 'stripe_note' => '',
        'active_theme' => 'default', 'theme_settings' => '{}',
    ];
    foreach ($defaults as $k => $v) {
        $stmt = $db->prepare("SELECT k FROM settings WHERE k = ?");
        $stmt->execute([$k]);
        if (!$stmt->fetch()) $ins("INSERT INTO settings (k, v) VALUES (?, ?)", [$k, $v]);
    }

    $catHome = $ins("INSERT INTO categories (name, slug, sort, parent_id, icon) VALUES (?, ?, ?, 0, 'assets/demo/cat-home.svg')", ['Home & Living', 'home-living', 1]);
    $catWear = $ins("INSERT INTO categories (name, slug, sort, parent_id, icon) VALUES (?, ?, ?, 0, 'assets/demo/cat-apparel.svg')", ['Apparel', 'apparel', 2]);
    $catGear = $ins("INSERT INTO categories (name, slug, sort, parent_id, icon) VALUES (?, ?, ?, 0, 'assets/demo/cat-gear.svg')", ['Everyday Gear', 'everyday-gear', 3]);

    $products = [
        // title, price, compare, stock, cat, featured, img, desc, opt1, opt2, variants[[o1,o2,price,stock,sku]]
        ['Aurora Ceramic Mug Set (4 pcs)', 34.00, 48.00, 120, $catHome, 1, 'assets/demo/p1.svg',
         "Hand-glazed stoneware mugs in soft matte tones.\n\n- 350 ml each, dishwasher & microwave safe\n- Stackable design saves cabinet space\n- Lead-free, food-safe glaze", '', '', []],
        ['Linen Throw Blanket', 49.00, 69.00, 60, $catHome, 1, 'assets/demo/p2.svg',
         "Breathable European flax linen throw, pre-washed for softness.\n\n- 130 × 180 cm\n- Gets softer with every wash\n- Natural, undyed fibres", 'Color', '', [
            ['Oat', '', 49.00, 25, 'LTB-OAT', 'assets/demo/p2.svg'], ['Sage', '', 49.00, 20, 'LTB-SAGE', 'assets/demo/p2b.svg'], ['Terracotta', '', 52.00, 15, 'LTB-TER', 'assets/demo/p6.svg']]],
        ['Minimalist Canvas Tote', 28.00, 0, 200, $catGear, 1, 'assets/demo/p3.svg',
         "Heavyweight 16 oz canvas tote with an interior pocket and magnetic snap.\n\n- Fits a 15\" laptop\n- Reinforced stitching, holds up to 12 kg", 'Color', '', [
            ['Natural', '', 28.00, 90, 'TOTE-NAT'], ['Black', '', 28.00, 70, 'TOTE-BLK'], ['Olive', '', 30.00, 40, 'TOTE-OLV']]],
        ['Everyday Cotton Tee', 24.00, 32.00, 0, $catWear, 1, 'assets/demo/p4.svg',
         "Mid-weight 220 gsm organic cotton tee with a relaxed, true-to-size fit.\n\n- Pre-shrunk, side-seamed\n- Ribbed collar keeps its shape", 'Color', 'Size', [
            ['White', 'S', 24.00, 30, 'TEE-W-S', 'assets/demo/p4.svg'], ['White', 'M', 24.00, 40, 'TEE-W-M', 'assets/demo/p4.svg'], ['White', 'L', 24.00, 25, 'TEE-W-L', 'assets/demo/p4.svg'],
            ['Black', 'S', 24.00, 28, 'TEE-B-S', 'assets/demo/p4b.svg'], ['Black', 'M', 24.00, 0, 'TEE-B-M', 'assets/demo/p4b.svg'], ['Black', 'L', 24.00, 22, 'TEE-B-L', 'assets/demo/p4b.svg']]],
        ['Insulated Steel Bottle 750ml', 26.50, 36.00, 150, $catGear, 0, 'assets/demo/p5.svg',
         "Double-wall vacuum insulation keeps drinks cold 24 h or hot 12 h.\n\n- 18/8 stainless steel, BPA-free cap\n- Powder-coat grip finish", 'Color', '', [
            ['Sand', '', 26.50, 60, 'BOT-SAND'], ['Slate', '', 26.50, 55, 'BOT-SLATE'], ['Forest', '', 26.50, 35, 'BOT-FOR']]],
        ['Soy Candle — Cedar & Amber', 19.00, 0, 90, $catHome, 0, 'assets/demo/p6.svg',
         "Hand-poured soy wax candle with cedarwood, amber and a hint of vanilla.\n\n- 220 g, approx. 45 h burn time\n- Cotton wick, reusable glass jar", '', '', []],
        ['Merino Wool Socks (3 pairs)', 22.00, 30.00, 300, $catWear, 0, 'assets/demo/p7.svg',
         "Cushioned merino-blend socks for all-day comfort.\n\n- 65% merino wool, moisture-wicking\n- Arch support band", 'Size', '', [
            ['M (39-42)', '', 22.00, 160, 'SOCK-M'], ['L (43-46)', '', 22.00, 140, 'SOCK-L']]],
        ['Bamboo Desk Organizer', 39.00, 55.00, 45, $catGear, 1, 'assets/demo/p8.svg',
         "Solid bamboo organizer with phone stand, pen slots and a catch-all tray.\n\n- FSC-certified bamboo\n- Non-slip silicone feet", '', '', []],
    ];

    foreach ($products as $p) {
        list($title, $price, $compare, $stock, $cat, $feat, $img, $desc, $o1, $o2, $variants) = $p;
        $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($title));
        $slug = trim($slug, '-');
        $pid = $ins("INSERT INTO products (slug, title, description, price, compare_price, stock, sku, status, category_id, featured, option1_name, option2_name, seo_title, seo_desc)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 'active', ?, ?, ?, ?, ?, ?)",
            [$slug, $title, $desc, $price, $compare, $stock, 'SKU-' . strtoupper(substr(md5($slug), 0, 6)),
             $cat, $feat, $o1 ?: null, $o2 ?: null, $title, substr(strip_tags($desc), 0, 140)]);
        $ins("INSERT INTO product_images (product_id, path, sort) VALUES (?, ?, 0)", [$pid, $img]);
        // 第二张图：同图换色占位（演示图集）
        $img2 = str_replace('.svg', 'b.svg', $img);
        $ins("INSERT INTO product_images (product_id, path, sort) VALUES (?, ?, 1)", [$pid, $img2]);
        foreach ($variants as $v) {
            $ins("INSERT INTO variants (product_id, option1, option2, price, stock, sku, image) VALUES (?, ?, ?, ?, ?, ?, ?)",
                [$pid, $v[0], $v[1] ?: null, $v[2], $v[3], $v[4], $v[5] ?? '']);
        }
    }

    // 服装分类树（大菜单演示）+ 珠宝戒指（形状规格演示）+ 带图评论种子
    try {
        $catCols = $db->query("PRAGMA table_info(categories)")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { $catCols = []; }
    $mkCat = function ($name, $slug, $parent, $icon) use ($ins) {
        return $ins("INSERT INTO categories (name, slug, sort, parent_id, icon) VALUES (?, ?, 0, ?, ?)", [$name, $slug, $parent, $icon]);
    };
    $women = $mkCat('Women', 'women', $catWear, 'assets/demo/cat-women.svg');
    $tops = $mkCat('Tops', 'women-tops', $women, 'assets/demo/cat-tops.svg');
    $mkCat('T-Shirts', 'women-tshirts', $tops, 'assets/demo/p4.svg');
    $mkCat('Blouses', 'women-blouses', $tops, 'assets/demo/cat-tops.svg');
    $dresses = $mkCat('Dresses', 'women-dresses', $women, 'assets/demo/cat-dresses.svg');
    $mkCat('Maxi Dresses', 'maxi-dresses', $dresses, 'assets/demo/cat-dresses.svg');
    $mkCat('Party Dresses', 'party-dresses', $dresses, 'assets/demo/cat-women.svg');
    $knit = $mkCat('Knitwear', 'women-knitwear', $women, 'assets/demo/cat-knit.svg');
    $mkCat('Sweaters', 'women-sweaters', $knit, 'assets/demo/cat-knit.svg');
    $mkCat('Cardigans', 'women-cardigans', $knit, 'assets/demo/cat-knit.svg');
    $jewel = $ins("INSERT INTO categories (name, slug, sort, parent_id, icon) VALUES ('Jewelry', 'jewelry', 4, 0, 'assets/demo/cat-jewelry.svg')");
    $ringId = $ins("INSERT INTO products (slug, title, description, price, compare_price, stock, sku, status, category_id, featured, option1_name, option2_name, seo_title, seo_desc, tags)
        VALUES ('solitaire-diamond-ring', 'Solitaire Diamond Ring', 'A timeless solitaire ring, made to order in your choice of diamond shape and metal.\n\n- Conflict-free lab-grown diamond\n- Hand-finished band\n- Free resizing within 60 days', 899, 1299, 0, 'RING-001', 'active', ?, 1, 'Shapes', 'Metal', 'Solitaire Diamond Ring', 'Choose your diamond shape and metal.', 'bestseller,gift')", [$jewel]);
    $ins("INSERT INTO product_images (product_id, path, sort) VALUES (?, 'assets/demo/ring.svg', 0)", [$ringId]);
    $ins("INSERT INTO product_images (product_id, path, sort) VALUES (?, 'assets/demo/ring-silver.svg', 1)", [$ringId]);
    foreach (['Round','Oval','Radiant','Emerald','Cushion','Princess','Pear','Marquise','Asscher','Heart'] as $i => $shape) {
        foreach (['Yellow Gold','White Gold'] as $j => $metal) {
            $ins("INSERT INTO variants (product_id, option1, option2, price, compare_price, stock, sku, image) VALUES (?, ?, ?, ?, 1299, ?, ?, ?)",
                [$ringId, $shape, $metal, 899 + $i * 20 + $j * 50, 5 + $i, 'RING-' . strtoupper(substr($shape, 0, 3)) . '-' . ($j ? 'WG' : 'YG'),
                 $j ? 'assets/demo/ring-silver.svg' : 'assets/demo/ring.svg']);
        }
    }
    try { $db->exec("UPDATE products SET option1_display = 'shape' WHERE id = " . (int)$ringId); } catch (Throwable $e) {}
    $tee = $db->query("SELECT id FROM products WHERE slug = 'everyday-cotton-tee'")->fetch(PDO::FETCH_ASSOC);
    if ($tee) {
        $seedReviews = [
            ['Emma L.', 5, 'Love the fit, true to picture and the fabric feels premium.', 'Color: White / Size: M', 'assets/demo/p4.svg', 12, 'Love,True to Picture'],
            ['Sophia M.', 5, 'Soft, pre-shrunk as promised. Already ordered the black one too.', 'Color: Black / Size: S', 'assets/demo/p4b.svg', 8, 'Love,Comfortable'],
            ['Ava R.', 4, 'Great everyday tee, sizing runs true. Shipping took a week.', 'Color: White / Size: L', '', 3, 'True to Size'],
        ];
        foreach ($seedReviews as $r) {
            try {
                $ins("INSERT INTO reviews (product_id, name, email, rating, content, status, images, variant_label, helpful, tags) VALUES (?, ?, '', ?, ?, 'approved', ?, ?, ?, ?)",
                    [$tee['id'], $r[0], $r[1], $r[2], $r[4], $r[3], $r[5], $r[6]]);
            } catch (Throwable $e) {
                $ins("INSERT INTO reviews (product_id, name, email, rating, content, status) VALUES (?, ?, '', ?, ?, 'approved')",
                    [$tee['id'], $r[0], $r[1], $r[2]]);
            }
        }
    }
    $ins("INSERT INTO coupons (code, type, value, min_amount, active) VALUES ('WELCOME10', 'percent', 10, 0, 1)", []);

    $pages = [
        ['about', 'About Us', "We are an independent store bringing thoughtfully made everyday goods to customers worldwide.\n\nEvery product is tested by our own team before it goes on sale. Questions? Email us any time — a real human replies within one business day."],
        ['shipping', 'Shipping Policy', "Orders are processed within 1–2 business days.\n\n- Standard shipping: 5–10 business days\n- Express shipping: 2–5 business days\n- Free standard shipping on orders over the threshold shown at checkout.\n\nTracking is emailed as soon as your order ships."],
        ['returns', 'Returns & Refunds', "Not happy? Return unused items within 30 days of delivery for a full refund.\n\nEmail us with your order number to start a return. Refunds are issued to the original payment method within 5 business days of receiving the item."],
        ['privacy', 'Privacy Policy', "We only collect the information needed to process your order (name, address, email).\n\nWe never sell your personal data. You may request a copy or deletion of your data at any time by emailing us."],
        ['terms', 'Terms of Service', "By placing an order you agree to these terms.\n\nPrices are shown in the store currency and may change without notice. We reserve the right to cancel orders affected by pricing errors, with a full refund."],
    ];
    foreach ($pages as $pg) {
        $stmt = $db->prepare("SELECT id FROM pages WHERE slug = ?");
        $stmt->execute([$pg[0]]);
        if (!$stmt->fetch()) $ins("INSERT INTO pages (slug, title, body) VALUES (?, ?, ?)", $pg);
    }
    return true;
}
