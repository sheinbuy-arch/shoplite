<?php
// ShopLite v1.2 后台新增/对齐模块

// 消息中心：只汇总真实业务事件（待处理订单 / 待审核评论 / 待跟进弃单），无版本公告
function adm_business_messages($limit = 10) {
    $msgs = [];
    try {
        foreach (db_all("SELECT order_no, total, status, created_at FROM orders WHERE status IN ('pending','paid') ORDER BY id DESC LIMIT 5") as $r) {
            $msgs[] = ['title' => '新订单 ' . $r['order_no'], 'body' => '金额 ' . money($r['total']) . ' · ' . ($r['status'] === 'paid' ? '已付款待发货' : '待付款'),
                       'at' => $r['created_at'], 'href' => url('admin/orders')];
        }
    } catch (Throwable $ex) {}
    try {
        foreach (db_all("SELECT name, rating, created_at FROM reviews WHERE status = 'pending' ORDER BY id DESC LIMIT 5") as $r) {
            $msgs[] = ['title' => '新评论待审核', 'body' => ($r['name'] ?: '顾客') . ' · ' . (int)$r['rating'] . ' 星评价',
                       'at' => $r['created_at'], 'href' => url('admin/reviews')];
        }
    } catch (Throwable $ex) {}
    try {
        foreach (db_all("SELECT email, subtotal, created_at FROM abandoned_checkouts WHERE status = 'open' ORDER BY id DESC LIMIT 5") as $r) {
            $msgs[] = ['title' => '弃单待跟进', 'body' => ($r['email'] ?: '未留邮箱') . ' · 金额 ' . money($r['subtotal']),
                       'at' => $r['created_at'], 'href' => url('admin/abandoned')];
        }
    } catch (Throwable $ex) {}
    usort($msgs, function ($a, $b) { return strcmp((string)$b['at'], (string)$a['at']); });
    return array_slice($msgs, 0, $limit);
}
function adm_notices_html() {
    $msgs = adm_business_messages(10);
    $h = '<details class="adm-account adm-notices"><summary>消息中心' . ($msgs ? ' <span class="notice-dot">' . count($msgs) . '</span>' : '') . '</summary>'
       . '<div class="adm-account-menu adm-notice-menu">';
    if (!$msgs) $h .= '<span class="muted" style="padding:8px 12px;display:block">暂无新消息</span>';
    foreach ($msgs as $m) {
        $h .= '<a class="notice-item" href="' . e($m['href']) . '"><strong>' . e($m['title']) . '</strong><p>' . e($m['body']) . '</p>'
            . '<em class="muted">' . adm_dt($m['at']) . '</em></a>';
    }
    $h .= '</div></details>';
    return $h;
}
function adm_notices_admin() {
    adm_require_login();
    $msgs = adm_business_messages(50);
    adm_header('消息中心');
    echo '<section class="adm-box"><p class="muted">只显示真实业务消息：待处理订单、待审核评论、待跟进弃单。处理完对应事项后消息自动消失。</p>';
    if (!$msgs) echo '<p class="muted">暂无新消息</p>';
    foreach ($msgs as $m) {
        echo '<div class="notice-item"><a href="' . e($m['href']) . '"><strong>' . e($m['title']) . '</strong></a>'
            . '<p>' . e($m['body']) . '</p><em class="muted">' . adm_dt($m['at']) . '</em></div>';
    }
    echo '</section>';
    adm_footer();
}
function adm_guide() {
    adm_require_login();
    $steps = [
        ['完善店铺信息', setting('store_name') !== '' && setting('contact_email') !== 'support@example.com',
         '店名与联系邮箱已填写', 'admin/system/basic'],
        ['添加商品', (int)db_one("SELECT COUNT(*) c FROM products WHERE status = 'active'")['c'] > 0,
         '至少 1 件在售商品', 'admin/products'],
        ['装修店铺', setting('home_blocks_published', '') !== '' || setting('theme_settings', '') !== '',
         '已发布积木布局或调整主题', 'admin/themes'],
        ['设置物流', (bool)db_one("SELECT id FROM shipping_zones LIMIT 1"),
         '已配置物流区域运费', 'admin/shipping'],
        ['绑定支付', (bool)db_one("SELECT id FROM payment_methods WHERE enabled = 1 AND code IN ('paypal','stripe','stripe_wallet','bank') LIMIT 1"),
         '已启用 PayPal/Stripe/银行转账之一', 'admin/payment'],
        ['绑定域名', setting('primary_domain', '') !== '',
         '已填写主域名（宝塔绑定+SSL 后在此记录）', 'admin/domains'],
    ];
    $done = count(array_filter($steps, function ($s) { return $s[1]; }));
    adm_header('开店向导');
    echo '<section class="adm-box"><h2>开店进度 ' . $done . ' / ' . count($steps) . '</h2>'
        . '<div class="guide-bar"><i style="width:' . round($done / count($steps) * 100) . '%"></i></div>';
    foreach ($steps as $i => $s) {
        echo '<div class="guide-step"><span class="guide-check' . ($s[1] ? ' done' : '') . '">' . ($s[1] ? '✓' : ($i + 1)) . '</span>'
            . '<div><strong>' . e($s[0]) . '</strong><p class="muted">' . e($s[2]) . ($s[1] ? '（已完成）' : '') . '</p></div>'
            . '<a class="btn" href="' . url($s[3]) . '">' . ($s[1] ? '查看' : '去完成') . '</a></div>';
    }
    echo '</section>';
    adm_footer();
}

