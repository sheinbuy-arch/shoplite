<?php
// ShopLite v1.1 后台新增模块（全部真实功能）

function adm_dt($v) { return $v ? substr($v, 0, 16) : '-'; }
function adm_badge($text, $cls = '') { return '<span class="tag ' . $cls . '">' . e($text) . '</span>'; }
function adm_status_badge($status) { return '<span class="tag st-' . e($status) . '">' . order_status_label($status) . '</span>'; }
function adm_date_range() {
    $from = $_GET['from'] ?? date('Y-m-d', strtotime('-29 days'));
    $to = $_GET['to'] ?? date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = date('Y-m-d', strtotime('-29 days'));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) $to = date('Y-m-d');
    return [$from, $to, date('Y-m-d', strtotime($to . ' +1 day'))];
}
function adm_range_form($action) {
    list($from, $to) = adm_date_range();
    return '<form class="toolbar" method="get" action="' . url($action) . '">'
        . '<label>从 <input type="date" name="from" value="' . e($from) . '"></label>'
        . '<label>到 <input type="date" name="to" value="' . e($to) . '"></label>'
        . '<button class="btn primary" type="submit">查询</button></form>';
}
function adm_bar_rows($rows, $labelKey, $valueKey, $fmt = null) {
    if (!$rows) return '<div class="empty-note">暂无数据</div>';
    $max = 0;
    foreach ($rows as $r) $max = max($max, (float)$r[$valueKey]);
    $max = $max > 0 ? $max : 1;
    $h = '';
    foreach ($rows as $r) {
        $v = (float)$r[$valueKey];
        $h .= '<div class="bar-row"><span class="bar-name" title="' . e($r[$labelKey]) . '">' . e($r[$labelKey]) . '</span>'
            . '<div class="funnel-bar"><i style="width:' . round(safe_div($v, $max) * 100) . '%"></i></div>'
            . '<span class="bar-val">' . ($fmt ? $fmt($v, $r) : e($v)) . '</span></div>';
    }
    return $h;
}
function adm_trend_svg($points, $color = '#6c4cf1') {
    // $points: [['d'=>'m-d','c'=>num],...]
    if (!$points) return '<div class="empty-note">暂无数据</div>';
    $max = max(1, max(array_column($points, 'c')));
    $n = count($points);
    $pts = [];
    foreach ($points as $i => $t) {
        $x = $n > 1 ? 14 + $i * (272 / ($n - 1)) : 150;
        $y = 86 - ($t['c'] / $max) * 66;
        $pts[] = round($x, 1) . ',' . round($y, 1);
    }
    $h = '<svg viewBox="0 0 300 108" style="width:100%;height:auto;display:block">'
        . '<line x1="14" y1="86" x2="286" y2="86" stroke="#e4e7f0"/>'
        . '<polyline points="' . implode(' ', $pts) . '" fill="none" stroke="' . $color . '" stroke-width="2.5" stroke-linejoin="round"/>';
    foreach ($points as $i => $t) {
        if ($n > 14 && $i % ceil($n / 10) !== 0 && $i !== $n - 1) continue;
        $x = $n > 1 ? 14 + $i * (272 / ($n - 1)) : 150;
        $y = 86 - ($t['c'] / $max) * 66;
        $h .= '<circle cx="' . round($x, 1) . '" cy="' . round($y, 1) . '" r="3" fill="#fff" stroke="' . $color . '" stroke-width="2"/>'
            . '<text x="' . round($x, 1) . '" y="102" font-size="9" fill="#909399" text-anchor="middle">' . e($t['d']) . '</text>';
    }
    return $h . '</svg>';
}
function adm_daily_series($sql, $params, $from, $to) {
    $rows = db_all($sql, $params);
    $map = [];
    foreach ($rows as $r) $map[$r['d']] = (float)$r['c'];
    $out = [];
    for ($d = strtotime($from); $d <= strtotime($to); $d += 86400) {
        $key = date('Y-m-d', $d);
        $out[] = ['d' => date('m-d', $d), 'c' => $map[$key] ?? 0];
    }
    return $out;
}

