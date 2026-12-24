<?php
// ShopLite 独立站 - 后台（中文）v1.1 功能版

function adm_require_login() {
    if (empty($_SESSION['admin_id'])) redirect('admin/login');
}

// ---------- v1.2 共用助手（旧页面改造） ----------
// 细粒度权限：plain key 或 key:edit/key:delete（adm_can_action 在 v12.php）
function adm_guard_action($key, $action, $redirect) {
    if (function_exists('adm_can_action') && !adm_can_action($key, $action)) {
        flash('你的账号没有该操作的权限（需要 ' . $key . ':' . $action . '），请联系超级管理员。', 'error');
        redirect($redirect);
    }
}
function adm_mask_email($email) { return function_exists('mask_email') ? mask_email($email) : $email; }
function adm_mask_phone($phone) { return function_exists('mask_phone') ? mask_phone($phone) : $phone; }
function adm_masking() { return function_exists('adm_mask_enabled') && adm_mask_enabled(); }
// Webhook 失败绝不阻断主流程
function adm_webhook_safe($event, $payload) {
    if (!function_exists('webhook_fire')) return;
    try { webhook_fire($event, $payload); } catch (Throwable $ex) {}
}
// 元字段填值区（定义在「系统设置 → 元字段」维护）
function adm_metafields_section($ownerType, $ownerId) {
    if (!function_exists('metafields_admin_fields')) return '';
    return '<section class="adm-box"><h2>元字段</h2><div class="adm-form">'
        . metafields_admin_fields($ownerType, (int)$ownerId) . '</div></section>';
}
function adm_metafields_save($ownerType, $ownerId) {
    if (!function_exists('metafield_save') || !isset($_POST['metafield']) || !is_array($_POST['metafield'])) return;
    try { metafield_save($ownerType, (int)$ownerId, $_POST['metafield']); } catch (Throwable $ex) {}
}
function adm_metafields_delete($ownerType, $ownerId) {
    try { db_exec("DELETE FROM metafield_values WHERE owner_type = ? AND owner_id = ?", [$ownerType, (int)$ownerId]); }
    catch (Throwable $ex) {}
}
// 常用话术复制区：变量 {{name}} / {{order_no}} / {{tracking_no}} 自动替换
function adm_phrases_html($vars) {
    try { $rows = db_all("SELECT * FROM phrases ORDER BY group_name ASC, sort ASC, id ASC"); }
    catch (Throwable $ex) { $rows = []; }
    $h = '<section class="adm-box"><h2>常用话术（一键复制）</h2>';
    if (!$rows) {
        return $h . '<p class="muted">暂无话术，可在「系统设置 → 常用话术」添加，支持变量 {{name}}、{{order_no}}、{{tracking_no}}。</p></section>';
    }
    foreach ($rows as $r) {
        $text = (string)$r['content'];
        foreach (['name', 'order_no', 'tracking_no'] as $k) {
            $text = str_replace(['{{' . $k . '}}', '{{ ' . $k . ' }}'], (string)($vars[$k] ?? ''), $text);
        }
        $h .= '<div class="phrase-row"><div class="phrase-meta"><strong>' . e($r['title']) . '</strong>'
            . '<span class="tag">' . e($r['group_name'] ?: '通用') . '</span></div>'
            . '<textarea readonly rows="2" class="phrase-text">' . e($text) . '</textarea>'
            . '<button type="button" class="btn small" onclick="var t=this.parentElement.querySelector(\'.phrase-text\');t.select();'
            . 'if(navigator.clipboard){navigator.clipboard.writeText(t.value);}else{document.execCommand(\'copy\');}this.textContent=\'已复制\';">复制</button></div>';
    }
    return $h . '<p class="muted">变量已按当前顾客/订单替换；话术在「系统设置 → 常用话术」维护。</p></section>';
}
// 分类树：返回带 depth(1起) 的 DFS 顺序列表，孤儿/环安全
function adm_category_tree($cats) {
    $byId = []; $children = [];
    foreach ($cats as $c) $byId[(int)$c['id']] = $c;
    foreach ($cats as $c) {
        $pid = (int)($c['parent_id'] ?? 0);
        if ($pid !== 0 && !isset($byId[$pid])) $pid = 0;
        $children[$pid][] = $c;
    }
    $out = []; $visited = [];
    $walk = function ($pid, $depth) use (&$walk, &$out, &$visited, $children) {
        foreach (($children[$pid] ?? []) as $c) {
            $id = (int)$c['id'];
            if (isset($visited[$id])) continue;
            $visited[$id] = true;
            $c['depth'] = $depth;
            $out[] = $c;
            $walk($id, $depth + 1);
        }
    };
    $walk(0, 1);
    foreach ($cats as $c) { // 环上残留节点兜底展示
        if (!isset($visited[(int)$c['id']])) { $c['depth'] = 1; $out[] = $c; }
    }
    return $out;
}
function adm_category_depth($id, $byId) {
    $depth = 0; $cur = (int)$id; $guard = 0;
    while ($cur !== 0 && isset($byId[$cur]) && $guard++ < 50) {
        $depth++;
        $cur = (int)($byId[$cur]['parent_id'] ?? 0);
    }
    return $depth;
}
function adm_category_descendants($id, $cats) {
    $children = [];
    foreach ($cats as $c) $children[(int)($c['parent_id'] ?? 0)][] = (int)$c['id'];
    $out = []; $stack = $children[(int)$id] ?? [];
    while ($stack) {
        $cur = array_pop($stack);
        if (in_array($cur, $out, true)) continue;
        $out[] = $cur;
        foreach (($children[$cur] ?? []) as $ch) $stack[] = $ch;
    }
    return $out;
}
function adm_category_subtree_height($id, $cats) {
    $children = [];
    foreach ($cats as $c) $children[(int)($c['parent_id'] ?? 0)][] = (int)$c['id'];
    $height = function ($cur, $seen) use (&$height, $children) {
        if (isset($seen[$cur])) return 0;
        $seen[$cur] = true;
        $max = 0;
        foreach (($children[$cur] ?? []) as $ch) $max = max($max, $height($ch, $seen));
        return $max + 1;
    };
    return $height((int)$id, []);
}
// 上级分类下拉：只列 depth<=3 的（保证子级不超 4 级），排除自身与后代防环
function adm_category_parent_options($cats, $selected = 0, $excludeId = 0) {
    $exclude = $excludeId ? array_merge([(int)$excludeId], adm_category_descendants($excludeId, $cats)) : [];
    $h = '<option value="0"' . ((int)$selected === 0 ? ' selected' : '') . '>顶级分类（1级）</option>';
    foreach (adm_category_tree($cats) as $c) {
        if ((int)$c['depth'] > 3 || in_array((int)$c['id'], $exclude, true)) continue;
        $indent = str_repeat('　', (int)$c['depth'] - 1);
        $h .= '<option value="' . $c['id'] . '"' . ((int)$selected === (int)$c['id'] ? ' selected' : '') . '>'
            . $indent . '↳ ' . e($c['name']) . '（' . (int)$c['depth'] . '级）的子分类</option>';
    }
    return $h;
}
// 商品编辑分类下拉：4 级树缩进
function adm_category_select_options($cats, $selected = 0) {
    $h = '<option value="">未分类</option>';
    foreach (adm_category_tree($cats) as $c) {
        $indent = str_repeat('　', max(0, (int)$c['depth'] - 1));
        $h .= '<option value="' . $c['id'] . '"' . ((int)$selected === (int)$c['id'] ? ' selected' : '') . '>'
            . $indent . ((int)$c['depth'] > 1 ? '↳ ' : '') . e($c['name']) . '（' . (int)$c['depth'] . '级）</option>';
    }
    return $h;
}
function adm_valid_color($color, $default = '#7A5AF8') {
    $color = trim((string)$color);
    return preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? strtolower($color) : $default;
}
function adm_tag_chip($name, $color, $extraClass = '') {
    $color = adm_valid_color($color ?? '');
    // 按亮度选字色
    $r = hexdec(substr($color, 1, 2)); $g = hexdec(substr($color, 3, 2)); $b = hexdec(substr($color, 5, 2));
    $fg = (0.299 * $r + 0.587 * $g + 0.114 * $b) > 160 ? '#303133' : '#ffffff';
    return '<span class="tag tag-chip' . ($extraClass !== '' ? ' ' . e($extraClass) : '')
        . '" style="background:' . $color . ';border-color:' . $color . ';color:' . $fg . '">' . e($name) . '</span>';
}

// 菜单树：[分组名, 图标, 路由或null, [[子菜单名, 路由, 菜单key], ...], 菜单key]
function adm_menu() {
    return [
        ['概览', '▦', 'admin', [], 'dashboard'],
        ['订单', '▤', null, [
            ['待处理订单', 'admin/orders?tab=to_ship', 'orders'],
            ['弃单', 'admin/abandoned', 'abandoned'],
        ], 'orders-g'],
        ['商品', '▧', null, [
            ['商品管理', 'admin/products', 'products'],
            ['Shopify 导入', 'admin/shopify-import', 'shopify-import'],
            ['商品专辑', 'admin/collections', 'collections'],
            ['商品评论', 'admin/reviews', 'reviews'],
            ['商品收藏', 'admin/favorites', 'favorites'],
            ['商品标签', 'admin/tags', 'tags'],
            ['商品分类', 'admin/categories', 'categories'],
        ], 'products-g'],
        ['顾客', '◉', null, [
            ['顾客列表', 'admin/customers', 'customers'],
            ['积分明细', 'admin/points', 'points'],
        ], 'customers-g'],
        ['营销活动', '%', null, [
            ['满减活动', 'admin/full-reduction', 'full-reduction'],
            ['优惠码', 'admin/coupons', 'coupons'],
            ['运费折扣', 'admin/shipping-discount', 'shipping-discount'],
        ], 'marketing-g'],
        ['数据', '▥', null, [
            ['实时数据', 'admin/data-realtime', 'data-realtime'],
            ['运营数据', 'admin/data-ops', 'data-ops'],
            ['商品详情数据', 'admin/data-product-detail', 'data-product-detail'],
            ['页面访问统计', 'admin/data-page-views', 'data-page-views'],
            ['页面商品转化', 'admin/data-page-product', 'data-page-product'],
            ['应用统计', 'admin/data-apps', 'data-apps'],
            ['落地页转化', 'admin/data-landing', 'data-landing'],
            ['转化率详情', 'admin/data-conversion', 'data-conversion'],
            ['邮件详情数据', 'admin/data-email', 'data-email'],
            ['A/B测试分析', 'admin/data-ab', 'data-ab'],
        ], 'data-g'],
        ['博客', '▨', null, [
            ['博客管理', 'admin/blog', 'blog'],
            ['博客专辑', 'admin/blog-collections', 'blog-collections'],
        ], 'blog-g'],
        ['店铺装修', '◐', null, [
            ['主题装修', 'admin/themes', 'themes'],
            ['菜单导航', 'admin/menus', 'menus'],
            ['自定义页面', 'admin/pages', 'pages'],
            ['首页SEO', 'admin/home-seo', 'home-seo'],
            ['域名管理', 'admin/domains', 'domains'],
            ['活动专题页', 'admin/topics', 'topics'],
            ['落地页A/B', 'admin/ab-test', 'ab-test'],
        ], 'decorate-g'],
        ['店铺设置', '⚙', null, [
            ['物流设置', 'admin/shipping', 'set-shipping'],
            ['税费设置', 'admin/tax', 'tax'],
            ['支付设置', 'admin/payment', 'set-payment'],
            ['系统设置', 'admin/settings?section=system', 'set-system'],
            ['员工管理', 'admin/staff', 'staff'],
        ], 'settings-g'],
        ['后台设置', '▭', null, [
            ['素材管理', 'admin/materials', 'materials'],
            ['任务列表', 'admin/tasks', 'tasks'],
            ['导入导出', 'admin/import-export', 'import-export'],
            ['操作记录', 'admin/logs', 'logs'],
        ], 'backend-g'],
        ['应用中心', '✦', 'admin/apps', [], 'apps'],
    ];
}

function adm_current_key() {
    $route = trim($_GET['r'] ?? '', '/');
    if ($route === '' && isset($_SERVER['REQUEST_URI'])) {
        $path = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
        $base = trim(base_path(), '/');
        if ($base !== '' && strpos($path, $base) === 0) $path = trim(substr($path, strlen($base)), '/');
        $route = $path;
    }
    if ($route === 'admin' || $route === '') return 'dashboard';
    if ($route === 'admin/module') return preg_replace('/[^a-z0-9\-]/', '', $_GET['m'] ?? '');
    if (strpos($route, 'admin/system') === 0) return 'set-system';
    if ($route === 'admin/settings') {
        $s = $_GET['section'] ?? 'system';
        return in_array($s, ['shipping', 'payment'], true) ? 'set-' . $s : 'set-system';
    }
    $map = [
        'admin/orders' => 'orders', 'admin/order' => 'orders', 'admin/order-create' => 'orders',
        'admin/abandoned' => 'abandoned',
        'admin/products' => 'products', 'admin/product-edit' => 'products',
        'admin/collections' => 'collections', 'admin/reviews' => 'reviews',
        'admin/favorites' => 'favorites', 'admin/tags' => 'tags',
        'admin/categories' => 'categories', 'admin/customers' => 'customers',
        'admin/customer' => 'customers', 'admin/points' => 'points',
        'admin/full-reduction' => 'full-reduction', 'admin/coupons' => 'coupons',
        'admin/shipping-discount' => 'shipping-discount',
        'admin/blog' => 'blog', 'admin/blog-collections' => 'blog-collections',
        'admin/themes' => 'themes', 'admin/menus' => 'menus',
        'admin/pages' => 'pages', 'admin/page-edit' => 'pages',
        'admin/home-seo' => 'home-seo', 'admin/domains' => 'domains',
        'admin/topics' => 'topics', 'admin/ab-test' => 'ab-test',
        'admin/shipping' => 'set-shipping', 'admin/tax' => 'tax',
        'admin/payment' => 'set-payment', 'admin/staff' => 'staff',
        'admin/materials' => 'materials',
        'admin/tasks' => 'tasks', 'admin/import-export' => 'import-export',
        'admin/export' => 'data-ops', 'admin/logs' => 'logs', 'admin/apps' => 'apps',
        'admin/search' => '',
        // v1.2 新路由高亮
        'admin/guide' => 'dashboard', 'admin/notices' => 'set-system',
        'admin/bulk-edit' => 'products', 'admin/product-tools' => 'products', 'admin/shopify-import' => 'shopify-import',
        'admin/quick-checkout' => 'products',
        'admin/review-settings' => 'reviews', 'admin/points-settings' => 'points',
        'admin/theme-editor' => 'themes', 'admin/global-config' => 'themes',
        'admin/abandoned-detail' => 'abandoned',
    ];
    if (strpos($route, 'admin/data-') === 0) return substr($route, 6);
    return $map[$route] ?? '';
}

// 侧栏计数徽章口径：待处理=已付款未发货(paid)；弃单=未下单弃单(open)+未付款订单(pending)；评论=待审核
function adm_sidebar_counts() {
    $counts = ['orders' => 0, 'abandoned' => 0, 'reviews' => 0];
    try { $counts['orders'] = (int)db_one("SELECT COUNT(*) c FROM orders WHERE status = 'paid'")['c']; } catch (Throwable $ex) {}
    try {
        $open = (int)db_one("SELECT COUNT(*) c FROM abandoned_checkouts WHERE status = 'open'")['c'];
        $unpaid = (int)db_one("SELECT COUNT(*) c FROM orders WHERE status = 'pending'")['c'];
        $counts['abandoned'] = $open + $unpaid;
    } catch (Throwable $ex) {}
    try { $counts['reviews'] = (int)db_one("SELECT COUNT(*) c FROM reviews WHERE status = 'pending'")['c']; } catch (Throwable $ex) {}
    return $counts;
}
function adm_nav_badge($counts, $key) {
    $n = (int)($counts[$key] ?? 0);
    if ($n <= 0) return '';
    return '<span class="adm-nav-badge" title="待处理 ' . $n . '">' . ($n > 99 ? '99+' : $n) . '</span>';
}
function adm_header($title, $actionHtml = '', $titleActions = '') {
    $storeName = setting('store_name', 'ShopLite');
    $store = e($storeName);
    $initial = e(mb_strtoupper(mb_substr($storeName, 0, 1, 'UTF-8'), 'UTF-8'));
    $current = adm_current_key();
    $navCounts = adm_sidebar_counts();
    $adminName = e(adm_greeting_name());
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>' . e($title) . ' · ' . $store . ' 后台</title>'
       . '<link rel="stylesheet" href="' . url('assets/admin.css') . '?v=' . (defined('SL_VERSION') ? SL_VERSION . '-' : '') . @filemtime(SL_ROOT . '/assets/admin.css') . '">'
       . '</head><body><div class="adm">';
    // 侧栏
    echo '<aside class="adm-side" id="admSide"><div class="adm-brand">'
       . '<div class="adm-avatar">' . $initial . '</div><div style="min-width:0">'
       . '<div class="adm-brand-name">' . $store . '</div><div class="adm-brand-sub">ShopLite 独立站</div></div></div>'
       . '<nav class="adm-nav">';
    foreach (adm_menu() as $item) {
        list($label, $icon, $route, $children, $key) = $item;
        if ($children) {
            $children = array_values(array_filter($children, function ($c) { return adm_can($c[2]); }));
            if (!$children) continue;
        } elseif (!adm_can($key)) continue;
        if (!$children) {
            echo '<a href="' . url($route) . '"' . ($current === $key ? ' class="on"' : '') . '>'
               . '<span class="ico">' . $icon . '</span><span class="adm-nav-label">' . $label . '</span>' . adm_nav_badge($navCounts, $key) . '</a>';
        } else {
            $open = false;
            foreach ($children as $c) if ($c[2] === $current) $open = true;
            echo '<div class="adm-group' . ($open ? ' open' : '') . '">'
               . '<button type="button" class="adm-group-head"><span class="ico">' . $icon . '</span>' . $label
               . '<span class="chev"></span></button><div class="adm-children">';
            foreach ($children as $c) {
                echo '<a href="' . url($c[1]) . '"' . ($current === $c[2] ? ' class="on"' : '') . '><span class="adm-nav-label">' . $c[0] . '</span>' . adm_nav_badge($navCounts, $c[2]) . '</a>';
            }
            echo '</div></div>';
        }
    }
    echo '</nav><div class="adm-side-foot"><span class="adm-ver">专业版</span><span>v' . SL_VERSION . '</span></div></aside>';
    // 主区 + 顶栏
    echo '<div class="adm-main"><header class="adm-topbar">'
       . '<button class="adm-collapse" id="admCollapse" title="折叠菜单"><span class="adm-burger"></span></button>'
       . '<form class="adm-search" method="get" action="' . url('admin/search') . '"><span class="adm-search-ico"></span>'
       . '<input name="q" placeholder="搜索商品 / 订单 / 顾客" value="' . e($_GET['q'] ?? '') . '"></form>'
       . '<div class="adm-top-right">'
       . '<a class="adm-top-ico" href="' . url('admin/guide') . '" title="开店向导">开店向导</a>'
       . (function_exists('adm_notices_html') ? adm_notices_html() : '')
       . '<span class="adm-violation" title="未收到违规警告">正常</span>'
       . '<a href="' . url('') . '" target="_blank" class="adm-top-ico" title="店铺首页">店铺首页</a>'
       . '<a href="javascript:location.reload()" title="刷新" class="adm-top-ico">刷新</a>'
       . '<details class="adm-account"><summary><span class="adm-avatar">' . e(mb_strtoupper(mb_substr(adm_greeting_name(), 0, 1, 'UTF-8'), 'UTF-8')) . '</span>'
       . $adminName . ' <span style="color:#c0c4cc;font-size:10px">▼</span></summary>'
       . '<div class="adm-account-menu"><a href="' . url('admin/settings?section=system') . '">系统设置</a>'
       . '<a href="' . url('admin/logout') . '">退出登录</a></div></details>'
       . '</div></header><main class="adm-content">'
       . '<div class="adm-title-row"><div class="title-left"><h1>' . e($title) . '</h1>'
       . ($titleActions !== '' ? '<span class="adm-title-actions">' . $titleActions . '</span>' : '')
       . '</div><div class="title-right">' . $actionHtml . '</div></div>';
    $f = flash();
    if ($f) echo '<div class="adm-flash ' . e($f['type']) . '">' . e($f['msg']) . '</div>';
}
// 后台大列表分页：默认每页 10，可选 10/20/30/50（上限 50），选择记 cookie。
// 返回 [本页行, 分页器HTML, 总数]；须在 adm_header 输出前调用（要写 cookie）。
function adm_list_page($key, $rows) {
    $opts = [10, 20, 30, 50];
    $cookie = 'sl_admin_per_' . $key;
    $per = 10;
    if (isset($_GET['per']) && in_array((int)$_GET['per'], $opts, true)) {
        $per = (int)$_GET['per'];
        if (!headers_sent()) setcookie($cookie, (string)$per, time() + 86400 * 365, '/');
    } elseif (isset($_COOKIE[$cookie]) && in_array((int)$_COOKIE[$cookie], $opts, true)) {
        $per = (int)$_COOKIE[$cookie];
    }
    $total = count($rows);
    $pages = max(1, (int)ceil($total / $per));
    $page = min($pages, max(1, (int)($_GET['page'] ?? 1)));
    $slice = array_slice($rows, ($page - 1) * $per, $per);
    $mk = function ($extra) {
        $q = array_merge($_GET, $extra);
        return '?' . http_build_query($q);
    };
    $h = '<div class="adm-pager" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:12px 4px">'
        . '<span class="muted">共 ' . $total . ' 条 · 第 ' . $page . ' / ' . $pages . ' 页</span><span class="spacer"></span>'
        . '<label class="muted">每页 <select onchange="location.href=this.value">';
    foreach ($opts as $o) {
        $h .= '<option value="' . e($mk(['per' => $o, 'page' => 1])) . '"' . ($o === $per ? ' selected' : '') . '>' . $o . '</option>';
    }
    $h .= '</select> 条</label>';
    if ($page > 1) $h .= '<a class="btn" href="' . e($mk(['page' => $page - 1])) . '">上一页</a>';
    $from = max(1, $page - 2); $to = min($pages, $page + 2);
    if ($from > 1) $h .= '<a class="btn" href="' . e($mk(['page' => 1])) . '">1</a><span class="muted">…</span>';
    for ($i = $from; $i <= $to; $i++) {
        $h .= $i === $page ? '<span class="btn primary" aria-current="page">' . $i . '</span>'
                           : '<a class="btn" href="' . e($mk(['page' => $i])) . '">' . $i . '</a>';
    }
    if ($to < $pages) $h .= '<span class="muted">…</span><a class="btn" href="' . e($mk(['page' => $pages])) . '">' . $pages . '</a>';
    if ($page < $pages) $h .= '<a class="btn" href="' . e($mk(['page' => $page + 1])) . '">下一页</a>';
    $h .= '</div>';
    return [$slice, $h, $total];
}
function adm_footer() {
    echo '</main></div></div><script>window.SL_ADMIN={base:' . json_encode(base_path()) . ',csrf:' . json_encode(csrf_token()) . '};</script><script src="' . url('assets/admin.js') . '?v=' . (defined('SL_VERSION') ? SL_VERSION . '-' : '') . @filemtime(SL_ROOT . '/assets/admin.js') . '"></script><script>'
       . 'document.querySelectorAll(".adm-group-head").forEach(function(h){h.addEventListener("click",function(){h.parentElement.classList.toggle("open");});});'
       . 'document.getElementById("admCollapse").addEventListener("click",function(){'
       . 'if(window.innerWidth<=900){document.body.classList.toggle("side-open");}else{document.body.classList.toggle("side-collapsed");}});'
       . '</script></body></html>';
}

function adm_login() {
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $admin = db_one("SELECT * FROM admins WHERE username = ?", [trim($_POST['username'] ?? '')]);
        if ($admin && (int)($admin['active'] ?? 1) !== 1) {
            $error = '该账号已被禁用，请联系超级管理员';
        } elseif ($admin && password_verify($_POST['password'] ?? '', $admin['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = $admin['id'];
            $_SESSION['admin_name'] = $admin['username'];
            $_SESSION['admin_role'] = $admin['role'] ?? 'super';
            $_SESSION['admin_perms'] = json_decode($admin['permissions'] ?? '[]', true) ?: [];
            $_SESSION['admin_mask'] = !empty($admin['mask_data']) ? 1 : 0;
            db_exec("UPDATE admins SET last_login = CURRENT_TIMESTAMP, last_ip = ?, last_device = ? WHERE id = ?",
                [$_SERVER['REMOTE_ADDR'] ?? '', substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500), $admin['id']]);
            try { db_exec("INSERT INTO admin_login_log (admin_id, admin_name, ip, device) VALUES (?, ?, ?, ?)",
                [$admin['id'], $admin['username'], $_SERVER['REMOTE_ADDR'] ?? '', substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500)]); } catch (Throwable $ex) {}
            adm_log('登录', '管理员登录后台');
            redirect('admin');
        } else {
            $error = '账号或密码不正确';
        }
    }
    $storeName = setting('store_name', 'ShopLite');
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>后台登录 · ' . e($storeName) . '</title>'
       . '<link rel="stylesheet" href="' . url('assets/admin.css') . '?v=' . (defined('SL_VERSION') ? SL_VERSION . '-' : '') . @filemtime(SL_ROOT . '/assets/admin.css') . '"></head><body class="adm-login-body">'
       . '<form class="adm-login" method="post">' . csrf_field()
       . '<div class="adm-login-head"><div class="adm-avatar">' . e(mb_strtoupper(mb_substr($storeName, 0, 1, 'UTF-8'), 'UTF-8')) . '</div>'
       . '<div><h1>' . e($storeName) . '</h1><p>ShopLite 独立站 · 后台登录</p></div></div>'
       . ($error ? '<div class="adm-flash error" style="margin-top:14px">' . e($error) . '</div>' : '')
       . '<label>管理员账号<input name="username" required autocomplete="username" placeholder="请输入账号"></label>'
       . '<label>密码<input type="password" name="password" required autocomplete="current-password" placeholder="请输入密码"></label>'
       . '<button class="btn primary" type="submit">登 录</button>'
       . '<div class="adm-login-foot">ShopLite v1.3</div></form></body></html>';
}