// ================= 数据 10 页（v1.2 对齐口径） =================
function adm_data_page($key) {
    $legacy = ['data-store' => 'data-ops', 'data-checkout' => 'data-conversion', 'data-orders' => 'data-ops',
               'data-products' => 'data-product-detail', 'data-ads' => 'data-ops', 'data-sources' => 'data-ops',
               'data-custom' => 'data-ops', 'data-export' => 'data-ops'];
    if (isset($legacy[$key])) redirect('admin/' . $legacy[$key]);
    adm_require_perm($key);
    list($from, $to, $toEx) = adm_date_range();
    $titles = [
        'data-realtime' => '实时数据', 'data-ops' => '运营数据', 'data-product-detail' => '商品详情数据',
        'data-page-views' => '页面访问统计', 'data-page-product' => '页面商品转化', 'data-apps' => '应用统计',
        'data-landing' => '落地页转化', 'data-conversion' => '转化率详情', 'data-email' => '邮件详情数据',
        'data-ab' => 'A/B测试分析',
    ];
    adm_header($titles[$key] ?? '数据');
    $testFilter = setting('test_mode', '0') === '1' && ($_GET['exclude_test'] ?? '1') === '1' ? " AND COALESCE(is_test,0) = 0" : '';

    if ($key === 'data-realtime') {
        $today = date('Y-m-d'); $tomorrow = date('Y-m-d', strtotime('+1 day'));
        $visitors = db_one("SELECT COUNT(DISTINCT session_id) u FROM events WHERE event = 'pageview' AND created_at >= ? AND created_at < ?", [$today, $tomorrow]);
        $orders = db_one("SELECT COUNT(*) c, COALESCE(SUM(total),0) s FROM orders WHERE created_at >= ? AND created_at < ? AND status != 'cancelled'$testFilter", [$today, $tomorrow]);
        $online = db_one("SELECT COUNT(DISTINCT session_id) u FROM events WHERE created_at >= ?", [date('Y-m-d H:i:s', strtotime('-30 minutes'))]);
        $recentOrders = db_all("SELECT * FROM orders ORDER BY id DESC LIMIT 10");
        $sources = db_all("SELECT CASE WHEN utm_source IS NOT NULL AND utm_source != '' THEN utm_source
                            WHEN referer IS NOT NULL AND referer != '' THEN referer ELSE '(direct)' END AS src,
                            COUNT(DISTINCT session_id) u FROM events WHERE event = 'pageview' AND created_at >= ?
                            GROUP BY src ORDER BY u DESC LIMIT 8", [$today]);
        $countries = db_all("SELECT country, COUNT(*) c FROM orders WHERE created_at >= ? AND status != 'cancelled' GROUP BY country ORDER BY c DESC LIMIT 8", [$today]);
        echo '<div class="adm-cards">'
            . '<div class="adm-card"><span>在线访客（近30分钟）</span><strong>' . (int)$online['u'] . '</strong><em>埋点 session 去重</em></div>'
            . '<div class="adm-card"><span>今日访客</span><strong>' . (int)$visitors['u'] . '</strong><em>访问用户去重</em></div>'
            . '<div class="adm-card"><span>今日订单</span><strong>' . (int)$orders['c'] . '</strong><em>不含已作废</em></div>'
            . '<div class="adm-card"><span>今日销售额</span><strong>' . money_base($orders['s']) . '</strong><em>' . $today . '</em></div></div>'
            . '<div class="dash-row"><section class="adm-box"><h2>实时订单流</h2><table class="adm-table"><tr><th>订单号</th><th>顾客</th><th>金额</th><th>状态</th><th>时间</th></tr>';
        foreach ($recentOrders as $o) {
            echo '<tr><td><a href="' . url('admin/order?id=' . $o['id']) . '">' . e($o['order_no']) . '</a></td><td>' . e($o['name']) . '</td>'
                . '<td>' . money_base($o['total']) . '</td><td>' . adm_status_badge($o['status']) . '</td><td class="muted">' . adm_dt($o['created_at']) . '</td></tr>';
        }
        if (!$recentOrders) echo '<tr><td colspan="5" class="muted">暂无订单</td></tr>';
        echo '</table></section><section class="adm-box"><h2>今日来源分布</h2>'
            . adm_bar_rows($sources, 'src', 'u', function ($v) { return (int)$v . ' 人'; })
            . '<h2 style="margin-top:16px">今日订单国家</h2>'
            . adm_bar_rows($countries, 'country', 'c', function ($v) { return (int)$v . ' 单'; })
            . '</section></div>';
    }
    elseif ($key === 'data-ops') {
        echo adm_range_form('admin/data-ops');
        $cur = db_one("SELECT COUNT(*) c, COALESCE(SUM(total),0) s FROM orders WHERE created_at >= ? AND created_at < ? AND status != 'cancelled'$testFilter", [$from, $toEx]);
        $days = max(1, (strtotime($toEx) - strtotime($from)) / 86400);
        $prevFrom = date('Y-m-d', strtotime($from) - $days * 86400);
        $prev = db_one("SELECT COUNT(*) c, COALESCE(SUM(total),0) s FROM orders WHERE created_at >= ? AND created_at < ? AND status != 'cancelled'$testFilter", [$prevFrom, $from]);
        $visitors = db_one("SELECT COUNT(DISTINCT session_id) u FROM events WHERE event = 'pageview' AND created_at >= ? AND created_at < ?", [$from, $toEx]);
        $prevVisitors = db_one("SELECT COUNT(DISTINCT session_id) u FROM events WHERE event = 'pageview' AND created_at >= ? AND created_at < ?", [$prevFrom, $from]);
        $aov = safe_div($cur['s'], $cur['c']);
        $prevAov = safe_div($prev['s'], $prev['c']);
        $conv = round(safe_div($cur['c'], $visitors['u']) * 100, 2);
        $prevConv = round(safe_div($prev['c'], $prevVisitors['u']) * 100, 2);
        $chg = function ($now, $old) {
            $now = (float)$now; $old = (float)$old; // MySQL SUM 返回 "0.00" 字符串，真值判断会漏判除零
            if ($old == 0.0) return $now != 0.0 ? '环比 新增' : '环比 —';
            $p = round(($now - $old) / $old * 100, 1);
            return '环比 ' . ($p >= 0 ? '+' : '') . $p . '%';
        };
        echo '<div class="adm-cards">'
            . '<div class="adm-card"><span>销售额</span><strong>' . money_base($cur['s']) . '</strong><em>' . $chg($cur['s'], $prev['s']) . '</em></div>'
            . '<div class="adm-card"><span>订单数</span><strong>' . (int)$cur['c'] . '</strong><em>' . $chg($cur['c'], $prev['c']) . '</em></div>'
            . '<div class="adm-card"><span>客单价</span><strong>' . money_base($aov) . '</strong><em>' . $chg($aov, $prevAov) . '</em></div>'
            . '<div class="adm-card"><span>转化率（订单/访客）</span><strong>' . $conv . '%</strong><em>' . $chg($conv, $prevConv) . ' · 访客 ' . (int)$visitors['u'] . '</em></div></div>';
        $series = adm_daily_series("SELECT substr(created_at,1,10) d, COALESCE(SUM(total),0) c FROM orders
            WHERE created_at >= ? AND created_at < ? AND status != 'cancelled'$testFilter GROUP BY d", [$from, $toEx], $from, $to);
        $channels = db_all("SELECT CASE WHEN utm_source IS NOT NULL AND utm_source != '' THEN utm_source ELSE '(direct)' END AS src,
            COUNT(*) c, COALESCE(SUM(total),0) s FROM orders WHERE created_at >= ? AND created_at < ? AND status != 'cancelled'$testFilter
            GROUP BY src ORDER BY s DESC LIMIT 10", [$from, $toEx]);
        $countries = db_all("SELECT country, COUNT(*) c, COALESCE(SUM(total),0) s FROM orders
            WHERE created_at >= ? AND created_at < ? AND status != 'cancelled'$testFilter GROUP BY country ORDER BY s DESC LIMIT 10", [$from, $toEx]);
        echo '<div class="dash-row"><section class="adm-box"><h2>销售额趋势</h2>' . adm_trend_svg($series) . '</section>'
            . '<section class="adm-box"><h2>渠道占比（按订单来源 UTM）</h2>'
            . adm_bar_rows($channels, 'src', 's', function ($v, $r) { return money_base($v) . ' · ' . (int)$r['c'] . ' 单'; })
            . '</section></div>'
            . '<section class="adm-box"><h2>国家排名</h2><table class="adm-table"><tr><th>国家</th><th>订单</th><th>销售额</th></tr>';
        foreach ($countries as $c) echo '<tr><td>' . e($c['country'] ?: '-') . '</td><td>' . (int)$c['c'] . '</td><td>' . money_base($c['s']) . '</td></tr>';
        if (!$countries) echo '<tr><td colspan="3" class="muted">暂无数据</td></tr>';
        echo '</table><p class="muted">导出：<a href="' . url('admin/export?type=orders') . '">订单 CSV</a> · <a href="' . url('admin/export?type=products') . '">商品 CSV</a> · <a href="' . url('admin/export?type=customers') . '">顾客 CSV</a></p></section>';
    }
    elseif ($key === 'data-product-detail') {
        echo adm_range_form('admin/data-product-detail');
        $q = trim($_GET['q'] ?? '');
        $rows = db_all("SELECT p.id, p.title,
            (SELECT COUNT(DISTINCT session_id) FROM events WHERE event='view_product' AND product_id=p.id AND created_at>=? AND created_at<?) views,
            (SELECT COUNT(*) FROM events WHERE event='add_to_cart' AND product_id=p.id AND created_at>=? AND created_at<?) carts,
            (SELECT COALESCE(SUM(oi.qty),0) FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE oi.product_id=p.id AND o.created_at>=? AND o.created_at<? AND o.status!='cancelled') sold,
            (SELECT COALESCE(SUM(oi.qty*oi.price),0) FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE oi.product_id=p.id AND o.created_at>=? AND o.created_at<? AND o.status!='cancelled') revenue,
            (SELECT COUNT(DISTINCT oi.order_id) FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE oi.product_id=p.id AND o.created_at>=? AND o.created_at<? AND o.status!='cancelled') order_cnt
            FROM products p WHERE p.title LIKE ? ORDER BY revenue DESC, views DESC LIMIT 100",
            [$from, $toEx, $from, $toEx, $from, $toEx, $from, $toEx, $from, $toEx, '%' . $q . '%']);
        if (($_GET['export'] ?? '') === '1') {
            $out = [['商品', '访问量', '加购数', '下单数', '销量', '销售额', '转化率%']];
            foreach ($rows as $r) $out[] = [$r['title'], $r['views'], $r['carts'], $r['order_cnt'], $r['sold'], $r['revenue'],
                round(safe_div($r['order_cnt'], $r['views']) * 100, 2)];
            adm_task('export', '导出商品详情数据', count($rows) . ' 行');
            csv_download('product-detail.csv', $out);
        }
        echo '<form class="toolbar" method="get" action="' . url('admin/data-product-detail') . '">'
            . '<input type="hidden" name="from" value="' . e($from) . '"><input type="hidden" name="to" value="' . e($to) . '">'
            . '<input name="q" placeholder="搜索商品" value="' . e($q) . '"><button class="btn primary">查询</button>'
            . '<a class="btn" href="' . url('admin/data-product-detail?export=1&from=' . $from . '&to=' . $to) . '">导出 CSV</a></form>'
            . '<section class="adm-box"><table class="adm-table sortable"><tr><th>商品</th><th>访问量</th><th>加购数</th><th>下单数</th><th>销量</th><th>销售额</th><th>转化率</th></tr>';
        foreach ($rows as $r) {
            $conv = round(safe_div($r['order_cnt'], $r['views']) * 100, 2);
            echo '<tr><td>' . e($r['title']) . '</td><td>' . (int)$r['views'] . '</td><td>' . (int)$r['carts'] . '</td>'
                . '<td>' . (int)$r['order_cnt'] . '</td><td>' . (int)$r['sold'] . '</td><td>' . money_base($r['revenue']) . '</td><td>' . $conv . '%</td></tr>';
        }
        if (!$rows) echo '<tr><td colspan="7" class="muted">暂无数据</td></tr>';
        echo '</table></section>';
    }
    elseif ($key === 'data-page-views') {
        echo adm_range_form('admin/data-page-views');
        $rows = db_all("SELECT path, page_type, COUNT(DISTINCT session_id) uv, COUNT(*) pv,
            COALESCE(AVG(NULLIF(duration,0)),0) avg_dur
            FROM events WHERE event = 'pageview' AND created_at >= ? AND created_at < ?
            GROUP BY path, page_type ORDER BY pv DESC LIMIT 100", [$from, $toEx]);
        // 跳出：该 session 只有 1 次 pageview；转化订单：该 path session 后续 purchase（近似按 session 归属最后访问页）
        echo '<section class="adm-box"><p class="muted">停留时长由前端 beacon 上报（page_leave）；跳出率=该页访客中全站仅访问 1 页的占比；转化订单=访问过该页的 session 产生的订单数。</p>'
            . '<table class="adm-table"><tr><th>页面 URL</th><th>类型</th><th>UV</th><th>PV</th><th>平均停留(秒)</th><th>跳出率</th><th>转化订单</th></tr>';
        foreach ($rows as $r) {
            $bounce = db_one("SELECT COUNT(DISTINCT session_id) u FROM events WHERE event='pageview' AND path = ? AND created_at >= ? AND created_at < ?
                AND session_id IN (SELECT session_id FROM events WHERE event='pageview' AND created_at >= ? AND created_at < ? GROUP BY session_id HAVING COUNT(*) = 1)",
                [$r['path'], $from, $toEx, $from, $toEx]);
            $convOrders = db_one("SELECT COUNT(DISTINCT order_id) c FROM events WHERE event='purchase' AND order_id IS NOT NULL
                AND session_id IN (SELECT session_id FROM events WHERE event='pageview' AND path = ? AND created_at >= ? AND created_at < ?)",
                [$r['path'], $from, $toEx]);
            $bounceRate = round(safe_div($bounce['u'], $r['uv']) * 100, 1);
            echo '<tr><td>' . e($r['path'] ?: '/') . '</td><td>' . e($r['page_type'] ?: '-') . '</td><td>' . (int)$r['uv'] . '</td>'
                . '<td>' . (int)$r['pv'] . '</td><td>' . round((float)$r['avg_dur'], 1) . '</td><td>' . $bounceRate . '%</td>'
                . '<td>' . (int)$convOrders['c'] . '</td></tr>';
        }
        if (!$rows) echo '<tr><td colspan="7" class="muted">暂无数据，先打开前台逛一圈产生埋点。</td></tr>';
        echo '</table></section>';
    }
    elseif ($key === 'data-page-product') {
        echo adm_range_form('admin/data-page-product');
        echo '<section class="adm-box"><p class="muted">按落地页/专辑页统计商品曝光（页面访问）→ 商品点击（查看商品）→ 加购 → 下单。SPM 参数：链接加 ?spm=渠道.位置 即可在来源中区分，如 ?spm=fb.hero。</p>'
            . '<table class="adm-table"><tr><th>页面</th><th>曝光(访客)</th><th>商品点击</th><th>加购</th><th>下单</th><th>转化率</th></tr>';
        $pages = db_all("SELECT path, COUNT(DISTINCT session_id) uv FROM events WHERE event='pageview'
            AND (page_type IN ('collections','topics','landing','products','') OR path LIKE '%collections%' OR path LIKE '%topics%' OR path LIKE '%landing%')
            AND created_at >= ? AND created_at < ? GROUP BY path ORDER BY uv DESC LIMIT 50", [$from, $toEx]);
        foreach ($pages as $p) {
            $sub = "session_id IN (SELECT session_id FROM events WHERE event='pageview' AND path = ? AND created_at >= ? AND created_at < ?)";
            $clicks = db_one("SELECT COUNT(DISTINCT session_id) u FROM events WHERE event='view_product' AND $sub", [$p['path'], $from, $toEx]);
            $carts = db_one("SELECT COUNT(DISTINCT session_id) u FROM events WHERE event='add_to_cart' AND $sub", [$p['path'], $from, $toEx]);
            $orders = db_one("SELECT COUNT(DISTINCT order_id) c FROM events WHERE event='purchase' AND order_id IS NOT NULL AND $sub", [$p['path'], $from, $toEx]);
            $conv = round(safe_div($orders['c'], $p['uv']) * 100, 2);
            echo '<tr><td>' . e($p['path'] ?: '/') . '</td><td>' . (int)$p['uv'] . '</td><td>' . (int)$clicks['u'] . '</td>'
                . '<td>' . (int)$carts['u'] . '</td><td>' . (int)$orders['c'] . '</td><td>' . $conv . '%</td></tr>';
        }
        if (!$pages) echo '<tr><td colspan="6" class="muted">暂无数据</td></tr>';
        echo '</table></section>';
    }
    elseif ($key === 'data-apps') {
        echo adm_range_form('admin/data-apps');
        $plugins = db_all("SELECT * FROM plugins WHERE pkey IN ('countdown','gift','recommend','recent_purchase','marquee','float_button','coupon_popup','bundle','sticky_atc','exit_intent') ORDER BY enabled DESC, id ASC");
        echo '<section class="adm-box"><p class="muted">插件曝光/点击由前台插件埋点（plugin_view/plugin_click）统计；订单与金额为曝光 session 产生的订单（近似归因）。</p>'
            . '<table class="adm-table"><tr><th>应用/插件</th><th>状态</th><th>曝光</th><th>点击</th><th>订单</th><th>金额</th></tr>';
        foreach ($plugins as $pl) {
            $views = db_one("SELECT COUNT(*) c FROM events WHERE event='plugin_view' AND plugin_key = ? AND created_at >= ? AND created_at < ?", [$pl['pkey'], $from, $toEx]);
            $clicks = db_one("SELECT COUNT(*) c FROM events WHERE event='plugin_click' AND plugin_key = ? AND created_at >= ? AND created_at < ?", [$pl['pkey'], $from, $toEx]);
            $orders = db_one("SELECT COUNT(DISTINCT o.id) c, COALESCE(SUM(o.total),0) s FROM orders o
                JOIN events e ON e.event='purchase' AND e.order_id = o.id
                WHERE e.session_id IN (SELECT session_id FROM events WHERE event='plugin_view' AND plugin_key = ? AND created_at >= ? AND created_at < ?)
                AND o.status != 'cancelled'", [$pl['pkey'], $from, $toEx]);
            echo '<tr><td><strong>' . e($pl['name']) . '</strong> <span class="muted">' . e($pl['pkey']) . '</span></td>'
                . '<td>' . ($pl['enabled'] ? adm_badge('启用', 'st-paid') : adm_badge('停用')) . '</td>'
                . '<td>' . (int)$views['c'] . '</td><td>' . (int)$clicks['c'] . '</td><td>' . (int)$orders['c'] . '</td><td>' . money_base($orders['s']) . '</td></tr>';
        }
        echo '</table></section>';
    }
    elseif ($key === 'data-landing') {
        echo adm_range_form('admin/data-landing');
        echo '<section class="adm-box"><table class="adm-table"><tr><th>专题/落地页</th><th>访问</th><th>加购</th><th>订单</th><th>转化率</th><th>销售额</th></tr>';
        $items = [];
        foreach (db_all("SELECT title, slug FROM topics ORDER BY id DESC") as $t) $items[] = [$t['title'], '/topics/' . $t['slug']];
        foreach (db_all("SELECT name, slug FROM ab_tests ORDER BY id DESC") as $t) $items[] = [$t['name'] . '（A/B）', '/landing/' . $t['slug']];
        foreach ($items as $it) {
            $like = '%' . $it[1] . '%';
            $views = db_one("SELECT COUNT(DISTINCT session_id) u FROM events WHERE event='pageview' AND path LIKE ? AND created_at >= ? AND created_at < ?", [$like, $from, $toEx]);
            $sub = "session_id IN (SELECT session_id FROM events WHERE event='pageview' AND path LIKE ? AND created_at >= ? AND created_at < ?)";
            $carts = db_one("SELECT COUNT(DISTINCT session_id) u FROM events WHERE event='add_to_cart' AND $sub", [$like, $from, $toEx]);
            $orders = db_one("SELECT COUNT(DISTINCT o.id) c, COALESCE(SUM(o.total),0) s FROM orders o JOIN events e ON e.event='purchase' AND e.order_id=o.id
                WHERE e.$sub AND o.status != 'cancelled'", [$like, $from, $toEx]);
            $conv = round(safe_div($orders['c'], $views['u']) * 100, 2);
            echo '<tr><td>' . e($it[0]) . ' <span class="muted">' . e($it[1]) . '</span></td><td>' . (int)$views['u'] . '</td>'
                . '<td>' . (int)$carts['u'] . '</td><td>' . (int)$orders['c'] . '</td><td>' . $conv . '%</td><td>' . money_base($orders['s']) . '</td></tr>';
        }
        if (!$items) echo '<tr><td colspan="6" class="muted">暂无专题/落地页</td></tr>';
        echo '</table></section>';
    }
    elseif ($key === 'data-conversion') {
        echo adm_range_form('admin/data-conversion');
        $funnel = adm_funnel_data($from, $toEx);
        $days = max(1, (strtotime($toEx) - strtotime($from)) / 86400);
        $prevFrom = date('Y-m-d', strtotime($from) - $days * 86400);
        $prev = adm_funnel_data($prevFrom, $from);
        echo '<section class="adm-box"><h2>8 步转化漏斗（独立访客口径）</h2>' . adm_funnel_html($funnel)
            . '<table class="adm-table" style="margin-top:14px"><tr><th>步骤</th><th>本期人数</th><th>步间转化</th><th>上周期人数</th><th>变化</th></tr>';
        foreach ($funnel as $i => $s) {
            $step = ($i > 0 && $funnel[$i - 1]['users'] > 0) ? round($s['users'] / $funnel[$i - 1]['users'] * 100, 1) . '%' : '-';
            $chg = $prev[$i]['users'] > 0 ? round(($s['users'] - $prev[$i]['users']) / $prev[$i]['users'] * 100, 1) . '%' : ($s['users'] ? '新增' : '-');
            echo '<tr><td>' . e($s['label']) . '</td><td>' . $s['users'] . '</td><td>' . $step . '</td><td>' . $prev[$i]['users'] . '</td><td>' . $chg . '</td></tr>';
        }
        echo '</table><p class="muted">添加地址/物流/支付三步由结账页字段填写与选择触发上报。</p></section>';
    }
    elseif ($key === 'data-email') {
        echo adm_range_form('admin/data-email');
        $type = $_GET['type'] ?? '';
        $where = "created_at >= ? AND created_at < ?";
        $params = [$from, $toEx];
        if (in_array($type, ['abandoned', 'order', 'marketing'], true)) { $where .= " AND type = ?"; $params[] = $type; }
        $agg = db_one("SELECT COUNT(*) sent,
            SUM(CASE WHEN status IN ('sent','delivered','opened','clicked') THEN 1 ELSE 0 END) delivered,
            SUM(CASE WHEN opened_at IS NOT NULL THEN 1 ELSE 0 END) opened,
            SUM(CASE WHEN clicked_at IS NOT NULL THEN 1 ELSE 0 END) clicked,
            SUM(CASE WHEN status = 'unsubscribed' THEN 1 ELSE 0 END) unsub,
            COUNT(DISTINCT order_id) orders, COALESCE(SUM(amount),0) amount
            FROM email_log WHERE $where", $params);
        echo '<form class="toolbar" method="get" action="' . url('admin/data-email') . '">'
            . '<input type="hidden" name="from" value="' . e($from) . '"><input type="hidden" name="to" value="' . e($to) . '">'
            . '<select name="type"><option value="">全部类型</option>'
            . '<option value="abandoned"' . ($type === 'abandoned' ? ' selected' : '') . '>弃单邮件</option>'
            . '<option value="order"' . ($type === 'order' ? ' selected' : '') . '>订单邮件</option>'
            . '<option value="marketing"' . ($type === 'marketing' ? ' selected' : '') . '>营销邮件</option></select>'
            . '<button class="btn primary">筛选</button></form>'
            . '<div class="adm-cards">'
            . '<div class="adm-card"><span>发送量</span><strong>' . (int)$agg['sent'] . '</strong><em>本站邮件发送日志</em></div>'
            . '<div class="adm-card"><span>送达</span><strong>' . (int)$agg['delivered'] . '</strong><em>SMTP 接受即记送达</em></div>'
            . '<div class="adm-card"><span>打开 / 点击</span><strong>' . (int)$agg['opened'] . ' / ' . (int)$agg['clicked'] . '</strong><em>需邮件服务商回传才有数</em></div>'
            . '<div class="adm-card"><span>退订</span><strong>' . (int)$agg['unsub'] . '</strong><em></em></div>'
            . '<div class="adm-card"><span>带来订单 / 金额</span><strong>' . (int)$agg['orders'] . '</strong><em>' . money_base($agg['amount']) . '</em></div></div>'
            . '<section class="adm-box"><p class="muted">配置 SMTP 后，邮件发送、打开与点击数据将在此汇总。配置入口：「系统设置 → 邮件通知」。</p>'
            . '<table class="adm-table"><tr><th>类型</th><th>收件人</th><th>主题</th><th>状态</th><th>时间</th></tr>';
        foreach (db_all("SELECT * FROM email_log WHERE $where ORDER BY id DESC LIMIT 50", $params) as $r) {
            echo '<tr><td>' . e($r['type']) . '</td><td>' . e(mask_email($r['recipient'])) . '</td><td>' . e($r['subject']) . '</td>'
                . '<td>' . e($r['status']) . '</td><td class="muted">' . adm_dt($r['created_at']) . '</td></tr>';
        }
        echo '</table></section>';
    }
    elseif ($key === 'data-ab') {
        echo adm_range_form('admin/data-ab');
        $tests = db_all("SELECT * FROM ab_tests ORDER BY id DESC");
        echo '<section class="adm-box"><table class="adm-table"><tr><th>实验</th><th>版本</th><th>访问</th><th>加购</th><th>订单</th><th>转化率</th><th>销售额</th><th>显著性提示</th></tr>';
        foreach ($tests as $t) {
            foreach (['A', 'B'] as $v) {
                $views = db_one("SELECT COUNT(DISTINCT session_id) u FROM events WHERE ab_test_id = ? AND ab_variant = ? AND event = 'pageview' AND created_at >= ? AND created_at < ?", [$t['id'], $v, $from, $toEx]);
                $carts = db_one("SELECT COUNT(DISTINCT session_id) u FROM events WHERE ab_test_id = ? AND ab_variant = ? AND event = 'add_to_cart' AND created_at >= ? AND created_at < ?", [$t['id'], $v, $from, $toEx]);
                $orders = db_one("SELECT COUNT(DISTINCT order_id) c, COALESCE(SUM(amount),0) s FROM events WHERE ab_test_id = ? AND ab_variant = ? AND event = 'purchase' AND created_at >= ? AND created_at < ?", [$t['id'], $v, $from, $toEx]);
                $conv = round(safe_div($orders['c'], $views['u']) * 100, 2);
                $sig = $views['u'] < 100 ? '样本不足（访问<100），结论不可靠' : '样本量可参考';
                echo '<tr><td>' . e($t['name']) . '</td><td>' . $v . '</td><td>' . (int)$views['u'] . '</td><td>' . (int)$carts['u'] . '</td>'
                    . '<td>' . (int)$orders['c'] . '</td><td>' . $conv . '%</td><td>' . money_base($orders['s']) . '</td><td class="muted">' . $sig . '</td></tr>';
            }
        }
        if (!$tests) echo '<tr><td colspan="8" class="muted">暂无 A/B 实验，在「店铺装修 → 落地页A/B」创建。</td></tr>';
        echo '</table></section>';
    }
    adm_footer();
}

// ================= 商品批量编辑 / 工具 =================
function bulk_edit_fields() {
    return [
        'title' => '标题', 'subtitle' => '副标题', 'description' => '描述', 'price' => '价格',
        'compare_price' => '原价', 'cost_price' => '成本价', 'stock' => '库存', 'sku' => 'SKU',
        'barcode' => '条码', 'weight' => '重量', 'status' => '状态', 'category_id' => '分类',
        'collections' => '专辑', 'tags' => '标签', 'supplier' => '供应商', 'product_type' => '类型',
        'seo_title' => 'SEO标题', 'seo_desc' => 'SEO描述', 'slug' => 'URL', 'sort_order' => '排序',
        'is_virtual' => '虚拟商品',
    ];
}
function adm_bulk_edit() {
    adm_require_perm('products');
    $fields = bulk_edit_fields();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $rows = $_POST['rows'] ?? [];
        $n = 0;
        foreach ($rows as $id => $vals) {
            $id = (int)$id;
            $p = db_one("SELECT * FROM products WHERE id = ?", [$id]);
            if (!$p) continue;
            $set = []; $params = [];
            foreach (['title','subtitle','description','sku','barcode','supplier','product_type','seo_title','seo_desc'] as $f) {
                if (array_key_exists($f, $vals)) { $set[] = "$f = ?"; $params[] = trim((string)$vals[$f]); }
            }
            foreach (['price','compare_price','cost_price','weight'] as $f) {
                if (array_key_exists($f, $vals)) { $set[] = "$f = ?"; $params[] = (float)$vals[$f]; }
            }
            foreach (['stock','sort_order'] as $f) {
                if (array_key_exists($f, $vals)) { $set[] = "$f = ?"; $params[] = (int)$vals[$f]; }
            }
            if (array_key_exists('status', $vals)) { $set[] = "status = ?"; $params[] = $vals['status'] === 'active' ? 'active' : 'draft'; }
            if (array_key_exists('category_id', $vals)) { $set[] = "category_id = ?"; $params[] = $vals['category_id'] !== '' ? (int)$vals['category_id'] : null; }
            if (array_key_exists('is_virtual', $vals)) { $set[] = "is_virtual = ?"; $params[] = !empty($vals['is_virtual']) ? 1 : 0; }
            if (array_key_exists('featured', $vals)) { $set[] = "featured = ?"; $params[] = !empty($vals['featured']) ? 1 : 0; }
            if (array_key_exists('slug', $vals) && trim((string)$vals['slug']) !== '') {
                $slug = slugify($vals['slug']);
                $exists = db_one("SELECT id FROM products WHERE slug = ? AND id != ?", [$slug, $id]);
                if (!$exists) { $set[] = "slug = ?"; $params[] = $slug; }
            }
            if ($set) {
                $params[] = $id;
                db_exec("UPDATE products SET " . implode(', ', $set) . " WHERE id = ?", $params);
            }
            if (array_key_exists('tags', $vals)) sync_product_tags($id, (string)$vals['tags']);
            if (array_key_exists('collections', $vals)) {
                db_exec("DELETE FROM collection_products WHERE product_id = ?", [$id]);
                $colIds = is_array($vals['collections']) ? $vals['collections'] : explode(',', (string)$vals['collections']);
                foreach (array_filter(array_map('intval', $colIds)) as $cid) {
                    db_exec("INSERT INTO collection_products (collection_id, product_id, sort) VALUES (?, ?, 0)", [$cid, $id]);
                }
            }
            $n++;
        }
        adm_log('商品管理', '批量编辑保存 ' . $n . ' 个商品');
        flash('批量编辑已保存：' . $n . ' 个商品');
        redirect('admin/products');
    }
    $ids = array_filter(array_map('intval', explode(',', $_GET['ids'] ?? '')));
    if (!$ids) {
        $rows = db_all("SELECT * FROM products ORDER BY id DESC LIMIT 50");
    } else {
        $rows = db_all("SELECT * FROM products WHERE id IN (" . implode(',', $ids) . ") ORDER BY id ASC");
    }
    $show = array_filter(explode(',', $_GET['cols'] ?? ''));
    if (!$show) $show = ['title','price','compare_price','cost_price','stock','sku','barcode','weight','status','category_id','tags','seo_title','slug','sort_order'];
    $categories = db_all("SELECT * FROM categories ORDER BY sort ASC, id ASC");
    $collections = db_all("SELECT * FROM collections ORDER BY id ASC");
    adm_header('商品批量编辑', '<a class="btn" href="' . url('admin/products') . '">返回商品列表</a>');
    echo '<form method="get" action="' . url('admin/bulk-edit') . '" class="adm-box"><h2>编辑表头（勾选显示列）</h2>'
        . '<input type="hidden" name="ids" value="' . e(implode(',', $ids)) . '"><div class="check-grid">';
    foreach ($fields as $k => $label) {
        echo '<label class="check"><input type="checkbox" name="col[]" value="' . $k . '"' . (in_array($k, $show, true) ? ' checked' : '') . '> ' . $label . '</label>';
    }
    echo '</div><p><button class="btn" type="submit" onclick="var cols=[].slice.call(this.form.querySelectorAll(\'input[name=col\\\\[\\\\]]:checked\')).map(function(c){return c.value}).join(\',\');location.href=\'' . url('admin/bulk-edit') . '?ids=' . e(implode(',', $ids)) . '&cols=\'+encodeURIComponent(cols);return false;">应用表头</button></p></form>';
    echo '<form method="post">' . csrf_field() . '<section class="adm-box bulk-edit-box"><div class="table-scroll"><table class="adm-table bulk-table"><tr><th>ID</th>';
    foreach ($show as $f) echo '<th>' . e($fields[$f] ?? $f) . '</th>';
    echo '</tr>';
    foreach ($rows as $p) {
        echo '<tr><td>' . $p['id'] . '</td>';
        foreach ($show as $f) {
            $name = 'rows[' . $p['id'] . '][' . $f . ']';
            if ($f === 'status') {
                echo '<td><select name="' . $name . '"><option value="active"' . ($p['status'] === 'active' ? ' selected' : '') . '>在售</option>'
                    . '<option value="draft"' . ($p['status'] !== 'active' ? ' selected' : '') . '>草稿</option></select></td>';
            } elseif ($f === 'category_id') {
                echo '<td><select name="' . $name . '"><option value="">无</option>';
                foreach ($categories as $c) echo '<option value="' . $c['id'] . '"' . ((int)$p['category_id'] === (int)$c['id'] ? ' selected' : '') . '>' . e($c['name']) . '</option>';
                echo '</select></td>';
            } elseif ($f === 'collections') {
                $cids = array_column(db_all("SELECT collection_id FROM collection_products WHERE product_id = ?", [$p['id']]), 'collection_id');
                echo '<td><select name="' . $name . '[]" multiple size="3" title="按住 Ctrl/⌘ 多选专辑">';
                foreach ($collections as $c) echo '<option value="' . $c['id'] . '"' . (in_array($c['id'], $cids) ? ' selected' : '') . '>' . e($c['title']) . '</option>';
                echo '</select></td>';
            } elseif ($f === 'description') {
                echo '<td><textarea name="' . $name . '" rows="2">' . e($p['description']) . '</textarea></td>';
            } elseif (in_array($f, ['is_virtual', 'featured'], true)) {
                echo '<td><input type="hidden" name="' . $name . '" value="0"><input type="checkbox" name="' . $name . '" value="1"' . (!empty($p[$f]) ? ' checked' : '') . '></td>';
            } elseif (in_array($f, ['price','compare_price','cost_price','weight'], true)) {
                echo '<td><input type="number" step="0.01" name="' . $name . '" value="' . e($p[$f] ?? 0) . '"></td>';
            } elseif (in_array($f, ['stock','sort_order'], true)) {
                echo '<td><input type="number" name="' . $name . '" value="' . e($p[$f] ?? 0) . '"></td>';
            } else {
                echo '<td><input name="' . $name . '" value="' . e($p[$f] ?? '') . '"></td>';
            }
        }
        echo '</tr>';
    }
    if (!$rows) echo '<tr><td class="muted">暂无商品</td></tr>';
    echo '</table></div><p><button class="btn primary" type="submit">保存全部</button></p></section></form>';
    adm_footer();
}
function adm_product_tools() {
    adm_require_perm('products');
    $msg = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        if ($action === 'import_images') {
            // 批量导入图片：每行 商品ID或SKU,图片URL
            $lines = array_filter(array_map('trim', explode("\n", $_POST['lines'] ?? '')));
            $ok = 0; $errors = [];
            foreach ($lines as $line) {
                $parts = array_map('trim', explode(',', $line, 2));
                if (count($parts) < 2) { $errors[] = $line . '（格式应为 商品ID,图片URL）'; continue; }
                $p = is_numeric($parts[0])
                    ? db_one("SELECT * FROM products WHERE id = ?", [(int)$parts[0]])
                    : db_one("SELECT * FROM products WHERE sku = ?", [$parts[0]]);
                if (!$p) { $errors[] = $line . '（商品不存在）'; continue; }
                if (!preg_match('#^https?://#', $parts[1])) { $errors[] = $line . '（图片需为 http/https URL）'; continue; }
                $sort = db_one("SELECT COALESCE(MAX(sort),0)+1 s FROM product_images WHERE product_id = ?", [$p['id']]);
                db_exec("INSERT INTO product_images (product_id, path, sort) VALUES (?, ?, ?)", [$p['id'], $parts[1], (int)$sort['s']]);
                $ok++;
            }
            adm_task('import', '批量导入商品图片', "成功 {$ok}，失败 " . count($errors));
            adm_log('商品管理', '批量导入图片成功 ' . $ok . ' 张');
            $msg = '批量导入图片完成：成功 ' . $ok . ' 张' . ($errors ? '；失败：' . implode('；', $errors) : '');
        } elseif ($action === 'collect') {
            $urlIn = trim($_POST['url'] ?? '');
            $result = collect_product_from_url($urlIn);
            $msg = $result;
        } elseif ($action === 'variant_images') {
            $pid = (int)($_POST['product_id'] ?? 0);
            $optionValue = trim($_POST['option_value'] ?? '');
            $image = trim($_POST['image'] ?? '');
            if ($pid && $optionValue !== '' && $image !== '') {
                db_exec("UPDATE variants SET image = ? WHERE product_id = ? AND (option1 = ? OR option2 = ?)",
                    [$image, $pid, $optionValue, $optionValue]);
                global $DB;
                $msg = '已按选项值「' . $optionValue . '」批量绑图到变体。';
                adm_log('商品管理', '变体批量绑图 商品#' . $pid . ' 选项 ' . $optionValue);
            } else $msg = '请填写商品、选项值和图片 URL。';
        }
    }
    
    adm_header('商品工具', '<a class="btn" href="' . url('admin/products') . '">返回商品列表</a>');
    if ($msg) echo '<div class="adm-flash">' . e($msg) . '</div>';
    echo '<div class="dash-row"><section class="adm-box"><h2>批量导入图片（URL 列表）</h2>'
        . '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="action" value="import_images">'
        . '<label>每行一条：商品ID或SKU,图片URL<textarea name="lines" rows="6" placeholder="1,https://example.com/a.jpg&#10;SKU-001,https://example.com/b.jpg"></textarea></label>'
        . '<p><button class="btn primary" type="submit">导入图片</button></p></form></section>'
        . '<section class="adm-box"><h2>商品采集（URL 导入基础信息）</h2>'
        . '<p class="muted">抓取目标页面的标题（og:title/title）、价格（og:price/price 元信息）与主图（og:image），生成草稿商品。对方有反爬/登录墙时会失败并明示，不绕过。</p>'
        . '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="action" value="collect">'
        . '<label>商品页面 URL<input name="url" placeholder="https://example.com/product/123" required></label>'
        . '<p><button class="btn primary" type="submit">采集为草稿商品</button></p></form></section></div>'
        . '<div class="dash-row"><section class="adm-box"><h2>变体图片按选项值批量绑图</h2>'
        . '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="action" value="variant_images">'
        . adm_product_picker('product_id', 0, '商品')
        . '<label>选项值（如 Black / Red）<input name="option_value" required></label>'
        . adm_image_picker('image', '', '变体图片')
        . '<p><button class="btn primary" type="submit">批量绑图</button></p></form></section>'
        . '<section class="adm-box"><h2>快速结账链接</h2><p class="muted">在商品编辑页可生成直达结账链接与二维码；买家打开后自动加购并进入结账。</p>'
        . adm_product_picker('quick_slug', '', '选择商品', 'slug', 'quickProduct')
        . '<p><a class="btn" href="#" onclick="location.href=\'' . url('admin/quick-checkout') . '?slug=\'+encodeURIComponent(document.getElementById(\'quickProduct\').value);return false;">生成链接与二维码</a></p></section></div>';
    adm_footer();
}
function collect_product_from_url($urlIn) {
    if (!preg_match('#^https?://#', $urlIn)) return '采集失败：URL 需以 http/https 开头。';
    $host = parse_url($urlIn, PHP_URL_HOST);
    if (!$host || (function_exists('proxy_target_allowed') && !proxy_target_allowed($urlIn))) {
        return '采集失败：不允许采集内网/localhost 地址。';
    }
    $html = '';
    if (function_exists('curl_init')) {
        $ch = curl_init($urlIn);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3, CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; ShopLiteCollector/1.2)']);
        $html = (string)curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code >= 400 || $html === '') return '采集失败：目标页面返回 HTTP ' . $code . '（可能有反爬或登录墙），未生成商品。';
    } else {
        $html = (string)@file_get_contents($urlIn);
        if ($html === '') return '采集失败：无法抓取目标页面，未生成商品。';
    }
    $pick = function ($patterns) use ($html) {
        foreach ($patterns as $pat) if (preg_match($pat, $html, $m)) return trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
        return '';
    };
    $title = $pick(['/<meta[^>]+property=["\']og:title["\'][^>]+content=["\']([^"\']+)["\']/i',
                    '/<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']og:title["\']/i',
                    '/<title>([^<]+)<\/title>/i']);
    $image = $pick(['/<meta[^>]+property=["\']og:image["\'][^>]+content=["\']([^"\']+)["\']/i',
                    '/<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']og:image["\']/i']);
    $priceStr = $pick(['/<meta[^>]+property=["\'](?:og:price:amount|product:price:amount)["\'][^>]+content=["\']([\d.]+)["\']/i',
                       '/"price"\s*:\s*"?([\d.]+)"?/']);
    if ($title === '') return '采集失败：页面未找到标题（og:title/title），未生成商品。';
    $slug = slugify($title) . '-' . substr(md5(uniqid('', true)), 0, 4);
    db_exec("INSERT INTO products (slug, title, description, price, stock, status, seo_title) VALUES (?, ?, ?, ?, 0, 'draft', ?)",
        [$slug, $title, 'Collected from ' . $urlIn, (float)$priceStr, $title]);
    global $DB;
    $pid = $DB->lastInsertId();
    if ($image) db_exec("INSERT INTO product_images (product_id, path, sort) VALUES (?, ?, 0)", [$pid, $image]);
    adm_task('import', '商品采集', $title);
    adm_log('商品管理', '采集商品 ' . $title);
    return '采集成功：已生成草稿商品「' . $title . '」（价格 ' . money_base((float)$priceStr) . '），请到商品管理完善后上架。';
}
function adm_quick_checkout() {
    adm_require_perm('products');
    $slug = trim($_GET['slug'] ?? '');
    $product = $slug ? db_one("SELECT * FROM products WHERE slug = ?", [$slug]) : null;
    if (!$product) { adm_header('快速结账链接'); echo '<section class="adm-box"><p>商品不存在。</p></section>'; adm_footer(); return; }
    $variants = db_all("SELECT * FROM variants WHERE product_id = ? ORDER BY id ASC", [$product['id']]);
    $vid = (int)($_GET['variant'] ?? ($variants[0]['id'] ?? 0));
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    // 短链接：/qc?id=商品ID&v=变体ID，二维码密度低、好扫（旧 quick-checkout 长链接仍兼容）
    $link = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . url('qc?id=' . (int)$product['id'] . ($vid ? '&v=' . $vid : ''));
    adm_header('快速结账链接', '<a class="btn" href="' . url('admin/product-edit?id=' . $product['id']) . '">返回编辑商品</a>');
    echo '<section class="adm-box"><h2>' . e($product['title']) . '</h2>';
    if ($variants) {
        echo '<form method="get" action="' . url('admin/quick-checkout') . '" class="toolbar">'
            . '<input type="hidden" name="slug" value="' . e($slug) . '"><label>变体 <select name="variant">';
        foreach ($variants as $v) {
            $label = trim($v['option1'] . ($v['option2'] ? ' / ' . $v['option2'] : ''));
            echo '<option value="' . $v['id'] . '"' . ($vid === (int)$v['id'] ? ' selected' : '') . '>' . e($label) . ' · ' . money_base($v['price']) . '</option>';
        }
        echo '</select></label><button class="btn primary">生成</button></form>';
    }
    $selVariant = null;
    foreach ($variants as $v) if ((int)$v['id'] === $vid) $selVariant = $v;
    $qcImg = !empty($selVariant['image']) ? $selVariant['image'] : product_image($product);
    $qcPrice = $selVariant ? $selVariant['price'] : ($product['price'] ?? 0);
    $qcSku = $selVariant['sku'] ?? ($product['sku'] ?? '');
    $qcOpt = $selVariant ? trim(($selVariant['option1'] ?? '') . (!empty($selVariant['option2']) ? ' / ' . $selVariant['option2'] : '') . (!empty($selVariant['option3']) ? ' / ' . $selVariant['option3'] : '')) : '';
    echo '<div style="display:grid;grid-template-columns:minmax(0,1fr) 240px;gap:24px;align-items:start" class="qc-grid">'
        . '<div><div style="display:flex;gap:16px;align-items:center;margin-bottom:18px">'
        . '<img src="' . e(img_src($qcImg)) . '" alt="" style="width:84px;height:84px;object-fit:cover;border-radius:10px;border:1px solid #e5e2da;flex:none">'
        . '<div style="min-width:0"><div style="font-size:17px;font-weight:650;line-height:1.35">' . e($product['title']) . '</div>'
        . '<div class="muted" style="margin-top:4px">' . ($qcOpt !== '' ? e($qcOpt) . ' · ' : '') . money_base($qcPrice) . ($qcSku !== '' ? ' · SKU: ' . e($qcSku) : '') . '</div></div></div>'
        . '<label style="display:block;font-weight:600;margin-bottom:8px">直达结账链接</label>'
        . '<div style="display:flex;gap:10px;align-items:stretch">'
        . '<input id="qcLink" readonly value="' . e($link) . '" onclick="this.select()" style="flex:1;min-width:0;width:100%;height:46px;padding:0 14px;border:1px solid #c9c5ba;border-radius:9px;font-size:14px;background:#faf9f6">'
        . '<button type="button" class="btn primary" id="qcCopy" style="flex:none;height:46px;padding:0 22px">复制链接</button>'
        . '<a class="btn" href="' . e($link) . '" target="_blank" rel="noopener" style="flex:none;height:46px;display:inline-flex;align-items:center;padding:0 18px">打开链接</a></div>'
        . '<p class="muted" id="qcTip" style="margin-top:10px">买家打开后自动加购并进入结账页，可发给客户或投放到广告/社媒。</p></div>'
        . '<div class="qr-box" style="text-align:center;border:1px solid #e5e2da;border-radius:12px;padding:18px 12px">' . qr_svg($link, 190)
        . '<p class="muted" style="margin:10px 0">扫码打开后自动加购并进入结账页。</p>'
        . '<button type="button" class="btn" id="qcDownload">下载二维码</button></div></div>'
        . '<script>(function(){var b=document.getElementById("qcCopy"),i=document.getElementById("qcLink"),t=document.getElementById("qcTip");'
        . 'b.addEventListener("click",function(){function ok(){b.textContent="已复制 ✓";t.textContent="链接已复制到剪贴板。";setTimeout(function(){b.textContent="复制链接";},2000);}'
        . 'if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(i.value).then(ok,function(){i.select();document.execCommand("copy");ok();});}'
        . 'else{i.select();document.execCommand("copy");ok();}});'
        . 'var d=document.getElementById("qcDownload");if(d)d.addEventListener("click",function(){var svg=document.querySelector(".sl-qr-svg");if(!svg)return;'
        . 'var xml=new XMLSerializer().serializeToString(svg);var img=new Image();'
        . 'img.onload=function(){var c=document.createElement("canvas");c.width=800;c.height=800;var x=c.getContext("2d");x.fillStyle="#fff";x.fillRect(0,0,800,800);x.drawImage(img,0,0,800,800);'
        . 'var a=document.createElement("a");a.download="quick-checkout-qr.png";a.href=c.toDataURL("image/png");a.click();};'
        . 'img.src="data:image/svg+xml;charset=utf-8,"+encodeURIComponent(xml);});})();</script>'
        . '<style>@media(max-width:900px){.qc-grid{grid-template-columns:1fr!important}}</style></section>';
    adm_footer();
}

// ================= 评论设置 / 积分设置 =================
function adm_review_settings() {
    adm_require_perm('reviews');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        foreach (['review_enabled','review_require_approval','review_buyers_only','review_show_rating'] as $k) {
            save_setting($k, isset($_POST[$k]) ? '1' : '0');
        }
        save_setting('review_per_page', (string)max(1, (int)($_POST['review_per_page'] ?? 10)));
        save_setting('review_sensitive_words', trim($_POST['review_sensitive_words'] ?? ''));
        save_setting('review_auto_approve_stars', (string)max(0, min(5, (int)($_POST['review_auto_approve_stars'] ?? 0))));
        adm_log('商品评论', '保存评论设置');
        flash('评论设置已保存，前台即时生效');
        redirect('admin/review-settings');
    }
    $chk = function ($k) { return setting($k, $k === 'review_buyers_only' ? '1' : '0') === '1' ? ' checked' : ''; };
    adm_header('评论设置', '<a class="btn" href="' . url('admin/reviews') . '">返回评论列表</a>');
    echo '<form method="post" class="adm-form">' . csrf_field() . '<section class="adm-box"><h2>商品评论设置</h2>'
        . '<label class="check"><input type="checkbox" name="review_enabled" value="1"' . $chk('review_enabled') . '> 开启评论（关闭后前台不显示评论区）</label>'
        . '<label class="check"><input type="checkbox" name="review_require_approval" value="1"' . $chk('review_require_approval') . '> 评论需审核后展示</label>'
        . '<label class="check"><input type="checkbox" name="review_buyers_only" value="1"' . $chk('review_buyers_only') . '> 仅购买者可评（需注册登录且买过该商品，订单已付款/已发货/已完成；默认开启）</label>'
        . '<label class="check"><input type="checkbox" name="review_show_rating" value="1"' . $chk('review_show_rating') . '> 展示评分星级</label>'
        . '<div class="grid3"><label>每页条数<input type="number" name="review_per_page" value="' . e(setting('review_per_page', 10)) . '"></label>'
        . '<label>自动通过星级（0=不自动，填 4 表示 ≥4 星自动通过）<input type="number" min="0" max="5" name="review_auto_approve_stars" value="' . e(setting('review_auto_approve_stars', 0)) . '"></label></div>'
        . '<label>敏感词（逗号分隔，命中直接拦截）<input name="review_sensitive_words" value="' . e(setting('review_sensitive_words')) . '"></label>'
        . '<p><button class="btn primary" type="submit">保存设置</button></p></section></form>';
    adm_footer();
}
function adm_points_settings() {
    adm_require_perm('points');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        save_setting('points_enabled', isset($_POST['points_enabled']) ? '1' : '0');
        save_setting('points_per_dollar', (string)max(0, (float)($_POST['points_per_dollar'] ?? 1)));
        save_setting('points_register_bonus', (string)max(0, (int)($_POST['points_register_bonus'] ?? 0)));
        save_setting('points_review_bonus', (string)max(0, (int)($_POST['points_review_bonus'] ?? 0)));
        save_setting('points_redeem_rate', (string)max(1, (int)($_POST['points_redeem_rate'] ?? 100)));
        save_setting('points_redeem_max_pct', (string)max(0, min(100, (int)($_POST['points_redeem_max_pct'] ?? 30))));
        save_setting('points_expiry_days', (string)max(0, (int)($_POST['points_expiry_days'] ?? 0)));
        save_setting('points_name', trim($_POST['points_name'] ?? 'Points') ?: 'Points');
        adm_log('积分', '保存积分设置');
        flash('积分设置已保存');
        redirect('admin/points-settings');
    }
    adm_header('积分设置', '<a class="btn" href="' . url('admin/points') . '">返回积分明细</a>');
    echo '<form method="post" class="adm-form">' . csrf_field() . '<section class="adm-box"><h2>积分体系设置</h2>'
        . '<label class="check"><input type="checkbox" name="points_enabled" value="1"' . (setting('points_enabled', '1') === '1' ? ' checked' : '') . '> 开启积分</label>'
        . '<div class="grid3"><label>消费得积分（每 1 元得）<input type="number" step="0.1" name="points_per_dollar" value="' . e(setting('points_per_dollar', 1)) . '"></label>'
        . '<label>注册赠送积分<input type="number" name="points_register_bonus" value="' . e(setting('points_register_bonus', 0)) . '"></label>'
        . '<label>评论赠送积分（审核通过后）<input type="number" name="points_review_bonus" value="' . e(setting('points_review_bonus', 0)) . '"></label></div>'
        . '<div class="grid3"><label>抵扣比例（多少积分 = 1 元）<input type="number" name="points_redeem_rate" value="' . e(setting('points_redeem_rate', 100)) . '"></label>'
        . '<label>单笔抵扣上限（占小计 %）<input type="number" name="points_redeem_max_pct" value="' . e(setting('points_redeem_max_pct', 30)) . '"></label>'
        . '<label>积分有效期（天，0=不过期）<input type="number" name="points_expiry_days" value="' . e(setting('points_expiry_days', 0)) . '"></label></div>'
        . '<label>积分名称（前台显示）<input name="points_name" value="' . e(setting('points_name', 'Points')) . '"></label>'
        . '<p class="muted">结账页登录顾客可填使用积分抵扣，汇总逐行显示；过期积分在顾客下次登录/下单时清理。</p>'
        . '<p><button class="btn primary" type="submit">保存设置</button></p></section></form>';
    adm_footer();
}

// ================= 营销补齐 =================
function adm_promo_status($r) {
    $now = date('Y-m-d H:i:s');
    if (!empty($r['starts_at']) && $r['starts_at'] > $now) return ['not_started', '未开始'];
    if (!empty($r['expires_at']) && $r['expires_at'] < $now) return ['ended', '已结束'];
    return ['ongoing', '进行中'];
}
function adm_promo_rule_desc($r) {
    $labels = promo_kind_labels();
    $kind = promo_kind_of($r);
    $tiers = json_decode($r['tiers'] ?? '', true);
    $cur = strtoupper(setting('currency', 'USD'));
    $fmtTier = function ($t) use ($kind, $cur) {
        $thr = (float)($t['threshold'] ?? 0); $val = (float)($t['value'] ?? 0);
        switch ($kind) {
            case 'amount_fixed': return '满 ' . $thr . ' ' . $cur . ' 减 ' . $val . ' ' . $cur;
            case 'amount_percent': return '满 ' . $thr . ' ' . $cur . ' 减 ' . $val . '%';
            case 'qty_fixed': return '满 ' . (int)$thr . ' 件减 ' . $val . ' ' . $cur;
            case 'qty_percent': return '满 ' . (int)$thr . ' 件减 ' . $val . '%';
            case 'nth_item': return '第 ' . (int)$thr . ' 件 ' . $val . ' 折';
            case 'qty_fixed_price': return '满 ' . (int)$thr . ' 件一口价 ' . $val . ' ' . $cur;
            case 'amount_free_item': return '满 ' . $thr . ' ' . $cur . ' 免 ' . (int)$val . ' 件';
            case 'ship_fixed': return '运费立减 ' . $val . ' ' . $cur;
            case 'ship_percent': return '运费减 ' . $val . '%';
            case 'ship_free': return '免运费';
        }
        return '';
    };
    if (is_array($tiers) && $tiers) {
        $parts = [];
        foreach ($tiers as $t) $parts[] = $fmtTier($t);
        return implode('；', $parts) . (!empty($r['uncapped']) ? '（上不封顶）' : '');
    }
    $thr = in_array($kind, ['qty_fixed', 'qty_percent', 'nth_item', 'qty_fixed_price'], true)
        ? (float)(!empty($r['qty_threshold']) ? $r['qty_threshold'] : $r['threshold']) : (float)$r['threshold'];
    return $fmtTier(['threshold' => $thr, 'value' => (float)$r['value']]) . (!empty($r['uncapped']) ? '（上不封顶）' : '');
}
function adm_scope_label($r) {
    return ['all' => '全店商品', 'products' => '指定商品', 'collections' => '指定专辑'][$r['scope_type'] ?? 'all'] ?? '全店商品';
}
function adm_mkt_tabs($base, $tab, $q) {
    $tabs = ['all' => '全部', 'not_started' => '未开始', 'ongoing' => '进行中', 'ended' => '已结束'];
    $h = '<div class="filter-tabs adm-tabs">';
    foreach ($tabs as $k => $label) {
        $h .= '<a href="' . url($base . '?tab=' . $k . ($q !== '' ? '&q=' . urlencode($q) : '')) . '"'
            . ($tab === $k ? ' class="on"' : '') . '>' . $label . '</a>';
    }
    return $h . '</div>';
}
function adm_mkt_search($base, $tab, $q, $placeholder) {
    return '<form class="filter-bar" method="get" action="' . url($base) . '">'
        . '<input type="hidden" name="tab" value="' . e($tab) . '">'
        . '<span class="search-combo"><span class="search-count-wrap">'
        . '<input type="search" name="q" maxlength="32" placeholder="' . e($placeholder) . '" value="' . e($q) . '" data-count-input>'
        . '<span class="cnt" data-count-label>' . mb_strlen($q) . '/32</span></span>'
        . '<button class="btn" type="submit" aria-label="搜索">⌕</button></span>'
        . ($q !== '' ? '<a class="btn" href="' . url($base . '?tab=' . $tab) . '">重置</a>' : '')
        . '</form>'
        . '<script>document.querySelectorAll("[data-count-input]").forEach(function(i){'
        . 'var l=i.parentElement.querySelector("[data-count-label]");'
        . 'i.addEventListener("input",function(){l.textContent=i.value.length+"/32";});});</script>';
}
// ===== 适用范围选择器：弹窗选商品/专辑，不手填 ID；保存仍为逗号 ID 串兼容旧数据 =====
function adm_scope_picker($scopeType, $scopeIds, $excludeIds) {
    $products = db_all("SELECT id, title, price, image, status FROM products ORDER BY id DESC LIMIT 1000");
    $collections = db_all("SELECT c.id, c.title, c.slug, (SELECT COUNT(*) FROM collection_products cp WHERE cp.collection_id = c.id) AS cnt FROM collections c ORDER BY c.sort_order, c.id");
    $data = [
        'products' => array_map(function ($p) {
            return ['id' => (int)$p['id'], 'title' => $p['title'], 'sub' => money($p['price']) . ($p['status'] !== 'active' ? ' · 草稿' : ''), 'img' => $p['image'] ?? ''];
        }, $products),
        'collections' => array_map(function ($c) {
            return ['id' => (int)$c['id'], 'title' => $c['title'], 'sub' => '/collections/' . $c['slug'] . ' · ' . (int)$c['cnt'] . ' 件商品', 'img' => ''];
        }, $collections),
    ];
    $uid = 'scope' . substr(md5(uniqid('', true)), 0, 8);
    $h = '<div class="scope-picker" id="' . $uid . '">'
        . '<input type="hidden" name="scope_ids" value="' . e($scopeIds) . '" data-scope-ids>'
        . '<input type="hidden" name="exclude_ids" value="' . e($excludeIds) . '" data-exclude-ids>'
        . '<div class="grid3"><label style="margin-top:0">范围<select name="scope_type" data-scope-type>'
        . '<option value="all"' . ($scopeType === 'all' ? ' selected' : '') . '>全店商品</option>'
        . '<option value="products"' . ($scopeType === 'products' ? ' selected' : '') . '>指定商品</option>'
        . '<option value="collections"' . ($scopeType === 'collections' ? ' selected' : '') . '>指定专辑</option></select></label>'
        . '<div><span class="scope-cap" data-scope-cap>适用范围</span>'
        . '<div class="scope-zone"><div class="scope-tags" data-scope-tags></div>'
        . '<button type="button" class="btn small" data-scope-open>+ 选择商品</button></div></div>'
        . '<div><span class="scope-cap">排除商品</span>'
        . '<div class="scope-zone"><div class="scope-tags" data-exclude-tags></div>'
        . '<button type="button" class="btn small" data-exclude-open>+ 选择排除商品</button></div></div></div>'
        . '<div class="adm-modal-mask" data-picker-mask hidden><div class="adm-modal scope-modal">'
        . '<div class="adm-modal-head"><strong data-picker-title>选择</strong>'
        . '<button type="button" class="adm-modal-close" data-picker-close aria-label="关闭">&times;</button></div>'
        . '<div style="padding:12px 16px 0"><input type="search" data-picker-search placeholder="搜索名称…" style="width:100%;max-width:none"></div>'
        . '<div class="scope-list" data-picker-list></div>'
        . '<div class="adm-modal-foot"><span class="muted" data-picker-count></span>'
        . '<button type="button" class="btn" data-picker-cancel>取消</button>'
        . '<button type="button" class="btn primary" data-picker-ok>确定</button></div>'
        . '</div></div></div>'
        . '<script>(function(){var root=document.getElementById(' . json_encode($uid) . ');'
        . 'var DATA=' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';'
        . <<<'JS'
var typeSel=root.querySelector('[data-scope-type]'),scopeHidden=root.querySelector('[data-scope-ids]'),
    exHidden=root.querySelector('[data-exclude-ids]'),scopeTags=root.querySelector('[data-scope-tags]'),
    exTags=root.querySelector('[data-exclude-tags]'),cap=root.querySelector('[data-scope-cap]'),
    openBtn=root.querySelector('[data-scope-open]'),mask=root.querySelector('[data-picker-mask]'),
    list=root.querySelector('[data-picker-list]'),search=root.querySelector('[data-picker-search]'),
    titleEl=root.querySelector('[data-picker-title]'),countEl=root.querySelector('[data-picker-count]');
function parse(v){return (v||'').split(',').map(function(x){return parseInt(x,10)}).filter(function(x){return x>0})}
function esc(s){return String(s==null?'':s).replace(/[&<>"']/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]})}
function find(kind,id){var a=DATA[kind]||[];for(var i=0;i<a.length;i++)if(a[i].id===id)return a[i];return null}
function renderTags(el,ids,kind,onRemove){
  if(!ids.length){el.innerHTML='<span class="scope-guide">'+(kind==='collections'?'尚未选择专辑，点下方按钮添加':'尚未选择商品，点下方按钮添加')+'</span>';return}
  el.innerHTML=ids.map(function(id){var it=find(kind,id);
    return '<span class="scope-tag">'+(it&&it.img?'<img src="'+esc(it.img)+'" alt="">':'')+esc(it?it.title:('#'+id))+'<button type="button" data-rm="'+id+'" aria-label="移除">&times;</button></span>'}).join('');
  el.querySelectorAll('[data-rm]').forEach(function(b){b.addEventListener('click',function(){onRemove(parseInt(b.dataset.rm,10))})});
}
function scopeKind(){return typeSel.value==='collections'?'collections':'products'}
function refresh(){
  var all=typeSel.value==='all';
  cap.textContent=all?'适用范围（全店）':(typeSel.value==='collections'?'适用专辑':'适用商品');
  openBtn.textContent=typeSel.value==='collections'?'+ 选择专辑':'+ 选择商品';
  openBtn.disabled=all;openBtn.style.opacity=all?.45:1;
  renderTags(scopeTags,all?[]:parse(scopeHidden.value),scopeKind(),function(id){
    scopeHidden.value=parse(scopeHidden.value).filter(function(x){return x!==id}).join(',');refresh()});
  if(all)scopeTags.innerHTML='<span class="scope-all-chip">✓ 全店商品参与</span><span class="scope-guide">如需限定范围，把左侧「范围」改成指定商品/指定专辑后再选择。</span>';
  renderTags(exTags,parse(exHidden.value),'products',function(id){
    exHidden.value=parse(exHidden.value).filter(function(x){return x!==id}).join(',');refresh()});
}
var mode='scope',draft=[];
function openPicker(m){
  mode=m;var kind=m==='exclude'?'products':scopeKind();
  draft=parse(m==='exclude'?exHidden.value:scopeHidden.value).slice();shown=50;
  titleEl.textContent=kind==='collections'?'选择专辑':'选择商品';
  search.value='';renderList(kind);mask.hidden=false;search.focus();
}
var shown=50;
function renderList(kind){
  var q=search.value.trim().toLowerCase();
  var all=(DATA[kind]||[]).filter(function(it){return !q||it.title.toLowerCase().indexOf(q)>=0});
  var items=all.slice(0,shown);
  list.innerHTML=items.length?items.map(function(it){
    var on=draft.indexOf(it.id)>=0;
    return '<label class="scope-item'+(on?' on':'')+'"><input type="checkbox" value="'+it.id+'"'+(on?' checked':'')+'>'
      +(it.img?'<img src="'+esc(it.img)+'" alt="">':'<span class="scope-noimg"></span>')
      +'<span class="scope-item-main"><strong>'+esc(it.title)+'</strong><small>'+esc(it.sub)+'</small></span></label>'}).join('')
    :'<p class="muted" style="padding:16px">没有匹配项</p>';
  if(all.length>shown)list.innerHTML+='<p style="padding:8px 16px"><button type="button" class="btn" data-scope-more>显示更多（已显示 '+shown+' / '+all.length+'）</button></p>';
  var mb=list.querySelector('[data-scope-more]');
  if(mb)mb.addEventListener('click',function(){shown+=50;renderList(kind)});
  list.querySelectorAll('input[type=checkbox]').forEach(function(cb){
    cb.addEventListener('change',function(){var id=parseInt(cb.value,10);
      if(cb.checked){if(draft.indexOf(id)<0)draft.push(id)}else draft=draft.filter(function(x){return x!==id});
      cb.closest('.scope-item').classList.toggle('on',cb.checked);updCount()})});
  updCount();
}
function updCount(){countEl.textContent='已选 '+draft.length+' 项'}
search.addEventListener('input',function(){shown=50;renderList(mode==='exclude'?'products':scopeKind())});
openBtn.addEventListener('click',function(){if(typeSel.value!=='all')openPicker('scope')});
root.querySelector('[data-exclude-open]').addEventListener('click',function(){openPicker('exclude')});
function close(){mask.hidden=true}
root.querySelector('[data-picker-close]').addEventListener('click',close);
root.querySelector('[data-picker-cancel]').addEventListener('click',close);
mask.addEventListener('click',function(e){if(e.target===mask)close()});
root.querySelector('[data-picker-ok]').addEventListener('click',function(){
  (mode==='exclude'?exHidden:scopeHidden).value=draft.join(',');close();refresh()});
typeSel.addEventListener('change',refresh);
refresh();
JS
        . '})();</script>';
    return $h;
}
function adm_promotions($type) {
    $key = $type === 'full_reduction' ? 'full-reduction' : 'shipping-discount';
    adm_require_perm($key);
    $isShip = $type === 'shipping_discount';
    $title = $isShip ? '运费折扣' : '满减活动';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        $id = (int)($_POST['id'] ?? 0);
        if ($action === 'delete') {
            db_exec("DELETE FROM promotions WHERE id = ? AND type = ?", [$id, $type]);
            flash('活动已删除');
        } elseif ($action === 'toggle') {
            $p = db_one("SELECT active FROM promotions WHERE id = ?", [$id]);
            if ($p) db_exec("UPDATE promotions SET active = ? WHERE id = ?", [$p['active'] ? 0 : 1, $id]);
            flash('活动状态已更新');
        } elseif ($action === 'bulk_delete' || $action === 'bulk_toggle') {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
            if (!$ids) { flash('请先勾选活动', 'error'); redirect('admin/' . $key); }
            foreach ($ids as $pid) {
                if ($action === 'bulk_delete') db_exec("DELETE FROM promotions WHERE id = ? AND type = ?", [$pid, $type]);
                else {
                    $p = db_one("SELECT active FROM promotions WHERE id = ? AND type = ?", [$pid, $type]);
                    if ($p) db_exec("UPDATE promotions SET active = ? WHERE id = ?", [$p['active'] ? 0 : 1, $pid]);
                }
            }
            flash('批量操作完成：' . count($ids) . ' 个活动');
        } else {
            $name = trim($_POST['name'] ?? '');
            if ($name === '') { flash('活动名称不能为空', 'error'); redirect('admin/' . $key . '?new=1'); }
            if (mb_strlen($name) > 50) $name = mb_substr($name, 0, 50);
            $kinds = $isShip ? ['ship_fixed', 'ship_percent', 'ship_free']
                : ['amount_fixed', 'amount_percent', 'qty_fixed', 'qty_percent', 'nth_item', 'qty_fixed_price', 'amount_free_item'];
            $kind = in_array($_POST['promo_kind'] ?? '', $kinds, true) ? $_POST['promo_kind'] : $kinds[0];
            // 阶梯层级
            $tiers = [];
            $thrArr = (array)($_POST['tier_threshold'] ?? []);
            $valArr = (array)($_POST['tier_value'] ?? []);
            foreach ($thrArr as $i => $thr) {
                $thr = trim((string)$thr); $val = trim((string)($valArr[$i] ?? ''));
                if ($thr === '' && $val === '') continue;
                $tiers[] = ['threshold' => (float)$thr, 'value' => (float)$val];
            }
            if (!$tiers) $tiers = [['threshold' => 0, 'value' => 0]];
            $first = $tiers[0];
            $qtyKinds = ['qty_fixed', 'qty_percent', 'nth_item', 'qty_fixed_price'];
            $valueType = $kind === 'ship_free' ? 'free_shipping'
                : (in_array($kind, ['amount_percent', 'qty_percent', 'ship_percent'], true) ? 'percent' : 'fixed');
            $timeMode = ($_POST['time_mode'] ?? 'range') === 'long' ? 'long' : 'range';
            $starts = $timeMode === 'long' ? null : (trim($_POST['starts_at'] ?? '') ?: null);
            $expires = $timeMode === 'long' ? null : (trim($_POST['expires_at'] ?? '') ?: null);
            if ($starts) $starts = str_replace('T', ' ', $starts) . (strlen($starts) === 16 ? ':00' : '');
            if ($expires) $expires = str_replace('T', ' ', $expires) . (strlen($expires) === 16 ? ':00' : '');
            $data = [$name, $type,
                in_array($kind, $qtyKinds, true) ? 0 : (float)$first['threshold'],
                $valueType, (float)$first['value'], isset($_POST['active']) ? 1 : 0,
                $starts, $expires,
                count($tiers) > 1 ? json_encode($tiers) : null,
                in_array($_POST['scope_type'] ?? '', ['all', 'products', 'collections'], true) ? $_POST['scope_type'] : 'all',
                trim($_POST['scope_ids'] ?? ''), trim($_POST['exclude_ids'] ?? ''),
                (int)($_POST['per_user_limit'] ?? 0), (int)($_POST['total_limit'] ?? 0),
                in_array($kind, $qtyKinds, true) ? (int)$first['threshold'] : 0,
                trim($_POST['countries'] ?? ''),
                $kind, isset($_POST['uncapped']) ? 1 : 0,
                trim($_POST['seo_title'] ?? ''), trim($_POST['seo_desc'] ?? ''),
                isset($_POST['member_day_only']) && ($_POST['member_day_only'] === '1') ? 1 : 0,
                max(1, min(31, (int)($_POST['member_day'] ?? 1))),
                in_array($_POST['ship_limit_type'] ?? '', ['none', 'amount', 'qty'], true) ? $_POST['ship_limit_type'] : 'none',
                (float)($_POST['ship_limit_value'] ?? 0)];
            // 运费阶梯（限时阶梯折扣）也存 tiers
            if ($isShip && ($_POST['ship_mode'] ?? 'fixed') === 'tiered' && count($tiers) >= 1) {
                $data[8] = json_encode($tiers);
            }
            $cols = "name=?, type=?, threshold=?, value_type=?, value=?, active=?, starts_at=?, expires_at=?, tiers=?, scope_type=?, scope_ids=?, exclude_ids=?, per_user_limit=?, total_limit=?, qty_threshold=?, countries=?, promo_kind=?, uncapped=?, seo_title=?, seo_desc=?, member_day_only=?, member_day=?, ship_limit_type=?, ship_limit_value=?";
            if ($id) {
                db_exec("UPDATE promotions SET $cols WHERE id=? AND type=?", array_merge($data, [$id, $type]));
            } else {
                db_exec("INSERT INTO promotions (name, type, threshold, value_type, value, active, starts_at, expires_at, tiers, scope_type, scope_ids, exclude_ids, per_user_limit, total_limit, qty_threshold, countries, promo_kind, uncapped, seo_title, seo_desc, member_day_only, member_day, ship_limit_type, ship_limit_value)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)", $data);
            }
            adm_log($title, '保存活动 ' . $name);
            flash('活动已保存，结账页自动生效');
        }
        redirect('admin/' . $key);
    }
    $tab = in_array($_GET['tab'] ?? '', ['all', 'not_started', 'ongoing', 'ended'], true) ? $_GET['tab'] : 'all';
    $q = trim($_GET['q'] ?? '');
    // 设置页
    if (($_GET['settings'] ?? '') === '1') {
        adm_header($title . ' · 设置', '<a class="btn" href="' . url('admin/' . $key) . '">返回列表</a>');
        echo '<section class="adm-box"><h2>叠加与生效规则</h2>'
            . '<p class="muted" style="line-height:1.9">结账计算顺序：小计 → 优惠码 → 满减活动（多活动取最优一档）→ 运费 → 运费折扣 → 税费 → 小费，汇总逐行显示。<br>'
            . '优惠码与满减是否叠加，由每个优惠码的「优惠规则策略」决定（不叠加取优惠大者 / 叠加 / 优惠码替换满减）。<br>'
            . '活动时间选「长期」则不设起止；选「时间段」按起止时间自动开始/结束。范围、排除、每人限用与总限用均在结账时真实校验。</p>'
            . '<p><a class="btn" href="' . url('admin/coupons') . '">去优惠码设置叠加策略</a> '
            . '<a class="btn" href="' . url('admin/shipping') . '">去物流设置运费分区</a></p></section>';
        adm_footer(); return;
    }
    $editId = (int)($_GET['edit'] ?? 0);
    $isNew = ($_GET['new'] ?? '') === '1';
    if ($isNew || $editId) {
        $edit = $editId ? db_one("SELECT * FROM promotions WHERE id = ? AND type = ?", [$editId, $type]) : null;
        if ($editId && !$edit) { flash('活动不存在', 'error'); redirect('admin/' . $key); }
        adm_promotion_form($type, $edit);
        return;
    }
    $rows = db_all("SELECT * FROM promotions WHERE type = ? ORDER BY id DESC", [$type]);
    if ($q !== '') $rows = array_values(array_filter($rows, function ($r) use ($q) {
        return mb_stripos($r['name'], $q) !== false;
    }));
    if ($tab !== 'all') $rows = array_values(array_filter($rows, function ($r) use ($tab) {
        return adm_promo_status($r)[0] === $tab;
    }));
    $titleActions = '<a href="' . url('admin/' . $key . '?settings=1') . '">⚙ 设置</a>';
    adm_header($title, '<a class="btn primary" href="' . url('admin/' . $key . '?new=1') . '">+ ' . ($isShip ? '新建折扣' : '新建活动') . '</a>', $titleActions);
    echo adm_mkt_tabs('admin/' . $key, $tab, $q);
    echo adm_mkt_search('admin/' . $key, $tab, $q, $isShip ? '请输入折扣名称' : '请输入活动名称');
    echo '<form method="post" id="promoBulkForm">' . csrf_field() . '</form>'
        . '<div class="toolbar bulk-bar"><span>已选 <span data-checked-count>0</span> 个</span>'
        . '<button class="btn" form="promoBulkForm" name="action" value="bulk_toggle">批量启用/停用</button>'
        . '<button class="btn" form="promoBulkForm" name="action" value="bulk_delete" onclick="return confirm(\'确定批量删除所选活动？\')">批量删除</button></div>';
    echo '<section class="adm-box" style="padding:0;overflow:hidden"><div class="table-scroll">'
        . '<table class="adm-table"><thead><tr><th class="ctr" style="width:40px"><input type="checkbox" class="bulk-all" aria-label="全选"></th>'
        . '<th>操作</th><th>活动名称</th><th>优惠规则</th><th>商品范围</th><th>活动时间</th><th class="ctr">活动状态</th><th class="ctr">启用</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        list($stKey, $stLabel) = adm_promo_status($r);
        $stCls = $stKey === 'ongoing' ? 'st-paid' : ($stKey === 'not_started' ? 'st-warning' : '');
        $time = (!$r['starts_at'] && !$r['expires_at']) ? '长期' : adm_dt($r['starts_at']) . ' ~ ' . adm_dt($r['expires_at']);
        echo '<tr><td class="ctr"><input type="checkbox" class="bulk-id" form="promoBulkForm" name="ids[]" value="' . $r['id'] . '"></td>'
            . '<td class="row-actions" style="text-align:left"><a href="' . url('admin/' . $key . '?edit=' . $r['id']) . '">编辑</a>'
            . '<form method="post" onsubmit="return confirm(\'删除该活动？\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button class="danger" name="action" value="delete">删除</button></form></td>'
            . '<td><strong>' . e($r['name']) . '</strong></td>'
            . '<td>' . e(adm_promo_rule_desc($r)) . '</td>'
            . '<td>' . adm_scope_label($r) . '</td>'
            . '<td class="muted">' . e($time) . '</td>'
            . '<td class="ctr">' . adm_badge($stLabel, $stCls) . '</td>'
            . '<td class="ctr"><form method="post" style="display:inline-flex;margin:0">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '">'
            . '<button name="action" value="toggle" class="tag ' . ($r['active'] ? 'st-paid' : '') . '" style="cursor:pointer;background:none">' . ($r['active'] ? '启用中' : '已停用') . '</button></form></td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="8" class="adm-empty">暂无' . $title . '，点右上角新建。</td></tr>';
    echo '</tbody></table></div></section>';
    adm_footer();
}
function adm_promotion_form($type, $edit) {
    $isShip = $type === 'shipping_discount';
    $key = $isShip ? 'shipping-discount' : 'full-reduction';
    $cur = strtoupper(setting('currency', 'USD'));
    $p = $edit ?: ['id' => 0, 'name' => '', 'threshold' => 100, 'value_type' => 'fixed', 'value' => 10,
        'active' => 1, 'starts_at' => '', 'expires_at' => '', 'tiers' => '', 'scope_type' => 'all',
        'scope_ids' => '', 'exclude_ids' => '', 'per_user_limit' => 0, 'total_limit' => 0,
        'qty_threshold' => 0, 'countries' => '', 'promo_kind' => $isShip ? 'ship_fixed' : 'amount_fixed',
        'uncapped' => 0, 'seo_title' => '', 'seo_desc' => '', 'member_day_only' => 0, 'member_day' => 1,
        'ship_limit_type' => 'none', 'ship_limit_value' => 0];
    $kind = promo_kind_of($p + ['type' => $type]);
    $tiers = json_decode($p['tiers'] ?? '', true);
    if (!is_array($tiers) || !$tiers) {
        $qtyKinds = ['qty_fixed', 'qty_percent', 'nth_item', 'qty_fixed_price'];
        $tiers = [['threshold' => in_array($kind, $qtyKinds, true)
            ? (float)(!empty($p['qty_threshold']) ? $p['qty_threshold'] : $p['threshold']) : (float)$p['threshold'],
            'value' => (float)$p['value']]];
    }
    $long = empty($p['starts_at']) && empty($p['expires_at']) && $edit;
    adm_header($edit ? '编辑' . ($isShip ? '折扣' : '活动') : '新建' . ($isShip ? '折扣' : '活动'),
        '<a class="btn" href="' . url('admin/' . $key) . '">返回列表</a>');
    $radio = function ($name, $value, $label, $curVal) {
        return '<label' . ($curVal === $value ? ' class="on"' : '') . '><input type="radio" name="' . $name . '" value="' . $value . '"'
            . ($curVal === $value ? ' checked' : '') . '> ' . $label . '</label>';
    };
    echo '<form method="post" class="adm-form" id="promoForm">' . csrf_field()
        . '<input type="hidden" name="id" value="' . (int)$p['id'] . '">'
        . '<div class="mkt-layout"><div>'
        . '<section class="mkt-card">'
        . '<div class="mkt-row"><div class="mkt-label">基本信息</div><div class="mkt-control">'
        . '<label style="margin-top:0"><span style="color:var(--danger)">*</span> ' . ($isShip ? '折扣名称' : '活动名称')
        . '<span class="input-wrap"><input type="text" name="name" maxlength="50" required value="' . e($p['name']) . '" '
        . 'placeholder="例如：' . ($isShip ? 'Shipping' : 'Black Friday Discounts') . '" data-name-input>'
        . '<span class="char-count" data-name-count>' . mb_strlen($p['name']) . '/50</span></span></label>'
        . '</div></div>';
    if ($isShip) {
        $shipMode = (!empty($p['tiers']) && count($tiers) > 1) ? 'tiered' : 'fixed';
        echo '<div class="mkt-row"><div class="mkt-label">活动类型</div><div class="mkt-control"><div class="radio-row">'
            . $radio('ship_mode', 'fixed', '固定折扣', $shipMode)
            . $radio('ship_mode', 'tiered', '限时阶梯折扣', $shipMode)
            . '</div><p class="form-hint">阶梯折扣在下方优惠规则里添加多个层级，按订单金额取满足的最高档。</p></div></div>'
            . '<div class="mkt-row"><div class="mkt-label">仅会员日有效</div><div class="mkt-control"><div class="radio-row">'
            . $radio('member_day_only', '1', '是', !empty($p['member_day_only']) ? '1' : '0')
            . $radio('member_day_only', '0', '否', !empty($p['member_day_only']) ? '1' : '0')
            . '<span class="mkt-inline">会员日为每月 <input type="number" name="member_day" min="1" max="31" value="' . (int)($p['member_day'] ?? 1) . '" style="width:80px"> 号</span>'
            . '</div></div></div>';
    }
    echo '<div class="mkt-row"><div class="mkt-label">活动时间</div><div class="mkt-control">'
        . '<div class="radio-row">' . $radio('time_mode', 'range', '时间段', $long ? 'long' : 'range')
        . $radio('time_mode', 'long', '长期', $long ? 'long' : 'range') . '</div>'
        . '<div class="mkt-inline" style="margin-top:10px" data-time-range>'
        . '<input type="datetime-local" name="starts_at" style="width:220px" value="' . e($p['starts_at'] ? str_replace(' ', 'T', substr($p['starts_at'], 0, 16)) : date('Y-m-d\TH:i')) . '">'
        . '<span>至</span>'
        . '<input type="datetime-local" name="expires_at" style="width:220px" value="' . e($p['expires_at'] ? str_replace(' ', 'T', substr($p['expires_at'], 0, 16)) : '') . '" placeholder="请选择活动结束时间">'
        . '</div></div></div>';
    if (!$isShip) {
        $kindLabels = promo_kind_labels();
        echo '<div class="mkt-row"><div class="mkt-label">优惠类型</div><div class="mkt-control"><div class="radio-row" data-kind-row>';
        foreach (['amount_fixed', 'amount_percent', 'qty_fixed', 'qty_percent', 'nth_item', 'qty_fixed_price', 'amount_free_item'] as $k) {
            echo $radio('promo_kind', $k, $kindLabels[$k], $kind);
        }
        echo '</div><p class="form-hint" data-kind-hint></p></div></div>';
    } else {
        echo '<div class="mkt-row"><div class="mkt-label">订单金额</div><div class="mkt-control"><div class="radio-row">'
            . $radio('ship_limit_type', 'none', '无限制', $p['ship_limit_type'] ?? 'none')
            . $radio('ship_limit_type', 'amount', '限制金额', $p['ship_limit_type'] ?? 'none')
            . $radio('ship_limit_type', 'qty', '限制件数', $p['ship_limit_type'] ?? 'none')
            . '<span class="mkt-inline">满 <input type="number" step="0.01" name="ship_limit_value" value="' . e($p['ship_limit_value'] ?? 0) . '" style="width:130px"> <span data-limit-unit>' . $cur . ' / 件</span></span>'
            . '</div></div></div>'
            . '<div class="mkt-row"><div class="mkt-label">折扣类型</div><div class="mkt-control"><div class="radio-row" data-kind-row>'
            . $radio('promo_kind', 'ship_fixed', '运费减元', $kind)
            . $radio('promo_kind', 'ship_percent', '运费打折', $kind)
            . $radio('promo_kind', 'ship_free', '免运费', $kind)
            . '</div></div></div>';
    }
    echo '</section>'
        . '<section class="mkt-card"><div class="mkt-row"><div class="mkt-label">优惠规则</div><div class="mkt-control">'
        . '<div data-tier-list>';
    foreach ($tiers as $i => $t) {
        echo '<div class="mkt-tier" data-tier><span class="muted">优惠层级 <span data-tier-no>' . ($i + 1) . '</span></span>'
            . '<span data-tier-fields class="mkt-inline">'
            . '<span data-thr-label>满</span> <input type="number" step="0.01" name="tier_threshold[]" value="' . e($t['threshold'] ?? 0) . '">'
            . ' <span data-thr-unit>' . $cur . '</span> <span data-val-label>减</span>'
            . ' <input type="number" step="0.01" name="tier_value[]" value="' . e($t['value'] ?? 0) . '">'
            . ' <span data-val-unit>' . $cur . '</span></span>'
            . '<button type="button" class="btn small" data-tier-del>删除层级</button></div>';
    }
    echo '</div>'
        . '<label class="check" style="margin:12px 0"><input type="checkbox" name="uncapped" value="1"' . (!empty($p['uncapped']) ? ' checked' : '') . '> 上不封顶（按倍数叠加，如满100减10，满200减20）</label>'
        . '<div><button type="button" class="btn" data-tier-add>+ 添加层级</button></div>'
        . '</div></div></section>'
        . '<section class="mkt-card"><div class="mkt-row"><div class="mkt-label">适用范围</div><div class="mkt-control">'
        . adm_scope_picker($p['scope_type'] ?? 'all', $p['scope_ids'] ?? '', $p['exclude_ids'] ?? '')
        . ($isShip ? '<label>适用国家（逗号分隔，空=全部）<input name="countries" value="' . e($p['countries'] ?? '') . '" placeholder="United States,Canada"></label>' : '')
        . '<div class="grid2"><label>每人限用（0=不限）<input type="number" name="per_user_limit" value="' . e($p['per_user_limit'] ?? 0) . '"></label>'
        . '<label>总限用（0=不限）<input type="number" name="total_limit" value="' . e($p['total_limit'] ?? 0) . '"></label></div>'
        . '<label class="adm-switch" style="margin-top:8px"><input type="checkbox" class="switch" name="active" value="1"' . ($p['active'] ? ' checked' : '') . '> 启用活动</label>'
        . '</div></div></section>'
        . '<div class="mkt-foot"><a class="btn" href="' . url('admin/' . $key) . '">取消</a>'
        . '<button class="btn primary" type="submit">保存' . ($isShip ? '折扣' : '活动') . '</button></div>'
        . '</div>'
        . '<aside><section class="mkt-card"><h3 style="margin:0 0 14px;font-size:16px;font-weight:500">SEO</h3>'
        . '<label style="margin-top:0">SEO 标题<input name="seo_title" value="' . e($p['seo_title'] ?? '') . '" placeholder="活动页标题（可选）"></label>'
        . '<label>SEO 描述<textarea name="seo_desc" rows="3" placeholder="活动页描述（可选）">' . e($p['seo_desc'] ?? '') . '</textarea></label>'
        . '<p class="form-hint">活动链接：' . e(url('promotions/' . ($p['id'] ?: 'new'))) . '<br>SEO 字段随活动保存，供活动落地页使用。</p>'
        . '</section></aside>'
        . '</div></form>';
    $hints = [
        'amount_fixed' => ['满', $cur, '减', $cur, '订单金额满门槛减固定金额；勾上不封顶按倍数叠加。'],
        'amount_percent' => ['满', $cur, '减', '%', '订单金额满门槛按百分比减免（如填 10 = 减 10%）。'],
        'qty_fixed' => ['满', '件', '减', $cur, '件数满门槛减固定金额；勾上不封顶按倍数叠加。'],
        'qty_percent' => ['满', '件', '减', '%', '件数满门槛按百分比减免。'],
        'nth_item' => ['第', '件', '打', '折', '每满 X 件，其中第 X 件打 Y 折（如第 2 件 5 折）；勾上不封顶则每组都生效。'],
        'qty_fixed_price' => ['满', '件', '一口价', $cur, '满 X 件合计只付一口价；勾上不封顶则每组都生效。'],
        'amount_free_item' => ['满', $cur, '免', '件', '订单金额满门槛，免最便宜的 Y 件；勾上不封顶按倍数免件。'],
        'ship_fixed' => ['满', $cur, '运费立减', $cur, '运费立减固定金额（不超过运费本身）。'],
        'ship_percent' => ['满', $cur, '运费减', '%', '运费按百分比减免（如填 50 = 运费减半）。'],
        'ship_free' => ['满', $cur, '免运费', '', '满足条件免运费，面值不用填。'],
    ];
    echo '<script>(function(){var hints=' . json_encode($hints) . ';'
        . 'var nameInput=document.querySelector("[data-name-input]");'
        . 'if(nameInput){nameInput.addEventListener("input",function(){'
        . 'document.querySelector("[data-name-count]").textContent=nameInput.value.length+"/50";});}'
        . 'function applyKind(){var r=document.querySelector("input[name=promo_kind]:checked");if(!r)return;'
        . 'var h=hints[r.value];if(!h)return;'
        . 'document.querySelectorAll("[data-thr-label]").forEach(function(el){el.textContent=h[0];});'
        . 'document.querySelectorAll("[data-thr-unit]").forEach(function(el){el.textContent=h[1];});'
        . 'document.querySelectorAll("[data-val-label]").forEach(function(el){el.textContent=h[2];});'
        . 'document.querySelectorAll("[data-val-unit]").forEach(function(el){el.textContent=h[3];});'
        . 'var hint=document.querySelector("[data-kind-hint]");if(hint)hint.textContent=h[4];'
        . 'document.querySelectorAll("[data-kind-row] label").forEach(function(l){'
        . 'l.classList.toggle("on",l.querySelector("input").checked);});}'
        . 'document.querySelectorAll("input[name=promo_kind]").forEach(function(r){r.addEventListener("change",applyKind);});'
        . 'applyKind();'
        . 'document.querySelectorAll(".radio-row label input").forEach(function(r){r.addEventListener("change",function(){'
        . 'r.closest(".radio-row").querySelectorAll("label").forEach(function(l){l.classList.toggle("on",l.querySelector("input").checked);});});});'
        . 'function applyTime(){var r=document.querySelector("input[name=time_mode]:checked");'
        . 'var box=document.querySelector("[data-time-range]");if(box)box.style.display=(r&&r.value==="long")?"none":"flex";}'
        . 'document.querySelectorAll("input[name=time_mode]").forEach(function(r){r.addEventListener("change",applyTime);});applyTime();'
        . 'var list=document.querySelector("[data-tier-list]");'
        . 'function renumber(){list.querySelectorAll("[data-tier]").forEach(function(t,i){'
        . 't.querySelector("[data-tier-no]").textContent=i+1;'
        . 't.querySelector("[data-tier-del]").style.display=list.children.length>1?"":"none";});}'
        . 'document.querySelector("[data-tier-add]").addEventListener("click",function(){'
        . 'var clone=list.children[0].cloneNode(true);'
        . 'clone.querySelectorAll("input").forEach(function(i){i.value="";});'
        . 'list.appendChild(clone);bindDel(clone);renumber();applyKind();});'
        . 'function bindDel(tier){tier.querySelector("[data-tier-del]").addEventListener("click",function(){'
        . 'if(list.children.length>1){tier.remove();renumber();}});}'
        . 'list.querySelectorAll("[data-tier]").forEach(bindDel);renumber();'
        . '})();</script>';
    adm_footer();
}
function adm_coupons() {
    adm_require_perm('coupons');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        if ($action === 'banner') {
            save_setting('coupon_banner_enabled', isset($_POST['coupon_banner_enabled']) ? '1' : '0');
            save_setting('coupon_banner_text', trim($_POST['coupon_banner_text'] ?? ''));
            save_setting('coupon_banner_bg', trim($_POST['coupon_banner_bg'] ?? '#f3efff'));
            save_setting('coupon_banner_color', trim($_POST['coupon_banner_color'] ?? '#3b2a7a'));
            save_setting('coupon_banner_position', in_array($_POST['coupon_banner_position'] ?? '', ['top', 'summary'], true) ? $_POST['coupon_banner_position'] : 'top');
            save_setting('checkout_coupon_help', trim($_POST['checkout_coupon_help'] ?? ''));
            flash('优惠码横幅设置已保存，结账页生效');
            redirect('admin/coupons?settings=1');
        } elseif ($action === 'batch') {
            $count = max(1, min(500, (int)($_POST['batch_count'] ?? 10)));
            $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $_POST['batch_prefix'] ?? 'SAVE')) ?: 'SAVE';
            $batchId = 'B' . date('YmdHis');
            $created = [];
            for ($i = 0; $i < $count; $i++) {
                do { $code = $prefix . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6)); }
                while (db_one("SELECT id FROM coupons WHERE code = ?", [$code]));
                db_exec("INSERT INTO coupons (code, type, value, min_amount, active, starts_at, expires_at, usage_limit, per_user_limit, first_order_only, customer_group, batch_id, name, stack_strategy, scope_type, scope_ids, exclude_ids, show_in_list)
                         VALUES (?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [$code, in_array($_POST['type'] ?? '', ['percent', 'fixed', 'free_shipping'], true) ? $_POST['type'] : 'percent',
                     (float)($_POST['value'] ?? 0), (float)($_POST['min_amount'] ?? 0),
                     trim($_POST['starts_at'] ?? '') ?: null, trim($_POST['expires_at'] ?? '') ?: null,
                     (int)($_POST['usage_limit'] ?? 1), (int)($_POST['per_user_limit'] ?? 1),
                     isset($_POST['first_order_only']) ? 1 : 0, trim($_POST['customer_group'] ?? ''), $batchId,
                     trim($_POST['name'] ?? ''), in_array($_POST['stack_strategy'] ?? '', ['none', 'stack', 'replace'], true) ? $_POST['stack_strategy'] : 'none',
                     'all', '', '', 0]);
                $created[] = $code;
            }
            adm_task('create', '批量生成优惠码', $batchId . ' 共 ' . count($created) . ' 个');
            adm_log('优惠码', '批量生成 ' . count($created) . ' 个（' . $batchId . '）');
            flash('已批量生成 ' . count($created) . ' 个优惠码（批次 ' . $batchId . '）：' . implode(', ', array_slice($created, 0, 10)) . (count($created) > 10 ? ' …' : ''));
        } elseif ($action === 'save') {
            $id = (int)($_POST['id'] ?? 0);
            $code = strtoupper(trim($_POST['code'] ?? ''));
            if ($code === '') { flash('优惠码不能为空', 'error'); redirect('admin/coupons?new=1'); }
            $dup = db_one("SELECT id FROM coupons WHERE code = ? AND id != ?", [$code, $id]);
            if ($dup) { flash('优惠码已存在', 'error'); redirect('admin/coupons' . ($id ? '?edit=' . $id : '?new=1')); }
            $timeMode = ($_POST['time_mode'] ?? 'range') === 'long' ? 'long' : 'range';
            $starts = $timeMode === 'long' ? null : (trim($_POST['starts_at'] ?? '') ?: null);
            $expires = $timeMode === 'long' ? null : (trim($_POST['expires_at'] ?? '') ?: null);
            if ($starts) $starts = str_replace('T', ' ', $starts) . (strlen($starts) === 16 ? ':00' : '');
            if ($expires) $expires = str_replace('T', ' ', $expires) . (strlen($expires) === 16 ? ':00' : '');
            $qtyMode = $_POST['qty_mode'] ?? 'unlimited';
            $usageLimit = $qtyMode === 'limited' ? max(1, (int)($_POST['usage_limit'] ?? 1)) : 0;
            $perMode = $_POST['per_user_mode'] ?? 'unlimited';
            $perLimit = $perMode === 'limited' ? max(1, (int)($_POST['per_user_limit'] ?? 1)) : 0;
            $firstOnly = $perMode === 'first' ? 1 : 0;
            $data = [trim($_POST['name'] ?? ''), $code,
                in_array($_POST['type'] ?? '', ['percent', 'fixed', 'free_shipping'], true) ? $_POST['type'] : 'percent',
                (float)($_POST['value'] ?? 0), (float)($_POST['min_amount'] ?? 0),
                isset($_POST['active']) ? 1 : 0, $starts, $expires, $usageLimit, $perLimit, $firstOnly,
                trim($_POST['customer_group'] ?? ''),
                in_array($_POST['stack_strategy'] ?? '', ['none', 'stack', 'replace'], true) ? $_POST['stack_strategy'] : 'none',
                in_array($_POST['scope_type'] ?? '', ['all', 'products', 'collections'], true) ? $_POST['scope_type'] : 'all',
                trim($_POST['scope_ids'] ?? ''), trim($_POST['exclude_ids'] ?? ''),
                ($_POST['show_in_list'] ?? '0') === '1' ? 1 : 0];
            $cols = "name=?, code=?, type=?, value=?, min_amount=?, active=?, starts_at=?, expires_at=?, usage_limit=?, per_user_limit=?, first_order_only=?, customer_group=?, stack_strategy=?, scope_type=?, scope_ids=?, exclude_ids=?, show_in_list=?";
            if ($id) db_exec("UPDATE coupons SET $cols WHERE id=?", array_merge($data, [$id]));
            else db_exec("INSERT INTO coupons (name, code, type, value, min_amount, active, starts_at, expires_at, usage_limit, per_user_limit, first_order_only, customer_group, stack_strategy, scope_type, scope_ids, exclude_ids, show_in_list)
                          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)", $data);
            adm_log('优惠码', '保存优惠码 ' . $code);
            flash('优惠码已保存，结账页自动生效');
        } elseif ($action === 'toggle') {
            $c = db_one("SELECT active FROM coupons WHERE id = ?", [(int)$_POST['id']]);
            if ($c) db_exec("UPDATE coupons SET active = ? WHERE id = ?", [$c['active'] ? 0 : 1, (int)$_POST['id']]);
            flash('优惠码状态已更新');
        } elseif ($action === 'delete') {
            db_exec("DELETE FROM coupons WHERE id = ?", [(int)$_POST['id']]);
            flash('优惠码已删除');
        } elseif ($action === 'bulk_delete' || $action === 'bulk_toggle') {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
            if (!$ids) { flash('请先勾选优惠码', 'error'); redirect('admin/coupons'); }
            foreach ($ids as $cid) {
                if ($action === 'bulk_delete') db_exec("DELETE FROM coupons WHERE id = ?", [$cid]);
                else {
                    $c = db_one("SELECT active FROM coupons WHERE id = ?", [$cid]);
                    if ($c) db_exec("UPDATE coupons SET active = ? WHERE id = ?", [$c['active'] ? 0 : 1, $cid]);
                }
            }
            flash('批量操作完成：' . count($ids) . ' 个优惠码');
        }
        redirect('admin/coupons');
    }
    if (($_GET['settings'] ?? '') === '1') {
        adm_header('优惠码 · 设置', '<a class="btn" href="' . url('admin/coupons') . '">返回列表</a>');
        $typeOptions = '<option value="percent">百分比 %</option><option value="fixed">固定金额</option><option value="free_shipping">免运费</option>';
        echo '<section class="adm-box"><h2>批量自动生成</h2><form method="post" class="adm-form">' . csrf_field()
            . '<div class="grid3"><label>活动名称<input name="name" placeholder="如 618 批量码"></label>'
            . '<label>前缀<input name="batch_prefix" value="SAVE"></label>'
            . '<label>生成数量（1-500）<input name="batch_count" type="number" value="20"></label></div>'
            . '<div class="grid3"><label>类型<select name="type">' . $typeOptions . '</select></label>'
            . '<label>面值<input name="value" type="number" step="0.01" value="10"></label>'
            . '<label>最低消费<input name="min_amount" type="number" step="0.01" value="0"></label></div>'
            . '<div class="grid3"><label>每码总上限<input name="usage_limit" type="number" value="1"></label>'
            . '<label>每人次数<input name="per_user_limit" type="number" value="1"></label>'
            . '<label>叠加策略<select name="stack_strategy"><option value="none">不叠加满减活动</option>'
            . '<option value="stack">叠加满减活动</option><option value="replace">替换满减活动</option></select></label></div>'
            . '<label class="check"><input type="checkbox" name="first_order_only" value="1"> 仅首单可用</label>'
            . '<p><button class="btn primary" name="action" value="batch">批量生成</button></p></form></section>'
            . '<section class="adm-box"><h2>结账页优惠码横幅</h2><form method="post" class="adm-form">' . csrf_field()
            . '<label class="adm-switch"><input type="checkbox" class="switch" name="coupon_banner_enabled" value="1"' . (setting('coupon_banner_enabled', '0') === '1' ? ' checked' : '') . '> 显示横幅</label>'
            . '<div class="grid2"><label>横幅文案<input name="coupon_banner_text" value="' . e(setting('coupon_banner_text')) . '"></label>'
            . '<label>展示位置<select name="coupon_banner_position"><option value="top"' . (setting('coupon_banner_position') === 'top' ? ' selected' : '') . '>结账页顶部</option>'
            . '<option value="summary"' . (setting('coupon_banner_position') === 'summary' ? ' selected' : '') . '>订单汇总上方</option></select></label></div>'
            . '<div class="grid2"><label>背景色<input type="color" name="coupon_banner_bg" value="' . e(setting('coupon_banner_bg', '#f3efff')) . '"></label>'
            . '<label>文字色<input type="color" name="coupon_banner_color" value="' . e(setting('coupon_banner_color', '#3b2a7a')) . '"></label></div>'
            . '<label>结账页优惠码卡片「How to Use」说明<textarea name="checkout_coupon_help" rows="2" placeholder="Copy a code or tap Apply on a card…">' . e(setting('checkout_coupon_help')) . '</textarea></label>'
            . '<p><button class="btn primary" name="action" value="banner">保存横幅设置</button></p></form></section>';
        adm_footer(); return;
    }
    $editId = (int)($_GET['edit'] ?? 0);
    if (($_GET['new'] ?? '') === '1' || $editId) {
        $edit = $editId ? db_one("SELECT * FROM coupons WHERE id = ?", [$editId]) : null;
        if ($editId && !$edit) { flash('优惠码不存在', 'error'); redirect('admin/coupons'); }
        adm_coupon_form($edit);
        return;
    }
    $tab = in_array($_GET['tab'] ?? '', ['all', 'not_started', 'ongoing', 'ended'], true) ? $_GET['tab'] : 'all';
    $q = trim($_GET['q'] ?? '');
    $coupons = db_all("SELECT * FROM coupons ORDER BY id DESC LIMIT 300");
    if ($q !== '') $coupons = array_values(array_filter($coupons, function ($c) use ($q) {
        return mb_stripos($c['code'], $q) !== false || mb_stripos($c['name'] ?? '', $q) !== false;
    }));
    if ($tab !== 'all') $coupons = array_values(array_filter($coupons, function ($c) use ($tab) {
        return adm_promo_status($c)[0] === $tab;
    }));
    adm_header('优惠码', '<a class="btn primary" href="' . url('admin/coupons?new=1') . '">+ 新建优惠码</a>',
        '<a href="' . url('admin/coupons?settings=1') . '">⚙ 设置</a>');
    echo adm_mkt_tabs('admin/coupons', $tab, $q);
    echo adm_mkt_search('admin/coupons', $tab, $q, '请输入活动名称/优惠码');
    echo '<form method="post" id="couponBulkForm">' . csrf_field() . '</form>'
        . '<div class="toolbar bulk-bar"><span>已选 <span data-checked-count>0</span> 个</span>'
        . '<button class="btn" form="couponBulkForm" name="action" value="bulk_toggle">批量启用/停用</button>'
        . '<button class="btn" form="couponBulkForm" name="action" value="bulk_delete" onclick="return confirm(\'确定批量删除所选优惠码？\')">批量删除</button></div>';
    echo '<section class="adm-box" style="padding:0;overflow:hidden"><div class="table-scroll">'
        . '<table class="adm-table"><thead><tr><th class="ctr" style="width:40px"><input type="checkbox" class="bulk-all" aria-label="全选"></th>'
        . '<th>操作</th><th>活动名称</th><th>优惠码</th><th>活动时间</th><th>优惠规则</th><th>商品范围</th><th class="ctr">活动状态</th><th class="ctr">使用状态</th></tr></thead><tbody>';
    $strategyLabels = ['none' => '不叠加满减', 'stack' => '叠加满减', 'replace' => '替换满减'];
    foreach ($coupons as $c) {
        $desc = $c['type'] === 'free_shipping' ? '免运费' : ($c['type'] === 'percent' ? e($c['value']) . '% off' : money_base($c['value']) . ' off');
        if ((float)$c['min_amount'] > 0) $desc .= '（满 ' . money_base($c['min_amount']) . '）';
        $desc .= ' · ' . ($strategyLabels[$c['stack_strategy'] ?? 'none'] ?? '不叠加满减');
        list($stKey, $stLabel) = adm_promo_status($c);
        $stCls = $stKey === 'ongoing' ? 'st-paid' : ($stKey === 'not_started' ? 'st-warning' : '');
        $time = (!$c['starts_at'] && !$c['expires_at']) ? '长期' : adm_dt($c['starts_at'] ?? null) . ' ~ ' . adm_dt($c['expires_at'] ?? null);
        $used = (int)($c['usage_count'] ?? 0);
        $useLabel = $used > 0 ? '已使用 ' . $used . (!empty($c['usage_limit']) ? ' / ' . (int)$c['usage_limit'] : '') : '未使用';
        echo '<tr><td class="ctr"><input type="checkbox" class="bulk-id" form="couponBulkForm" name="ids[]" value="' . $c['id'] . '"></td>'
            . '<td class="row-actions" style="text-align:left"><a href="' . url('admin/coupons?edit=' . $c['id']) . '">编辑</a>'
            . '<form method="post" style="display:inline-flex;margin:0">' . csrf_field() . '<input type="hidden" name="id" value="' . $c['id'] . '"><button name="action" value="toggle">' . ($c['active'] ? '停用' : '启用') . '</button></form>'
            . '<form method="post" onsubmit="return confirm(\'删除该优惠码？\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $c['id'] . '"><button class="danger" name="action" value="delete">删除</button></form></td>'
            . '<td>' . e($c['name'] ?? '') . (!empty($c['batch_id']) ? ' <span class="muted">(' . e($c['batch_id']) . ')</span>' : '') . '</td>'
            . '<td><strong>' . e($c['code']) . '</strong>' . (!$c['active'] ? ' ' . adm_badge('已停用') : '') . '</td>'
            . '<td class="muted">' . e($time) . '</td>'
            . '<td>' . $desc . '</td>'
            . '<td>' . adm_scope_label($c) . '</td>'
            . '<td class="ctr">' . adm_badge($stLabel, $stCls) . '</td>'
            . '<td class="ctr">' . adm_badge($useLabel, $used > 0 ? 'st-info' : '') . '</td></tr>';
    }
    if (!$coupons) echo '<tr><td colspan="9" class="adm-empty">暂无优惠码，点右上角新建。</td></tr>';
    echo '</tbody></table></div></section>';
    adm_footer();
}
function adm_coupon_form($edit) {
    $c = $edit ?: ['id' => 0, 'name' => '', 'code' => '', 'type' => 'percent', 'value' => 10, 'min_amount' => 0,
        'active' => 1, 'starts_at' => '', 'expires_at' => '', 'usage_limit' => 0, 'per_user_limit' => 0,
        'first_order_only' => 0, 'customer_group' => '', 'stack_strategy' => 'none', 'scope_type' => 'all',
        'scope_ids' => '', 'exclude_ids' => '', 'show_in_list' => 0];
    $long = $edit && empty($c['starts_at']) && empty($c['expires_at']);
    $perMode = !empty($c['first_order_only']) ? 'first' : (!empty($c['per_user_limit']) ? 'limited' : 'unlimited');
    adm_header($edit ? '编辑优惠码' : '新建优惠码', '<a class="btn" href="' . url('admin/coupons') . '">返回列表</a>');
    $radio = function ($name, $value, $label, $curVal) {
        return '<label' . ($curVal === $value ? ' class="on"' : '') . '><input type="radio" name="' . $name . '" value="' . $value . '"'
            . ($curVal === $value ? ' checked' : '') . '> ' . $label . '</label>';
    };
    echo '<form method="post" class="adm-form">' . csrf_field()
        . '<input type="hidden" name="id" value="' . (int)$c['id'] . '">'
        . '<section class="mkt-card">'
        . '<div class="mkt-row"><div class="mkt-label">基本信息</div><div class="mkt-control">'
        . '<label style="margin-top:0"><span style="color:var(--danger)">*</span> 活动名称'
        . '<span class="input-wrap"><input type="text" name="name" maxlength="50" required value="' . e($c['name'] ?? '') . '" placeholder="例如：Black Friday Discounts" data-name-input>'
        . '<span class="char-count" data-name-count>' . mb_strlen($c['name'] ?? '') . '/50</span></span></label>'
        . '<label><span style="color:var(--danger)">*</span> 优惠码 '
        . '<a href="#" data-random-code style="float:right;color:var(--purple)">随机生成</a>'
        . '<span class="input-wrap"><input type="text" name="code" maxlength="15" required value="' . e($c['code']) . '" placeholder="请输入随机码" data-code-input style="text-transform:uppercase">'
        . '<span class="char-count" data-code-count>' . mb_strlen($c['code']) . '/15</span></span></label>'
        . '</div></div>'
        . '<div class="mkt-row"><div class="mkt-label">优惠规则策略</div><div class="mkt-control"><div class="radio-row">'
        . $radio('stack_strategy', 'none', '不叠加满减活动', $c['stack_strategy'] ?? 'none')
        . $radio('stack_strategy', 'stack', '叠加满减活动', $c['stack_strategy'] ?? 'none')
        . $radio('stack_strategy', 'replace', '替换满减活动', $c['stack_strategy'] ?? 'none')
        . '</div><p class="form-hint">不叠加：优惠码与满减取优惠大者；叠加：两者都减；替换：用了优惠码就不再享满减。</p></div></div>'
        . '<div class="mkt-row"><div class="mkt-label">活动时间</div><div class="mkt-control">'
        . '<div class="radio-row">' . $radio('time_mode', 'range', '时间段', $long ? 'long' : 'range')
        . $radio('time_mode', 'long', '长期', $long ? 'long' : 'range') . '</div>'
        . '<div class="mkt-inline" style="margin-top:10px" data-time-range>'
        . '<input type="datetime-local" name="starts_at" style="width:220px" value="' . e($c['starts_at'] ? str_replace(' ', 'T', substr($c['starts_at'], 0, 16)) : date('Y-m-d\TH:i')) . '">'
        . '<span>至</span>'
        . '<input type="datetime-local" name="expires_at" style="width:220px" value="' . e($c['expires_at'] ? str_replace(' ', 'T', substr($c['expires_at'], 0, 16)) : '') . '">'
        . '</div></div></div>'
        . '<div class="mkt-row"><div class="mkt-label">优惠券数量</div><div class="mkt-control"><div class="radio-row">'
        . $radio('qty_mode', 'unlimited', '无限制', !empty($c['usage_limit']) ? 'limited' : 'unlimited')
        . $radio('qty_mode', 'limited', '一定数量', !empty($c['usage_limit']) ? 'limited' : 'unlimited')
        . '<span class="mkt-inline">共 <input type="number" name="usage_limit" min="1" value="' . e($c['usage_limit'] ?: 100) . '" style="width:120px"> 张</span>'
        . '</div></div></div>'
        . '<div class="mkt-row"><div class="mkt-label">每人限用</div><div class="mkt-control"><div class="radio-row">'
        . $radio('per_user_mode', 'unlimited', '无限制', $perMode)
        . $radio('per_user_mode', 'limited', '一定数量', $perMode)
        . $radio('per_user_mode', 'first', '全局首单', $perMode)
        . '<span class="mkt-inline">每人 <input type="number" name="per_user_limit" min="1" value="' . e($c['per_user_limit'] ?: 1) . '" style="width:100px"> 次</span>'
        . '</div><p class="form-hint">全局首单：仅顾客的第一笔订单可用。</p></div></div>'
        . '<div class="mkt-row"><div class="mkt-label">是否在优惠码列表显示</div><div class="mkt-control"><div class="radio-row">'
        . $radio('show_in_list', '1', '是', !empty($c['show_in_list']) ? '1' : '0')
        . $radio('show_in_list', '0', '否', !empty($c['show_in_list']) ? '1' : '0')
        . '</div><p class="form-hint">选「是」时结账页会展示可用优惠码供顾客点选。</p></div></div>'
        . '</section>'
        . '<section class="mkt-card"><div class="mkt-row"><div class="mkt-label">优惠规则</div><div class="mkt-control">'
        . '<div class="grid3"><label style="margin-top:0">优惠类型<select name="type">'
        . '<option value="percent"' . ($c['type'] === 'percent' ? ' selected' : '') . '>百分比 %</option>'
        . '<option value="fixed"' . ($c['type'] === 'fixed' ? ' selected' : '') . '>固定金额</option>'
        . '<option value="free_shipping"' . ($c['type'] === 'free_shipping' ? ' selected' : '') . '>免运费</option></select></label>'
        . '<label style="margin-top:0">面值<input type="number" step="0.01" name="value" value="' . e($c['value']) . '"></label>'
        . '<label style="margin-top:0">最低消费<input type="number" step="0.01" name="min_amount" value="' . e($c['min_amount']) . '"></label></div>'
        . adm_scope_picker($c['scope_type'] ?? 'all', $c['scope_ids'] ?? '', $c['exclude_ids'] ?? '')
        . '<label>顾客分组限定（空=不限）<input name="customer_group" value="' . e($c['customer_group'] ?? '') . '" placeholder="如 VIP"></label>'
        . '<label class="adm-switch" style="margin-top:8px"><input type="checkbox" class="switch" name="active" value="1"' . ($c['active'] ? ' checked' : '') . '> 启用优惠码</label>'
        . '</div></div></section>'
        . '<div class="mkt-foot"><a class="btn" href="' . url('admin/coupons') . '">取消</a>'
        . '<button class="btn primary" name="action" value="save">保存优惠码</button></div>'
        . '</form>'
        . '<script>(function(){'
        . 'var ni=document.querySelector("[data-name-input]");'
        . 'if(ni)ni.addEventListener("input",function(){document.querySelector("[data-name-count]").textContent=ni.value.length+"/50";});'
        . 'var ci=document.querySelector("[data-code-input]");'
        . 'function cc(){document.querySelector("[data-code-count]").textContent=ci.value.length+"/15";}'
        . 'if(ci)ci.addEventListener("input",cc);'
        . 'var rb=document.querySelector("[data-random-code]");'
        . 'if(rb)rb.addEventListener("click",function(ev){ev.preventDefault();'
        . 'var chars="ABCDEFGHJKLMNPQRSTUVWXYZ23456789",out="";'
        . 'for(var i=0;i<8;i++)out+=chars[Math.floor(Math.random()*chars.length)];'
        . 'ci.value=out;cc();});'
        . 'document.querySelectorAll(".radio-row label input").forEach(function(r){r.addEventListener("change",function(){'
        . 'r.closest(".radio-row").querySelectorAll("label").forEach(function(l){l.classList.toggle("on",l.querySelector("input").checked);});});});'
        . 'function applyTime(){var r=document.querySelector("input[name=time_mode]:checked");'
        . 'var box=document.querySelector("[data-time-range]");if(box)box.style.display=(r&&r.value==="long")?"none":"flex";}'
        . 'document.querySelectorAll("input[name=time_mode]").forEach(function(r){r.addEventListener("change",applyTime);});applyTime();'
        . '})();</script>';
    adm_footer();
}

// ================= 主题装修：模板页 + 积木编辑器 + 全局配置 =================
function adm_themes() {
    adm_require_perm('themes');
    $tab = $_GET['tab'] ?? 'mine';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        if ($action === 'activate') {
            $slug = preg_replace('/[^a-z0-9\-]/', '', $_POST['slug'] ?? '');
            if (theme_exists($slug)) { save_setting('active_theme', $slug); adm_log('主题装修', '切换主题 ' . $slug); flash('主题已切换为：' . $slug . '，前台立即生效'); }
            else flash('主题不存在', 'error');
        } elseif ($action === 'settings') {
            $slug = preg_replace('/[^a-z0-9\-]/', '', $_POST['slug'] ?? '');
            $all = json_decode(setting('theme_settings', '{}'), true) ?: [];
            $all[$slug] = [
                'primary_color' => trim($_POST['primary_color'] ?? ''),
                'hero_title' => trim($_POST['hero_title'] ?? ''),
                'hero_subtitle' => trim($_POST['hero_subtitle'] ?? ''),
                'hero_button' => trim($_POST['hero_button'] ?? ''),
            ];
            save_setting('theme_settings', json_encode($all, JSON_UNESCAPED_UNICODE));
            flash('主题设置已保存，前台立即生效');
        }
        redirect('admin/themes?tab=' . $tab);
    }
    $themes = list_themes();
    $active = setting('active_theme', 'default');
    $allSettings = json_decode(setting('theme_settings', '{}'), true) ?: [];
    adm_header('主题装修', '<a class="btn primary" href="' . url('admin/theme-editor') . '">打开积木装修编辑器</a>'
        . ' <a class="btn" href="' . url('admin/global-config') . '">全局配置</a>');
    echo '<div class="filter-tabs adm-tabs"><a href="' . url('admin/themes?tab=mine') . '"' . ($tab === 'mine' ? ' class="on"' : '') . '>我的模板</a>'
        . '<a href="' . url('admin/themes?tab=store') . '"' . ($tab === 'store' ? ' class="on"' : '') . '>模板商城</a></div>';
    if ($tab === 'store') {
        echo '<section class="adm-box"><p class="muted">将新主题文件夹放入 <code>themes/</code> 后，即可在「我的模板」中查看并一键切换。</p></section>';
    }
    echo '<div class="theme-grid">';
    foreach ($themes as $t) {
        $isActive = $t['slug'] === $active;
        $color = $t['preview_color'] ?? '#333';
        echo '<section class="adm-box theme-card' . ($isActive ? ' active' : '') . '">'
            . '<div class="theme-preview"><div class="tp-bar"><i></i><i></i><i></i></div><div class="tp-nav"></div><div class="tp-hero" style="background:' . e($color) . '"></div><div class="tp-row"><span></span><span></span><span></span></div></div>'
            . '<h2>' . e($t['name']) . ($isActive ? ' <span class="tag st-paid">使用中</span>' : '') . '</h2>'
            . '<p class="muted">' . e($t['description'] ?? '') . '<br>版本 ' . e($t['version'] ?? '1.0') . ' · 作者 ' . e($t['author'] ?? '-') . ' · 目录 themes/' . e($t['slug']) . '</p>'
            . '<p><a class="btn" href="' . url('') . '" target="_blank">预览店铺</a> '
            . '<a class="btn" href="' . url('admin/theme-editor') . '">装修</a></p>';
        if (!$isActive) {
            echo '<form method="post">' . csrf_field() . '<input type="hidden" name="slug" value="' . e($t['slug']) . '">'
                . '<button class="btn primary" name="action" value="activate">发布（启用此主题）</button></form>';
        } else {
            $s = $allSettings[$t['slug']] ?? [];
            $def = function ($k) use ($t, $s) { return $s[$k] ?? ($t['settings'][$k]['default'] ?? ''); };
            echo '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="slug" value="' . e($t['slug']) . '">'
                . '<label>主色<input type="color" name="primary_color" value="' . e($def('primary_color') ?: '#111111') . '"></label>'
                . '<label>Hero 标题<input name="hero_title" value="' . e($def('hero_title')) . '"></label>'
                . '<label>Hero 副标题<input name="hero_subtitle" value="' . e($def('hero_subtitle')) . '"></label>'
                . '<label>Hero 按钮文字<input name="hero_button" value="' . e($def('hero_button')) . '"></label>'
                . '<button class="btn primary" name="action" value="settings">保存主题设置</button></form>';
        }
        echo '</section>';
    }
    echo '</div><section class="adm-box"><h2>模板库</h2><table class="adm-table"><tr><th>名称</th><th>版本</th><th>备注</th><th>作者</th><th>目录</th><th>状态</th><th>操作</th></tr>';
    foreach ($themes as $t) {
        echo '<tr><td><strong>' . e($t['name']) . '</strong></td><td>' . e($t['version'] ?? '1.0') . '</td>'
            . '<td class="muted">' . e($t['description'] ?? '') . '</td><td>' . e($t['author'] ?? '-') . '</td>'
            . '<td><code>themes/' . e($t['slug']) . '</code></td>'
            . '<td>' . ($t['slug'] === $active ? adm_badge('使用中', 'st-paid') : adm_badge('未启用')) . '</td>'
            . '<td><a href="' . url('') . '" target="_blank">预览</a> · <a href="' . url('admin/theme-editor') . '">装修</a></td></tr>';
    }
    echo '</table></section>';
    adm_footer();
}
function adm_editor_link_options() {
    $opts = [['value' => 'products', 'label' => '全部商品'], ['value' => '', 'label' => '首页']];
    try {
        foreach (db_all("SELECT slug, title FROM collections WHERE status='active' ORDER BY sort_order,id LIMIT 50") as $c)
            $opts[] = ['value' => 'collections/' . $c['slug'], 'label' => '专辑 · ' . $c['title']];
        foreach (db_all("SELECT slug, name FROM categories WHERE COALESCE(visible,1)=1 ORDER BY sort,id LIMIT 50") as $c)
            $opts[] = ['value' => 'products?category=' . $c['slug'], 'label' => '分类 · ' . $c['name']];
        foreach (db_all("SELECT slug, title FROM products WHERE status='active' ORDER BY id DESC LIMIT 50") as $c)
            $opts[] = ['value' => 'product/' . $c['slug'], 'label' => '商品 · ' . $c['title']];
        foreach (db_all("SELECT slug, title FROM pages ORDER BY id LIMIT 30") as $c)
            $opts[] = ['value' => 'page/' . $c['slug'], 'label' => '页面 · ' . $c['title']];
    } catch (Throwable $ex) {}
    return $opts;
}
function adm_editor_data() {
    $data = ['collections' => [], 'categories' => [], 'products' => []];
    try {
        foreach (db_all("SELECT slug, title FROM collections WHERE status='active' ORDER BY sort_order,id LIMIT 100") as $c)
            $data['collections'][] = ['value' => $c['slug'], 'label' => $c['title']];
        foreach (db_all("SELECT slug, name FROM categories WHERE COALESCE(visible,1)=1 ORDER BY sort,id LIMIT 100") as $c)
            $data['categories'][] = ['value' => $c['slug'], 'label' => $c['name']];
        foreach (db_all("SELECT id, title, price, image FROM products WHERE status='active' ORDER BY sort_order,id LIMIT 1000") as $c)
            $data['products'][] = ['id' => (int)$c['id'], 'title' => $c['title'], 'price' => $c['price'], 'image' => product_image($c)];
    } catch (Throwable $ex) {}
    return $data;
}
function adm_theme_editor() {
    adm_require_perm('themes');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        $blocks = json_decode($_POST['blocks_json'] ?? '[]', true);
        if (!is_array($blocks)) { flash('积木数据格式错误', 'error'); redirect('admin/theme-editor'); }
        // 清洗
        $clean = [];
        foreach ($blocks as $b) {
            if (!isset(block_types()[$b['type'] ?? ''])) continue;
            $props = [];
            foreach (($b['props'] ?? []) as $k => $v) $props[preg_replace('/[^a-z0-9_]/', '', $k)] = is_scalar($v) ? (string)$v : '';
            $clean[] = ['id' => preg_replace('/[^a-z0-9\-]/', '', $b['id'] ?? uniqid('b')), 'type' => $b['type'],
                        'hidden' => !empty($b['hidden']) ? 1 : 0, 'props' => $props];
        }
        if ($action === 'save_draft') {
            save_setting('home_blocks_draft', json_encode($clean, JSON_UNESCAPED_UNICODE));
            adm_log('主题装修', '保存积木草稿 ' . count($clean) . ' 个区块');
            flash('草稿已保存，前台未变化。点「发布」后生效。');
        } elseif ($action === 'publish') {
            save_setting('home_blocks_draft', json_encode($clean, JSON_UNESCAPED_UNICODE));
            save_setting('home_blocks_published', json_encode($clean, JSON_UNESCAPED_UNICODE));
            adm_log('主题装修', '发布积木布局 ' . count($clean) . ' 个区块');
            flash('已发布，前台首页立即生效');
        } elseif ($action === 'reset') {
            save_setting('home_blocks_draft', '');
            save_setting('home_blocks_published', '');
            flash('已恢复默认首页布局');
        }
        redirect('admin/theme-editor');
    }
    $draft = home_blocks('draft');
    $published = home_blocks('published');
    $hasDraftDiff = json_encode($draft) !== json_encode($published);
    adm_header('积木装修编辑器', '<a class="btn" href="' . url('admin/themes') . '">返回主题装修</a>'
        . ' <a class="btn" href="' . url('') . '" target="_blank">查看店铺</a>');
    echo '<style>.adm-side,.adm-topbar{display:none!important}.adm-main{margin-left:0!important}.adm-content{padding:12px 16px!important}.adm-title-row{margin-bottom:8px}</style>'
        . ($hasDraftDiff ? '<p class="muted"><strong>当前有未发布草稿，发布后前台生效。</strong></p>' : '')
        . '<div class="adm-tabs editor-tabs"><a class="on" href="' . url('admin/theme-editor') . '">积木装修</a>'
        . '<a href="' . url('admin/global-config') . '">全局配置</a></div>'
        . '<form method="post" id="editorForm">' . csrf_field()
        . '<input type="hidden" name="blocks_json" id="blocksJson">'
        . '<div class="editor-top"><button class="btn" type="button" id="undoBtn">撤销一步</button>'
        . '<button class="btn" type="submit" name="action" value="save_draft">保存草稿</button>'
        . '<button class="btn primary" type="submit" name="action" value="publish">发布</button>'
        . '<button class="btn danger" type="submit" name="action" value="reset" onclick="return confirm(\'恢复默认布局？\')">恢复默认</button>'
        . '<span class="editor-device"><button class="btn small on" type="button" data-w="100%">桌面</button>'
        . '<button class="btn small" type="button" data-w="390px">移动</button></span></div>'
        . '<div class="editor-grid">'
        . '<aside class="editor-left adm-box"><h2>首页区块</h2><div id="blockTree"></div>'
        . '<div id="blockPalette" class="block-palette"></div></aside>'
        . '<section class="editor-mid adm-box"><div class="editor-preview-wrap"><iframe id="previewFrame" src="' . url('?preview=draft') . '" title="店铺草稿预览"></iframe></div></section>'
        . '<aside class="editor-right adm-box"><h2>设置</h2><div id="propPanel"><p class="muted">点左侧区块进行编辑。</p></div>'
        . '<div class="editor-reset"><button class="btn danger" type="submit" name="action" value="reset" form="editorForm" onclick="return confirm(\'恢复默认布局？当前装修会被默认布局覆盖。\')">恢复默认</button></div></aside>'
        . '</div></form>'
        . '<script>window.SL_LINK_OPTIONS=' . json_encode(adm_editor_link_options(), JSON_UNESCAPED_UNICODE) . ';window.SL_EDITOR_DATA=' . json_encode(adm_editor_data(), JSON_UNESCAPED_UNICODE) . ';'
        . 'window.SL_BLOCKS=' . json_encode($draft, JSON_UNESCAPED_UNICODE) . ';'
        . 'window.SL_BLOCK_TYPES=' . json_encode(block_types(), JSON_UNESCAPED_UNICODE) . ';</script>'
        . '<script src="' . url('assets/theme-editor.js') . '?v=' . @filemtime(SL_ROOT . '/assets/theme-editor.js') . '"></script>';
    adm_footer();
}
function adm_global_config() {
    adm_require_perm('themes');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $defaults = global_config_defaults();
        $saved = [];
        foreach ($defaults as $k => $def) {
            if (is_int($def)) $saved[$k] = isset($_POST[$k]) ? 1 : 0;
            else $saved[$k] = trim((string)($_POST[$k] ?? ''));
        }
        save_setting('global_config_json', json_encode($saved, JSON_UNESCAPED_UNICODE));
        adm_log('主题装修', '保存全局配置');
        flash('全局配置已保存，前台立即生效');
        redirect('admin/global-config');
    }
    $g = global_config();
    $chk = function ($k) use ($g) { return !empty($g[$k]) ? ' checked' : ''; };
    $val = function ($k) use ($g) { return e($g[$k] ?? ''); };
    $sel = function ($k, $options) use ($g) {
        $h = '<select name="' . $k . '">';
        foreach ($options as $v => $label) $h .= '<option value="' . e($v) . '"' . ((string)($g[$k] ?? '') === (string)$v ? ' selected' : '') . '>' . e($label) . '</option>';
        return $h . '</select>';
    };
    adm_header('全局配置', '<a class="btn" href="' . url('admin/themes') . '">返回主题装修</a>');
    echo '<div class="adm-tabs editor-tabs"><a href="' . url('admin/theme-editor') . '">积木装修</a>'
        . '<a class="on" href="' . url('admin/global-config') . '">全局配置</a></div>'
        . '<form method="post" class="adm-form global-config-form gc-cards">' . csrf_field()
        . '<section class="adm-box"><h2>① 常规</h2><p class="gc-card-desc">Logo、页头与图标开关</p><div class="grid3">'
        . adm_image_picker('logo_image', $g['logo_image'] ?? '', 'Logo 图片（空=文字 Logo）')
        . adm_image_picker('favicon', $g['favicon'] ?? '', 'Favicon') . '</div>'
        . '<div class="gc-switches"><label class="adm-switch"><input type="checkbox" class="switch" name="announcement_enabled" value="1"' . $chk('announcement_enabled') . '><span>显示公告栏</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="sticky_header" value="1"' . $chk('sticky_header') . '><span>页头粘性固定</span></label></div>'
        . '<div class="grid3"><label>页头风格' . $sel('header_style', ['classic' => '经典浅色', 'dark-search' => '黑底大搜索', 'centered' => '居中 Logo', 'transparent' => '透明悬浮']) . '</label>'
        . '<label>搜索框占位文案<input name="search_placeholder" value="' . $val('search_placeholder') . '"></label></div>'
        . '<div class="gc-switches"><label class="adm-switch"><input type="checkbox" class="switch" name="login_benefits" value="1"' . $chk('login_benefits') . '><span>登录页权益条</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="show_search" value="1"' . $chk('show_search') . '><span>显示搜索图标</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="show_account" value="1"' . $chk('show_account') . '><span>显示账户图标</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="show_cart" value="1"' . $chk('show_cart') . '><span>显示购物车图标</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="show_currency_switcher" value="1"' . $chk('show_currency_switcher') . '><span>显示货币切换器</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="show_language_switcher" value="1"' . $chk('show_language_switcher') . '><span>显示语言切换器</span></label></div></section>'
        . '<section class="adm-box"><h2>② 颜色（留空=主题默认）</h2><p class="gc-card-desc">留空使用主题默认色</p><div class="grid3">';
    foreach (['color_primary' => '主色', 'color_bg' => '背景', 'color_text' => '文字', 'color_button' => '按钮',
              'color_price' => '价格', 'color_link' => '链接', 'color_header_bg' => '页头背景', 'color_footer_bg' => '页脚背景'] as $k => $label) {
        echo '<label>' . $label . '<span class="color-row"><input type="color" value="' . e($g[$k] ?: '#111111') . '" oninput="this.nextElementSibling.value=this.value">'
            . '<input name="' . $k . '" value="' . $val($k) . '" placeholder="#111111"></span></label>';
    }
    echo '</div></section><section class="adm-box"><h2>③ 字体</h2><p class="gc-card-desc">标题与正文字体</p><div class="grid3">'
        . '<label>标题字体<input name="font_heading" value="' . $val('font_heading') . '" placeholder="Georgia, serif"></label>'
        . '<label>正文字体<input name="font_body" value="' . $val('font_body') . '" placeholder="-apple-system, sans-serif"></label>'
        . '<label>基础字号<input name="font_size_base" value="' . $val('font_size_base') . '" placeholder="16px"></label>'
        . '<label>标题字重<input name="font_weight_heading" value="' . $val('font_weight_heading') . '" placeholder="700"></label>'
        . '<label>行高<input name="line_height" value="' . $val('line_height') . '" placeholder="1.6"></label></div></section>'
        . '<section class="adm-box"><h2>④ 商品</h2><p class="gc-card-desc">商品卡、列表分页与详情页</p><div class="grid3">'
        . '<label>卡片样式' . $sel('card_style', ['default' => '默认', 'bordered' => '描边', 'shadow' => '阴影']) . '</label>'
        . '<label>商品卡样式' . $sel('card_layout', ['standard' => '标准版', 'minimal' => '简约版']) . '</label>'
        . '<label>桌面列数' . $sel('grid_cols_desktop', ['4' => '4 列', '5' => '5 列', '6' => '6 列']) . '</label>'
        . '<label>移动列数' . $sel('grid_cols_mobile', ['2' => '2 列', '3' => '3 列']) . '</label>'
        . '<label>列表每页数量' . $sel('products_per_page', ['12' => '12 件', '20' => '20 件（推荐）', '24' => '24 件', '40' => '40 件']) . '</label>'
        . '<label>列表分页方式' . $sel('list_pagination_mode', ['pages' => '页码分页', 'loadmore' => '加载更多']) . '</label>'
        . '<label>图片比例' . $sel('image_ratio', ['1/1' => '1:1（方形）', '4/5' => '4:5（服饰）', '3/4' => '3:4', '4/3' => '4:3', '16/9' => '16:9（宽幅）', 'auto' => '原图比例']) . '</label>'
        . '<label>悬停效果' . $sel('hover_effect', ['zoom' => '放大', 'none' => '无']) . '</label>'
        . '<label>详情主图比例' . $sel('detail_image_ratio', ['1/1' => '1:1（方形，推荐）', 'same' => '跟随商品卡', '4/5' => '4:5', '3/4' => '3:4', '4/3' => '4:3', '16/9' => '16:9', 'auto' => '原图比例']) . '</label>'
        . '<label>详情图区宽度' . $sel('detail_gallery_size', ['medium' => '中（主图约530px）', 'large' => '大（主图约650px，推荐）', 'xlarge' => '特大（主图约730px）']) . '</label>'
        . '<label>详情页布局' . $sel('product_layout', ['gallery-left' => '图库在左', 'gallery-right' => '图库在右']) . '</label>'
        . '<label>变体样式' . $sel('variant_style', ['pill' => '胶囊按钮', 'select' => '下拉选择']) . '</label>'
        . '<label>详情页标题字号' . $sel('detail_title_size', ['20' => '20px（小）', '22' => '22px', '24' => '24px（推荐）', '26' => '26px', '28' => '28px', '32' => '32px（大）']) . '</label>'
        . '<label>列表卡标题字号' . $sel('card_title_size', ['13' => '13px', '14' => '14px', '15' => '15px（推荐）', '16' => '16px', '17' => '17px']) . '</label></div>'
        . '<div class="gc-switches"><label class="adm-switch"><input type="checkbox" class="switch" name="show_compare_price" value="1"' . $chk('show_compare_price') . '><span>显示原价划线</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="discount_badge" value="1"' . $chk('discount_badge') . '><span>显示折扣徽章（卡片左上）</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="show_tags" value="1"' . $chk('show_tags') . '><span>显示商品标签行</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="show_bestseller" value="1"' . $chk('show_bestseller') . '><span>显示 Bestseller 标签</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="show_favorite" value="1"' . $chk('show_favorite') . '><span>显示收藏按钮</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="show_rating" value="1"' . $chk('show_rating') . '><span>卡片显示评分</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="quick_add" value="1"' . $chk('quick_add') . '><span>卡片快速加购按钮（价格右侧购物车图标，默认开）</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="stock_hint" value="1"' . $chk('stock_hint') . '><span>详情页库存提示</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="trust_badges" value="1"' . $chk('trust_badges') . '><span>详情页信任徽章</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="detail_promo_bar" value="1"' . $chk('detail_promo_bar') . '><span>详情页优惠码提示条</span></label>'
        . '</div><div class="grid3"><label>提示条文案<input name="detail_promo_text" value="' . $val('detail_promo_text') . '"></label></div><div class="gc-switches">'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="detail_bestseller_bar" value="1"' . $chk('detail_bestseller_bar') . '><span>热卖榜单条</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="detail_shipping_info" value="1"' . $chk('detail_shipping_info') . '><span>配送/退货/保障信息栏</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="also_viewed" value="1"' . $chk('also_viewed') . '><span>Customers Also Viewed 推荐区</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="you_may_like" value="1"' . $chk('you_may_like') . '><span>You May Also Like 推荐区</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="card_save_bar" value="1"' . $chk('card_save_bar') . '><span>卡片促销条 Save $x</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="card_trend_tag" value="1"' . $chk('card_trend_tag') . '><span>卡片趋势标签</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="card_bestseller_rank" value="1"' . $chk('card_bestseller_rank') . '><span>卡片热卖排名行</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="card_sold_count" value="1"' . $chk('card_sold_count') . '><span>卡片已售数量</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="card_almost_sold_out" value="1"' . $chk('card_almost_sold_out') . '><span>卡片 Almost sold out</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="card_fast_ship" value="1"' . $chk('card_fast_ship') . '><span>卡片快速发货标签</span></label>'
        . '</div><div class="grid3">' . adm_image_picker('list_promo_image', $g['list_promo_image'] ?? '', '列表网格促销图（空=不显示）')
        . '<label>促销图链接<input name="list_promo_link" value="' . $val('list_promo_link') . '" placeholder="products"></label>'
        . '<label>促销图插入位置（第几位）<input name="list_promo_position" type="number" min="1" max="48" value="' . $val('list_promo_position') . '"></label></div></section>'
        . '<section class="adm-box"><h2>⑤ 评论</h2><p class="gc-card-desc">评论区显示与排序</p><div class="grid3">'
        . '<label>星级样式' . $sel('review_star_style', ['gold' => '金色', 'dark' => '深色']) . '</label>'
        . '<label>评论排序' . $sel('review_sort', ['newest' => '最新优先', 'highest' => '高分优先', 'lowest' => '低分优先']) . '</label></div>'
        . '<div class="gc-switches"><label class="adm-switch"><input type="checkbox" class="switch" name="review_section" value="1"' . $chk('review_section') . '><span>详情页显示评论区</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="review_images" value="1"' . $chk('review_images') . '><span>允许图片评论（图片 URL）</span></label></div></section>'
        . '<section class="adm-box"><h2>⑥ 社交媒体</h2><p class="gc-card-desc">页脚社交链接</p><div class="grid3">';
    foreach (['social_facebook' => 'Facebook', 'social_instagram' => 'Instagram', 'social_tiktok' => 'TikTok',
              'social_youtube' => 'YouTube', 'social_twitter' => 'Twitter/X', 'social_pinterest' => 'Pinterest'] as $k => $label) {
        echo '<label>' . $label . ' 链接<input name="' . $k . '" value="' . $val($k) . '" placeholder="https://…"></label>';
    }
    echo '</div><div class="gc-switches"><label class="adm-switch"><input type="checkbox" class="switch" name="social_share" value="1"' . $chk('social_share') . '><span>商品页分享按钮</span></label></div></section>'
        . '<section class="adm-box"><h2>⑦ 账户中心</h2><p class="gc-card-desc">账户页入口开关</p><div class="gc-switches">'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="account_login_entry" value="1"' . $chk('account_login_entry') . '><span>登录/注册入口</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="account_order_lookup" value="1"' . $chk('account_order_lookup') . '><span>账户页订单查询</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="account_points_entry" value="1"' . $chk('account_points_entry') . '><span>账户页积分入口</span></label>'
        . '<label class="adm-switch"><input type="checkbox" class="switch" name="account_address_book" value="1"' . $chk('account_address_book') . '><span>账户页地址簿</span></label></div></section>'
        . '<section class="adm-box"><h2>⑧ 页脚</h2><p class="gc-card-desc">三列标题与 SHOP 默认分类数；链接在后台→菜单导航的页脚菜单里设置</p><div class="grid3">'
        . '<label>SHOP 列标题<input name="footer_shop_title" value="' . $val('footer_shop_title') . '"></label>'
        . '<label>HELP 列标题<input name="footer_help_title" value="' . $val('footer_help_title') . '"></label>'
        . '<label>ACCOUNT 列标题<input name="footer_account_title" value="' . $val('footer_account_title') . '"></label>'
        . '<label>SHOP 默认一级分类数' . $sel('footer_shop_limit', ['4' => '4 个', '6' => '6 个（推荐）', '8' => '8 个', '12' => '12 个']) . '</label></div>'
        . '<p class="muted">设置路径：装修→菜单导航→页脚 SHOP/HELP/ACCOUNT 菜单添加链接（可选分类/专辑/页面）；SHOP 菜单为空时默认显示 All Products + 一级分类。</p></section>'
        . '<div class="gc-save-bar"><button class="btn primary" type="submit">保存全局配置</button></div></form>';
    adm_footer();
}