// ================= 弃单 =================
function adm_abandoned() {
    adm_require_perm('abandoned');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $id = (int)($_POST['id'] ?? 0);
        adm_guard_action('abandoned', (($_POST['action'] ?? '') === 'delete') ? 'delete' : 'edit', 'admin/abandoned');
        if (($_POST['action'] ?? '') === 'follow') {
            db_exec("UPDATE abandoned_checkouts SET status = 'followed', updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = 'open'", [$id]);
            adm_log('弃单', '标记跟进弃单 #' . $id);
            flash('已标记为已跟进');
        } elseif (($_POST['action'] ?? '') === 'delete') {
            db_exec("DELETE FROM abandoned_checkouts WHERE id = ?", [$id]);
            flash('弃单记录已删除');
        } elseif (($_POST['action'] ?? '') === 'mark_paid_order') {
            $order = db_one("SELECT * FROM orders WHERE id = ?", [$id]);
            if (!$order) flash('订单不存在', 'error');
            elseif ($order['status'] !== 'pending') flash('订单不是未付款状态', 'error');
            else {
                db_exec("UPDATE orders SET status = 'paid', paid_at = ? WHERE id = ? AND status = 'pending'",
                    [date('Y-m-d H:i:s'), $id]);
                adm_log('订单', '弃单列表标记已付订单 ' . $order['order_no'] . '，移入待处理订单');
                if (function_exists('adm_webhook_safe')) {
                    adm_webhook_safe('order_paid', ['id' => $id, 'order_no' => $order['order_no'], 'status' => 'paid',
                        'total' => (float)$order['total'], 'email' => $order['email']]);
                }
                flash('已标记已付，订单移入待处理订单（待发货）');
            }
        }
        redirect('admin/abandoned' . (!empty($_POST['return_status']) ? '?status=' . urlencode($_POST['return_status']) : ''));
    }
    $status = $_GET['status'] ?? '';
    if (!in_array($status, ['', 'open', 'followed', 'recovered', 'unpaid'], true)) $status = '';
    // 未付款订单（pending）归弃单；已恢复弃单若关联订单仍未付，由未付款订单行代表，避免重复
    $rows = [];
    if ($status !== 'unpaid') {
        $conds = ["NOT (a.status = 'recovered' AND o.status = 'pending')"]; $params = [];
        if ($status) { $conds[] = 'a.status = ?'; $params[] = $status; }
        $rows = db_all("SELECT a.* FROM abandoned_checkouts a LEFT JOIN orders o ON o.id = a.order_id
                        WHERE " . implode(' AND ', $conds) . " ORDER BY a.id DESC", $params);
    }
    $unpaid = [];
    if (in_array($status, ['', 'open', 'unpaid'], true)) {
        $unpaid = db_all("SELECT * FROM orders WHERE status = 'pending' ORDER BY id DESC");
    }
    $counts = [
        '' => (int)db_one("SELECT COUNT(*) c FROM abandoned_checkouts a LEFT JOIN orders o ON o.id = a.order_id
                            WHERE NOT (a.status = 'recovered' AND o.status = 'pending')")['c']
              + (int)db_one("SELECT COUNT(*) c FROM orders WHERE status = 'pending'")['c'],
        'open' => (int)db_one("SELECT COUNT(*) c FROM abandoned_checkouts WHERE status = 'open'")['c']
              + (int)db_one("SELECT COUNT(*) c FROM orders WHERE status = 'pending'")['c'],
        'unpaid' => (int)db_one("SELECT COUNT(*) c FROM orders WHERE status = 'pending'")['c'],
        'followed' => (int)db_one("SELECT COUNT(*) c FROM abandoned_checkouts WHERE status = 'followed'")['c'],
        'recovered' => (int)db_one("SELECT COUNT(*) c FROM abandoned_checkouts a LEFT JOIN orders o ON o.id = a.order_id
                            WHERE a.status = 'recovered' AND NOT (o.status = 'pending')")['c'],
    ];
    $labels = ['open' => '待跟进', 'unpaid' => '未付款订单', 'followed' => '已跟进', 'recovered' => '已恢复下单'];
    adm_header('弃单');
    echo '<div class="filter-tabs">';
    foreach (['' => '全部'] + $labels as $k => $v) {
        echo '<a href="' . url('admin/abandoned' . ($k ? '?status=' . $k : '')) . '"' . ($status === $k ? ' class="on"' : '') . '>'
            . $v . '（' . (int)$counts[$k] . '）</a>';
    }
    echo '</div><section class="adm-box"><p class="muted" style="margin-top:0">规则：未付款在弃单列表，付款了进待处理订单。买家填结账信息未下单生成弃单；已下单未付款的订单也在这里，可召回或手动标记已付，标记后移入待处理订单计侧栏徽章。</p>'
        . '<div class="table-scroll"><table class="adm-table"><tr><th>邮箱/顾客</th><th>购物车/订单</th><th>金额</th><th>来源</th><th>状态</th><th>更新时间</th><th>操作</th></tr>';
    foreach ($unpaid as $o) {
        $items = db_all("SELECT title, variant_label, qty FROM order_items WHERE order_id = ?", [$o['id']]);
        $titles = [];
        foreach ($items as $i) $titles[] = $i['title'] . ($i['variant_label'] ? '（' . $i['variant_label'] . '）' : '') . ' ×' . $i['qty'];
        echo '<tr><td>' . e(adm_mask_email($o['email'])) . ($o['name'] ? '<br><span class="muted">' . e($o['name']) . ($o['country'] ? ' · ' . e($o['country']) : '') . '</span>' : '')
            . (!empty($o['phone']) ? '<br><span class="muted">' . e(adm_mask_phone($o['phone'])) . '</span>' : '') . '</td>'
            . '<td><a href="' . url('admin/order?id=' . $o['id']) . '">' . e($o['order_no']) . '</a><br><span class="muted">' . e(implode('；', $titles)) . '</span></td>'
            . '<td>' . money($o['total']) . '</td>'
            . '<td class="muted">' . e($o['source'] ?? 'storefront') . '</td>'
            . '<td>' . adm_badge('未付款', 'st-pending') . '</td>'
            . '<td>' . adm_dt($o['created_at']) . '</td>'
            . '<td class="row-actions"><a href="' . url('admin/order?id=' . $o['id']) . '">订单详情</a>'
            . '<form method="post">' . csrf_field() . '<input type="hidden" name="id" value="' . $o['id'] . '">'
            . '<input type="hidden" name="return_status" value="' . e($status) . '">'
            . '<button name="action" value="mark_paid_order">标记已付</button></form>'
            . '</td></tr>';
    }
    foreach ($rows as $r) {
        $cart = json_decode($r['cart_json'] ?? '[]', true) ?: [];
        $titles = [];
        foreach ($cart as $i) $titles[] = $i['title'] . ' ×' . $i['qty'];
        $recoverUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://')
            . ($_SERVER['HTTP_HOST'] ?? '') . url('recover?t=' . $r['token']);
        $amount = !empty($r['total']) && (float)$r['total'] > 0 ? $r['total'] : $r['subtotal'];
        echo '<tr><td>' . e(adm_mask_email($r['email'])) . ($r['name'] ? '<br><span class="muted">' . e($r['name']) . ($r['country'] ? ' · ' . e($r['country']) : '') . '</span>' : '')
            . (!empty($r['phone']) ? '<br><span class="muted">' . e(adm_mask_phone($r['phone'])) . '</span>' : '') . '</td>'
            . '<td>' . e(implode('；', $titles)) . '</td><td>' . money($amount) . '</td>'
            . '<td class="muted">' . e(trim(($r['source'] ?? '') . ' ' . ($r['utm_source'] ?? '')) ?: '-') . '</td>'
            . '<td>' . adm_badge($labels[$r['status']] ?? $r['status'], $r['status'] === 'recovered' ? 'st-paid' : ($r['status'] === 'followed' ? 'st-shipped' : 'st-pending')) . '</td>'
            . '<td>' . adm_dt($r['updated_at']) . '</td>'
            . '<td class="row-actions"><a href="' . url('admin/abandoned-detail?id=' . $r['id']) . '">详情</a>'
            . '<button type="button" onclick="navigator.clipboard&&navigator.clipboard.writeText(' . json_encode($recoverUrl) . ');this.textContent=\'已复制\'">复制恢复链接</button>'
            . (adm_masking() ? '' : '<a href="mailto:' . e($r['email']) . '?subject=' . rawurlencode('Your cart is waiting at ' . setting('store_name')) . '&body=' . rawurlencode("Hi,

You left some items in your cart. Pick up where you left off:
" . $recoverUrl) . '">发邮件</a>');
        if ($r['status'] === 'open') {
            echo '<form method="post">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button name="action" value="follow">标记跟进</button></form>';
        }
        if ($r['order_id']) echo '<a href="' . url('admin/order?id=' . $r['order_id']) . '">查看订单</a>';
        echo '<form method="post" onsubmit="return confirm(\'删除该弃单记录？\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button class="danger" name="action" value="delete">删除</button></form>'
            . '</td></tr>';
    }
    if (!$rows && !$unpaid) echo '<tr><td colspan="7" class="muted">暂无弃单</td></tr>';
    echo '</table></div></section>';
    adm_footer();
}

// ================= 弃单详情 =================
function adm_abandoned_detail() {
    adm_require_perm('abandoned');
    $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        adm_guard_action('abandoned', $action === 'delete' ? 'delete' : 'edit', 'admin/abandoned');
        $row = db_one("SELECT * FROM abandoned_checkouts WHERE id = ?", [$id]);
        if (!$row) { flash('弃单不存在', 'error'); redirect('admin/abandoned'); }
        if ($action === 'follow') {
            db_exec("UPDATE abandoned_checkouts SET status = 'followed', updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = 'open'", [$id]);
            adm_log('弃单', '标记跟进弃单 #' . $id);
            flash('已标记为已跟进');
            redirect('admin/abandoned-detail?id=' . $id);
        } elseif ($action === 'delete') {
            db_exec("DELETE FROM abandoned_checkouts WHERE id = ?", [$id]);
            adm_log('弃单', '删除弃单 #' . $id);
            flash('弃单记录已删除');
            redirect('admin/abandoned');
        } elseif ($action === 'convert') {
            // 转订单：防重复（已转/已恢复直接跳订单），事务内复查
            if (!empty($row['order_id'])) {
                flash('该弃单已转为订单，不重复创建');
                redirect('admin/order?id=' . (int)$row['order_id']);
            }
            if ($row['status'] === 'recovered') {
                flash('该弃单已恢复下单，不重复创建订单', 'error');
                redirect('admin/abandoned-detail?id=' . $id);
            }
            $cart = json_decode($row['cart_json'] ?? '[]', true) ?: [];
            if (!$cart) { flash('弃单购物车为空，无法转订单', 'error'); redirect('admin/abandoned-detail?id=' . $id); }
            if (!filter_var($row['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
                flash('弃单邮箱无效，无法转订单', 'error');
                redirect('admin/abandoned-detail?id=' . $id);
            }
            $lines = []; $errors = [];
            foreach ($cart as $i) {
                $pid = (int)($i['product_id'] ?? 0);
                $vid = (int)($i['variant_id'] ?? 0);
                $qty = max(1, (int)($i['qty'] ?? 1));
                $product = $pid ? db_one("SELECT * FROM products WHERE id = ?", [$pid]) : null;
                if (!$product) { $errors[] = '商品已不存在：' . ($i['title'] ?? ('#' . $pid)); continue; }
                $variant = $vid ? db_one("SELECT * FROM variants WHERE id = ? AND product_id = ?", [$vid, $pid]) : null;
                $stock = $variant ? (int)$variant['stock'] : (int)$product['stock'];
                if ($stock < $qty) { $errors[] = '库存不足：' . $product['title'] . '（库存 ' . $stock . '，需 ' . $qty . '）'; continue; }
                $price = isset($i['price']) ? (float)$i['price'] : ($variant ? (float)$variant['price'] : (float)$product['price']);
                $label = $i['variant_label'] ?? ($variant ? trim($variant['option1'] . ($variant['option2'] ? ' / ' . $variant['option2'] : '')) : '');
                $lines[] = ['product' => $product, 'variant' => $variant, 'variant_label' => $label,
                            'price' => $price, 'qty' => $qty];
            }
            if ($errors || !$lines) {
                flash('转订单失败：' . implode('；', $errors ?: ['购物车无可售商品']), 'error');
                redirect('admin/abandoned-detail?id=' . $id);
            }
            $subtotal = 0;
            foreach ($lines as $l) $subtotal += $l['price'] * $l['qty'];
            $subtotal = round($subtotal, 2);
            $discount = round((float)($row['discount'] ?? 0), 2);
            $shippingFee = round((float)($row['shipping_fee'] ?? 0), 2);
            $tax = round((float)($row['tax_amount'] ?? 0), 2);
            $total = !empty($row['total']) && (float)$row['total'] > 0
                ? round((float)$row['total'], 2)
                : round(max(0, $subtotal - $discount) + $shippingFee + $tax, 2);
            $payment = $_POST['payment_method'] ?? '';
            if (!in_array($payment, ['paypal', 'stripe', 'bank'], true)) {
                $payment = in_array($row['payment_method'] ?? '', ['paypal', 'stripe', 'bank'], true)
                    ? $row['payment_method'] : 'bank';
            }
            $shippingMethod = in_array($row['shipping_method'] ?? '', ['standard', 'express'], true)
                ? $row['shipping_method'] : 'standard';
            $customer = db_one("SELECT id FROM customers WHERE email = ?", [strtolower(trim($row['email']))]);
            global $DB;
            $orderId = 0; $orderNo = '';
            try {
                $DB->beginTransaction();
                $fresh = db_one("SELECT * FROM abandoned_checkouts WHERE id = ?", [$id]);
                if (!empty($fresh['order_id']) || $fresh['status'] === 'recovered') {
                    $DB->rollBack();
                    flash('该弃单已转为订单，不重复创建');
                    redirect(!empty($fresh['order_id']) ? 'admin/order?id=' . (int)$fresh['order_id'] : 'admin/abandoned-detail?id=' . $id);
                }
                $orderNo = 'SL' . date('Ymd') . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
                db_exec("INSERT INTO orders (order_no, token, customer_id, email, name, phone, country, province, city, address, postcode,
                         shipping_method, shipping_fee, subtotal, discount, total, payment_method, status, note, admin_note,
                         tax_amount, source, utm_source, utm_campaign, attribution)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', '', ?, ?, 'abandoned', ?, ?, ?)",
                    [$orderNo, bin2hex(random_bytes(16)), $customer['id'] ?? null,
                     trim($row['email']), trim($row['name'] ?? ''), trim($row['phone'] ?? ''),
                     trim($row['country'] ?? ''), trim($row['province'] ?? ''), trim($row['city'] ?? ''),
                     trim($row['address'] ?? ''), trim($row['postcode'] ?? ''),
                     $shippingMethod, $shippingFee, $subtotal, $discount, $total, $payment,
                     '由弃单 #' . $id . ' 转单', $tax,
                     $row['utm_source'] ?? null, $row['utm_campaign'] ?? null,
                     json_encode(['model' => 'last', 'touch' => array_filter([
                         'utm_source' => $row['utm_source'] ?? '', 'utm_campaign' => $row['utm_campaign'] ?? '',
                         'referer' => $row['source'] ?? ''])], JSON_UNESCAPED_UNICODE)]);
                $orderId = $DB->lastInsertId();
                foreach ($lines as $l) {
                    db_exec("INSERT INTO order_items (order_id, product_id, variant_id, title, variant_label, price, qty) VALUES (?, ?, ?, ?, ?, ?, ?)",
                        [$orderId, $l['product']['id'], $l['variant']['id'] ?? null, $l['product']['title'],
                         $l['variant_label'], $l['price'], $l['qty']]);
                    if ($l['variant']) db_exec("UPDATE variants SET stock = stock - ? WHERE id = ?", [$l['qty'], $l['variant']['id']]);
                    else db_exec("UPDATE products SET stock = stock - ? WHERE id = ?", [$l['qty'], $l['product']['id']]);
                }
                db_exec("UPDATE abandoned_checkouts SET status = 'recovered', order_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?",
                    [$orderId, $id]);
                $DB->commit();
            } catch (Throwable $ex) {
                if ($DB->inTransaction()) $DB->rollBack();
                flash('转订单失败：' . $ex->getMessage(), 'error');
                redirect('admin/abandoned-detail?id=' . $id);
            }
            adm_log('弃单', '弃单 #' . $id . ' 转为订单 ' . $orderNo);
            adm_webhook_safe('order_created', ['id' => (int)$orderId, 'order_no' => $orderNo,
                'status' => 'pending', 'total' => $total, 'email' => $row['email'], 'source' => 'abandoned']);
            flash('已转为订单 ' . $orderNo . '（待付款，总计 ' . money($total) . '，已扣库存）');
            redirect('admin/order?id=' . $orderId);
        }
        redirect('admin/abandoned-detail?id=' . $id);
    }
    $r = db_one("SELECT * FROM abandoned_checkouts WHERE id = ?", [$id]);
    if (!$r) { adm_header('弃单详情'); echo '<section class="adm-box"><p>弃单不存在。</p></section>'; adm_footer(); return; }
    $cart = json_decode($r['cart_json'] ?? '[]', true) ?: [];
    $labels = ['open' => '待跟进', 'followed' => '已跟进', 'recovered' => '已恢复下单'];
    $subtotal = (float)($r['subtotal'] ?? 0);
    if ($subtotal <= 0) { foreach ($cart as $i) $subtotal += (float)($i['price'] ?? 0) * (int)($i['qty'] ?? 1); }
    $discount = (float)($r['discount'] ?? 0);
    $shippingFee = (float)($r['shipping_fee'] ?? 0);
    $tax = (float)($r['tax_amount'] ?? 0);
    $total = !empty($r['total']) && (float)$r['total'] > 0 ? (float)$r['total']
        : max(0, $subtotal - $discount) + $shippingFee + $tax;
    $recoverUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://')
        . ($_SERVER['HTTP_HOST'] ?? '') . url('recover?t=' . $r['token']);
    adm_header('弃单详情 #' . $r['id'], '<a class="btn" href="' . url('admin/abandoned') . '">返回弃单列表</a>');
    echo '<p>' . adm_badge($labels[$r['status']] ?? $r['status'],
            $r['status'] === 'recovered' ? 'st-paid' : ($r['status'] === 'followed' ? 'st-shipped' : 'st-pending'))
        . (adm_masking() ? ' <span class="muted">脱敏显示中</span>' : '')
        . ($r['order_id'] ? ' <a href="' . url('admin/order?id=' . $r['order_id']) . '">查看关联订单</a>' : '') . '</p>';
    // 商品 + 金额
    echo '<div class="grid2"><section class="adm-box"><h2>购物车商品</h2>'
        . '<table class="adm-table"><tr><th>商品</th><th>单价</th><th>数量</th><th>小计</th></tr>';
    foreach ($cart as $i) {
        $pid = (int)($i['product_id'] ?? 0);
        echo '<tr><td>' . ($pid ? '<a href="' . url('admin/product-edit?id=' . $pid) . '">' . e($i['title'] ?? ('#' . $pid)) . '</a>' : e($i['title'] ?? '-'))
            . (!empty($i['variant_label']) ? '<br><span class="muted">' . e($i['variant_label']) . '</span>' : '') . '</td>'
            . '<td>' . money($i['price'] ?? 0) . '</td><td>' . (int)($i['qty'] ?? 1) . '</td>'
            . '<td>' . money((float)($i['price'] ?? 0) * (int)($i['qty'] ?? 1)) . '</td></tr>';
    }
    if (!$cart) echo '<tr><td colspan="4" class="muted">购物车为空</td></tr>';
    echo '</table></section><section class="adm-box"><h2>金额</h2><dl class="totals">'
        . '<dt>商品小计</dt><dd>' . money($subtotal) . '</dd>'
        . ($discount > 0 ? '<dt>优惠</dt><dd>-' . money($discount) . '</dd>' : '')
        . '<dt>运费</dt><dd>' . money($shippingFee) . '</dd>'
        . ($tax > 0 ? '<dt>税额</dt><dd>' . money($tax) . '</dd>' : '')
        . '<dt><strong>总计</strong></dt><dd><strong>' . money($total) . '</strong></dd></dl>'
        . '<p class="muted">金额为弃单时快照；转订单时按此金额建单（无快照总计时按小计-优惠+运费+税计算）。</p></section></div>';
    // 顾客收货 + 账单
    $billing = json_decode((string)($r['billing_json'] ?? ''), true);
    echo '<div class="grid2"><section class="adm-box"><h2>顾客与收货地址</h2><dl class="totals kv-list">'
        . '<dt>姓名</dt><dd>' . e($r['name'] ?: '-') . '</dd>'
        . '<dt>邮箱</dt><dd>' . e(adm_mask_email($r['email'])) . '</dd>'
        . '<dt>电话</dt><dd>' . e(adm_mask_phone($r['phone'] ?? '') ?: '-') . '</dd>'
        . '<dt>收货地址</dt><dd>' . e(trim(($r['address'] ?? '') . ', ' . ($r['city'] ?? '') . ' ' . ($r['province'] ?? '')
            . ' ' . ($r['postcode'] ?? '') . ', ' . ($r['country'] ?? ''), ', ') ?: '-') . '</dd></dl></section>'
        . '<section class="adm-box"><h2>账单信息</h2>';
    if (is_array($billing) && $billing) {
        echo '<dl class="totals kv-list">';
        $flat = [];
        $walk = function ($arr, $prefix) use (&$walk, &$flat) {
            foreach ($arr as $k => $v) {
                if (is_array($v)) $walk($v, $prefix . $k . '.');
                else $flat[$prefix . $k] = $v;
            }
        };
        $walk($billing, '');
        foreach ($flat as $k => $v) {
            $val = (string)$v;
            if (stripos($k, 'email') !== false) $val = adm_mask_email($val);
            if (stripos($k, 'phone') !== false || stripos($k, 'tel') !== false) $val = adm_mask_phone($val);
            echo '<dt>' . e($k) . '</dt><dd>' . e($val) . '</dd>';
        }
        echo '</dl>';
    } else {
        echo '<p class="muted">未填写单独账单地址（默认同收货地址）。</p>';
    }
    echo '</section></div>';
    // 支付配送 + 来源
    $payLabels = ['paypal' => 'PayPal', 'stripe' => 'Stripe', 'bank' => '银行转账'];
    echo '<div class="grid2"><section class="adm-box"><h2>支付与配送</h2><dl class="totals kv-list">'
        . '<dt>支付方式</dt><dd>' . e($payLabels[$r['payment_method'] ?? ''] ?? ($r['payment_method'] ?: '未选择')) . '</dd>'
        . '<dt>配送方式</dt><dd>' . e(($r['shipping_method'] ?? '') === 'express' ? '快递' : (($r['shipping_method'] ?? '') === 'standard' ? '标准' : ($r['shipping_method'] ?: '未选择'))) . '</dd>'
        . '<dt>恢复链接</dt><dd><input readonly value="' . e($recoverUrl) . '" onclick="this.select()" style="width:100%"></dd></dl>'
        . '<p><button type="button" class="btn" onclick="navigator.clipboard&&navigator.clipboard.writeText(' . json_encode($recoverUrl) . ');this.textContent=\'已复制\'">复制恢复链接</button></p></section>'
        . '<section class="adm-box"><h2>来源 / UTM / 设备</h2><dl class="totals kv-list">'
        . '<dt>来源</dt><dd>' . e($r['source'] ?: '-') . '</dd>'
        . '<dt>UTM 来源</dt><dd>' . e($r['utm_source'] ?: '-') . '</dd>'
        . '<dt>UTM 活动</dt><dd>' . e($r['utm_campaign'] ?: '-') . '</dd>'
        . '<dt>IP</dt><dd>' . e($r['ip'] ?: '-') . '</dd>'
        . '<dt>设备</dt><dd>' . e($r['device'] ?: '-') . '</dd></dl></section></div>';
    // 时间线 + 操作
    echo '<div class="grid2"><section class="adm-box"><h2>时间线</h2><ul class="timeline">'
        . '<li><strong>' . e($r['created_at']) . '</strong> 买家填写结账信息后未下单，生成弃单</li>'
        . '<li><strong>' . e($r['updated_at']) . '</strong> 最近更新（状态：' . e($labels[$r['status']] ?? $r['status']) . '）</li>'
        . ($r['order_id'] ? '<li>已恢复/转为 <a href="' . url('admin/order?id=' . $r['order_id']) . '">订单 #' . (int)$r['order_id'] . '</a></li>' : '')
        . '</ul></section>'
        . '<section class="adm-box"><h2>操作</h2>';
    if ($r['status'] === 'open') {
        echo '<form method="post" style="display:inline">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '">'
            . '<button class="btn" name="action" value="follow">标记跟进</button></form> ';
    }
    if (!$r['order_id'] && $r['status'] !== 'recovered') {
        $defPay = in_array($r['payment_method'] ?? '', ['paypal', 'stripe', 'bank'], true) ? $r['payment_method'] : 'bank';
        echo '<form method="post" class="adm-form" onsubmit="return confirm(\'把该弃单转为待付款订单并扣库存？\')">'
            . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '">'
            . '<label>支付方式<select name="payment_method">'
            . '<option value="bank"' . ($defPay === 'bank' ? ' selected' : '') . '>银行转账</option>'
            . '<option value="paypal"' . ($defPay === 'paypal' ? ' selected' : '') . '>PayPal</option>'
            . '<option value="stripe"' . ($defPay === 'stripe' ? ' selected' : '') . '>Stripe</option></select></label>'
            . '<p><button class="btn primary" name="action" value="convert">转为订单</button></p>'
            . '<p class="muted">转单后状态为待付款、扣库存、弃单标记已恢复；重复点击不会重复建单。</p></form>';
    } elseif ($r['order_id']) {
        echo '<p>已转为订单，<a href="' . url('admin/order?id=' . $r['order_id']) . '">打开订单详情</a>处理付款/发货。</p>';
    }
    echo '<form method="post" onsubmit="return confirm(\'删除该弃单记录？\')">' . csrf_field()
        . '<input type="hidden" name="id" value="' . $r['id'] . '"><button class="btn danger" name="action" value="delete">删除弃单</button></form>'
        . '</section></div>';
    adm_footer();
}

// ================= 专辑 =================
function adm_collections() {
    adm_require_perm('collections');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        $id = (int)($_POST['id'] ?? 0);
        adm_guard_action('collections', in_array($action, ['delete', 'bulk_delete'], true) ? 'delete' : 'edit', 'admin/collections');
        if ($action === 'bulk_delete') {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
            if (!$ids) { flash('请先勾选要删除的专辑', 'error'); redirect('admin/collections'); }
            foreach ($ids as $cid) {
                db_exec("DELETE FROM collection_products WHERE collection_id = ?", [$cid]);
                adm_metafields_delete('collection', $cid);
                db_exec("DELETE FROM collections WHERE id = ?", [$cid]);
            }
            adm_log('商品专辑', '批量删除 ' . count($ids) . ' 个专辑');
            flash('已批量删除 ' . count($ids) . ' 个专辑（商品本身未删除，仅解除专辑关联）');
            redirect('admin/collections');
        }
        if ($action === 'delete') {
            db_exec("DELETE FROM collection_products WHERE collection_id = ?", [$id]);
            adm_metafields_delete('collection', $id);
            db_exec("DELETE FROM collections WHERE id = ?", [$id]);
            adm_log('商品专辑', '删除专辑 #' . $id);
            flash('专辑已删除');
            redirect('admin/collections');
        }
        $title = trim($_POST['title'] ?? '');
        if ($title === '') { flash('专辑标题不能为空', 'error'); redirect('admin/collections'); }
        $slug = slugify($_POST['slug'] ?? $title);
        $exists = db_one("SELECT id FROM collections WHERE slug = ? AND id != ?", [$slug, $id]);
        if ($exists) $slug .= '-' . substr(md5(uniqid('', true)), 0, 4);
        $data = [$title, $slug, $_POST['description'] ?? '', trim($_POST['image'] ?? ''),
                 ($_POST['mode'] ?? 'manual') === 'auto' ? 'auto' : 'manual',
                 trim($_POST['rule_type'] ?? ''), trim($_POST['rule_value'] ?? ''),
                 (int)($_POST['sort_order'] ?? 0), ($_POST['status'] ?? 'active') === 'draft' ? 'draft' : 'active',
                 trim($_POST['seo_title'] ?? ''), trim($_POST['seo_desc'] ?? '')];
        if ($id) {
            db_exec("UPDATE collections SET title=?, slug=?, description=?, image=?, mode=?, rule_type=?, rule_value=?, sort_order=?, status=?, seo_title=?, seo_desc=? WHERE id=?",
                array_merge($data, [$id]));
        } else {
            db_exec("INSERT INTO collections (title, slug, description, image, mode, rule_type, rule_value, sort_order, status, seo_title, seo_desc)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)", $data);
            global $DB;
            $id = $DB->lastInsertId();
        }
        // 手动选品
        db_exec("DELETE FROM collection_products WHERE collection_id = ?", [$id]);
        $sort = 0;
        foreach (($_POST['product_ids'] ?? []) as $pid) {
            db_exec("INSERT INTO collection_products (collection_id, product_id, sort) VALUES (?, ?, ?)", [$id, (int)$pid, $sort++]);
        }
        adm_metafields_save('collection', $id);
        adm_log('商品专辑', '保存专辑 ' . $title);
        flash('专辑已保存，前台 /collections/' . $slug . ' 可访问');
        redirect('admin/collections?edit=' . $id);
    }
    $editId = (int)($_GET['edit'] ?? 0);
    $edit = $editId ? db_one("SELECT * FROM collections WHERE id = ?", [$editId]) : null;
    $rows = db_all("SELECT * FROM collections ORDER BY sort_order ASC, id ASC");
    $products = db_all("SELECT id, title, price, status, image FROM products ORDER BY id ASC");
    $selected = $edit ? array_column(db_all("SELECT product_id FROM collection_products WHERE collection_id = ?", [$edit['id']]), 'product_id') : [];
    adm_header('商品专辑', '<a class="btn primary" href="' . url('admin/collections') . '">+ 新建专辑</a>');
    echo '<form method="post" id="colBulkForm">' . csrf_field() . '</form>'
        . '<div class="toolbar bulk-bar"><span>已选 <span data-checked-count>0</span> 个专辑</span>'
        . '<button class="btn" form="colBulkForm" name="action" value="bulk_delete" onclick="var n=document.querySelectorAll(\'.bulk-id:checked\').length;return n>0&&confirm(\'确定批量删除所选 \'+n+\' 个专辑？商品本身不会删除，只解除专辑关联。\')">批量删除</button>'
        . '<button class="btn" type="button" onclick="document.querySelectorAll(\'.bulk-id,.bulk-all\').forEach(function(c){c.checked=false;c.dispatchEvent(new Event(\'change\',{bubbles:true}));})">取消选择</button></div>'
        . '<section class="adm-box"><div class="table-scroll"><table class="adm-table"><tr><th style="width:40px"><input type="checkbox" class="bulk-all" aria-label="全选专辑"></th><th>专辑</th><th>方式</th><th>商品数</th><th>状态</th><th>前台链接</th><th>操作</th></tr>';
    foreach ($rows as $r) {
        $cnt = count(collection_products($r));
        echo '<tr><td><input type="checkbox" class="bulk-id" form="colBulkForm" name="ids[]" value="' . $r['id'] . '" aria-label="选择专辑"></td>'
            . '<td><strong>' . e($r['title']) . '</strong><br><span class="muted">/collections/' . e($r['slug']) . '</span></td>'
            . '<td>' . ($r['mode'] === 'auto' ? '自动（' . e($r['rule_type']) . ': ' . e($r['rule_value']) . '）' : '手动选品') . '</td>'
            . '<td>' . $cnt . '</td>'
            . '<td>' . ($r['status'] === 'active' ? adm_badge('上架', 'st-paid') : adm_badge('草稿')) . '</td>'
            . '<td><a href="' . url('collections/' . $r['slug']) . '" target="_blank">打开</a></td>'
            . '<td class="row-actions"><a href="' . url('admin/collections?edit=' . $r['id']) . '">编辑</a>'
            . '<form method="post" onsubmit="return confirm(\'删除该专辑？\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button class="danger" name="action" value="delete">删除</button></form></td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="7" class="muted">暂无专辑</td></tr>';
    echo '</table></div></section>';
    $c = $edit ?: ['title' => '', 'slug' => '', 'description' => '', 'image' => '', 'mode' => 'manual',
                   'rule_type' => 'category', 'rule_value' => '', 'sort_order' => 0, 'status' => 'active',
                   'seo_title' => '', 'seo_desc' => '', 'id' => 0];
    echo '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$c['id'] . '">'
        . '<section class="adm-box"><h2>' . ($edit ? '编辑专辑' : '新建专辑') . '</h2>'
        . '<div class="grid2"><label>标题<input name="title" value="' . e($c['title']) . '" required></label>'
        . '<label>slug<input name="slug" value="' . e($c['slug']) . '" placeholder="留空自动生成"></label></div>'
        . '<label>描述<textarea name="description" rows="2">' . e($c['description']) . '</textarea></label>'
        . '<div class="grid3">' . adm_image_picker('image', $c['image'] ?? '', '封面图')
        . '<label>排序<input type="number" name="sort_order" value="' . e($c['sort_order']) . '"></label>'
        . '<label>状态<select name="status"><option value="active"' . ($c['status'] === 'active' ? ' selected' : '') . '>上架</option><option value="draft"' . ($c['status'] === 'draft' ? ' selected' : '') . '>草稿</option></select></label></div>'
        . '<div class="grid3"><label>选品方式<select name="mode" id="colMode"><option value="manual"' . ($c['mode'] === 'manual' ? ' selected' : '') . '>手动选品</option><option value="auto"' . ($c['mode'] === 'auto' ? ' selected' : '') . '>自动规则</option></select></label>'
        . '<label>自动规则类型<select name="rule_type">'
        . '<option value="category"' . ($c['rule_type'] === 'category' ? ' selected' : '') . '>按分类 slug</option>'
        . '<option value="tag"' . ($c['rule_type'] === 'tag' ? ' selected' : '') . '>按标签 slug</option>'
        . '<option value="price_max"' . ($c['rule_type'] === 'price_max' ? ' selected' : '') . '>价格 ≤</option>'
        . '<option value="price_min"' . ($c['rule_type'] === 'price_min' ? ' selected' : '') . '>价格 ≥</option>'
        . '<option value="featured"' . ($c['rule_type'] === 'featured' ? ' selected' : '') . '>首页精选</option></select></label>'
        . '<label>规则值<input name="rule_value" value="' . e($c['rule_value'] ?? '') . '" placeholder="分类/标签 slug 或价格"></label></div>'
        . '<label>手动选品（自动规则时忽略）</label>'
        . '<input type="search" placeholder="搜索商品…" data-check-filter style="margin-bottom:8px">'
        . '<div class="check-grid check-grid-scroll" data-check-grid>';
    foreach ($products as $p) {
        echo '<label class="check"><input type="checkbox" name="product_ids[]" value="' . $p['id'] . '"'
            . (in_array($p['id'], $selected) ? ' checked' : '') . '><img src="' . e(img_src(product_image($p))) . '" alt="" loading="lazy">'
            . e($p['title']) . '（' . money($p['price']) . '）</label>';
    }
    echo '</div><div class="grid2"><label>SEO 标题<input name="seo_title" value="' . e($c['seo_title'] ?? '') . '"></label>'
        . '<label>SEO 描述<input name="seo_desc" value="' . e($c['seo_desc'] ?? '') . '"></label></div></section>'
        . adm_metafields_section('collection', (int)$c['id'])
        . '<p><button class="btn primary" type="submit">保存专辑</button></p></form>';
    adm_footer();
}

// ================= 标签 =================
function adm_tags() {
    adm_require_perm('tags');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        adm_guard_action('tags', in_array($action, ['delete', 'bulk_delete'], true) ? 'delete' : 'edit', 'admin/tags');
        if ($action === 'add' && trim($_POST['name'] ?? '') !== '') {
            $slug = slugify($_POST['name']);
            if (!db_one("SELECT id FROM tags WHERE slug = ?", [$slug])) {
                db_exec("INSERT INTO tags (name, slug, color) VALUES (?, ?, ?)",
                    [trim($_POST['name']), $slug, adm_valid_color($_POST['color'] ?? '')]);
                flash('标签已添加');
            } else flash('标签已存在', 'error');
        } elseif ($action === 'rename') {
            db_exec("UPDATE tags SET name = ?, color = ? WHERE id = ?",
                [trim($_POST['name']), adm_valid_color($_POST['color'] ?? ''), (int)$_POST['id']]);
            flash('标签已更新');
        } elseif ($action === 'delete') {
            db_exec("DELETE FROM product_tags WHERE tag_id = ?", [(int)$_POST['id']]);
            db_exec("DELETE FROM tags WHERE id = ?", [(int)$_POST['id']]);
            flash('标签已删除');
        } elseif ($action === 'bulk_delete') {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
            if (!$ids) { flash('请先勾选要删除的标签', 'error'); redirect('admin/tags'); }
            foreach ($ids as $tid) {
                db_exec("DELETE FROM product_tags WHERE tag_id = ?", [$tid]);
                db_exec("DELETE FROM tags WHERE id = ?", [$tid]);
            }
            adm_log('商品标签', '批量删除 ' . count($ids) . ' 个标签');
            flash('已批量删除 ' . count($ids) . ' 个标签（商品本身未删除）');
        }
        redirect('admin/tags');
    }
    $rows = db_all("SELECT t.*, COUNT(pt.id) AS cnt FROM tags t LEFT JOIN product_tags pt ON pt.tag_id = t.id GROUP BY t.id ORDER BY cnt DESC, t.name");
    adm_header('商品标签');
    echo '<section class="adm-box"><form method="post" class="inline-form js-tag-row">' . csrf_field()
        . adm_tag_chip('标签预览', '#6c4cf1', 'js-tag-preview')
        . '<input name="name" class="js-tag-name" placeholder="新标签名（如 summer-sale）" required>'
        . '<span class="color-row"><input type="color" class="js-tag-color-picker" value="#6c4cf1">'
        . '<input name="color" class="js-tag-color-text" value="#6c4cf1" style="width:90px" title="标签颜色"></span>'
        . '<button class="btn primary" name="action" value="add">添加标签</button></form>'
        . '<p class="muted">改名称/颜色时左侧徽章实时预览，点添加/保存后生效，前台商品卡与详情页标签使用同一自定义颜色。商品编辑页也可直接填写标签（逗号分隔），新标签自动创建。前台商品列表可按标签筛选：/products?tag=slug。</p></section>'
        . '<form method="post" id="tagBulkForm">' . csrf_field() . '</form>'
        . '<div class="toolbar bulk-bar"><span>已选 <span data-checked-count>0</span> 个标签</span>'
        . '<button class="btn" form="tagBulkForm" name="action" value="bulk_delete" onclick="var n=document.querySelectorAll(\'.bulk-id:checked\').length;return n>0&&confirm(\'确定批量删除所选 \'+n+\' 个标签？商品本身不会删除。\')">批量删除</button>'
        . '<button class="btn" type="button" onclick="document.querySelectorAll(\'.bulk-id,.bulk-all\').forEach(function(c){c.checked=false;c.dispatchEvent(new Event(\'change\',{bubbles:true}));})">取消选择</button></div>'
        . '<section class="adm-box"><div class="table-scroll"><table class="adm-table"><tr><th style="width:40px"><input type="checkbox" class="bulk-all" aria-label="全选标签"></th><th>标签</th><th>颜色</th><th>slug</th><th>商品数</th><th>前台筛选</th><th>操作</th></tr>';
    foreach ($rows as $r) {
        $color = adm_valid_color($r['color'] ?? '');
        echo '<tr class="js-tag-row"><td><input type="checkbox" class="bulk-id" form="tagBulkForm" name="ids[]" value="' . $r['id'] . '" aria-label="选择标签"></td>'
            . '<td><form method="post" class="inline-form">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '">'
            . adm_tag_chip($r['name'], $color, 'js-tag-preview') . ' <input name="name" class="js-tag-name" value="' . e($r['name']) . '"></td>'
            . '<td><span class="color-row"><input type="color" class="js-tag-color-picker" value="' . $color . '">'
            . '<input name="color" class="js-tag-color-text" value="' . $color . '" style="width:90px"></span></td>'
            . '<td>' . e($r['slug']) . '</td><td>' . $r['cnt'] . '</td>'
            . '<td><a href="' . url('products?tag=' . urlencode($r['slug'])) . '" target="_blank">查看</a></td>'
            . '<td class="row-actions"><button name="action" value="rename">保存</button></form>'
            . '<form method="post" onsubmit="return confirm(\'删除该标签？\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button class="danger" name="action" value="delete">删除</button></form></td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="7" class="muted">暂无标签</td></tr>';
    echo '</table></div></section>';
    // 标签徽章实时预览：改名/改色（取色器或手填 hex）即时变色变字，保存后刷新仍生效
    echo <<<'TAGJS'
<script>(function(){
document.querySelectorAll(".js-tag-row").forEach(function(row){
var chip=row.querySelector(".js-tag-preview"),name=row.querySelector(".js-tag-name"),
picker=row.querySelector(".js-tag-color-picker"),text=row.querySelector(".js-tag-color-text");
if(!chip||!name||!picker||!text)return;
var fallback=chip.textContent;
var applyColor=function(c){
if(!/^#[0-9a-fA-F]{6}$/.test(c))return;
c=c.toLowerCase();picker.value=c;text.value=c;
chip.style.background=c;chip.style.borderColor=c;
var r=parseInt(c.substr(1,2),16),g=parseInt(c.substr(3,2),16),b=parseInt(c.substr(5,2),16);
chip.style.color=(0.299*r+0.587*g+0.114*b)>160?"#303133":"#ffffff";};
name.addEventListener("input",function(){
chip.textContent=name.value.trim()!==""?name.value:fallback;});
picker.addEventListener("input",function(){applyColor(picker.value);});
text.addEventListener("input",function(){applyColor(text.value.trim());});
});})();
</script>
TAGJS;
    adm_footer();
}

// ================= 评论 =================
function adm_reviews() {
    adm_require_perm('reviews');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $id = (int)($_POST['id'] ?? 0);
        $action = $_POST['action'] ?? '';
        adm_guard_action('reviews', $action === 'delete' ? 'delete' : 'edit', 'admin/reviews');
        if (in_array($action, ['approve', 'reject'], true)) {
            $old = db_one("SELECT * FROM reviews WHERE id = ?", [$id]);
            $newStatus = $action === 'approve' ? 'approved' : 'rejected';
            db_exec("UPDATE reviews SET status = ? WHERE id = ?", [$newStatus, $id]);
            // 批准发分：仅首次转 approved 时发，points_log 原因标记防重复
            $bonusMsg = '';
            if ($action === 'approve' && $old && $old['status'] !== 'approved') {
                $bonus = (int)setting('points_review_bonus', 0);
                if ($bonus > 0 && setting('points_enabled', '1') === '1') {
                    $customerId = (int)($old['customer_id'] ?? 0);
                    if (!$customerId && !empty($old['email'])) {
                        $cust = db_one("SELECT id FROM customers WHERE email = ?", [strtolower(trim($old['email']))]);
                        $customerId = $cust ? (int)$cust['id'] : 0;
                    }
                    $reason = 'Review #' . $id . ' bonus';
                    if ($customerId && !db_one("SELECT id FROM points_log WHERE customer_id = ? AND reason = ?", [$customerId, $reason])) {
                        award_points($customerId, $bonus, $reason);
                        $expiryDays = (int)setting('points_expiry_days', 0);
                        if ($expiryDays > 0) {
                            try {
                                db_exec("UPDATE points_log SET expires_at = ? WHERE customer_id = ? AND reason = ?",
                                    [date('Y-m-d H:i:s', strtotime('+' . $expiryDays . ' days')), $customerId, $reason]);
                            } catch (Throwable $ex) {}
                        }
                        $bonusMsg = '，已发放评论积分 ' . $bonus;
                    } elseif (!$customerId) {
                        $bonusMsg = '（评论者非注册顾客，未发积分）';
                    }
                }
            }
            adm_log('商品评论', ($action === 'approve' ? '通过' : '拒绝') . '评论 #' . $id . $bonusMsg);
            flash('评论状态已更新' . $bonusMsg);
        } elseif ($action === 'reply') {
            db_exec("UPDATE reviews SET reply = ? WHERE id = ?", [trim($_POST['reply'] ?? ''), $id]);
            flash('回复已保存，前台评论下方展示');
        } elseif ($action === 'delete') {
            db_exec("DELETE FROM reviews WHERE id = ?", [$id]);
            flash('评论已删除');
        }
        redirect('admin/reviews' . (($_GET['status'] ?? '') ? '?status=' . $_GET['status'] : ''));
    }
    $status = $_GET['status'] ?? '';
    $conds = []; $params = [];
    if ($status) { $conds[] = 'r.status = ?'; $params[] = $status; }
    $where = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';
    $rows = db_all("SELECT r.*, p.title AS product_title, p.slug AS product_slug FROM reviews r
                    LEFT JOIN products p ON p.id = r.product_id $where ORDER BY r.id DESC", $params);
    $labels = ['pending' => '待审核', 'approved' => '已通过', 'rejected' => '已拒绝'];
    adm_header('商品评论', '<a class="btn" href="' . url('admin/review-settings') . '">评论设置</a>');
    echo '<div class="filter-tabs">';
    foreach (['' => '全部'] + $labels as $k => $v) {
        echo '<a href="' . url('admin/reviews' . ($k ? '?status=' . $k : '')) . '"' . ($status === $k ? ' class="on"' : '') . '>' . $v . '</a>';
    }
    echo '</div><section class="adm-box"><div class="table-scroll"><table class="adm-table"><tr><th>商品</th><th>顾客</th><th>评分</th><th>内容</th><th>状态</th><th>时间</th><th>操作</th></tr>';
    foreach ($rows as $r) {
        // 评论图片：JSON 数组或逗号/换行分隔 URL
        $imgs = [];
        $rawImgs = trim((string)($r['images'] ?? ''));
        if ($rawImgs !== '') {
            $decoded = json_decode($rawImgs, true);
            $imgs = is_array($decoded) ? $decoded : preg_split('/[\r\n,]+/', $rawImgs);
            $imgs = array_filter(array_map('trim', $imgs));
        }
        $imgHtml = '';
        if ($imgs) {
            $imgHtml = '<div class="review-images">';
            foreach ($imgs as $img) {
                $imgHtml .= '<a href="' . e(img_src($img)) . '" target="_blank"><img src="' . e(img_src($img)) . '" alt="评论图片"></a>';
            }
            $imgHtml .= '</div>';
        }
        echo '<tr><td><a href="' . url('product/' . $r['product_slug']) . '" target="_blank">' . e($r['product_title']) . '</a></td>'
            . '<td>' . e($r['name']) . ($r['email'] ? '<br><span class="muted">' . e(adm_mask_email($r['email'])) . '</span>' : '') . '</td>'
            . '<td><span class="stars">' . stars_html($r['rating']) . '</span> ' . (int)$r['rating'] . '</td>'
            . '<td>' . e($r['content']) . $imgHtml
            . '<form method="post" class="inline-form" style="margin-top:6px">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '">'
            . '<input name="reply" placeholder="商家回复" value="' . e($r['reply'] ?? '') . '"><button name="action" value="reply">回复</button></form></td>'
            . '<td>' . adm_badge($labels[$r['status']] ?? $r['status'], $r['status'] === 'approved' ? 'st-paid' : ($r['status'] === 'pending' ? 'st-pending' : 'st-cancelled')) . '</td>'
            . '<td>' . adm_dt($r['created_at']) . '</td>'
            . '<td class="row-actions">'
            . '<form method="post">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button name="action" value="approve">通过</button></form>'
            . '<form method="post">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button name="action" value="reject">拒绝</button></form>'
            . '<form method="post" onsubmit="return confirm(\'删除该评论？\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button class="danger" name="action" value="delete">删除</button></form>'
            . '</td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="7" class="muted">暂无评论。买家在商品页提交后会出现在这里待审核。</td></tr>';
    echo '</table></div></section>';
    adm_footer();
}

// ================= 收藏 =================
function adm_favorites() {
    adm_require_perm('favorites');
    $rows = db_all("SELECT p.id, p.title, p.slug, p.price, COUNT(f.id) AS cnt, MAX(f.created_at) AS last_at
                    FROM favorites f JOIN products p ON p.id = f.product_id
                    GROUP BY p.id ORDER BY cnt DESC, last_at DESC");
    $total = db_one("SELECT COUNT(*) c, COUNT(DISTINCT customer_id) u FROM favorites");
    adm_header('商品收藏');
    echo '<div class="adm-cards"><div class="adm-card"><span>收藏总次数（注册顾客）</span><strong>' . (int)$total['c'] . '</strong><em>游客收藏保存在其浏览器本地，不计入此处</em></div>'
        . '<div class="adm-card"><span>收藏顾客数</span><strong>' . (int)$total['u'] . '</strong><em>去重统计</em></div></div>'
        . '<section class="adm-box"><table class="adm-table"><tr><th>商品</th><th>价格</th><th>收藏次数</th><th>最近收藏</th><th></th></tr>';
    foreach ($rows as $r) {
        echo '<tr><td>' . e($r['title']) . '</td><td>' . money($r['price']) . '</td><td>' . $r['cnt'] . '</td>'
            . '<td>' . adm_dt($r['last_at']) . '</td><td><a href="' . url('product/' . $r['slug']) . '" target="_blank">查看</a></td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="5" class="muted">暂无收藏数据</td></tr>';
    echo '</table></section>';
    adm_footer();
}

// ================= 积分 / 顾客详情 =================
function adm_points() {
    adm_require_perm('points');
    $q = trim($_GET['q'] ?? '');
    $filter = $_GET['filter'] ?? '';
    if (!in_array($filter, ['', 'active', 'expired'], true)) $filter = '';
    $conds = []; $params = [];
    if ($q !== '') { $conds[] = '(c.name LIKE ? OR c.email LIKE ?)'; $params[] = '%' . $q . '%'; $params[] = '%' . $q . '%'; }
    if ($filter === 'expired') { $conds[] = 'pl.expires_at IS NOT NULL AND pl.expires_at < ?'; $params[] = date('Y-m-d H:i:s'); }
    if ($filter === 'active') { $conds[] = '(pl.expires_at IS NULL OR pl.expires_at >= ?)'; $params[] = date('Y-m-d H:i:s'); }
    $where = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';
    $rows = db_all("SELECT pl.*, c.name, c.email FROM points_log pl JOIN customers c ON c.id = pl.customer_id
                    $where ORDER BY pl.id DESC LIMIT 200", $params);
    $expiredCnt = db_one("SELECT COUNT(*) c FROM points_log WHERE expires_at IS NOT NULL AND expires_at < ?", [date('Y-m-d H:i:s')]);
    adm_header('积分明细', '<a class="btn" href="' . url('admin/points-settings') . '">积分设置</a>');
    echo '<div class="filter-tabs">'
        . '<a href="' . url('admin/points') . '"' . ($filter === '' ? ' class="on"' : '') . '>全部</a>'
        . '<a href="' . url('admin/points?filter=active') . '"' . ($filter === 'active' ? ' class="on"' : '') . '>未过期</a>'
        . '<a href="' . url('admin/points?filter=expired') . '"' . ($filter === 'expired' ? ' class="on"' : '') . '>已过期（' . (int)$expiredCnt['c'] . '）</a></div>'
        . '<form class="toolbar" method="get" action="' . url('admin/points') . '">'
        . ($filter ? '<input type="hidden" name="filter" value="' . e($filter) . '">' : '')
        . '<input type="search" name="q" placeholder="搜索顾客姓名 / 邮箱" value="' . e($q) . '"><button class="btn primary" type="submit">搜索</button>'
        . '<span class="spacer"></span><span class="muted">下单按实付金额 × ' . e(setting('points_per_dollar', '1')) . ' 发放'
        . ' · 有效期 ' . ((int)setting('points_expiry_days', 0) > 0 ? (int)setting('points_expiry_days', 0) . ' 天' : '不过期')
        . '（积分设置可改）' . (adm_masking() ? ' · 脱敏显示中' : '') . '</span></form>'
        . '<section class="adm-box"><div class="table-scroll"><table class="adm-table"><tr><th>顾客</th><th>变动</th><th>余额</th><th>原因</th><th>订单</th><th>过期时间</th><th>状态</th><th>时间</th></tr>';
    $now = date('Y-m-d H:i:s');
    foreach ($rows as $r) {
        $expiresAt = $r['expires_at'] ?? null;
        $isExpired = $expiresAt && $expiresAt < $now;
        echo '<tr><td>' . e($r['name'] ?: '-') . '<br><span class="muted">' . e(adm_mask_email($r['email'])) . '</span></td>'
            . '<td>' . ($r['change_points'] > 0 ? '+' : '') . (int)$r['change_points'] . '</td><td>' . (int)$r['balance'] . '</td>'
            . '<td>' . e($r['reason']) . '</td>'
            . '<td>' . ($r['order_id'] ? '<a href="' . url('admin/order?id=' . $r['order_id']) . '">#' . $r['order_id'] . '</a>' : '-') . '</td>'
            . '<td>' . ($expiresAt ? adm_dt($expiresAt) : '<span class="muted">不过期</span>') . '</td>'
            . '<td>' . ($isExpired ? adm_badge('已过期', 'st-cancelled') : adm_badge('有效', 'st-paid')) . '</td>'
            . '<td>' . adm_dt($r['created_at']) . '</td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="8" class="muted">暂无积分记录</td></tr>';
    echo '</table></div><p class="muted">过期积分在顾客下次登录/下单时清理扣减；此处按每笔发放的过期时间展示状态。</p></section>';
    adm_footer();
}

function adm_customer_detail() {
    adm_require_perm('customers');
    $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        adm_guard_action('customers', 'edit', 'admin/customers');
        if ($action === 'save') {
            $old = db_one("SELECT phone FROM customers WHERE id = ?", [$id]);
            // 脱敏员工看不到真实电话，保存时保留原值不被打码值覆盖
            $phone = adm_masking() ? ($old['phone'] ?? '') : trim($_POST['phone'] ?? '');
            db_exec("UPDATE customers SET name=?, phone=?, country=?, city=?, address=?, postcode=?, tags=?, note=?, subscribed=?, group_name=? WHERE id=?",
                [trim($_POST['name'] ?? ''), $phone, trim($_POST['country'] ?? ''),
                 trim($_POST['city'] ?? ''), trim($_POST['address'] ?? ''), trim($_POST['postcode'] ?? ''),
                 trim($_POST['tags'] ?? ''), $_POST['note'] ?? '',
                 isset($_POST['subscribed']) ? 1 : 0, trim($_POST['group_name'] ?? ''), $id]);
            adm_metafields_save('customer', $id);
            adm_log('顾客', '更新顾客资料 #' . $id);
            flash('顾客资料已保存');
        } elseif ($action === 'metafields') {
            adm_metafields_save('customer', $id);
            flash('顾客元字段已保存');
        } elseif ($action === 'points') {
            $change = (int)($_POST['change_points'] ?? 0);
            if ($change !== 0) {
                award_points($id, $change, trim($_POST['reason'] ?? '') ?: '后台手动调整');
                adm_log('顾客', '调整顾客 #' . $id . ' 积分 ' . $change);
                flash('积分已调整');
            }
        }
        redirect('admin/customer?id=' . $id);
    }
    $c = db_one("SELECT * FROM customers WHERE id = ?", [$id]);
    if (!$c) { adm_header('顾客详情'); echo '<p>顾客不存在</p>'; adm_footer(); return; }
    $orders = db_all("SELECT * FROM orders WHERE customer_id = ? OR email = ? ORDER BY id DESC", [$id, $c['email']]);
    $spent = 0; foreach ($orders as $o) if ($o['status'] !== 'cancelled') $spent += (float)$o['total'];
    $points = db_all("SELECT * FROM points_log WHERE customer_id = ? ORDER BY id DESC LIMIT 20", [$id]);
    adm_header('顾客详情');
    echo '<div class="adm-cards">'
        . '<div class="adm-card"><span>累计消费</span><strong>' . money($spent) . '</strong><em>' . count($orders) . ' 个订单</em></div>'
        . '<div class="adm-card"><span>会员等级</span><strong>' . customer_level($spent) . '</strong><em>Silver ' . money(setting('level_silver', 200)) . ' · Gold ' . money(setting('level_gold', 500)) . ' · VIP ' . money(setting('level_vip', 1000)) . '</em></div>'
        . '<div class="adm-card"><span>当前积分</span><strong>' . (int)($c['points'] ?? 0) . '</strong><em>注册于 ' . adm_dt($c['created_at']) . '</em></div>'
        . '<div class="adm-card"><span>分组 / 订阅</span><strong>' . e($c['group_name'] ?: '未分组') . '</strong><em>'
        . (!empty($c['subscribed']) ? '已订阅营销邮件' : '未订阅') . (adm_masking() ? ' · 脱敏显示中' : '') . '</em></div></div>'
        . '<div class="grid2"><form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="id" value="' . $id . '">'
        . '<section class="adm-box"><h2>资料与地址</h2>'
        . '<label>邮箱<input value="' . e(adm_mask_email($c['email'])) . '" disabled></label>'
        . '<div class="grid2"><label>姓名<input name="name" value="' . e($c['name'] ?? '') . '"></label>'
        . '<label>电话<input name="phone" value="' . e(adm_mask_phone($c['phone'] ?? '')) . '"' . (adm_masking() ? ' disabled title="脱敏显示，保存时保留原号码"' : '') . '></label></div>'
        . '<div class="grid2"><label>分组<input name="group_name" value="' . e($c['group_name'] ?? '') . '" placeholder="如 VIP / 批发"></label>'
        . '<label class="check" style="align-self:end"><input type="checkbox" name="subscribed" value="1"' . (!empty($c['subscribed']) ? ' checked' : '') . '> 订阅营销邮件</label></div>'
        . '<div class="grid2"><label>国家<input name="country" value="' . e($c['country'] ?? '') . '"></label>'
        . '<label>城市<input name="city" value="' . e($c['city'] ?? '') . '"></label></div>'
        . '<label>地址<input name="address" value="' . e($c['address'] ?? '') . '"></label>'
        . '<div class="grid2"><label>邮编<input name="postcode" value="' . e($c['postcode'] ?? '') . '"></label>'
        . '<label>标签<input name="tags" value="' . e($c['tags'] ?? '') . '" placeholder="逗号分隔"></label></div>'
        . '<label>备注<textarea name="note" rows="2">' . e($c['note'] ?? '') . '</textarea></label>'
        . '<p><button class="btn primary" name="action" value="save">保存资料</button></p></section></form>'
        . '<div><form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="id" value="' . $id . '">'
        . '<section class="adm-box"><h2>手动调整积分</h2><div class="grid2">'
        . '<label>变动（正加负减）<input type="number" name="change_points" value="0"></label>'
        . '<label>原因<input name="reason" placeholder="如 活动补偿"></label></div>'
        . '<p><button class="btn primary" name="action" value="points">调整积分</button></p>'
        . '<table class="adm-table"><tr><th>变动</th><th>余额</th><th>原因</th><th>时间</th></tr>';
    foreach ($points as $p) {
        echo '<tr><td>' . ($p['change_points'] > 0 ? '+' : '') . (int)$p['change_points'] . '</td><td>' . (int)$p['balance'] . '</td><td>' . e($p['reason']) . '</td><td>' . adm_dt($p['created_at']) . '</td></tr>';
    }
    if (!$points) echo '<tr><td colspan="4" class="muted">暂无积分记录</td></tr>';
    echo '</table></section></form></div></div>';
    if (function_exists('metafields_admin_fields')) {
        echo '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="id" value="' . $id . '">'
            . '<input type="hidden" name="action" value="metafields">'
            . adm_metafields_section('customer', $id)
            . '<p><button class="btn primary" type="submit">保存元字段</button></p></form>';
    }
    $latestOrder = $orders[0] ?? null;
    echo adm_phrases_html(['name' => $c['name'] ?? '', 'order_no' => $latestOrder['order_no'] ?? '',
                           'tracking_no' => $latestOrder['tracking_no'] ?? ''])
        . '<section class="adm-box"><h2>订单历史</h2><table class="adm-table"><tr><th>订单号</th><th>金额</th><th>状态</th><th>时间</th><th></th></tr>';
    foreach ($orders as $o) {
        echo '<tr><td>' . e($o['order_no']) . '</td><td>' . money($o['total']) . '</td><td>' . adm_status_badge($o['status']) . '</td>'
            . '<td>' . adm_dt($o['created_at']) . '</td><td><a href="' . url('admin/order?id=' . $o['id']) . '">详情</a></td></tr>';
    }
    if (!$orders) echo '<tr><td colspan="5" class="muted">暂无订单</td></tr>';
    echo '</table></section>';
    adm_footer();
}

// ================= 营销：满减 / 运费折扣 =================
function adm_promotions_v11($type) {
    $key = $type === 'full_reduction' ? 'full-reduction' : 'shipping-discount';
    adm_require_perm($key);
    $title = $type === 'full_reduction' ? '满减活动' : '运费折扣';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        $id = (int)($_POST['id'] ?? 0);
        if ($action === 'delete') {
            db_exec("DELETE FROM promotions WHERE id = ? AND type = ?", [$id, $type]);
            flash('活动已删除');
        } elseif ($action === 'toggle') {
            $p = db_one("SELECT active FROM promotions WHERE id = ?", [$id]);
            db_exec("UPDATE promotions SET active = ? WHERE id = ?", [$p['active'] ? 0 : 1, $id]);
            flash('活动状态已更新');
        } else {
            $name = trim($_POST['name'] ?? '');
            if ($name === '') { flash('活动名称不能为空', 'error'); redirect('admin/' . $key); }
            $data = [$name, $type, (float)($_POST['threshold'] ?? 0),
                     in_array($_POST['value_type'] ?? '', ['fixed', 'percent', 'free_shipping'], true) ? $_POST['value_type'] : 'fixed',
                     (float)($_POST['value'] ?? 0), isset($_POST['active']) ? 1 : 0,
                     trim($_POST['starts_at'] ?? '') ?: null, trim($_POST['expires_at'] ?? '') ?: null];
            if ($id) {
                db_exec("UPDATE promotions SET name=?, type=?, threshold=?, value_type=?, value=?, active=?, starts_at=?, expires_at=? WHERE id=?",
                    array_merge($data, [$id]));
            } else {
                db_exec("INSERT INTO promotions (name, type, threshold, value_type, value, active, starts_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)", $data);
            }
            adm_log($title, '保存活动 ' . $name);
            flash('活动已保存，结账页自动生效');
        }
        redirect('admin/' . $key);
    }
    $editId = (int)($_GET['edit'] ?? 0);
    $edit = $editId ? db_one("SELECT * FROM promotions WHERE id = ? AND type = ?", [$editId, $type]) : null;
    $rows = db_all("SELECT * FROM promotions WHERE type = ? ORDER BY id DESC", [$type]);
    adm_header($title, '<a class="btn primary" href="' . url('admin/' . $key) . '">+ 新建活动</a>');
    echo '<p class="muted">叠加规则：小计 → 优惠码 → 满减（多档取最优一档）→ 运费 → 运费折扣 → 税费 → 小费，结账汇总逐行显示。</p>'
        . '<section class="adm-box"><table class="adm-table"><tr><th>活动</th><th>门槛</th><th>优惠</th><th>有效期</th><th>状态</th><th>操作</th></tr>';
    foreach ($rows as $r) {
        $desc = $r['value_type'] === 'free_shipping' ? '免运费' : ($r['value_type'] === 'percent' ? e($r['value']) . '% off' : money($r['value']) . ' off');
        echo '<tr><td><strong>' . e($r['name']) . '</strong></td><td>满 ' . money($r['threshold']) . '</td><td>' . $desc . '</td>'
            . '<td class="muted">' . adm_dt($r['starts_at']) . ' ~ ' . adm_dt($r['expires_at']) . '</td>'
            . '<td>' . ($r['active'] ? adm_badge('启用', 'st-paid') : adm_badge('停用')) . '</td>'
            . '<td class="row-actions"><a href="' . url('admin/' . $key . '?edit=' . $r['id']) . '">编辑</a>'
            . '<form method="post">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button name="action" value="toggle">' . ($r['active'] ? '停用' : '启用') . '</button></form>'
            . '<form method="post" onsubmit="return confirm(\'删除该活动？\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button class="danger" name="action" value="delete">删除</button></form></td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="6" class="muted">暂无活动</td></tr>';
    echo '</table></section>';
    $p = $edit ?: ['id' => 0, 'name' => '', 'threshold' => 100, 'value_type' => $type === 'shipping_discount' ? 'free_shipping' : 'fixed',
                   'value' => 10, 'active' => 1, 'starts_at' => '', 'expires_at' => ''];
    echo '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$p['id'] . '">'
        . '<section class="adm-box"><h2>' . ($edit ? '编辑活动' : '新建活动') . '</h2>'
        . '<label>活动名称<input name="name" value="' . e($p['name']) . '" required placeholder="如 满 $100 减 $10"></label>'
        . '<div class="grid3"><label>门槛金额（小计满）<input type="number" step="0.01" name="threshold" value="' . e($p['threshold']) . '"></label>'
        . '<label>优惠类型<select name="value_type">'
        . '<option value="fixed"' . ($p['value_type'] === 'fixed' ? ' selected' : '') . '>固定金额</option>'
        . '<option value="percent"' . ($p['value_type'] === 'percent' ? ' selected' : '') . '>百分比 %</option>'
        . ($type === 'shipping_discount' ? '<option value="free_shipping"' . ($p['value_type'] === 'free_shipping' ? ' selected' : '') . '>免运费</option>' : '')
        . '</select></label>'
        . '<label>面值<input type="number" step="0.01" name="value" value="' . e($p['value']) . '"></label></div>'
        . '<div class="grid2"><label>开始时间（可空）<input type="datetime-local" name="starts_at" value="' . e($p['starts_at'] ? str_replace(' ', 'T', substr($p['starts_at'], 0, 16)) : '') . '"></label>'
        . '<label>结束时间（可空）<input type="datetime-local" name="expires_at" value="' . e($p['expires_at'] ? str_replace(' ', 'T', substr($p['expires_at'], 0, 16)) : '') . '"></label></div>'
        . '<label class="check"><input type="checkbox" name="active" value="1"' . ($p['active'] ? ' checked' : '') . '> 启用</label>'
        . '<p><button class="btn primary" type="submit">保存活动</button></p></section></form>';
    adm_footer();
}

// ================= 数据报表 =================
function adm_funnel_data($from, $toEx) {
    $steps = ['pageview' => '访问用户', 'view_product' => '查看商品', 'add_to_cart' => '加入购物车',
              'begin_checkout' => '发起结账', 'checkout_address' => '添加地址', 'checkout_shipping' => '添加物流',
              'checkout_payment' => '添加支付', 'purchase' => '支付成功'];
    $out = [];
    foreach ($steps as $ev => $label) {
        $r = db_one("SELECT COUNT(DISTINCT session_id) u, COUNT(*) c FROM events WHERE event = ? AND created_at >= ? AND created_at < ?",
            [$ev, $from, $toEx]);
        $out[] = ['event' => $ev, 'label' => $label, 'users' => (int)$r['u'], 'count' => (int)$r['c']];
    }
    return $out;
}
function adm_funnel_html($funnel) {
    $max = max(1, $funnel[0]['users']);
    $h = '';
    $prev = null;
    foreach ($funnel as $i => $s) {
        $pct = $i === 0 ? 100 : ($max > 0 ? round($s['users'] / $max * 100, 1) : 0);
        $stepPct = ($prev !== null && $prev > 0) ? round($s['users'] / $prev * 100, 1) . '%' : '-';
        $h .= '<div class="funnel-step"><span class="fname">' . $s['label'] . '</span>'
            . '<div class="funnel-bar"><i style="width:' . max(0, min(100, $pct)) . '%"></i></div>'
            . '<span class="fval">' . $s['users'] . ' 人 · ' . $pct . '%（步间 ' . $stepPct . '）</span></div>';
        $prev = $s['users'];
    }
    return $h;
}
// ================= 博客 =================
function adm_blog() {
    adm_require_perm('blog');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        $id = (int)($_POST['id'] ?? 0);
        adm_guard_action('blog', in_array($action, ['delete', 'bulk_delete'], true) ? 'delete' : 'edit', 'admin/blog');
        if ($action === 'delete') {
            adm_metafields_delete('blog', $id);
            db_exec("DELETE FROM blog_posts WHERE id = ?", [$id]);
            flash('文章已删除');
            redirect('admin/blog');
        }
        if ($action === 'bulk_delete') {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
            if (!$ids) { flash('请先勾选要删除的文章', 'error'); redirect('admin/blog'); }
            foreach ($ids as $pid) {
                adm_metafields_delete('blog', $pid);
                db_exec("DELETE FROM blog_posts WHERE id = ?", [$pid]);
            }
            adm_log('博客', '批量删除 ' . count($ids) . ' 篇文章');
            flash('已批量删除 ' . count($ids) . ' 篇文章');
            redirect('admin/blog');
        }
        $title = trim($_POST['title'] ?? '');
        if ($title === '') { flash('文章标题不能为空', 'error'); redirect('admin/blog'); }
        $slug = slugify($_POST['slug'] ?? $title);
        $exists = db_one("SELECT id FROM blog_posts WHERE slug = ? AND id != ?", [$slug, $id]);
        if ($exists) $slug .= '-' . substr(md5(uniqid('', true)), 0, 4);
        $status = ($_POST['status'] ?? 'draft') === 'published' ? 'published' : 'draft';
        $data = [$title, $slug, trim($_POST['cover'] ?? ''), trim($_POST['author'] ?? ''), $_POST['excerpt'] ?? '',
                 $_POST['body'] ?? '', $status, ($_POST['category_id'] ?? '') !== '' ? (int)$_POST['category_id'] : null,
                 trim($_POST['seo_title'] ?? ''), trim($_POST['seo_desc'] ?? '')];
        if ($id) {
            $old = db_one("SELECT published_at FROM blog_posts WHERE id = ?", [$id]);
            $publishedAt = $status === 'published' ? ($old['published_at'] ?: date('Y-m-d H:i:s')) : $old['published_at'];
            db_exec("UPDATE blog_posts SET title=?, slug=?, cover=?, author=?, excerpt=?, body=?, status=?, category_id=?, seo_title=?, seo_desc=?, published_at=? WHERE id=?",
                array_merge($data, [$publishedAt, $id]));
        } else {
            db_exec("INSERT INTO blog_posts (title, slug, cover, author, excerpt, body, status, category_id, seo_title, seo_desc, published_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                array_merge($data, [$status === 'published' ? date('Y-m-d H:i:s') : null]));
            global $DB;
            $id = $DB->lastInsertId();
        }
        adm_metafields_save('blog', $id);
        adm_log('博客', '保存文章 ' . $title);
        flash('文章已保存' . ($status === 'published' ? '，前台 /blog/' . $slug . ' 可访问' : '（草稿）'));
        redirect('admin/blog?edit=' . $id);
    }
    $editId = (int)($_GET['edit'] ?? 0);
    $edit = $editId ? db_one("SELECT * FROM blog_posts WHERE id = ?", [$editId]) : null;
    $rows = db_all("SELECT p.*, c.name AS cat_name FROM blog_posts p LEFT JOIN blog_categories c ON c.id = p.category_id ORDER BY p.id DESC");
    $cats = db_all("SELECT * FROM blog_categories ORDER BY sort, id");
    adm_header('博客管理', '<a class="btn primary" href="' . url('admin/blog') . '">+ 新建文章</a>');
    echo '<form method="post" id="blogBulkForm">' . csrf_field() . '</form>'
        . '<div class="toolbar bulk-bar"><span>已选 <span data-checked-count>0</span> 篇文章</span>'
        . '<button class="btn" form="blogBulkForm" name="action" value="bulk_delete" onclick="var n=document.querySelectorAll(\'.bulk-id:checked\').length;return n>0&&confirm(\'确定批量删除所选 \'+n+\' 篇文章？删除后不可恢复。\')">批量删除</button>'
        . '<button class="btn" type="button" onclick="document.querySelectorAll(\'.bulk-id,.bulk-all\').forEach(function(c){c.checked=false;c.dispatchEvent(new Event(\'change\',{bubbles:true}));})">取消选择</button></div>'
        . '<section class="adm-box"><div class="table-scroll"><table class="adm-table"><tr><th style="width:40px"><input type="checkbox" class="bulk-all" aria-label="全选文章"></th><th>标题</th><th>专辑</th><th>作者</th><th>状态</th><th>浏览</th><th>发布时间</th><th>操作</th></tr>';
    foreach ($rows as $r) {
        echo '<tr><td><input type="checkbox" class="bulk-id" form="blogBulkForm" name="ids[]" value="' . $r['id'] . '" aria-label="选择文章"></td>'
            . '<td><strong>' . e($r['title']) . '</strong><br><span class="muted">/blog/' . e($r['slug']) . '</span></td>'
            . '<td>' . e($r['cat_name'] ?? '-') . '</td><td>' . e($r['author']) . '</td>'
            . '<td>' . ($r['status'] === 'published' ? adm_badge('已发布', 'st-paid') : adm_badge('草稿')) . '</td>'
            . '<td>' . (int)$r['views'] . '</td><td>' . adm_dt($r['published_at']) . '</td>'
            . '<td class="row-actions"><a href="' . url('admin/blog?edit=' . $r['id']) . '">编辑</a>'
            . ($r['status'] === 'published' ? '<a href="' . url('blog/' . $r['slug']) . '" target="_blank">查看</a>' : '')
            . '<form method="post" onsubmit="return confirm(\'删除该文章？\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button class="danger" name="action" value="delete">删除</button></form></td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="8" class="muted">暂无文章</td></tr>';
    echo '</table></div></section>';
    $p = $edit ?: ['id' => 0, 'title' => '', 'slug' => '', 'cover' => '', 'author' => '', 'excerpt' => '', 'body' => '',
                   'status' => 'draft', 'category_id' => '', 'seo_title' => '', 'seo_desc' => ''];
    echo '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$p['id'] . '">'
        . '<section class="adm-box"><h2>' . ($edit ? '编辑文章' : '新建文章') . '</h2>'
        . '<label>标题<input name="title" value="' . e($p['title']) . '" required></label>'
        . '<div class="grid3"><label>slug<input name="slug" value="' . e($p['slug']) . '" placeholder="留空自动生成"></label>'
        . '<label>作者<input name="author" value="' . e($p['author']) . '"></label>'
        . '<label>博客专辑<select name="category_id"><option value="">未分类</option>';
    foreach ($cats as $c) echo '<option value="' . $c['id'] . '"' . ($p['category_id'] == $c['id'] ? ' selected' : '') . '>' . e($c['name']) . '</option>';
    echo '</select></label></div>'
        . adm_image_picker('cover', $p['cover'] ?? '', '封面图')
        . '<label>摘要<textarea name="excerpt" rows="2">' . e($p['excerpt']) . '</textarea></label>'
        . '<label>正文（空行分段，- 开头为列表）<textarea name="body" rows="10">' . e($p['body']) . '</textarea></label>'
        . '<div class="grid3"><label>状态<select name="status"><option value="draft"' . ($p['status'] === 'draft' ? ' selected' : '') . '>草稿</option><option value="published"' . ($p['status'] === 'published' ? ' selected' : '') . '>发布</option></select></label>'
        . '<label>SEO 标题<input name="seo_title" value="' . e($p['seo_title'] ?? '') . '"></label>'
        . '<label>SEO 描述<input name="seo_desc" value="' . e($p['seo_desc'] ?? '') . '"></label></div></section>'
        . adm_metafields_section('blog', (int)$p['id'])
        . '<p><button class="btn primary" type="submit">保存文章</button></p></form>';
    adm_footer();
}
function adm_blog_categories() {
    adm_require_perm('blog-collections');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        if ($action === 'add' && trim($_POST['name'] ?? '') !== '') {
            $slug = slugify($_POST['slug'] ?? $_POST['name']);
            if (db_one("SELECT id FROM blog_categories WHERE slug = ?", [$slug])) $slug .= '-' . substr(md5(uniqid('', true)), 0, 4);
            db_exec("INSERT INTO blog_categories (name, slug, sort) VALUES (?, ?, ?)", [trim($_POST['name']), $slug, (int)($_POST['sort'] ?? 0)]);
            flash('博客专辑已添加');
        } elseif ($action === 'rename') {
            db_exec("UPDATE blog_categories SET name = ?, sort = ? WHERE id = ?", [trim($_POST['name']), (int)($_POST['sort'] ?? 0), (int)$_POST['id']]);
            flash('博客专辑已更新');
        } elseif ($action === 'delete') {
            db_exec("UPDATE blog_posts SET category_id = NULL WHERE category_id = ?", [(int)$_POST['id']]);
            db_exec("DELETE FROM blog_categories WHERE id = ?", [(int)$_POST['id']]);
            flash('博客专辑已删除');
        } elseif ($action === 'bulk_delete') {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
            if (!$ids) { flash('请先勾选要删除的博客专辑', 'error'); redirect('admin/blog-collections'); }
            foreach ($ids as $cid) {
                db_exec("UPDATE blog_posts SET category_id = NULL WHERE category_id = ?", [$cid]);
                db_exec("DELETE FROM blog_categories WHERE id = ?", [$cid]);
            }
            flash('已批量删除 ' . count($ids) . ' 个博客专辑（文章本身未删除）');
        }
        redirect('admin/blog-collections');
    }
    $rows = db_all("SELECT c.*, COUNT(p.id) AS cnt FROM blog_categories c LEFT JOIN blog_posts p ON p.category_id = c.id GROUP BY c.id ORDER BY c.sort, c.id");
    adm_header('博客专辑');
    echo '<section class="adm-box"><form method="post" class="inline-form">' . csrf_field()
        . '<input name="name" placeholder="专辑名（如 Guides）" required><input name="slug" placeholder="slug（可选）">'
        . '<input name="sort" type="number" value="0" title="排序"><button class="btn primary" name="action" value="add">添加专辑</button></form></section>'
        . '<form method="post" id="blogCatBulkForm">' . csrf_field() . '</form>'
        . '<div class="toolbar bulk-bar"><span>已选 <span data-checked-count>0</span> 个博客专辑</span>'
        . '<button class="btn" form="blogCatBulkForm" name="action" value="bulk_delete" onclick="var n=document.querySelectorAll(\'.bulk-id:checked\').length;return n>0&&confirm(\'确定批量删除所选 \'+n+\' 个博客专辑？文章本身不会删除。\')">批量删除</button>'
        . '<button class="btn" type="button" onclick="document.querySelectorAll(\'.bulk-id,.bulk-all\').forEach(function(c){c.checked=false;c.dispatchEvent(new Event(\'change\',{bubbles:true}));})">取消选择</button></div>'
        . '<section class="adm-box"><div class="table-scroll"><table class="adm-table"><tr><th style="width:40px"><input type="checkbox" class="bulk-all" aria-label="全选博客专辑"></th><th>专辑</th><th>slug</th><th>文章数</th><th>排序</th><th>操作</th></tr>';
    foreach ($rows as $r) {
        echo '<tr><td><input type="checkbox" class="bulk-id" form="blogCatBulkForm" name="ids[]" value="' . $r['id'] . '" aria-label="选择博客专辑"></td>'
            . '<td><form method="post" class="inline-form">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '">'
            . '<input name="name" value="' . e($r['name']) . '"></td><td>' . e($r['slug']) . '</td><td>' . $r['cnt'] . '</td>'
            . '<td><input name="sort" type="number" value="' . e($r['sort']) . '" style="width:70px"></td>'
            . '<td class="row-actions"><button name="action" value="rename">保存</button></form>'
            . '<form method="post" onsubmit="return confirm(\'删除该专辑？\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button class="danger" name="action" value="delete">删除</button></form></td></tr>';
    }
    echo '</table></div></section>';
    adm_footer();
}

// ================= 店铺装修：菜单 / SEO / 域名 / 专题 / A/B =================
function adm_menus() {
    adm_require_perm('menus');
    // 菜单最多 2 级（与前台页头/大菜单渲染一致）：子菜单不能再挂子菜单，带子菜单的项不能降为子级
    $validateParent = function ($menuId, $parentId, $selfId) {
        if ($parentId === 0) return [true, ''];
        if ($parentId === $selfId) return [false, '不能把菜单项挂到自己下面'];
        $parent = db_one("SELECT * FROM menu_items WHERE id = ? AND menu_id = ?", [$parentId, $menuId]);
        if (!$parent) return [false, '上级菜单项不存在'];
        if ((int)$parent['parent_id'] !== 0) return [false, '菜单最多 2 级：子菜单下面不能再挂子菜单'];
        if ($selfId) {
            $kids = db_one("SELECT COUNT(*) c FROM menu_items WHERE parent_id = ?", [$selfId]);
            if ((int)$kids['c'] > 0) return [false, '该菜单项已有子菜单，先移走子菜单再降为子级（菜单最多 2 级）'];
        }
        return [true, ''];
    };
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        if ($action === 'move') {
            // 拖拽排序/改层级：position = before / after / inside，只允许同一菜单内移动
            header('Content-Type: application/json; charset=utf-8');
            $id = (int)($_POST['id'] ?? 0);
            $targetId = (int)($_POST['target_id'] ?? 0);
            $pos = in_array($_POST['position'] ?? '', ['before', 'after', 'inside'], true) ? $_POST['position'] : '';
            $item = db_one("SELECT * FROM menu_items WHERE id = ?", [$id]);
            $target = db_one("SELECT * FROM menu_items WHERE id = ?", [$targetId]);
            if (!$item || !$target || $pos === '' || $id === $targetId
                || (int)$item['menu_id'] !== (int)$target['menu_id']) {
                echo json_encode(['ok' => false, 'error' => '移动参数不正确（只能在同一菜单内拖动）']); exit;
            }
            $newParent = $pos === 'inside' ? $targetId : (int)$target['parent_id'];
            list($ok, $err) = $validateParent((int)$item['menu_id'], $newParent, $id);
            if (!$ok) { echo json_encode(['ok' => false, 'error' => $err]); exit; }
            $siblings = db_all("SELECT * FROM menu_items WHERE menu_id = ? AND parent_id = ? AND id != ? ORDER BY sort ASC, id ASC",
                [(int)$item['menu_id'], $newParent, $id]);
            $insertAt = count($siblings);
            if ($pos !== 'inside') {
                foreach ($siblings as $i => $sib) {
                    if ((int)$sib['id'] === $targetId) { $insertAt = $pos === 'before' ? $i : $i + 1; break; }
                }
            }
            array_splice($siblings, $insertAt, 0, [['id' => $id]]);
            foreach ($siblings as $i => $sib) {
                db_exec("UPDATE menu_items SET sort = ? WHERE id = ?", [($i + 1) * 10, $sib['id']]);
            }
            db_exec("UPDATE menu_items SET parent_id = ? WHERE id = ?", [$newParent, $id]);
            adm_log('菜单导航', '拖拽移动菜单项 ' . $item['label']);
            echo json_encode(['ok' => true, 'parent_id' => $newParent]);
            exit;
        }
        if ($action === 'add') {
            $menu = db_one("SELECT * FROM menus WHERE location = ?", [$_POST['location'] ?? 'main']);
            if ($menu && trim($_POST['label'] ?? '') !== '') {
                $parentId = (int)($_POST['parent_id'] ?? 0);
                list($ok, $err) = $validateParent((int)$menu['id'], $parentId, 0);
                if (!$ok) { flash($err, 'error'); redirect('admin/menus'); }
                db_exec("INSERT INTO menu_items (menu_id, parent_id, label, link_type, link_value, sort) VALUES (?, ?, ?, ?, ?, ?)",
                    [$menu['id'], $parentId, trim($_POST['label']),
                     $_POST['link_type'] ?? 'custom', trim($_POST['link_value'] ?? ''), (int)($_POST['sort'] ?? 0)]);
                flash('菜单项已添加，前台立即生效');
            }
        } elseif ($action === 'save') {
            $item = db_one("SELECT * FROM menu_items WHERE id = ?", [(int)$_POST['id']]);
            if ($item) {
                $parentId = (int)($_POST['parent_id'] ?? 0);
                list($ok, $err) = $validateParent((int)$item['menu_id'], $parentId, (int)$item['id']);
                if (!$ok) { flash($err, 'error'); redirect('admin/menus'); }
                db_exec("UPDATE menu_items SET label=?, link_type=?, link_value=?, sort=?, parent_id=? WHERE id=?",
                    [trim($_POST['label']), $_POST['link_type'], trim($_POST['link_value'] ?? ''),
                     (int)($_POST['sort'] ?? 0), $parentId, (int)$_POST['id']]);
                flash('菜单项已保存');
            }
        } elseif ($action === 'delete') {
            db_exec("UPDATE menu_items SET parent_id = 0 WHERE parent_id = ?", [(int)$_POST['id']]);
            db_exec("DELETE FROM menu_items WHERE id = ?", [(int)$_POST['id']]);
            flash('菜单项已删除');
        } elseif (in_array($action, ['move_up', 'move_down', 'promote', 'demote'], true)) {
            // 移动端兜底按钮：同级上移/下移、升级为顶级、降为上方同级的子菜单
            $item = db_one("SELECT * FROM menu_items WHERE id = ?", [(int)($_POST['id'] ?? 0)]);
            if ($item) {
                $id = (int)$item['id'];
                if ($action === 'promote') {
                    if ((int)$item['parent_id'] === 0) { flash('已经是顶级菜单'); redirect('admin/menus'); }
                    $maxSort = db_one("SELECT COALESCE(MAX(sort),0) m FROM menu_items WHERE menu_id = ? AND parent_id = 0", [(int)$item['menu_id']]);
                    db_exec("UPDATE menu_items SET parent_id = 0, sort = ? WHERE id = ?", [(int)$maxSort['m'] + 10, $id]);
                    flash('已升级为顶级菜单');
                } elseif ($action === 'demote') {
                    $siblings = db_all("SELECT * FROM menu_items WHERE menu_id = ? AND parent_id = ? ORDER BY sort ASC, id ASC",
                        [(int)$item['menu_id'], (int)$item['parent_id']]);
                    $prev = null;
                    foreach ($siblings as $sib) {
                        if ((int)$sib['id'] === $id) break;
                        $prev = $sib;
                    }
                    if (!$prev) { flash('上方没有同级菜单可降级挂靠', 'error'); redirect('admin/menus'); }
                    list($ok, $err) = $validateParent((int)$item['menu_id'], (int)$prev['id'], $id);
                    if (!$ok) { flash($err, 'error'); redirect('admin/menus'); }
                    $maxSort = db_one("SELECT COALESCE(MAX(sort),0) m FROM menu_items WHERE parent_id = ?", [(int)$prev['id']]);
                    db_exec("UPDATE menu_items SET parent_id = ?, sort = ? WHERE id = ?", [(int)$prev['id'], (int)$maxSort['m'] + 10, $id]);
                    flash('已降为子菜单');
                } else {
                    $siblings = db_all("SELECT * FROM menu_items WHERE menu_id = ? AND parent_id = ? ORDER BY sort ASC, id ASC",
                        [(int)$item['menu_id'], (int)$item['parent_id']]);
                    $idx = null;
                    foreach ($siblings as $i => $sib) if ((int)$sib['id'] === $id) $idx = $i;
                    $swapIdx = $action === 'move_up' ? $idx - 1 : $idx + 1;
                    if ($idx !== null && isset($siblings[$swapIdx])) {
                        foreach ($siblings as $i => $sib) {
                            db_exec("UPDATE menu_items SET sort = ? WHERE id = ?", [($i + 1) * 10, $sib['id']]);
                        }
                        db_exec("UPDATE menu_items SET sort = ? WHERE id = ?", [($swapIdx + 1) * 10, $id]);
                        db_exec("UPDATE menu_items SET sort = ? WHERE id = ?", [($idx + 1) * 10, $siblings[$swapIdx]['id']]);
                        flash('菜单顺序已调整，前台立即生效');
                    } else {
                        flash($action === 'move_up' ? '已经是同级第一个' : '已经是同级最后一个');
                    }
                }
            }
        }
        adm_log('菜单导航', '更新菜单');
        redirect('admin/menus');
    }
    $linkTypes = ['home' => '首页', 'products' => '全部商品', 'category' => '分类（填 slug）', 'collection' => '专辑（填 slug）',
                  'product' => '商品（填 slug）', 'page' => '自定义页面（填 slug）', 'blog' => '博客列表',
                  'blog_post' => '博客文章（填 slug）', 'topic' => '活动专题（填 slug）', 'custom' => '外链/自定义 URL'];
    adm_header('菜单导航');
    echo '<p class="muted" style="margin:0 0 12px">拖动手柄排序：拖到行上/下调整顺序，拖到行中间成为子菜单（菜单最多 2 级）。保存后前台页头导航与大菜单顺序立即同步；手机上可用行内 ↑ ↓ ← → 按钮移动。</p>';
    echo '<p class="muted" style="margin:0 0 12px">页脚三列设置：SHOP 列用「页脚 SHOP 菜单」（为空时默认 All Products + 一级分类前 6 个），HELP 列用「页脚 HELP 菜单」，ACCOUNT 列用「页脚 ACCOUNT 菜单」（为空时默认账户链接）；列标题在装修→全局配置→⑧ 页脚修改。链接类型可选分类/专辑/页面/商品/外链。</p>';
    foreach (['main' => '主导航', 'footer_shop' => '页脚 SHOP 菜单', 'footer' => '页脚 HELP 菜单', 'footer_account' => '页脚 ACCOUNT 菜单'] as $loc => $name) {
        $menu = db_one("SELECT * FROM menus WHERE location = ?", [$loc]);
        if (!$menu) {
            db_exec("INSERT INTO menus (name, location) VALUES (?, ?)", [$name, $loc]);
            $menu = db_one("SELECT * FROM menus WHERE location = ?", [$loc]);
        }
        $items = $menu ? db_all("SELECT * FROM menu_items WHERE menu_id = ? ORDER BY sort ASC, id ASC", [$menu['id']]) : [];
        $tops = array_values(array_filter($items, function ($i) { return (int)$i['parent_id'] === 0; }));
        $children = [];
        foreach ($items as $i) if ((int)$i['parent_id'] !== 0) $children[(int)$i['parent_id']][] = $i;
        $ordered = [];
        foreach ($tops as $t) {
            $ordered[] = [$t, 1];
            foreach ($children[(int)$t['id']] ?? [] as $c) $ordered[] = [$c, 2];
        }
        // 父级已不存在的孤儿项也列出来，避免看不见删不掉
        $seen = array_map(function ($o) { return (int)$o[0]['id']; }, $ordered);
        foreach ($items as $i) if (!in_array((int)$i['id'], $seen, true)) $ordered[] = [$i, 1];
        echo '<section class="adm-box" style="padding:0;overflow:hidden"><h2 style="padding:16px 20px 0">' . $name . '</h2>'
            . '<div class="table-scroll"><div class="menu-list" data-menu-list="' . $loc . '">'
            . '<div class="menu-head"><span></span><span>名称</span><span>类型</span><span>链接值</span><span>上级</span><span>排序</span><span style="text-align:right">操作</span></div>';
        foreach ($ordered as list($it, $depth)) {
            echo '<form method="post" class="menu-row" draggable="false" data-menu-id="' . $it['id'] . '">' . csrf_field()
                . '<input type="hidden" name="id" value="' . $it['id'] . '">'
                . '<span class="menu-handle" data-drag-handle title="拖动排序/移动层级" aria-label="拖动">⠿</span>'
                . '<span class="menu-name-cell" style="padding-left:' . (($depth - 1) * 24) . 'px">'
                . ($depth > 1 ? '<span class="muted">↳</span>' : '')
                . '<input name="label" value="' . e($it['label']) . '"> <span class="tag">' . $depth . '级</span></span>'
                . '<span class="menu-hide-m"><select name="link_type">';
            foreach ($linkTypes as $k => $v) echo '<option value="' . $k . '"' . ($it['link_type'] === $k ? ' selected' : '') . '>' . $v . '</option>';
            echo '</select></span><span class="menu-hide-m"><input name="link_value" value="' . e($it['link_value']) . '"></span>'
                . '<span class="menu-hide-m"><select name="parent_id"><option value="0">顶级</option>';
            foreach ($tops as $t) {
                if ($t['id'] == $it['id']) continue;
                echo '<option value="' . $t['id'] . '"' . ($it['parent_id'] == $t['id'] ? ' selected' : '') . '>' . e($t['label']) . '</option>';
            }
            echo '</select></span><span class="menu-hide-m"><input name="sort" type="number" value="' . e($it['sort']) . '"></span>'
                . '<span class="row-actions"><span class="mv-btns">'
                . '<button name="action" value="move_up" title="同级上移">↑</button>'
                . '<button name="action" value="move_down" title="同级下移">↓</button>'
                . '<button name="action" value="promote" title="升级为顶级">←</button>'
                . '<button name="action" value="demote" title="降为上方同级的子菜单">→</button></span>'
                . '<button name="action" value="save">保存</button>'
                . '<button class="danger" name="action" value="delete" data-confirm="删除该菜单项？子菜单将上提为顶级。">删除</button>'
                . '</span></form>';
        }
        if (!$ordered) echo '<div class="adm-empty" style="padding:16px 20px">暂无菜单项</div>';
        echo '</div></div>'
            . '<form method="post" class="inline-form" style="padding:14px 20px 18px">' . csrf_field()
            . '<input type="hidden" name="location" value="' . $loc . '">'
            . '<input name="label" placeholder="新菜单项名称" required><select name="link_type">';
        foreach ($linkTypes as $k => $v) echo '<option value="' . $k . '">' . $v . '</option>';
        echo '</select><input name="link_value" placeholder="slug 或 URL"><input name="sort" type="number" value="0" title="排序" style="width:72px">'
            . '<select name="parent_id"><option value="0">顶级</option>';
        foreach ($tops as $t) echo '<option value="' . $t['id'] . '">↳ ' . e($t['label']) . '</option>';
        echo '</select><button class="btn primary" name="action" value="add">添加</button></form></section>';
    }
    echo '<script>(function(){'
        . 'var csrf=' . json_encode(csrf_token()) . ';var dragId=null,dragList=null;'
        . 'function clearMarks(){document.querySelectorAll(".menu-row.drop-before,.menu-row.drop-after,.menu-row.drop-inside")'
        . '.forEach(function(r){r.classList.remove("drop-before","drop-after","drop-inside");});}'
        . 'document.querySelectorAll(".menu-row").forEach(function(row){'
        . 'var handle=row.querySelector("[data-drag-handle]");'
        . 'handle.addEventListener("mousedown",function(){row.draggable=true;});'
        . 'handle.addEventListener("touchstart",function(){row.draggable=true;},{passive:true});'
        . 'row.addEventListener("dragstart",function(ev){dragId=row.dataset.menuId;dragList=row.closest("[data-menu-list]");'
        . 'row.classList.add("dragging");ev.dataTransfer.effectAllowed="move";'
        . 'try{ev.dataTransfer.setData("text/plain",dragId);}catch(e){}});'
        . 'row.addEventListener("dragend",function(){row.draggable=false;row.classList.remove("dragging");clearMarks();dragId=null;dragList=null;});'
        . 'row.addEventListener("dragover",function(ev){'
        . 'if(!dragId||row.dataset.menuId===dragId||row.closest("[data-menu-list]")!==dragList)return;ev.preventDefault();'
        . 'var r=row.getBoundingClientRect();var y=(ev.clientY-r.top)/r.height;'
        . 'clearMarks();row.classList.add(y<0.3?"drop-before":(y>0.7?"drop-after":"drop-inside"));'
        . 'row.dataset.dropPos=y<0.3?"before":(y>0.7?"after":"inside");});'
        . 'row.addEventListener("dragleave",function(){row.classList.remove("drop-before","drop-after","drop-inside");});'
        . 'row.addEventListener("drop",function(ev){ev.preventDefault();'
        . 'if(!dragId||row.dataset.menuId===dragId||row.closest("[data-menu-list]")!==dragList)return;'
        . 'var pos=row.dataset.dropPos||"after";var targetId=row.dataset.menuId;var id=dragId;clearMarks();'
        . 'var fd=new FormData();fd.append("action","move");fd.append("_csrf",csrf);'
        . 'fd.append("id",id);fd.append("target_id",targetId);fd.append("position",pos);'
        . 'fetch(' . json_encode(url('admin/menus')) . ',{method:"POST",body:fd,credentials:"same-origin"})'
        . '.then(function(r){return r.json();}).then(function(j){'
        . 'if(j.ok){location.reload();}else{alert(j.error||"移动失败");}})'
        . '.catch(function(){alert("网络错误，菜单未移动");});});'
        . '});})();</script>';
    adm_footer();
}
function adm_home_seo() {
    adm_require_perm('home-seo');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        foreach (['home_seo_title', 'home_seo_desc', 'home_seo_keywords', 'home_seo_image'] as $k) {
            save_setting($k, trim($_POST[$k] ?? ''));
        }
        adm_log('首页SEO', '更新首页 SEO 设置');
        flash('首页 SEO 已保存，前台首页 head 立即生效');
        redirect('admin/home-seo');
    }
    adm_header('首页SEO');
    echo '<form method="post" class="adm-form">' . csrf_field() . '<section class="adm-box">'
        . '<label>首页标题（title，留空用店铺名）<input name="home_seo_title" value="' . e(setting('home_seo_title')) . '"></label>'
        . '<label>Meta 描述<textarea name="home_seo_desc" rows="2">' . e(setting('home_seo_desc')) . '</textarea></label>'
        . '<label>关键词（逗号分隔）<input name="home_seo_keywords" value="' . e(setting('home_seo_keywords')) . '"></label>'
        . adm_image_picker('home_seo_image', setting('home_seo_image'), '分享图（og:image）')
        . '<p class="muted">谷歌预览：</p><div class="seo-preview"><div class="seo-url">' . e($_SERVER['HTTP_HOST'] ?? '') . '</div>'
        . '<div class="seo-title">' . e(setting('home_seo_title') ?: setting('store_name')) . '</div>'
        . '<div class="seo-desc">' . e(setting('home_seo_desc')) . '</div></div>'
        . '<p><button class="btn primary" type="submit">保存</button></p></section></form>';
    adm_footer();
}
function adm_domains() {
    adm_require_perm('domains');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        save_setting('primary_domain', trim($_POST['primary_domain'] ?? ''));
        adm_log('域名管理', '设置主域名 ' . trim($_POST['primary_domain'] ?? ''));
        flash('主域名已保存（仅记录与展示，解析与证书需按下方步骤在域名商/宝塔完成）');
        redirect('admin/domains');
    }
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    adm_header('域名管理');
    echo '<div class="adm-cards">'
        . '<div class="adm-card"><span>当前访问域名</span><strong style="font-size:18px">' . e($host) . '</strong><em>' . ($isHttps ? 'HTTPS 已启用' : '当前为 HTTP，建议开启 SSL') . '</em></div>'
        . '<div class="adm-card"><span>主域名（配置记录）</span><strong style="font-size:18px">' . e(setting('primary_domain') ?: '未设置') . '</strong><em>用于邮件/分享链接等展示</em></div></div>'
        . '<form method="post" class="adm-form">' . csrf_field() . '<section class="adm-box"><h2>设置主域名</h2>'
        . '<label>主域名（如 www.example.com）<input name="primary_domain" value="' . e(setting('primary_domain')) . '"></label>'
        . '<p><button class="btn primary" type="submit">保存</button></p></section></form>'
        . '<section class="adm-box"><h2>绑定自定义域名步骤</h2><ol class="steps">'
        . '<li>在域名商后台添加解析：<code>www</code> 记录类型 <code>CNAME</code> 指向服务器域名，或 <code>@</code> 记录类型 <code>A</code> 指向服务器公网 IP。</li>'
        . '<li>宝塔面板 → 网站 → 你的站点 → 域名管理，添加该域名并保存。</li>'
        . '<li>宝塔 → 站点 → SSL → Let\'s Encrypt，勾选域名一键申请免费证书，并开启「强制 HTTPS」。</li>'
        . '<li>回到本页把主域名填上保存；旧域名可在宝塔做 301 跳转到主域名。</li></ol>'
        . '<p class="muted">说明：自部署版没有平台子域名池，证书由 Let\'s Encrypt 免费签发，本页不假装自动签发。</p></section>';
    adm_footer();
}
function adm_topics() {
    adm_require_perm('topics');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        $id = (int)($_POST['id'] ?? 0);
        if ($action === 'delete') {
            db_exec("DELETE FROM topics WHERE id = ?", [$id]);
            flash('专题页已删除');
            redirect('admin/topics');
        }
        $title = trim($_POST['title'] ?? '');
        if ($title === '') { flash('专题标题不能为空', 'error'); redirect('admin/topics'); }
        $slug = slugify($_POST['slug'] ?? $title);
        $exists = db_one("SELECT id FROM topics WHERE slug = ? AND id != ?", [$slug, $id]);
        if ($exists) $slug .= '-' . substr(md5(uniqid('', true)), 0, 4);
        $data = [$title, $slug, trim($_POST['banner'] ?? ''), trim($_POST['subtitle'] ?? ''), $_POST['body'] ?? '',
                 implode(',', array_map('intval', $_POST['product_ids'] ?? [])),
                 ($_POST['status'] ?? 'active') === 'draft' ? 'draft' : 'active',
                 trim($_POST['seo_title'] ?? ''), trim($_POST['seo_desc'] ?? '')];
        if ($id) {
            db_exec("UPDATE topics SET title=?, slug=?, banner=?, subtitle=?, body=?, product_ids=?, status=?, seo_title=?, seo_desc=? WHERE id=?",
                array_merge($data, [$id]));
        } else {
            db_exec("INSERT INTO topics (title, slug, banner, subtitle, body, product_ids, status, seo_title, seo_desc) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)", $data);
            global $DB;
            $id = $DB->lastInsertId();
        }
        adm_log('活动专题页', '保存专题 ' . $title);
        flash('专题页已保存，前台 /topics/' . $slug . ' 可访问');
        redirect('admin/topics?edit=' . $id);
    }
    $editId = (int)($_GET['edit'] ?? 0);
    $edit = $editId ? db_one("SELECT * FROM topics WHERE id = ?", [$editId]) : null;
    $rows = db_all("SELECT * FROM topics ORDER BY id DESC");
    $products = db_all("SELECT id, title, price, image FROM products WHERE status = 'active' ORDER BY id");
    $selected = $edit ? array_map('intval', explode(',', (string)$edit['product_ids'])) : [];
    adm_header('活动专题页', '<a class="btn primary" href="' . url('admin/topics') . '">+ 新建专题</a>');
    echo '<section class="adm-box"><table class="adm-table"><tr><th>专题</th><th>商品数</th><th>状态</th><th>链接</th><th>操作</th></tr>';
    foreach ($rows as $r) {
        echo '<tr><td><strong>' . e($r['title']) . '</strong><br><span class="muted">/topics/' . e($r['slug']) . '</span></td>'
            . '<td>' . count(array_filter(explode(',', (string)$r['product_ids']))) . '</td>'
            . '<td>' . ($r['status'] === 'active' ? adm_badge('上架', 'st-paid') : adm_badge('草稿')) . '</td>'
            . '<td><a href="' . url('topics/' . $r['slug']) . '" target="_blank">打开</a></td>'
            . '<td class="row-actions"><a href="' . url('admin/topics?edit=' . $r['id']) . '">编辑</a>'
            . '<form method="post" onsubmit="return confirm(\'删除该专题？\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button class="danger" name="action" value="delete">删除</button></form></td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="5" class="muted">暂无专题</td></tr>';
    echo '</table></section>';
    $t = $edit ?: ['id' => 0, 'title' => '', 'slug' => '', 'banner' => '', 'subtitle' => '', 'body' => '',
                   'status' => 'active', 'seo_title' => '', 'seo_desc' => ''];
    echo '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$t['id'] . '">'
        . '<section class="adm-box"><h2>' . ($edit ? '编辑专题' : '新建专题') . '</h2>'
        . '<div class="grid2"><label>标题<input name="title" value="' . e($t['title']) . '" required></label>'
        . '<label>slug<input name="slug" value="' . e($t['slug']) . '"></label></div>'
        . '<div class="grid2">' . adm_image_picker('banner', $t['banner'] ?? '', '横幅图')
        . '<label>副标题<input name="subtitle" value="' . e($t['subtitle'] ?? '') . '"></label></div>'
        . '<label>文案<textarea name="body" rows="4">' . e($t['body']) . '</textarea></label>'
        . '<label>选品</label><input type="search" placeholder="搜索商品…" data-check-filter style="margin-bottom:8px">'
        . '<div class="check-grid check-grid-scroll" data-check-grid>';
    foreach ($products as $p) {
        echo '<label class="check"><input type="checkbox" name="product_ids[]" value="' . $p['id'] . '"'
            . (in_array($p['id'], $selected) ? ' checked' : '') . '><img src="' . e(img_src(product_image($p))) . '" alt="" loading="lazy">'
            . e($p['title']) . '（' . money($p['price']) . '）</label>';
    }
    echo '</div><div class="grid3"><label>状态<select name="status"><option value="active"' . ($t['status'] === 'active' ? ' selected' : '') . '>上架</option><option value="draft"' . ($t['status'] === 'draft' ? ' selected' : '') . '>草稿</option></select></label>'
        . '<label>SEO 标题<input name="seo_title" value="' . e($t['seo_title'] ?? '') . '"></label>'
        . '<label>SEO 描述<input name="seo_desc" value="' . e($t['seo_desc'] ?? '') . '"></label></div>'
        . '<p><button class="btn primary" type="submit">保存专题</button></p></section></form>';
    adm_footer();
}
function adm_ab_tests() {
    adm_require_perm('ab-test');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        $id = (int)($_POST['id'] ?? 0);
        if ($action === 'delete') {
            db_exec("DELETE FROM ab_tests WHERE id = ?", [$id]);
            flash('A/B 测试已删除');
            redirect('admin/ab-test');
        }
        $name = trim($_POST['name'] ?? '');
        if ($name === '') { flash('测试名称不能为空', 'error'); redirect('admin/ab-test'); }
        $slug = slugify($_POST['slug'] ?? $name);
        $exists = db_one("SELECT id FROM ab_tests WHERE slug = ? AND id != ?", [$slug, $id]);
        if ($exists) $slug .= '-' . substr(md5(uniqid('', true)), 0, 4);
        $data = [$name, $slug, trim($_POST['title_a'] ?? ''), $_POST['body_a'] ?? '', trim($_POST['image_a'] ?? ''),
                 trim($_POST['title_b'] ?? ''), $_POST['body_b'] ?? '', trim($_POST['image_b'] ?? ''),
                 trim($_POST['button_text'] ?? 'Shop now'), trim($_POST['button_url'] ?? 'products'),
                 max(0, min(100, (int)($_POST['traffic_b'] ?? 50))), isset($_POST['active']) ? 1 : 0];
        if ($id) {
            db_exec("UPDATE ab_tests SET name=?, slug=?, title_a=?, body_a=?, image_a=?, title_b=?, body_b=?, image_b=?, button_text=?, button_url=?, traffic_b=?, active=? WHERE id=?",
                array_merge($data, [$id]));
        } else {
            db_exec("INSERT INTO ab_tests (name, slug, title_a, body_a, image_a, title_b, body_b, image_b, button_text, button_url, traffic_b, active)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)", $data);
            global $DB;
            $id = $DB->lastInsertId();
        }
        adm_log('落地页A/B', '保存测试 ' . $name);
        flash('A/B 测试已保存，落地页 /landing/' . $slug);
        redirect('admin/ab-test?edit=' . $id);
    }
    $editId = (int)($_GET['edit'] ?? 0);
    $edit = $editId ? db_one("SELECT * FROM ab_tests WHERE id = ?", [$editId]) : null;
    $rows = db_all("SELECT * FROM ab_tests ORDER BY id DESC");
    adm_header('落地页A/B', '<a class="btn primary" href="' . url('admin/ab-test') . '">+ 新建测试</a>');
    echo '<section class="adm-box"><p class="muted" style="margin-top:0">访客打开落地页时按流量比例随机分到 A/B 版并用 cookie 固定版本；访问、加购、订单按版本统计转化。</p>'
        . '<table class="adm-table"><tr><th>测试</th><th>B 版流量</th><th>状态</th><th>A 版 访问/加购/订单</th><th>B 版 访问/加购/订单</th><th>链接</th><th>操作</th></tr>';
    foreach ($rows as $r) {
        $stats = [];
        foreach (['A', 'B'] as $v) {
            $s = db_one("SELECT COUNT(DISTINCT CASE WHEN event='pageview' THEN session_id END) AS views,
                                COUNT(DISTINCT CASE WHEN event='add_to_cart' THEN session_id END) AS carts,
                                COUNT(DISTINCT CASE WHEN event='purchase' THEN session_id END) AS orders
                         FROM events WHERE ab_test_id = ? AND ab_variant = ?", [$r['id'], $v]);
            $conv = round(safe_div($s['orders'], $s['views']) * 100, 1);
            $stats[$v] = (int)$s['views'] . ' / ' . (int)$s['carts'] . ' / ' . (int)$s['orders'] . '（转化 ' . $conv . '%）';
        }
        echo '<tr><td><strong>' . e($r['name']) . '</strong><br><span class="muted">/landing/' . e($r['slug']) . '</span></td>'
            . '<td>' . (int)$r['traffic_b'] . '%</td>'
            . '<td>' . ($r['active'] ? adm_badge('运行中', 'st-paid') : adm_badge('停用')) . '</td>'
            . '<td>' . $stats['A'] . '</td><td>' . $stats['B'] . '</td>'
            . '<td><a href="' . url('landing/' . $r['slug']) . '" target="_blank">打开</a></td>'
            . '<td class="row-actions"><a href="' . url('admin/ab-test?edit=' . $r['id']) . '">编辑</a>'
            . '<form method="post" onsubmit="return confirm(\'删除该测试？\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button class="danger" name="action" value="delete">删除</button></form></td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="7" class="muted">暂无 A/B 测试</td></tr>';
    echo '</table></section>';
    $t = $edit ?: ['id' => 0, 'name' => '', 'slug' => '', 'title_a' => '', 'body_a' => '', 'image_a' => '',
                   'title_b' => '', 'body_b' => '', 'image_b' => '', 'button_text' => 'Shop now',
                   'button_url' => 'products', 'traffic_b' => 50, 'active' => 1];
    echo '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$t['id'] . '">'
        . '<section class="adm-box"><h2>' . ($edit ? '编辑测试' : '新建测试') . '</h2>'
        . '<div class="grid2"><label>测试名称<input name="name" value="' . e($t['name']) . '" required></label>'
        . '<label>slug<input name="slug" value="' . e($t['slug']) . '"></label></div>'
        . '<div class="grid2"><div><h3>A 版</h3><label>标题<input name="title_a" value="' . e($t['title_a']) . '"></label>'
        . '<label>文案<textarea name="body_a" rows="3">' . e($t['body_a']) . '</textarea></label>'
        . '<label>横幅图<input name="image_a" value="' . e($t['image_a'] ?? '') . '"></label></div>'
        . '<div><h3>B 版</h3><label>标题<input name="title_b" value="' . e($t['title_b']) . '"></label>'
        . '<label>文案<textarea name="body_b" rows="3">' . e($t['body_b']) . '</textarea></label>'
        . '<label>横幅图<input name="image_b" value="' . e($t['image_b'] ?? '') . '"></label></div></div>'
        . '<div class="grid3"><label>按钮文字<input name="button_text" value="' . e($t['button_text']) . '"></label>'
        . '<label>按钮链接（站内路径或 URL）<input name="button_url" value="' . e($t['button_url']) . '"></label>'
        . '<label>B 版流量 %<input type="number" min="0" max="100" name="traffic_b" value="' . e($t['traffic_b']) . '"></label></div>'
        . '<label class="check"><input type="checkbox" name="active" value="1"' . ($t['active'] ? ' checked' : '') . '> 启用</label>'
        . '<p><button class="btn primary" type="submit">保存测试</button></p></section></form>';
    adm_footer();
}

// ================= 店铺设置：物流分区 / 税费 / 支付 / 系统扩展 =================
function adm_shipping_zones_v11() {
    adm_require_perm('set-shipping');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        $id = (int)($_POST['id'] ?? 0);
        if ($action === 'delete') {
            db_exec("DELETE FROM shipping_zones WHERE id = ?", [$id]);
            flash('物流区域已删除');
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
                     (int)($_POST['sort'] ?? 0)];
            if ($data[0] === '') { flash('区域名称不能为空', 'error'); redirect('admin/shipping'); }
            if ($id) {
                db_exec("UPDATE shipping_zones SET name=?, countries=?, standard_fee=?, express_fee=?, free_threshold=?, weight_tiers=?, sort=? WHERE id=?",
                    array_merge($data, [$id]));
            } else {
                db_exec("INSERT INTO shipping_zones (name, countries, standard_fee, express_fee, free_threshold, weight_tiers, sort) VALUES (?, ?, ?, ?, ?, ?, ?)", $data);
            }
            adm_log('物流设置', '保存物流区域 ' . $data[0]);
            flash('物流区域已保存，结账按收货国家匹配');
        }
        redirect('admin/shipping');
    }
    $editId = (int)($_GET['edit'] ?? 0);
    $edit = $editId ? db_one("SELECT * FROM shipping_zones WHERE id = ?", [$editId]) : null;
    $rows = db_all("SELECT * FROM shipping_zones ORDER BY sort ASC, id ASC");
    adm_header('物流设置', '<a class="btn primary" href="' . url('admin/shipping') . '">+ 新建区域</a>');
    echo '<section class="adm-box"><p class="muted" style="margin-top:0">按收货国家匹配区域（国家名与结账填写一致，逗号分隔；<code>*</code> 为全球兜底区）。重量阶梯每行「上限kg:运费」，商品需填重量才生效，命中阶梯时标准运费按阶梯价。</p>'
        . '<table class="adm-table"><tr><th>区域</th><th>国家</th><th>标准</th><th>快递</th><th>免邮门槛</th><th>重量阶梯</th><th>操作</th></tr>';
    foreach ($rows as $r) {
        $tiers = json_decode($r['weight_tiers'] ?? '', true) ?: [];
        $tierText = [];
        foreach ($tiers as $t) $tierText[] = '≤' . $t['max_kg'] . 'kg: ' . money($t['fee']);
        echo '<tr><td><strong>' . e($r['name']) . '</strong></td><td>' . e($r['countries']) . '</td>'
            . '<td>' . money($r['standard_fee']) . '</td><td>' . money($r['express_fee']) . '</td>'
            . '<td>' . ($r['free_threshold'] > 0 ? money($r['free_threshold']) : '不免邮') . '</td>'
            . '<td class="muted">' . e(implode('；', $tierText) ?: '-') . '</td>'
            . '<td class="row-actions"><a href="' . url('admin/shipping?edit=' . $r['id']) . '">编辑</a>'
            . '<form method="post" onsubmit="return confirm(\'删除该区域？\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button class="danger" name="action" value="delete">删除</button></form></td></tr>';
    }
    echo '</table></section>';
    $z = $edit ?: ['id' => 0, 'name' => '', 'countries' => '', 'standard_fee' => 6.90, 'express_fee' => 14.90,
                   'free_threshold' => 75, 'weight_tiers' => '', 'sort' => 0];
    $tierLines = '';
    foreach ((json_decode($z['weight_tiers'] ?? '', true) ?: []) as $t) $tierLines .= $t['max_kg'] . ':' . $t['fee'] . "\n";
    echo '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$z['id'] . '">'
        . '<section class="adm-box"><h2>' . ($edit ? '编辑区域' : '新建区域') . '</h2>'
        . '<div class="grid2"><label>区域名称<input name="name" value="' . e($z['name']) . '" required placeholder="如 北美区"></label>'
        . '<label>国家（逗号分隔，* = 全球兜底）<input name="countries" value="' . e($z['countries']) . '" placeholder="United States, Canada"></label></div>'
        . '<div class="grid3"><label>标准运费<input type="number" step="0.01" name="standard_fee" value="' . e($z['standard_fee']) . '"></label>'
        . '<label>快递运费<input type="number" step="0.01" name="express_fee" value="' . e($z['express_fee']) . '"></label>'
        . '<label>免邮门槛（0=不免邮）<input type="number" step="0.01" name="free_threshold" value="' . e($z['free_threshold']) . '"></label></div>'
        . '<label>重量阶梯（每行 上限kg:运费，可空）<textarea name="weight_tiers" rows="3" placeholder="0.5:4.90&#10;1:6.90&#10;2:9.90">' . e(trim($tierLines)) . '</textarea></label>'
        . '<label>排序<input type="number" name="sort" value="' . e($z['sort']) . '"></label>'
        . '<p><button class="btn primary" type="submit">保存区域</button></p></section></form>';
    adm_footer();
}
function adm_tax_v11() {
    adm_require_perm('tax');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        if ($action === 'included') {
            save_setting('tax_included', isset($_POST['tax_included']) ? '1' : '0');
            flash('含税设置已保存');
        } elseif ($action === 'delete') {
            db_exec("DELETE FROM tax_rates WHERE id = ?", [(int)$_POST['id']]);
            flash('税率已删除');
        } elseif ($action === 'toggle') {
            $r = db_one("SELECT active FROM tax_rates WHERE id = ?", [(int)$_POST['id']]);
            db_exec("UPDATE tax_rates SET active = ? WHERE id = ?", [$r['active'] ? 0 : 1, (int)$_POST['id']]);
            flash('税率状态已更新');
        } else {
            $country = trim($_POST['country'] ?? '');
            if ($country === '') { flash('请填国家', 'error'); redirect('admin/tax'); }
            $id = (int)($_POST['id'] ?? 0);
            if ($id) db_exec("UPDATE tax_rates SET country = ?, rate = ?, active = ? WHERE id = ?",
                [$country, (float)$_POST['rate'], isset($_POST['active']) ? 1 : 0, $id]);
            else db_exec("INSERT INTO tax_rates (country, rate, active) VALUES (?, ?, ?)",
                [$country, (float)$_POST['rate'], isset($_POST['active']) ? 1 : 0]);
            adm_log('税费设置', '保存税率 ' . $country);
            flash('税率已保存，结账按收货国家计税');
        }
        redirect('admin/tax');
    }
    $rows = db_all("SELECT * FROM tax_rates ORDER BY country ASC");
    adm_header('税费设置');
    echo '<form method="post" class="adm-form">' . csrf_field() . '<section class="adm-box"><h2>计税方式</h2>'
        . '<label class="check"><input type="checkbox" name="tax_included" value="1"' . (setting('tax_included', '0') === '1' ? ' checked' : '') . '> 商品价格含税（结账只展示税额不另加；不勾选则在结账加收）</label>'
        . '<p><button class="btn primary" name="action" value="included">保存计税方式</button></p></section></form>'
        . '<section class="adm-box"><form method="post" class="inline-form">' . csrf_field()
        . '<input name="country" placeholder="国家（与结账填写一致，如 Germany）" required>'
        . '<input name="rate" type="number" step="0.001" placeholder="税率 %" required>'
        . '<label class="check"><input type="checkbox" name="active" value="1" checked> 启用</label>'
        . '<button class="btn primary" name="action" value="add">添加税率</button></form></section>'
        . '<section class="adm-box"><table class="adm-table"><tr><th>国家</th><th>税率</th><th>状态</th><th>操作</th></tr>';
    foreach ($rows as $r) {
        echo '<tr><td>' . e($r['country']) . '</td><td>' . e($r['rate']) . '%</td>'
            . '<td>' . ($r['active'] ? adm_badge('启用', 'st-paid') : adm_badge('停用')) . '</td>'
            . '<td class="row-actions"><form method="post">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button name="action" value="toggle">' . ($r['active'] ? '停用' : '启用') . '</button></form>'
            . '<form method="post" onsubmit="return confirm(\'删除该税率？\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button class="danger" name="action" value="delete">删除</button></form></td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="4" class="muted">暂无税率</td></tr>';
    echo '</table></section>';
    adm_footer();
}
function adm_payment_settings_v11() {
    adm_require_perm('set-payment');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        foreach (($_POST['methods'] ?? []) as $id => $m) {
            db_exec("UPDATE payment_methods SET name = ?, enabled = ?, sort = ?, instructions = ? WHERE id = ?",
                [trim($m['name'] ?? ''), isset($m['enabled']) ? 1 : 0, (int)($m['sort'] ?? 0), $m['instructions'] ?? '', (int)$id]);
        }
        // 同步旧设置位（兼容成功页等旧逻辑）
        save_setting('payment_manual_instructions', trim($_POST['payment_manual_instructions'] ?? ''));
        save_setting('paypal_email', trim($_POST['paypal_email'] ?? ''));
        adm_log('支付设置', '更新支付方式');
        flash('支付设置已保存，结账页按启用项展示');
        redirect('admin/payment');
    }
    $rows = db_all("SELECT * FROM payment_methods ORDER BY sort ASC, id ASC");
    adm_header('支付设置');
    echo '<form method="post" class="adm-form">' . csrf_field()
        . '<section class="adm-box"><p class="muted" style="margin-top:0">买家下单后按付款说明完成付款，请在订单管理中确认收款并更新订单状态。</p>'
        . '<table class="adm-table"><tr><th>启用</th><th>代码</th><th>结账展示名</th><th>排序</th><th>付款说明（结账页展示）</th></tr>';
    foreach ($rows as $r) {
        echo '<tr><td><input type="checkbox" name="methods[' . $r['id'] . '][enabled]" value="1"' . ($r['enabled'] ? ' checked' : '') . '></td>'
            . '<td><code>' . e($r['code']) . '</code></td>'
            . '<td><input name="methods[' . $r['id'] . '][name]" value="' . e($r['name']) . '"></td>'
            . '<td><input type="number" name="methods[' . $r['id'] . '][sort]" value="' . e($r['sort']) . '" style="width:64px"></td>'
            . '<td><textarea name="methods[' . $r['id'] . '][instructions]" rows="2">' . e($r['instructions']) . '</textarea></td></tr>';
    }
    echo '</table></section><section class="adm-box"><h2>收款信息</h2>'
        . '<label>手动支付说明（下单成功页展示）<textarea name="payment_manual_instructions" rows="3">' . e(setting('payment_manual_instructions')) . '</textarea></label>'
        . '<label>PayPal 收款邮箱<input name="paypal_email" value="' . e(setting('paypal_email')) . '" placeholder="you@example.com"></label>'
        . '<p><button class="btn primary" type="submit">保存支付设置</button></p></section></form>';
    adm_footer();
}
function adm_system_extras() {
    // 系统设置扩展区（像素/购物习惯/邮件/SMTP/积分等级），由 adm_settings 调用渲染
    $v = function ($k, $d = '') { return e(setting($k, $d)); };
    $chk = function ($k, $d = '0') { return setting($k, $d) === '1' ? ' checked' : ''; };
    echo '<section class="adm-box" id="sec-pixel"><h2>广告像素（填 ID 即在前台埋点）</h2>'
        . '<p class="muted">自动上报 PageView / 查看商品 / 加购 / 发起结账 / 购买事件。留空不加载对应脚本。</p>'
        . '<div class="grid2"><label>Meta (Facebook) Pixel ID<input name="pixel_meta" value="' . $v('pixel_meta') . '"></label>'
        . '<label>Google Ads ID<input name="pixel_google_ads" value="' . $v('pixel_google_ads') . '" placeholder="AW-xxxxxxxxx"></label></div>'
        . '<div class="grid2"><label>TikTok Pixel ID<input name="pixel_tiktok" value="' . $v('pixel_tiktok') . '"></label>'
        . '<label>GA4 衡量 ID<input name="pixel_ga4" value="' . $v('pixel_ga4') . '" placeholder="G-xxxxxxxxxx"></label></div>'
        . '<label>GTM 容器 ID<input name="pixel_gtm" value="' . $v('pixel_gtm') . '" placeholder="GTM-xxxxxxx"></label></section>'
        . '<section class="adm-box" id="sec-habits"><h2>购物习惯</h2>'
        . '<label class="check"><input type="checkbox" name="habit_guest_checkout" value="1"' . $chk('habit_guest_checkout', '1') . '> 允许游客结账（关闭则必须登录）</label>'
        . '<label class="check"><input type="checkbox" name="habit_phone_required" value="1"' . $chk('habit_phone_required') . '> 结账电话必填</label>'
        . '<label class="check"><input type="checkbox" name="habit_order_note" value="1"' . $chk('habit_order_note', '1') . '> 显示订单备注框</label>'
        . '<label class="check"><input type="checkbox" name="habit_tip" value="1"' . $chk('habit_tip') . '> 结账小费选项（0/5/10/15%）</label>'
        . '<label class="check"><input type="checkbox" name="habit_agree_terms" value="1"' . $chk('habit_agree_terms') . '> 必须勾选同意条款才能下单</label></section>'
        . '<section class="adm-box" id="sec-email"><h2>邮件通知与 SMTP</h2>'
        . '<p class="muted">配置 SMTP 后系统将自动发送通知邮件；未配置时可复制恢复链接手动跟进弃单。模板变量：{{order_no}} {{name}} {{total}} {{tracking_no}} {{store_name}}。</p>'
        . '<div class="grid3"><label>SMTP 主机<input name="smtp_host" value="' . $v('smtp_host') . '" placeholder="smtp.example.com"></label>'
        . '<label>端口<input name="smtp_port" value="' . $v('smtp_port', '465') . '"></label>'
        . '<label>发件人<input name="smtp_from" value="' . $v('smtp_from') . '" placeholder="store@example.com"></label></div>'
        . '<div class="grid2"><label>SMTP 账号<input name="smtp_user" value="' . $v('smtp_user') . '"></label>'
        . '<label>SMTP 密码/授权码<input type="password" name="smtp_pass" value="' . $v('smtp_pass') . '" autocomplete="new-password"></label></div>'
        . '<div class="grid2"><label>订单确认邮件标题<input name="email_order_subject" value="' . $v('email_order_subject') . '"></label>'
        . '<label>发货邮件标题<input name="email_ship_subject" value="' . $v('email_ship_subject') . '"></label></div>'
        . '<label>订单确认邮件正文<textarea name="email_order_body" rows="4">' . $v('email_order_body') . '</textarea></label>'
        . '<label>发货邮件正文<textarea name="email_ship_body" rows="4">' . $v('email_ship_body') . '</textarea></label></section>'
        . '<section class="adm-box" id="sec-points"><h2>积分与会员等级</h2><div class="grid3">'
        . '<label>每消费 1 元得积分<input type="number" step="0.1" name="points_per_dollar" value="' . $v('points_per_dollar', '1') . '"></label>'
        . '<label>Silver 门槛（累计消费）<input type="number" step="0.01" name="level_silver" value="' . $v('level_silver', '200') . '"></label>'
        . '<label>Gold 门槛<input type="number" step="0.01" name="level_gold" value="' . $v('level_gold', '500') . '"></label></div>'
        . '<label>VIP 门槛<input type="number" step="0.01" name="level_vip" value="' . $v('level_vip', '1000') . '"></label></section>';
}

// ================= 员工管理 =================
function adm_perm_groups() {
    return [
        'dashboard' => '概览', 'orders' => '订单', 'abandoned' => '弃单',
        'products' => '商品管理', 'collections' => '商品专辑', 'reviews' => '商品评论',
        'favorites' => '商品收藏', 'tags' => '商品标签', 'categories' => '商品分类',
        'customers' => '顾客', 'points' => '积分',
        'full-reduction' => '满减活动', 'coupons' => '优惠码', 'shipping-discount' => '运费折扣',
        'data-realtime' => '数据-实时数据', 'data-ops' => '数据-运营数据', 'data-product-detail' => '数据-商品详情数据',
        'data-page-views' => '数据-页面访问统计', 'data-page-product' => '数据-页面商品转化', 'data-apps' => '数据-应用统计',
        'data-landing' => '数据-落地页转化', 'data-conversion' => '数据-转化率详情', 'data-email' => '数据-邮件详情数据',
        'data-ab' => '数据-A/B测试分析',
        'blog' => '博客管理', 'blog-collections' => '博客专辑',
        'themes' => '主题装修', 'menus' => '菜单导航', 'pages' => '自定义页面', 'home-seo' => '首页SEO',
        'domains' => '域名管理', 'topics' => '活动专题页', 'ab-test' => '落地页A/B',
        'set-shipping' => '物流设置', 'tax' => '税费设置', 'set-payment' => '支付设置', 'set-system' => '系统设置',
        'staff' => '员工管理', 'materials' => '素材管理', 'tasks' => '任务列表',
        'import-export' => '导入导出', 'logs' => '操作记录', 'apps' => '应用中心',
    ];
}
function adm_role_presets() {
    return [
        'super' => ['超级管理员', []],
        'operator' => ['运营', ['dashboard', 'orders', 'abandoned', 'products', 'collections', 'reviews', 'favorites', 'tags', 'categories', 'customers', 'points', 'full-reduction', 'coupons', 'shipping-discount', 'data-realtime', 'data-ops', 'data-product-detail', 'data-page-views', 'data-page-product', 'data-apps', 'data-landing', 'data-conversion', 'data-email', 'data-ab', 'blog', 'blog-collections', 'themes', 'menus', 'pages', 'home-seo', 'topics', 'ab-test', 'materials', 'apps']],
        'support' => ['客服', ['dashboard', 'orders', 'abandoned', 'customers', 'reviews']],
        'custom' => ['自定义', []],
    ];
}
function adm_staff_v11() {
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
                db_exec("UPDATE admins SET active = ? WHERE id = ?", [$a['active'] ? 0 : 1, $id]);
                flash('员工状态已更新');
            }
        } else {
            $username = trim($_POST['username'] ?? '');
            $role = $_POST['role'] ?? 'operator';
            $presets = adm_role_presets();
            if (!isset($presets[$role])) $role = 'operator';
            $perms = $_POST['perms'] ?? ($presets[$role][1] ?? []);
            if ($role !== 'custom' && empty($_POST['perms'])) $perms = $presets[$role][1];
            if ($username === '') { flash('账号不能为空', 'error'); redirect('admin/staff'); }
            if ($id) {
                db_exec("UPDATE admins SET role = ?, permissions = ?, active = ? WHERE id = ?",
                    [$role, json_encode(array_values($perms)), isset($_POST['active']) ? 1 : 0, $id]);
                if (!empty($_POST['password'])) {
                    if (strlen($_POST['password']) < 6) { flash('密码至少 6 位，未修改密码', 'error'); redirect('admin/staff?edit=' . $id); }
                    db_exec("UPDATE admins SET password_hash = ? WHERE id = ?", [password_hash($_POST['password'], PASSWORD_DEFAULT), $id]);
                }
                flash('员工已保存');
            } else {
                if (strlen($_POST['password'] ?? '') < 6) { flash('初始密码至少 6 位', 'error'); redirect('admin/staff'); }
                if (db_one("SELECT id FROM admins WHERE username = ?", [$username])) { flash('账号已存在', 'error'); redirect('admin/staff'); }
                db_exec("INSERT INTO admins (username, password_hash, role, permissions, active) VALUES (?, ?, ?, ?, ?)",
                    [$username, password_hash($_POST['password'], PASSWORD_DEFAULT), $role,
                     json_encode(array_values($perms)), isset($_POST['active']) ? 1 : 0]);
                flash('员工账号已创建');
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
    echo '<section class="adm-box"><table class="adm-table"><tr><th>账号</th><th>角色</th><th>权限数</th><th>状态</th><th>最近登录</th><th>操作</th></tr>';
    foreach ($rows as $r) {
        $perms = json_decode($r['permissions'] ?? '[]', true) ?: [];
        echo '<tr><td><strong>' . e($r['username']) . '</strong>' . ($r['id'] == $_SESSION['admin_id'] ? ' <span class="tag">我</span>' : '') . '</td>'
            . '<td>' . e($presets[$r['role']][0] ?? $r['role']) . '</td>'
            . '<td>' . ($r['role'] === 'super' ? '全部' : count($perms) . ' 项') . '</td>'
            . '<td>' . ($r['active'] ? adm_badge('启用', 'st-paid') : adm_badge('禁用', 'st-cancelled')) . '</td>'
            . '<td>' . adm_dt($r['last_login'] ?? null) . '</td>'
            . '<td class="row-actions"><a href="' . url('admin/staff?edit=' . $r['id']) . '">编辑</a>'
            . '<form method="post">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button name="action" value="toggle">' . ($r['active'] ? '禁用' : '启用') . '</button></form>'
            . '<form method="post" onsubmit="return confirm(\'删除该员工账号？\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $r['id'] . '"><button class="danger" name="action" value="delete">删除</button></form></td></tr>';
    }
    echo '</table></section>';
    $a = $edit ?: ['id' => 0, 'username' => '', 'role' => 'operator', 'permissions' => '[]', 'active' => 1];
    $editPerms = json_decode($a['permissions'] ?? '[]', true) ?: [];
    echo '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$a['id'] . '">'
        . '<section class="adm-box"><h2>' . ($edit ? '编辑员工' : '新建员工') . '</h2>'
        . '<div class="grid3"><label>账号<input name="username" value="' . e($a['username']) . '"' . ($edit ? ' disabled' : ' required') . '></label>'
        . '<label>' . ($edit ? '重置密码（留空不改）' : '初始密码') . '<input type="password" name="password" autocomplete="new-password"></label>'
        . '<label>角色<select name="role" id="roleSelect">';
    foreach ($presets as $k => $v) echo '<option value="' . $k . '"' . ($a['role'] === $k ? ' selected' : '') . '>' . $v[0] . '</option>';
    echo '</select></label></div>'
        . '<label class="check"><input type="checkbox" name="active" value="1"' . ($a['active'] ? ' checked' : '') . '> 启用账号</label>'
        . '<h3>菜单权限（自定义角色时勾选；运营/客服选角色后不勾选则用预设）</h3><div class="check-grid">';
    foreach (adm_perm_groups() as $k => $label) {
        echo '<label class="check"><input type="checkbox" name="perms[]" value="' . $k . '"'
            . (in_array($k, $editPerms, true) ? ' checked' : '') . '> ' . $label . '</label>';
    }
    echo '</div><p><button class="btn primary" type="submit">保存员工</button></p></section></form>';
    adm_footer();
}

// ================= 后台设置：素材 / 任务 / 导入导出 / 日志 / 应用 =================
function adm_materials2() {
    adm_require_perm('materials');
    $dir = SL_ROOT . '/uploads';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    // 同步磁盘文件到素材表
    foreach (scandir($dir) as $f) {
        if ($f === '.' || $f === '..' || $f === '.htaccess' || !is_file($dir . '/' . $f)) continue;
        if (!db_one("SELECT id FROM materials WHERE path = ?", ['uploads/' . $f])) {
            db_exec("INSERT INTO materials (path, group_name) VALUES (?, '默认分组')", ['uploads/' . $f]);
        }
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = $_POST['action'] ?? '';
        if ($action === 'upload' && !empty($_FILES['files']['name'][0])) {
            $group = trim($_POST['group_name'] ?? '') ?: '默认分组';
            $ok = 0;
            foreach ($_FILES['files']['name'] as $i => $name) {
                if (($_FILES['files']['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
                $saved = adm_save_upload($_FILES['files']['tmp_name'][$i], $name, $_FILES['files']['size'][$i]);
                if ($saved) {
                    if (!db_one("SELECT id FROM materials WHERE path = ?", [$saved])) {
                        db_exec("INSERT INTO materials (path, group_name) VALUES (?, ?)", [$saved, $group]);
                    }
                    $ok++;
                }
            }
            adm_log('素材管理', '上传素材 ' . $ok . ' 个');
            flash('已上传 ' . $ok . ' 个素材');
        } elseif ($action === 'delete') {
            $m = db_one("SELECT * FROM materials WHERE id = ?", [(int)$_POST['id']]);
            if ($m) {
                $file = SL_ROOT . '/' . $m['path'];
                if (strpos($m['path'], 'uploads/') === 0 && is_file($file)) @unlink($file);
                db_exec("DELETE FROM materials WHERE id = ?", [$m['id']]);
                flash('素材已删除');
            }
        } elseif ($action === 'group') {
            db_exec("UPDATE materials SET group_name = ? WHERE id = ?", [trim($_POST['group_name'] ?? '') ?: '默认分组', (int)$_POST['id']]);
            flash('分组已更新');
        }
        redirect('admin/materials');
    }
    $q = trim($_GET['q'] ?? '');
    $group = trim($_GET['group'] ?? '');
    $conds = []; $params = [];
    if ($q !== '') { $conds[] = 'path LIKE ?'; $params[] = '%' . $q . '%'; }
    if ($group !== '') { $conds[] = 'group_name = ?'; $params[] = $group; }
    $where = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';
    $rows = db_all("SELECT * FROM materials $where ORDER BY id DESC", $params);
    $groups = db_all("SELECT DISTINCT group_name FROM materials ORDER BY group_name");
    adm_header('素材管理');
    echo '<section class="adm-box"><form method="post" enctype="multipart/form-data" class="inline-form">' . csrf_field()
        . '<input type="file" name="files[]" accept="image/*" multiple required>'
        . '<input name="group_name" placeholder="分组名（如 首页横幅）">'
        . '<button class="btn primary" name="action" value="upload">上传素材</button></form>'
        . '<form class="toolbar" method="get" action="' . url('admin/materials') . '" style="margin-top:12px">'
        . '<input type="search" name="q" placeholder="搜索文件名" value="' . e($q) . '">'
        . '<select name="group"><option value="">全部分组</option>';
    foreach ($groups as $g) echo '<option value="' . e($g['group_name']) . '"' . ($group === $g['group_name'] ? ' selected' : '') . '>' . e($g['group_name']) . '</option>';
    echo '</select><button class="btn primary" type="submit">筛选</button><span class="spacer"></span><span class="muted">共 ' . count($rows) . ' 个素材，复制路径可填到商品/专辑/博客图片处</span></form></section>';
    if (!$rows) echo '<section class="adm-box"><div class="empty-note">暂无素材，上传第一张图片吧。</div></section>';
    else {
        echo '<section class="adm-box"><div class="material-grid">';
        foreach ($rows as $m) {
            $file = SL_ROOT . '/' . $m['path'];
            echo '<div class="material-item"><img src="' . e(img_src($m['path'])) . '" alt="">'
                . '<div>' . e($m['path']) . '<br>' . (is_file($file) ? round(filesize($file) / 1024) . ' KB' : '文件缺失')
                . ' · ' . e($m['group_name']) . '</div>'
                . '<div class="row-actions"><button type="button" onclick="navigator.clipboard&&navigator.clipboard.writeText(' . json_encode($m['path']) . ');this.textContent=\'已复制\'">复制路径</button>'
                . '<form method="post" onsubmit="return confirm(\'删除该素材文件？\')">' . csrf_field() . '<input type="hidden" name="id" value="' . $m['id'] . '"><button class="danger" name="action" value="delete">删除</button></form></div>'
                . '<form method="post" class="inline-form">' . csrf_field() . '<input type="hidden" name="id" value="' . $m['id'] . '">'
                . '<input name="group_name" value="' . e($m['group_name']) . '" style="width:90px"><button name="action" value="group">改分组</button></form>'
                . '</div>';
        }
        echo '</div></section>';
    }
    adm_footer();
}
function adm_tasks() {
    adm_require_perm('tasks');
    $rows = db_all("SELECT * FROM tasks ORDER BY id DESC LIMIT 200");
    adm_header('任务列表');
    echo '<section class="adm-box"><p class="muted" style="margin-top:0">导入、导出等批量操作的执行记录（同步执行，完成后落表）。</p>'
        . '<table class="adm-table"><tr><th>任务</th><th>类型</th><th>状态</th><th>详情</th><th>时间</th></tr>';
    foreach ($rows as $r) {
        echo '<tr><td>' . e($r['title']) . '</td><td>' . e($r['type']) . '</td>'
            . '<td>' . ($r['status'] === 'done' ? adm_badge('已完成', 'st-paid') : adm_badge($r['status'], 'st-pending')) . '</td>'
            . '<td class="muted">' . e($r['detail']) . '</td><td>' . adm_dt($r['created_at']) . '</td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="5" class="muted">暂无任务记录，去导入导出中心执行一次导出试试。</td></tr>';
    echo '</table></section>';
    adm_footer();
}
function adm_export() {
    adm_require_perm('import-export');
    $type = $_GET['type'] ?? 'orders';
    if ($type === 'orders') {
        $rows = [['订单号', '顾客', '邮箱', '电话', '国家', '城市', '地址', '小计', '优惠', '运费', '税额', '小费', '总计', '优惠码', '支付方式', '状态', '物流单号', '来源', '下单时间']];
        foreach (db_all("SELECT * FROM orders ORDER BY id DESC") as $o) {
            $rows[] = [$o['order_no'], $o['name'], $o['email'], $o['phone'], $o['country'], $o['city'], $o['address'],
                       $o['subtotal'], $o['discount'], $o['shipping_fee'], $o['tax_amount'] ?? 0, $o['tip_amount'] ?? 0,
                       $o['total'], $o['coupon_code'], $o['payment_method'], order_status_label($o['status']),
                       $o['tracking_no'] ?? '', $o['source'] ?? '', $o['created_at']];
        }
        adm_task('export', '导出订单', (count($rows) - 1) . ' 条');
        adm_log('数据导出', '导出订单 ' . (count($rows) - 1) . ' 条');
        csv_download('orders-' . date('Ymd-His') . '.csv', $rows);
    } elseif ($type === 'products') {
        $rows = [['title', 'slug', 'price', 'compare_price', 'cost_price', 'stock', 'sku', 'barcode', 'weight', 'status', 'category', 'tags', 'description']];
        foreach (db_all("SELECT p.*, c.name AS cat FROM products p LEFT JOIN categories c ON c.id = p.category_id ORDER BY p.id") as $p) {
            $rows[] = [$p['title'], $p['slug'], $p['price'], $p['compare_price'], $p['cost_price'] ?? 0, $p['stock'],
                       $p['sku'], $p['barcode'] ?? '', $p['weight'] ?? 0, $p['status'], $p['cat'] ?? '', $p['tags'] ?? '', $p['description']];
        }
        adm_task('export', '导出商品', (count($rows) - 1) . ' 条');
        adm_log('数据导出', '导出商品 ' . (count($rows) - 1) . ' 条');
        csv_download('products-' . date('Ymd-His') . '.csv', $rows);
    } elseif ($type === 'customers') {
        $rows = [['name', 'email', 'phone', 'country', 'city', 'points', 'tags', 'created_at']];
        foreach (db_all("SELECT * FROM customers ORDER BY id") as $c) {
            $rows[] = [$c['name'], $c['email'], $c['phone'] ?? '', $c['country'] ?? '', $c['city'] ?? '',
                       $c['points'] ?? 0, $c['tags'] ?? '', $c['created_at']];
        }
        adm_task('export', '导出顾客', (count($rows) - 1) . ' 条');
        adm_log('数据导出', '导出顾客 ' . (count($rows) - 1) . ' 条');
        csv_download('customers-' . date('Ymd-His') . '.csv', $rows);
    } elseif ($type === 'template-products') {
        csv_download('products-import-template.csv', [
            ['title', 'price', 'compare_price', 'cost_price', 'stock', 'sku', 'barcode', 'weight', 'category', 'tags', 'description', 'image_url'],
            ['Example Product', '19.90', '29.90', '8.00', '100', 'EX-001', '', '0.3', 'Home & Living', 'new,gift', 'A short description', ''],
        ]);
    } elseif ($type === 'template-customers') {
        csv_download('customers-import-template.csv', [
            ['name', 'email', 'phone', 'country', 'city', 'tags'],
            ['Jane Doe', 'jane@example.com', '', 'United States', 'New York', 'vip'],
        ]);
    }
    http_response_code(404);
    echo 'Unknown export type';
}
function adm_import_export() {
    adm_require_perm('import-export');
    $report = $_SESSION['import_report'] ?? null;
    unset($_SESSION['import_report']);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $type = $_POST['type'] ?? 'products';
        if (empty($_FILES['csv']['tmp_name']) || $_FILES['csv']['error'] !== UPLOAD_ERR_OK) {
            flash('请选择 CSV 文件', 'error');
            redirect('admin/import-export');
        }
        $fh = fopen($_FILES['csv']['tmp_name'], 'r');
        $header = fgetcsv($fh);
        if (!$header) { flash('CSV 为空', 'error'); redirect('admin/import-export'); }
        $header = array_map(function ($h) { return strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', $h))); }, $header);
        $ok = 0; $errors = []; $line = 1;
        while (($row = fgetcsv($fh)) !== false) {
            $line++;
            if (count(array_filter($row, function ($v) { return trim((string)$v) !== ''; })) === 0) continue;
            $d = [];
            foreach ($header as $i => $h) $d[$h] = trim($row[$i] ?? '');
            try {
                if ($type === 'products') {
                    if (($d['title'] ?? '') === '') throw new RuntimeException('title 为空');
                    if (!is_numeric($d['price'] ?? '')) throw new RuntimeException('price 不是数字');
                    $slug = slugify($d['title']);
                    if (db_one("SELECT id FROM products WHERE slug = ?", [$slug])) $slug .= '-' . substr(md5(uniqid('', true)), 0, 4);
                    $catId = null;
                    if (!empty($d['category'])) {
                        $cat = db_one("SELECT id FROM categories WHERE name = ? OR slug = ?", [$d['category'], slugify($d['category'])]);
                        if (!$cat) {
                            db_exec("INSERT INTO categories (name, slug, sort) VALUES (?, ?, 0)", [$d['category'], slugify($d['category'])]);
                            global $DB;
                            $catId = $DB->lastInsertId();
                        } else $catId = $cat['id'];
                    }
                    db_exec("INSERT INTO products (slug, title, description, price, compare_price, cost_price, stock, sku, barcode, weight, status, category_id, tags)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?)",
                        [$slug, $d['title'], $d['description'] ?? '', (float)$d['price'], (float)($d['compare_price'] ?? 0),
                         (float)($d['cost_price'] ?? 0), (int)($d['stock'] ?? 0), $d['sku'] ?? '', $d['barcode'] ?? '',
                         (float)($d['weight'] ?? 0), $catId, $d['tags'] ?? '']);
                    global $DB;
                    $pid = $DB->lastInsertId();
                    if (!empty($d['tags'])) sync_product_tags($pid, $d['tags']);
                    if (!empty($d['image_url'])) db_exec("INSERT INTO product_images (product_id, path, sort) VALUES (?, ?, 0)", [$pid, $d['image_url']]);
                    $ok++;
                } else {
                    if (!filter_var($d['email'] ?? '', FILTER_VALIDATE_EMAIL)) throw new RuntimeException('email 无效');
                    if (db_one("SELECT id FROM customers WHERE email = ?", [strtolower($d['email'])])) throw new RuntimeException('邮箱已存在，跳过');
                    db_exec("INSERT INTO customers (email, password_hash, name, phone, country, city, tags) VALUES (?, ?, ?, ?, ?, ?, ?)",
                        [strtolower($d['email']), password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT),
                         $d['name'] ?? '', $d['phone'] ?? '', $d['country'] ?? '', $d['city'] ?? '', $d['tags'] ?? '']);
                    $ok++;
                }
            } catch (Throwable $ex) {
                $errors[] = '第 ' . $line . ' 行：' . $ex->getMessage();
            }
        }
        fclose($fh);
        adm_task('import', '导入' . ($type === 'products' ? '商品' : '顾客'), '成功 ' . $ok . ' 条，失败 ' . count($errors) . ' 条');
        adm_log('导入导出', '导入' . $type . ' 成功 ' . $ok . ' 失败 ' . count($errors));
        $_SESSION['import_report'] = ['ok' => $ok, 'errors' => $errors, 'type' => $type];
        redirect('admin/import-export');
    }
    adm_header('导入导出');
    if ($report) {
        echo '<section class="adm-box"><h2>导入结果</h2><p>成功导入 <strong>' . (int)$report['ok'] . '</strong> 条，失败 ' . count($report['errors']) . ' 条。</p>';
        if ($report['errors']) {
            echo '<ul class="error-list">';
            foreach ($report['errors'] as $e) echo '<li>' . e($e) . '</li>';
            echo '</ul>';
        }
        echo '</section>';
    }
    echo '<div class="grid2">'
        . '<section class="adm-box"><h2>导入商品 CSV</h2>'
        . '<p class="muted">先下载模板按列填写。必填 title、price；category 不存在自动创建；tags 逗号分隔。</p>'
        . '<p><a class="btn" href="' . url('admin/export?type=template-products') . '">下载商品导入模板</a></p>'
        . '<form method="post" enctype="multipart/form-data" class="inline-form">' . csrf_field()
        . '<input type="hidden" name="type" value="products"><input type="file" name="csv" accept=".csv" required>'
        . '<button class="btn primary" type="submit">导入商品</button></form></section>'
        . '<section class="adm-box"><h2>导入顾客 CSV</h2>'
        . '<p class="muted">必填 email；已存在邮箱跳过并报告。导入顾客无登录密码（随机），需走找回/重新注册。</p>'
        . '<p><a class="btn" href="' . url('admin/export?type=template-customers') . '">下载顾客导入模板</a></p>'
        . '<form method="post" enctype="multipart/form-data" class="inline-form">' . csrf_field()
        . '<input type="hidden" name="type" value="customers"><input type="file" name="csv" accept=".csv" required>'
        . '<button class="btn primary" type="submit">导入顾客</button></form></section></div>'
        . '<section class="adm-box"><h2>导出</h2><div class="export-grid">'
        . '<a class="btn" href="' . url('admin/export?type=orders') . '">导出订单 CSV</a>'
        . '<a class="btn" href="' . url('admin/export?type=products') . '">导出商品 CSV</a>'
        . '<a class="btn" href="' . url('admin/export?type=customers') . '">导出顾客 CSV</a>'
        . '</div><p class="muted">执行记录见「任务列表」，操作审计见「操作记录」。</p></section>';
    adm_footer();
}
function adm_logs() {
    adm_require_perm('logs');
    $q = trim($_GET['q'] ?? '');
    $module = trim($_GET['module'] ?? '');
    $conds = []; $params = [];
    if ($q !== '') { $conds[] = '(admin_name LIKE ? OR action LIKE ?)'; $params[] = '%' . $q . '%'; $params[] = '%' . $q . '%'; }
    if ($module !== '') { $conds[] = 'module = ?'; $params[] = $module; }
    $where = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';
    $rows = db_all("SELECT * FROM admin_logs $where ORDER BY id DESC LIMIT 300", $params);
    $modules = db_all("SELECT DISTINCT module FROM admin_logs ORDER BY module");
    adm_header('操作记录');
    echo '<form class="toolbar" method="get" action="' . url('admin/logs') . '">'
        . '<input type="search" name="q" placeholder="搜索操作人 / 动作" value="' . e($q) . '">'
        . '<select name="module"><option value="">全部模块</option>';
    foreach ($modules as $m) echo '<option value="' . e($m['module']) . '"' . ($module === $m['module'] ? ' selected' : '') . '>' . e($m['module']) . '</option>';
    echo '</select><button class="btn primary" type="submit">筛选</button></form>'
        . '<section class="adm-box"><table class="adm-table"><tr><th>操作人</th><th>模块</th><th>动作</th><th>IP</th><th>时间</th></tr>';
    foreach ($rows as $r) {
        echo '<tr><td>' . e($r['admin_name']) . '</td><td>' . adm_badge($r['module']) . '</td><td>' . e($r['action']) . '</td>'
            . '<td class="muted">' . e($r['ip']) . '</td><td>' . adm_dt($r['created_at']) . '</td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="5" class="muted">暂无操作记录</td></tr>';
    echo '</table></section>';
    adm_footer();
}
function adm_apps_v11() {
    adm_require_perm('apps');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $key = preg_replace('/[^a-z_]/', '', $_POST['pkey'] ?? '');
        $plugin = plugin_row($key);
        if ($plugin) {
            $cfg = plugin_config($key);
            foreach (($_POST['config'] ?? []) as $k => $v) $cfg[$k] = is_numeric($v) ? $v + 0 : trim($v);
            db_exec("UPDATE plugins SET enabled = ?, config = ? WHERE pkey = ?",
                [isset($_POST['enabled']) ? 1 : 0, json_encode($cfg, JSON_UNESCAPED_UNICODE), $key]);
            adm_log('应用中心', (isset($_POST['enabled']) ? '启用' : '停用') . '插件 ' . $plugin['name']);
            flash('插件「' . $plugin['name'] . '」已保存，前台立即生效');
        }
        redirect('admin/apps');
    }
    $rows = db_all("SELECT * FROM plugins ORDER BY id ASC");
    $products = db_all("SELECT id, title FROM products WHERE status = 'active' ORDER BY id");
    adm_header('应用中心');
    echo '<p class="muted">以下应用均可一键启用，配置保存后前台即时生效。</p>'
        . '<div class="theme-grid">';
    foreach ($rows as $p) {
        $cfg = json_decode($p['config'] ?? '{}', true) ?: [];
        echo '<section class="adm-box theme-card' . ($p['enabled'] ? ' active' : '') . '">'
            . '<h2>' . e($p['name']) . ' ' . ($p['enabled'] ? adm_badge('已启用', 'st-paid') : adm_badge('未启用')) . '</h2>'
            . '<p class="muted">' . e($p['description']) . '</p>'
            . '<form method="post" class="adm-form">' . csrf_field() . '<input type="hidden" name="pkey" value="' . e($p['pkey']) . '">';
        if ($p['pkey'] === 'countdown') {
            echo '<label>倒计时文案<input name="config[text]" value="' . e($cfg['text'] ?? 'Sale ends in') . '"></label>'
                . '<label>时长（小时）<input type="number" name="config[hours]" value="' . e($cfg['hours'] ?? 24) . '"></label>';
        } elseif ($p['pkey'] === 'gift') {
            echo '<label>满额门槛<input type="number" step="0.01" name="config[threshold]" value="' . e($cfg['threshold'] ?? 100) . '"></label>'
                . adm_product_picker('config[product_id]', (int)($cfg['product_id'] ?? 0), '赠品商品');
        } elseif ($p['pkey'] === 'marquee') {
            echo '<label>跑马灯文案<input name="config[text]" value="' . e($cfg['text'] ?? '') . '"></label>';
        } elseif ($p['pkey'] === 'float_button') {
            echo '<label>WhatsApp 号码（国际格式纯数字）<input name="config[whatsapp]" value="' . e($cfg['whatsapp'] ?? '') . '" placeholder="8613800000000"></label>'
                . '<label>客服邮箱（留空用店铺邮箱）<input name="config[email]" value="' . e($cfg['email'] ?? '') . '"></label>';
        } elseif ($p['pkey'] === 'recent_purchase') {
            echo '<p class="muted">使用真实订单数据轮播；无订单时前台不显示，不编造购买记录。</p>';
        } elseif ($p['pkey'] === 'recommend') {
            echo '<p class="muted">详情页「You may also like」按同分类 + 同标签 + 销量排序；停用则恢复同分类顺序。</p>';
        }
        echo '<label class="check"><input type="checkbox" name="enabled" value="1"' . ($p['enabled'] ? ' checked' : '') . '> 启用</label>'
            . '<p><button class="btn primary" type="submit">保存</button></p></form></section>';
    }
    echo '</div>';
    adm_footer();
}

// ================= 手动创建订单 =================
function adm_order_create() {
    adm_require_perm('orders');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $errors = [];
        $email = strtolower(trim($_POST['email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = '邮箱无效';
        if (trim($_POST['name'] ?? '') === '') $errors[] = '顾客姓名不能为空';
        $lines = [];
        foreach (($_POST['items'] ?? []) as $key => $qty) {
            $qty = (int)$qty;
            if ($qty <= 0) continue;
            list($pid, $vid) = array_map('intval', explode(':', $key) + [0, 0]);
            $product = db_one("SELECT * FROM products WHERE id = ?", [$pid]);
            if (!$product) continue;
            $variant = $vid ? db_one("SELECT * FROM variants WHERE id = ? AND product_id = ?", [$vid, $pid]) : null;
            $price = $variant ? (float)$variant['price'] : (float)$product['price'];
            $label = $variant ? trim($variant['option1'] . ($variant['option2'] ? ' / ' . $variant['option2'] : '')) : '';
            $lines[] = ['product' => $product, 'variant' => $variant, 'variant_label' => $label,
                        'price' => $price, 'qty' => $qty, 'line_total' => $price * $qty,
                        'stock' => $variant ? $variant['stock'] : $product['stock'], 'key' => $key, 'image' => ''];
        }
        if (!$lines) $errors[] = '请至少选择一件商品并填数量';
        if ($errors) {
            flash(implode('；', $errors), 'error');
            redirect('admin/order-create');
        }
        $calc = calc_checkout($lines, ['country' => trim($_POST['country'] ?? ''),
                                       'shipping_method' => $_POST['shipping_method'] ?? 'standard']);
        $orderNo = 'SL' . date('Ymd') . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $token = bin2hex(random_bytes(16));
        $status = in_array($_POST['status'] ?? '', ['pending', 'paid', 'shipped', 'completed'], true) ? $_POST['status'] : 'pending';
        db_exec("INSERT INTO orders (order_no, token, customer_id, email, name, phone, country, province, city, address, postcode,
                 shipping_method, shipping_fee, subtotal, discount, total, payment_method, status, note, admin_note,
                 tax_amount, promo_discount, shipping_discount, source, promo_name)
                 VALUES (?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'manual', ?)",
            [$orderNo, $token, $email, trim($_POST['name']), trim($_POST['phone'] ?? ''), trim($_POST['country'] ?? ''),
             trim($_POST['province'] ?? ''), trim($_POST['city'] ?? ''), trim($_POST['address'] ?? ''), trim($_POST['postcode'] ?? ''),
             $calc['shipping_method'], $calc['shipping'], $calc['subtotal'],
             round($calc['coupon_discount'] + $calc['promo_discount'], 2), $calc['total'],
             $_POST['payment_method'] ?? 'manual', $status, mb_substr(trim($_POST['note'] ?? ''), 0, 500), trim($_POST['admin_note'] ?? ''),
             $calc['tax_amount'], $calc['promo_discount'], $calc['shipping_discount'], $calc['promo_name'] ?: null]);
        global $DB;
        $orderId = $DB->lastInsertId();
        foreach ($lines as $i) {
            db_exec("INSERT INTO order_items (order_id, product_id, variant_id, title, variant_label, price, qty) VALUES (?, ?, ?, ?, ?, ?, ?)",
                [$orderId, $i['product']['id'], $i['variant']['id'] ?? null, $i['product']['title'], $i['variant_label'], $i['price'], $i['qty']]);
            if ($i['variant']) db_exec("UPDATE variants SET stock = stock - ? WHERE id = ?", [$i['qty'], $i['variant']['id']]);
            else db_exec("UPDATE products SET stock = stock - ? WHERE id = ?", [$i['qty'], $i['product']['id']]);
        }
        adm_log('订单', '手动创建订单 ' . $orderNo);
        flash('订单 ' . $orderNo . ' 已创建，总计 ' . money($calc['total']));
        redirect('admin/order?id=' . $orderId);
    }
    $products = db_all("SELECT * FROM products WHERE status = 'active' ORDER BY id ASC");
    adm_header('创建订单');
    echo '<form method="post" class="adm-form">' . csrf_field()
        . '<section class="adm-box"><h2>选择商品（填数量，0 不选）</h2>'
        . '<input type="search" placeholder="搜索商品…" data-row-filter style="margin-bottom:8px">'
        . '<div style="max-height:480px;overflow:auto"><table class="adm-table" data-filter-table><tr><th>商品</th><th>价格</th><th>库存</th><th>数量</th></tr>';
    foreach ($products as $p) {
        $variants = db_all("SELECT * FROM variants WHERE product_id = ? ORDER BY id", [$p['id']]);
        if ($variants) {
            foreach ($variants as $v) {
                $label = trim($v['option1'] . ($v['option2'] ? ' / ' . $v['option2'] : ''));
                echo '<tr><td><img class="prod-thumb" src="' . e(img_src(product_image($p))) . '" alt="" loading="lazy">' . e($p['title']) . ' <span class="muted">' . e($label) . '</span></td><td>' . money($v['price']) . '</td>'
                    . '<td>' . (int)$v['stock'] . '</td><td><input type="number" min="0" name="items[' . $p['id'] . ':' . $v['id'] . ']" value="0" style="width:80px"></td></tr>';
            }
        } else {
            echo '<tr><td><img class="prod-thumb" src="' . e(img_src(product_image($p))) . '" alt="" loading="lazy">' . e($p['title']) . '</td><td>' . money($p['price']) . '</td><td>' . (int)$p['stock'] . '</td>'
                . '<td><input type="number" min="0" name="items[' . $p['id'] . ':0]" value="0" style="width:80px"></td></tr>';
        }
    }
    echo '</table></div></section><section class="adm-box"><h2>顾客信息</h2>'
        . '<div class="grid2"><label>姓名<input name="name" required></label><label>邮箱<input type="email" name="email" required></label></div>'
        . '<div class="grid3"><label>电话<input name="phone"></label><label>国家<input name="country" placeholder="United States"></label>'
        . '<label>城市<input name="city"></label></div>'
        . '<div class="grid2"><label>地址<input name="address"></label><label>邮编<input name="postcode"></label></div>'
        . '<div class="grid3"><label>配送<select name="shipping_method"><option value="standard">标准</option><option value="express">快递</option></select></label>'
        . '<label>支付方式<input name="payment_method" value="manual"></label>'
        . '<label>初始状态<select name="status"><option value="pending">待付款</option><option value="paid">已付款/待发货</option><option value="shipped">已发货</option><option value="completed">已完成</option></select></label></div>'
        . '<div class="grid2"><label>顾客备注（选填）<textarea name="note" rows="2" maxlength="500"></textarea></label>'
        . '<label>商家备注（买家不可见）<textarea name="admin_note" rows="2"></textarea></label></div>'
        . '<p class="muted">金额按结账引擎计算（满减/运费分区/税费自动生效），创建后扣库存。</p>'
        . '<p><button class="btn primary" type="submit">创建订单</button> <a class="btn" href="' . url('admin/orders') . '">返回订单</a></p></section></form>';
    adm_footer();
}