function adm_dashboard() {
    adm_require_login();
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'hero_bg') {
        csrf_check();
        save_setting('dash_hero_image', trim($_POST['dash_hero_image'] ?? ''));
        flash('概览横幅背景已更新');
        redirect('admin');
    }
    $range = $_GET['range'] ?? 'today';
    if (!in_array($range, ['today', 'yesterday', '7', '30'], true)) $range = 'today';
    $labels = ['today' => '今天', 'yesterday' => '昨天', '7' => '过去7天', '30' => '过去30天'];
    if ($range === 'today') { $from = date('Y-m-d'); $to = date('Y-m-d', strtotime('+1 day')); }
    elseif ($range === 'yesterday') { $from = date('Y-m-d', strtotime('-1 day')); $to = date('Y-m-d'); }
    elseif ($range === '7') { $from = date('Y-m-d', strtotime('-6 days')); $to = date('Y-m-d', strtotime('+1 day')); }
    else { $from = date('Y-m-d', strtotime('-29 days')); $to = date('Y-m-d', strtotime('+1 day')); }
    $todayFrom = date('Y-m-d'); $todayTo = date('Y-m-d', strtotime('+1 day'));

    // ---- 今日 KPI（真实数据，零数据显 0）----
    $tOrders = db_one("SELECT COUNT(*) c, COALESCE(SUM(total),0) s FROM orders WHERE created_at >= ? AND created_at < ? AND status != 'cancelled'", [$todayFrom, $todayTo]);
    $tVisitors = db_one("SELECT COUNT(DISTINCT session_id) u FROM events WHERE event = 'pageview' AND created_at >= ? AND created_at < ?", [$todayFrom, $todayTo]);
    $tReg = db_one("SELECT COUNT(*) c FROM customers WHERE created_at >= ? AND created_at < ?", [$todayFrom, $todayTo]);
    $tReturning = db_one("SELECT COUNT(DISTINCT session_id) u FROM events WHERE event = 'pageview' AND created_at >= ? AND created_at < ?
        AND session_id IN (SELECT session_id FROM events WHERE event = 'pageview' AND created_at < ?)", [$todayFrom, $todayTo, $todayFrom]);
    $kpi = [
        ['销售额', money($tOrders['s']), '不含已取消订单'],
        ['访问用户', (int)$tVisitors['u'], '站内埋点独立访客'],
        ['注册用户', (int)$tReg['c'], '今日新注册顾客'],
        ['订单数', (int)$tOrders['c'], '不含已取消订单'],
        ['订单转化率', round(safe_div((int)$tOrders['c'], (int)$tVisitors['u']) * 100, 2) . '%', '订单数 / 访问用户'],
        ['客单价', money(safe_div((float)$tOrders['s'], (int)$tOrders['c'])), '销售额 / 订单数'],
        ['回访用户', (int)$tReturning['u'], '今日来访的老访客'],
    ];

    // ---- 中部卡片 ----
    $toShip = db_one("SELECT COUNT(*) c FROM orders WHERE status = 'paid'");
    $overdue = db_one("SELECT COUNT(*) c FROM orders WHERE status = 'paid' AND created_at < ?", [date('Y-m-d H:i:s', strtotime('-48 hours'))]);
    $abFrom = date('Y-m-d', strtotime('-6 days'));
    $abMail = ['c' => 0];
    try {
        $abMail = db_one("SELECT COUNT(*) c FROM email_log WHERE type LIKE '%abandon%' AND created_at >= ? AND created_at < ?", [$abFrom, $todayTo]);
    } catch (Throwable $ex) {}
    $abAll = db_one("SELECT COUNT(*) c FROM abandoned_checkouts WHERE created_at >= ? AND created_at < ?", [$abFrom, $todayTo]);
    $abRecovered = db_one("SELECT COUNT(*) c, COALESCE(SUM(subtotal),0) s FROM abandoned_checkouts WHERE status = 'recovered' AND created_at >= ? AND created_at < ?", [$abFrom, $todayTo]);
    $abAmount = db_one("SELECT COALESCE(SUM(o.total),0) s FROM abandoned_checkouts a JOIN orders o ON o.id = a.order_id
        WHERE a.status = 'recovered' AND a.created_at >= ? AND a.created_at < ?", [$abFrom, $todayTo]);
    $abRecoveredAmount = (float)$abAmount['s'] > 0 ? (float)$abAmount['s'] : (float)$abRecovered['s'];

    // ---- 流量排名（来源维度：utm_source 优先，其次 referer 域名）----
    $trMetric = in_array($_GET['tr_metric'] ?? '', ['conv', 'visitors'], true) ? $_GET['tr_metric'] : 'conv';
    $trRange = in_array($_GET['tr_range'] ?? '', ['today', '7', '30'], true) ? $_GET['tr_range'] : '7';
    $trFrom = $trRange === 'today' ? $todayFrom : date('Y-m-d', strtotime('-' . ((int)$trRange - 1) . ' days'));
    $traffic = [];
    $srcRows = db_all("SELECT COALESCE(NULLIF(utm_source,''), referer, '') AS src, event, COUNT(DISTINCT session_id) u
        FROM events WHERE event IN ('pageview','purchase') AND created_at >= ? AND created_at < ?
        GROUP BY src, event", [$trFrom, $todayTo]);
    foreach ($srcRows as $r) {
        $src = trim((string)$r['src']);
        if ($src !== '' && preg_match('#^https?://([^/]+)#', $src, $m)) $src = $m[1];
        if ($src === '') $src = '直接访问';
        if (!isset($traffic[$src])) $traffic[$src] = ['src' => $src, 'visitors' => 0, 'buyers' => 0];
        if ($r['event'] === 'pageview') $traffic[$src]['visitors'] += (int)$r['u'];
        else $traffic[$src]['buyers'] += (int)$r['u'];
    }
    $traffic = array_values(array_filter($traffic, function ($t) { return $t['visitors'] > 0; }));
    foreach ($traffic as &$t) $t['conv'] = round(safe_div($t['buyers'], $t['visitors']) * 100, 2);
    unset($t);
    usort($traffic, function ($a, $b) use ($trMetric) {
        return $trMetric === 'conv' ? ($b['conv'] <=> $a['conv'] ?: $b['visitors'] <=> $a['visitors'])
                                    : ($b['visitors'] <=> $a['visitors']);
    });
    $traffic = array_slice($traffic, 0, 5);

    // ---- 商品排名（近7天销量）----
    $rank = db_all("SELECT oi.title AS title, SUM(oi.qty) AS qty, SUM(oi.qty * oi.price) AS revenue
                    FROM order_items oi JOIN orders o ON o.id = oi.order_id
                    WHERE o.created_at >= ? AND o.created_at < ? AND o.status != 'cancelled'
                    GROUP BY oi.title ORDER BY qty DESC, revenue DESC LIMIT 5", [$abFrom, $todayTo]);
    $recent = db_all("SELECT * FROM orders ORDER BY id DESC LIMIT 6");

    // ---- 下部漏斗 + 趋势 ----
    $ftype = ($_GET['ftype'] ?? '') === 'checkout' ? 'checkout' : 'visitor';
    $funnelAll = adm_funnel_data($from, $to);
    $funnel = $ftype === 'checkout' ? array_slice($funnelAll, 3) : $funnelAll;
    $trendMetric = in_array($_GET['trend_metric'] ?? '', ['visitors', 'orders', 'sales'], true) ? $_GET['trend_metric'] : 'visitors';
    $trendLabels = ['visitors' => '访客数', 'orders' => '订单数', 'sales' => '销售额'];
    $trend = [];
    if ($range === 'today' || $range === 'yesterday') {
        for ($h = 0; $h < 24; $h += 2) {
            $hFrom = $from . ' ' . sprintf('%02d:00:00', $h);
            $hTo = $from . ' ' . sprintf('%02d:00:00', $h + 2);
            $trend[] = ['d' => sprintf('%02d时', $h), 'c' => adm_dash_trend_value($trendMetric, $hFrom, $hTo)];
        }
    } else {
        $days = $range === '7' ? 7 : 30;
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-$i days"));
            $trend[] = ['d' => date('m-d', strtotime($d)),
                        'c' => adm_dash_trend_value($trendMetric, $d, date('Y-m-d', strtotime($d . ' +1 day')))];
        }
    }
    $maxTrend = max(1, max(array_column($trend, 'c') ?: [0]));
    $tw = 520; $th = 150; $pad = 26;
    $pts = [];
    $n = max(1, count($trend) - 1);
    foreach ($trend as $i => $t) {
        $x = $pad + $i * (($tw - $pad * 2) / $n);
        $y = ($th - 24) - ($t['c'] / $maxTrend) * ($th - 48);
        $pts[] = round($x, 1) . ',' . round($y, 1);
    }

    // ---- 节日提醒（内置节日表算倒计时）----
    $holidays = adm_dash_holidays();

    // ---- 时区条 ----
    $tzName = setting('store_timezone', 'Asia/Shanghai');
    try { $tz = new DateTimeZone($tzName); } catch (Throwable $ex) { $tzName = date_default_timezone_get(); $tz = new DateTimeZone($tzName); }
    $tzNow = new DateTime('now', $tz);

    $hour = (int)$tzNow->format('H');
    $greet = $hour < 6 ? '夜深了' : ($hour < 12 ? '上午好' : ($hour < 18 ? '下午好' : '晚上好'));
    $heroImg = setting('dash_hero_image', '');
    $qs = function ($extra) use ($range, $ftype, $trendMetric, $trMetric, $trRange) {
        $p = array_merge(['range' => $range, 'ftype' => $ftype, 'trend_metric' => $trendMetric,
                          'tr_metric' => $trMetric, 'tr_range' => $trRange], $extra);
        return url('admin?' . http_build_query($p));
    };

    adm_header('概览');
    echo '<div class="dash2-hero"' . ($heroImg ? ' style="background-image:linear-gradient(100deg,rgba(58,38,120,.88),rgba(122,90,248,.72)),url(' . e(img_src($heroImg)) . ')"' : '') . '>'
       . '<div class="dash2-hero-main"><h2>' . $greet . '，' . e(adm_greeting_name()) . '</h2>'
       . '<p class="dash2-hero-store">' . e(setting('store_name', 'ShopLite')) . ' · 今日数据概览</p>'
       . '<p>今日数据概览：销售额 ' . money($tOrders['s']) . ' · 订单 ' . (int)$tOrders['c'] . ' 单 · 访问用户 ' . (int)$tVisitors['u'] . ' 人'
       . ((int)$toShip['c'] > 0 ? ' · 有 ' . (int)$toShip['c'] . ' 单待发货' : ' · 暂无待发货订单') . '</p></div>'
       . '<details class="dash2-hero-bg"><summary>换背景</summary><form method="post">' . csrf_field()
       . '<input type="hidden" name="action" value="hero_bg">'
       . adm_image_picker('dash_hero_image', $heroImg, '横幅背景图')
       . '<p style="margin:10px 0 0"><button class="btn primary" type="submit">保存背景</button></p></form></details></div>';
    echo '<div class="dash2-tzbar"><span>店铺时区 <strong>' . e($tzName) . '</strong></span>'
       . '<span>当前时间 <strong>' . $tzNow->format('Y-m-d H:i:s') . '</strong>（' . $tzNow->format('P') . '）</span>'
       . '<a href="' . url('admin/system') . '">时区设置</a></div>';

    echo '<div class="kpi-strip dash2-kpi">';
    foreach ($kpi as $k) {
        echo '<div class="adm-card"><span>今日' . $k[0] . '</span><strong>' . $k[1] . '</strong><em>' . $k[2] . '</em></div>';
    }
    echo '</div>';

    echo '<div class="dash2-grid"><div class="dash2-main">';
    // 中部卡片行
    echo '<div class="dash2-mid">'
       . '<section class="adm-box"><div class="box-head"><h2>在线支付订单</h2><a href="' . url('admin/orders?tab=to_ship') . '">去发货 →</a></div>'
       . '<div class="dash2-stats"><a class="dash2-stat" href="' . url('admin/orders?tab=to_ship') . '"><strong>' . (int)$toShip['c'] . '</strong><span>待发货</span></a>'
       . '<a class="dash2-stat warn" href="' . url('admin/orders?tab=to_ship') . '"><strong>' . (int)$overdue['c'] . '</strong><span>超时发货（&gt;48小时）</span></a></div>'
       . '<p class="muted" style="margin:10px 0 0">已支付未发货订单，点击进入订单筛选处理。</p></section>'
       . '<section class="adm-box"><div class="box-head"><h2>弃单激活</h2><a href="' . url('admin/abandoned') . '">弃单列表 →</a></div>'
       . '<div class="dash2-stats dash2-stats4">'
       . '<div class="dash2-stat"><strong>' . (int)$abMail['c'] . '</strong><span>触发邮件</span></div>'
       . '<div class="dash2-stat"><strong>' . (int)$abRecovered['c'] . '</strong><span>成功激活</span></div>'
       . '<div class="dash2-stat"><strong>' . round(safe_div((int)$abRecovered['c'], (int)$abAll['c']) * 100, 1) . '%</strong><span>激活率</span></div>'
       . '<div class="dash2-stat"><strong>' . money($abRecoveredAmount) . '</strong><span>激活订单金额</span></div></div>'
       . '<p class="muted" style="margin:10px 0 0">过去7天真实弃单数据；触发邮件按邮件日志统计，未配置 SMTP 时为 0。</p></section></div>';

    // 下部漏斗 + 趋势
    echo '<section class="adm-box"><div class="box-head"><h2>转化分析</h2><div class="range-tabs">';
    foreach ($labels as $k => $v) {
        echo '<a href="' . $qs(['range' => $k]) . '"' . ($range === $k ? ' class="on"' : '') . '>' . $v . '</a>';
    }
    echo '</div></div><div class="dash2-funnel-row"><div class="dash2-funnel">'
       . '<div class="range-tabs" style="margin-bottom:12px">'
       . '<a href="' . $qs(['ftype' => 'visitor']) . '"' . ($ftype === 'visitor' ? ' class="on"' : '') . '>访客转化</a>'
       . '<a href="' . $qs(['ftype' => 'checkout']) . '"' . ($ftype === 'checkout' ? ' class="on"' : '') . '>结账转化</a></div>'
       . adm_funnel_html($funnel)
       . '<p class="muted" style="margin:10px 0 0">站内埋点独立访客口径，步间转化率 = 本步人数 / 上一步人数。</p></div>'
       . '<div class="dash2-trend"><form method="get" class="dash2-trend-form">'
       . '<input type="hidden" name="r" value="admin"><input type="hidden" name="range" value="' . $range . '">'
       . '<input type="hidden" name="ftype" value="' . $ftype . '">'
       . '<label>趋势指标 <select name="trend_metric" onchange="this.form.submit()">';
    foreach ($trendLabels as $k => $v) echo '<option value="' . $k . '"' . ($trendMetric === $k ? ' selected' : '') . '>' . $v . '</option>';
    echo '</select></label></form>'
       . '<svg viewBox="0 0 ' . $tw . ' ' . $th . '" style="width:100%;height:auto;display:block" role="img" aria-label="' . $trendLabels[$trendMetric] . '趋势">'
       . '<line x1="' . $pad . '" y1="' . ($th - 24) . '" x2="' . ($tw - $pad) . '" y2="' . ($th - 24) . '" stroke="#E4E7ED"/>'
       . '<polyline points="' . implode(' ', $pts) . '" fill="none" stroke="#7A5AF8" stroke-width="2.5" stroke-linejoin="round"/>';
    $labelEvery = count($trend) > 14 ? 5 : 1;
    foreach ($trend as $i => $t) {
        $x = $pad + $i * (($tw - $pad * 2) / $n);
        $y = ($th - 24) - ($t['c'] / $maxTrend) * ($th - 48);
        echo '<circle cx="' . round($x, 1) . '" cy="' . round($y, 1) . '" r="3" fill="#fff" stroke="#7A5AF8" stroke-width="2">'
           . '<title>' . $t['d'] . '：' . ($trendMetric === 'sales' ? money($t['c']) : $t['c']) . '</title></circle>';
        if ($i % $labelEvery === 0 || $i === count($trend) - 1) {
            echo '<text x="' . round($x, 1) . '" y="' . ($th - 6) . '" font-size="10" fill="#909399" text-anchor="middle">' . $t['d'] . '</text>';
        }
    }
    echo '</svg><p class="muted" style="margin:6px 0 0">' . $labels[$range] . $trendLabels[$trendMetric] . '趋势，悬停看数值。</p></div></div>'
       . '<div class="dash2-more"><span>更多店铺数据：</span>'
       . '<a href="' . url('admin/data-realtime') . '">实时数据</a><a href="' . url('admin/data-ops') . '">运营数据</a>'
       . '<a href="' . url('admin/data-conversion') . '">转化率详情</a><a href="' . url('admin/data-product-detail') . '">商品详情数据</a>'
       . '<a href="' . url('admin/data-page-views') . '">页面访问统计</a></div></section>';

    // 最近订单
    echo '<section class="adm-box"><div class="box-head"><h2>最近订单</h2><a href="' . url('admin/orders') . '">全部订单 →</a></div>';
    if (!$recent) echo '<div class="empty-note">暂无订单。把店铺链接分享出去，开始接单吧。</div>';
    else {
        echo '<table class="adm-table"><tr><th>订单号</th><th>顾客</th><th>金额</th><th>状态</th><th>时间</th><th></th></tr>';
        foreach ($recent as $o) {
            echo '<tr><td>' . e($o['order_no']) . '</td><td>' . e($o['name']) . '</td>'
               . '<td>' . money($o['total']) . '</td><td><span class="tag st-' . e($o['status']) . '">' . order_status_label($o['status']) . '</span></td>'
               . '<td class="muted">' . e(substr($o['created_at'], 0, 16)) . '</td>'
               . '<td><a href="' . url('admin/order?id=' . $o['id']) . '">查看</a></td></tr>';
        }
        echo '</table>';
    }
    echo '</section></div>';

    // ---- 右栏 ----
    echo '<aside class="dash2-side">';
    $currencies = function_exists('currencies_list') ? currencies_list() : [['code' => setting('currency', 'USD'), 'rate' => 1, 'enabled' => 1]];
    $extraCur = array_filter($currencies, function ($c) { return ($c['code'] ?? '') !== setting('currency', 'USD') && !empty($c['enabled']); });
    echo '<section class="adm-box"><div class="box-head"><h2>货币</h2><a href="' . url('admin/system') . '">货币设置</a></div>'
       . '<div class="dash2-cur"><span>默认货币</span><strong>' . e(setting('currency', 'USD')) . '</strong></div>';
    if ($extraCur) {
        foreach ($extraCur as $c) {
            echo '<div class="rank-row"><span class="rank-name">1 ' . e(setting('currency', 'USD')) . ' = ' . rtrim(rtrim(number_format((float)$c['rate'], 4), '0'), '.') . ' ' . e($c['code']) . '</span><span class="muted">店铺自设汇率</span></div>';
        }
    } else {
        echo '<p class="muted" style="margin:8px 0 0">未接入实时汇率源，仅显示默认货币，不编造汇率。需要多货币展示时在系统设置里自设汇率。</p>';
    }
    echo '</section>';

    echo '<section class="adm-box" id="dashHoliday"><div class="box-head"><h2>节日提醒</h2>'
       . '<button type="button" class="dash2-close" onclick="localStorage.setItem(\'sl_dash_holiday\',\'0\');document.getElementById(\'dashHoliday\').style.display=\'none\'" aria-label="关闭节日提醒">×</button></div>';
    foreach ($holidays as $h) {
        echo '<div class="rank-row"><span class="rank-name">' . e($h['name']) . ' <span class="muted">' . $h['date'] . '</span></span>'
           . '<strong>' . ($h['days'] === 0 ? '就是今天' : '还有 ' . $h['days'] . ' 天') . '</strong></div>';
    }
    echo '<p class="muted" style="margin:8px 0 0">提前备货与做活动页，别错过旺季节点。</p></section>'
       . '<script>if(localStorage.getItem("sl_dash_holiday")==="0"){var _h=document.getElementById("dashHoliday");if(_h)_h.style.display="none";}</script>';

    echo '<section class="adm-box"><div class="box-head"><h2>实时数据</h2><a href="' . url('admin/data-realtime') . '">查看更多 →</a></div>'
       . '<div class="dash2-stats dash2-stats3">'
       . '<div class="dash2-stat"><strong>' . (int)$tVisitors['u'] . '</strong><span>今日访客</span></div>'
       . '<div class="dash2-stat"><strong>' . (int)$tOrders['c'] . '</strong><span>今日订单</span></div>'
       . '<div class="dash2-stat"><strong>' . money($tOrders['s']) . '</strong><span>今日销售额</span></div></div></section>';

    echo '<section class="adm-box"><div class="box-head"><h2>流量排名</h2></div>'
       . '<form method="get" class="dash2-rank-form"><input type="hidden" name="r" value="admin">'
       . '<input type="hidden" name="range" value="' . $range . '"><input type="hidden" name="ftype" value="' . $ftype . '">'
       . '<input type="hidden" name="trend_metric" value="' . $trendMetric . '">'
       . '<select name="tr_metric" onchange="this.form.submit()" aria-label="排名指标">'
       . '<option value="conv"' . ($trMetric === 'conv' ? ' selected' : '') . '>按转化率</option>'
       . '<option value="visitors"' . ($trMetric === 'visitors' ? ' selected' : '') . '>按访客数</option></select>'
       . '<select name="tr_range" onchange="this.form.submit()" aria-label="排名日期范围">'
       . '<option value="today"' . ($trRange === 'today' ? ' selected' : '') . '>今天</option>'
       . '<option value="7"' . ($trRange === '7' ? ' selected' : '') . '>过去7天</option>'
       . '<option value="30"' . ($trRange === '30' ? ' selected' : '') . '>过去30天</option></select></form>';
    if (!$traffic) echo '<div class="empty-note">暂无数据</div>';
    else {
        foreach ($traffic as $i => $t) {
            echo '<div class="rank-row"><span class="rank-no">' . ($i + 1) . '</span>'
               . '<span class="rank-name" title="' . e($t['src']) . '">' . e($t['src']) . '</span>'
               . '<span class="muted">访客 ' . $t['visitors'] . '</span><strong>' . $t['conv'] . '%</strong></div>';
        }
    }
    echo '</section>';

    echo '<section class="adm-box"><div class="box-head"><h2>商品排名</h2><span class="muted">近7天销量</span></div>';
    if (!$rank) echo '<div class="empty-note">暂无数据</div>';
    else {
        foreach ($rank as $i => $r) {
            echo '<div class="rank-row"><span class="rank-no">' . ($i + 1) . '</span>'
               . '<span class="rank-name" title="' . e($r['title']) . '">' . e($r['title']) . '</span>'
               . '<span class="muted">销量 ' . (int)$r['qty'] . '</span><strong>' . money($r['revenue']) . '</strong></div>';
        }
    }
    echo '</section></aside></div>';
    adm_footer();
}
function adm_dash_trend_value($metric, $from, $toEx) {
    if ($metric === 'orders') {
        $r = db_one("SELECT COUNT(*) c FROM orders WHERE created_at >= ? AND created_at < ? AND status != 'cancelled'", [$from, $toEx]);
        return (int)$r['c'];
    }
    if ($metric === 'sales') {
        $r = db_one("SELECT COALESCE(SUM(total),0) s FROM orders WHERE created_at >= ? AND created_at < ? AND status != 'cancelled'", [$from, $toEx]);
        return (float)$r['s'];
    }
    $r = db_one("SELECT COUNT(DISTINCT session_id) u FROM events WHERE event = 'pageview' AND created_at >= ? AND created_at < ?", [$from, $toEx]);
    return (int)$r['u'];
}
function adm_dash_holidays() {
    $today = strtotime(date('Y-m-d'));
    $year = (int)date('Y');
    $fixed = [[1, 1, '元旦 New Year'], [2, 14, '情人节 Valentine\'s Day'], [10, 31, '万圣节 Halloween'],
              [12, 24, '平安夜 Christmas Eve'], [12, 25, '圣诞节 Christmas'], [12, 26, '节礼日 Boxing Day']];
    $cny = [2025 => '2025-01-29', 2026 => '2026-02-17', 2027 => '2027-02-06', 2028 => '2028-01-26', 2029 => '2029-02-13', 2030 => '2030-02-03'];
    $list = [];
    for ($y = $year; $y <= $year + 1; $y++) {
        foreach ($fixed as $f) $list[] = ['name' => $f[2], 'ts' => mktime(0, 0, 0, $f[0], $f[1], $y)];
        // 母亲节 5 月第二个周日 / 父亲节 6 月第三个周日 / 黑五感恩节次日 / 网一
        $list[] = ['name' => '母亲节 Mother\'s Day', 'ts' => strtotime('second sunday of may ' . $y)];
        $list[] = ['name' => '父亲节 Father\'s Day', 'ts' => strtotime('third sunday of june ' . $y)];
        $bf = strtotime('fourth thursday of november ' . $y) + 86400;
        $list[] = ['name' => '黑五 Black Friday', 'ts' => $bf];
        $list[] = ['name' => '网一 Cyber Monday', 'ts' => $bf + 3 * 86400];
        if (isset($cny[$y])) $list[] = ['name' => '春节 Chinese New Year', 'ts' => strtotime($cny[$y])];
    }
    $out = [];
    foreach ($list as $h) {
        if ($h['ts'] < $today) continue;
        $out[] = ['name' => $h['name'], 'date' => date('Y-m-d', $h['ts']),
                  'days' => (int)round(($h['ts'] - $today) / 86400)];
    }
    usort($out, function ($a, $b) { return $a['days'] <=> $b['days']; });
    return array_slice($out, 0, 4);
}

function adm_placeholder() {
    adm_require_login();
    $key = preg_replace('/[^a-z0-9\-]/', '', $_GET['m'] ?? '');
    $map = ['abandoned'=>'admin/abandoned','collections'=>'admin/collections','reviews'=>'admin/reviews',
        'favorites'=>'admin/favorites','tags'=>'admin/tags','points'=>'admin/points',
        'full-reduction'=>'admin/full-reduction','shipping-discount'=>'admin/shipping-discount',
        'blog'=>'admin/blog','blog-collections'=>'admin/blog-collections','menus'=>'admin/menus',
        'home-seo'=>'admin/home-seo','domains'=>'admin/domains','topics'=>'admin/topics',
        'ab-test'=>'admin/ab-test','tax'=>'admin/tax','staff'=>'admin/staff',
        'tasks'=>'admin/tasks','import-export'=>'admin/import-export','logs'=>'admin/logs','apps'=>'admin/apps'];
    if (isset($map[$key])) redirect($map[$key]);
    if (strpos($key, 'data-') === 0) redirect('admin/' . $key);
    http_response_code(404);
    adm_header('页面不存在');
    echo '<section class="adm-box"><p>后台页面不存在。</p></section>';
    adm_footer();
}

function adm_search() {
    adm_require_login();
    $q = trim($_GET['q'] ?? '');
    adm_header('搜索结果');
    if ($q === '') { echo '<section class="adm-box"><p class="muted">在顶部搜索框输入关键词，可搜商品标题/SKU、订单号、顾客姓名/邮箱。</p></section>'; adm_footer(); return; }
    $like = '%' . $q . '%';
    $products = db_all("SELECT * FROM products WHERE title LIKE ? OR sku LIKE ? ORDER BY id DESC LIMIT 20", [$like, $like]);
    $orders = db_all("SELECT * FROM orders WHERE order_no LIKE ? OR name LIKE ? OR email LIKE ? ORDER BY id DESC LIMIT 20", [$like, $like, $like]);
    $customers = db_all("SELECT * FROM customers WHERE name LIKE ? OR email LIKE ? ORDER BY id DESC LIMIT 20", [$like, $like]);
    echo '<section class="adm-box"><h2>商品（' . count($products) . '）</h2>';
    if (!$products) echo '<p class="muted">无匹配商品</p>';
    else {
        echo '<table class="adm-table"><tr><th></th><th>商品</th><th>价格</th><th>状态</th><th></th></tr>';
        foreach ($products as $p) {
            echo '<tr><td><img class="thumb" src="' . e(sl_thumb_src(product_image($p))) . '" alt="" loading="lazy" onerror="this.onerror=null;this.src=\'' . e(url('assets/demo/placeholder.svg')) . '\'"></td>'
               . '<td>' . e($p['title']) . '</td><td>' . money($p['price']) . '</td>'
               . '<td>' . ($p['status'] === 'active' ? '<span class="tag st-paid">在售</span>' : '<span class="tag">草稿</span>') . '</td>'
               . '<td><a href="' . url('admin/product-edit?id=' . $p['id']) . '">编辑</a></td></tr>';
        }
        echo '</table>';
    }
    echo '</section><section class="adm-box"><h2>订单（' . count($orders) . '）</h2>';
    if (!$orders) echo '<p class="muted">无匹配订单</p>';
    else {
        echo '<table class="adm-table"><tr><th>订单号</th><th>顾客</th><th>金额</th><th>状态</th><th></th></tr>';
        foreach ($orders as $o) {
            echo '<tr><td>' . e($o['order_no']) . '</td><td>' . e($o['name']) . ' <span class="muted">' . e(adm_mask_email($o['email'])) . '</span></td>'
               . '<td>' . money($o['total']) . '</td><td><span class="tag st-' . e($o['status']) . '">' . order_status_label($o['status']) . '</span></td>'
               . '<td><a href="' . url('admin/order?id=' . $o['id']) . '">详情</a></td></tr>';
        }
        echo '</table>';
    }
    echo '</section><section class="adm-box"><h2>顾客（' . count($customers) . '）</h2>';
    if (!$customers) echo '<p class="muted">无匹配顾客</p>';
    else {
        echo '<table class="adm-table"><tr><th>姓名</th><th>邮箱</th><th>注册时间</th></tr>';
        foreach ($customers as $c) echo '<tr><td>' . e($c['name'] ?: '-') . '</td><td>' . e(adm_mask_email($c['email'])) . '</td><td>' . e($c['created_at']) . '</td></tr>';
        echo '</table>';
    }
    echo '</section>';
    adm_footer();
}

function adm_materials() { adm_materials2(); }

function adm_products() {
    adm_require_perm('products');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        $id = (int)($_POST['id'] ?? 0);
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
        // 细粒度权限：删除需 delete，其余写操作需 edit（导出只读）
        if (!in_array($action, ['bulk_export', 'export_all'], true)) {
            adm_guard_action('products', in_array($action, ['delete', 'bulk_delete'], true) ? 'delete' : 'edit', 'admin/products');
        }
        if ($action === 'delete') {
            db_exec("DELETE FROM variants WHERE product_id = ?", [$id]);
            db_exec("DELETE FROM product_images WHERE product_id = ?", [$id]);
            db_exec("DELETE FROM product_tags WHERE product_id = ?", [$id]);
            db_exec("DELETE FROM collection_products WHERE product_id = ?", [$id]);
            adm_metafields_delete('product', $id);
            db_exec("DELETE FROM products WHERE id = ?", [$id]);
            adm_log('商品管理', '删除商品 #' . $id);
            flash('商品已删除');
        } elseif ($action === 'copy') {
            $src = db_one("SELECT * FROM products WHERE id = ?", [$id]);
            if ($src) {
                $slug = $src['slug'] . '-copy-' . substr(md5(uniqid('', true)), 0, 4);
                db_exec("INSERT INTO products (slug, title, subtitle, description, price, compare_price, cost_price, stock, sku, barcode, weight, status, category_id, featured, option1_name, option2_name, option3_name, option1_display, option2_display, option3_display, seo_title, seo_desc, tags, supplier, product_type, is_virtual, sort_order, image)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'draft', ?, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [$slug, $src['title'] . ' (Copy)', $src['subtitle'] ?? '', $src['description'], $src['price'], $src['compare_price'],
                     $src['cost_price'] ?? 0, $src['stock'], $src['sku'], $src['barcode'] ?? '', $src['weight'] ?? 0,
                     $src['category_id'], $src['option1_name'], $src['option2_name'], $src['option3_name'] ?? null,
                     $src['option1_display'] ?? 'text', $src['option2_display'] ?? 'text', $src['option3_display'] ?? 'text',
                     $src['seo_title'], $src['seo_desc'], $src['tags'] ?? '',
                     $src['supplier'] ?? '', $src['product_type'] ?? '', (int)($src['is_virtual'] ?? 0),
                     (int)($src['sort_order'] ?? 0), $src['image'] ?? '']);
                global $DB;
                $newId = $DB->lastInsertId();
                foreach (db_all("SELECT * FROM product_images WHERE product_id = ? ORDER BY sort, id", [$id]) as $img) {
                    db_exec("INSERT INTO product_images (product_id, path, sort) VALUES (?, ?, ?)", [$newId, $img['path'], $img['sort']]);
                }
                foreach (db_all("SELECT * FROM variants WHERE product_id = ? ORDER BY id", [$id]) as $v) {
                    db_exec("INSERT INTO variants (product_id, option1, option2, option3, price, compare_price, cost_price, stock, sku, barcode, weight, image) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                        [$newId, $v['option1'], $v['option2'], $v['option3'] ?? null, $v['price'], $v['compare_price'] ?? 0, $v['cost_price'] ?? 0,
                         $v['stock'], $v['sku'], $v['barcode'] ?? '', $v['weight'] ?? 0, $v['image'] ?? '']);
                }
                if (!empty($src['tags'])) sync_product_tags($newId, $src['tags']);
                // 元字段一并复制
                try {
                    foreach (db_all("SELECT * FROM metafield_values WHERE owner_type = 'product' AND owner_id = ?", [$id]) as $mv) {
                        db_exec("INSERT INTO metafield_values (def_id, owner_type, owner_id, value) VALUES (?, 'product', ?, ?)",
                            [$mv['def_id'], $newId, $mv['value']]);
                    }
                } catch (Throwable $ex) {}
                adm_log('商品管理', '复制商品 ' . $src['title']);
                flash('商品已复制为草稿（含副标题/供应商/类型/虚拟标记/排序/主图/变体图与划线价/元字段）');
            }
        } elseif (in_array($action, ['bulk_active', 'bulk_draft', 'bulk_delete'], true)) {
            if (!$ids) { flash('请先勾选商品', 'error'); redirect('admin/products'); }
            $n = 0;
            foreach ($ids as $pid) {
                if ($action === 'bulk_delete') {
                    db_exec("DELETE FROM variants WHERE product_id = ?", [$pid]);
                    db_exec("DELETE FROM product_images WHERE product_id = ?", [$pid]);
                    db_exec("DELETE FROM product_tags WHERE product_id = ?", [$pid]);
                    db_exec("DELETE FROM collection_products WHERE product_id = ?", [$pid]);
                    adm_metafields_delete('product', $pid);
                    db_exec("DELETE FROM products WHERE id = ?", [$pid]);
                } else {
                    db_exec("UPDATE products SET status = ? WHERE id = ?", [$action === 'bulk_active' ? 'active' : 'draft', $pid]);
                }
                $n++;
            }
            adm_log('商品管理', '批量操作 ' . $action . ' ' . $n . ' 个商品');
            flash('批量操作完成：' . $n . ' 个商品');
        } elseif ($action === 'bulk_collection') {
            $cid = (int)($_POST['collection_id'] ?? 0);
            $col = $cid ? db_one("SELECT * FROM collections WHERE id = ?", [$cid]) : null;
            if (!$ids) { flash('请先勾选商品', 'error'); redirect('admin/products'); }
            if (!$col) { flash('请选择要加入的专辑', 'error'); redirect('admin/products'); }
            if (($col['mode'] ?? 'manual') === 'auto') {
                flash('「' . $col['title'] . '」是自动规则专辑，成员由规则决定，不能手动加入；请改规则或选手动专辑。', 'error');
                redirect('admin/products');
            }
            $n = 0; $skip = 0;
            $sortRow = db_one("SELECT COALESCE(MAX(sort), -1) + 1 s FROM collection_products WHERE collection_id = ?", [$cid]);
            $sort = (int)$sortRow['s'];
            foreach ($ids as $pid) {
                if (!db_one("SELECT id FROM products WHERE id = ?", [$pid])) { $skip++; continue; }
                if (db_one("SELECT id FROM collection_products WHERE collection_id = ? AND product_id = ?", [$cid, $pid])) { $skip++; continue; }
                db_exec("INSERT INTO collection_products (collection_id, product_id, sort) VALUES (?, ?, ?)", [$cid, $pid, $sort++]);
                $n++;
            }
            adm_log('商品管理', '批量加入专辑「' . $col['title'] . '」' . $n . ' 个商品');
            flash('已加入专辑「' . $col['title'] . '」：' . $n . ' 个' . ($skip ? '（跳过已在专辑/不存在 ' . $skip . ' 个）' : ''));
        } elseif ($action === 'bulk_tags') {
            $add = array_filter(array_map('trim', explode(',', (string)($_POST['bulk_tags'] ?? ''))));
            if (!$ids) { flash('请先勾选商品', 'error'); redirect('admin/products'); }
            if (!$add) { flash('请填写要添加的标签（逗号分隔）', 'error'); redirect('admin/products'); }
            $n = 0;
            foreach ($ids as $pid) {
                $p = db_one("SELECT tags FROM products WHERE id = ?", [$pid]);
                if (!$p) continue;
                $merged = array_filter(array_map('trim', explode(',', (string)($p['tags'] ?? ''))));
                foreach ($add as $t) if (!in_array(slugify($t), $merged, true)) $merged[] = $t;
                sync_product_tags($pid, implode(',', $merged));
                $n++;
            }
            adm_log('商品管理', '批量添加标签「' . implode(',', $add) . '」到 ' . $n . ' 个商品');
            flash('已为 ' . $n . ' 个商品添加标签：' . implode('、', $add));
        } elseif ($action === 'bulk_export') {
            if (!$ids) { flash('请先勾选要导出的商品', 'error'); redirect('admin/products'); }
            $rows = [['ID', '标题', '副标题', 'slug', 'SKU', '条码', '价格', '划线价', '成本价', '库存', '状态', '分类', '标签', '供应商', '类型', '虚拟商品', '排序', '主图', '重量kg']];
            foreach ($ids as $pid) {
                $p = db_one("SELECT p.*, c.name AS cat_name FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE p.id = ?", [$pid]);
                if (!$p) continue;
                $rows[] = [$p['id'], $p['title'], $p['subtitle'] ?? '', $p['slug'], $p['sku'], $p['barcode'] ?? '',
                           $p['price'], $p['compare_price'], $p['cost_price'] ?? 0, $p['stock'], $p['status'],
                           $p['cat_name'] ?? '', $p['tags'] ?? '', $p['supplier'] ?? '', $p['product_type'] ?? '',
                           !empty($p['is_virtual']) ? 1 : 0, (int)($p['sort_order'] ?? 0), $p['image'] ?? '', $p['weight'] ?? 0];
            }
            adm_task('export', '导出所选商品', (count($rows) - 1) . ' 条');
            adm_log('商品管理', '导出所选商品 ' . (count($rows) - 1) . ' 个');
            csv_download('products-selected-' . date('Ymd-His') . '.csv', $rows);
        } elseif ($action === 'toggle_ajax') {
            $p = db_one("SELECT status FROM products WHERE id = ?", [$id]);
            header('Content-Type: application/json; charset=utf-8');
            if (!$p) { echo json_encode(['ok' => false, 'error' => '商品不存在']); exit; }
            $new = isset($_POST['active']) ? ($_POST['active'] === '1' ? 'active' : 'draft')
                   : ($p['status'] === 'active' ? 'draft' : 'active');
            db_exec("UPDATE products SET status = ? WHERE id = ?", [$new, $id]);
            adm_log('商品管理', ($new === 'active' ? '上架' : '下架') . '商品 #' . $id);
            echo json_encode(['ok' => true, 'status' => $new]);
            exit;
        } elseif ($action === 'export_all') {
            $rows = [['ID', '标题', '副标题', 'slug', 'SKU', '条码', '价格', '划线价', '成本价', '库存', '状态', '分类', '标签', '供应商', '类型', '虚拟商品', '排序', '主图', '重量kg']];
            foreach (db_all("SELECT p.*, c.name AS cat_name FROM products p LEFT JOIN categories c ON c.id = p.category_id ORDER BY p.id ASC") as $p) {
                $rows[] = [$p['id'], $p['title'], $p['subtitle'] ?? '', $p['slug'], $p['sku'], $p['barcode'] ?? '',
                           $p['price'], $p['compare_price'], $p['cost_price'] ?? 0, $p['stock'], $p['status'],
                           $p['cat_name'] ?? '', $p['tags'] ?? '', $p['supplier'] ?? '', $p['product_type'] ?? '',
                           !empty($p['is_virtual']) ? 1 : 0, (int)($p['sort_order'] ?? 0), $p['image'] ?? '', $p['weight'] ?? 0];
            }
            adm_task('export', '导出全部商品', (count($rows) - 1) . ' 条');
            csv_download('products-all-' . date('Ymd-His') . '.csv', $rows);
        } elseif ($action === 'toggle') {
            $p = db_one("SELECT status FROM products WHERE id = ?", [$id]);
            if ($p) db_exec("UPDATE products SET status = ? WHERE id = ?", [$p['status'] === 'active' ? 'draft' : 'active', $id]);
            flash('商品状态已更新');
        }
        redirect('admin/products');
    }
    $q = trim($_GET['q'] ?? '');
    $field = in_array($_GET['field'] ?? '', ['title', 'sku', 'slug'], true) ? $_GET['field'] : 'title';
    $st = $_GET['status'] ?? '';
    if (!in_array($st, ['active', 'draft'], true)) $st = '';
    $colId = (int)($_GET['collection_id'] ?? 0);
    $catId = (int)($_GET['category_id'] ?? 0);
    $tagQ = trim($_GET['tag'] ?? '');
    $priceMin = trim($_GET['price_min'] ?? ''); $priceMax = trim($_GET['price_max'] ?? '');
    $stockState = in_array($_GET['stock_state'] ?? '', ['in', 'out'], true) ? $_GET['stock_state'] : '';
    $featuredOnly = ($_GET['featured'] ?? '') === '1';
    $sortKey = in_array($_GET['sort'] ?? '', ['title', 'price', 'compare_price', 'sales', 'virtual_sales', 'views', 'carts', 'favorites', 'created'], true) ? $_GET['sort'] : '';
    $sortDir = ($_GET['dir'] ?? '') === 'asc' ? 'asc' : 'desc';
    $where = []; $args = [];
    if ($q !== '') { $where[] = 'p.' . $field . ' LIKE ?'; $args[] = '%' . $q . '%'; }
    if ($st !== '') { $where[] = 'p.status = ?'; $args[] = $st; }
    if ($catId) { $where[] = 'p.category_id = ?'; $args[] = $catId; }
    if ($tagQ !== '') { $where[] = 'p.tags LIKE ?'; $args[] = '%' . $tagQ . '%'; }
    if ($priceMin !== '' && is_numeric($priceMin)) { $where[] = 'p.price >= ?'; $args[] = (float)$priceMin; }
    if ($priceMax !== '' && is_numeric($priceMax)) { $where[] = 'p.price <= ?'; $args[] = (float)$priceMax; }
    if ($featuredOnly) $where[] = 'p.featured = 1';
    if ($colId) {
        $col = db_one("SELECT * FROM collections WHERE id = ?", [$colId]);
        if ($col) {
            $ids = [];
            foreach (collection_products($col) as $cp) $ids[] = (int)$cp['id'];
            $where[] = $ids ? 'p.id IN (' . implode(',', $ids) . ')' : '1 = 0';
        }
    }
    // 真实统计：销量(order_items 非取消单) / 访问(view_product) / 加购(add_to_cart) / 收藏(favorites)
    $statSql = "(SELECT COALESCE(SUM(oi.qty),0) FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE oi.product_id = p.id AND o.status != 'cancelled') AS stat_sales,"
        . "(SELECT COUNT(*) FROM events ev WHERE ev.product_id = p.id AND ev.event = 'view_product') AS stat_views,"
        . "(SELECT COUNT(*) FROM events ev WHERE ev.product_id = p.id AND ev.event = 'add_to_cart') AS stat_carts,"
        . "(SELECT COUNT(*) FROM favorites fv WHERE fv.product_id = p.id) AS stat_favorites,"
        . "(SELECT COALESCE(SUM(stock),0) FROM variants v WHERE v.product_id = p.id) AS variant_stock,"
        . "(SELECT COUNT(*) FROM variants v WHERE v.product_id = p.id) AS variant_cnt";
    $sortMap = ['title' => 'p.title', 'price' => 'p.price', 'compare_price' => 'p.compare_price',
        'sales' => 'stat_sales', 'virtual_sales' => 'COALESCE(p.virtual_sales,0)', 'views' => 'stat_views',
        'carts' => 'stat_carts', 'favorites' => 'stat_favorites', 'created' => 'p.id'];
    $orderBy = $sortKey !== '' ? $sortMap[$sortKey] . ' ' . strtoupper($sortDir) . ', p.id DESC'
                                : 'p.sort_order ASC, p.id DESC';
    $products = db_all("SELECT p.*, c.name AS cat_name, $statSql FROM products p LEFT JOIN categories c ON c.id = p.category_id"
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . " ORDER BY $orderBy", $args);
    if ($stockState !== '') {
        $products = array_values(array_filter($products, function ($p) use ($stockState) {
            $stock = (int)$p['variant_cnt'] > 0 ? (int)$p['variant_stock'] : (int)$p['stock'];
            return $stockState === 'in' ? $stock > 0 : $stock <= 0;
        }));
    }
    list($products, $prodPager, $prodTotal) = adm_list_page('products', $products);
    $cntAll = (int)db_one("SELECT COUNT(*) c FROM products")['c'];
    $cntActive = (int)db_one("SELECT COUNT(*) c FROM products WHERE status='active'")['c'];
    $collections = db_all("SELECT * FROM collections ORDER BY sort_order ASC, id ASC");
    $allCats = db_all("SELECT * FROM categories ORDER BY sort, id");
    $currency = strtoupper(setting('currency', 'USD'));
    $ico = function ($path) {
        return '<svg viewBox="0 0 24 24" aria-hidden="true">' . $path . '</svg>';
    };
    $titleActions = '<form method="post" style="display:inline">' . csrf_field()
        . '<button type="submit" name="action" value="export_all">' . $ico('<path d="M12 3v12m0 0 4-4m-4 4-4-4"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>') . '导出商品</button></form>'
        . '<a href="' . url('admin/import-export') . '">' . $ico('<path d="M12 15V3m0 0 4 4m-4-4L8 7"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>') . '导入商品</a>'
        . '<a href="' . url('admin/shopify-import') . '">' . $ico('<path d="M6 7h15l-1.5 9h-12z"/><path d="M6 7 5 3H2"/><circle cx="9" cy="20" r="1.6"/><circle cx="17" cy="20" r="1.6"/>') . 'Shopify商品导入</a>'
        . '<span class="adm-dropdown"><button type="button" data-dropdown-btn>' . $ico('<circle cx="12" cy="12" r="9"/><path d="M8 12h.01M12 12h.01M16 12h.01"/>') . '更多操作</button>'
        . '<span class="adm-dropdown-menu">'
        . '<a href="' . url('admin/bulk-edit') . '">批量编辑</a>'
        . '<a href="' . url('admin/product-tools') . '">商品工具</a>'
        . '<a href="' . url('admin/categories') . '">商品分类</a>'
        . '<a href="' . url('admin/collections') . '">商品专辑</a>'
        . '</span></span>';
    adm_header('商品管理', '<a class="btn primary" href="' . url('admin/product-edit') . '">+ 新建商品</a>', $titleActions);
    $keep = function ($extra = []) use ($q, $field, $st, $colId, $catId, $tagQ, $priceMin, $priceMax, $stockState, $featuredOnly, $sortKey, $sortDir) {
        $base = array_filter(['q' => $q, 'field' => $field !== 'title' ? $field : '', 'status' => $st,
            'collection_id' => $colId ?: '', 'category_id' => $catId ?: '', 'tag' => $tagQ,
            'price_min' => $priceMin, 'price_max' => $priceMax, 'stock_state' => $stockState,
            'featured' => $featuredOnly ? '1' : '', 'sort' => $sortKey, 'dir' => $sortKey ? $sortDir : ''],
            function ($v) { return $v !== '' && $v !== null; });
        $merged = array_merge($base, $extra);
        return url('admin/products' . ($merged ? '?' . http_build_query($merged) : ''));
    };
    echo '<div class="filter-tabs adm-tabs">'
        . '<a href="' . $keep(['status' => '']) . '"' . ($st === '' ? ' class="on"' : '') . '>全部 (' . $cntAll . ')</a>'
        . '<a href="' . $keep(['status' => 'active']) . '"' . ($st === 'active' ? ' class="on"' : '') . '>已上架 (' . $cntActive . ')</a>'
        . '<a href="' . $keep(['status' => 'draft']) . '"' . ($st === 'draft' ? ' class="on"' : '') . '>已下架 (' . ($cntAll - $cntActive) . ')</a></div>';
    // 筛选行
    echo '<form class="filter-bar" method="get" action="' . url('admin/products') . '">'
        . '<input type="hidden" name="status" value="' . e($st) . '">'
        . '<select name="collection_id" aria-label="专辑"><option value="">全部专辑</option>';
    foreach ($collections as $col) {
        echo '<option value="' . $col['id'] . '"' . ($colId === (int)$col['id'] ? ' selected' : '') . '>' . e($col['title']) . '</option>';
    }
    echo '</select><span class="search-combo"><select name="field" aria-label="搜索字段">'
        . '<option value="title"' . ($field === 'title' ? ' selected' : '') . '>商品标题</option>'
        . '<option value="sku"' . ($field === 'sku' ? ' selected' : '') . '>SKU</option>'
        . '<option value="slug"' . ($field === 'slug' ? ' selected' : '') . '>链接 slug</option></select>'
        . '<input type="search" name="q" placeholder="请输入" value="' . e($q) . '">'
        . '<button class="btn primary" type="submit">搜索</button></span>'
        . '<button class="btn" type="button" data-drawer="#prodFilterDrawer">更多筛选</button>'
        . '<span class="spacer"></span><span class="muted">共 ' . $prodTotal . ' 个商品</span>'
        . '<span class="col-picker"><button class="btn" type="button" data-dropdown-btn>编辑表头</button>'
        . '<span class="col-picker-panel" data-col-picker="#prodTable">';
    $colDefs = ['ops' => '操作', 'img' => '商品图片', 'title' => '商品标题', 'onsale' => '是否上架',
        'price' => '售价', 'compare' => '原价', 'sales' => '商品销量', 'vsales' => '总虚拟销量',
        'views' => '访问量', 'carts' => '加购数', 'favorites' => '收藏量'];
    foreach ($colDefs as $ck => $cl) {
        echo '<label><input type="checkbox" data-col-toggle="' . $ck . '" checked> ' . $cl . '</label>';
    }
    echo '</span></span></form>';
    // 更多筛选抽屉
    echo '<div class="adm-drawer-mask"></div><aside class="adm-drawer" id="prodFilterDrawer">'
        . '<div class="adm-drawer-head"><span>更多筛选</span><button type="button" class="adm-modal-close" data-drawer-close aria-label="关闭">&times;</button></div>'
        . '<form method="get" action="' . url('admin/products') . '"><div class="adm-drawer-body adm-form">'
        . '<input type="hidden" name="status" value="' . e($st) . '"><input type="hidden" name="q" value="' . e($q) . '">'
        . '<input type="hidden" name="field" value="' . e($field) . '"><input type="hidden" name="collection_id" value="' . $colId . '">'
        . '<label>分类<select name="category_id"><option value="">全部分类</option>';
    foreach ($allCats as $c) {
        echo '<option value="' . $c['id'] . '"' . ($catId === (int)$c['id'] ? ' selected' : '') . '>' . e($c['name']) . '</option>';
    }
    echo '</select></label>'
        . '<label>标签<input name="tag" value="' . e($tagQ) . '" placeholder="如 bestseller"></label>'
        . '<div class="grid2"><label>售价最低<input type="number" step="0.01" name="price_min" value="' . e($priceMin) . '"></label>'
        . '<label>售价最高<input type="number" step="0.01" name="price_max" value="' . e($priceMax) . '"></label></div>'
        . '<label>库存状态<select name="stock_state"><option value="">不限</option>'
        . '<option value="in"' . ($stockState === 'in' ? ' selected' : '') . '>有库存</option>'
        . '<option value="out"' . ($stockState === 'out' ? ' selected' : '') . '>已售罄</option></select></label>'
        . '<label class="check"><input type="checkbox" name="featured" value="1"' . ($featuredOnly ? ' checked' : '') . '> 仅精选商品</label>'
        . '</div><div class="adm-drawer-foot"><button class="btn" type="button" data-drawer-reset>重置</button>'
        . '<a class="btn" href="' . url('admin/products') . '">清除全部</a>'
        . '<button class="btn primary" type="submit">查询</button></div></form></aside>';
    // 批量条（勾选后出现）
    echo '<form method="post" id="bulkForm">' . csrf_field() . '</form>'
       . '<div class="toolbar bulk-bar"><span>已选 <span data-checked-count>0</span> 个</span>'
       . '<button class="btn" form="bulkForm" name="action" value="bulk_active">批量上架</button>'
       . '<button class="btn" form="bulkForm" name="action" value="bulk_draft">批量下架</button>'
       . '<button class="btn" form="bulkForm" name="action" value="bulk_delete" onclick="return confirm(\'确定批量删除所选商品？\')">批量删除</button>'
       . '<button class="btn" type="button" onclick="var ids=[].slice.call(document.querySelectorAll(\'.bulk-id:checked\')).map(function(c){return c.value});'
       . 'if(!ids.length){alert(\'请先勾选要批量编辑的商品\');return;}location.href=\'' . url('admin/bulk-edit') . '?ids=\'+ids.join(\',\');">批量编辑所选</button>'
       . '<select form="bulkForm" name="collection_id"><option value="">选择专辑…</option>';
    foreach ($collections as $col) {
        echo '<option value="' . $col['id'] . '">' . e($col['title']) . (($col['mode'] ?? 'manual') === 'auto' ? '（自动规则）' : '') . '</option>';
    }
    echo '</select><button class="btn" form="bulkForm" name="action" value="bulk_collection">加入专辑</button>'
       . '<input form="bulkForm" name="bulk_tags" placeholder="标签，逗号分隔" style="width:150px">'
       . '<button class="btn" form="bulkForm" name="action" value="bulk_tags">添加标签</button>'
       . '<button class="btn" form="bulkForm" name="action" value="bulk_export">导出所选</button></div>';
    $sortTh = function ($key, $label, $cls = '', $col = '') use ($keep, $sortKey, $sortDir) {
        $on = $sortKey === $key;
        $nextDir = ($on && $sortDir === 'desc') ? 'asc' : 'desc';
        $arr = $on ? ($sortDir === 'desc' ? '▼' : '▲') : '⇅';
        return '<th class="sortable ' . $cls . ($on ? ' on' : '') . '"' . ($col !== '' ? ' data-col="' . $col . '"' : '') . '><a href="' . $keep(['sort' => $key, 'dir' => $nextDir]) . '">'
            . $label . '<span class="arr">' . $arr . '</span></a></th>';
    };
    echo '<section class="adm-box" style="padding:0;overflow:hidden"><div class="table-scroll prod-table-wrap">'
        . '<table class="adm-table prod-table" id="prodTable"><thead><tr>'
        . '<th class="col-check sticky-l sl-check"><input type="checkbox" class="bulk-all" aria-label="全选"></th>'
        . '<th class="col-ops sticky-l sl-ops" data-col="ops">操作</th>'
        . '<th class="col-img sticky-l sl-img" data-col="img">商品图片</th>'
        . '<th class="col-title sticky-l sl-title sortable' . ($sortKey === 'title' ? ' on' : '') . '" data-col="title">'
        . '<a href="' . $keep(['sort' => 'title', 'dir' => ($sortKey === 'title' && $sortDir === 'desc') ? 'asc' : 'desc']) . '">商品标题<span class="arr">'
        . ($sortKey === 'title' ? ($sortDir === 'desc' ? '▼' : '▲') : '⇅') . '</span></a></th>'
        . '<th class="col-switch" data-col="onsale">是否上架</th>'
        . $sortTh('price', '售价(' . $currency . ')', 'col-num', 'price')
        . $sortTh('compare_price', '原价(' . $currency . ')', 'col-num', 'compare')
        . $sortTh('sales', '商品销量', 'col-num', 'sales')
        . $sortTh('virtual_sales', '总虚拟销量', 'col-num', 'vsales')
        . $sortTh('views', '访问量', 'col-num', 'views')
        . $sortTh('carts', '加购数', 'col-num', 'carts')
        . $sortTh('favorites', '收藏量', 'col-num', 'favorites')
        . '</tr></thead><tbody>';
    foreach ($products as $p) {
        $active = $p['status'] === 'active';
        $tagChips = '';
        foreach (product_tags_list($p['id']) as $t) $tagChips .= ' ' . adm_tag_chip($t['name'], $t['color'] ?? '');
        echo '<tr><td class="col-check sticky-l sl-check"><input type="checkbox" class="bulk-id" form="bulkForm" name="ids[]" value="' . $p['id'] . '" aria-label="选择商品"></td>'
           . '<td class="col-ops sticky-l sl-ops" data-col="ops"><span class="prod-ops">'
           . '<a href="' . url('admin/product-edit?id=' . $p['id']) . '" title="编辑">' . $ico('<path d="M17 3a2.8 2.8 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/>') . '</a>'
           . '<form method="post" style="display:inline-flex;margin:0">' . csrf_field() . '<input type="hidden" name="id" value="' . $p['id'] . '">'
           . '<button name="action" value="copy" title="复制">' . $ico('<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>') . '</button></form>'
           . '<a href="' . url('product/' . $p['slug']) . '" target="_blank" title="预览">' . $ico('<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>') . '</a>'
           . '<span class="adm-dropdown"><button type="button" data-dropdown-btn title="更多">' . $ico('<circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/>') . '</button>'
           . '<span class="adm-dropdown-menu">'
           . '<a href="' . url('admin/bulk-edit?ids=' . $p['id']) . '">批量编辑此商品</a>'
           . '<a href="' . url('admin/quick-checkout?slug=' . urlencode($p['slug'])) . '">快速结账链接</a>'
           . '<form method="post" onsubmit="return confirm(\'确定删除该商品？\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $p['id'] . '">'
           . '<button class="danger" name="action" value="delete">删除商品</button></form>'
           . '</span></span></span></td>'
           . '<td class="col-img sticky-l sl-img" data-col="img"><img class="thumb" src="' . e(sl_thumb_src(product_image($p))) . '" alt="" loading="lazy" onerror="this.onerror=null;this.src=\'' . e(url('assets/demo/placeholder.svg')) . '\'"></td>'
           . '<td class="col-title sticky-l sl-title prod-title-cell" data-col="title"><a href="' . url('admin/product-edit?id=' . $p['id']) . '">' . e($p['title']) . '</a>'
           . ($p['featured'] ? ' <span class="tag">精选</span>' : '')
           . (!empty($p['is_virtual']) ? ' <span class="tag st-shipped">虚拟</span>' : '')
           . '<div class="sub">/' . e($p['slug']) . ($p['cat_name'] ? ' · ' . e($p['cat_name']) : '')
           . ((int)$p['variant_cnt'] > 0 ? ' · 库存 ' . (int)$p['variant_stock'] . '（变体）' : ' · 库存 ' . (int)$p['stock'])
           . ($tagChips ? '<br>' . $tagChips : '') . '</div></td>'
           . '<td class="col-switch" data-col="onsale"><label class="adm-switch" title="' . ($active ? '已上架，点击下架' : '已下架，点击上架') . '">'
           . '<input type="checkbox" class="switch prod-toggle" data-id="' . $p['id'] . '"' . ($active ? ' checked' : '') . '></label></td>'
           . '<td class="col-num" data-col="price">' . number_format((float)$p['price'], 2) . '</td>'
           . '<td class="col-num" data-col="compare">' . ((float)$p['compare_price'] > 0 ? number_format((float)$p['compare_price'], 2) : '-') . '</td>'
           . '<td class="col-num" data-col="sales">' . (int)$p['stat_sales'] . '</td>'
           . '<td class="col-num" data-col="vsales">' . (int)($p['virtual_sales'] ?? 0) . '</td>'
           . '<td class="col-num" data-col="views">' . ((int)$p['stat_views'] + (int)($p['virtual_views'] ?? 0)) . '</td>'
           . '<td class="col-num" data-col="carts">' . ((int)$p['stat_carts'] + (int)($p['virtual_carts'] ?? 0)) . '</td>'
           . '<td class="col-num" data-col="favorites">' . ((int)$p['stat_favorites'] + (int)($p['virtual_favorites'] ?? 0)) . '</td>'
           . '</tr>';
    }
    if (!$products) echo '<tr><td colspan="12" class="adm-empty">暂无商品，点右上角「新建商品」添加，或用 Shopify 导入。</td></tr>';
    echo '</tbody></table></div></section>' . $prodPager
        . '<script>(function(){var csrf=' . json_encode(csrf_token()) . ';'
        . 'document.querySelectorAll(".prod-toggle").forEach(function(sw){sw.addEventListener("change",function(){'
        . 'var fd=new FormData();fd.append("action","toggle_ajax");fd.append("id",sw.dataset.id);'
        . 'fd.append("active",sw.checked?"1":"0");fd.append("_csrf",csrf);sw.disabled=true;'
        . 'fetch(' . json_encode(url('admin/products')) . ',{method:"POST",body:fd,credentials:"same-origin"})'
        . '.then(function(r){return r.json();}).then(function(j){sw.disabled=false;'
        . 'if(!j.ok){sw.checked=!sw.checked;alert(j.error||"操作失败");}})'
        . '.catch(function(){sw.disabled=false;sw.checked=!sw.checked;alert("网络错误，状态未更改");});});});})();</script>';
    adm_footer();
}