// ================= 应用中心：系统集成模块注册表 =================
function module_registry() {
    $modules = [];
    foreach (glob(SL_ROOT . '/modules/*/manifest.json') as $file) {
        $meta = json_decode(file_get_contents($file), true);
        if (!$meta || empty($meta['key'])) continue;
        $meta['dir'] = 'modules/' . basename(dirname($file));
        $modules[$meta['key']] = $meta;
    }
    // 固定展示顺序
    $order = ['countdown','gift','recommend','recent_purchase','marquee','float_button',
              'coupon_popup','bundle','sticky_atc','exit_intent'];
    $sorted = [];
    foreach ($order as $k) if (isset($modules[$k])) $sorted[$k] = $modules[$k];
    foreach ($modules as $k => $m) if (!isset($sorted[$k])) $sorted[$k] = $m;
    return $sorted;
}
function adm_apps() {
    adm_require_perm('apps');
    $registry = module_registry();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $key = preg_replace('/[^a-z_]/', '', $_POST['pkey'] ?? '');
        if (isset($registry[$key])) {
            $cfg = plugin_config($key);
            foreach (($registry[$key]['config_fields'] ?? []) as $field) {
                $fk = $field['key'];
                if (isset($_POST['config'][$fk])) {
                    $v = trim((string)$_POST['config'][$fk]);
                    $cfg[$fk] = ($field['type'] === 'number' || $field['type'] === 'product') ? $v + 0 : $v;
                }
            }
            $exists = plugin_row($key);
            if ($exists) {
                db_exec("UPDATE plugins SET enabled = ?, config = ?, name = ?, description = ? WHERE pkey = ?",
                    [isset($_POST['enabled']) ? 1 : 0, json_encode($cfg, JSON_UNESCAPED_UNICODE),
                     $registry[$key]['name'], $registry[$key]['description'], $key]);
            } else {
                db_exec("INSERT INTO plugins (pkey, name, description, enabled, config) VALUES (?, ?, ?, ?, ?)",
                    [$key, $registry[$key]['name'], $registry[$key]['description'],
                     isset($_POST['enabled']) ? 1 : 0, json_encode($cfg, JSON_UNESCAPED_UNICODE)]);
            }
            adm_log('应用中心', (isset($_POST['enabled']) ? '启用' : '停用') . '模块 ' . $registry[$key]['name']);
            flash('应用「' . $registry[$key]['name'] . '」已保存');
        }
        redirect('admin/apps');
    }
    adm_header('应用中心');
    echo '<div class="filter-tabs adm-tabs"><a class="on" href="' . url('admin/apps') . '">我的应用</a><a href="' . url('admin/data-apps') . '">应用统计</a></div>'
        . '<section class="adm-box"><div class="toolbar"><input type="search" id="appSearch" placeholder="搜索应用名称"><span class="spacer"></span><span class="muted">共 ' . count($registry) . ' 个应用</span></div><div class="app-list">';
    foreach ($registry as $key => $meta) {
        $row = plugin_row($key);
        $enabled = $row && (int)$row['enabled'] === 1;
        $cfg = plugin_config($key);
        echo '<section class="app-row' . ($enabled ? ' active' : '') . '" data-name="' . e($meta['name']) . '">'
            . '<div class="app-ico">' . e(mb_substr($meta['name'], 0, 1, 'UTF-8')) . '</div><div class="app-main">'
            . '<h2>' . e($meta['name']) . ' ' . ($enabled ? adm_badge('已启用', 'st-paid') : adm_badge('未启用')) . '</h2>'
            . '<p class="muted">' . e($meta['description']) . '</p></div><details class="app-config"><summary class="btn">配置</summary><div class="app-config-body">'
            . '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="pkey" value="' . e($key) . '">';
        foreach (($meta['config_fields'] ?? []) as $field) {
            $fk = $field['key'];
            $val = $cfg[$fk] ?? ($field['default'] ?? '');
            if ($field['type'] === 'product') {
                echo adm_product_picker('config[' . $fk . ']', (int)$val, $field['label']);
            } elseif ($field['type'] === 'number') {
                echo '<label>' . e($field['label']) . '<input type="number" step="0.01" name="config[' . $fk . ']" value="' . e($val) . '"></label>';
            } else {
                echo '<label>' . e($field['label']) . '<input name="config[' . $fk . ']" value="' . e($val) . '"></label>';
            }
        }
        if (empty($meta['config_fields'])) echo '<p class="muted">无配置项，启用即生效。</p>';
        echo '<label class="check"><input type="checkbox" class="switch" data-switch name="enabled" value="1"' . ($enabled ? ' checked' : '') . '> 启用</label>'
            . '<p><button class="btn primary" type="submit">保存</button></p></form></div></details></section>';
    }
    echo '</div></section><script>document.getElementById("appSearch").addEventListener("input",function(){var q=this.value;document.querySelectorAll(".app-row").forEach(function(r){r.style.display=r.dataset.name.indexOf(q)>=0?"":"none";});});</script>';
    adm_footer();
}

// ================= 物流 / 税费 / 支付 / 员工（v1.2） =================
function adm_shipping_zones() {
    adm_require_perm('set-shipping');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        $id = (int)($_POST['id'] ?? 0);
        if ($action === 'delete') {
            db_exec("DELETE FROM shipping_zones WHERE id = ?", [$id]);
            flash('物流方案已删除');
        } else {
            $tiers = [];
            foreach (preg_split('/\r?\n/', trim($_POST['weight_tiers'] ?? '')) as $line) {
                $parts = array_map('trim', explode(':', $line));
                if (count($parts) === 2 && is_numeric($parts[0]) && is_numeric($parts[1])) {
                    $tiers[] = ['max_kg' => (float)$parts[0], 'fee' => (float)$parts[1]];
                }
            }
            usort($tiers, function ($a, $b) { return $a['max_kg'] <=> $b['max_kg']; });
            $data = [trim($_POST['name'] ?? ''), trim($_POST['countries'] ?? '*'),
                     (float)($_POST['standard_fee'] ?? 0), (float)($_POST['express_fee'] ?? 0),
                     (float)($_POST['free_threshold'] ?? 0), $tiers ? json_encode($tiers) : '',
                     (int)($_POST['sort'] ?? 0), trim($_POST['postcodes'] ?? ''),
                     (float)($_POST['per_item_fee'] ?? 0), (float)($_POST['surcharge'] ?? 0),
                     trim($_POST['tag_limit'] ?? ''), trim($_POST['eta_text'] ?? ''), trim($_POST['warehouse'] ?? '')];
            if ($data[0] === '') { flash('方案名称不能为空', 'error'); redirect('admin/shipping'); }
            if ($id) {
                db_exec("UPDATE shipping_zones SET name=?, countries=?, standard_fee=?, express_fee=?, free_threshold=?, weight_tiers=?, sort=?,
                         postcodes=?, per_item_fee=?, surcharge=?, tag_limit=?, eta_text=?, warehouse=? WHERE id=?",
                    array_merge($data, [$id]));
            } else {
                db_exec("INSERT INTO shipping_zones (name, countries, standard_fee, express_fee, free_threshold, weight_tiers, sort,
                         postcodes, per_item_fee, surcharge, tag_limit, eta_text, warehouse) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)", $data);
            }
            adm_log('物流设置', '保存物流方案 ' . $data[0]);
            flash('物流方案已保存，结账按国家/邮编匹配');
        }
        redirect('admin/shipping');
    }
    $editId = (int)($_GET['edit'] ?? 0);
    $edit = $editId ? db_one("SELECT * FROM shipping_zones WHERE id = ?", [$editId]) : null;
    $rows = db_all("SELECT * FROM shipping_zones ORDER BY sort ASC, id ASC");
    adm_header('物流设置', '<a class="btn primary" href="' . url('admin/shipping') . '">+ 新建方案</a>');
    echo '<section class="adm-box"><p class="muted" style="margin-top:0">通用方案与自定义方案统一管理：按收货国家（逗号分隔，<code>*</code> 全球兜底）+ 邮编前缀分区匹配；支持固定运费、满额包邮、重量阶梯、按件数计费、附加费、商品标签限定与时效说明。</p>'
        . '<table class="adm-table"><tr><th>方案</th><th>发货仓</th><th>国家</th><th>邮编分区</th><th>标准</th><th>快递</th><th>免邮门槛</th><th>按件/附加费</th><th>时效</th><th>操作</th></tr>';
    foreach ($rows as $r) {
        echo '<tr><td><strong>' . e($r['name']) . '</strong></td><td>' . e($r['warehouse'] ?? '') . '</td><td>' . e($r['countries']) . '</td>'
            . '<td class="muted">' . e($r['postcodes'] ?? '') . '</td>'
            . '<td>' . money_base($r['standard_fee']) . '</td><td>' . money_base($r['express_fee']) . '</td>'
            . '<td>' . ($r['free_threshold'] > 0 ? money_base($r['free_threshold']) : '不免邮') . '</td>'
            . '<td class="muted">' . money_base($r['per_item_fee'] ?? 0) . '/件 · +' . money_base($r['surcharge'] ?? 0) . '</td>'
            . '<td class="muted">' . e($r['eta_text'] ?? '') . '</td>'
            . '<td class="row-actions"><a href="' . url('admin/shipping?edit=' . $r['id']) . '">编辑</a>'
            . '<form method="post" onsubmit="return confirm(\'删除该方案？\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button class="danger" name="action" value="delete">删除</button></form></td></tr>';
    }
    echo '</table></section>';
    $z = $edit ?: ['id' => 0, 'name' => '', 'countries' => '', 'standard_fee' => 6.90, 'express_fee' => 14.90,
                   'free_threshold' => 75, 'weight_tiers' => '', 'sort' => 0, 'postcodes' => '', 'per_item_fee' => 0,
                   'surcharge' => 0, 'tag_limit' => '', 'eta_text' => '', 'warehouse' => ''];
    $tierLines = '';
    foreach ((json_decode($z['weight_tiers'] ?? '', true) ?: []) as $t) $tierLines .= $t['max_kg'] . ':' . $t['fee'] . "\n";
    echo '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$z['id'] . '">'
        . '<section class="adm-box"><h2>' . ($edit ? '编辑方案' : '新建方案') . '</h2>'
        . '<div class="grid2"><label>方案名称<input name="name" value="' . e($z['name']) . '" required placeholder="如 北美区"></label>'
        . '<label>发货仓<input name="warehouse" value="' . e($z['warehouse'] ?? '') . '" placeholder="如 深圳仓"></label></div>'
        . '<div class="grid2"><label>配送区域国家（逗号分隔，* = 全球兜底）<input name="countries" value="' . e($z['countries']) . '" placeholder="United States, Canada"></label>'
        . '<label>邮编分区（前缀，逗号分隔，空=不限）<input name="postcodes" value="' . e($z['postcodes'] ?? '') . '" placeholder="100,101,902"></label></div>'
        . '<div class="grid3"><label>标准运费（固定）<input type="number" step="0.01" name="standard_fee" value="' . e($z['standard_fee']) . '"></label>'
        . '<label>快递运费<input type="number" step="0.01" name="express_fee" value="' . e($z['express_fee']) . '"></label>'
        . '<label>满额包邮门槛（0=不免邮）<input type="number" step="0.01" name="free_threshold" value="' . e($z['free_threshold']) . '"></label></div>'
        . '<div class="grid3"><label>按件数计费（每件加收）<input type="number" step="0.01" name="per_item_fee" value="' . e($z['per_item_fee'] ?? 0) . '"></label>'
        . '<label>附加费（偏远/燃油等）<input type="number" step="0.01" name="surcharge" value="' . e($z['surcharge'] ?? 0) . '"></label>'
        . '<label>商品标签限定（空=不限）<input name="tag_limit" value="' . e($z['tag_limit'] ?? '') . '" placeholder="标签 slug"></label></div>'
        . '<label>重量阶梯（每行 上限kg:运费，可空；命中时标准运费按阶梯价）<textarea name="weight_tiers" rows="3" placeholder="0.5:4.90&#10;1:6.90&#10;2:9.90">' . e(trim($tierLines)) . '</textarea></label>'
        . '<div class="grid2"><label>时效说明<input name="eta_text" value="' . e($z['eta_text'] ?? '') . '" placeholder="5–10 business days"></label>'
        . '<label>排序<input type="number" name="sort" value="' . e($z['sort']) . '"></label></div>'
        . '<p><button class="btn primary" type="submit">保存方案</button></p></section></form>';
    adm_footer();
}
function adm_tax() {
    adm_require_perm('tax');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        if ($action === 'included') {
            save_setting('tax_included', isset($_POST['tax_included']) ? '1' : '0');
            flash('含税设置已保存');
        } elseif ($action === 'delete') {
            db_exec("DELETE FROM tax_rates WHERE id = ?", [(int)$_POST['id']]);
            flash('税费方案已删除');
        } elseif ($action === 'toggle') {
            $r = db_one("SELECT active FROM tax_rates WHERE id = ?", [(int)$_POST['id']]);
            if ($r) db_exec("UPDATE tax_rates SET active = ? WHERE id = ?", [$r['active'] ? 0 : 1, (int)$_POST['id']]);
            flash('税费方案状态已更新');
        } else {
            $country = trim($_POST['country'] ?? '');
            if ($country === '') { flash('请填国家/地区', 'error'); redirect('admin/tax'); }
            $tiers = [];
            foreach (array_filter(array_map('trim', explode("\n", $_POST['tiers'] ?? ''))) as $line) {
                $parts = array_map('trim', explode(',', $line));
                if (count($parts) >= 3) $tiers[] = ['min' => (float)$parts[0], 'max' => (float)$parts[1], 'rate' => (float)$parts[2]];
            }
            $id = (int)($_POST['id'] ?? 0);
            $data = [trim($_POST['name'] ?? ''), $country, (float)($_POST['rate'] ?? 0), isset($_POST['active']) ? 1 : 0,
                     $tiers ? json_encode($tiers) : null, isset($_POST['shipping_taxable']) ? 1 : 0,
                     isset($_POST['show_tax_id']) ? 1 : 0, trim($_POST['tax_id'] ?? '')];
            if ($id) db_exec("UPDATE tax_rates SET name=?, country=?, rate=?, active=?, tiers=?, shipping_taxable=?, show_tax_id=?, tax_id=? WHERE id=?",
                array_merge($data, [$id]));
            else db_exec("INSERT INTO tax_rates (name, country, rate, active, tiers, shipping_taxable, show_tax_id, tax_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)", $data);
            adm_log('税费设置', '保存税费方案 ' . $country);
            flash('税费方案已保存，结账按收货国家计税');
        }
        redirect('admin/tax');
    }
    $editId = (int)($_GET['edit'] ?? 0);
    $edit = $editId ? db_one("SELECT * FROM tax_rates WHERE id = ?", [$editId]) : null;
    $rows = db_all("SELECT * FROM tax_rates ORDER BY country ASC");
    adm_header('税费设置', '<a class="btn primary" href="' . url('admin/tax') . '">+ 新建方案</a>');
    echo '<form method="post" class="adm-form">' . csrf_field() . '<section class="adm-box"><h2>计税方式</h2>'
        . '<label class="check"><input type="checkbox" name="tax_included" value="1"' . (setting('tax_included', '0') === '1' ? ' checked' : '') . '> 商品价格含税（结账只展示税额不另加；不勾选则在结账加收）</label>'
        . '<p><button class="btn primary" name="action" value="included">保存计税方式</button></p></section></form>'
        . '<section class="adm-box"><table class="adm-table"><tr><th>方案</th><th>国家/地区</th><th>税率</th><th>阶梯</th><th>运费计税</th><th>状态</th><th>操作</th></tr>';
    foreach ($rows as $r) {
        echo '<tr><td>' . e($r['name'] ?: '-') . '</td><td>' . e($r['country']) . '</td><td>' . e($r['rate']) . '%</td>'
            . '<td class="muted">' . (!empty($r['tiers']) ? count(json_decode($r['tiers'], true) ?: []) . ' 档' : '-') . '</td>'
            . '<td>' . (!empty($r['shipping_taxable']) ? '是' : '否') . '</td>'
            . '<td>' . ($r['active'] ? adm_badge('启用', 'st-paid') : adm_badge('停用')) . '</td>'
            . '<td class="row-actions"><a href="' . url('admin/tax?edit=' . $r['id']) . '">编辑</a>'
            . '<form method="post">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button name="action" value="toggle">' . ($r['active'] ? '停用' : '启用') . '</button></form>'
            . '<form method="post" onsubmit="return confirm(\'删除该方案？\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button class="danger" name="action" value="delete">删除</button></form></td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="7" class="muted">暂无税费方案</td></tr>';
    echo '</table></section>';
    $t = $edit ?: ['id' => 0, 'name' => '', 'country' => '', 'rate' => 0, 'active' => 1, 'tiers' => '',
                   'shipping_taxable' => 0, 'show_tax_id' => 0, 'tax_id' => ''];
    $tierLines = '';
    foreach ((json_decode($t['tiers'] ?? '', true) ?: []) as $tier) {
        $tierLines .= ($tier['min'] ?? 0) . ',' . ($tier['max'] ?? 0) . ',' . ($tier['rate'] ?? 0) . "\n";
    }
    echo '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$t['id'] . '">'
        . '<section class="adm-box"><h2>' . ($edit ? '编辑税费方案' : '新建税费方案') . '</h2>'
        . '<div class="grid3"><label>方案名称<input name="name" value="' . e($t['name'] ?? '') . '" placeholder="如 德国 VAT"></label>'
        . '<label>国家/地区（与结账填写一致）<input name="country" value="' . e($t['country']) . '" required placeholder="Germany"></label>'
        . '<label>税率 %<input name="rate" type="number" step="0.001" value="' . e($t['rate']) . '"></label></div>'
        . '<label>阶梯税率（每行：金额下限,金额上限(0=不限),税率%；按折后金额命中）<textarea name="tiers" rows="3" placeholder="0,100,10&#10;100,0,19">' . e($tierLines) . '</textarea></label>'
        . '<label class="check"><input type="checkbox" name="shipping_taxable" value="1"' . (!empty($t['shipping_taxable']) ? ' checked' : '') . '> 运费计税</label>'
        . '<label class="check"><input type="checkbox" name="show_tax_id" value="1"' . (!empty($t['show_tax_id']) ? ' checked' : '') . '> 结账展示税号</label>'
        . '<label>税号<input name="tax_id" value="' . e($t['tax_id'] ?? '') . '" placeholder="DE123456789"></label>'
        . '<label class="check"><input type="checkbox" name="active" value="1"' . ($t['active'] ? ' checked' : '') . '> 启用</label>'
        . '<p><button class="btn primary" type="submit">保存方案</button></p></section></form>';
    adm_footer();
}
function payment_config_masked($row) {
    $cfg = json_decode($row['config'] ?? '{}', true) ?: [];
    return $cfg;
}
function adm_payment_settings() {
    adm_require_perm('set-payment');
    // 确保三类支付行存在（PayPal / Stripe / Stripe 钱包 / 银行转账）；COD 与其他渠道不做
    $ensure = [
        ['paypal', 'PayPal', 0, 1], ['stripe', 'Card (Stripe)', 0, 2],
        ['stripe_wallet', 'Stripe (Apple Pay / Google Pay)', 0, 3], ['bank', 'Bank transfer', 1, 4],
    ];
    foreach ($ensure as $eRow) {
        if (!db_one("SELECT id FROM payment_methods WHERE code = ?", [$eRow[0]])) {
            db_exec("INSERT INTO payment_methods (code, name, enabled, sort, instructions) VALUES (?, ?, ?, ?, '')", $eRow);
        }
    }
    // 旧版 manual/COD 选项升级后默认关闭并从结账隐藏（不删旧订单数据）
    db_exec("UPDATE payment_methods SET enabled = 0 WHERE code IN ('manual','cod','manual_cod')");
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        foreach (($_POST['methods'] ?? []) as $code => $m) {
            $row = db_one("SELECT * FROM payment_methods WHERE code = ?", [$code]);
            if (!$row) continue;
            $cfg = payment_config_masked($row);
            if ($code === 'paypal') $cfg['sandbox'] = isset($m['config']['sandbox']) ? '1' : '0';
            if ($code === 'stripe' || $code === 'stripe_wallet') $cfg['three_ds'] = isset($m['config']['three_ds']) ? '1' : '0';
            foreach (($m['config'] ?? []) as $k => $v) {
                $v = trim((string)$v);
                // 密钥字段留空 = 不修改已存值（表单不回显明文）
                if ($v === '' && in_array($k, ['secret', 'webhook_secret', 'webhook_id'], true)) continue;
                $cfg[$k] = $v;
            }
            db_exec("UPDATE payment_methods SET name = ?, enabled = ?, sort = ?, instructions = ?, config = ? WHERE code = ?",
                [trim($m['name'] ?? $row['name']), isset($m['enabled']) ? 1 : 0, (int)($m['sort'] ?? 0),
                 $m['instructions'] ?? '', json_encode($cfg, JSON_UNESCAPED_UNICODE), $code]);
        }
        save_setting('payment_manual_instructions', trim($_POST['payment_manual_instructions'] ?? ''));
        save_setting('checkout_payment_subtitle', trim($_POST['checkout_payment_subtitle'] ?? ''));
        adm_log('支付设置', '更新 PayPal/Stripe/银行转账设置');
        flash('支付设置已保存，结账页按启用项展示（密钥不回显）');
        redirect('admin/payment');
    }
    $rows = [];
    foreach (['paypal', 'stripe', 'stripe_wallet', 'bank'] as $code) {
        $r = db_one("SELECT * FROM payment_methods WHERE code = ?", [$code]);
        if ($r) $rows[$code] = $r;
    }
    adm_header('支付设置');
    // 分区卡片：PayPal / 信用卡（Stripe+钱包）/ 其他（银行转账），仅四种，不加渠道/COD
    $brandIcon = function ($code) {
        if ($code === 'paypal') return '<span class="pay-brand-text"><em>P</em>PayPal</span>';
        if ($code === 'bank') return '<svg viewBox="0 0 64 64" fill="none" stroke="#fff" stroke-width="3"><ellipse cx="28" cy="14" rx="16" ry="6"/><path d="M12 14v18c0 3.3 7.2 6 16 6s16-2.7 16-6V14"/><path d="M12 23c0 3.3 7.2 6 16 6 3 0 5.8-.3 8.2-.9"/><circle cx="46" cy="46" r="11" fill="#1f2a44"/><text x="46" y="52" text-anchor="middle" font-size="15" fill="#fff" stroke="none">$</text></svg>';
        if ($code === 'stripe_wallet') return '<svg viewBox="0 0 64 64" fill="none" stroke="#fff" stroke-width="3"><rect x="8" y="18" width="48" height="30" rx="5"/><path d="M8 28h48"/><path d="M22 40h10"/></svg><span class="pay-brand-sub">Apple Pay / Google Pay</span>';
        return '<svg viewBox="0 0 64 64" fill="none" stroke="#fff" stroke-width="3"><rect x="6" y="14" width="52" height="36" rx="5"/><path d="M6 25h52"/><path d="M13 40h12"/></svg>';
    };
    $fields = function ($code) use ($rows) {
        $r = $rows[$code]; $cfg = payment_config_masked($r); $h = '';
        if ($code === 'paypal') {
            $h .= '<div class="grid3"><label>接入方式<select name="methods[paypal][config][mode]">'
                . '<option value="manual"' . (($cfg['mode'] ?? 'manual') === 'manual' ? ' selected' : '') . '>手动转账（邮箱收款）</option>'
                . '<option value="checkout"' . (($cfg['mode'] ?? '') === 'checkout' ? ' selected' : '') . '>PayPal Checkout（自填密钥）</option>'
                . '<option value="commerce"' . (($cfg['mode'] ?? '') === 'commerce' ? ' selected' : '') . '>PayPal Commerce（自填密钥）</option></select></label>'
                . '<label>结账展示名<input name="methods[paypal][name]" value="' . e($r['name']) . '"></label>'
                . '<label>商户邮箱<input name="methods[paypal][config][merchant_email]" value="' . e($cfg['merchant_email'] ?? setting('paypal_email')) . '" placeholder="you@example.com"></label></div>'
                . '<div class="grid2"><label>Client ID<input name="methods[paypal][config][client_id]" value="' . e($cfg['client_id'] ?? '') . '"></label>'
                . '<label>Secret（留空不修改）<input type="password" name="methods[paypal][config][secret]" placeholder="' . (!empty($cfg['secret']) ? '已保存（不回显）' : '未填写') . '" autocomplete="new-password"></label></div>'
                . '<div class="grid2"><label>Webhook ID（留空不修改）<input type="password" name="methods[paypal][config][webhook_id]" placeholder="' . (!empty($cfg['webhook_id']) ? '已保存（不回显）' : '未填写') . '" autocomplete="new-password"></label>'
                . '<div class="pay-switch-cell"><label class="adm-switch"><input type="checkbox" class="switch" name="methods[paypal][config][sandbox]" value="1"' . (!empty($cfg['sandbox']) ? ' checked' : '') . '><span>沙箱模式</span></label></div></div>';
        } elseif ($code === 'bank') {
            $h .= '<div class="grid3"><label>结账展示名<input name="methods[bank][name]" value="' . e($r['name']) . '"></label>'
                . '<label>收款户名<input name="methods[bank][config][account_name]" value="' . e($cfg['account_name'] ?? '') . '"></label>'
                . '<label>银行名称<input name="methods[bank][config][bank_name]" value="' . e($cfg['bank_name'] ?? '') . '"></label></div>'
                . '<div class="grid2"><label>账号 / IBAN<input name="methods[bank][config][account_no]" value="' . e($cfg['account_no'] ?? '') . '"></label>'
                . '<label>SWIFT / BIC<input name="methods[bank][config][swift]" value="' . e($cfg['swift'] ?? '') . '"></label></div>';
        } else {
            $h .= '<div class="grid2"><label>结账展示名<input name="methods[' . $code . '][name]" value="' . e($r['name']) . '"></label>'
                . '<label>Publishable Key<input name="methods[' . $code . '][config][publishable_key]" value="' . e($cfg['publishable_key'] ?? '') . '" placeholder="pk_live_…"></label></div>'
                . '<div class="grid2"><label>Secret Key（留空不修改）<input type="password" name="methods[' . $code . '][config][secret]" placeholder="' . (!empty($cfg['secret']) ? '已保存（不回显）' : '未填写') . '" autocomplete="new-password"></label>'
                . '<label>Webhook Secret（留空不修改）<input type="password" name="methods[' . $code . '][config][webhook_secret]" placeholder="' . (!empty($cfg['webhook_secret']) ? '已保存（不回显）' : '未填写') . '" autocomplete="new-password"></label></div>'
                . '<div class="pay-switch-cell"><label class="adm-switch"><input type="checkbox" class="switch" name="methods[' . $code . '][config][three_ds]" value="1"' . (!empty($cfg['three_ds']) ? ' checked' : '') . '><span>启用 3DS 验证</span></label></div>';
        }
        $h .= '<label>付款说明（结账页展示）<textarea name="methods[' . $code . '][instructions]" rows="2">' . e($r['instructions']) . '</textarea></label>';
        return $h;
    };
    $sections = [
        ['PayPal 收款', '通过绑定 PayPal 个人账号或者 PayPal 商户账号接受 PayPal 付款。', ['paypal']],
        ['信用卡收款', '商户可以激活信用卡收款。支持 Stripe 信用卡与 Apple Pay / Google Pay 钱包；同时最多只能激活一种信用卡支付渠道。', ['stripe', 'stripe_wallet']],
        ['其他支付方式', '多元化的收款方式，为您的客户提供多样的选择。', ['bank']],
    ];
    echo '<form method="post" class="adm-form pay-form">' . csrf_field()
        . '<p class="pay-note">手动确认收款：系统不会自动扣款，买家下单后按说明付款，你在订单管理确认收款改状态。密钥只存不回显，留空表示不修改。</p>';
    foreach ($sections as $sec) {
        echo '<div class="pay-sec-head"><h2>' . $sec[0] . '</h2>'
            . '<button type="button" class="btn primary pay-add" data-pay-add="' . implode(',', $sec[2]) . '">+ 添加支付</button></div>';
        foreach ($sec[2] as $code) {
            $r = $rows[$code];
            echo '<section class="pay-card" id="pay-card-' . $code . '"><div class="pay-brand">' . $brandIcon($code) . '</div>'
                . '<div class="pay-body"><div class="pay-body-top"><strong>' . e($r['name']) . '</strong>'
                . '<span class="pay-status' . ($r['enabled'] ? ' on' : '') . '">' . ($r['enabled'] ? '已启用' : '未启用') . '</span></div>'
                . '<p class="pay-desc">' . $sec[1] . '</p>'
                . '<div class="pay-controls"><label class="adm-switch pay-enable"><input type="checkbox" class="switch" name="methods[' . $code . '][enabled]" value="1"' . ($r['enabled'] ? ' checked' : '') . '><span>启用</span></label>'
                . '<label class="pay-sort">排序<input type="number" name="methods[' . $code . '][sort]" value="' . e($r['sort']) . '"></label>'
                . '<button type="button" class="btn pay-edit" data-pay-edit="' . $code . '">编辑配置</button></div></div></section>'
                . '<section class="adm-box pay-panel" id="pay-panel-' . $code . '" hidden>' . $fields($code) . '</section>';
        }
    }
    echo '<section class="adm-box"><h2>下单成功页说明</h2>'
        . '<label>付款说明（下单成功页展示）<textarea name="payment_manual_instructions" rows="3">' . e(setting('payment_manual_instructions')) . '</textarea></label>'
        . '<label>结账页支付副标题（Payment Method 下方）<input name="checkout_payment_subtitle" value="' . e(setting('checkout_payment_subtitle', 'Secure and Reliable Checkout.')) . '"></label>'
        . '<p><button class="btn primary" type="submit">保存支付设置</button></p></section></form>'
        . '<script>(function(){function open(code,enable){var p=document.getElementById("pay-panel-"+code);if(!p)return;p.hidden=false;'
        . 'if(enable){var s=document.querySelector(\'input[name="methods[\'+code+\'][enabled]"]\');if(s)s.checked=true;}'
        . 'p.scrollIntoView({behavior:"smooth",block:"center"});}'
        . 'document.querySelectorAll("[data-pay-edit]").forEach(function(b){b.addEventListener("click",function(){var p=document.getElementById("pay-panel-"+b.dataset.payEdit);p.hidden=!p.hidden;});});'
        . 'document.querySelectorAll("[data-pay-add]").forEach(function(b){b.addEventListener("click",function(){var codes=b.dataset.payAdd.split(",");'
        . 'var target=codes.find(function(c){var s=document.querySelector(\'input[name="methods[\'+c+\'][enabled]"]\');return s&&!s.checked;})||codes[0];open(target,true);});});})();</script>';
    adm_footer();
}
function adm_staff() {
    adm_require_perm('staff');
    if (!adm_is_super()) {
        adm_header('员工管理');
        echo '<section class="adm-box"><p>只有超级管理员可以管理员工账号。</p></section>';
        adm_footer();
        return;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        $id = (int)($_POST['id'] ?? 0);
        if ($action === 'delete') {
            if ($id === (int)$_SESSION['admin_id']) flash('不能删除自己的账号', 'error');
            else { db_exec("DELETE FROM admins WHERE id = ?", [$id]); flash('员工账号已删除'); }
        } elseif ($action === 'toggle') {
            if ($id === (int)$_SESSION['admin_id']) flash('不能禁用自己的账号', 'error');
            else {
                $a = db_one("SELECT active FROM admins WHERE id = ?", [$id]);
                if ($a) db_exec("UPDATE admins SET active = ? WHERE id = ?", [$a['active'] ? 0 : 1, $id]);
                flash('员工状态已更新');
            }
        } else {
            $username = trim($_POST['username'] ?? '');
            $role = $_POST['role'] ?? 'operator';
            $presets = adm_role_presets();
            if (!isset($presets[$role])) $role = 'operator';
            // 权限树：每模块 查看/编辑/删除 三档，存 key:view 等；全勾存 key
            $perms = [];
            foreach (($_POST['perm'] ?? []) as $key => $acts) {
                $acts = array_values(array_intersect((array)$acts, ['view', 'edit', 'delete']));
                if (count($acts) >= 3) $perms[] = $key;
                else foreach ($acts as $act) $perms[] = $key . ':' . $act;
            }
            if ($role !== 'custom' && !$perms) $perms = $presets[$role][1];
            if ($username === '' && !$id) { flash('账号不能为空', 'error'); redirect('admin/staff'); }
            $mask = isset($_POST['mask_data']) ? 1 : 0;
            if ($id) {
                db_exec("UPDATE admins SET name = ?, display_title = ?, email = ?, role = ?, permissions = ?, active = ?, mask_data = ? WHERE id = ?",
                    [trim($_POST['name'] ?? ''), trim($_POST['display_title'] ?? ''), trim($_POST['email'] ?? ''), $role,
                     json_encode(array_values($perms)), isset($_POST['active']) ? 1 : 0, $mask, $id]);
                if (!empty($_POST['password'])) {
                    if (strlen($_POST['password']) < 6) { flash('密码至少 6 位，未修改密码', 'error'); redirect('admin/staff?edit=' . $id); }
                    db_exec("UPDATE admins SET password_hash = ? WHERE id = ?", [password_hash($_POST['password'], PASSWORD_DEFAULT), $id]);
                }
                flash('员工已保存');
            } else {
                if (strlen($_POST['password'] ?? '') < 6) { flash('初始密码至少 6 位', 'error'); redirect('admin/staff'); }
                if (db_one("SELECT id FROM admins WHERE username = ?", [$username])) { flash('账号已存在', 'error'); redirect('admin/staff'); }
                db_exec("INSERT INTO admins (username, password_hash, name, display_title, email, role, permissions, active, mask_data) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [$username, password_hash($_POST['password'], PASSWORD_DEFAULT), trim($_POST['name'] ?? ''), trim($_POST['display_title'] ?? ''),
                     trim($_POST['email'] ?? ''), $role, json_encode(array_values($perms)),
                     isset($_POST['active']) ? 1 : 0, $mask]);
                flash('员工账号已创建（邀请：把账号与初始密码发给员工即可登录）');
            }
            adm_log('员工管理', '保存员工 ' . $username . '（' . $role . '）');
        }
        redirect('admin/staff');
    }
    $editId = (int)($_GET['edit'] ?? 0);
    $edit = $editId ? db_one("SELECT * FROM admins WHERE id = ?", [$editId]) : null;
    $rows = db_all("SELECT * FROM admins ORDER BY id ASC");
    $presets = adm_role_presets();
    adm_header('员工管理', '<a class="btn primary" href="' . url('admin/staff') . '">+ 新建员工</a>');
    echo '<section class="adm-box"><table class="adm-table"><tr><th>账号</th><th>姓名/邮箱</th><th>角色</th><th>权限</th><th>脱敏</th><th>状态</th><th>最近登录</th><th>登录 IP/设备</th><th>操作</th></tr>';
    foreach ($rows as $r) {
        $perms = json_decode($r['permissions'] ?? '[]', true) ?: [];
        echo '<tr><td><strong>' . e($r['username']) . '</strong>' . ($r['id'] == $_SESSION['admin_id'] ? ' <span class="tag">我</span>' : '') . '</td>'
            . '<td>' . e($r['name'] ?? '') . '<br><span class="muted">' . e($r['email'] ?? '') . '</span></td>'
            . '<td>' . e($presets[$r['role']][0] ?? $r['role']) . '</td>'
            . '<td>' . ($r['role'] === 'super' ? '全部' : count($perms) . ' 项') . '</td>'
            . '<td>' . (!empty($r['mask_data']) ? '开' : '关') . '</td>'
            . '<td>' . ($r['active'] ? adm_badge('启用', 'st-paid') : adm_badge('禁用', 'st-cancelled')) . '</td>'
            . '<td>' . adm_dt($r['last_login'] ?? null) . '</td>'
            . '<td class="muted">' . e($r['last_ip'] ?? '') . '<br>' . e(mb_substr($r['last_device'] ?? '', 0, 60)) . '</td>'
            . '<td class="row-actions staff-actions"><button type="button" class="btn small" data-staff-edit="' . $r['id'] . '">编辑</button>'
            . '<form method="post">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button name="action" value="toggle">' . ($r['active'] ? '禁用' : '启用') . '</button></form>'
            . '<form method="post" onsubmit="return confirm(\'删除该员工账号？\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button class="danger" name="action" value="delete">删除</button></form></td></tr>';
    }
    echo '</table></section>';

    foreach ($rows as $r) {
        $rp = json_decode($r['permissions'] ?? '[]', true) ?: [];
        $hp = function ($key, $act) use ($rp) { return in_array($key, $rp, true) || in_array($key . ':' . $act, $rp, true); };
        echo '<div class="adm-modal-mask" id="staff-modal-' . $r['id'] . '" hidden><div class="adm-modal staff-modal">'
            . '<div class="adm-modal-head"><strong>编辑员工 · ' . e($r['username']) . '</strong>'
            . '<button type="button" class="adm-modal-close" data-staff-close aria-label="关闭">&times;</button></div>'
            . '<form method="post" class="adm-form staff-modal-form">' . csrf_field()
            . '<input type="hidden" name="id" value="' . $r['id'] . '"><input type="hidden" name="username" value="' . e($r['username']) . '">'
            . '<div class="grid2"><label>姓名<input name="name" value="' . e($r['name'] ?? '') . '"></label>'
            . '<label>称呼（概览问候）<input name="display_title" value="' . e($r['display_title'] ?? '') . '" placeholder="董事长 / Boss"></label></div>'
            . '<div class="grid2"><label>邮箱<input name="email" value="' . e($r['email'] ?? '') . '"></label>'
            . '<label>角色<select name="role">';
        foreach ($presets as $k => $v) echo '<option value="' . $k . '"' . ($r['role'] === $k ? ' selected' : '') . '>' . $v[0] . '</option>';
        echo '</select></label></div>'
            . '<label>重置密码（留空不改）<input type="password" name="password" autocomplete="new-password"></label>'
            . '<div class="staff-switches"><label class="check"><input type="checkbox" name="active" value="1"' . ($r['active'] ? ' checked' : '') . '> 启用账号</label>'
            . '<label class="check"><input type="checkbox" name="mask_data" value="1"' . (!empty($r['mask_data']) ? ' checked' : '') . '> 数据脱敏</label></div>'
            . '<h3>权限（查看/编辑/删除）</h3><div class="staff-perm-scroll"><table class="adm-table perm-tree"><tr><th>模块</th><th>查看</th><th>编辑</th><th>删除</th></tr>';
        foreach (adm_perm_groups() as $k => $label) {
            echo '<tr><td>' . e($label) . '</td>';
            foreach (['view', 'edit', 'delete'] as $act) echo '<td><input type="checkbox" name="perm[' . $k . '][]" value="' . $act . '"' . ($hp($k, $act) ? ' checked' : '') . '></td>';
            echo '</tr>';
        }
        echo '</table></div><div class="adm-modal-foot"><button type="button" class="btn" data-staff-close>取消</button>'
            . '<button class="btn primary" type="submit">保存修改</button></div></form></div></div>';
    }
    echo '<script>document.querySelectorAll("[data-staff-edit]").forEach(function(b){b.addEventListener("click",function(){var m=document.getElementById("staff-modal-"+b.dataset.staffEdit);if(m)m.hidden=false;});});'
        . 'document.querySelectorAll("[data-staff-close]").forEach(function(b){b.addEventListener("click",function(){b.closest(".adm-modal-mask").hidden=true;});});'
        . 'document.querySelectorAll(".adm-modal-mask[id^=staff-modal-]").forEach(function(m){m.addEventListener("click",function(e){if(e.target===m)m.hidden=true;});});</script>';
    $loginLogs = db_all("SELECT * FROM admin_login_log ORDER BY id DESC LIMIT 20");
    echo '<section class="adm-box"><h2>最近登录记录</h2><table class="adm-table"><tr><th>账号</th><th>IP</th><th>设备</th><th>时间</th></tr>';
    foreach ($loginLogs as $l) {
        echo '<tr><td>' . e($l['admin_name']) . '</td><td>' . e($l['ip']) . '</td><td class="muted">' . e(mb_substr($l['device'], 0, 90)) . '</td><td class="muted">' . adm_dt($l['created_at']) . '</td></tr>';
    }
    if (!$loginLogs) echo '<tr><td colspan="4" class="muted">暂无登录记录</td></tr>';
    echo '</table></section>';
    $a = $edit ?: ['id' => 0, 'username' => '', 'name' => '', 'email' => '', 'role' => 'operator',
                   'permissions' => '[]', 'active' => 1, 'mask_data' => 0];
    $editPerms = json_decode($a['permissions'] ?? '[]', true) ?: [];
    $hasPerm = function ($key, $act) use ($editPerms) {
        return in_array($key, $editPerms, true) || in_array($key . ':' . $act, $editPerms, true);
    };
    echo '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$a['id'] . '">'
        . '<section class="adm-box"><h2>' . ($edit ? '编辑员工' : '新建员工') . '</h2>'
        . '<div class="grid3"><label>账号<input name="username" value="' . e($a['username']) . '"' . ($edit ? ' disabled' : ' required') . '></label>'
        .  '<label>姓名<input name="name" value="' . e($a['name'] ?? '') . '"></label>'
        . '<label>称呼（概览问候，如 董事长/Boss，未填用姓名）<input name="display_title" value="' . e($a['display_title'] ?? '') . '" placeholder="董事长"></label>'
        . '<label>邮箱<input name="email" value="' . e($a['email'] ?? '') . '"></label></div>'
        . '<div class="grid2"><label>' . ($edit ? '重置密码（留空不改）' : '初始密码') . '<input type="password" name="password" autocomplete="new-password"></label>'
        . '<label>角色<select name="role">';
    foreach ($presets as $k => $v) echo '<option value="' . $k . '"' . ($a['role'] === $k ? ' selected' : '') . '>' . $v[0] . '</option>';
    echo '</select></label></div>'
        . '<label class="check"><input type="checkbox" name="active" value="1"' . ($a['active'] ? ' checked' : '') . '> 启用账号</label>'
        . '<label class="check"><input type="checkbox" name="mask_data" value="1"' . (!empty($a['mask_data']) ? ' checked' : '') . '> 数据脱敏（顾客邮箱/电话打码显示）</label>'
        . '<h3>权限树（每模块 查看/编辑/删除；运营/客服不勾选则用角色预设）</h3>'
        . '<table class="adm-table perm-tree"><tr><th>模块</th><th>查看</th><th>编辑</th><th>删除</th></tr>';
    foreach (adm_perm_groups() as $k => $label) {
        echo '<tr><td>' . e($label) . '</td>';
        foreach (['view', 'edit', 'delete'] as $act) {
            echo '<td><input type="checkbox" name="perm[' . $k . '][]" value="' . $act . '"' . ($hasPerm($k, $act) ? ' checked' : '') . '></td>';
        }
        echo '</tr>';
    }
    echo '</table><p><button class="btn primary" type="submit">保存员工</button></p></section></form>';
    adm_footer();
}