function adm_product_edit() {
    adm_require_perm('products');
    $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
    $product = $id ? db_one("SELECT * FROM products WHERE id = ?", [$id]) : null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        adm_guard_action('products', 'edit', 'admin/products');
        $isNew = !$id || !$product;
        $title = trim($_POST['title'] ?? '');
        if ($title === '') { flash('商品标题不能为空', 'error'); redirect('admin/product-edit' . ($id ? '?id=' . $id : '')); }
        $slug = slugify(trim($_POST['slug'] ?? '') !== '' ? $_POST['slug'] : $title);
        $exists = db_one("SELECT id FROM products WHERE slug = ? AND id != ?", [$slug, $id]);
        if ($exists) $slug .= '-' . substr(md5(uniqid('', true)), 0, 4);
        $desc = $_POST['description'] ?? ''; if (function_exists('sl_sanitize_html') && preg_match('/<[a-z][^>]*>/i', $desc)) $desc = sl_sanitize_html($desc);
        $data = [$slug, $title, trim($_POST['subtitle'] ?? ''), $desc, (float)($_POST['price'] ?? 0),
                 (float)($_POST['compare_price'] ?? 0), (int)($_POST['stock'] ?? 0),
                 trim($_POST['sku'] ?? ''), $_POST['status'] === 'draft' ? 'draft' : 'active',
                 ($_POST['category_id'] ?? '') !== '' ? (int)$_POST['category_id'] : null,
                 isset($_POST['featured']) ? 1 : 0,
                 trim($_POST['option1_name'] ?? '') ?: null, trim($_POST['option2_name'] ?? '') ?: null,
                 isset($_POST['option3_name']) ? (trim($_POST['option3_name']) ?: null) : ($product['option3_name'] ?? null),
                 trim($_POST['seo_title'] ?? ''), trim($_POST['seo_desc'] ?? ''),
                 (float)($_POST['cost_price'] ?? 0), trim($_POST['barcode'] ?? ''),
                 (float)($_POST['weight'] ?? 0),
                 trim($_POST['supplier'] ?? ''), trim($_POST['product_type'] ?? ''),
                 isset($_POST['is_virtual']) ? 1 : 0, (int)($_POST['sort_order'] ?? 0),
                 trim($_POST['image'] ?? '')];
        if ($id && $product) {
            db_exec("UPDATE products SET slug=?, title=?, subtitle=?, description=?, price=?, compare_price=?, stock=?, sku=?, status=?, category_id=?, featured=?, option1_name=?, option2_name=?, option3_name=?, seo_title=?, seo_desc=?, cost_price=?, barcode=?, weight=?, supplier=?, product_type=?, is_virtual=?, sort_order=?, image=? WHERE id=?",
                array_merge($data, [$id]));
        } else {
            db_exec("INSERT INTO products (slug, title, subtitle, description, price, compare_price, stock, sku, status, category_id, featured, option1_name, option2_name, option3_name, seo_title, seo_desc, cost_price, barcode, weight, supplier, product_type, is_virtual, sort_order, image)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)", $data);
            global $DB;
            $id = $DB->lastInsertId();
        }
        // 图片：URL 列表 + 上传 + 主图（products.image，第一张同步进图集）
        $paths = [];
        foreach (preg_split('/
?
/', trim($_POST['image_urls'] ?? '')) as $line) {
            $line = trim($line);
            if ($line !== '') $paths[] = $line;
        }
        if (!empty($_FILES['images']['name'][0])) {
            foreach ($_FILES['images']['name'] as $i => $name) {
                if (($_FILES['images']['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
                $saved = adm_save_upload($_FILES['images']['tmp_name'][$i], $name, $_FILES['images']['size'][$i]);
                if ($saved) $paths[] = $saved;
            }
        }
        $mainImage = trim($_POST['image'] ?? '');
        if (!empty($_FILES['main_image']['name']) && ($_FILES['main_image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $savedMain = adm_save_upload($_FILES['main_image']['tmp_name'], $_FILES['main_image']['name'], $_FILES['main_image']['size']);
            if ($savedMain) $mainImage = $savedMain;
        }
        if ($mainImage === '' && $paths) $mainImage = $paths[0];
        if ($mainImage !== '' && !in_array($mainImage, $paths, true)) array_unshift($paths, $mainImage);
        db_exec("DELETE FROM product_images WHERE product_id = ?", [$id]);
        foreach ($paths as $sort => $path) {
            db_exec("INSERT INTO product_images (product_id, path, sort) VALUES (?, ?, ?)", [$id, $path, $sort]);
        }
        db_exec("UPDATE products SET image = ? WHERE id = ?", [$mainImage, $id]);
        // 变体：全量重写（含变体图与划线价）；第 3 维规格未提交时按旧变体保留（Shopify 导入商品防丢失）
        $oldO3 = [];
        foreach (db_all("SELECT option1, option2, option3, sku FROM variants WHERE product_id = ?", [$id]) as $ov) {
            if (!empty($ov['option3'])) {
                if (!empty($ov['sku'])) $oldO3['sku:' . $ov['sku']] = $ov['option3'];
                $oldO3['opt:' . $ov['option1'] . '|' . ($ov['option2'] ?? '')] = $ov['option3'];
            }
        }
        db_exec("DELETE FROM variants WHERE product_id = ?", [$id]);
        $v1 = $_POST['v_option1'] ?? [];
        foreach ($v1 as $i => $o1) {
            if (trim($o1) === '') continue;
            $o3 = trim($_POST['v_option3'][$i] ?? '');
            if ($o3 === '') $o3 = $oldO3['sku:' . trim($_POST['v_sku'][$i] ?? '')] ?? ($oldO3['opt:' . trim($o1) . '|' . trim($_POST['v_option2'][$i] ?? '')] ?? '');
            db_exec("INSERT INTO variants (product_id, option1, option2, option3, price, compare_price, stock, sku, cost_price, barcode, weight, image) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$id, trim($o1), trim($_POST['v_option2'][$i] ?? '') ?: null, $o3 ?: null,
                 (float)($_POST['v_price'][$i] ?? $_POST['price'] ?? 0),
                 (float)($_POST['v_compare'][$i] ?? 0),
                 (int)($_POST['v_stock'][$i] ?? 0), trim($_POST['v_sku'][$i] ?? ''),
                 (float)($_POST['v_cost'][$i] ?? 0), trim($_POST['v_barcode'][$i] ?? ''),
                 (float)($_POST['v_weight'][$i] ?? 0), trim($_POST['v_image'][$i] ?? '')]);
        }
        sync_product_tags($id, $_POST['tags'] ?? '');
        try { db_exec("UPDATE products SET option1_display=?, option2_display=?, option3_display=? WHERE id=?",
            [in_array($_POST['option1_display'] ?? 'text', ['text','swatch','shape'], true) ? $_POST['option1_display'] : 'text',
             in_array($_POST['option2_display'] ?? 'text', ['text','swatch','shape'], true) ? $_POST['option2_display'] : 'text',
             isset($_POST['option3_display']) && in_array($_POST['option3_display'], ['text','swatch','shape'], true) ? $_POST['option3_display'] : ($product['option3_display'] ?? 'text'), $id]); } catch (Throwable $ex) {}
        try { db_exec("UPDATE products SET virtual_sales=?, virtual_views=?, virtual_favorites=?, virtual_carts=?, shipping_template_id=? WHERE id=?",
            [(int)($_POST['virtual_sales'] ?? 0), (int)($_POST['virtual_views'] ?? 0), (int)($_POST['virtual_favorites'] ?? 0), (int)($_POST['virtual_carts'] ?? 0), (int)($_POST['shipping_template_id'] ?? 0), $id]); } catch (Throwable $ex) {}
        if (isset($_POST['collection_ids'])) {
            $want = array_values(array_unique(array_filter(array_map('intval', (array)$_POST['collection_ids']))));
            foreach (db_all("SELECT collection_id FROM collection_products WHERE product_id = ?", [$id]) as $r) {
                if (!in_array((int)$r['collection_id'], $want, true)) db_exec("DELETE FROM collection_products WHERE product_id=? AND collection_id=?", [$id, $r['collection_id']]);
            }
            foreach ($want as $cid) {
                $col = db_one("SELECT * FROM collections WHERE id=?", [$cid]);
                if (!$col || ($col['mode'] ?? 'manual') === 'auto') continue;
                if (!db_one("SELECT id FROM collection_products WHERE collection_id=? AND product_id=?", [$cid, $id]))
                    db_exec("INSERT INTO collection_products (collection_id, product_id, sort) VALUES (?,?,0)", [$cid, $id]);
            }
        }
        adm_metafields_save('product', $id);
        adm_log('商品管理', '保存商品 ' . $title);
        // Webhook：失败不阻断保存
        adm_webhook_safe($isNew ? 'product_created' : 'product_updated', [
            'id' => (int)$id, 'title' => $title, 'slug' => $slug,
            'price' => (float)($_POST['price'] ?? 0), 'status' => $data[8],
            'sku' => trim($_POST['sku'] ?? ''), 'image' => $mainImage,
        ]);
        flash('商品已保存');
        redirect('admin/product-edit?id=' . $id);
    }
    $categories = db_all("SELECT * FROM categories ORDER BY sort, id");
    $images = $id ? db_all("SELECT * FROM product_images WHERE product_id = ? ORDER BY sort, id", [$id]) : [];
    $variants = $id ? db_all("SELECT * FROM variants WHERE product_id = ? ORDER BY id", [$id]) : [];
    $p = $product ?: ['title' => '', 'subtitle' => '', 'slug' => '', 'description' => '', 'price' => '', 'compare_price' => '',
        'stock' => 0, 'sku' => '', 'status' => 'active', 'category_id' => '', 'featured' => 0,
        'option1_name' => '', 'option2_name' => '', 'seo_title' => '', 'seo_desc' => '',
        'cost_price' => 0, 'barcode' => '', 'weight' => 0, 'tags' => '',
        'supplier' => '', 'product_type' => '', 'is_virtual' => 0, 'sort_order' => 0, 'image' => ''];
    adm_header($id ? '编辑商品' : '新增商品',
        ($id && !empty($p['slug']) ? '<a class="btn" href="' . url('admin/quick-checkout?slug=' . urlencode($p['slug'])) . '">快速结账链接/二维码</a> ' : '')
        . '<a class="btn" href="' . url('admin/product-tools') . '">商品工具</a>');
    echo '<form method="post" enctype="multipart/form-data" class="adm-form">' . csrf_field()
       . '<input type="hidden" name="id" value="' . $id . '">'
       . '<section class="adm-box"><h2>基本信息</h2>'
       . '<label>标题<input name="title" value="' . e($p['title']) . '" required></label>'
       . '<label>副标题<input name="subtitle" value="' . e($p['subtitle'] ?? '') . '" placeholder="详情页标题下方展示（主题支持时）"></label>'
       . '<label>URL 别名（slug）<input name="slug" value="' . e($p['slug']) . '" placeholder="留空自动生成"></label>'
       . '<label>描述（支持换行，- 开头为列表）<textarea name="description" rows="7">' . e($p['description']) . '</textarea></label>'
       . '<div class="grid3"><label>价格<input type="number" step="0.01" name="price" value="' . e($p['price']) . '"></label>'
       . '<label>划线价（0=不显示）<input type="number" step="0.01" name="compare_price" value="' . e($p['compare_price']) . '"></label>'
       . '<label>库存（无变体时）<input type="number" name="stock" value="' . e($p['stock']) . '"></label></div>'
       . '<div class="grid3"><label>SKU<input name="sku" value="' . e($p['sku']) . '"></label>'
       . '<label>分类（最高4级）<select name="category_id">' . adm_category_select_options($categories, (int)($p['category_id'] ?? 0)) . '</select></label>'
       . '<label>状态<select name="status">'
       . '<option value="active"' . ($p['status'] === 'active' ? ' selected' : '') . '>在售</option>'
       . '<option value="draft"' . ($p['status'] === 'draft' ? ' selected' : '') . '>草稿/下架</option></select></label></div>'
       . '<div class="grid3"><label>成本价<input type="number" step="0.01" name="cost_price" id="costPrice" value="' . e($p['cost_price'] ?? 0) . '"></label>'
       . '<label>条码<input name="barcode" value="' . e($p['barcode'] ?? '') . '"></label>'
       . '<label>重量 kg（运费阶梯用）<input type="number" step="0.001" name="weight" value="' . e($p['weight'] ?? 0) . '"></label></div>'
       . '<div class="grid3"><label>供应商<input name="supplier" value="' . e($p['supplier'] ?? '') . '"></label>'
       . '<label>商品类型<input name="product_type" value="' . e($p['product_type'] ?? '') . '" placeholder="如 Apparel / Digital"></label>'
       . '<label>排序（小在前）<input type="number" name="sort_order" value="' . e($p['sort_order'] ?? 0) . '"></label></div>'
       . '<p class="muted">单件利润：<strong id="profitNow">-</strong>（售价 - 成本价）</p>'
       . '<label>标签（逗号分隔，前台可按标签筛选）<input name="tags" value="' . e($p['tags'] ?? '') . '" placeholder="new,bestseller,gift"></label>'
       . '<label class="check"><input type="checkbox" name="featured" value="1"' . ($p['featured'] ? ' checked' : '') . '> 首页精选</label>'
       . '<label class="check"><input type="checkbox" name="is_virtual" value="1"' . (!empty($p['is_virtual']) ? ' checked' : '') . '> 虚拟商品（无需物流发货）</label></section>'
       . '<script>(function(){var price=document.querySelector("[name=price]"),cost=document.getElementById("costPrice"),out=document.getElementById("profitNow");'
       . 'function calc(){var p=parseFloat(price.value)||0,c=parseFloat(cost.value)||0;out.textContent=(p-c).toFixed(2)+(p>0?"（毛利率 "+((p-c)/p*100).toFixed(1)+"%）":"");}'
       . 'price.addEventListener("input",calc);cost.addEventListener("input",calc);calc();})();</script>'
       . '<section class="adm-box"><h2>图片</h2><div class="img-preview">';
    foreach ($images as $img) echo '<img src="' . e(img_src($img['path'])) . '" alt="">';
    echo '</div>'
       . '<div class="grid2"><label>主图 URL / 路径（留空取图集第一张）<input name="image" value="' . e($p['image'] ?? '') . '" placeholder="https://… 或 uploads/xxx.jpg"></label>'
       . '<label>或上传主图<input type="file" name="main_image" accept="image/*"></label></div>'
       . '<label>图片 URL / 路径（每行一张，第一张为主图）<textarea name="image_urls" rows="3">'
       . e(implode("
", array_column($images, 'path'))) . '</textarea></label>'
       . '<label>或上传图片（jpg/png/webp/gif/svg，单张 ≤5MB，可多选）<input type="file" name="images[]" accept="image/*" multiple></label></section>'
       . '<section class="adm-box"><h2>变体（可选，最多 2 个选项维度）</h2>'
       . '<div class="grid2"><label>选项1名称（如 Color）<input name="option1_name" value="' . e($p['option1_name'] ?? '') . '"></label>'
       . '<label>选项2名称（如 Size）<input name="option2_name" value="' . e($p['option2_name'] ?? '') . '"></label></div>'
       . '<div class="table-scroll"><table class="adm-table bulk-table" id="variantTable"><tr><th>选项1值</th><th>选项2值</th><th>价格</th><th>划线价</th><th>成本价</th><th>库存</th><th>SKU</th><th>条码</th><th>重量kg</th><th>变体图 URL/路径</th><th></th></tr>';
    foreach ($variants as $v) {
        echo '<tr><td><input name="v_option1[]" value="' . e($v['option1']) . '"></td>'
           . '<td><input name="v_option2[]" value="' . e($v['option2'] ?? '') . '"></td>'
           . '<td><input type="number" step="0.01" name="v_price[]" value="' . e($v['price']) . '"></td>'
           . '<td><input type="number" step="0.01" name="v_compare[]" value="' . e($v['compare_price'] ?? 0) . '"></td>'
           . '<td><input type="number" step="0.01" name="v_cost[]" value="' . e($v['cost_price'] ?? 0) . '"></td>'
           . '<td><input type="number" name="v_stock[]" value="' . e($v['stock']) . '"></td>'
           . '<td><input name="v_sku[]" value="' . e($v['sku'] ?? '') . '"></td>'
           . '<td><input name="v_barcode[]" value="' . e($v['barcode'] ?? '') . '"></td>'
           . '<td><input type="number" step="0.001" name="v_weight[]" value="' . e($v['weight'] ?? 0) . '"></td>'
           . '<td><input name="v_image[]" value="' . e($v['image'] ?? '') . '" placeholder="https://…">'
           . (!empty($v['image']) ? '<img class="thumb" src="' . e(img_src($v['image'])) . '" alt="">' : '') . '</td>'
           . '<td><button type="button" onclick="this.closest(\'tr\').remove()">删</button></td></tr>';
    }
    echo '</table></div><p><button type="button" class="btn" onclick="addVariantRow()">+ 添加变体行</button></p>'
       . '<p class="muted">有变体时，前台按变体价格/库存售卖；清空所有变体行即为单品。变体图在买家选中该变体时展示（主题支持时），也可在「商品工具」按选项值批量绑图。</p></section>'
       . adm_metafields_section('product', $id)
       . '<section class="adm-box"><h2>SEO</h2>'
       . '<label>SEO 标题<input name="seo_title" value="' . e($p['seo_title'] ?? '') . '"></label>'
       . '<label>SEO 描述<textarea name="seo_desc" rows="2">' . e($p['seo_desc'] ?? '') . '</textarea></label></section>'
       . '<p><button class="btn primary" type="submit">保存商品</button> <a class="btn" href="' . url('admin/products') . '">返回列表</a>'
       . ($id && !empty($p['slug']) ? ' <a class="btn" href="' . url('admin/quick-checkout?slug=' . urlencode($p['slug'])) . '">快速结账链接/二维码</a>' : '')
       . '</p></form>'
       . '<script>function addVariantRow(){var t=document.getElementById("variantTable");var r=t.insertRow(-1);'
       . 'r.innerHTML="<td><input name=v_option1[]></td><td><input name=v_option2[]></td><td><input type=number step=0.01 name=v_price[]></td><td><input type=number step=0.01 name=v_compare[] value=0></td><td><input type=number step=0.01 name=v_cost[] value=0></td><td><input type=number name=v_stock[] value=0></td><td><input name=v_sku[]></td><td><input name=v_barcode[]></td><td><input type=number step=0.001 name=v_weight[] value=0></td><td><input name=v_image[] placeholder=https://></td><td><button type=button onclick=this.closest(\'tr\').remove()>删</button></td>";}</script>';
    adm_footer();
}

function adm_save_upload($tmp, $name, $size) {
    if ($size > 5 * 1024 * 1024) return null;
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'], true)) return null;
    $mime = @mime_content_type($tmp);
    $okMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/svg+xml', 'image/svg', 'text/xml', 'application/xml'];
    if ($mime && !in_array($mime, $okMimes, true)) return null;
    $dir = SL_ROOT . '/uploads';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $file = date('Ymd') . '-' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file($tmp, $dir . '/' . $file)) return null;
    return 'uploads/' . $file;
}


// 统一图片选择器：预览 + 上传 + 素材库 + 删除/更换，URL 收进高级入口
function adm_image_picker($name, $value, $label = '') {
    $v = trim((string)$value);
    $isImg = $v !== '' && preg_match('#^(https?://|/|uploads/|assets/)#', $v);
    $preview = $isImg ? '<img src="' . e(img_src($v)) . '" alt="">' : '无';
    return '<span class="img-picker-field">' . ($label !== '' ? '<span class="img-picker-label">' . e($label) . '</span>' : '')
        . '<span class="icon-picker" data-img-picker>'
        . '<span class="icon-preview" data-img-preview>' . $preview . '</span>'
        . '<span class="icon-btns"><button type="button" class="btn" data-img-upload>上传图片</button>'
        . '<button type="button" class="btn" data-img-materials>从素材库选择</button>'
        . '<button type="button" class="btn ghost" data-img-clear>删除</button></span>'
        . '<input type="file" accept="image/*" hidden data-img-file data-adm-file-done="1">'
        . '<input type="hidden" name="' . e($name) . '" value="' . e($v) . '" data-img-value>'
        . '<details class="icon-adv"><summary>高级：填图片 URL/路径</summary>'
        . '<input type="text" value="' . e($v) . '" data-img-url placeholder="https://… 或 uploads/xxx.jpg"></details>'
        . '</span></span>';
}
// 统一商品选择器：弹窗带缩略图/标题/价格/搜索分页，不再纯文字下拉。valueField: id|slug
function adm_product_picker($name, $value, $label = '', $valueField = 'id', $inputId = '') {
    $sel = null;
    if ($value !== '' && $value !== null && (string)$value !== '0') {
        $sel = $valueField === 'slug'
            ? db_one("SELECT id, title, price, image, status, slug FROM products WHERE slug = ?", [(string)$value])
            : db_one("SELECT id, title, price, image, status, slug FROM products WHERE id = ?", [(int)$value]);
    }
    $img = $sel ? img_src(product_image($sel)) : '';
    $h = '<span class="prod-picker-field">' . ($label !== '' ? '<span class="img-picker-label">' . e($label) . '</span>' : '')
        . '<span class="prod-picker" data-prod-picker data-value-field="' . e($valueField) . '">'
        . '<input type="hidden" name="' . e($name) . '" value="' . e($sel ? ($valueField === 'slug' ? $sel['slug'] : $sel['id']) : ($valueField === 'slug' ? '' : '0')) . '" data-pp-value' . ($inputId !== '' ? ' id="' . e($inputId) . '"' : '') . '>'
        . '<button type="button" class="prod-picker-btn" data-pp-open>'
        . ($sel ? '<img src="' . e($img) . '" alt=""><span class="prod-picker-main"><strong>' . e($sel['title']) . '</strong><small>' . e(money($sel['price'])) . ($sel['status'] !== 'active' ? ' · 草稿' : '') . '</small></span>'
                : '<span class="prod-picker-none">请选择商品</span>')
        . '<span class="prod-picker-arrow">▾</span></button>'
        . '<button type="button" class="btn ghost small" data-pp-clear' . ($sel ? '' : ' hidden') . '>清除</button>'
        . '</span></span>';
    return $h;
}
function adm_product_search_api() {
    adm_require_login();
    header('Content-Type: application/json; charset=utf-8');
    $q = trim($_GET['q'] ?? ''); $page = max(1, (int)($_GET['page'] ?? 1)); $per = 30;
    $where = ''; $params = [];
    if ($q !== '') { $where = 'WHERE (title LIKE ? OR sku LIKE ? OR slug LIKE ?)'; $like = '%' . $q . '%'; $params = [$like, $like, $like]; }
    $total = (int)(db_one("SELECT COUNT(*) c FROM products $where", $params)['c'] ?? 0);
    $rows = db_all("SELECT id, title, price, image, status, slug, sku FROM products $where ORDER BY id DESC LIMIT $per OFFSET " . (($page - 1) * $per), $params);
    $items = array_map(function ($r) {
        return ['id' => (int)$r['id'], 'slug' => $r['slug'], 'title' => $r['title'],
                'price' => money($r['price']), 'status' => $r['status'],
                'img' => img_src(product_image($r))];
    }, $rows);
    echo json_encode(['ok' => true, 'items' => $items, 'total' => $total, 'page' => $page,
                      'pages' => max(1, (int)ceil($total / $per))], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
function adm_media_upload_api() {
    adm_require_login(); csrf_check();
    header('Content-Type: application/json; charset=utf-8');
    $f = $_FILES['file'] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) { echo json_encode(['ok' => false, 'error' => '请选择图片文件']); return; }
    $saved = adm_save_upload($f['tmp_name'], $f['name'], (int)$f['size']);
    if (!$saved) { echo json_encode(['ok' => false, 'error' => '上传失败：仅支持 jpg/png/webp/gif/svg 且不超过 5MB']); return; }
    try {
        if (!db_one("SELECT id FROM materials WHERE path = ?", [$saved]))
            db_exec("INSERT INTO materials (path, group_name) VALUES (?, '默认分组')", [$saved]);
    } catch (Throwable $ex) {}
    echo json_encode(['ok' => true, 'path' => $saved, 'url' => url($saved)]);
}
function adm_media_list_api() {
    adm_require_login();
    header('Content-Type: application/json; charset=utf-8');
    $q = trim($_GET['q'] ?? ''); $page = max(1, (int)($_GET['page'] ?? 1)); $per = 24;
    $where = ''; $params = [];
    if ($q !== '') { $where = 'WHERE path LIKE ? OR group_name LIKE ?'; $params = ['%' . $q . '%', '%' . $q . '%']; }
    $total = 0; $rows = [];
    try {
        $total = (int)(db_one("SELECT COUNT(*) c FROM materials $where", $params)['c'] ?? 0);
        $rows = db_all("SELECT path, group_name FROM materials $where ORDER BY id DESC LIMIT $per OFFSET " . (($page - 1) * $per), $params);
    } catch (Throwable $ex) {}
    $items = array_map(function ($r) { return ['path' => $r['path'], 'url' => url($r['path']), 'group' => $r['group_name']]; }, $rows);
    echo json_encode(['ok' => true, 'items' => $items, 'total' => $total, 'page' => $page, 'pages' => max(1, (int)ceil($total / $per))]);
}

// 分类图标选择器：上传 / 素材库 / 预览 / 删除更换，URL 与 emoji 收进高级入口
function adm_icon_picker($value, $inputName = 'icon') {
    $icon = trim((string)$value);
    $isImg = $icon !== '' && preg_match('#^(https?://|/|uploads/|assets/)#', $icon);
    $preview = $isImg ? '<img src="' . e(img_src($icon)) . '" alt="">' : e($icon !== '' ? $icon : '无');
    return '<span class="icon-picker" data-icon-picker>'
        . '<span class="icon-preview" data-icon-preview>' . $preview . '</span>'
        . '<span class="icon-btns">'
        . '<button type="button" class="btn" data-icon-upload>上传图片</button>'
        . '<button type="button" class="btn" data-icon-materials>素材库选择</button>'
        . '</span>'
        . '<input type="hidden" name="' . e($inputName) . '" value="' . e($icon) . '" data-icon-value>'
        . '<input type="file" accept="image/*" hidden data-icon-file data-adm-file-done="1">'
        . '</span>'
        . '<details class="icon-adv"><summary>高级：填图片 URL 或 emoji</summary>'
        . '<input type="text" value="' . e($icon) . '" placeholder="https://… 或 emoji" data-icon-text></details>';
}

function adm_categories() {
    adm_require_perm('categories');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        adm_guard_action('categories', in_array($action, ['delete', 'bulk_delete'], true) ? 'delete' : 'edit', 'admin/categories');
        $allCats = db_all("SELECT * FROM categories ORDER BY sort, id");
        $byId = [];
        foreach ($allCats as $c) $byId[(int)$c['id']] = $c;
        // 校验上级：存在、非自身/后代（防环）、深度不超 4 级
        $validateParent = function ($parentId, $selfId) use ($allCats, $byId) {
            if ($parentId === 0) return [true, ''];
            if (!isset($byId[$parentId])) return [false, '上级分类不存在'];
            if ($selfId && ($parentId === $selfId || in_array($parentId, adm_category_descendants($selfId, $allCats), true))) {
                return [false, '不能把分类移到自己或自己的子分类下（会形成循环）'];
            }
            $parentDepth = adm_category_depth($parentId, $byId);
            $height = $selfId ? adm_category_subtree_height($selfId, $allCats) : 1;
            if ($parentDepth + $height > 4) return [false, '分类最高 4 级：该上级下放不下当前分类及其子分类'];
            return [true, ''];
        };
        if ($action === 'add' && trim($_POST['name'] ?? '') !== '') {
            $parentId = (int)($_POST['parent_id'] ?? 0);
            list($ok, $err) = $validateParent($parentId, 0);
            if (!$ok) { flash($err, 'error'); redirect('admin/categories'); }
            $slug = slugify($_POST['slug'] ?? $_POST['name']);
            if (db_one("SELECT id FROM categories WHERE slug = ?", [$slug])) $slug .= '-' . substr(md5(uniqid('', true)), 0, 4);
            db_exec("INSERT INTO categories (name, slug, sort, parent_id, icon, visible) VALUES (?, ?, ?, ?, ?, ?)",
                [trim($_POST['name']), $slug, (int)($_POST['sort'] ?? 0), $parentId,
                 trim($_POST['icon'] ?? ''), isset($_POST['visible']) ? 1 : 0]);
            adm_log('商品分类', '添加分类 ' . trim($_POST['name']));
            flash('分类已添加');
        } elseif ($action === 'delete') {
            $cid = (int)$_POST['id'];
            $cat = $byId[$cid] ?? null;
            if ($cat) {
                $parentId = (int)($cat['parent_id'] ?? 0);
                // 子分类上提一级（挂到被删分类的上级），商品移到上级分类（无上级则未分类）
                $childCnt = db_one("SELECT COUNT(*) c FROM categories WHERE parent_id = ?", [$cid]);
                $prodCnt = db_one("SELECT COUNT(*) c FROM products WHERE category_id = ?", [$cid]);
                db_exec("UPDATE categories SET parent_id = ? WHERE parent_id = ?", [$parentId, $cid]);
                db_exec("UPDATE products SET category_id = ? WHERE category_id = ?", [$parentId ?: null, $cid]);
                db_exec("DELETE FROM categories WHERE id = ?", [$cid]);
                adm_log('商品分类', '删除分类 ' . $cat['name']);
                flash('分类已删除：' . (int)$childCnt['c'] . ' 个子分类已上提一级，'
                    . (int)$prodCnt['c'] . ' 个商品已' . ($parentId ? '移到上级分类' : '移至未分类'));
            }
        } elseif ($action === 'bulk_delete') {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
            $ids = array_values(array_filter($ids, function ($i) use ($byId) { return isset($byId[$i]); }));
            if (!$ids) { flash('请先勾选要删除的分类', 'error'); redirect('admin/categories'); }
            $delSet = array_flip($ids);
            // 未勾选子分类/商品挂到最近的未删上级（没有则顶级/未分类），不误删未勾选子级
            $nearestKeptAncestor = function ($cid) use ($byId, $delSet) {
                $pid = (int)($byId[$cid]['parent_id'] ?? 0);
                while ($pid && isset($delSet[$pid])) $pid = (int)($byId[$pid]['parent_id'] ?? 0);
                return $pid;
            };
            $childMoved = 0; $prodMoved = 0;
            global $DB;
            $DB->beginTransaction();
            try {
                foreach ($allCats as $c) {
                    $cid = (int)$c['id'];
                    if (isset($delSet[$cid])) continue;
                    if (isset($delSet[(int)($c['parent_id'] ?? 0)])) {
                        db_exec("UPDATE categories SET parent_id = ? WHERE id = ?", [$nearestKeptAncestor($cid), $cid]);
                        $childMoved++;
                    }
                }
                foreach ($ids as $cid) {
                    $target = $nearestKeptAncestor($cid);
                    $cnt = db_one("SELECT COUNT(*) c FROM products WHERE category_id = ?", [$cid]);
                    $prodMoved += (int)$cnt['c'];
                    db_exec("UPDATE products SET category_id = ? WHERE category_id = ?", [$target ?: null, $cid]);
                }
                foreach ($ids as $cid) db_exec("DELETE FROM categories WHERE id = ?", [$cid]);
                $DB->commit();
            } catch (Throwable $ex) {
                if ($DB->inTransaction()) $DB->rollBack();
                flash('批量删除失败：' . $ex->getMessage(), 'error');
                redirect('admin/categories');
            }
            adm_log('商品分类', '批量删除 ' . count($ids) . ' 个分类');
            flash('已批量删除 ' . count($ids) . ' 个分类：' . $childMoved . ' 个未勾选子分类已上提，'
                . $prodMoved . ' 个商品已移到上级分类或未分类');
        } elseif ($action === 'rename') {
            $cid = (int)$_POST['id'];
            $parentId = (int)($_POST['parent_id'] ?? 0);
            list($ok, $err) = $validateParent($parentId, $cid);
            if (!$ok) { flash($err, 'error'); redirect('admin/categories'); }
            if (trim($_POST['name'] ?? '') === '') { flash('分类名不能为空', 'error'); redirect('admin/categories'); }
            db_exec("UPDATE categories SET name = ?, sort = ?, parent_id = ?, icon = ?, visible = ? WHERE id = ?",
                [trim($_POST['name']), (int)($_POST['sort'] ?? 0), $parentId,
                 trim($_POST['icon'] ?? ''), ($_POST['visible'] ?? '1') === '1' ? 1 : 0, $cid]);
            adm_log('商品分类', '更新分类 ' . trim($_POST['name']));
            flash('分类已更新');
        } elseif (in_array($action, ['move_up', 'move_down'], true)) {
            $cid = (int)$_POST['id'];
            $cat = $byId[$cid] ?? null;
            if ($cat) {
                $siblings = db_all("SELECT * FROM categories WHERE parent_id = ? ORDER BY sort ASC, id ASC", [(int)($cat['parent_id'] ?? 0)]);
                $idx = null;
                foreach ($siblings as $i => $sib) if ((int)$sib['id'] === $cid) $idx = $i;
                $swapIdx = $action === 'move_up' ? $idx - 1 : $idx + 1;
                if ($idx !== null && isset($siblings[$swapIdx])) {
                    // 先把同级排序规整为 10/20/30… 再交换，避免 sort 相同移不动
                    foreach ($siblings as $i => $sib) {
                        db_exec("UPDATE categories SET sort = ? WHERE id = ?", [($i + 1) * 10, $sib['id']]);
                    }
                    db_exec("UPDATE categories SET sort = ? WHERE id = ?", [($swapIdx + 1) * 10, $cid]);
                    db_exec("UPDATE categories SET sort = ? WHERE id = ?", [($idx + 1) * 10, $siblings[$swapIdx]['id']]);
                    flash('分类顺序已调整');
                } else {
                    flash($action === 'move_up' ? '已经是同级第一个' : '已经是同级最后一个');
                }
            }
        }
        elseif ($action === 'icon_upload') {
            header('Content-Type: application/json; charset=utf-8');
            if (empty($_FILES['icon_file']) || ($_FILES['icon_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                echo json_encode(['ok' => false, 'error' => '没有收到图片文件']); exit;
            }
            $saved = adm_save_upload($_FILES['icon_file']['tmp_name'], $_FILES['icon_file']['name'], $_FILES['icon_file']['size']);
            if (!$saved) { echo json_encode(['ok' => false, 'error' => '上传失败：仅支持 jpg/png/webp/gif/svg 且不超过 5MB']); exit; }
            try {
                if (!db_one("SELECT id FROM materials WHERE path = ?", [$saved])) {
                    db_exec("INSERT INTO materials (path, group_name) VALUES (?, '分类图标')", [$saved]);
                }
            } catch (Throwable $ex) {}
            adm_log('商品分类', '上传分类图标 ' . $saved);
            echo json_encode(['ok' => true, 'path' => $saved, 'url' => img_src($saved)]);
            exit;
        } elseif ($action === 'move') {
            // 拖拽移动：position = before / after / inside
            header('Content-Type: application/json; charset=utf-8');
            $cid = (int)($_POST['id'] ?? 0);
            $targetId = (int)($_POST['target_id'] ?? 0);
            $pos = in_array($_POST['position'] ?? '', ['before', 'after', 'inside'], true) ? $_POST['position'] : '';
            $cat = $byId[$cid] ?? null; $target = $byId[$targetId] ?? null;
            if (!$cat || !$target || $pos === '' || $cid === $targetId) {
                echo json_encode(['ok' => false, 'error' => '移动参数不正确']); exit;
            }
            $newParent = $pos === 'inside' ? $targetId : (int)($target['parent_id'] ?? 0);
            list($ok, $err) = $validateParent($newParent, $cid);
            if (!$ok) { echo json_encode(['ok' => false, 'error' => $err]); exit; }
            $siblings = db_all("SELECT * FROM categories WHERE parent_id = ? AND id != ? ORDER BY sort ASC, id ASC", [$newParent, $cid]);
            $insertAt = count($siblings);
            if ($pos !== 'inside') {
                foreach ($siblings as $i => $sib) {
                    if ((int)$sib['id'] === $targetId) { $insertAt = $pos === 'before' ? $i : $i + 1; break; }
                }
            }
            array_splice($siblings, $insertAt, 0, [['id' => $cid]]);
            foreach ($siblings as $i => $sib) {
                db_exec("UPDATE categories SET sort = ? WHERE id = ?", [($i + 1) * 10, $sib['id']]);
            }
            db_exec("UPDATE categories SET parent_id = ? WHERE id = ?", [$newParent, $cid]);
            adm_log('商品分类', '拖拽移动分类 ' . $cat['name']);
            echo json_encode(['ok' => true, 'parent_id' => $newParent]);
            exit;
        } elseif (in_array($action, ['promote', 'demote'], true)) {
            $cid = (int)($_POST['id'] ?? 0);
            $cat = $byId[$cid] ?? null;
            if ($cat) {
                if ($action === 'promote') {
                    $parent = $byId[(int)($cat['parent_id'] ?? 0)] ?? null;
                    if (!$parent) { flash('已经是顶级分类'); redirect('admin/categories'); }
                    $newParent = (int)($parent['parent_id'] ?? 0);
                } else {
                    $siblings = db_all("SELECT * FROM categories WHERE parent_id = ? ORDER BY sort ASC, id ASC", [(int)($cat['parent_id'] ?? 0)]);
                    $prev = null;
                    foreach ($siblings as $sib) {
                        if ((int)$sib['id'] === $cid) break;
                        $prev = $sib;
                    }
                    if (!$prev) { flash('上方没有同级分类可降级挂靠', 'error'); redirect('admin/categories'); }
                    $newParent = (int)$prev['id'];
                }
                list($ok, $err) = $validateParent($newParent, $cid);
                if (!$ok) { flash($err, 'error'); redirect('admin/categories'); }
                $maxSort = db_one("SELECT COALESCE(MAX(sort),0) m FROM categories WHERE parent_id = ?", [$newParent]);
                db_exec("UPDATE categories SET parent_id = ?, sort = ? WHERE id = ?", [$newParent, (int)$maxSort['m'] + 10, $cid]);
                flash($action === 'promote' ? '已升级一级' : '已降级为子分类');
            }
        }
        redirect('admin/categories');
    }
    $allCats = db_all("SELECT c.*, COUNT(p.id) AS cnt FROM categories c LEFT JOIN products p ON p.category_id = c.id GROUP BY c.id ORDER BY c.sort, c.id");
    $categories = adm_category_tree($allCats);
    $materials = [];
    try { $materials = db_all("SELECT path FROM materials ORDER BY id DESC LIMIT 200"); } catch (Throwable $ex) {}
    adm_header('商品分类');
    echo '<section class="adm-box"><h2>添加分类</h2><form method="post" class="adm-form">' . csrf_field()
       . '<div class="grid3"><label>分类名<input name="name" placeholder="如 Home & Living" required></label>'
       . '<label>slug（可选）<input name="slug" placeholder="留空自动生成"></label>'
       . '<label>上级分类<select name="parent_id">' . adm_category_parent_options($allCats) . '</select></label></div>'
       . '<div class="grid3"><div><label style="display:block;margin:14px 0 6px;color:#606266;font-size:13px">分类图标</label>'
       . adm_icon_picker('') . '</div>'
       . '<label>排序<input name="sort" type="number" value="0"></label>'
       . '<div><label style="display:block;margin:14px 0 6px;color:#606266;font-size:13px">前台可见</label>'
       . '<label class="adm-switch"><input type="checkbox" class="switch" name="visible" value="1" checked> 显示在大菜单/筛选</label></div></div>'
       . '<p style="margin:16px 0 0"><button class="btn primary" name="action" value="add">添加分类</button></p></form>'
       . '<p class="muted" style="margin:12px 0 0">最高 4 级。图标点「上传图片」或从素材库选，不用填路径。下方列表可拖动手柄移动层级：拖到行上/下调整顺序，拖到行中间成为子分类。删除分类时子分类自动上提一级、商品移到上级分类。</p></section>';
    echo '<form method="post" id="catBulkForm">' . csrf_field() . '</form>'
       . '<div class="toolbar bulk-bar"><span>已选 <span data-checked-count>0</span> 个分类</span>'
       . '<button class="btn" form="catBulkForm" name="action" value="bulk_delete" onclick="var cs=[].slice.call(document.querySelectorAll(\'.cat-sel:checked\'));'
       . 'if(!cs.length)return false;var ch=0,pr=0;cs.forEach(function(c){ch+=+c.dataset.children||0;pr+=+c.dataset.products||0;});'
       . 'return confirm(\'确定批量删除所选 \'+cs.length+\' 个分类？未勾选的子分类（约 \'+ch+\' 个直接子级）将上提，商品（约 \'+pr+\' 个）将移到上级分类或未分类，不会误删未勾选分类。\')">批量删除</button>'
       . '<button class="btn" type="button" onclick="document.querySelectorAll(\'.cat-sel,.cat-all\').forEach(function(c){c.checked=false;c.dispatchEvent(new Event(\'change\',{bubbles:true}));})">取消选择</button></div>';
    echo '<section class="adm-box" style="padding:0;overflow:hidden"><div class="table-scroll"><div class="cat-list" id="catList">'
       . '<div class="cat-head"><span><input type="checkbox" class="bulk-all cat-all" aria-label="全选分类"></span><span></span><span>分类名</span><span>图标</span><span>slug</span><span>商品数</span><span>上级</span><span>排序</span><span>可见</span><span style="text-align:right">操作</span></div>';
    $childCounts = [];
    foreach ($allCats as $cc) $childCounts[(int)($cc['parent_id'] ?? 0)] = ($childCounts[(int)($cc['parent_id'] ?? 0)] ?? 0) + 1;
    foreach ($categories as $c) {
        $depth = (int)$c['depth'];
        $delMsg = '确定删除分类「' . $c['name'] . '」？'
            . (($childCounts[(int)$c['id']] ?? 0) > 0 ? $childCounts[(int)$c['id']] . ' 个子分类将上提一级；' : '')
            . ((int)$c['cnt'] > 0 ? (int)$c['cnt'] . ' 个商品将移到上级分类（无上级则未分类）。' : '该分类下暂无商品。');
        echo '<form method="post" class="cat-row" draggable="false" data-cat-id="' . $c['id'] . '">' . csrf_field()
           . '<input type="hidden" name="id" value="' . $c['id'] . '">'
           . '<span><input type="checkbox" class="bulk-id cat-sel" form="catBulkForm" name="ids[]" value="' . $c['id'] . '"'
           . ' data-children="' . (int)($childCounts[(int)$c['id']] ?? 0) . '" data-products="' . (int)$c['cnt'] . '" aria-label="选择分类"></span>'
           . '<span class="cat-handle" data-drag-handle title="拖动移动层级" aria-label="拖动">⠿</span>'
           . '<span class="cat-name-cell" style="padding-left:' . (($depth - 1) * 24) . 'px">'
           . ($depth > 1 ? '<span class="muted">↳</span>' : '')
           . '<input name="name" value="' . e($c['name']) . '"> <span class="tag">' . $depth . '级</span></span>'
           . '<span class="cat-icon-cell">' . adm_icon_picker($c['icon'] ?? '') . '</span>'
           . '<span class="muted cat-slug" title="' . e($c['slug']) . '">' . e($c['slug']) . '</span>'
           . '<span class="ctr">' . (int)$c['cnt'] . '</span>'
           . '<span><select name="parent_id">' . adm_category_parent_options($allCats, (int)($c['parent_id'] ?? 0), (int)$c['id']) . '</select></span>'
           . '<span><input name="sort" type="number" value="' . e($c['sort']) . '"></span>'
           . '<span class="ctr"><input type="checkbox" class="switch" name="visible" value="1"'
           . ((int)($c['visible'] ?? 1) === 1 ? ' checked' : '') . ' title="前台可见"></span>'
           . '<span class="row-actions" style="justify-content:flex-end">'
           . '<span class="mv-btns">'
           . '<button name="action" value="move_up" title="同级上移">↑</button>'
           . '<button name="action" value="move_down" title="同级下移">↓</button>'
           . '<button name="action" value="promote" title="升级一级">←</button>'
           . '<button name="action" value="demote" title="降为上方同级的子分类">→</button></span>'
           . '<button name="action" value="rename">保存</button>'
           . '<button class="danger" name="action" value="delete" data-confirm="' . e($delMsg) . '">删除</button>'
           . '</span></form>';
    }
    if (!$categories) echo '<div class="adm-empty">暂无分类</div>';
    echo '</div></div></section>';
    $matJson = json_encode(array_map(function ($m) {
        return ['path' => $m['path'], 'url' => img_src($m['path'])];
    }, $materials));
    echo '<script>(function(){'
        . 'var csrf=' . json_encode(csrf_token()) . ';'
        . 'var materials=' . $matJson . ';'
        // 图标选择器
        . 'function setIcon(picker,path,url){var v=picker.querySelector("[data-icon-value]");v.value=path;'
        . 'var prev=picker.querySelector("[data-icon-preview]");'
        . 'if(path&&/^(https?:\/\/|\/|uploads\/|assets\/)/.test(path)){prev.innerHTML="<img src=\""+(url||path)+"\" alt=\"\">";}'
        . 'else{prev.textContent=path||"无";}'
        . 'var adv=picker.parentElement.querySelector("[data-icon-text]");if(adv)adv.value=path;}'
        . 'document.querySelectorAll("[data-icon-picker]").forEach(function(picker){'
        . 'var file=picker.querySelector("[data-icon-file]");'
        . 'picker.querySelector("[data-icon-upload]").addEventListener("click",function(){file.click();});'
        . 'file.addEventListener("change",function(){if(!file.files.length)return;'
        . 'var fd=new FormData();fd.append("action","icon_upload");fd.append("_csrf",csrf);fd.append("icon_file",file.files[0]);'
        . 'fetch(' . json_encode(url('admin/categories')) . ',{method:"POST",body:fd,credentials:"same-origin"})'
        . '.then(function(r){return r.json();}).then(function(j){'
        . 'if(j.ok){setIcon(picker,j.path,j.url);materials.unshift({path:j.path,url:j.url});}'
        . 'else alert(j.error||"上传失败");})'
        . '.catch(function(){alert("网络错误，图标未上传");});});'
        . 'picker.querySelector("[data-icon-materials]").addEventListener("click",function(){openMaterials(picker);});'
        . 'var adv=picker.parentElement.querySelector("[data-icon-text]");'
        . 'if(adv)adv.addEventListener("input",function(){setIcon(picker,adv.value.trim(),"");});'
        . '});'
        . 'function openMaterials(picker){'
        . 'var mask=document.createElement("div");mask.className="adm-modal-mask";'
        . 'var html="<div class=\"adm-modal\" style=\"width:720px;max-width:96vw\"><div class=\"adm-modal-head\"><span>从素材库选择图标</span>"'
        . '+"<button type=\"button\" class=\"adm-modal-close\" data-close aria-label=\"关闭\">&times;</button></div>"'
        . '+"<div class=\"adm-modal-body\">";'
        . 'if(!materials.length){html+="<p class=\"muted\">素材库暂无图片，先点「上传图片」传一张，之后就能在这里选。</p>";}'
        . 'else{html+="<div class=\"mat-modal-grid\">"+materials.map(function(m,i){'
        . 'return "<button type=\"button\" data-mat=\""+i+"\"><img src=\""+m.url+"\" alt=\"\"><span>"+m.path+"</span></button>";}).join("")+"</div>";}'
        . 'html+="</div><div class=\"adm-modal-foot\"><button type=\"button\" class=\"btn\" data-clear>清除图标</button>"'
        . '+"<button type=\"button\" class=\"btn\" data-close>取消</button></div></div>";'
        . 'mask.innerHTML=html;document.body.appendChild(mask);'
        . 'mask.addEventListener("click",function(ev){'
        . 'if(ev.target===mask||ev.target.closest("[data-close]")){mask.remove();return;}'
        . 'var b=ev.target.closest("[data-mat]");'
        . 'if(b){var m=materials[+b.dataset.mat];setIcon(picker,m.path,m.url);mask.remove();return;}'
        . 'if(ev.target.closest("[data-clear]")){setIcon(picker,"","");mask.remove();}});}'
        // 拖拽移动层级
        . 'var dragId=null;'
        . 'document.querySelectorAll(".cat-row").forEach(function(row){'
        . 'var handle=row.querySelector("[data-drag-handle]");'
        . 'handle.addEventListener("mousedown",function(){row.draggable=true;});'
        . 'handle.addEventListener("touchstart",function(){row.draggable=true;},{passive:true});'
        . 'row.addEventListener("dragstart",function(ev){dragId=row.dataset.catId;row.classList.add("dragging");'
        . 'ev.dataTransfer.effectAllowed="move";try{ev.dataTransfer.setData("text/plain",dragId);}catch(e){}});'
        . 'row.addEventListener("dragend",function(){row.draggable=false;row.classList.remove("dragging");clearMarks();});'
        . 'row.addEventListener("dragover",function(ev){if(!dragId||row.dataset.catId===dragId)return;ev.preventDefault();'
        . 'var r=row.getBoundingClientRect();var y=(ev.clientY-r.top)/r.height;'
        . 'clearMarks();row.classList.add(y<0.3?"drop-before":(y>0.7?"drop-after":"drop-inside"));'
        . 'row.dataset.dropPos=y<0.3?"before":(y>0.7?"after":"inside");});'
        . 'row.addEventListener("dragleave",function(){row.classList.remove("drop-before","drop-after","drop-inside");});'
        . 'row.addEventListener("drop",function(ev){ev.preventDefault();'
        . 'if(!dragId||row.dataset.catId===dragId)return;'
        . 'var pos=row.dataset.dropPos||"after";var targetId=row.dataset.catId;clearMarks();'
        . 'var fd=new FormData();fd.append("action","move");fd.append("_csrf",csrf);'
        . 'fd.append("id",dragId);fd.append("target_id",targetId);fd.append("position",pos);'
        . 'fetch(' . json_encode(url('admin/categories')) . ',{method:"POST",body:fd,credentials:"same-origin"})'
        . '.then(function(r){return r.json();}).then(function(j){'
        . 'if(j.ok){location.reload();}else{alert(j.error||"移动失败");}})'
        . '.catch(function(){alert("网络错误，分类未移动");});});'
        . '});'
        . 'function clearMarks(){document.querySelectorAll(".cat-row.drop-before,.cat-row.drop-after,.cat-row.drop-inside")'
        . '.forEach(function(r){r.classList.remove("drop-before","drop-after","drop-inside");});}'
        . '})();</script>';
    adm_footer();
}

function adm_order_columns_defs() {
    return [
        'order_no' => '订单号', 'customer' => '客户', 'phone' => '电话', 'country' => '国家',
        'items' => '商品数', 'total' => '金额', 'payment' => '支付方式', 'source' => '来源',
        'status' => '状态', 'tracking' => '物流', 'created' => '下单时间',
    ];
}
function adm_orders() {
    adm_require_perm('orders');
    $tabs = function_exists('order_tab_map') ? order_tab_map() : [
        'to_ship' => ['label' => '待发货', 'statuses' => ['paid']],
        'paying' => ['label' => '支付中', 'statuses' => ['pending']],
        'shipped' => ['label' => '已发货', 'statuses' => ['shipped']],
        'completed' => ['label' => '已完成', 'statuses' => ['completed']],
        'voided' => ['label' => '已作废', 'statuses' => ['cancelled']],
        'all' => ['label' => '全部', 'statuses' => []],
    ];
    // 页签与旧 status 参数兼容：status 精确过滤并映射到对应页签高亮
    $statusParam = trim($_GET['status'] ?? '');
    $tab = trim($_GET['tab'] ?? '');
    if ($statusParam !== '' && $tab === '') {
        foreach ($tabs as $k => $t) if (in_array($statusParam, $t['statuses'], true)) $tab = $k;
        if ($tab === '') $tab = 'all';
    }
    if (!isset($tabs[$tab])) $tab = 'all';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        adm_guard_action('orders', 'edit', 'admin/orders');
        if ($action === 'save_columns') {
            $defs = adm_order_columns_defs();
            $cols = array_values(array_intersect(array_keys($defs), (array)($_POST['columns'] ?? [])));
            if (!$cols) $cols = ['order_no', 'customer', 'total', 'status', 'created'];
            save_setting('order_columns_json', json_encode($cols));
            adm_log('订单', '保存订单列表表头：' . implode(',', $cols));
            flash('订单列表表头已保存');
            redirect('admin/orders?tab=' . $tab);
        } elseif ($action === 'import_tracking') {
            // 批量导入运单号：CSV（订单号,运单号,承运商），逐行报告错误
            if (empty($_FILES['tracking_csv']['tmp_name']) || ($_FILES['tracking_csv']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                flash('请选择要导入的 CSV 文件', 'error');
                redirect('admin/orders?tab=' . $tab);
            }
            $markShipped = !empty($_POST['mark_shipped']);
            $fh = fopen($_FILES['tracking_csv']['tmp_name'], 'r');
            $ok = 0; $errors = []; $lineNo = 0; $colMap = null;
            while (($row = fgetcsv($fh)) !== false) {
                $lineNo++;
                if ($row === [null] || (count($row) === 1 && trim((string)$row[0]) === '')) continue;
                $row = array_map(function ($v) { return trim((string)$v); }, $row);
                $row[0] = ltrim($row[0], "\xEF\xBB\xBF");
                if ($colMap === null) {
                    // 首行表头识别（中英文别名），无表头则按 订单号,运单号,承运商
                    $aliases = ['order_no' => ['order_no', '订单号', 'order', 'order number'],
                                'tracking_no' => ['tracking_no', '运单号', '物流单号', 'tracking', 'tracking number'],
                                'carrier' => ['carrier', '承运商', '物流公司', '快递公司']];
                    $map = [];
                    foreach ($row as $i => $cell) {
                        foreach ($aliases as $key => $names) {
                            if (in_array(strtolower($cell), $names, true)) $map[$key] = $i;
                        }
                    }
                    if (isset($map['order_no']) && isset($map['tracking_no'])) { $colMap = $map; continue; }
                    $colMap = ['order_no' => 0, 'tracking_no' => 1, 'carrier' => 2];
                }
                $orderNo = $row[$colMap['order_no']] ?? '';
                $trackingNo = $row[$colMap['tracking_no']] ?? '';
                $carrier = isset($colMap['carrier']) ? ($row[$colMap['carrier']] ?? '') : '';
                if ($orderNo === '' || $trackingNo === '') {
                    $errors[] = [$lineNo, implode(',', $row), '订单号或运单号为空'];
                    continue;
                }
                $order = db_one("SELECT * FROM orders WHERE order_no = ?", [$orderNo]);
                if (!$order) { $errors[] = [$lineNo, implode(',', $row), '订单不存在']; continue; }
                if ($order['status'] === 'cancelled') { $errors[] = [$lineNo, implode(',', $row), '订单已作废，未更新']; continue; }
                $newStatus = $order['status'];
                $shippedAt = $order['shipped_at'] ?? null;
                if ($markShipped && $order['status'] === 'paid') {
                    $newStatus = 'shipped';
                    $shippedAt = $shippedAt ?: date('Y-m-d H:i:s');
                }
                db_exec("UPDATE orders SET tracking_no = ?, carrier = ?, status = ?, shipped_at = ? WHERE id = ?",
                    [$trackingNo, $carrier !== '' ? $carrier : ($order['carrier'] ?? ''), $newStatus, $shippedAt, $order['id']]);
                if ($newStatus === 'shipped' && $order['status'] !== 'shipped') {
                    $fresh = db_one("SELECT * FROM orders WHERE id = ?", [$order['id']]);
                    adm_webhook_safe('order_shipped', ['id' => (int)$fresh['id'], 'order_no' => $fresh['order_no'],
                        'status' => 'shipped', 'tracking_no' => $trackingNo, 'carrier' => $fresh['carrier'] ?? '']);
                    if (function_exists('send_store_email') && setting('email_ship_enabled', '1') !== '0') {
                        try { send_store_email('ship', $fresh); } catch (Throwable $ex) {}
                    }
                }
                $ok++;
            }
            fclose($fh);
            adm_task('import', '批量导入运单号', "成功 {$ok}，失败 " . count($errors));
            adm_log('订单', '批量导入运单号 成功 ' . $ok . '，失败 ' . count($errors));
            adm_header('运单号导入结果', '<a class="btn primary" href="' . url('admin/orders?tab=' . $tab) . '">返回订单列表</a>');
            echo '<section class="adm-box"><h2>导入完成</h2><p>成功更新 <strong>' . $ok . '</strong> 单，失败 <strong>'
                . count($errors) . '</strong> 行' . ($markShipped ? '；待发货订单已标记为已发货并记录发货时间' : '') . '。</p>';
            if ($errors) {
                echo '<table class="adm-table"><tr><th>行号</th><th>原始行</th><th>失败原因</th></tr>';
                foreach ($errors as $err) {
                    echo '<tr><td>' . $err[0] . '</td><td><code>' . e($err[1]) . '</code></td><td>' . e($err[2]) . '</td></tr>';
                }
                echo '</table><p class="muted">修正后可重新导入整表，已成功的行重复导入只会覆盖运单号。</p>';
            }
            echo '</section>';
            adm_footer();
            return;
        }
        redirect('admin/orders?tab=' . $tab);
    }
    if (($_GET['tracking_template'] ?? '') === '1') {
        csv_download('tracking-import-template.csv', [
            ['订单号', '运单号', '承运商'],
            ['SL20260101ABC123', 'YT1234567890', 'YTO'],
        ]);
    }

    $q = trim($_GET['q'] ?? '');
    $conds = []; $params = [];
    if ($statusParam !== '') { $conds[] = 'status = ?'; $params[] = $statusParam; }
    elseif (!empty($tabs[$tab]['statuses'])) {
        $conds[] = 'status IN (' . implode(',', array_fill(0, count($tabs[$tab]['statuses']), '?')) . ')';
        $params = array_merge($params, $tabs[$tab]['statuses']);
    }
    if ($q !== '') { $conds[] = '(order_no LIKE ? OR name LIKE ? OR email LIKE ? OR phone LIKE ? OR tracking_no LIKE ?)'; $like = '%' . $q . '%'; $params = array_merge($params, [$like, $like, $like, $like, $like]); }
    if (!empty($_GET['from'])) { $conds[] = 'created_at >= ?'; $params[] = $_GET['from']; }
    if (!empty($_GET['to'])) { $conds[] = 'created_at < ?'; $params[] = date('Y-m-d', strtotime($_GET['to'] . ' +1 day')); }
    if (!empty($_GET['payment'])) { $conds[] = 'payment_method = ?'; $params[] = $_GET['payment']; }
    if (!empty($_GET['country'])) { $conds[] = 'country = ?'; $params[] = trim($_GET['country']); }
    if (isset($_GET['min']) && $_GET['min'] !== '') { $conds[] = 'total >= ?'; $params[] = (float)$_GET['min']; }
    if (isset($_GET['max']) && $_GET['max'] !== '') { $conds[] = 'total <= ?'; $params[] = (float)$_GET['max']; }
    if (!empty($_GET['source'])) { $conds[] = 'source = ?'; $params[] = $_GET['source']; }
    if (($_GET['test'] ?? '') === '1') $conds[] = 'is_test = 1';
    elseif (($_GET['test'] ?? '') === '0') $conds[] = '(is_test IS NULL OR is_test = 0)';
    $where = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';
    if (($_GET['export'] ?? '') === '1') {
        $rows = [['订单号', '顾客', '邮箱', '电话', '国家', '金额', '支付方式', '状态', '来源', '承运商', '运单号', '测试订单', '下单时间']];
        foreach (db_all("SELECT * FROM orders $where ORDER BY id DESC", $params) as $o) {
            $rows[] = [$o['order_no'], $o['name'], adm_mask_email($o['email']), adm_mask_phone($o['phone'] ?? ''),
                       $o['country'], $o['total'], $o['payment_method'], order_status_label($o['status']),
                       $o['source'] ?? 'storefront', $o['carrier'] ?? '', $o['tracking_no'] ?? '',
                       !empty($o['is_test']) ? '是' : '', $o['created_at']];
        }
        adm_task('export', '导出订单（筛选）', (count($rows) - 1) . ' 条');
        adm_log('订单', '导出订单 ' . (count($rows) - 1) . ' 条');
        csv_download('orders-filtered-' . date('Ymd-His') . '.csv', $rows);
    }
    $orders = db_all("SELECT * FROM orders $where ORDER BY id DESC", $params);
    list($orders, $orderPager, $orderTotal) = adm_list_page('orders', $orders);
    $payMethods = db_all("SELECT DISTINCT payment_method FROM orders ORDER BY payment_method");
    $countries = db_all("SELECT DISTINCT country FROM orders WHERE country != '' ORDER BY country");
    // 可配置表头（order_columns_json）
    $colDefs = adm_order_columns_defs();
    $savedCols = json_decode(setting('order_columns_json', ''), true);
    $showCols = (is_array($savedCols) && $savedCols)
        ? array_values(array_intersect(array_keys($colDefs), $savedCols))
        : ['order_no', 'customer', 'items', 'total', 'payment', 'source', 'status', 'created'];
    if (!$showCols) $showCols = ['order_no', 'customer', 'total', 'status', 'created'];

    adm_header('订单', '<a class="btn" href="' . url('admin/orders?' . http_build_query(array_merge($_GET, ['export' => 1]))) . '">导出 CSV</a> '
        . '<a class="btn primary" href="' . url('admin/order-create') . '">+ 创建订单</a>');
    echo '<div class="filter-tabs">';
    foreach ($tabs as $k => $t) {
        if (!empty($t['statuses'])) {
            $cnt = db_one("SELECT COUNT(*) c FROM orders WHERE status IN (" . implode(',', array_fill(0, count($t['statuses']), '?')) . ")", $t['statuses']);
        } else {
            $cnt = db_one("SELECT COUNT(*) c FROM orders");
        }
        echo '<a href="' . url('admin/orders?tab=' . $k) . '"' . ($tab === $k && $statusParam === '' ? ' class="on"' : ($tab === $k ? ' class="on"' : '')) . '>'
            . e($t['label']) . '（' . (int)$cnt['c'] . '）</a>';
    }
    echo '</div><form class="toolbar wrap" method="get" action="' . url('admin/orders') . '">'
        . '<input type="hidden" name="tab" value="' . e($tab) . '">'
        . ($statusParam !== '' ? '<input type="hidden" name="status" value="' . e($statusParam) . '">' : '')
        . '<input type="search" name="q" placeholder="订单号 / 顾客 / 邮箱 / 电话 / 运单号" value="' . e($q) . '">'
        . '<label>从 <input type="date" name="from" value="' . e($_GET['from'] ?? '') . '"></label>'
        . '<label>到 <input type="date" name="to" value="' . e($_GET['to'] ?? '') . '"></label>'
        . '<select name="payment"><option value="">全部支付方式</option>';
    foreach ($payMethods as $pm) echo '<option value="' . e($pm['payment_method']) . '"' . (($_GET['payment'] ?? '') === $pm['payment_method'] ? ' selected' : '') . '>' . e($pm['payment_method']) . '</option>';
    echo '</select><select name="country"><option value="">全部国家</option>';
    foreach ($countries as $ct) echo '<option value="' . e($ct['country']) . '"' . (($_GET['country'] ?? '') === $ct['country'] ? ' selected' : '') . '>' . e($ct['country']) . '</option>';
    echo '</select><input type="number" step="0.01" name="min" placeholder="金额 ≥" value="' . e($_GET['min'] ?? '') . '" style="width:90px">'
        . '<input type="number" step="0.01" name="max" placeholder="金额 ≤" value="' . e($_GET['max'] ?? '') . '" style="width:90px">'
        . '<select name="source"><option value="">全部来源</option>'
        . '<option value="storefront"' . (($_GET['source'] ?? '') === 'storefront' ? ' selected' : '') . '>前台下单</option>'
        . '<option value="manual"' . (($_GET['source'] ?? '') === 'manual' ? ' selected' : '') . '>后台创建</option>'
        . '<option value="abandoned"' . (($_GET['source'] ?? '') === 'abandoned' ? ' selected' : '') . '>弃单转单</option></select>'
        . '<select name="test"><option value="">全部订单</option>'
        . '<option value="0"' . (($_GET['test'] ?? '') === '0' ? ' selected' : '') . '>仅真实订单</option>'
        . '<option value="1"' . (($_GET['test'] ?? '') === '1' ? ' selected' : '') . '>仅测试订单</option></select>'
        . '<button class="btn primary" type="submit">筛选</button><a class="btn" href="' . url('admin/orders?tab=' . $tab) . '">重置</a>'
        . '<span class="spacer"></span><span class="muted">共 ' . $orderTotal . ' 个订单'
        . (adm_masking() ? ' · 脱敏显示中' : '') . '</span></form>';

    // 表头配置 + 运单导入：工具行按钮 + 右侧抽屉（不再占两个大卡）
    echo '<div class="toolbar" style="margin:-4px 0 12px;background:transparent;border:0;box-shadow:none;padding:0">'
        . '<button class="btn" type="button" data-drawer="#orderColumnsDrawer">自定义表头</button>'
        . '<button class="btn" type="button" data-drawer="#orderImportDrawer">批量导入运单号</button>'
        . '</div>';
    echo '<div class="adm-drawer-mask"></div>'
        . '<aside class="adm-drawer" id="orderColumnsDrawer">'
        . '<div class="adm-drawer-head"><span>自定义表头</span><button type="button" class="adm-modal-close" data-drawer-close aria-label="关闭">&times;</button></div>'
        . '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="save_columns">'
        . '<div class="adm-drawer-body"><p class="muted">勾选要在订单列表显示的列，保存后立即生效。</p><div class="check-grid">';
    foreach ($colDefs as $k => $label) {
        echo '<label class="check"><input type="checkbox" name="columns[]" value="' . $k . '"'
            . (in_array($k, $showCols, true) ? ' checked' : '') . '> ' . $label . '</label>';
    }
    echo '</div></div><div class="adm-drawer-foot"><button class="btn" type="button" data-drawer-close>取消</button>'
        . '<button class="btn primary" type="submit">保存表头</button></div></form></aside>'
        . '<aside class="adm-drawer" id="orderImportDrawer">'
        . '<div class="adm-drawer-head"><span>批量导入运单号（CSV）</span><button type="button" class="adm-modal-close" data-drawer-close aria-label="关闭">&times;</button></div>'
        . '<form method="post" enctype="multipart/form-data">' . csrf_field()
        . '<input type="hidden" name="action" value="import_tracking">'
        . '<div class="adm-drawer-body adm-form">'
        . '<label>CSV 文件（列：订单号,运单号,承运商；支持中英文表头）<input type="file" name="tracking_csv" accept=".csv,text/csv" required></label>'
        . '<label class="check"><input type="checkbox" name="mark_shipped" value="1" checked> 同时把待发货订单标记为已发货（记录发货时间、发发货邮件/Webhook）</label>'
        . '<p class="muted">按订单号匹配更新运单号/承运商；失败行会逐行报告，修正后可整表重导。</p></div>'
        . '<div class="adm-drawer-foot"><a class="btn" href="' . url('admin/orders?tracking_template=1') . '">下载 CSV 模板</a>'
        . '<button class="btn primary" type="submit">导入运单号</button></div></form></aside>';

    echo '<section class="adm-box"><div class="table-scroll"><table class="adm-table"><tr>';
    foreach ($showCols as $col) echo '<th>' . e($colDefs[$col]) . '</th>';
    echo '<th></th></tr>';
    foreach ($orders as $o) {
        $itemCnt = null;
        echo '<tr>';
        foreach ($showCols as $col) {
            if ($col === 'order_no') {
                $noteTip = trim(($o['note'] ?? '') . (($o['note'] ?? '') && ($o['admin_note'] ?? '') ? ' / 商家：' : '') . ($o['admin_note'] ?? ''));
                echo '<td>' . e($o['order_no']) . (!empty($o['is_test']) ? ' <span class="tag st-pending">测试</span>' : '')
                    . ($noteTip !== '' ? ' <span class="order-note-ico" title="备注：' . e($noteTip) . '">📝</span>' : '') . '</td>';
            } elseif ($col === 'customer') {
                echo '<td>' . e($o['name']) . '<br><span class="muted">' . e(adm_mask_email($o['email']))
                    . ($o['country'] ? ' · ' . e($o['country']) : '') . '</span></td>';
            } elseif ($col === 'phone') {
                echo '<td>' . e(adm_mask_phone($o['phone'] ?? '')) . '</td>';
            } elseif ($col === 'country') {
                echo '<td>' . e($o['country'] ?: '-') . '</td>';
            } elseif ($col === 'items') {
                if ($itemCnt === null) {
                    $r = db_one("SELECT COALESCE(SUM(qty),0) c FROM order_items WHERE order_id = ?", [$o['id']]);
                    $itemCnt = $r['c'];
                }
                echo '<td>' . $itemCnt . '</td>';
            } elseif ($col === 'total') {
                echo '<td>' . money($o['total']) . '</td>';
            } elseif ($col === 'payment') {
                echo '<td>' . e($o['payment_method']) . '</td>';
            } elseif ($col === 'source') {
                $srcLabels = ['manual' => '后台创建', 'abandoned' => '弃单转单', 'storefront' => '前台'];
                echo '<td>' . e($srcLabels[$o['source'] ?? 'storefront'] ?? ($o['source'] ?? '前台')) . '</td>';
            } elseif ($col === 'status') {
                echo '<td><span class="tag st-' . e($o['status']) . '">' . order_status_label($o['status']) . '</span>'
                    . (!empty($o['is_test']) && !in_array('order_no', $showCols, true) ? ' <span class="tag st-pending">测试</span>' : '') . '</td>';
            } elseif ($col === 'tracking') {
                echo '<td>' . e(trim(($o['carrier'] ?? '') . ' ' . ($o['tracking_no'] ?? '')) ?: '-') . '</td>';
            } elseif ($col === 'created') {
                echo '<td>' . e(substr($o['created_at'], 0, 16)) . '</td>';
            }
        }
        echo '<td><a href="' . url('admin/order?id=' . $o['id']) . '">详情</a></td></tr>';
    }
    if (!$orders) echo '<tr><td colspan="' . (count($showCols) + 1) . '" class="muted">暂无订单</td></tr>';
    echo '</table></div></section>' . $orderPager;
    adm_footer();
}

function adm_order() {
    adm_require_perm('orders');
    $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        adm_guard_action('orders', 'edit', 'admin/orders');
        $old = db_one("SELECT * FROM orders WHERE id = ?", [$id]);
        if (!$old) { flash('订单不存在', 'error'); redirect('admin/orders'); }
        $action = $_POST['action'] ?? '';
        $applyStatus = function ($status, $trackingNo, $carrier, $adminNote) use ($old, $id) {
            $now = date('Y-m-d H:i:s');
            $paidAt = $old['paid_at'] ?? null;
            $shippedAt = $old['shipped_at'] ?? null;
            if ($status === 'paid' && !$paidAt) $paidAt = $now;
            if (in_array($status, ['shipped', 'completed'], true) && !$paidAt) $paidAt = $now;
            if ($status === 'shipped' && $old['status'] !== 'shipped') $shippedAt = $now;
            if ($status === 'completed' && !$shippedAt && $old['status'] === 'shipped') $shippedAt = $now;
            db_exec("UPDATE orders SET status = ?, tracking_no = ?, carrier = ?, admin_note = ?, paid_at = ?, shipped_at = ? WHERE id = ?",
                [$status, $trackingNo, $carrier, $adminNote, $paidAt, $shippedAt, $id]);
            adm_log('订单', '更新订单 #' . $id . ' 状态为 ' . order_status_label($status));
            if ($status !== $old['status']) {
                $fresh = db_one("SELECT * FROM orders WHERE id = ?", [$id]);
                $payload = ['id' => (int)$id, 'order_no' => $fresh['order_no'], 'status' => $status,
                            'total' => (float)$fresh['total'], 'email' => $fresh['email'],
                            'tracking_no' => $fresh['tracking_no'] ?? '', 'carrier' => $fresh['carrier'] ?? '',
                            'paid_at' => $fresh['paid_at'] ?? null, 'shipped_at' => $fresh['shipped_at'] ?? null,
                            'is_test' => (int)($fresh['is_test'] ?? 0)];
                if ($status === 'paid') adm_webhook_safe('order_paid', $payload);
                elseif ($status === 'shipped') {
                    adm_webhook_safe('order_shipped', $payload);
                    if (function_exists('send_store_email') && setting('email_ship_enabled', '1') !== '0') {
                        try { send_store_email('ship', $fresh); } catch (Throwable $ex) {}
                    }
                } elseif ($status === 'cancelled') adm_webhook_safe('order_cancelled', $payload);
            }
        };
        if ($action === 'save_notes') {
            db_exec("UPDATE orders SET admin_note = ? WHERE id = ?", [mb_substr(trim($_POST['admin_note'] ?? ''), 0, 1000), $id]);
            adm_log('订单', '保存订单 #' . $id . ' 商家备注');
            flash('商家备注已保存');
        } elseif ($action === 'metafields') {
            adm_metafields_save('order', $id);
            adm_log('订单', '保存订单 #' . $id . ' 元字段');
            flash('订单元字段已保存');
        } elseif ($action === 'mark_paid') {
            if ($old['status'] === 'cancelled') flash('订单已作废，不能标记已付', 'error');
            elseif (in_array($old['status'], ['paid', 'shipped', 'completed'], true)) flash('订单已是已支付状态');
            else { $applyStatus('paid', trim($old['tracking_no'] ?? ''), trim($old['carrier'] ?? ''), $old['admin_note'] ?? ''); flash('已手动标记为已支付（待发货）'); }
        } elseif ($action === 'void') {
            if ($old['status'] === 'cancelled') flash('订单已作废');
            else { $applyStatus('cancelled', trim($old['tracking_no'] ?? ''), trim($old['carrier'] ?? ''), $old['admin_note'] ?? ''); flash('订单已作废'); }
        } elseif ($action === 'adjust_price') {
            $newTotal = isset($_POST['new_total']) && trim($_POST['new_total']) !== '' ? round((float)$_POST['new_total'], 2) : null;
            $newShip = isset($_POST['new_shipping']) && trim($_POST['new_shipping']) !== '' ? round((float)$_POST['new_shipping'], 2) : null;
            $note = trim($_POST['adjust_note'] ?? '');
            if ($newTotal === null && $newShip === null) {
                flash('请填写新总价或新运费', 'error');
            } elseif (($newTotal !== null && $newTotal < 0) || ($newShip !== null && $newShip < 0)) {
                flash('金额不能为负数', 'error');
            } else {
                $ship = $newShip !== null ? $newShip : (float)$old['shipping_fee'];
                $total = $newTotal !== null ? $newTotal : round((float)$old['total'] + ($ship - (float)$old['shipping_fee']), 2);
                if ($total < 0) { flash('改价后总价不能为负数', 'error'); redirect('admin/order?id=' . $id); }
                $adminName = $_SESSION['admin_name'] ?? '管理员';
                try {
                    if ($newShip !== null && abs($ship - (float)$old['shipping_fee']) > 0.004) {
                        db_exec("INSERT INTO order_adjustments (order_id, kind, old_value, new_value, note, admin_name) VALUES (?, 'shipping', ?, ?, ?, ?)",
                            [$id, (float)$old['shipping_fee'], $ship, $note, $adminName]);
                    }
                    if (abs($total - (float)$old['total']) > 0.004) {
                        db_exec("INSERT INTO order_adjustments (order_id, kind, old_value, new_value, note, admin_name) VALUES (?, 'total', ?, ?, ?, ?)",
                            [$id, (float)$old['total'], $total, $note, $adminName]);
                    }
                } catch (Throwable $ex) {}
                db_exec("UPDATE orders SET total = ?, shipping_fee = ?, price_adjustment = COALESCE(price_adjustment,0) + ? WHERE id = ?",
                    [$total, $ship, round($total - (float)$old['total'], 2), $id]);
                adm_log('订单', '订单 #' . $id . ' 改价：总价 ' . $old['total'] . ' → ' . $total . '，运费 ' . $old['shipping_fee'] . ' → ' . $ship . ($note ? '（' . $note . '）' : ''));
                flash('订单已改价并留记录');
            }
        } elseif ($action === 'edit_address' || $action === 'edit_billing') {
            $addr = ['name' => trim($_POST['name'] ?? ''), 'email' => trim($_POST['email'] ?? $old['email']),
                     'phone' => trim($_POST['phone'] ?? ''), 'country' => trim($_POST['country'] ?? ''),
                     'province' => trim($_POST['province'] ?? ''), 'city' => trim($_POST['city'] ?? ''),
                     'address' => trim($_POST['address'] ?? ''), 'postcode' => trim($_POST['postcode'] ?? '')];
            if ($action === 'edit_address') {
                db_exec("UPDATE orders SET name=?, email=?, phone=?, country=?, province=?, city=?, address=?, postcode=? WHERE id=?",
                    [$addr['name'], $addr['email'], $addr['phone'], $addr['country'], $addr['province'], $addr['city'], $addr['address'], $addr['postcode'], $id]);
                adm_log('订单', '编辑订单 #' . $id . ' 收货地址');
                flash('收货地址已保存');
            } else {
                try { db_exec("UPDATE orders SET billing_json = ? WHERE id = ?", [json_encode($addr, JSON_UNESCAPED_UNICODE), $id]); } catch (Throwable $ex) {}
                adm_log('订单', '编辑订单 #' . $id . ' 账单地址');
                flash('账单地址已保存');
            }
        } elseif ($action === 'edit_delivery') {
            $method = in_array($_POST['shipping_method'] ?? '', ['standard', 'express'], true) ? $_POST['shipping_method'] : $old['shipping_method'];
            db_exec("UPDATE orders SET shipping_method = ?, carrier = ?, tracking_no = ? WHERE id = ?",
                [$method, trim($_POST['carrier'] ?? ''), trim($_POST['tracking_no'] ?? ''), $id]);
            adm_log('订单', '编辑订单 #' . $id . ' 配送方式');
            flash('配送方式已保存');
        } elseif ($action === 'customer_meta') {
            $cust = !empty($old['customer_id'])
                ? db_one("SELECT * FROM customers WHERE id = ?", [$old['customer_id']])
                : db_one("SELECT * FROM customers WHERE LOWER(email) = LOWER(?)", [$old['email']]);
            if (!$cust) flash('该订单为游客下单，无注册顾客档案可保存标签/备注', 'error');
            else {
                db_exec("UPDATE customers SET tags = ?, note = ? WHERE id = ?",
                    [trim($_POST['customer_tags'] ?? ''), trim($_POST['customer_note'] ?? ''), $cust['id']]);
                adm_log('订单', '保存订单 #' . $id . ' 顾客标签/备注');
                flash('顾客标签与备注已保存');
            }
        } else {
            $status = $_POST['status'] ?? '';
            if (in_array($status, ['pending', 'paid', 'shipped', 'completed', 'cancelled', 'refunding'], true)) {
                $applyStatus($status, trim($_POST['tracking_no'] ?? ''), trim($_POST['carrier'] ?? ''), $_POST['admin_note'] ?? '');
                adm_metafields_save('order', $id);
                flash('订单已更新：' . order_status_label($status));
            }
        }
        redirect('admin/order?id=' . $id);
    }
    $order = db_one("SELECT * FROM orders WHERE id = ?", [$id]);
    if (!$order) { adm_header('订单详情'); echo '<p>订单不存在</p>'; adm_footer(); return; }
    $items = db_all("SELECT oi.*, p.sku AS product_sku, p.slug AS product_slug, p.image AS product_image,
                            v.sku AS variant_sku, v.image AS variant_image
                     FROM order_items oi
                     LEFT JOIN products p ON p.id = oi.product_id
                     LEFT JOIN variants v ON v.id = oi.variant_id
                     WHERE oi.order_id = ? ORDER BY oi.id ASC", [$id]);
    $prev = db_one("SELECT id FROM orders WHERE id < ? ORDER BY id DESC LIMIT 1", [$id]);
    $next = db_one("SELECT id FROM orders WHERE id > ? ORDER BY id ASC LIMIT 1", [$id]);
    $customer = !empty($order['customer_id'])
        ? db_one("SELECT * FROM customers WHERE id = ?", [$order['customer_id']])
        : db_one("SELECT * FROM customers WHERE LOWER(email) = LOWER(?)", [$order['email']]);
    $stats = db_one("SELECT MIN(paid_at) AS first_paid,
                            SUM(CASE WHEN status IN ('paid','shipped','completed') THEN 1 ELSE 0 END) AS paid_count,
                            COALESCE(SUM(CASE WHEN status IN ('paid','shipped','completed') THEN total ELSE 0 END),0) AS paid_total
                     FROM orders WHERE " . (!empty($order['customer_id']) ? "customer_id = ?" : "LOWER(email) = LOWER(?)"),
                    [!empty($order['customer_id']) ? $order['customer_id'] : $order['email']]);
    $abandoned = null;
    try { $abandoned = db_one("SELECT * FROM abandoned_checkouts WHERE order_id = ? ORDER BY id DESC LIMIT 1", [$id]); } catch (Throwable $ex) {}
    $adjustments = [];
    try { $adjustments = db_all("SELECT * FROM order_adjustments WHERE order_id = ? ORDER BY id DESC", [$id]); } catch (Throwable $ex) {}
    $payRow = db_one("SELECT * FROM payment_methods WHERE code = ?", [$order['payment_method']]);
    $payName = $payRow['name'] ?? ($order['payment_method'] ?: '-');
    $billing = json_decode((string)($order['billing_json'] ?? ''), true);
    $billingSame = !is_array($billing) || !$billing;
    if ($billingSame) $billing = ['name' => $order['name'], 'email' => $order['email'], 'phone' => $order['phone'],
        'country' => $order['country'], 'province' => $order['province'], 'city' => $order['city'],
        'address' => $order['address'], 'postcode' => $order['postcode']];
    $flags = ['United States' => '🇺🇸', 'USA' => '🇺🇸', 'US' => '🇺🇸', 'United Kingdom' => '🇬🇧', 'UK' => '🇬🇧',
        'Canada' => '🇨🇦', 'Australia' => '🇦🇺', 'Germany' => '🇩🇪', 'France' => '🇫🇷', 'Spain' => '🇪🇸',
        'Italy' => '🇮🇹', 'Netherlands' => '🇳🇱', 'Japan' => '🇯🇵', 'South Korea' => '🇰🇷', 'Korea' => '🇰🇷',
        'China' => '🇨🇳', 'Hong Kong' => '🇭🇰', 'Taiwan' => '🇹🇼', 'Singapore' => '🇸🇬', 'Malaysia' => '🇲🇾',
        'Thailand' => '🇹🇭', 'Vietnam' => '🇻🇳', 'India' => '🇮🇳', 'Brazil' => '🇧🇷', 'Mexico' => '🇲🇽',
        'United Arab Emirates' => '🇦🇪', 'UAE' => '🇦🇪', 'Saudi Arabia' => '🇸🇦', 'New Zealand' => '🇳🇿',
        'Ireland' => '🇮🇪', 'Sweden' => '🇸🇪', 'Norway' => '🇳🇴', 'Denmark' => '🇩🇰', 'Finland' => '🇫🇮',
        'Poland' => '🇵🇱', 'Belgium' => '🇧🇪', 'Switzerland' => '🇨🇭', 'Austria' => '🇦🇹', 'Portugal' => '🇵🇹'];
    $flag = $flags[trim((string)$order['country'])] ?? '🌐';
    $payBadge = in_array($order['status'], ['paid', 'shipped', 'completed'], true) ? ['已支付', 'st-paid']
        : ($order['status'] === 'refunding' ? ['退款中', 'st-pending']
        : ($order['status'] === 'cancelled' ? ['已作废', 'st-cancelled'] : ['待支付', 'st-pending']));
    $shipBadge = $order['status'] === 'completed' ? ['已完成', 'st-completed']
        : ($order['status'] === 'shipped' ? ['已发货', 'st-shipped']
        : ($order['status'] === 'cancelled' ? ['已作废', 'st-cancelled'] : ['未发货', 'st-pending']));
    $attr = json_decode((string)($order['attribution'] ?? ''), true);
    $touch = is_array($attr) ? ($attr['touch'] ?? $attr) : [];
    $domainSource = $touch['referer'] ?? ($order['utm_source'] ?? '');
    $shipAddrText = trim(implode(', ', array_filter([$order['name'], $order['address'], $order['city'], $order['province'], $order['postcode'], $order['country'], $order['phone']])));
    $billAddrText = trim(implode(', ', array_filter([$billing['name'] ?? '', $billing['address'] ?? '', $billing['city'] ?? '', $billing['province'] ?? '', $billing['postcode'] ?? '', $billing['country'] ?? '', $billing['phone'] ?? ''])));
    $copyBtn = function ($text, $label = '复制') {
        return '<button type="button" class="btn small adm-copy" data-copy="' . e($text) . '">' . $label . '</button>';
    };
    $actions = '';
    if (!in_array($order['status'], ['paid', 'shipped', 'completed', 'cancelled'], true)) {
        $actions .= '<form method="post" class="inline-form">' . csrf_field() . '<input type="hidden" name="id" value="' . $id . '">'
            . '<button class="btn primary" name="action" value="mark_paid">手动支付（标记已付）</button></form> ';
    }
    if ($order['status'] !== 'cancelled') {
        $actions .= '<form method="post" class="inline-form" onsubmit="return confirm(\'确定作废该订单？\')">' . csrf_field()
            . '<input type="hidden" name="id" value="' . $id . '"><button class="btn danger" name="action" value="void">作废订单</button></form> ';
    }
    $actions .= ($prev ? '<a class="btn" href="' . url('admin/order?id=' . $prev['id']) . '">← 上一单</a> ' : '<span class="btn disabled">← 上一单</span> ')
        . ($next ? '<a class="btn" href="' . url('admin/order?id=' . $next['id']) . '">下一单 →</a> ' : '<span class="btn disabled">下一单 →</span> ')
        . '<a class="btn" href="' . url('admin/orders') . '">返回列表</a>';
    adm_header('订单详情' . (!empty($order['is_test']) ? '（测试订单）' : ''), $actions,
        $copyBtn($order['order_no'], '复制订单号'));
    echo '<div class="order-detail-head"><div><strong class="order-no">' . e($order['order_no']) . '</strong> '
        . '<span class="tag st-' . e($order['status']) . '">' . order_status_label($order['status']) . '</span> '
        . '<span class="tag ' . $payBadge[1] . '">' . $payBadge[0] . '</span> '
        . '<span class="tag ' . $shipBadge[1] . '">' . $shipBadge[0] . '</span> '
        . ($abandoned ? '<span class="tag purple">弃单召回</span> ' : '')
        . (!empty($order['is_test']) ? '<span class="tag st-pending">测试订单</span>' : '')
        . '<div class="muted">创建时间 ' . e($order['created_at'] ?: '-') . ' · 支付时间 ' . e($order['paid_at'] ?? '-')
        . ' · 发货时间 ' . e($order['shipped_at'] ?? '-') . '</div></div>'
        . '<div class="order-head-links"><a href="' . url('checkout') . '" target="_blank">结账流程页</a>'
        . (!empty($order['token']) ? '<a href="' . url('order-success?no=' . urlencode($order['order_no']) . '&t=' . urlencode($order['token'])) . '" target="_blank">订单追踪页</a>' : '<span class="muted">订单追踪页 -</span>')
        . '</div></div>';
    echo '<div class="order-detail-grid"><div class="order-detail-main">';
    // 商品与金额
    echo '<section class="adm-box"><h2>商品明细</h2><div class="table-scroll"><table class="adm-table order-items-table">'
        . '<thead><tr><th>商品</th><th class="num">单价 × 数量</th><th class="num">总价</th></tr></thead><tbody>';
    foreach ($items as $i) {
        $img = !empty($i['variant_image']) ? $i['variant_image'] : (!empty($i['product_image']) ? $i['product_image'] : '');
        if (!$img && !empty($i['product_id'])) { try { $img = product_image(['id' => $i['product_id'], 'image' => '']); } catch (Throwable $ex) {} }
        $spu = $i['product_sku'] ?: (!empty($i['product_id']) ? 'SPU-' . $i['product_id'] : '-');
        $sku = $i['variant_sku'] ?: ($i['product_sku'] ?: '-');
        $isGift = (($i['variant_label'] ?? '') === 'Free gift' && (float)$i['price'] == 0);
        echo '<tr' . ($isGift ? ' class="gift-row"' : '') . '><td><div class="order-item-cell">'
            . ($img ? '<img class="order-item-img" width="64" height="64" src="' . e(img_src($img)) . '" alt="">' : '<span class="order-item-noimg">无图</span>')
            . '<div><div class="order-item-title">' . e($i['title']) . ($isGift ? ' ' . gift_badge_html('赠品') : '') . '</div>'
            . '<div class="muted">SPU：' . e($spu) . ' · SKU：' . e($sku) . '</div>'
            . ($i['variant_label'] ? '<div class="muted">规格：' . e($i['variant_label']) . '</div>' : '<div class="muted">规格：-</div>')
            . '</div></div></td>'
            . '<td class="num">' . money($i['price']) . ' × ' . (int)$i['qty'] . '</td>'
            . '<td class="num">' . money($i['price'] * $i['qty']) . '</td></tr>';
    }
    if (!$items) echo '<tr><td colspan="3" class="muted">暂无商品明细</td></tr>';
    $activityDiscount = round((float)$order['discount'] + (float)($order['points_discount'] ?? 0), 2);
    $residual = round((float)$order['subtotal'] - $activityDiscount + (float)$order['shipping_fee']
        + (float)($order['shipping_insurance'] ?? 0) + (float)($order['tip_amount'] ?? 0)
        + (float)($order['tax_amount'] ?? 0) + (float)($order['handling_fee'] ?? 0) - (float)$order['total'], 2);
    echo '</tbody></table></div><dl class="totals order-amounts">'
        . '<dt>商品价格</dt><dd>' . money($order['subtotal']) . '</dd>'
        . '<dt>运费 <details class="ship-detail"><summary>查看明细</summary><span>方式：' . e($order['shipping_method'] ?: '-')
        . ' · 承运商：' . e($order['carrier'] ?? '-') . ' · 运单号：' . e($order['tracking_no'] ?? '-')
        . ((float)($order['shipping_discount'] ?? 0) > 0 ? ' · 运费折扣已含：-' . money($order['shipping_discount']) : '')
        . '</span></details></dt><dd>' . money($order['shipping_fee']) . '</dd>'
        . '<dt>活动优惠' . ($order['coupon_code'] ? '（码 ' . e($order['coupon_code']) . '）' : '')
        . (!empty($order['promo_name']) ? '（' . e($order['promo_name']) . '）' : '') . '</dt><dd>'
        . ($activityDiscount > 0 ? '-' . money($activityDiscount) : '-') . '</dd>'
        . '<dt>运费险</dt><dd>' . ((float)($order['shipping_insurance'] ?? 0) > 0 ? money($order['shipping_insurance']) : '-') . '</dd>'
        . '<dt>小费/捐款</dt><dd>' . ((float)($order['tip_amount'] ?? 0) > 0 ? money($order['tip_amount']) : '-') . '</dd>'
        . '<dt>税费</dt><dd>' . ((float)($order['tax_amount'] ?? 0) > 0 ? money($order['tax_amount']) : '-') . '</dd>'
        . '<dt>手续费</dt><dd>' . ((float)($order['handling_fee'] ?? 0) > 0 ? money($order['handling_fee']) : '-') . '</dd>';
    if (abs($residual) > 0.01) {
        echo '<dt>改价/其他调整</dt><dd>' . ($residual > 0 ? '-' : '+') . money(abs($residual)) . '</dd>';
    }
    echo '<dt class="grand">订单总价</dt><dd class="grand">' . money($order['total']) . '</dd></dl>'
        . '<details class="order-adjust"><summary>订单改价（改总价 / 运费，留记录）</summary>'
        . '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="id" value="' . $id . '">'
        . '<div class="grid3"><label>新总价（留空不改）<input type="number" step="0.01" min="0" name="new_total" placeholder="' . e($order['total']) . '"></label>'
        . '<label>新运费（留空不改）<input type="number" step="0.01" min="0" name="new_shipping" placeholder="' . e($order['shipping_fee']) . '"></label>'
        . '<label>改价备注<input name="adjust_note" placeholder="如 客服补偿运费"></label></div>'
        . '<p class="muted">只改运费时总价按运费差额同步调整；同时填新总价则以新总价为准。每次改价都会记录操作人、原值与新值。</p>'
        . '<p><button class="btn primary" name="action" value="adjust_price">保存改价</button></p></form>';
    if ($adjustments) {
        echo '<table class="adm-table"><thead><tr><th>时间</th><th>项目</th><th class="num">原值</th><th class="num">新值</th><th>操作人</th><th>备注</th></tr></thead><tbody>';
        foreach ($adjustments as $a) {
            echo '<tr><td>' . e($a['created_at']) . '</td><td>' . ($a['kind'] === 'shipping' ? '运费' : '总价') . '</td>'
                . '<td class="num">' . money($a['old_value']) . '</td><td class="num">' . money($a['new_value']) . '</td>'
                . '<td>' . e($a['admin_name'] ?: '-') . '</td><td>' . e($a['note'] ?: '-') . '</td></tr>';
        }
        echo '</tbody></table>';
    } else echo '<p class="muted">暂无改价记录</p>';
    echo '</details></section>';
    // 地址双卡
    $addrCard = function ($title, $addr, $action, $text, $sameNote = '') use ($id, $copyBtn) {
        $h = '<section class="adm-box order-addr-card"><div class="card-head-row"><h2>' . $title . '</h2><span>'
            . $copyBtn($text) . '</span></div>';
        if ($sameNote) $h .= '<p class="muted">' . $sameNote . '</p>';
        $h .= '<p class="order-addr-text">' . e($addr['name'] ?? '-') . '<br>'
            . e(trim(implode(', ', array_filter([$addr['address'] ?? '', $addr['city'] ?? '', $addr['province'] ?? '', $addr['postcode'] ?? '', $addr['country'] ?? ''])))) . '<br>'
            . e($addr['phone'] ?? '-') . '</p>'
            . '<details class="order-edit"><summary>编辑</summary><form method="post" class="adm-form">' . csrf_field()
            . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="action" value="' . $action . '">'
            . '<div class="grid2"><label>姓名<input name="name" value="' . e($addr['name'] ?? '') . '"></label>'
            . '<label>邮箱<input name="email" value="' . e($addr['email'] ?? '') . '"></label></div>'
            . '<div class="grid2"><label>电话<input name="phone" value="' . e($addr['phone'] ?? '') . '"></label>'
            . '<label>国家<input name="country" value="' . e($addr['country'] ?? '') . '"></label></div>'
            . '<label>地址<input name="address" value="' . e($addr['address'] ?? '') . '"></label>'
            . '<div class="grid3"><label>城市<input name="city" value="' . e($addr['city'] ?? '') . '"></label>'
            . '<label>州/省<input name="province" value="' . e($addr['province'] ?? '') . '"></label>'
            . '<label>邮编<input name="postcode" value="' . e($addr['postcode'] ?? '') . '"></label></div>'
            . '<p><button class="btn primary" type="submit">保存' . $title . '</button></p></form></details></section>';
        return $h;
    };
    echo '<div class="order-addr-grid">'
        . $addrCard('收货地址', $order, 'edit_address', $shipAddrText)
        . $addrCard('账单地址', $billing, 'edit_billing', $billAddrText, $billingSame ? '未单独填写账单地址，默认同收货地址' : '')
        . '</div>';
    // 订单备注：顾客备注只读展示，商家备注可编辑
    echo '<section class="adm-box"><h2>订单备注</h2>'
        . '<p><strong>顾客备注：</strong>' . (!empty($order['note']) ? e($order['note']) : '<span class="muted">无</span>') . '</p>'
        . '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="id" value="' . $id . '">'
        . '<label>商家备注（买家不可见）<textarea name="admin_note" rows="2" maxlength="1000" placeholder="如 已联系顾客确认地址">' . e($order['admin_note'] ?? '') . '</textarea></label>'
        . '<p><button class="btn primary" name="action" value="save_notes">保存商家备注</button></p></form></section>';
    // 状态处理（保留原能力）
    echo '<section class="adm-box"><h2>订单处理</h2>'
        . '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="id" value="' . $id . '">'
        . '<label>订单状态<select name="status">';
    foreach (['pending' => '支付中', 'paid' => '待发货', 'shipped' => '已发货', 'completed' => '已完成', 'cancelled' => '已作废', 'refunding' => '支付中（退款）'] as $k => $v) {
        echo '<option value="' . $k . '"' . ($order['status'] === $k ? ' selected' : '') . '>' . $v . '</option>';
    }
    echo '</select></label>'
        . '<div class="grid2"><label>承运商<input name="carrier" value="' . e($order['carrier'] ?? '') . '" placeholder="如 YTO / DHL / USPS"></label>'
        . '<label>物流单号<input name="tracking_no" value="' . e($order['tracking_no'] ?? '') . '" placeholder="发货后填写"></label></div>'
        . '<label>后台备注（买家不可见）<textarea name="admin_note" rows="2">' . e($order['admin_note'] ?? '') . '</textarea></label>'
        . ($order['note'] ? '<p class="muted">买家备注：' . e($order['note']) . '</p>' : '')
        . '<p class="muted">状态改为已付款/已发货时自动记录付款/发货时间并触发 Webhook；改已发货还会发送发货邮件（已配置 SMTP 时）。</p>'
        . '<p><button class="btn primary" type="submit">保存订单</button></p></form></section>';
    echo '</div><aside class="order-detail-side">';
    // 购买人信息
    echo '<section class="adm-box"><h2>购买人信息</h2>'
        . '<p class="buyer-line"><span class="buyer-flag" aria-hidden="true">' . $flag . '</span> ' . e($order['country'] ?: '-')
        . ' · <strong>' . e($order['name'] ?: '-') . '</strong></p>'
        . '<div class="buyer-contact"><span>' . e(adm_mask_email($order['email'])) . '</span>' . $copyBtn(adm_mask_email($order['email'])) . '</div>'
        . '<dl class="kv-list order-kv">'
        . '<dt>其他联系方式</dt><dd>' . e($order['phone'] ? adm_mask_phone($order['phone']) : '-') . '</dd>'
        . '<dt>首次支付</dt><dd>' . e($stats['first_paid'] ?? '-') . '</dd>'
        . '<dt>最后访问</dt><dd>' . e($customer['last_visit_at'] ?? '-') . '</dd>'
        . '<dt>总计付款订单</dt><dd>' . (int)($stats['paid_count'] ?? 0) . '</dd>'
        . '<dt>总计消费金额</dt><dd>' . money($stats['paid_total'] ?? 0) . '</dd>'
        . '<dt>注册顾客</dt><dd>' . ($customer ? '是（' . e($customer['created_at'] ?? '-') . ' 注册）' : '否（游客下单）') . '</dd></dl>';
    if ($customer) {
        echo '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="id" value="' . $id . '">'
            . '<label>顾客标签<input name="customer_tags" value="' . e($customer['tags'] ?? '') . '" placeholder="逗号分隔，如 VIP,复购"></label>'
            . '<label>顾客备注<textarea name="customer_note" rows="2">' . e($customer['note'] ?? '') . '</textarea></label>'
            . '<p><button class="btn" name="action" value="customer_meta">保存标签/备注</button></p></form>';
    } else {
        echo '<dl class="kv-list order-kv"><dt>顾客标签</dt><dd>-</dd><dt>顾客备注</dt><dd>-</dd></dl>';
    }
    echo '</section>';
    // 订单基础信息
    $orderType = !empty($order['is_test']) ? '测试订单' : (($order['source'] ?? '') === 'manual' ? '后台手动建单' : '前台下单');
    $support = trim(setting('contact_email', '') . (setting('contact_phone', '') ? ' · ' . setting('contact_phone') : ''));
    echo '<section class="adm-box"><h2>订单基础信息</h2><dl class="kv-list order-kv">'
        . '<dt>支付方式</dt><dd>' . e($payName) . '</dd>'
        . '<dt>下单类型</dt><dd>' . e($orderType) . '</dd>'
        . '<dt>结账流程</dt><dd>独立站标准结账</dd>'
        . '<dt>域名来源</dt><dd>' . e($domainSource ?: '-') . '</dd>'
        . '<dt>订单来源</dt><dd>' . e($order['source'] ?? '-') . '</dd>'
        . '<dt>客服信息</dt><dd>' . e($support ?: '-') . '</dd></dl>'
        . '<details class="order-edit"><summary>配送方式（可编辑）</summary>'
        . '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="id" value="' . $id . '">'
        . '<label>配送方式<select name="shipping_method">'
        . '<option value="standard"' . ($order['shipping_method'] === 'standard' ? ' selected' : '') . '>Standard shipping</option>'
        . '<option value="express"' . ($order['shipping_method'] === 'express' ? ' selected' : '') . '>Express shipping</option></select></label>'
        . '<label>承运商<input name="carrier" value="' . e($order['carrier'] ?? '') . '"></label>'
        . '<label>物流单号<input name="tracking_no" value="' . e($order['tracking_no'] ?? '') . '"></label>'
        . '<p><button class="btn primary" name="action" value="edit_delivery">保存配送方式</button></p></form></details>'
        . '<p class="muted">当前配送：' . e($order['shipping_method'] ?: '-') . ' · ' . e(trim(($order['carrier'] ?? '') . ' ' . ($order['tracking_no'] ?? '')) ?: '暂无运单') . '</p>'
        . '</section></aside></div>';
    if (function_exists('metafields_admin_fields')) {
        echo '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="id" value="' . $id . '">'
           . '<input type="hidden" name="action" value="metafields">'
           . adm_metafields_section('order', $id)
           . '<p><button class="btn primary" type="submit">保存元字段</button></p></form>';
    }
    echo adm_phrases_html(['name' => $order['name'], 'order_no' => $order['order_no'],
                           'tracking_no' => $order['tracking_no'] ?? '']);
    echo '<script>document.querySelectorAll(".adm-copy").forEach(function(b){b.addEventListener("click",function(){'
        . 'var done=function(){var t=b.textContent;b.textContent="已复制 ✓";setTimeout(function(){b.textContent=t;},1600);};'
        . 'if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(b.dataset.copy).then(done).catch(done);}'
        . 'else{var ta=document.createElement("textarea");ta.value=b.dataset.copy;document.body.appendChild(ta);ta.select();'
        . 'try{document.execCommand("copy");}catch(e){}ta.remove();done();}});});</script>';
    adm_footer();
}

function adm_customers() {
    adm_require_perm('customers');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        adm_guard_action('customers', 'edit', 'admin/customers');
        if (($_POST['action'] ?? '') === 'create') {
            $email = strtolower(trim($_POST['email'] ?? ''));
            $name = trim($_POST['name'] ?? '');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { flash('邮箱格式不正确', 'error'); redirect('admin/customers'); }
            if (db_one("SELECT id FROM customers WHERE email = ?", [$email])) {
                flash('该邮箱已注册，请在列表中打开其详情编辑', 'error');
                redirect('admin/customers?q=' . urlencode($email));
            }
            $password = (string)($_POST['password'] ?? '');
            $generated = false;
            if ($password === '') { $password = bin2hex(random_bytes(5)); $generated = true; }
            if (strlen($password) < 6) { flash('初始密码至少 6 位', 'error'); redirect('admin/customers'); }
            db_exec("INSERT INTO customers (email, password_hash, name, phone, country, city, address, postcode, tags, note, subscribed, group_name, points)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)",
                [$email, password_hash($password, PASSWORD_DEFAULT), $name,
                 trim($_POST['phone'] ?? ''), trim($_POST['country'] ?? ''), trim($_POST['city'] ?? ''),
                 trim($_POST['address'] ?? ''), trim($_POST['postcode'] ?? ''),
                 trim($_POST['tags'] ?? ''), $_POST['note'] ?? '',
                 isset($_POST['subscribed']) ? 1 : 0, trim($_POST['group_name'] ?? '')]);
            global $DB;
            $newId = $DB->lastInsertId();
            $bonus = (int)setting('points_register_bonus', 0);
            if ($bonus > 0 && setting('points_enabled', '1') === '1') {
                award_points($newId, $bonus, 'Register bonus');
            }
            adm_log('顾客', '后台新建顾客 ' . $email);
            flash('顾客已创建：' . $email . ($generated
                ? '；临时密码 ' . $password . '（仅显示这一次，请通过邮箱/私信发给顾客邀请其登录并改密，系统不会自动发邀请邮件）'
                : '；请把初始密码发给顾客邀请其登录（系统不会自动发邀请邮件）'));
            redirect('admin/customer?id=' . $newId);
        }
        redirect('admin/customers');
    }
    $q = trim($_GET['q'] ?? '');
    $group = trim($_GET['group'] ?? '');
    $sub = $_GET['subscribed'] ?? '';
    $conds = []; $params = [];
    if ($q !== '') { $conds[] = '(c.name LIKE ? OR c.email LIKE ? OR c.phone LIKE ?)'; $like = '%' . $q . '%'; $params = array_merge($params, [$like, $like, $like]); }
    if ($group !== '') { $conds[] = 'c.group_name = ?'; $params[] = $group; }
    if ($sub === '1' || $sub === '0') { $conds[] = 'COALESCE(c.subscribed, 0) = ?'; $params[] = (int)$sub; }
    $where = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';
    $customers = db_all("SELECT c.*, COUNT(o.id) AS order_cnt, COALESCE(SUM(o.total),0) AS spent FROM customers c LEFT JOIN orders o ON o.customer_id = c.id $where GROUP BY c.id ORDER BY c.id DESC", $params);
    list($customers, $custPager, $custTotal) = adm_list_page('customers', $customers);
    $groups = db_all("SELECT DISTINCT group_name FROM customers WHERE group_name IS NOT NULL AND group_name != '' ORDER BY group_name");
    adm_header('顾客列表');
    echo '<details class="adm-box create-panel"><summary class="btn primary">+ 新建顾客</summary>'
       . '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="action" value="create">'
       . '<div class="grid3"><label>邮箱（登录账号）<input type="email" name="email" required placeholder="customer@example.com"></label>'
       . '<label>姓名<input name="name"></label>'
       . '<label>初始密码（留空自动生成临时密码）<input type="text" name="password" autocomplete="off" placeholder="至少 6 位"></label></div>'
       . '<div class="grid3"><label>电话<input name="phone"></label>'
       . '<label>分组<input name="group_name" placeholder="如 VIP / 批发" list="customerGroups"><datalist id="customerGroups">';
    foreach ($groups as $g) echo '<option value="' . e($g['group_name']) . '">';
    echo '</datalist></label>'
       . '<label>标签<input name="tags" placeholder="逗号分隔"></label></div>'
       . '<div class="grid3"><label>国家<input name="country"></label><label>城市<input name="city"></label>'
       . '<label>邮编<input name="postcode"></label></div>'
       . '<label>地址<input name="address"></label>'
       . '<label>备注<textarea name="note" rows="2"></textarea></label>'
       . '<label class="check"><input type="checkbox" name="subscribed" value="1"> 订阅营销邮件</label>'
       . '<p class="muted">邀请说明：创建后把邮箱与初始/临时密码通过邮件或私信发给顾客，顾客即可在前台登录并在账户页改密；系统不会自动发送邀请邮件。</p>'
       . '<p><button class="btn primary" type="submit">创建顾客</button></p></form></details>';
    echo '<form class="toolbar wrap" method="get" action="' . url('admin/customers') . '">'
       . '<input type="search" name="q" placeholder="搜索姓名 / 邮箱 / 电话" value="' . e($q) . '">'
       . '<select name="group"><option value="">全部分组</option>';
    foreach ($groups as $g) echo '<option value="' . e($g['group_name']) . '"' . ($group === $g['group_name'] ? ' selected' : '') . '>' . e($g['group_name']) . '</option>';
    echo '</select><select name="subscribed"><option value="">订阅状态不限</option>'
       . '<option value="1"' . ($sub === '1' ? ' selected' : '') . '>已订阅</option>'
       . '<option value="0"' . ($sub === '0' ? ' selected' : '') . '>未订阅</option></select>'
       . '<button class="btn primary" type="submit">搜索</button><a class="btn" href="' . url('admin/customers') . '">重置</a>'
       . '<span class="spacer"></span><span class="muted">共 ' . $custTotal . ' 位顾客'
       . (adm_masking() ? ' · 脱敏显示中' : '') . '</span></form>';
    echo '<section class="adm-box"><div class="table-scroll"><table class="adm-table"><tr><th>姓名</th><th>邮箱</th><th>电话</th><th>分组</th><th>订阅</th><th>等级</th><th class="num">积分</th><th class="num">订单数</th><th class="num">消费总额</th><th>注册时间</th><th></th></tr>';
    foreach ($customers as $c) {
        echo '<tr><td>' . e($c['name'] ?: '-') . '</td><td>' . e(adm_mask_email($c['email'])) . '</td>'
           . '<td>' . e(adm_mask_phone($c['phone'] ?? '')) . '</td>'
           . '<td>' . (!empty($c['group_name']) ? adm_badge($c['group_name']) : '<span class="muted">-</span>') . '</td>'
           . '<td>' . (!empty($c['subscribed']) ? adm_badge('已订阅', 'st-paid') : adm_badge('未订阅')) . '</td>'
           . '<td>' . adm_badge(customer_level((float)$c['spent'])) . '</td><td class="num">' . (int)($c['points'] ?? 0) . '</td>'
           . '<td class="num">' . $c['order_cnt'] . '</td><td class="num">' . money($c['spent']) . '</td><td>' . e(substr($c['created_at'], 0, 16)) . '</td>'
           . '<td class="row-actions"><a href="' . url('admin/customer?id=' . $c['id']) . '">详情</a></td></tr>';
    }
    if (!$customers) echo '<tr><td colspan="11" class="muted">暂无注册顾客（游客也可下单），可点上方「新建顾客」手动添加。</td></tr>';
    echo '</table></div></section>' . $custPager;
    adm_footer();
}

function adm_coupons_v11() {
    adm_require_perm('coupons');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        if ($action === 'add' && trim($_POST['code'] ?? '') !== '') {
            $code = strtoupper(trim($_POST['code']));
            if (db_one("SELECT id FROM coupons WHERE code = ?", [$code])) flash('优惠码已存在', 'error');
            else {
                db_exec("INSERT INTO coupons (code, type, value, min_amount, active, starts_at, expires_at, usage_limit) VALUES (?, ?, ?, ?, 1, ?, ?, ?)",
                    [$code, $_POST['type'] === 'fixed' ? 'fixed' : 'percent',
                     (float)($_POST['value'] ?? 0), (float)($_POST['min_amount'] ?? 0),
                     trim($_POST['starts_at'] ?? '') ?: null, trim($_POST['expires_at'] ?? '') ?: null,
                     (int)($_POST['usage_limit'] ?? 0)]);
                flash('优惠码已添加');
            }
        } elseif ($action === 'toggle') {
            $c = db_one("SELECT active FROM coupons WHERE id = ?", [(int)$_POST['id']]);
            db_exec("UPDATE coupons SET active = ? WHERE id = ?", [$c['active'] ? 0 : 1, (int)$_POST['id']]);
            flash('优惠码状态已更新');
        } elseif ($action === 'delete') {
            db_exec("DELETE FROM coupons WHERE id = ?", [(int)$_POST['id']]);
            flash('优惠码已删除');
        }
        redirect('admin/coupons');
    }
    $coupons = db_all("SELECT * FROM coupons ORDER BY id DESC");
    adm_header('优惠码');
    echo '<section class="adm-box"><form method="post" class="inline-form">' . csrf_field()
       . '<input name="code" placeholder="代码（如 WELCOME10）" required>'
       . '<select name="type"><option value="percent">百分比 %</option><option value="fixed">固定金额</option></select>'
       . '<input name="value" type="number" step="0.01" placeholder="面值" required>'
       . '<input name="min_amount" type="number" step="0.01" value="0" title="最低消费">'
       . '<input name="usage_limit" type="number" value="0" title="使用次数上限（0=不限）" style="width:110px">'
       . '<label>生效 <input type="datetime-local" name="starts_at"></label>'
       . '<label>失效 <input type="datetime-local" name="expires_at"></label>'
       . '<button class="btn primary" name="action" value="add">添加</button></form></section>'
       . '<section class="adm-box"><table class="adm-table"><tr><th>代码</th><th>优惠</th><th>最低消费</th><th>已使用/上限</th><th>有效期</th><th>状态</th><th>操作</th></tr>';
    foreach ($coupons as $c) {
        echo '<tr><td><strong>' . e($c['code']) . '</strong></td>'
           . '<td>' . ($c['type'] === 'percent' ? e($c['value']) . '% off' : money($c['value']) . ' off') . '</td>'
           . '<td>' . money($c['min_amount']) . '</td><td>' . $c['usage_count'] . ' / ' . (!empty($c['usage_limit']) ? $c['usage_limit'] : '不限') . '</td>'
           . '<td class="muted">' . adm_dt($c['starts_at'] ?? null) . ' ~ ' . adm_dt($c['expires_at'] ?? null) . '</td>'
           . '<td>' . ($c['active'] ? '<span class="tag st-paid">启用</span>' : '<span class="tag">停用</span>') . '</td>'
           . '<td class="row-actions"><form method="post">' . csrf_field() . '<input type="hidden" name="id" value="' . $c['id'] . '"><button name="action" value="toggle">' . ($c['active'] ? '停用' : '启用') . '</button></form>'
           . '<form method="post" onsubmit="return confirm(\'删除该优惠码？\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $c['id'] . '"><button class="danger" name="action" value="delete">删除</button></form></td></tr>';
    }
    echo '</table></section>';
    adm_footer();
}

function adm_pages() {
    adm_require_perm('pages');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        if (($_POST['action'] ?? '') === 'add' && trim($_POST['title'] ?? '') !== '') {
            $slug = slugify($_POST['slug'] ?? $_POST['title']);
            if (db_one("SELECT id FROM pages WHERE slug = ?", [$slug])) $slug .= '-' . substr(md5(uniqid('', true)), 0, 4);
            db_exec("INSERT INTO pages (slug, title, body) VALUES (?, ?, '')", [$slug, trim($_POST['title'])]);
            flash('页面已创建');
            redirect('admin/page-edit?slug=' . urlencode($slug));
        } elseif (($_POST['action'] ?? '') === 'delete') {
            $pg = db_one("SELECT id FROM pages WHERE slug = ?", [$_POST['slug'] ?? '']);
            if ($pg) adm_metafields_delete('page', $pg['id']);
            db_exec("DELETE FROM pages WHERE slug = ?", [$_POST['slug'] ?? '']);
            flash('页面已删除');
        } elseif (($_POST['action'] ?? '') === 'bulk_delete') {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
            if (!$ids) { flash('请先勾选要删除的页面', 'error'); redirect('admin/pages'); }
            foreach ($ids as $pid) {
                adm_metafields_delete('page', $pid);
                db_exec("DELETE FROM pages WHERE id = ?", [$pid]);
            }
            adm_log('自定义页面', '批量删除 ' . count($ids) . ' 个页面');
            flash('已批量删除 ' . count($ids) . ' 个页面');
        }
        redirect('admin/pages');
    }
    $pages = db_all("SELECT * FROM pages ORDER BY id ASC");
    adm_header('自定义页面');
    echo '<section class="adm-box"><form method="post" class="inline-form">' . csrf_field()
       . '<input name="title" placeholder="新页面标题" required><input name="slug" placeholder="slug（可选）">'
       . '<button class="btn primary" name="action" value="add">新建页面</button></form></section>'
       . '<form method="post" id="pageBulkForm">' . csrf_field() . '</form>'
       . '<div class="toolbar bulk-bar"><span>已选 <span data-checked-count>0</span> 个页面</span>'
       . '<button class="btn" form="pageBulkForm" name="action" value="bulk_delete" onclick="var n=document.querySelectorAll(\'.bulk-id:checked\').length;return n>0&&confirm(\'确定批量删除所选 \'+n+\' 个页面？删除后不可恢复。\')">批量删除</button>'
       . '<button class="btn" type="button" onclick="document.querySelectorAll(\'.bulk-id,.bulk-all\').forEach(function(c){c.checked=false;c.dispatchEvent(new Event(\'change\',{bubbles:true}));})">取消选择</button></div>'
       . '<section class="adm-box"><div class="table-scroll"><table class="adm-table"><tr><th style="width:40px"><input type="checkbox" class="bulk-all" aria-label="全选页面"></th><th>标题</th><th>链接</th><th>更新时间</th><th>操作</th></tr>';
    foreach ($pages as $pg) {
        echo '<tr><td><input type="checkbox" class="bulk-id" form="pageBulkForm" name="ids[]" value="' . $pg['id'] . '" aria-label="选择页面"></td>'
           . '<td>' . e($pg['title']) . '</td><td class="muted">/page/' . e($pg['slug']) . '</td><td>' . e($pg['updated_at']) . '</td>'
           . '<td class="row-actions"><a href="' . url('admin/page-edit?slug=' . urlencode($pg['slug'])) . '">编辑</a>'
           . '<form method="post" onsubmit="return confirm(\'删除该页面？\')">' . csrf_field() . '<input type="hidden" name="slug" value="' . e($pg['slug']) . '"><button class="danger" name="action" value="delete">删除</button></form></td></tr>';
    }
    echo '</table></div><p class="muted">关于/配送/退货/隐私/条款等政策页在此编辑，前台页脚自动链接。</p></section>';
    adm_footer();
}

function adm_page_edit() {
    adm_require_perm('pages');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        db_exec("UPDATE pages SET title = ?, body = ?, updated_at = CURRENT_TIMESTAMP WHERE slug = ?",
            [trim($_POST['title']), $_POST['body'] ?? '', $_POST['slug']]);
        $pg = db_one("SELECT id FROM pages WHERE slug = ?", [$_POST['slug']]);
        if ($pg) adm_metafields_save('page', $pg['id']);
        flash('页面已保存');
        redirect('admin/pages');
    }
    $page = db_one("SELECT * FROM pages WHERE slug = ?", [$_GET['slug'] ?? '']);
    adm_header('编辑自定义页面');
    if (!$page) { echo '<p>页面不存在</p>'; adm_footer(); return; }
    echo '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="slug" value="' . e($page['slug']) . '">'
       . '<section class="adm-box"><label>标题<input name="title" value="' . e($page['title']) . '"></label>'
       . '<label>正文（空行分段，- 开头为列表）<textarea name="body" rows="14">' . e($page['body']) . '</textarea></label></section>'
       . adm_metafields_section('page', $page['id'])
       . '<p><button class="btn primary" type="submit">保存</button> <a class="btn" href="' . url('admin/pages') . '">返回</a></p></form>';
    adm_footer();
}

function adm_themes_v11() {
    adm_require_perm('themes');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        if ($action === 'activate') {
            $slug = preg_replace('/[^a-z0-9\-]/', '', $_POST['slug'] ?? '');
            if (theme_exists($slug)) { save_setting('active_theme', $slug); flash('主题已切换为：' . $slug . '，前台立即生效'); }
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
        redirect('admin/themes');
    }
    $themes = list_themes();
    $active = setting('active_theme', 'default');
    $allSettings = json_decode(setting('theme_settings', '{}'), true) ?: [];
    adm_header('主题装修');
    echo '<p class="muted">把新主题文件夹放进 <code>themes/</code> 目录即可在此出现并一键切换，规范见 README。</p><div class="theme-grid">';
    foreach ($themes as $t) {
        $isActive = $t['slug'] === $active;
        $color = $t['preview_color'] ?? '#333';
        echo '<section class="adm-box theme-card' . ($isActive ? ' active' : '') . '">'
           . '<div class="theme-swatch" style="background:' . e($color) . '"></div>'
           . '<h2>' . e($t['name']) . ($isActive ? ' <span class="tag st-paid">使用中</span>' : '') . '</h2>'
           . '<p class="muted">' . e($t['description'] ?? '') . '<br>版本 ' . e($t['version'] ?? '1.0') . ' · 作者 ' . e($t['author'] ?? '-') . ' · 目录 themes/' . e($t['slug']) . '</p>';
        if (!$isActive) {
            echo '<form method="post">' . csrf_field() . '<input type="hidden" name="slug" value="' . e($t['slug']) . '">'
               . '<button class="btn primary" name="action" value="activate">启用此主题</button></form>';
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
    echo '</div>';
    adm_footer();
}

function adm_settings_v11() {
    adm_require_perm('set-system');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $keys = ['store_name', 'logo_text', 'currency', 'contact_email', 'announcement',
                 'shipping_fee', 'express_fee', 'free_shipping_threshold',
                 'payment_manual_instructions', 'paypal_email', 'stripe_note',
                 'pixel_meta', 'pixel_google_ads', 'pixel_tiktok', 'pixel_ga4', 'pixel_gtm',
                 'smtp_host', 'smtp_port', 'smtp_user', 'smtp_pass', 'smtp_from',
                 'email_order_subject', 'email_order_body', 'email_ship_subject', 'email_ship_body',
                 'points_per_dollar', 'level_silver', 'level_gold', 'level_vip'];
        foreach ($keys as $k) {
            if (array_key_exists($k, $_POST)) save_setting($k, trim($_POST[$k] ?? ''));
        }
        foreach (['habit_guest_checkout', 'habit_phone_required', 'habit_order_note', 'habit_tip', 'habit_agree_terms'] as $k) {
            save_setting($k, isset($_POST[$k]) ? '1' : '0');
        }
        adm_log('系统设置', '更新系统设置');
        flash('设置已保存');
        $sec = $_POST['section'] ?? 'system';
        redirect('admin/settings' . (in_array($sec, ['shipping', 'payment', 'system'], true) ? '?section=' . $sec : ''));
    }
    $v = function ($k, $d = '') { return e(setting($k, $d)); };
    $section = $_GET['section'] ?? 'system';
    $titles = ['shipping' => '物流设置', 'payment' => '支付设置', 'system' => '系统设置'];
    adm_header($titles[$section] ?? '系统设置');
    echo '<form method="post" class="adm-form">' . csrf_field()
       . '<input type="hidden" name="section" value="' . e($section) . '">'
       . '<section class="adm-box" id="sec-system"><h2>基本信息（系统设置）</h2>'
       . '<div class="grid2"><label>店铺名<input name="store_name" value="' . $v('store_name') . '"></label>'
       . '<label>Logo 文字<input name="logo_text" value="' . $v('logo_text') . '"></label></div>'
       . '<div class="grid2"><label>货币代码（USD/EUR/GBP…）<input name="currency" value="' . $v('currency', 'USD') . '"></label>'
       . '<label>联系邮箱<input name="contact_email" value="' . $v('contact_email') . '"></label></div>'
       . '<label>顶部公告栏文案（留空隐藏）<input name="announcement" value="' . $v('announcement') . '"></label></section>'
       . '<section class="adm-box" id="sec-shipping"><h2>运费（物流设置）</h2>'
       . '<p class="muted">分区运费、重量阶梯与免邮门槛在「店铺设置 → 物流设置」管理；此处为全局兜底值（无分区命中时使用）。</p><div class="grid3">'
       . '<label>标准运费<input type="number" step="0.01" name="shipping_fee" value="' . $v('shipping_fee', '6.90') . '"></label>'
       . '<label>快递运费<input type="number" step="0.01" name="express_fee" value="' . $v('express_fee', '14.90') . '"></label>'
       . '<label>免邮门槛（0=不免邮）<input type="number" step="0.01" name="free_shipping_threshold" value="' . $v('free_shipping_threshold', '75') . '"></label></div>'
       . '<p><a class="btn" href="' . url('admin/shipping') . '">打开物流分区设置</a></p></section>'
       . '<section class="adm-box" id="sec-payment"><h2>支付（支付设置）</h2>'
       . '<p class="muted">支付方式开关、展示名、排序与说明在「店铺设置 → 支付设置」管理。</p>'
       . '<p><a class="btn" href="' . url('admin/payment') . '">打开支付设置</a></p></section>';
    adm_system_extras();
    echo '<p><button class="btn primary" type="submit">保存设置</button></p></form>'
       . '<script>var t=document.getElementById("sec-' . e($section) . '");if(t&&"' . e($section) . '"!=="system"){t.scrollIntoView({block:"start"});t.style.boxShadow="0 0 0 2px #7A5AF8";}</script>';
    adm_footer();
}