// ================= 系统设置（16 卡，COD 按用户要求不做） =================
function system_cards() {
    return [
        'basic' => ['基础配置', '店名、Logo、客服邮箱/电话、地址、货币、语言、时区、店铺开关、访问密码'],
        'pixel' => ['广告像素', 'Meta/Google/TikTok/GA4/GTM 等平台 ID 与事件开关'],
        'habits' => ['购物习惯', '结账字段、游客结账、小费、条款同意、弃单邮件间隔、购物车抽屉'],
        'attribution' => ['订单归因', '首次/末次点击、归因窗口、UTM 参数映射'],
        'email' => ['邮件通知', '订单/发货模板、发件人、SMTP 配置'],
        'currency' => ['货币管理', '多货币启用、手动汇率、加价、取整、切换器样式'],
        'phrases' => ['常用话术', '客服快捷回复分组话术'],
        'scripts' => ['自定义脚本', 'head/body/结账/订单完成页注入脚本'],
        'metafields' => ['元字段', '商品/专辑/订单/顾客/博客/页面自定义字段'],
        'webhook' => ['Webhook', '订单/商品/顾客事件回调，签名发送与重试'],
        'developer' => ['开发者', 'API 应用与只读 REST 接口权限'],
        'custom-files' => ['自定义文件', 'robots.txt 等在线编辑并真实输出'],
        'test-mode' => ['测试模式', '测试订单标记隔离、报表排除'],
        'proxy' => ['路径代理', '源路径重定向/代理规则（防 SSRF）'],
        'terms' => ['交易条款', '条款正文与结账勾选文案'],
        'tokens' => ['访问令牌', 'API 令牌生成/权限/过期/吊销（只显示一次）'],
    ];
}
function adm_settings() {
    adm_require_perm('set-system');
    $section = $_GET['section'] ?? '';
    if ($section && isset(system_cards()[$section])) { adm_system_card($section); return; }
    adm_header('系统设置');
    echo '<div class="system-grid sys-grid">';
    foreach (system_cards() as $key => $card) {
        echo '<a class="system-card" href="' . url('admin/system/' . $key) . '"><strong>' . e($card[0]) . '</strong>'
            . '<p>' . e($card[1]) . '</p><span class="sys-arrow">›</span></a>';
    }
    echo '</div>';
    adm_footer();
}
function adm_system_save_settings($keys, $checkboxKeys = []) {
    foreach ($keys as $k) {
        if (in_array($k, $checkboxKeys, true)) save_setting($k, isset($_POST[$k]) ? '1' : '0');
        elseif (isset($_POST[$k])) save_setting($k, trim((string)$_POST[$k]));
    }
}
function adm_system_card($card) {
    adm_require_perm('set-system');
    $cards = system_cards();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        adm_system_card_post($card);
        redirect('admin/system/' . $card);
    }
    adm_header('系统设置 · ' . $cards[$card][0], '<a class="btn" href="' . url('admin/settings') . '">返回全部卡片</a>');
    $v = function ($k, $d = '') { return e(setting($k, $d)); };
    $chk = function ($k, $d = '0') { return setting($k, $d) === '1' ? ' checked' : ''; };
    echo '<form method="post" class="adm-form sys-form">' . csrf_field();
    if ($card === 'basic') {
        echo '<section class="adm-box"><h2>基础配置</h2><div class="grid2">'
            . '<label>店铺名称<input name="store_name" value="' . $v('store_name') . '"></label>'
            . '<label>Logo 文字<input name="logo_text" value="' . $v('logo_text') . '"></label>'
            . '<label>概览称呼（问候语，如 董事长 / Boss）<input name="boss_title" value="' . $v('boss_title', '董事长') . '" placeholder="董事长"></label></div>'
            . '<div class="grid3"><label>基础货币代码<input name="currency" value="' . $v('currency', 'USD') . '"></label>'
            . '<label>语言<input name="store_language" value="' . $v('store_language', 'en') . '"></label>'
            . '<label>时区<input name="store_timezone" value="' . $v('store_timezone', 'Asia/Shanghai') . '"></label></div>'
            . '<div class="grid2"><label>客服邮箱<input name="contact_email" value="' . $v('contact_email') . '"></label>'
            . '<label>客服电话<input name="contact_phone" value="' . $v('contact_phone') . '"></label></div>'
            . '<label>店铺地址<input name="store_address" value="' . $v('store_address') . '"></label>'
            . '<label>顶部公告栏文案（留空隐藏）<input name="announcement" value="' . $v('announcement') . '"></label>'
            . '<div class="switch-row">'
            . '<label class="adm-switch"><input type="checkbox" class="switch" name="store_open" value="1"' . $chk('store_open', '1') . '> 店铺营业</label>'
            . '<span class="hint">关闭后前台显示维护页</span>'
            . '<label class="adm-switch"><input type="checkbox" class="switch" name="store_password_enabled" value="1"' . $chk('store_password_enabled') . '> 前台访问密码</label>'
            . '<label class="adm-switch"><input type="checkbox" class="switch" name="store_password_clear" value="1"> 清除访问密码</label>'
            . '</div>'
            . '<label>访问密码（留空不修改）<input type="password" name="store_password" placeholder="' . (setting('store_password') ? '已保存（不回显）' : '未设置') . '" autocomplete="new-password"></label></section>';
    } elseif ($card === 'pixel') {
        echo '<section class="adm-box"><h2>广告像素</h2><p class="muted">填 ID 即在前台埋点：PageView / 查看商品 / 加购 / 发起结账 / 购买。留空不加载。</p>'
            . '<div class="grid2"><label>Meta (Facebook) Pixel ID<input name="pixel_meta" value="' . $v('pixel_meta') . '"></label>'
            . '<label>Google Ads ID<input name="pixel_google_ads" value="' . $v('pixel_google_ads') . '" placeholder="AW-xxxxxxxxx"></label></div>'
            . '<div class="grid2"><label>TikTok Pixel ID<input name="pixel_tiktok" value="' . $v('pixel_tiktok') . '"></label>'
            . '<label>GA4 衡量 ID<input name="pixel_ga4" value="' . $v('pixel_ga4') . '" placeholder="G-xxxxxxxxxx"></label></div>'
            . '<div class="grid2"><label>GTM 容器 ID<input name="pixel_gtm" value="' . $v('pixel_gtm') . '" placeholder="GTM-xxxxxxx"></label>'
            . '<label>Snapchat Pixel ID<input name="pixel_snapchat" value="' . $v('pixel_snapchat') . '"></label></div>'
            . '<div class="grid2"><label>Pinterest Tag ID<input name="pixel_pinterest" value="' . $v('pixel_pinterest') . '"></label>'
            . '<label>Twitter/X Pixel ID<input name="pixel_twitter" value="' . $v('pixel_twitter') . '"></label></div>'
            . '<label>Microsoft/Bing UET ID<input name="pixel_bing" value="' . $v('pixel_bing') . '"></label></section>';
    } elseif ($card === 'habits') {
        echo '<section class="adm-box"><h2>购物习惯</h2>'
            . '<label class="check"><input type="checkbox" name="habit_guest_checkout" value="1"' . $chk('habit_guest_checkout', '1') . '> 允许游客结账（关闭则必须登录）</label>'
            . '<label class="check"><input type="checkbox" name="habit_phone_required" value="1"' . $chk('habit_phone_required') . '> 结账电话必填</label>'
            . '<label class="check"><input type="checkbox" name="habit_order_note" value="1"' . $chk('habit_order_note', '1') . '> 显示订单备注框</label>'
            . '<label class="check"><input type="checkbox" name="habit_tip" value="1"' . $chk('habit_tip') . '> 结账小费选项（0/5/10/15%）</label>'
            . '<label class="check"><input type="checkbox" name="habit_agree_terms" value="1"' . $chk('habit_agree_terms') . '> 必须勾选同意条款才能下单</label>'
            . '<div class="grid2"><label>地址格式<select name="habit_address_format">'
            . '<option value="standard"' . (setting('habit_address_format') === 'standard' ? ' selected' : '') . '>标准（省/市/地址/邮编）</option>'
            . '<option value="simple"' . (setting('habit_address_format') === 'simple' ? ' selected' : '') . '>简洁（市/地址）</option></select></label>'
            . '<label>弃单邮件间隔（小时，0=不发）<input type="number" name="habit_abandoned_email_hours" value="' . $v('habit_abandoned_email_hours', '0') . '"></label></div>'
            . '<label>购物车抽屉行为<select name="habit_cart_drawer">'
            . '<option value="drawer"' . (setting('habit_cart_drawer', 'drawer') === 'drawer' ? ' selected' : '') . '>加购后打开抽屉</option>'
            . '<option value="page"' . (setting('habit_cart_drawer') === 'page' ? ' selected' : '') . '>加购后跳购物车页</option>'
            . '<option value="stay"' . (setting('habit_cart_drawer') === 'stay' ? ' selected' : '') . '>停留当前页</option></select></label></section>';
    } elseif ($card === 'attribution') {
        echo '<section class="adm-box"><h2>订单归因</h2>'
            . '<label>归因模型<select name="attribution_model">'
            . '<option value="last"' . (setting('attribution_model', 'last') === 'last' ? ' selected' : '') . '>末次点击</option>'
            . '<option value="first"' . (setting('attribution_model') === 'first' ? ' selected' : '') . '>首次点击</option></select></label>'
            . '<label>归因窗口（天）<input type="number" name="attribution_window_days" value="' . $v('attribution_window_days', '30') . '"></label>'
            . '<p class="muted">UTM 参数映射：utm_source / utm_medium / utm_campaign 自动捕获并写入订单归因（订单详情可见）；带 spm 参数的链接同时记录到来源。</p></section>';
    } elseif ($card === 'email') {
        echo '<section class="adm-box"><h2>邮件通知与 SMTP</h2>'
            . '<p class="muted">配置 SMTP 后系统将自动发送通知邮件，发送数据将同步至邮件详情报表。模板变量：{{order_no}} {{name}} {{total}} {{tracking_no}} {{store_name}}。</p>'
            . '<div class="grid3"><label>SMTP 主机<input name="smtp_host" value="' . $v('smtp_host') . '" placeholder="smtp.example.com"></label>'
            . '<label>端口<input name="smtp_port" value="' . $v('smtp_port', '465') . '"></label>'
            . '<label>发件人<input name="smtp_from" value="' . $v('smtp_from') . '" placeholder="store@example.com"></label></div>'
            . '<div class="grid2"><label>SMTP 账号<input name="smtp_user" value="' . $v('smtp_user') . '"></label>'
            . '<label>SMTP 密码/授权码（留空不修改）<input type="password" name="smtp_pass" placeholder="' . (setting('smtp_pass') ? '已保存（不回显）' : '未填写') . '" autocomplete="new-password"></label></div>'
            . '<label class="check"><input type="checkbox" name="email_order_enabled" value="1"' . $chk('email_order_enabled', '1') . '> 订单确认邮件</label>'
            . '<label class="check"><input type="checkbox" name="email_ship_enabled" value="1"' . $chk('email_ship_enabled', '1') . '> 发货通知邮件</label>'
            . '<div class="grid2"><label>订单确认标题<input name="email_order_subject" value="' . $v('email_order_subject') . '"></label>'
            . '<label>发货标题<input name="email_ship_subject" value="' . $v('email_ship_subject') . '"></label></div>'
            . '<label>订单确认正文<textarea name="email_order_body" rows="4">' . $v('email_order_body') . '</textarea></label>'
            . '<label>发货正文<textarea name="email_ship_body" rows="4">' . $v('email_ship_body') . '</textarea></label></section>';
    } elseif ($card === 'currency') {
        $rows = currencies_list();
        echo '<section class="adm-box"><h2>货币管理</h2><p class="muted">基础货币 ' . e(setting('currency', 'USD'))
            . ' 为结算货币；其他货币按手动汇率在前台换算显示（结算仍按基础货币，结账页注明）。汇率 = 1 基础货币兑多少目标货币。</p>'
            . '<table class="adm-table"><tr><th>启用</th><th>货币代码</th><th>汇率</th></tr>';
        foreach ($rows as $i => $r) {
            echo '<tr><td><input type="checkbox" name="cur[' . $i . '][enabled]" value="1"' . (!empty($r['enabled']) ? ' checked' : '') . '></td>'
                . '<td><input name="cur[' . $i . '][code]" value="' . e($r['code']) . '"></td>'
                . '<td><input type="number" step="0.0001" name="cur[' . $i . '][rate]" value="' . e($r['rate']) . '"></td></tr>';
        }
        echo '<tr><td><input type="checkbox" name="cur[new][enabled]" value="1" checked></td>'
            . '<td><input name="cur[new][code]" placeholder="新增如 EUR"></td>'
            . '<td><input type="number" step="0.0001" name="cur[new][rate]" placeholder="0.92"></td></tr></table>'
            . '<div class="grid3"><label>汇率加价 %<input type="number" step="0.1" name="currency_markup_pct" value="' . $v('currency_markup_pct', '0') . '"></label>'
            . '<label>价格取整规则<select name="currency_rounding">'
            . '<option value="none"' . (setting('currency_rounding', 'none') === 'none' ? ' selected' : '') . '>不取整</option>'
            . '<option value="whole"' . (setting('currency_rounding') === 'whole' ? ' selected' : '') . '>整数</option>'
            . '<option value="point99"' . (setting('currency_rounding') === 'point99' ? ' selected' : '') . '>.99</option>'
            . '<option value="point95"' . (setting('currency_rounding') === 'point95' ? ' selected' : '') . '>.95</option></select></label>'
            . '<label>切换器样式<select name="currency_switcher_style">'
            . '<option value="select"' . (setting('currency_switcher_style', 'select') === 'select' ? ' selected' : '') . '>下拉框</option>'
            . '<option value="buttons"' . (setting('currency_switcher_style') === 'buttons' ? ' selected' : '') . '>按钮组</option></select></label></div></section>';
    } elseif ($card === 'phrases') {
        $rows = db_all("SELECT * FROM phrases ORDER BY group_name ASC, sort ASC, id ASC");
        echo '<section class="adm-box"><h2>常用话术</h2><table class="adm-table"><tr><th>分组</th><th>标题</th><th>内容</th><th>操作</th></tr>';
        foreach ($rows as $r) {
            echo '<tr><td>' . e($r['group_name']) . '</td><td><strong>' . e($r['title']) . '</strong></td><td>' . e($r['content']) . '</td>'
                . '<td class="row-actions"><button type="button" onclick="navigator.clipboard&&navigator.clipboard.writeText(' . e(json_encode($r['content'])) . ');this.textContent=\'已复制\';">复制</button>'
                . '<form method="post">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button class="danger" name="action" value="delete">删除</button></form></td></tr>';
        }
        echo '</table></section><section class="adm-box"><h2>新建话术</h2>'
            . '<div class="grid2"><label>分组<input name="group_name" value="通用"></label><label>标题<input name="title" required></label></div>'
            . '<label>内容（可用 {{name}} {{order_no}} {{tracking_no}}）<textarea name="content" rows="3" required></textarea></label>'
            . '<label>排序<input type="number" name="sort" value="0"></label></section>';
    } elseif ($card === 'scripts') {
        $rows = db_all("SELECT * FROM custom_scripts ORDER BY id DESC");
        echo '<section class="adm-box"><h2>自定义脚本</h2><table class="adm-table"><tr><th>名称</th><th>位置</th><th>生效页面</th><th>状态</th><th>操作</th></tr>';
        foreach ($rows as $r) {
            echo '<tr><td><strong>' . e($r['name']) . '</strong></td><td>' . e($r['position']) . '</td><td>' . e($r['pages']) . '</td>'
                . '<td>' . ($r['active'] ? adm_badge('启用', 'st-paid') : adm_badge('停用')) . '</td>'
                . '<td class="row-actions"><form method="post">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button name="action" value="toggle">' . ($r['active'] ? '停用' : '启用') . '</button></form>'
                . '<form method="post" onsubmit="return confirm(\'删除脚本？\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button class="danger" name="action" value="delete">删除</button></form></td></tr>';
        }
        if (!$rows) echo '<tr><td colspan="5" class="muted">暂无脚本</td></tr>';
        echo '</table></section><section class="adm-box"><h2>新建脚本</h2>'
            . '<div class="grid3"><label>名称<input name="name" required></label>'
            . '<label>嵌入位置<select name="position"><option value="head">head</option><option value="body">body 底部</option>'
            . '<option value="checkout">结账页</option><option value="order_success">订单完成页</option></select></label>'
            . '<label>生效页面（all 或 home,products,product…）<input name="pages" value="all"></label></div>'
            . '<label>代码<textarea name="code" rows="6" placeholder="<script>...</script>"></textarea></label></section>';
    } elseif ($card === 'metafields') {
        $rows = db_all("SELECT * FROM metafield_defs ORDER BY owner_type ASC, id ASC");
        $ownerLabels = ['product' => '商品', 'collection' => '专辑', 'order' => '订单', 'customer' => '顾客', 'blog' => '博客', 'page' => '页面'];
        echo '<section class="adm-box"><h2>元字段定义</h2><table class="adm-table"><tr><th>对象</th><th>名称</th><th>命名空间.键名</th><th>类型</th><th>必填</th><th>前台可见</th><th>操作</th></tr>';
        foreach ($rows as $r) {
            echo '<tr><td>' . e($ownerLabels[$r['owner_type']] ?? $r['owner_type']) . '</td><td><strong>' . e($r['name']) . '</strong></td>'
                . '<td><code>' . e($r['namespace'] . '.' . $r['field_key']) . '</code></td><td>' . e($r['field_type']) . '</td>'
                . '<td>' . ($r['required'] ? '是' : '否') . '</td><td>' . ($r['front_visible'] ? '是' : '否') . '</td>'
                . '<td class="row-actions"><form method="post" onsubmit="return confirm(\'删除该元字段定义？\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button class="danger" name="action" value="delete">删除</button></form></td></tr>';
        }
        if (!$rows) echo '<tr><td colspan="7" class="muted">暂无元字段</td></tr>';
        echo '</table></section><section class="adm-box"><h2>新建元字段</h2>'
            . '<div class="grid3"><label>对象类型<select name="owner_type">';
        foreach ($ownerLabels as $k => $label) echo '<option value="' . $k . '">' . $label . '</option>';
        echo '</select></label><label>名称<input name="name" required placeholder="如 产地"></label>'
            . '<label>类型<select name="field_type"><option value="text">文本</option><option value="number">数字</option>'
            . '<option value="boolean">布尔</option><option value="date">日期</option><option value="image">图片</option><option value="json">JSON</option></select></label></div>'
            . '<div class="grid2"><label>命名空间<input name="namespace" value="custom"></label>'
            . '<label>键名<input name="field_key" required placeholder="origin"></label></div>'
            . '<label>校验规则（说明文字）<input name="validation" placeholder="如 必填、最长 50 字"></label>'
            . '<label class="check"><input type="checkbox" name="required" value="1"> 必填</label>'
            . '<label class="check"><input type="checkbox" name="front_visible" value="1" checked> 前台可见（商品页等展示）</label>'
            . '<p class="muted">定义后在商品等编辑页填值；前台可见的商品元字段在商品详情页展示。</p></section>';
    } elseif ($card === 'webhook') {
        $rows = db_all("SELECT * FROM webhooks ORDER BY id DESC");
        $logs = db_all("SELECT l.*, w.name AS wname FROM webhook_logs l LEFT JOIN webhooks w ON w.id = l.webhook_id ORDER BY l.id DESC LIMIT 30");
        echo '<section class="adm-box"><h2>Webhook</h2><table class="adm-table"><tr><th>名称</th><th>事件</th><th>回调 URL</th><th>状态</th><th>操作</th></tr>';
        foreach ($rows as $r) {
            echo '<tr><td><strong>' . e($r['name']) . '</strong></td><td class="muted">' . e($r['events']) . '</td><td class="muted">' . e($r['url']) . '</td>'
                . '<td>' . ($r['active'] ? adm_badge('启用', 'st-paid') : adm_badge('停用')) . '</td>'
                . '<td class="row-actions"><form method="post">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button name="action" value="test">发送测试</button></form>'
                . '<form method="post">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button name="action" value="toggle">' . ($r['active'] ? '停用' : '启用') . '</button></form>'
                . '<form method="post" onsubmit="return confirm(\'删除 Webhook？\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button class="danger" name="action" value="delete">删除</button></form></td></tr>';
        }
        if (!$rows) echo '<tr><td colspan="5" class="muted">暂无 Webhook</td></tr>';
        echo '</table></section><section class="adm-box"><h2>新建 Webhook</h2>'
            . '<label>名称<input name="name" required></label><label>回调 URL<input name="url" required placeholder="https://example.com/hook"></label>'
            . '<label>签名密钥（HMAC-SHA256，请求头 X-ShopLite-Signature）<input name="secret"></label>'
            . '<h3>订阅事件</h3><div class="check-grid">';
        foreach (['order_created' => '订单创建', 'order_paid' => '订单支付', 'order_shipped' => '订单发货',
                  'order_cancelled' => '订单取消', 'product_created' => '商品创建', 'product_updated' => '商品更新',
                  'product_deleted' => '商品删除', 'customer_registered' => '顾客注册'] as $ev => $label) {
            echo '<label class="check"><input type="checkbox" name="events[]" value="' . $ev . '"> ' . $label . '</label>';
        }
        echo '</div></section><section class="adm-box"><h2>发送日志（失败可手动重试）</h2>'
            . '<table class="adm-table"><tr><th>Webhook</th><th>事件</th><th>状态码</th><th>结果</th><th>时间</th><th>操作</th></tr>';
        foreach ($logs as $l) {
            echo '<tr><td>' . e($l['wname'] ?? '-') . '</td><td>' . e($l['event']) . '</td><td>' . (int)$l['status_code'] . '</td>'
                . '<td>' . ($l['success'] ? adm_badge('成功', 'st-paid') : adm_badge('失败', 'st-cancelled')) . '</td>'
                . '<td class="muted">' . adm_dt($l['created_at']) . '</td>'
                . '<td class="row-actions"><form method="post">' . csrf_field() . '<input type="hidden" name="id" value="' . $l['id'] . '"><button name="action" value="retry">重试</button></form></td></tr>';
        }
        if (!$logs) echo '<tr><td colspan="6" class="muted">暂无发送记录</td></tr>';
        echo '</table></section>';
    } elseif ($card === 'developer') {
        $apps = db_all("SELECT * FROM api_apps ORDER BY id DESC");
        echo '<section class="adm-box"><h2>开发者 API</h2>'
            . '<p class="muted">只读 REST 接口：<code>GET /api/v1/products</code>、<code>GET /api/v1/orders</code>、<code>GET /api/v1/customers</code>，'
            . '请求头 <code>Authorization: Bearer &lt;令牌&gt;</code>（令牌在「访问令牌」卡生成）。权限范围决定可读资源。</p>'
            . '<table class="adm-table"><tr><th>应用</th><th>权限范围</th><th>状态</th><th>操作</th></tr>';
        foreach ($apps as $r) {
            echo '<tr><td><strong>' . e($r['name']) . '</strong></td><td>' . e($r['scopes']) . '</td>'
                . '<td>' . ($r['active'] ? adm_badge('启用', 'st-paid') : adm_badge('停用')) . '</td>'
                . '<td class="row-actions"><form method="post">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button name="action" value="toggle">' . ($r['active'] ? '停用' : '启用') . '</button></form>'
                . '<form method="post" onsubmit="return confirm(\'删除应用？其令牌一并失效\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button class="danger" name="action" value="delete">删除</button></form></td></tr>';
        }
        if (!$apps) echo '<tr><td colspan="4" class="muted">暂无 API 应用</td></tr>';
        echo '</table></section><section class="adm-box"><h2>创建应用</h2>'
            . '<label>应用名称<input name="name" required placeholder="如 ERP 同步"></label><h3>API 权限范围</h3><div class="check-grid">'
            . '<label class="check"><input type="checkbox" name="scopes[]" value="products" checked> 商品只读</label>'
            . '<label class="check"><input type="checkbox" name="scopes[]" value="orders"> 订单只读</label>'
            . '<label class="check"><input type="checkbox" name="scopes[]" value="customers"> 顾客只读</label></div></section>';
    } elseif ($card === 'custom-files') {
        $rows = db_all("SELECT * FROM custom_files ORDER BY path ASC");
        $editId = (int)($_GET['edit'] ?? 0);
        $edit = $editId ? db_one("SELECT * FROM custom_files WHERE id = ?", [$editId]) : null;
        echo '<section class="adm-box"><h2>自定义文件</h2><p class="muted">保存后在对应路径真实输出，如 <code>/robots.txt</code>。</p>'
            . '<table class="adm-table"><tr><th>文件名</th><th>路径</th><th>状态</th><th>更新</th><th>操作</th></tr>';
        foreach ($rows as $r) {
            echo '<tr><td><strong>' . e($r['filename']) . '</strong></td><td><a href="' . url($r['path']) . '" target="_blank">/' . e($r['path']) . '</a></td>'
                . '<td>' . ($r['active'] ? adm_badge('启用', 'st-paid') : adm_badge('停用')) . '</td><td class="muted">' . adm_dt($r['updated_at']) . '</td>'
                . '<td class="row-actions"><a href="' . url('admin/system/custom-files?edit=' . $r['id']) . '">编辑</a>'
                . '<form method="post" onsubmit="return confirm(\'删除该文件？\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button class="danger" name="action" value="delete">删除</button></form></td></tr>';
        }
        echo '</table></section>';
        $f = $edit ?: ['id' => 0, 'filename' => '', 'path' => '', 'content' => '', 'active' => 1];
        echo '<section class="adm-box"><h2>' . ($edit ? '编辑文件' : '新建文件') . '</h2>'
            . '<input type="hidden" name="id" value="' . (int)$f['id'] . '">'
            . '<div class="grid2"><label>文件名<input name="filename" value="' . e($f['filename']) . '" required placeholder="robots.txt"></label>'
            . '<label>路径<input name="path" value="' . e($f['path']) . '" required placeholder="robots.txt"></label></div>'
            . '<label>内容<textarea name="content" rows="10" style="font-family:monospace">' . e($f['content']) . '</textarea></label>'
            . '<label class="check"><input type="checkbox" name="active" value="1"' . ($f['active'] ? ' checked' : '') . '> 启用</label></section>';
    } elseif ($card === 'test-mode') {
        echo '<section class="adm-box"><h2>测试模式</h2>'
            . '<p class="muted">开启后：新订单标记为测试订单（订单列表带「测试」标），数据报表默认排除测试订单；'
            . '前台顶部显示测试模式提示条。关闭后恢复正常统计（历史测试标记保留）。</p>'
            . '<label class="check"><input type="checkbox" name="test_mode" value="1"' . $chk('test_mode') . '> 开启测试模式</label></section>';
    } elseif ($card === 'proxy') {
        $rows = db_all("SELECT * FROM proxy_rules ORDER BY id DESC");
        echo '<section class="adm-box"><h2>路径代理</h2><p class="muted">源路径访问时按规则重定向或代理到目标 URL。防 SSRF：目标为内网/localhost 地址时拒绝保存。</p>'
            . '<table class="adm-table"><tr><th>源路径</th><th>目标 URL</th><th>模式</th><th>转发请求头</th><th>状态</th><th>操作</th></tr>';
        foreach ($rows as $r) {
            echo '<tr><td><code>/' . e($r['source_path']) . '</code></td><td class="muted">' . e($r['target_url']) . '</td>'
                . '<td>' . ($r['mode'] === 'proxy' ? '代理' : '重定向') . '</td><td>' . ($r['forward_headers'] ? '是' : '否') . '</td>'
                . '<td>' . ($r['active'] ? adm_badge('启用', 'st-paid') : adm_badge('停用')) . '</td>'
                . '<td class="row-actions"><form method="post">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button name="action" value="toggle">' . ($r['active'] ? '停用' : '启用') . '</button></form>'
                . '<form method="post" onsubmit="return confirm(\'删除规则？\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button class="danger" name="action" value="delete">删除</button></form></td></tr>';
        }
        if (!$rows) echo '<tr><td colspan="6" class="muted">暂无代理规则</td></tr>';
        echo '</table></section><section class="adm-box"><h2>新建规则</h2>'
            . '<div class="grid2"><label>源路径（不带斜杠）<input name="source_path" required placeholder="old-page"></label>'
            . '<label>目标 URL<input name="target_url" required placeholder="https://example.com/new"></label></div>'
            . '<label>模式<select name="mode"><option value="redirect">重定向（302）</option><option value="proxy">代理（服务端抓取输出）</option></select></label>'
            . '<label class="check"><input type="checkbox" name="forward_headers" value="1"> 转发请求头（代理模式）</label></section>';
    } elseif ($card === 'terms') {
        echo '<section class="adm-box"><h2>交易条款</h2>'
            . '<label>条款正文（结账页条款链接展示；空行分段）<textarea name="terms_text" rows="10">' . $v('terms_text') . '</textarea></label>'
            . '<label>结账勾选文案<input name="terms_checkbox_text" value="' . $v('terms_checkbox_text', 'I agree to the Terms of Service') . '"></label>'
            . '<p class="muted">是否强制勾选在「购物习惯」卡设置。</p></section>';
    } elseif ($card === 'tokens') {
        $apps = db_all("SELECT * FROM api_apps WHERE active = 1 ORDER BY id ASC");
        $rows = db_all("SELECT t.*, a.name AS app_name FROM access_tokens t LEFT JOIN api_apps a ON a.id = t.app_id ORDER BY t.id DESC");
        if (!empty($_SESSION['new_token'])) {
            echo '<div class="adm-flash">新令牌（只显示一次，请立即复制保存）：<code>' . e($_SESSION['new_token']) . '</code></div>';
            unset($_SESSION['new_token']);
        }
        echo '<section class="adm-box"><h2>访问令牌</h2><table class="adm-table"><tr><th>名称</th><th>应用</th><th>权限</th><th>过期</th><th>最近使用</th><th>状态</th><th>操作</th></tr>';
        foreach ($rows as $r) {
            $expired = $r['expires_at'] && $r['expires_at'] < date('Y-m-d H:i:s');
            echo '<tr><td><strong>' . e($r['name']) . '</strong></td><td>' . e($r['app_name'] ?? '-') . '</td><td>' . e($r['scopes']) . '</td>'
                . '<td class="muted">' . adm_dt($r['expires_at']) . '</td><td class="muted">' . adm_dt($r['last_used_at']) . '</td>'
                . '<td>' . ($r['revoked'] ? adm_badge('已吊销', 'st-cancelled') : ($expired ? adm_badge('已过期') : adm_badge('有效', 'st-paid'))) . '</td>'
                . '<td class="row-actions">' . (!$r['revoked'] ? '<form method="post" onsubmit="return confirm(\'吊销该令牌？\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button class="danger" name="action" value="revoke">吊销</button></form>' : '') . '</td></tr>';
        }
        if (!$rows) echo '<tr><td colspan="7" class="muted">暂无令牌</td></tr>';
        echo '</table></section><section class="adm-box"><h2>生成令牌</h2>';
        if (!$apps) echo '<p class="muted">先在「开发者」卡创建 API 应用，再生成令牌。</p>';
        else {
            echo '<div class="grid2"><label>令牌名称<input name="name" required placeholder="如 ERP 只读"></label>'
                . '<label>所属应用<select name="app_id">';
            foreach ($apps as $a) echo '<option value="' . $a['id'] . '">' . e($a['name']) . '（' . e($a['scopes']) . '）</option>';
            echo '</select></label></div><label>有效期（天，0=不过期）<input type="number" name="days" value="90"></label>'
                . '<p class="muted">权限范围继承所属应用；令牌明文只显示一次，库中只存哈希。</p>';
        }
        echo '</section>';
    }
    echo '<p><button class="btn primary" type="submit">保存</button></p></form>';
    adm_footer();
}
function adm_system_card_post($card) {
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    if ($card === 'basic') {
        adm_system_save_settings(['store_name', 'logo_text', 'boss_title', 'currency', 'store_language', 'store_timezone',
            'contact_email', 'contact_phone', 'store_address', 'announcement'],
            ['store_open', 'store_password_enabled']);
        if (!empty($_POST['store_password_clear'])) save_setting('store_password', '');
        elseif (!empty($_POST['store_password'])) save_setting('store_password', trim($_POST['store_password']));
        flash('基础配置已保存');
    } elseif ($card === 'pixel') {
        adm_system_save_settings(['pixel_meta', 'pixel_google_ads', 'pixel_tiktok', 'pixel_ga4', 'pixel_gtm',
            'pixel_snapchat', 'pixel_pinterest', 'pixel_twitter', 'pixel_bing']);
        flash('广告像素已保存');
    } elseif ($card === 'habits') {
        adm_system_save_settings(['habit_address_format', 'habit_abandoned_email_hours', 'habit_cart_drawer'],
            ['habit_guest_checkout', 'habit_phone_required', 'habit_order_note', 'habit_tip', 'habit_agree_terms']);
        flash('购物习惯已保存');
    } elseif ($card === 'attribution') {
        save_setting('attribution_model', in_array($_POST['attribution_model'] ?? '', ['first', 'last'], true) ? $_POST['attribution_model'] : 'last');
        save_setting('attribution_window_days', (string)max(1, min(365, (int)($_POST['attribution_window_days'] ?? 30))));
        flash('归因设置已保存');
    } elseif ($card === 'email') {
        adm_system_save_settings(['smtp_host', 'smtp_port', 'smtp_from', 'smtp_user',
            'email_order_subject', 'email_ship_subject', 'email_order_body', 'email_ship_body'],
            ['email_order_enabled', 'email_ship_enabled']);
        if (!empty($_POST['smtp_pass'])) save_setting('smtp_pass', $_POST['smtp_pass']);
        flash('邮件设置已保存' . (setting('smtp_host') ? '' : '（SMTP 未配置，不会实际发信）'));
    } elseif ($card === 'currency') {
        $rows = [];
        foreach (($_POST['cur'] ?? []) as $r) {
            $code = strtoupper(trim($r['code'] ?? ''));
            if (!preg_match('/^[A-Z]{3}$/', $code)) continue;
            $rate = (float)($r['rate'] ?? 1);
            if ($rate <= 0) continue;
            if ($code === setting('currency', 'USD')) $rate = 1;
            $rows[] = ['code' => $code, 'rate' => $rate, 'enabled' => $code === setting('currency', 'USD') ? true : !empty($r['enabled'])];
        }
        save_setting('currencies_json', json_encode($rows, JSON_UNESCAPED_UNICODE));
        adm_system_save_settings(['currency_markup_pct', 'currency_rounding', 'currency_switcher_style']);
        flash('货币管理已保存');
    } elseif ($card === 'phrases') {
        if ($action === 'delete') { db_exec("DELETE FROM phrases WHERE id = ?", [$id]); flash('话术已删除'); }
        else {
            db_exec("INSERT INTO phrases (group_name, title, content, sort) VALUES (?, ?, ?, ?)",
                [trim($_POST['group_name'] ?? '通用'), trim($_POST['title'] ?? ''), trim($_POST['content'] ?? ''), (int)($_POST['sort'] ?? 0)]);
            flash('话术已添加');
        }
    } elseif ($card === 'scripts') {
        if ($action === 'delete') { db_exec("DELETE FROM custom_scripts WHERE id = ?", [$id]); flash('脚本已删除'); }
        elseif ($action === 'toggle') {
            $r = db_one("SELECT active FROM custom_scripts WHERE id = ?", [$id]);
            if ($r) db_exec("UPDATE custom_scripts SET active = ? WHERE id = ?", [$r['active'] ? 0 : 1, $id]);
            flash('脚本状态已更新');
        } else {
            $position = in_array($_POST['position'] ?? '', ['head', 'body', 'checkout', 'order_success'], true) ? $_POST['position'] : 'body';
            db_exec("INSERT INTO custom_scripts (name, position, pages, code, active) VALUES (?, ?, ?, ?, 1)",
                [trim($_POST['name'] ?? ''), $position, trim($_POST['pages'] ?? 'all') ?: 'all', $_POST['code'] ?? '']);
            flash('脚本已添加并启用');
        }
    } elseif ($card === 'metafields') {
        if ($action === 'delete') { db_exec("DELETE FROM metafield_defs WHERE id = ?", [$id]); flash('元字段已删除'); }
        else {
            $key = preg_replace('/[^a-z0-9_]/', '_', strtolower(trim($_POST['field_key'] ?? '')));
            $ownerType = in_array($_POST['owner_type'] ?? '', ['product','collection','order','customer','blog','page'], true) ? $_POST['owner_type'] : 'product';
            $fieldType = in_array($_POST['field_type'] ?? '', ['text','number','date','boolean','url','image'], true) ? $_POST['field_type'] : 'text';
            db_exec("INSERT INTO metafield_defs (owner_type, name, namespace, field_key, field_type, validation, required, front_visible)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                [$ownerType, trim($_POST['name'] ?? ''), trim($_POST['namespace'] ?? 'custom'),
                 $key, $fieldType, trim($_POST['validation'] ?? ''),
                 isset($_POST['required']) ? 1 : 0, isset($_POST['front_visible']) ? 1 : 0]);
            flash('元字段已创建，在对应对象编辑页填值');
        }
    } elseif ($card === 'webhook') {
        if ($action === 'delete') { db_exec("DELETE FROM webhooks WHERE id = ?", [$id]); flash('Webhook 已删除'); }
        elseif ($action === 'toggle') {
            $r = db_one("SELECT active FROM webhooks WHERE id = ?", [$id]);
            if ($r) db_exec("UPDATE webhooks SET active = ? WHERE id = ?", [$r['active'] ? 0 : 1, $id]);
            flash('Webhook 状态已更新');
        } elseif ($action === 'test') {
            $hook = db_one("SELECT * FROM webhooks WHERE id = ?", [$id]);
            if (!$hook) flash('Webhook 不存在', 'error');
            else {
                list($status, $success) = webhook_send($hook, 'test', ['message' => 'ShopLite webhook test', 'time' => date('c')]);
                flash($success ? '测试请求已发送且对方返回 2xx' : '测试请求发送失败（HTTP ' . $status . '，详见发送日志）', $success ? '' : 'error');
            }
        } elseif ($action === 'retry') {
            $log = db_one("SELECT * FROM webhook_logs WHERE id = ?", [$id]);
            if ($log) {
                $hook = db_one("SELECT * FROM webhooks WHERE id = ?", [$log['webhook_id']]);
                $payload = json_decode($log['payload'], true);
                $data = (is_array($payload) && isset($payload['data'])) ? $payload['data'] : (is_array($payload) ? $payload : []);
                if ($hook) {
                    list($status, $success) = webhook_send($hook, $log['event'], $data);
                    flash($success ? '重试成功' : '重试仍失败（HTTP ' . $status . '）', $success ? '' : 'error');
                } else flash('原 Webhook 已删除，无法重试', 'error');
            }
        } else {
            $urlIn = trim($_POST['url'] ?? '');
            $allowedEvents = ['order_created','order_paid','order_shipped','order_cancelled','product_created','product_updated','product_deleted','customer_registered','test','*'];
            $events = array_values(array_intersect((array)($_POST['events'] ?? []), $allowedEvents));
            if (!preg_match('#^https?://#', $urlIn) || !$events) flash('Webhook URL 需为 http/https 且至少选一个事件', 'error');
            else {
                db_exec("INSERT INTO webhooks (name, url, secret, events, active) VALUES (?, ?, ?, ?, 1)",
                    [trim($_POST['name'] ?? ''), $urlIn, trim($_POST['secret'] ?? ''), implode(',', $events)]);
                flash('Webhook 已创建');
            }
        }
    } elseif ($card === 'developer') {
        if ($action === 'delete') {
            db_exec("DELETE FROM access_tokens WHERE app_id = ?", [$id]);
            db_exec("DELETE FROM api_apps WHERE id = ?", [$id]);
            flash('API 应用已删除');
        } elseif ($action === 'toggle') {
            $r = db_one("SELECT active FROM api_apps WHERE id = ?", [$id]);
            if ($r) db_exec("UPDATE api_apps SET active = ? WHERE id = ?", [$r['active'] ? 0 : 1, $id]);
            flash('应用状态已更新');
        } else {
            $scopes = array_values(array_intersect($_POST['scopes'] ?? [], ['products', 'orders', 'customers']));
            db_exec("INSERT INTO api_apps (name, scopes, active) VALUES (?, ?, 1)",
                [trim($_POST['name'] ?? ''), implode(',', $scopes ?: ['products'])]);
            flash('API 应用已创建，去「访问令牌」生成令牌');
        }
    } elseif ($card === 'custom-files') {
        if ($action === 'delete') { db_exec("DELETE FROM custom_files WHERE id = ?", [$id]); flash('文件已删除'); }
        else {
            $path = trim(trim($_POST['path'] ?? ''), '/');
            $reserved = ['admin','api','checkout','cart','account','login','register','products','product','collections','blog','index.php','install.php','upgrade.php','config.php'];
            $firstSeg = explode('/', $path)[0] ?? '';
            if ($path === '' || strpos($path, '..') !== false || in_array($firstSeg, $reserved, true)
                || !preg_match('/^[A-Za-z0-9._\/-]+$/', $path)) {
                flash('文件路径不合法或与系统路径冲突，已拒绝', 'error');
            } elseif ($id) {
                db_exec("UPDATE custom_files SET filename = ?, path = ?, content = ?, active = ?, updated_at = ? WHERE id = ?",
                    [trim($_POST['filename'] ?? ''), $path, $_POST['content'] ?? '', isset($_POST['active']) ? 1 : 0, date('Y-m-d H:i:s'), $id]);
            } else {
                db_exec("INSERT INTO custom_files (filename, path, content, active, updated_at) VALUES (?, ?, ?, ?, ?)",
                    [trim($_POST['filename'] ?? ''), $path, $_POST['content'] ?? '', isset($_POST['active']) ? 1 : 0, date('Y-m-d H:i:s')]);
            }
            flash('文件已保存，访问 /' . $path . ' 可见');
        }
    } elseif ($card === 'test-mode') {
        save_setting('test_mode', isset($_POST['test_mode']) ? '1' : '0');
        flash(setting('test_mode') === '1' ? '测试模式已开启：新订单标记为测试，报表排除' : '测试模式已关闭');
    } elseif ($card === 'proxy') {
        if ($action === 'delete') { db_exec("DELETE FROM proxy_rules WHERE id = ?", [$id]); flash('代理规则已删除'); }
        elseif ($action === 'toggle') {
            $r = db_one("SELECT active FROM proxy_rules WHERE id = ?", [$id]);
            if ($r) db_exec("UPDATE proxy_rules SET active = ? WHERE id = ?", [$r['active'] ? 0 : 1, $id]);
            flash('代理规则状态已更新');
        } else {
            $target = trim($_POST['target_url'] ?? '');
            $source = trim(trim($_POST['source_path'] ?? ''), '/');
            $reserved = ['admin','api','checkout','cart','account','login','register','products','product','collections','blog','index.php','install.php','upgrade.php','config.php','robots.txt'];
            $firstSeg = explode('/', $source)[0] ?? '';
            if ($source === '' || strpos($source, '..') !== false || in_array($firstSeg, $reserved, true)) {
                flash('源路径不合法或与系统路径冲突，已拒绝', 'error');
            } elseif (!proxy_target_allowed($target)) {
                flash('目标 URL 不合法或指向内网/localhost，已拒绝（防 SSRF）', 'error');
            } else {
                db_exec("INSERT INTO proxy_rules (source_path, target_url, mode, forward_headers, active) VALUES (?, ?, ?, ?, 1)",
                    [$source, $target,
                     ($_POST['mode'] ?? 'redirect') === 'proxy' ? 'proxy' : 'redirect',
                     isset($_POST['forward_headers']) ? 1 : 0]);
                flash('代理规则已添加并生效');
            }
        }
    } elseif ($card === 'terms') {
        adm_system_save_settings(['terms_text', 'terms_checkbox_text']);
        flash('交易条款已保存');
    } elseif ($card === 'tokens') {
        if ($action === 'revoke') { db_exec("UPDATE access_tokens SET revoked = 1 WHERE id = ?", [$id]); flash('令牌已吊销'); }
        else {
            $appId = (int)($_POST['app_id'] ?? 0);
            $app = db_one("SELECT * FROM api_apps WHERE id = ? AND active = 1", [$appId]);
            if (!$app) flash('请先创建并启用 API 应用', 'error');
            else {
                $plain = 'sl_' . bin2hex(random_bytes(24));
                $days = (int)($_POST['days'] ?? 90);
                db_exec("INSERT INTO access_tokens (app_id, name, token_hash, scopes, expires_at) VALUES (?, ?, ?, ?, ?)",
                    [$appId, trim($_POST['name'] ?? '令牌'), hash('sha256', $plain), $app['scopes'],
                     $days > 0 ? date('Y-m-d H:i:s', time() + $days * 86400) : null]);
                $_SESSION['new_token'] = $plain;
                flash('令牌已生成，只显示一次');
            }
        }
    }
    adm_log('系统设置', '更新配置卡：' . $card);
}
function proxy_target_allowed($url) {
    $parts = parse_url($url);
    if (!$parts || !in_array($parts['scheme'] ?? '', ['http', 'https'], true) || empty($parts['host'])) return false;
    $host = strtolower($parts['host']);
    if ($host === 'localhost' || substr($host, -6) === '.local') return false;
    $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
    if (filter_var($ip, FILTER_VALIDATE_IP)) {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }
    return true;
}
