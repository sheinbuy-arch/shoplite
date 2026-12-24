<?php
// ShopLite v1.3 子任务B：商品添加/编辑页重构（两步向导 + 富文本 + 图片/款式）
// - adm_product_edit_v13()：只做 GET 渲染，表单 POST 回 admin/product-edit 复用旧保存逻辑。
// - sl_sanitize_html()：description 白名单过滤，保存时由父任务调用；前台渲染亦可调用。
// 字段名与旧 adm_product_edit() 严格一致；新增字段：collection_ids[]（含空哨兵，
// 以便取消全部专辑时父任务 isset 判断成立）、shipping_template_id、
// virtual_sales / virtual_views / virtual_favorites / virtual_carts。

/* ================= XSS 白名单过滤 ================= */

// URL 白名单：http/https、mailto（仅链接）、站内相对路径；其余（javascript:/data:/vbscript:/协议相对）一律拒绝
function pw_safe_url($url, $allowMailto = false) {
    $url = trim(html_entity_decode((string)$url, ENT_QUOTES, 'UTF-8'));
    // 去掉混入 scheme 的控制字符/空白（如 java\tscript:），再判断
    $probe = preg_replace('/[\x00-\x20\x7f]/', '', $url);
    if ($probe === '') return null;
    if (preg_match('#^https?://#i', $probe)) return $url;
    if ($allowMailto && preg_match('/^mailto:[^@\s]+@[^@\s]+$/i', $probe)) return $url;
    if (strpos($probe, '//') === 0) return null;              // 协议相对 URL 拒绝
    if (preg_match('#^[a-z][a-z0-9+.\-]*:#i', $probe)) return null; // 其它任何 scheme 拒绝
    return $url; // /path、#anchor、?query、uploads/x.jpg 等相对路径
}

// style 白名单：仅颜色/字号/对齐/粗斜/下划线类属性，值逐项正则校验
function pw_safe_style($style) {
    $out = [];
    foreach (explode(';', html_entity_decode((string)$style, ENT_QUOTES, 'UTF-8')) as $decl) {
        if (strpos($decl, ':') === false) continue;
        list($prop, $val) = array_map('trim', explode(':', $decl, 2));
        $prop = strtolower($prop);
        $val = strtolower($val);
        $ok = false;
        if (in_array($prop, ['color', 'background-color'], true)) {
            $ok = (bool)preg_match('/^(#[0-9a-f]{3,8}|rgb\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*\)|rgba\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*(0|1|0?\.\d+)\s*\)|[a-z]{3,20})$/', $val);
        } elseif ($prop === 'font-size') {
            $ok = (bool)preg_match('/^\d{1,3}(\.\d+)?(px|em|rem|%|pt)$/', $val);
        } elseif ($prop === 'text-align') {
            $ok = in_array($val, ['left', 'right', 'center', 'justify'], true);
        } elseif ($prop === 'font-weight') {
            $ok = in_array($val, ['normal', 'bold', 'bolder', 'lighter', '100', '200', '300', '400', '500', '600', '700', '800', '900'], true);
        } elseif ($prop === 'font-style') {
            $ok = in_array($val, ['normal', 'italic', 'oblique'], true);
        } elseif ($prop === 'text-decoration' || $prop === 'text-decoration-line') {
            $ok = (bool)preg_match('/^(none|underline|line-through|underline line-through|line-through underline)$/', $val);
            $prop = 'text-decoration';
        }
        if ($ok) $out[$prop] = $val;
    }
    if (!$out) return '';
    $s = '';
    foreach ($out as $k => $v) $s .= $k . ':' . $v . ';';
    return $s;
}

/**
 * 白名单过滤富文本 HTML（纯 PHP 实现，不依赖 DOM 扩展）。
 * 允许：p br strong em u s span[style] a[href] ul ol li table thead tbody tr th td img[src] h2 h3 blockquote
 * 兼容转换：b→strong、i→em、strike/del→s、div→p、font[color]→span[style]、h1→h2、h4~h6→h3。
 * script/style/iframe 等危险标签连内容一并删除；未知标签只脱壳保留文字；事件属性等一律剥离。
 */
function sl_sanitize_html($html) {
    $html = str_replace("\0", '', (string)$html);
    if (trim($html) === '') return '';
    $allowed = ['p', 'br', 'strong', 'em', 'u', 's', 'span', 'a', 'ul', 'ol', 'li',
                'table', 'thead', 'tbody', 'tr', 'th', 'td', 'img', 'h2', 'h3', 'blockquote'];
    $rename = ['b' => 'strong', 'i' => 'em', 'strike' => 's', 'del' => 's', 'div' => 'p',
               'h1' => 'h2', 'h4' => 'h3', 'h5' => 'h3', 'h6' => 'h3', 'font' => 'span'];
    $dropWithContent = ['script', 'style', 'iframe', 'object', 'form', 'textarea', 'select',
                        'button', 'svg', 'math', 'template', 'noscript', 'title', 'head'];
    $voidDrop = ['link', 'meta', 'base', 'embed', 'input', 'hr', 'source', 'track', 'wbr'];
    $blockTags = ['p', 'h2', 'h3', 'ul', 'ol', 'table', 'blockquote'];

    // 分词：注释 / 标签 / 文本 / 孤立的 <
    preg_match_all('/<!--.*?-->|<\/?[a-zA-Z][^>]*>|[^<]+|</s', $html, $m);
    $out = '';
    $stack = [];      // 已打开的允许标签（保证输出嵌套合法、未闭合自动补齐）
    $skipDepth = 0;   // >0 时处于危险标签内部，内容全丢
    $skipTag = '';

    foreach ($m[0] as $tok) {
        if ($tok === '' ) continue;
        if (strpos($tok, '<!--') === 0) continue;
        if ($tok[0] !== '<' || $tok === '<') {
            if ($skipDepth === 0) $out .= e(html_entity_decode($tok, ENT_QUOTES, 'UTF-8'));
            continue;
        }
        if (!preg_match('/^<(\/?)([a-zA-Z][a-zA-Z0-9]*)(.*?)(\/?)>$/s', $tok, $tm)) continue;
        $closing = $tm[1] === '/';
        $tag = strtolower($tm[2]);
        $attrStr = $tm[3];

        if ($skipDepth > 0) {
            if ($tag === $skipTag) $skipDepth += $closing ? -1 : 1;
            continue;
        }
        if (in_array($tag, $dropWithContent, true)) {
            if (!$closing) { $skipDepth = 1; $skipTag = $tag; }
            continue;
        }
        if (in_array($tag, $voidDrop, true)) continue;
        if (isset($rename[$tag])) $tag = $rename[$tag];
        if (!in_array($tag, $allowed, true)) continue; // 未知标签脱壳

        if ($closing) {
            if ($tag === 'br' || $tag === 'img') continue;
            $pos = array_search($tag, array_reverse($stack, true), true);
            if ($pos === false) continue; // 无对应开标签，丢弃
            // 关闭该标签及其内层未闭合标签
            while ($stack) {
                $top = array_pop($stack);
                $out .= '</' . $top . '>';
                if ($top === $tag) break;
            }
            continue;
        }

        // 解析属性
        $attrs = [];
        if (preg_match_all('/([a-zA-Z][a-zA-Z0-9\-]*)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\'>]+)/', $attrStr, $am, PREG_SET_ORDER)) {
            foreach ($am as $a) {
                $v = $a[2];
                if (($v[0] === '"' && substr($v, -1) === '"') || ($v[0] === "'" && substr($v, -1) === "'")) {
                    $v = substr($v, 1, -1);
                }
                $attrs[strtolower($a[1])] = $v;
            }
        }

        if ($tag === 'br') { $out .= '<br>'; continue; }
        if ($tag === 'img') {
            $src = isset($attrs['src']) ? pw_safe_url($attrs['src']) : null;
            if ($src === null) continue; // 无安全 src 的图片整张丢弃
            $out .= '<img src="' . e($src) . '" alt="' . e(html_entity_decode($attrs['alt'] ?? '', ENT_QUOTES, 'UTF-8')) . '"';
            foreach (['width', 'height'] as $dim) {
                if (isset($attrs[$dim]) && preg_match('/^\d{1,4}%?$/', trim($attrs[$dim]))) {
                    $out .= ' ' . $dim . '="' . e(trim($attrs[$dim])) . '"';
                }
            }
            $out .= '>';
            continue;
        }

        // 块级标签开始前自动闭合顶层 p / li，避免非法嵌套
        if (in_array($tag, $blockTags, true) && end($stack) === 'p') {
            array_pop($stack); $out .= '</p>';
        }
        if ($tag === 'li' && end($stack) === 'li') {
            array_pop($stack); $out .= '</li>';
        }

        $attrOut = '';
        if ($tag === 'a') {
            $href = isset($attrs['href']) ? pw_safe_url($attrs['href'], true) : null;
            if ($href !== null) $attrOut .= ' href="' . e($href) . '"';
            if (!empty($attrs['title'])) $attrOut .= ' title="' . e(html_entity_decode($attrs['title'], ENT_QUOTES, 'UTF-8')) . '"';
            if (($attrs['target'] ?? '') === '_blank') $attrOut .= ' target="_blank" rel="noopener noreferrer"';
        } elseif ($tag === 'td' || $tag === 'th') {
            foreach (['colspan', 'rowspan'] as $span) {
                if (isset($attrs[$span]) && preg_match('/^[1-9]\d?$/', trim($attrs[$span]))) {
                    $attrOut .= ' ' . $span . '="' . (int)$attrs[$span] . '"';
                }
            }
        }
        // style 白名单（span/p/标题/引用/列表项/单元格）；font 的 color 属性转 style
        $style = '';
        if (!empty($attrs['style'])) $style = pw_safe_style($attrs['style']);
        if ($tag === 'span' && $style === '' && !empty($attrs['color'])) {
            $style = pw_safe_style('color:' . $attrs['color']);
        }
        if ($style !== '' && in_array($tag, ['span', 'p', 'h2', 'h3', 'blockquote', 'li', 'td', 'th'], true)) {
            $attrOut .= ' style="' . e($style) . '"';
        }

        $out .= '<' . $tag . $attrOut . '>';
        $stack[] = $tag;
    }
    while ($stack) $out .= '</' . array_pop($stack) . '>';
    return $out;
}

// 前台 description 渲染：含 HTML 标签走白名单过滤后原样输出，纯文本走旧换行/列表逻辑
function sl_description_html($desc) {
    $desc = (string)$desc;
    if (preg_match('/<\s*(p|br|strong|em|u|s|span|a|ul|ol|li|table|img|h2|h3|blockquote|div|b|i)\b/i', $desc)) {
        return sl_sanitize_html($desc);
    }
    return function_exists('sl_render_text') ? sl_render_text($desc) : nl2br(e($desc));
}

/* ================= 内部小助手 ================= */

// 字符数（不依赖 mbstring）
function pw_len($s) {
    $n = preg_match_all('/./us', (string)$s);
    return $n === false ? strlen((string)$s) : $n;
}
// 容错查询：表不存在（未迁移）时返回空，不阻断渲染
function pw_all($sql, $params = []) {
    try { return db_all($sql, $params); } catch (Throwable $ex) { return []; }
}
function pw_one($sql, $params = []) {
    try { return db_one($sql, $params); } catch (Throwable $ex) { return null; }
}
function pw_img_src($path) {
    return function_exists('img_src') ? img_src($path) : $path;
}

/* ================= 页面渲染 ================= */

function adm_product_edit_v13() {
    if (function_exists('adm_require_perm')) adm_require_perm('products');
    $id = (int)($_GET['id'] ?? 0);
    $product = $id ? pw_one("SELECT * FROM products WHERE id = ?", [$id]) : null;
    $isNew = !$product; // 无 id 或商品不存在：两步向导（与旧保存 isNew 口径一致）
    // 商品不存在时保留传入 id 隐藏域走新增向导，与旧表单/旧保存口径一致

    $p = $product ?: ['title' => '', 'subtitle' => '', 'slug' => '', 'description' => '',
        'price' => '', 'compare_price' => '', 'stock' => 0, 'sku' => '', 'status' => 'draft',
        'category_id' => '', 'featured' => 0, 'option1_name' => '', 'option2_name' => '',
        'seo_title' => '', 'seo_desc' => '', 'cost_price' => 0, 'barcode' => '', 'weight' => 0,
        'tags' => '', 'supplier' => '', 'product_type' => '', 'is_virtual' => 0, 'sort_order' => 0,
        'image' => '', 'virtual_sales' => 0, 'virtual_views' => 0, 'virtual_favorites' => 0,
        'virtual_carts' => 0, 'shipping_template_id' => 0];

    $categories = pw_all("SELECT * FROM categories ORDER BY sort, id");
    $catTree = function_exists('adm_category_tree') ? adm_category_tree($categories)
        : array_map(function ($c) { $c['depth'] = 1; return $c; }, $categories);
    $catName = '';
    foreach ($categories as $c) {
        if ((int)$c['id'] === (int)($p['category_id'] ?? 0)) $catName = $c['name'];
    }

    $collections = pw_all("SELECT * FROM collections ORDER BY sort_order ASC, id ASC");
    $selectedCollections = [];
    if (!$isNew) {
        foreach (pw_all("SELECT collection_id FROM collection_products WHERE product_id = ?", [$id]) as $r) {
            $selectedCollections[] = (int)$r['collection_id'];
        }
    }
    $zones = pw_all("SELECT * FROM shipping_zones ORDER BY sort ASC, id ASC");
    $tagsAll = pw_all("SELECT * FROM tags ORDER BY name ASC LIMIT 200");

    // 素材库：materials 表 + uploads 目录扫描合并去重
    $materials = [];
    foreach (pw_all("SELECT path FROM materials ORDER BY id DESC LIMIT 200") as $r) {
        if (!empty($r['path'])) $materials[$r['path']] = true;
    }
    $uploadDir = (defined('SL_ROOT') ? SL_ROOT : dirname(__DIR__)) . '/uploads';
    if (is_dir($uploadDir)) {
        foreach (glob($uploadDir . '/*') ?: [] as $f) {
            if (is_file($f) && preg_match('/\.(jpe?g|png|webp|gif|svg)$/i', $f)) {
                $materials['uploads/' . basename($f)] = true;
            }
        }
    }
    $materials = array_slice(array_keys($materials), 0, 200);

    // 已有图片：product_images 顺序；主图不在图集时补到最前，避免保存时丢失
    $imagePaths = [];
    if (!$isNew) {
        foreach (pw_all("SELECT path FROM product_images WHERE product_id = ? ORDER BY sort, id", [$id]) as $r) {
            if (trim((string)$r['path']) !== '') $imagePaths[] = $r['path'];
        }
    }
    $mainImage = trim((string)($p['image'] ?? ''));
    if ($mainImage !== '' && !in_array($mainImage, $imagePaths, true)) array_unshift($imagePaths, $mainImage);
    if ($mainImage === '' && $imagePaths) $mainImage = $imagePaths[0];

    $variants = $isNew ? [] : pw_all("SELECT * FROM variants WHERE product_id = ? ORDER BY id", [$id]);
    $values1 = []; $values2 = [];
    foreach ($variants as $v) {
        if (trim((string)$v['option1']) !== '' && !in_array($v['option1'], $values1, true)) $values1[] = $v['option1'];
        if (trim((string)($v['option2'] ?? '')) !== '' && !in_array($v['option2'], $values2, true)) $values2[] = $v['option2'];
    }
    $hasVariants = count($variants) > 0
        || trim((string)($p['option1_name'] ?? '')) !== '' || trim((string)($p['option2_name'] ?? '')) !== '';

    // 描述：HTML 走过滤后进编辑器；纯文本转段落 HTML。原文留给 JS，未改动时提交恢复原文
    $descOriginal = (string)($p['description'] ?? '');
    $descHtml = sl_description_html($descOriginal);

    $ctx = compact('id', 'isNew', 'p', 'catTree', 'catName', 'collections', 'selectedCollections',
        'zones', 'tagsAll', 'materials', 'imagePaths', 'mainImage', 'variants', 'values1', 'values2',
        'hasVariants', 'descOriginal', 'descHtml');

    pw_page_head($isNew ? '新增商品' : '编辑商品');
    echo '<form method="post" enctype="multipart/form-data" id="peForm" class="pe-form"'
       . ' action="' . e(url('admin/product-edit')) . '" novalidate>';
    echo function_exists('csrf_field') ? csrf_field() : '';
    echo '<input type="hidden" name="id" value="' . (int)$id . '">';
    // 专辑空哨兵：取消全部专辑时 collection_ids 仍提交（父任务 isset 判断后清空）
    echo '<input type="hidden" name="collection_ids[]" value="">';
    pw_topbar($ctx);
    if ($isNew) pw_steps();
    if (function_exists('flash')) {
        $f = flash();
        if ($f) echo '<div class="adm-flash pe-flash ' . e($f['type'] ?? 'ok') . '">' . e($f['msg'] ?? '') . '</div>';
    }

    // 第一步 / 编辑页上半：左主栏 + 右栏
    echo '<div class="pe-step" id="peStep1"><div class="pe-layout">';
    pw_main_card($ctx);
    pw_rail($ctx);
    echo '</div></div>';

    // 第二步 / 编辑页下半：图片 + 款式 + SEO + 元字段
    echo '<div class="pe-step' . ($isNew ? ' pe-hidden' : '') . '" id="peStep2">';
    pw_images_card($ctx);
    pw_style_card($ctx);
    pw_seo_card($ctx);
    if (function_exists('adm_metafields_section')) echo adm_metafields_section('product', $isNew ? 0 : $id);
    if ($isNew) {
        echo '<div class="pe-bottom-bar"><button type="button" class="btn" id="pePrevBtn2">上一步</button>'
           . '<button type="submit" class="btn primary" id="peSaveBtn2">保存商品</button></div>';
    } else {
        echo '<div class="pe-bottom-bar pe-bottom-edit">'
           . '<button type="button" class="btn danger pe-delete-btn" id="peDeleteBtn">删除商品</button>'
           . '<span class="pe-spacer"></span>'
           . '<a class="btn" href="' . e(url('admin/products')) . '">返回列表</a>'
           . '<button type="submit" class="btn primary">保存商品</button></div>';
    }
    echo '</div>'; // peStep2

    pw_modals($ctx);
    echo '</form>';

    if (!$isNew) {
        // 删除走独立表单（旧 adm_products action=delete），避免与主表单嵌套
        echo '<form method="post" id="peDeleteForm" action="' . e(url('admin/products')) . '" class="pe-hidden">'
           . (function_exists('csrf_field') ? csrf_field() : '')
           . '<input type="hidden" name="id" value="' . (int)$id . '">'
           . '<input type="hidden" name="action" value="delete"></form>';
    }
    pw_scripts($ctx);
    echo '</body></html>';
}

function pw_page_head($title) {
    $store = function_exists('setting') ? setting('store_name', 'ShopLite') : 'ShopLite';
    $cssVer = defined('SL_ROOT') ? (defined('SL_VERSION') ? SL_VERSION . '-' : '') . @filemtime(SL_ROOT . '/assets/admin.css') : 1;
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>' . e($title) . ' · ' . e($store) . ' 后台</title>'
       . '<link rel="stylesheet" href="' . e(url('assets/admin.css')) . '?v=' . $cssVer . '">';
    pw_inline_style();
    echo '</head><body class="pe-body">';
}

function pw_topbar($ctx) {
    $isNew = $ctx['isNew']; $p = $ctx['p'];
    echo '<header class="wiz-top"><div class="wiz-top-left">'
       . '<a href="' . e(url('admin/products')) . '" class="wiz-back" id="peBackLink">← 返回商品列表</a>';
    if (!$isNew) echo '<span class="wiz-top-title">编辑商品</span>';
    echo '</div><div class="wiz-top-right">';
    if ($isNew) {
        echo '<span id="peTopStep1"><button type="button" class="btn" id="peCancelBtn">取消</button> '
           . '<button type="button" class="btn primary pe-next-btn" id="peNextBtn">下一步</button></span>'
           . '<span id="peTopStep2" class="pe-hidden"><button type="button" class="btn" id="pePrevBtn">上一步</button> '
           . '<button type="submit" class="btn primary">保存商品</button></span>';
    } else {
        if (!empty($p['slug'])) {
            echo '<a class="btn" target="_blank" rel="noopener" href="' . e(url('product/' . $p['slug'])) . '">预览</a> '
               . '<a class="btn" href="' . e(url('admin/quick-checkout?slug=' . urlencode($p['slug']))) . '">快速结账链接/二维码</a> ';
        }
        echo '<button type="submit" class="btn primary">保存</button>';
    }
    echo '</div></header>';
}

function pw_steps() {
    echo '<div class="wiz-steps" id="peSteps">'
       . '<div class="wiz-step is-active" data-step="1"><span class="wiz-step-dot">1</span><span class="wiz-step-label">商品信息</span></div>'
       . '<div class="wiz-step-line"></div>'
       . '<div class="wiz-step" data-step="2"><span class="wiz-step-dot">2</span><span class="wiz-step-label">图片与款式</span></div>'
       . '</div>';
}

// 左主栏：标题 / 副标题 / 短描述(seo_desc) / 富文本描述
function pw_main_card($ctx) {
    $p = $ctx['p'];
    ?>
    <div class="pe-main">
      <section class="pe-card pe-card-main">
        <div class="pe-field">
          <label for="peTitle">商品标题 <span class="pe-required">*</span></label>
          <input id="peTitle" name="title" maxlength="255" value="<?= e($p['title']) ?>" placeholder="请输入商品标题" autocomplete="off">
          <span class="pe-count" data-count-for="peTitle"><?= pw_len($p['title']) ?>/255</span>
          <p class="pe-error pe-hidden" id="peTitleError">请输入商品标题</p>
        </div>
        <div class="pe-field">
          <label for="peSubtitle">副标题</label>
          <input id="peSubtitle" name="subtitle" maxlength="500" value="<?= e($p['subtitle'] ?? '') ?>" placeholder="详情页标题下方展示（主题支持时）">
          <span class="pe-count" data-count-for="peSubtitle"><?= pw_len($p['subtitle'] ?? '') ?>/500</span>
        </div>
        <div class="pe-field">
          <label for="peSeoDesc">短描述 / SEO描述</label>
          <textarea id="peSeoDesc" name="seo_desc" maxlength="500" rows="3" placeholder="一句话卖点，同时用作搜索引擎描述"><?= e($p['seo_desc'] ?? '') ?></textarea>
          <span class="pe-count" data-count-for="peSeoDesc"><?= pw_len($p['seo_desc'] ?? '') ?>/500</span>
        </div>
        <div class="pe-field">
          <label>商品描述</label>
          <div class="pe-editor-wrap" id="peEditorWrap">
            <div class="pe-toolbar">
              <div class="pe-toolbar-row">
                <select id="peBlockFmt" title="段落格式">
                  <option value="p">段落</option><option value="h2">标题 2</option>
                  <option value="h3">标题 3</option><option value="blockquote">引用</option>
                </select>
                <select id="peFontSize" title="字号">
                  <option value="">字号</option><option value="2">小</option>
                  <option value="3">中</option><option value="4">大</option><option value="5">特大</option>
                </select>
                <span class="pe-tool-sep"></span>
                <button type="button" class="pe-tool" data-cmd="bold" title="加粗"><strong>B</strong></button>
                <button type="button" class="pe-tool" data-cmd="italic" title="斜体"><em>I</em></button>
                <button type="button" class="pe-tool" data-cmd="underline" title="下划线"><u>U</u></button>
                <button type="button" class="pe-tool" data-cmd="strikeThrough" title="删除线"><s>S</s></button>
                <label class="pe-tool pe-tool-color" title="文字颜色">A<input type="color" id="peForeColor" value="#303133"></label>
                <label class="pe-tool pe-tool-color" title="背景色">底<input type="color" id="peBackColor" value="#fff3cd"></label>
                <span class="pe-tool-sep"></span>
                <button type="button" class="pe-tool" data-cmd="justifyLeft" title="左对齐">⫷</button>
                <button type="button" class="pe-tool" data-cmd="justifyCenter" title="居中">≡</button>
                <button type="button" class="pe-tool" data-cmd="justifyRight" title="右对齐">⫸</button>
                <button type="button" class="pe-tool" data-cmd="insertUnorderedList" title="项目列表">• 列表</button>
                <button type="button" class="pe-tool" data-cmd="insertOrderedList" title="编号列表">1. 列表</button>
              </div>
              <div class="pe-toolbar-row">
                <button type="button" class="pe-tool" id="peLinkBtn" title="插入链接">链接</button>
                <button type="button" class="pe-tool" data-cmd="unlink" title="取消链接">取消链接</button>
                <button type="button" class="pe-tool" id="peImgBtn" title="插入图片 URL">图片</button>
                <button type="button" class="pe-tool" id="peTableBtn" title="插入表格">表格</button>
                <button type="button" class="pe-tool" data-cmd="removeFormat" title="清除格式">清除格式</button>
                <span class="pe-tool-sep"></span>
                <button type="button" class="pe-tool" data-cmd="undo" title="撤销">↩ 撤销</button>
                <button type="button" class="pe-tool" data-cmd="redo" title="重做">↪ 重做</button>
                <span class="pe-spacer"></span>
                <button type="button" class="pe-tool" id="peFullBtn" title="全屏编辑">⛶ 全屏</button>
              </div>
            </div>
            <div class="pe-editor" id="peEditor" contenteditable="true"><?= $ctx['descHtml'] ?></div>
          </div>
          <textarea name="description" id="peDescription" class="pe-hidden"><?= e($ctx['descHtml']) ?></textarea>
          <p class="pe-hint">支持加粗、列表、链接、图片与表格；保存时自动过滤不安全标签。</p>
        </div>
      </section>
    </div>
    <?php
}

// 右栏 360：状态 / 发布渠道 / 分类 / 专辑 / 运费模板 / 虚拟数据 / 标签 / 更多设置
function pw_rail($ctx) {
    $p = $ctx['p'];
    $status = ($p['status'] ?? 'draft') === 'active' ? 'active' : 'draft';
    $colNames = [];
    foreach ($ctx['collections'] as $col) {
        if (in_array((int)$col['id'], $ctx['selectedCollections'], true)) $colNames[] = $col['title'];
    }
    ?>
    <aside class="pe-rail">
      <section class="pe-card">
        <div class="pe-field">
          <label for="peStatus">状态 <span class="pe-help" title="草稿：前台不可见，可继续编辑； 在售：立即在店铺前台展示并可下单。">?</span></label>
          <select id="peStatus" name="status">
            <option value="draft"<?= $status === 'draft' ? ' selected' : '' ?>>草稿</option>
            <option value="active"<?= $status === 'active' ? ' selected' : '' ?>>在售</option>
          </select>
          <p class="pe-hint">草稿前台不可见；在售立即展示并可下单。</p>
        </div>
        <div class="pe-field pe-field-row">
          <span>发布渠道</span>
          <label class="pe-switch-row">
            <span>首页精选</span>
            <span class="pe-switch"><input type="checkbox" name="featured" value="1"<?= !empty($p['featured']) ? ' checked' : '' ?>><span class="pe-switch-ui"></span></span>
          </label>
        </div>
      </section>

      <section class="pe-card">
        <div class="pe-field">
          <label>商品分类</label>
          <input type="hidden" name="category_id" id="peCategoryId" value="<?= e($p['category_id'] ?? '') ?>">
          <div class="pe-pick-row">
            <span id="peCategoryName" class="<?= $ctx['catName'] === '' ? 'pe-muted' : '' ?>"><?= e($ctx['catName'] !== '' ? $ctx['catName'] : '未选择分类') ?></span>
            <button type="button" class="pe-link-btn" data-open-modal="peCategoryModal">选择分类</button>
          </div>
        </div>
        <div class="pe-field">
          <label>商品专辑</label>
          <div class="pe-pick-row">
            <span id="peCollectionNames" class="<?= $colNames ? '' : 'pe-muted' ?>"><?= e($colNames ? implode('、', $colNames) : '未选择专辑') ?></span>
            <button type="button" class="pe-link-btn" data-open-modal="peCollectionModal">选择专辑</button>
          </div>
        </div>
        <div class="pe-field">
          <label for="peShippingTemplate">运费模板</label>
          <select id="peShippingTemplate" name="shipping_template_id">
            <option value="0">默认模板</option>
            <?php foreach ($ctx['zones'] as $z): ?>
            <option value="<?= (int)$z['id'] ?>"<?= (int)($p['shipping_template_id'] ?? 0) === (int)$z['id'] ? ' selected' : '' ?>><?= e($z['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </section>

      <section class="pe-card">
        <h3 class="pe-card-title">虚拟数据</h3>
        <div class="pe-grid2">
          <div class="pe-field"><label>虚拟销量</label><input type="number" name="virtual_sales" min="0" step="1" value="<?= (int)($p['virtual_sales'] ?? 0) ?>"></div>
          <div class="pe-field"><label>虚拟访问</label><input type="number" name="virtual_views" min="0" step="1" value="<?= (int)($p['virtual_views'] ?? 0) ?>"></div>
          <div class="pe-field"><label>虚拟收藏</label><input type="number" name="virtual_favorites" min="0" step="1" value="<?= (int)($p['virtual_favorites'] ?? 0) ?>"></div>
          <div class="pe-field"><label>虚拟加购</label><input type="number" name="virtual_carts" min="0" step="1" value="<?= (int)($p['virtual_carts'] ?? 0) ?>"></div>
        </div>
        <p class="pe-hint">与真实数据叠加展示，填 0 表示不使用。</p>
      </section>

      <section class="pe-card">
        <div class="pe-field">
          <label for="peTags">标签</label>
          <input id="peTags" name="tags" value="<?= e($p['tags'] ?? '') ?>" placeholder="逗号分隔，如 new,bestseller">
          <?php if ($ctx['tagsAll']): ?>
          <div class="pe-tag-chips">
            <?php foreach ($ctx['tagsAll'] as $t): ?>
            <button type="button" class="pe-tag-chip" data-tag="<?= e($t['name']) ?>"><?= e($t['name']) ?></button>
            <?php endforeach; ?>
          </div>
          <p class="pe-hint">点击已有标签即可添加。</p>
          <?php endif; ?>
        </div>
      </section>

      <details class="pe-card pe-more">
        <summary>更多设置</summary>
        <div class="pe-field"><label>URL 别名（slug）</label>
          <input name="slug" value="<?= e($p['slug'] ?? '') ?>" placeholder="留空按标题自动生成"></div>
        <div class="pe-field"><label>供应商</label>
          <input name="supplier" value="<?= e($p['supplier'] ?? '') ?>"></div>
        <div class="pe-field"><label>商品类型</label>
          <input name="product_type" value="<?= e($p['product_type'] ?? '') ?>" placeholder="如 Apparel / Digital"></div>
        <div class="pe-field"><label>排序（小在前）</label>
          <input type="number" name="sort_order" value="<?= (int)($p['sort_order'] ?? 0) ?>"></div>
        <div class="pe-field pe-field-row">
          <span>虚拟商品（无需物流）</span>
          <label class="pe-switch"><input type="checkbox" name="is_virtual" value="1"<?= !empty($p['is_virtual']) ? ' checked' : '' ?>><span class="pe-switch-ui"></span></label>
        </div>
      </details>
    </aside>
    <?php
}

// 图片卡：120 网格 + 添加位 + 素材库/批量上传；隐藏域 image / image_urls 与顺序同步
function pw_images_card($ctx) {
    ?>
    <section class="pe-card pe-images-card">
      <div class="pe-card-head">
        <h3 class="pe-card-title">商品图片</h3>
        <span class="pe-spacer"></span>
        <button type="button" class="pe-link-btn" data-open-modal="peMaterialModal">从素材库选择</button>
        <button type="button" class="pe-link-btn" id="peBatchUploadBtn">批量上传</button>
      </div>
      <div class="pe-img-grid" id="peImgGrid">
        <button type="button" class="pe-img-add" id="peImgAdd" title="添加图片">
          <span class="pe-img-add-plus">+</span><span>添加图片</span>
        </button>
      </div>
      <p class="pe-hint">拖拽图片可排序；第一张或标记「主图」的图片为商品主图。支持 jpg/png/webp/gif/svg，单张 ≤5MB，可多选。</p>
      <div class="pe-img-url-row">
        <input id="peImgUrlInput" placeholder="或粘贴图片 URL / 路径，如 https://… 或 uploads/xxx.jpg">
        <button type="button" class="btn" id="peImgUrlAdd">添加 URL 图片</button>
        <label class="pe-main-upload">或上传主图 <input type="file" name="main_image" id="peMainImageFile" accept="image/*"></label>
      </div>
      <input type="file" name="images[]" id="peImagesFile" accept="image/*" multiple class="pe-hidden">
      <input type="hidden" name="image" id="peImageHidden" value="<?= e($ctx['mainImage']) ?>">
      <textarea name="image_urls" id="peImageUrls" class="pe-hidden"><?= e(implode("\n", $ctx['imagePaths'])) ?></textarea>
    </section>
    <?php
}

// 款式卡：单一款式 / 多款式下划线标签
function pw_style_card($ctx) {
    $p = $ctx['p'];
    $multi = $ctx['hasVariants'];
    ?>
    <section class="pe-card pe-style-card">
      <h3 class="pe-card-title">款式</h3>
      <div class="pe-tabs" role="tablist">
        <button type="button" class="pe-tab<?= $multi ? '' : ' is-active' ?>" data-mode="single">单一款式</button>
        <button type="button" class="pe-tab<?= $multi ? ' is-active' : '' ?>" data-mode="multi">多款式</button>
      </div>

      <div id="peSinglePanel" class="<?= $multi ? 'pe-hidden' : '' ?>">
        <div class="pe-grid4">
          <div class="pe-field"><label>售价</label><input type="number" step="0.01" min="0" name="price" value="<?= e($p['price']) ?>"></div>
          <div class="pe-field"><label>原价（划线价，0=不显示）</label><input type="number" step="0.01" min="0" name="compare_price" value="<?= e($p['compare_price']) ?>"></div>
          <div class="pe-field"><label>成本价</label><input type="number" step="0.01" min="0" name="cost_price" value="<?= e($p['cost_price'] ?? 0) ?>"></div>
          <div class="pe-field"><label>库存</label><input type="number" step="1" name="stock" value="<?= e($p['stock']) ?>"></div>
          <div class="pe-field"><label>SKU</label><input name="sku" value="<?= e($p['sku'] ?? '') ?>"></div>
          <div class="pe-field"><label>条码</label><input name="barcode" value="<?= e($p['barcode'] ?? '') ?>"></div>
          <div class="pe-field"><label>重量 kg</label><input type="number" step="0.001" min="0" name="weight" value="<?= e($p['weight'] ?? 0) ?>"></div>
        </div>
        <p class="pe-hint">单件利润：<strong id="peProfitNow">-</strong>（售价 - 成本价）</p>
      </div>

      <div id="peMultiPanel" class="<?= $multi ? '' : 'pe-hidden' ?>">
        <?php foreach ([1, 2] as $n): $optName = trim((string)($p['option' . $n . '_name'] ?? '')); ?>
        <div class="pe-attr" data-attr="<?= $n ?>">
          <div class="pe-field pe-attr-name">
            <label>属性<?= $n ?>名称</label>
            <select class="pe-opt-name-select" data-attr="<?= $n ?>">
              <?php foreach (['Color', 'Size', '规格'] as $preset): ?>
              <option value="<?= e($preset) ?>"<?= $optName === $preset ? ' selected' : '' ?>><?= e($preset) ?></option>
              <?php endforeach; ?>
              <option value="__custom"<?= ($optName !== '' && !in_array($optName, ['Color', 'Size', '规格'], true)) || ($n === 2 && $optName === '') ? ' selected' : '' ?>>自定义</option>
            </select>
            <select name="option<?= $n ?>_display" title="前台展示方式">
              <?php foreach (['text' => '文字按钮', 'swatch' => '图片/色块', 'shape' => '形状图标'] as $dv => $dl): ?>
              <option value="<?= $dv ?>"<?= (($p['option' . $n . '_display'] ?? 'text') === $dv) ? ' selected' : '' ?>><?= $dl ?></option>
              <?php endforeach; ?>
            </select>
            <input name="option<?= $n ?>_name" id="peOption<?= $n ?>Name" value="<?= e($optName) ?>"
                   placeholder="自定义属性名（留空表示不用属性<?= $n ?>）"
                   class="<?= in_array($optName, ['Color', 'Size', '规格'], true) ? 'pe-hidden' : '' ?>">
          </div>
          <div class="pe-field pe-attr-values">
            <label>属性<?= $n ?>值（回车或逗号添加）</label>
            <div class="pe-value-box" id="peValues<?= $n ?>">
              <input class="pe-value-input" data-attr="<?= $n ?>" placeholder="<?= $n === 1 ? '如 Red，输入后回车' : '如 S / M / L，可留空' ?>">
            </div>
          </div>
        </div>
        <?php endforeach; ?>

        <div class="pe-batch-bar">
          <label class="pe-check"><input type="checkbox" id="peVariantCheckAll"> 全选</label>
          <input type="number" step="0.01" min="0" id="peBatchPrice" placeholder="批量售价">
          <input type="number" step="1" id="peBatchStock" placeholder="批量库存">
          <button type="button" class="btn" id="peBatchApply">应用到勾选行</button>
          <span class="pe-spacer"></span>
          <button type="button" class="pe-link-btn" id="peVariantReset">重新生成全部变体</button>
        </div>
        <div class="pe-table-scroll">
          <table class="pe-variant-table" id="peVariantTable">
            <thead><tr>
              <th class="pe-col-check"></th><th class="pe-col-img">变体图</th><th>组合</th>
              <th>售价</th><th>原价</th><th>成本</th><th>库存</th><th>SKU</th><th>条码</th><th>重量kg</th><th class="pe-col-del"></th>
            </tr></thead>
            <tbody id="peVariantBody"></tbody>
          </table>
          <p class="pe-hint pe-hidden" id="peVariantEmpty">先添加属性1值，变体表会自动生成。</p>
        </div>
        <p class="pe-hint">有变体时前台按变体价格/库存售卖；切回「单一款式」保存将清空全部变体。</p>
      </div>
    </section>
    <?php
}

function pw_seo_card($ctx) {
    $p = $ctx['p'];
    ?>
    <section class="pe-card pe-seo-card">
      <h3 class="pe-card-title">SEO</h3>
      <div class="pe-field">
        <label for="peSeoTitle">SEO 标题</label>
        <input id="peSeoTitle" name="seo_title" maxlength="255" value="<?= e($p['seo_title'] ?? '') ?>" placeholder="留空使用商品标题">
        <span class="pe-count" data-count-for="peSeoTitle"><?= pw_len($p['seo_title'] ?? '') ?>/255</span>
      </div>
      <p class="pe-hint">SEO 描述即上方「短描述 / SEO描述」；URL 别名在右栏「更多设置」中。</p>
    </section>
    <?php
}

// 统一弹窗：分类单选 / 专辑多选 / 素材库 / 变体图 / 离开确认 / 删除确认
function pw_modals($ctx) {
    ?>
    <div class="adm-modal pe-modal" id="peCategoryModal" hidden>
      <div class="adm-modal-mask" data-close-modal></div>
      <div class="adm-modal-box" role="dialog" aria-label="选择分类">
        <div class="adm-modal-head"><strong>选择分类</strong><button type="button" class="adm-modal-close" data-close-modal>×</button></div>
        <div class="adm-modal-body pe-modal-list">
          <label class="pe-modal-item"><input type="radio" name="pe_category_radio" value="" data-name="未选择分类"<?= empty($ctx['p']['category_id']) ? ' checked' : '' ?>> 未分类</label>
          <?php foreach ($ctx['catTree'] as $c): ?>
          <label class="pe-modal-item" style="padding-left:<?= 12 + max(0, (int)$c['depth'] - 1) * 22 ?>px">
            <input type="radio" name="pe_category_radio" value="<?= (int)$c['id'] ?>" data-name="<?= e($c['name']) ?>"<?= (int)($ctx['p']['category_id'] ?? 0) === (int)$c['id'] ? ' checked' : '' ?>>
            <?= (int)$c['depth'] > 1 ? '↳ ' : '' ?><?= e($c['name']) ?> <span class="pe-muted">（<?= (int)$c['depth'] ?>级）</span>
          </label>
          <?php endforeach; ?>
          <?php if (!$ctx['catTree']): ?><p class="pe-muted">暂无分类，可先到「商品分类」添加。</p><?php endif; ?>
        </div>
        <div class="adm-modal-foot">
          <button type="button" class="btn" data-close-modal>取消</button>
          <button type="button" class="btn primary" id="peCategoryConfirm">确定</button>
        </div>
      </div>
    </div>

    <div class="adm-modal pe-modal" id="peCollectionModal" hidden>
      <div class="adm-modal-mask" data-close-modal></div>
      <div class="adm-modal-box" role="dialog" aria-label="选择专辑">
        <div class="adm-modal-head"><strong>选择专辑</strong><button type="button" class="adm-modal-close" data-close-modal>×</button></div>
        <div class="adm-modal-body pe-modal-list">
          <?php foreach ($ctx['collections'] as $col): $auto = ($col['mode'] ?? 'manual') === 'auto'; ?>
          <label class="pe-modal-item">
            <input type="checkbox" name="collection_ids[]" value="<?= (int)$col['id'] ?>" data-name="<?= e($col['title']) ?>"
              <?= in_array((int)$col['id'], $ctx['selectedCollections'], true) ? ' checked' : '' ?><?= $auto ? ' disabled' : '' ?>>
            <?= e($col['title']) ?><?php if ($auto): ?> <span class="pe-muted">（自动规则专辑，成员由规则决定）</span><?php endif; ?>
          </label>
          <?php endforeach; ?>
          <?php if (!$ctx['collections']): ?><p class="pe-muted">暂无专辑，可先到「商品专辑」添加。</p><?php endif; ?>
        </div>
        <div class="adm-modal-foot">
          <button type="button" class="btn" data-close-modal>取消</button>
          <button type="button" class="btn primary" id="peCollectionConfirm">确定</button>
        </div>
      </div>
    </div>

    <div class="adm-modal pe-modal" id="peMaterialModal" hidden>
      <div class="adm-modal-mask" data-close-modal></div>
      <div class="adm-modal-box adm-modal-wide" role="dialog" aria-label="从素材库选择">
        <div class="adm-modal-head"><strong>从素材库选择</strong><button type="button" class="adm-modal-close" data-close-modal>×</button></div>
        <div class="adm-modal-body">
          <?php if ($ctx['materials']): ?>
          <div class="pe-material-grid">
            <?php foreach ($ctx['materials'] as $path): ?>
            <label class="pe-material-item" title="<?= e($path) ?>">
              <input type="checkbox" class="pe-material-check" value="<?= e($path) ?>">
              <img src="<?= e(pw_img_src($path)) ?>" alt="">
              <span><?= e(basename($path)) ?></span>
            </label>
            <?php endforeach; ?>
          </div>
          <?php else: ?><p class="pe-muted">素材库暂无图片，可先上传图片或到「素材管理」添加。</p><?php endif; ?>
        </div>
        <div class="adm-modal-foot">
          <button type="button" class="btn" data-close-modal>取消</button>
          <button type="button" class="btn primary" id="peMaterialConfirm">加入商品图片</button>
        </div>
      </div>
    </div>

    <div class="adm-modal pe-modal" id="peVariantImgModal" hidden>
      <div class="adm-modal-mask" data-close-modal></div>
      <div class="adm-modal-box" role="dialog" aria-label="变体图">
        <div class="adm-modal-head"><strong>变体图</strong><button type="button" class="adm-modal-close" data-close-modal>×</button></div>
        <div class="adm-modal-body">
          <div class="pe-field"><label>图片 URL / 路径</label>
            <input id="peVariantImgUrl" placeholder="https://… 或 uploads/xxx.jpg"></div>
          <p class="pe-hint">或从当前商品图片中选择：</p>
          <div class="pe-material-grid" id="peVariantImgGrid"></div>
        </div>
        <div class="adm-modal-foot">
          <button type="button" class="btn" id="peVariantImgClear">清除变体图</button>
          <span class="pe-spacer"></span>
          <button type="button" class="btn" data-close-modal>取消</button>
          <button type="button" class="btn primary" id="peVariantImgConfirm">确定</button>
        </div>
      </div>
    </div>

    <div class="adm-modal pe-modal" id="peLeaveModal" hidden>
      <div class="adm-modal-mask" data-close-modal></div>
      <div class="adm-modal-box adm-modal-small" role="dialog" aria-label="未保存更改">
        <div class="adm-modal-head"><strong>放弃未保存的更改？</strong><button type="button" class="adm-modal-close" data-close-modal>×</button></div>
        <div class="adm-modal-body"><p>当前商品有未保存的更改，离开后将丢失。</p></div>
        <div class="adm-modal-foot">
          <button type="button" class="btn" data-close-modal>继续编辑</button>
          <button type="button" class="btn primary" id="peLeaveConfirm">放弃并离开</button>
        </div>
      </div>
    </div>

    <?php if (!$ctx['isNew']): ?>
    <div class="adm-modal pe-modal" id="peDeleteModal" hidden>
      <div class="adm-modal-mask" data-close-modal></div>
      <div class="adm-modal-box adm-modal-small" role="dialog" aria-label="删除商品">
        <div class="adm-modal-head"><strong>删除商品</strong><button type="button" class="adm-modal-close" data-close-modal>×</button></div>
        <div class="adm-modal-body"><p>确定删除商品「<?= e($ctx['p']['title']) ?>」？图片、变体与标签关联将一并删除，此操作不可恢复。</p></div>
        <div class="adm-modal-foot">
          <button type="button" class="btn" data-close-modal>取消</button>
          <button type="button" class="btn danger" id="peDeleteConfirm">确定删除</button>
        </div>
      </div>
    </div>
    <?php endif;
}

// 内嵌兜底样式：用 :where() 降特异性，assets/admin.css 有同名类时以其为准，这里只补关键布局
function pw_inline_style() {
    echo '<style>'
    . ':where(.pe-body){margin:0;background:#eef1f7}'
    . '.pe-hidden{display:none!important}'
    . ':where(.wiz-top){position:sticky;top:0;z-index:80;display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 18px;background:#fff;border-bottom:1px solid #e4e7f0}'
    . ':where(.wiz-back){color:#303133;font-size:14px}'
    . ':where(.wiz-top-title){margin-left:14px;font-weight:600}'
    . ':where(.pe-next-btn){opacity:.55}'
    . ':where(.pe-next-btn.is-ready){opacity:1}'
    . ':where(.wiz-steps){display:flex;align-items:center;justify-content:center;gap:10px;padding:18px 12px 4px}'
    . ':where(.wiz-step){display:flex;align-items:center;gap:8px;color:#909399}'
    . ':where(.wiz-step-dot){width:32px;height:32px;border-radius:50%;background:#dcdfe6;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:600}'
    . ':where(.wiz-step.is-active){color:#303133;font-weight:600}'
    . ':where(.wiz-step.is-active .wiz-step-dot){background:#6c4cf1}'
    . ':where(.wiz-step.is-done .wiz-step-dot){background:#67c23a}'
    . ':where(.wiz-step-line){width:120px;border-top:2px dashed #c0c4cc}'
    . ':where(.pe-step){max-width:1240px;margin:0 auto;padding:14px 18px 28px}'
    . ':where(.pe-layout){display:grid;grid-template-columns:minmax(0,1fr) 360px;gap:14px;align-items:start}'
    . '@media(max-width:960px){:where(.pe-layout){grid-template-columns:1fr}}'
    . ':where(.pe-card){background:#fff;border:1px solid #e4e7f0;border-radius:8px;padding:16px;margin-bottom:14px}'
    . ':where(.pe-card-title){font-size:14px;margin:0 0 12px;font-weight:600}'
    . ':where(.pe-card-head){display:flex;align-items:center;gap:14px}'
    . ':where(.pe-field){position:relative;margin-bottom:14px}'
    . ':where(.pe-field>label){display:block;font-size:13px;font-weight:600;margin-bottom:6px}'
    . ':where(.pe-field input:not([type=checkbox]):not([type=color]),.pe-field select,.pe-field textarea){width:100%;box-sizing:border-box;padding:8px 10px;border:1px solid #dcdfe6;border-radius:6px;font:inherit;background:#fff}'
    . ':where(.pe-field input.pe-invalid){border-color:#f56c6c;box-shadow:0 0 0 2px rgba(245,108,108,.15)}'
    . ':where(.pe-required){color:#f56c6c}'
    . ':where(.pe-field input[maxlength],.pe-field textarea[maxlength]){padding-right:64px}'
    . ':where(.pe-count){position:absolute;right:8px;bottom:8px;color:#c0c4cc;font-size:11px;pointer-events:none}'
    . ':where(.pe-error){color:#f56c6c;font-size:12px;margin:4px 0 0}'
    . ':where(.pe-hint){color:#909399;font-size:12px;margin:6px 0 0}'
    . ':where(.pe-muted){color:#909399}'
    . ':where(.pe-help){display:inline-flex;width:15px;height:15px;border-radius:50%;background:#e4e7f0;color:#606266;align-items:center;justify-content:center;font-size:11px;cursor:help}'
    . ':where(.pe-spacer){flex:1}'
    . ':where(.pe-field-row){display:flex;align-items:center;justify-content:space-between;gap:10px}'
    . ':where(.pe-switch-row){display:flex;align-items:center;gap:10px}'
    . ':where(.pe-switch){position:relative;display:inline-block;width:40px;height:22px;flex:0 0 40px}'
    . ':where(.pe-switch input){opacity:0;width:0;height:0;position:absolute}'
    . ':where(.pe-switch-ui){position:absolute;inset:0;background:#dcdfe6;border-radius:11px;transition:.2s;cursor:pointer}'
    . ':where(.pe-switch-ui:before){content:"";position:absolute;width:18px;height:18px;border-radius:50%;background:#fff;top:2px;left:2px;transition:.2s;box-shadow:0 1px 3px rgba(0,0,0,.2)}'
    . ':where(.pe-switch input:checked+.pe-switch-ui){background:#6c4cf1}'
    . ':where(.pe-switch input:checked+.pe-switch-ui:before){transform:translateX(18px)}'
    . ':where(.pe-pick-row){display:flex;align-items:center;justify-content:space-between;gap:10px}'
    . ':where(.pe-link-btn){background:none;border:0;color:#6c4cf1;cursor:pointer;font:inherit;padding:0;white-space:nowrap}'
    . ':where(.pe-link-btn:hover){text-decoration:underline}'
    . ':where(.pe-grid2){display:grid;grid-template-columns:1fr 1fr;gap:0 12px}'
    . ':where(.pe-grid4){display:grid;grid-template-columns:repeat(4,1fr);gap:0 12px}'
    . '@media(max-width:760px){:where(.pe-grid4){grid-template-columns:1fr 1fr}}'
    . ':where(.pe-tag-chips){display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}'
    . ':where(.pe-tag-chip){border:1px solid #e4e7f0;background:#f5f7fa;border-radius:12px;padding:2px 10px;cursor:pointer;font:inherit;font-size:12px}'
    . ':where(.pe-tag-chip:hover){color:#6c4cf1;border-color:#c9bcff}'
    . ':where(.pe-more>summary){cursor:pointer;font-weight:600;font-size:14px;list-style:none}'
    . ':where(.pe-more>summary::-webkit-details-marker){display:none}'
    . ':where(.pe-more[open]>summary){margin-bottom:12px}'
    // 富文本
    . ':where(.pe-editor-wrap){border:1px solid #dcdfe6;border-radius:6px;overflow:hidden;background:#fff}'
    . ':where(.pe-editor-wrap.is-full){position:fixed;inset:0;z-index:1000;display:flex;flex-direction:column;border-radius:0}'
    . ':where(.pe-toolbar){background:#fafbfc;border-bottom:1px solid #e4e7f0;padding:6px 8px}'
    . ':where(.pe-toolbar-row){display:flex;align-items:center;gap:4px;flex-wrap:wrap;padding:2px 0}'
    . ':where(.pe-tool){border:1px solid transparent;background:none;border-radius:4px;padding:4px 8px;cursor:pointer;font:inherit;font-size:13px;color:#303133;display:inline-flex;align-items:center;gap:4px}'
    . ':where(.pe-tool:hover){background:#f0ebff;border-color:#e4e7f0}'
    . ':where(.pe-tool-sep){width:1px;height:18px;background:#e4e7f0;margin:0 4px}'
    . ':where(.pe-tool-color input[type=color]){width:22px;height:22px;border:0;padding:0;background:none;cursor:pointer}'
    . ':where(.pe-toolbar select){width:auto;min-width:92px;height:30px;padding:4px 6px;border:1px solid #dcdfe6;border-radius:4px;font:inherit}'
    . ':where(.pe-editor){min-height:480px;padding:14px 16px;outline:0;line-height:1.7;overflow-y:auto}'
    . ':where(.pe-editor-wrap.is-full .pe-editor){flex:1}'
    . ':where(.pe-editor table){border-collapse:collapse}'
    . ':where(.pe-editor td,.pe-editor th){border:1px solid #dcdfe6;padding:6px 10px;min-width:60px}'
    . ':where(.pe-editor img){max-width:100%}'
    // 图片网格
    . ':where(.pe-img-grid){display:flex;flex-wrap:wrap;gap:12px}'
    . ':where(.pe-img-item){position:relative;width:120px;height:120px;border:1px solid #e4e7f0;border-radius:8px;overflow:hidden;background:#fafbfc;cursor:grab}'
    . ':where(.pe-img-item img){width:100%;height:100%;object-fit:cover;display:block;pointer-events:none}'
    . ':where(.pe-img-item.is-dragging){opacity:.4}'
    . ':where(.pe-img-item.is-main){border-color:#6c4cf1;box-shadow:0 0 0 2px rgba(108,76,241,.25)}'
    . ':where(.pe-img-badge){position:absolute;top:6px;left:6px;background:#6c4cf1;color:#fff;font-size:11px;border-radius:4px;padding:1px 7px}'
    . ':where(.pe-img-actions){position:absolute;left:0;right:0;bottom:0;display:flex;background:rgba(16,28,58,.72)}'
    . ':where(.pe-img-actions button){flex:1;background:none;border:0;color:#fff;font-size:12px;padding:5px 0;cursor:pointer}'
    . ':where(.pe-img-actions button:hover){background:rgba(108,76,241,.85)}'
    . ':where(.pe-img-add){width:120px;height:120px;border:1.5px dashed #6c4cf1;border-radius:8px;background:#f7f4ff;color:#6c4cf1;cursor:pointer;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px;font:inherit}'
    . ':where(.pe-img-add-plus){font-size:28px;line-height:1}'
    . ':where(.pe-img-url-row){display:flex;gap:10px;align-items:center;margin-top:12px;flex-wrap:wrap}'
    . ':where(.pe-img-url-row input:not([type=file])){flex:1;min-width:220px;padding:8px 10px;border:1px solid #dcdfe6;border-radius:6px;font:inherit}'
    . ':where(.pe-main-upload){color:#606266;font-size:12px}'
    // 款式
    . ':where(.pe-tabs){display:flex;gap:22px;border-bottom:1px solid #e4e7f0;margin-bottom:16px}'
    . ':where(.pe-tab){background:none;border:0;border-bottom:2px solid transparent;padding:8px 2px;cursor:pointer;font:inherit;font-size:14px;color:#606266;margin-bottom:-1px}'
    . ':where(.pe-tab.is-active){color:#6c4cf1;border-bottom-color:#6c4cf1;font-weight:600}'
    . ':where(.pe-attr){display:grid;grid-template-columns:240px 1fr;gap:14px;margin-bottom:6px}'
    . '@media(max-width:760px){:where(.pe-attr){grid-template-columns:1fr}}'
    . ':where(.pe-attr-name select){margin-bottom:6px}'
    . ':where(.pe-value-box){display:flex;flex-wrap:wrap;gap:6px;align-items:center;border:1px solid #dcdfe6;border-radius:6px;padding:6px 8px;min-height:38px;background:#fff}'
    . ':where(.pe-value-chip){display:inline-flex;align-items:center;gap:5px;background:#f0ebff;color:#5a3ee0;border-radius:12px;padding:2px 6px 2px 10px;font-size:12px}'
    . ':where(.pe-value-chip button){border:0;background:none;cursor:pointer;color:#909399;padding:0 2px;font-size:13px}'
    . ':where(.pe-value-input){border:0!important;outline:0;flex:1;min-width:130px;padding:4px!important}'
    . ':where(.pe-batch-bar){display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:14px 0 10px}'
    . ':where(.pe-batch-bar input[type=number]){width:110px;padding:7px 9px;border:1px solid #dcdfe6;border-radius:6px;font:inherit}'
    . ':where(.pe-table-scroll){overflow-x:auto}'
    . ':where(.pe-variant-table){border-collapse:collapse;width:100%;font-size:13px}'
    . ':where(.pe-variant-table th){text-align:left;color:#909399;font-weight:500;padding:7px 6px;border-bottom:1px solid #e4e7f0;white-space:nowrap;background:#fafbfc}'
    . ':where(.pe-variant-table td){padding:6px;border-bottom:1px solid #f0f2f7;vertical-align:middle}'
    . ':where(.pe-variant-table input:not([type=checkbox])){width:110px;height:32px;box-sizing:border-box;padding:5px 8px;border:1px solid #dcdfe6;border-radius:5px;font:inherit}'
    . ':where(.pe-variant-combo){white-space:nowrap;font-weight:600}'
    . ':where(.pe-variant-img-cell){display:flex;flex-direction:column;gap:4px}'
    . ':where(.pe-variant-thumb){width:64px;height:64px;border:1px dashed #c0c4cc;border-radius:6px;background:#fafbfc;cursor:pointer;padding:0;overflow:hidden;color:#909399;font-size:11px}'
    . ':where(.pe-variant-thumb img){width:100%;height:100%;object-fit:cover;display:block}'
    . ':where(.pe-variant-del){border:0;background:none;color:#f56c6c;cursor:pointer;font-size:15px}'
    . ':where(.pe-bottom-bar){display:flex;align-items:center;gap:12px;margin-top:6px}'
    . ':where(.pe-delete-btn){color:#f56c6c}'
    . ':where(.pe-flash){max-width:1240px;margin:12px auto 0}'
    // 弹窗（注意：admin.css 的 .adm-modal 是 420px 宽的弹窗盒子、.adm-modal-mask 是 fixed 全屏层，
    // 与此处结构同名冲突，曾导致面板被压到左侧且遮罩盖住面板点选不到。
    // 用 .pe-modal 提高优先级完整覆盖，勿改回 :where()。）
    . '.adm-modal.pe-modal[hidden]{display:none!important}'
    . '.adm-modal.pe-modal{position:fixed;inset:0;z-index:900;display:flex;align-items:center;justify-content:center;width:auto;max-width:none;background:transparent;border-radius:0;box-shadow:none;overflow:visible;animation:none;padding:20px;box-sizing:border-box}'
    . '.adm-modal.pe-modal>.adm-modal-mask{position:absolute;inset:0;z-index:0;background:rgba(16,28,58,.45);display:block;padding:0}'
    . '.adm-modal.pe-modal>.adm-modal-box{position:relative;z-index:1;background:#fff;border-radius:10px;width:min(480px,92vw);max-height:86vh;display:flex;flex-direction:column;box-shadow:0 18px 50px rgba(16,28,58,.25);overflow:hidden}'
    . '.adm-modal.pe-modal>.adm-modal-box.adm-modal-wide{width:min(760px,94vw)}'
    . '.adm-modal.pe-modal>.adm-modal-box.adm-modal-small{width:min(400px,92vw)}'
    . '.adm-modal.pe-modal .adm-modal-head{display:flex;align-items:center;justify-content:space-between;padding:14px 18px;border-bottom:1px solid #e4e7f0;font-size:15px}'
    . '.adm-modal.pe-modal .adm-modal-close{border:0;background:none;font-size:20px;cursor:pointer;color:#909399;line-height:1;padding:2px 6px}'
    . '.adm-modal.pe-modal .adm-modal-body{padding:14px 18px;overflow-y:auto}'
    . '.adm-modal.pe-modal .adm-modal-foot{display:flex;align-items:center;justify-content:flex-end;gap:10px;padding:12px 18px;border-top:1px solid #e4e7f0}'
    . ':where(.pe-modal-item){display:flex;align-items:center;gap:8px;padding:8px 12px;border-radius:6px;cursor:pointer}'
    . ':where(.pe-modal-item:hover){background:#f7f4ff}'
    . ':where(.pe-material-grid){display:grid;grid-template-columns:repeat(auto-fill,minmax(104px,1fr));gap:10px}'
    . ':where(.pe-material-item){position:relative;border:1px solid #e4e7f0;border-radius:8px;padding:6px;cursor:pointer;text-align:center;font-size:11px;color:#606266;word-break:break-all}'
    . ':where(.pe-material-item img){width:100%;height:84px;object-fit:cover;border-radius:5px;display:block;margin-bottom:4px}'
    . ':where(.pe-material-item input){position:absolute;top:10px;left:10px}'
    . ':where(.pe-material-item.is-picked){border-color:#6c4cf1;box-shadow:0 0 0 2px rgba(108,76,241,.25)}'
    . '</style>';
}

function pw_scripts($ctx) {
    $jsVer = defined('SL_ROOT') ? (defined('SL_VERSION') ? SL_VERSION . '-' : '') . @filemtime(SL_ROOT . '/assets/admin.js') : 1;
    echo '<script src="' . e(url('assets/admin.js')) . '?v=' . $jsVer . '"></script>';
    $config = [
        'isNew' => $ctx['isNew'],
        'listUrl' => url('admin/products'),
        'base' => url(''),
        'mainImage' => $ctx['mainImage'],
        'images' => array_map(function ($path) {
            return ['path' => $path, 'src' => pw_img_src($path)];
        }, $ctx['imagePaths']),
        'values1' => $ctx['values1'],
        'values2' => $ctx['values2'],
        'variants' => array_map(function ($v) {
            return ['o1' => (string)$v['option1'], 'o2' => (string)($v['option2'] ?? ''),
                'price' => (string)$v['price'], 'compare' => (string)($v['compare_price'] ?? 0),
                'cost' => (string)($v['cost_price'] ?? 0), 'stock' => (string)$v['stock'],
                'sku' => (string)($v['sku'] ?? ''), 'barcode' => (string)($v['barcode'] ?? ''),
                'weight' => (string)($v['weight'] ?? 0), 'image' => (string)($v['image'] ?? '')];
        }, $ctx['variants']),
        'multi' => $ctx['hasVariants'],
        'descOriginal' => $ctx['descOriginal'],
    ];
    $json = json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    $js = <<<'JS'
(function(){
"use strict";
var CFG = __PE_CONFIG__;
var $ = function(s, r){ return (r||document).querySelector(s); };
var $$ = function(s, r){ return Array.prototype.slice.call((r||document).querySelectorAll(s)); };
var form = $("#peForm");
var dirty = false, submitting = false, editorDirty = false, step = 1;
var mode = CFG.multi ? "multi" : "single";

function markDirty(){
  dirty = true;
  var nb = $("#peNextBtn"); if (nb) nb.classList.add("is-ready");
}
form.addEventListener("input", markDirty);
form.addEventListener("change", markDirty);

/* ---------- 字数统计 ---------- */
$$("[data-count-for]").forEach(function(span){
  var input = document.getElementById(span.getAttribute("data-count-for"));
  if (!input) return;
  var max = input.getAttribute("maxlength");
  var update = function(){ span.textContent = Array.from(input.value).length + "/" + max; };
  input.addEventListener("input", update); update();
});

/* ---------- 标题校验 / 步骤 ---------- */
function validateTitle(){
  var t = $("#peTitle"), err = $("#peTitleError");
  var ok = t.value.trim() !== "";
  t.classList.toggle("pe-invalid", !ok);
  err.classList.toggle("pe-hidden", ok);
  if (!ok) { t.focus(); t.scrollIntoView({block:"center", behavior:"smooth"}); }
  return ok;
}
$("#peTitle").addEventListener("input", function(){
  if (this.value.trim() !== "") { this.classList.remove("pe-invalid"); $("#peTitleError").classList.add("pe-hidden"); }
});
function goStep(n){
  step = n;
  $("#peStep1").classList.toggle("pe-hidden", n !== 1);
  $("#peStep2").classList.toggle("pe-hidden", n !== 2);
  var t1 = $("#peTopStep1"), t2 = $("#peTopStep2");
  if (t1) t1.classList.toggle("pe-hidden", n !== 1);
  if (t2) t2.classList.toggle("pe-hidden", n !== 2);
  $$("#peSteps .wiz-step").forEach(function(el){
    var s = parseInt(el.getAttribute("data-step"), 10);
    el.classList.toggle("is-active", s === n);
    el.classList.toggle("is-done", s < n);
    el.querySelector(".wiz-step-dot").textContent = s < n ? "✓" : String(s);
  });
  window.scrollTo({top:0, behavior:"smooth"});
}
var nextBtn = $("#peNextBtn");
if (nextBtn) nextBtn.addEventListener("click", function(){ if (validateTitle()) goStep(2); });
["pePrevBtn", "pePrevBtn2"].forEach(function(id){
  var b = document.getElementById(id);
  if (b) b.addEventListener("click", function(){ goStep(1); });
});

/* ---------- 未保存离开 ---------- */
window.addEventListener("beforeunload", function(e){
  if (dirty && !submitting) { e.preventDefault(); e.returnValue = ""; }
});
function leaveGuard(ev){
  if (dirty && !submitting) { ev.preventDefault(); openModal("peLeaveModal"); }
}
$("#peBackLink").addEventListener("click", leaveGuard);
var cancelBtn = $("#peCancelBtn");
if (cancelBtn) cancelBtn.addEventListener("click", function(ev){
  if (dirty) { ev.preventDefault(); openModal("peLeaveModal"); }
  else location.href = CFG.listUrl;
});
$("#peLeaveConfirm").addEventListener("click", function(){
  submitting = true; location.href = CFG.listUrl;
});

/* ---------- 弹窗 ---------- */
function openModal(id){ var m = document.getElementById(id); if (m) m.hidden = false; }
function closeModal(el){ var m = el.closest(".adm-modal"); if (m) m.hidden = true; }
$$("[data-open-modal]").forEach(function(b){
  b.addEventListener("click", function(){ openModal(b.getAttribute("data-open-modal")); });
});
$$("[data-close-modal]").forEach(function(b){
  b.addEventListener("click", function(){ closeModal(b); });
});
document.addEventListener("keydown", function(e){
  if (e.key === "Escape") $$(".adm-modal:not([hidden])").forEach(function(m){ m.hidden = true; });
});
$("#peCategoryConfirm").addEventListener("click", function(){
  var r = $('input[name="pe_category_radio"]:checked');
  if (r) {
    $("#peCategoryId").value = r.value;
    var nameEl = $("#peCategoryName");
    nameEl.textContent = r.getAttribute("data-name") || "未选择分类";
    nameEl.classList.toggle("pe-muted", !r.value);
    markDirty();
  }
  closeModal(this);
});
$("#peCollectionConfirm").addEventListener("click", function(){
  var names = $$('input[name="collection_ids[]"]:checked').map(function(c){ return c.getAttribute("data-name"); }).filter(Boolean);
  var el = $("#peCollectionNames");
  el.textContent = names.length ? names.join("、") : "未选择专辑";
  el.classList.toggle("pe-muted", !names.length);
  markDirty(); closeModal(this);
});
var deleteBtn = $("#peDeleteBtn");
if (deleteBtn) deleteBtn.addEventListener("click", function(){ openModal("peDeleteModal"); });
var deleteConfirm = $("#peDeleteConfirm");
if (deleteConfirm) deleteConfirm.addEventListener("click", function(){
  submitting = true; $("#peDeleteForm").submit();
});

/* ---------- 标签 ---------- */
$$(".pe-tag-chip").forEach(function(chip){
  chip.addEventListener("click", function(){
    var input = $("#peTags"), tag = chip.getAttribute("data-tag");
    var cur = input.value.split(",").map(function(s){ return s.trim(); }).filter(Boolean);
    if (!cur.some(function(s){ return s.toLowerCase() === tag.toLowerCase(); })) {
      cur.push(tag); input.value = cur.join(","); markDirty();
    }
    input.focus();
  });
});

/* ---------- 富文本 ---------- */
var editor = $("#peEditor"), descField = $("#peDescription"), savedRange = null;
try { document.execCommand("styleWithCSS", false, true); } catch (e) {}
function saveRange(){
  var sel = window.getSelection();
  if (sel.rangeCount && editor.contains(sel.anchorNode)) savedRange = sel.getRangeAt(0).cloneRange();
}
["keyup", "mouseup", "focus"].forEach(function(ev){ editor.addEventListener(ev, saveRange); });
document.addEventListener("selectionchange", saveRange);
function restoreRange(){
  editor.focus();
  if (savedRange) {
    var sel = window.getSelection();
    sel.removeAllRanges(); sel.addRange(savedRange);
  }
}
function syncEditor(){ descField.value = editor.innerHTML; }
editor.addEventListener("input", function(){ editorDirty = true; syncEditor(); markDirty(); saveRange(); });
function exec(cmd, val){
  restoreRange();
  try { document.execCommand(cmd, false, val || null); } catch (e) {}
  editorDirty = true; syncEditor(); markDirty(); saveRange();
}
$$(".pe-tool[data-cmd]").forEach(function(btn){
  btn.addEventListener("mousedown", function(e){ e.preventDefault(); });
  btn.addEventListener("click", function(){ exec(btn.getAttribute("data-cmd")); });
});
$("#peBlockFmt").addEventListener("change", function(){
  restoreRange();
  var v = this.value;
  if (!document.execCommand("formatBlock", false, v)) document.execCommand("formatBlock", false, "<" + v + ">");
  editorDirty = true; syncEditor(); markDirty();
});
$("#peFontSize").addEventListener("change", function(){
  var px = {2:"13px", 3:"16px", 4:"20px", 5:"24px"}[this.value];
  this.value = "";
  if (!px) return;
  restoreRange();
  var sel = window.getSelection();
  if (!sel.rangeCount || sel.isCollapsed) return;
  var range = sel.getRangeAt(0), span = document.createElement("span");
  span.style.fontSize = px;
  try { range.surroundContents(span); }
  catch (e) { span.appendChild(range.extractContents()); range.insertNode(span); }
  sel.removeAllRanges();
  var r = document.createRange(); r.selectNodeContents(span); sel.addRange(r);
  editorDirty = true; syncEditor(); markDirty(); saveRange();
});
$("#peForeColor").addEventListener("input", function(){ exec("foreColor", this.value); });
$("#peBackColor").addEventListener("input", function(){
  restoreRange();
  if (!document.execCommand("hiliteColor", false, this.value)) document.execCommand("backColor", false, this.value);
  editorDirty = true; syncEditor(); markDirty(); saveRange();
});
function safePromptUrl(label){
  var u = prompt(label, "https://");
  if (!u) return null;
  u = u.trim();
  if (!/^(https?:\/\/|mailto:|\/|#)/i.test(u)) { alert("请输入 http/https 链接或站内路径"); return null; }
  return u;
}
$("#peLinkBtn").addEventListener("click", function(){
  var u = safePromptUrl("请输入链接地址"); if (u) exec("createLink", u);
});
$("#peImgBtn").addEventListener("click", function(){
  var u = safePromptUrl("请输入图片 URL"); if (u) exec("insertImage", u);
});
$("#peTableBtn").addEventListener("click", function(){
  var rows = parseInt(prompt("表格行数", "3"), 10), cols = parseInt(prompt("表格列数", "3"), 10);
  if (!(rows >= 1 && rows <= 20 && cols >= 1 && cols <= 10)) { alert("行数 1-20、列数 1-10"); return; }
  var html = "<table><tbody>";
  for (var i = 0; i < rows; i++) {
    html += "<tr>";
    for (var j = 0; j < cols; j++) html += "<td><br></td>";
    html += "</tr>";
  }
  exec("insertHTML", html + "</tbody></table><p><br></p>");
});
$("#peFullBtn").addEventListener("click", function(){
  var wrap = $("#peEditorWrap"), full = wrap.classList.toggle("is-full");
  this.textContent = full ? "⛶ 退出全屏" : "⛶ 全屏";
  editor.focus();
});

/* ---------- 图片 ---------- */
var uidSeq = 0;
var imgItems = CFG.images.map(function(im){
  return {uid: ++uidSeq, kind: "path", path: im.path, src: im.src, file: null};
});
var mainUid = null;
imgItems.forEach(function(it){ if (it.path === CFG.mainImage) mainUid = it.uid; });
if (mainUid === null && imgItems.length) mainUid = imgItems[0].uid;
var imgGrid = $("#peImgGrid"), imgAdd = $("#peImgAdd"), filesInput = $("#peImagesFile");

function resolveSrc(path){
  if (/^(https?:)?\/\//i.test(path) || path.charAt(0) === "/" || path.indexOf("data:") === 0) return path;
  return CFG.base + path;
}
function renderImages(){
  $$(".pe-img-item", imgGrid).forEach(function(el){ el.remove(); });
  imgItems.forEach(function(it){
    var div = document.createElement("div");
    div.className = "pe-img-item" + (it.uid === mainUid ? " is-main" : "");
    div.draggable = true; div.setAttribute("data-uid", it.uid);
    var img = document.createElement("img"); img.src = it.src; img.alt = "";
    div.appendChild(img);
    if (it.uid === mainUid) {
      var badge = document.createElement("span");
      badge.className = "pe-img-badge"; badge.textContent = "主图"; div.appendChild(badge);
    }
    var actions = document.createElement("div"); actions.className = "pe-img-actions";
    var setMain = document.createElement("button");
    setMain.type = "button"; setMain.textContent = it.uid === mainUid ? "已是主图" : "设为主图";
    setMain.setAttribute("data-act", "main");
    var del = document.createElement("button");
    del.type = "button"; del.textContent = "删除"; del.setAttribute("data-act", "del");
    actions.appendChild(setMain); actions.appendChild(del); div.appendChild(actions);
    imgGrid.insertBefore(div, imgAdd);
  });
}
function syncImages(){
  var paths = imgItems.filter(function(it){ return it.kind === "path"; })
                      .map(function(it){ return it.path; });
  $("#peImageUrls").value = paths.join("\n");
  var main = imgItems.filter(function(it){ return it.uid === mainUid; })[0] || null;
  var mainFileInput = $("#peMainImageFile");
  // 待上传文件重排进 images[]；主图若是待上传文件则走 main_image（旧保存优先取它作主图）
  try {
    var dt = new DataTransfer(), dtMain = new DataTransfer();
    imgItems.forEach(function(it){
      if (it.kind !== "file") return;
      if (main && it.uid === main.uid) dtMain.items.add(it.file);
      else dt.items.add(it.file);
    });
    filesInput.files = dt.files;
    mainFileInput.files = dtMain.files;
  } catch (e) { /* 老浏览器不支持 DataTransfer 时保留原生 FileList */ }
  $("#peImageHidden").value = (main && main.kind === "path") ? main.path : "";
}
function refreshImages(){ renderImages(); syncImages(); }
imgGrid.addEventListener("click", function(e){
  var btn = e.target.closest("button[data-act]"); if (!btn) return;
  var uid = parseInt(btn.closest(".pe-img-item").getAttribute("data-uid"), 10);
  if (btn.getAttribute("data-act") === "del") {
    imgItems = imgItems.filter(function(it){ return it.uid !== uid; });
    if (mainUid === uid) mainUid = imgItems.length ? imgItems[0].uid : null;
  } else {
    mainUid = uid;
    imgItems.sort(function(a, b){ return (b.uid === uid) - (a.uid === uid); }); // 主图置首，顺序与 image_urls 一致
  }
  markDirty(); refreshImages();
});
var dragUid = null;
imgGrid.addEventListener("dragstart", function(e){
  var item = e.target.closest(".pe-img-item"); if (!item) return;
  dragUid = parseInt(item.getAttribute("data-uid"), 10);
  item.classList.add("is-dragging");
  e.dataTransfer.effectAllowed = "move";
  try { e.dataTransfer.setData("text/plain", String(dragUid)); } catch (err) {}
});
imgGrid.addEventListener("dragend", function(){
  $$(".pe-img-item.is-dragging", imgGrid).forEach(function(el){ el.classList.remove("is-dragging"); });
  commitDragOrder();
});
imgGrid.addEventListener("dragover", function(e){
  var item = e.target.closest(".pe-img-item");
  if (!item || dragUid === null) return;
  e.preventDefault();
  var dragged = imgGrid.querySelector('.pe-img-item[data-uid="' + dragUid + '"]');
  if (!dragged || dragged === item) return;
  var rect = item.getBoundingClientRect();
  var after = (e.clientX - rect.left) > rect.width / 2;
  imgGrid.insertBefore(dragged, after ? item.nextSibling : item);
});
function commitDragOrder(){
  if (dragUid === null) return;
  var order = $$(".pe-img-item", imgGrid).map(function(el){ return parseInt(el.getAttribute("data-uid"), 10); });
  imgItems.sort(function(a, b){ return order.indexOf(a.uid) - order.indexOf(b.uid); });
  dragUid = null;
  markDirty(); refreshImages();
}
imgGrid.addEventListener("drop", function(e){ e.preventDefault(); commitDragOrder(); });
function addFiles(fileList, asMain){
  Array.prototype.slice.call(fileList).forEach(function(file, idx){
    if (!/^image\//.test(file.type)) return;
    var it = {uid: ++uidSeq, kind: "file", path: "", src: "", file: file};
    if (asMain && idx === 0) { imgItems.unshift(it); mainUid = it.uid; }
    else imgItems.push(it);
    if (mainUid === null) mainUid = it.uid;
    var reader = new FileReader();
    reader.onload = function(){ it.src = reader.result; renderImages(); };
    reader.readAsDataURL(file);
  });
  markDirty(); refreshImages();
}
imgAdd.addEventListener("click", function(){ filesInput.click(); });
$("#peBatchUploadBtn").addEventListener("click", function(){ filesInput.click(); });
filesInput.addEventListener("change", function(){
  if (this.files.length) addFiles(this.files, false);
});
$("#peMainImageFile").addEventListener("change", function(){
  if (this.files.length) addFiles(this.files, true);
});
$("#peImgUrlAdd").addEventListener("click", function(){
  var input = $("#peImgUrlInput"), v = input.value.trim();
  if (!v) return;
  if (imgItems.some(function(it){ return it.path === v; })) { alert("该图片已在列表中"); return; }
  var it = {uid: ++uidSeq, kind: "path", path: v, src: resolveSrc(v), file: null};
  imgItems.push(it);
  if (mainUid === null) mainUid = it.uid;
  input.value = ""; markDirty(); refreshImages();
});
$$(".pe-material-check").forEach(function(c){
  c.addEventListener("change", function(){
    c.closest(".pe-material-item").classList.toggle("is-picked", c.checked);
  });
});
$("#peMaterialConfirm").addEventListener("click", function(){
  $$(".pe-material-check:checked").forEach(function(c){
    var path = c.value;
    if (!imgItems.some(function(it){ return it.path === path; })) {
      var it = {uid: ++uidSeq, kind: "path", path: path, src: resolveSrc(path), file: null};
      imgItems.push(it);
      if (mainUid === null) mainUid = it.uid;
    }
    c.checked = false;
    c.closest(".pe-material-item").classList.remove("is-picked");
  });
  markDirty(); refreshImages(); closeModal(this);
});

/* ---------- 单一 / 多款式 ---------- */
function setMode(next, askConfirm){
  if (next === "single" && askConfirm && $$("#peVariantBody tr").length > 0) {
    if (!confirm("切回单一款式后，保存将清空全部变体。确定切换？")) return false;
  }
  mode = next;
  $$(".pe-tab").forEach(function(t){ t.classList.toggle("is-active", t.getAttribute("data-mode") === next); });
  $("#peSinglePanel").classList.toggle("pe-hidden", next !== "single");
  $("#peMultiPanel").classList.toggle("pe-hidden", next !== "multi");
  // 单一模式禁用多款式全部输入：v_* 与 option*_name 不提交，旧保存据此清空变体
  $$("#peMultiPanel input, #peMultiPanel select").forEach(function(el){ el.disabled = next !== "multi"; });
  return true;
}
$$(".pe-tab").forEach(function(tab){
  tab.addEventListener("click", function(){
    if (setMode(tab.getAttribute("data-mode"), true)) markDirty();
  });
});
function calcProfit(){
  var price = parseFloat($('[name="price"]').value) || 0;
  var cost = parseFloat($('[name="cost_price"]').value) || 0;
  $("#peProfitNow").textContent = (price - cost).toFixed(2) +
    (price > 0 ? "（毛利率 " + ((price - cost) / price * 100).toFixed(1) + "%）" : "");
}
$('[name="price"]').addEventListener("input", calcProfit);
$('[name="cost_price"]').addEventListener("input", calcProfit);

/* 属性名：下拉预设 / 自定义输入同步（真正提交的是 option*_name 输入框） */
function syncOptName(n, fromSelect){
  var sel = $('.pe-opt-name-select[data-attr="' + n + '"]');
  var input = document.getElementById("peOption" + n + "Name");
  if (sel.value === "__custom") {
    input.classList.remove("pe-hidden");
    if (fromSelect && ["Color", "Size", "规格"].indexOf(input.value) >= 0) input.value = "";
  } else {
    input.value = sel.value;
    input.classList.add("pe-hidden");
  }
}
[1, 2].forEach(function(n){
  $('.pe-opt-name-select[data-attr="' + n + '"]').addEventListener("change", function(){
    syncOptName(n, true); markDirty();
  });
  syncOptName(n, false);
});

/* 属性值 chips + 变体笛卡尔生成（按组合保留已填数据） */
var values = {1: CFG.values1.slice(), 2: CFG.values2.slice()};
var rowData = {}, excluded = {};
function comboKey(o1, o2){ return o1 + "\u0001" + o2; }
CFG.variants.forEach(function(v){ rowData[comboKey(v.o1, v.o2)] = v; });

function renderValues(n){
  var box = document.getElementById("peValues" + n);
  $$(".pe-value-chip", box).forEach(function(el){ el.remove(); });
  var input = $(".pe-value-input", box);
  values[n].forEach(function(v){
    var chip = document.createElement("span");
    chip.className = "pe-value-chip";
    chip.appendChild(document.createTextNode(v));
    var x = document.createElement("button");
    x.type = "button"; x.textContent = "×"; x.title = "移除";
    x.addEventListener("click", function(){
      values[n] = values[n].filter(function(s){ return s !== v; });
      markDirty(); renderValues(n); regenVariants();
    });
    chip.appendChild(x);
    box.insertBefore(chip, input);
  });
}
function addValues(n, raw){
  var added = false;
  raw.split(/[,，]/).forEach(function(s){
    s = s.trim();
    if (s && values[n].indexOf(s) < 0) { values[n].push(s); added = true; }
  });
  if (added) { markDirty(); renderValues(n); regenVariants(); }
}
$$(".pe-value-input").forEach(function(input){
  var n = parseInt(input.getAttribute("data-attr"), 10);
  input.addEventListener("keydown", function(e){
    if (e.key === "Enter" || e.key === "," || e.key === "，") {
      e.preventDefault(); addValues(n, input.value); input.value = "";
    } else if (e.key === "Backspace" && input.value === "" && values[n].length) {
      values[n].pop(); markDirty(); renderValues(n); regenVariants();
    }
  });
  input.addEventListener("blur", function(){
    if (input.value.trim()) { addValues(n, input.value); input.value = ""; }
  });
  input.closest(".pe-value-box").addEventListener("click", function(){ input.focus(); });
});

function collectRows(){
  $$("#peVariantBody tr").forEach(function(tr){
    var get = function(name){ var el = tr.querySelector('[name="' + name + '"]'); return el ? el.value : ""; };
    rowData[comboKey(get("v_option1[]"), get("v_option2[]"))] = {
      o1: get("v_option1[]"), o2: get("v_option2[]"), price: get("v_price[]"),
      compare: get("v_compare[]"), cost: get("v_cost[]"), stock: get("v_stock[]"),
      sku: get("v_sku[]"), barcode: get("v_barcode[]"), weight: get("v_weight[]"),
      image: get("v_image[]")
    };
  });
}
function variantInput(name, value, type, step){
  var input = document.createElement("input");
  input.name = name; input.value = value == null ? "" : value;
  if (type) input.type = type;
  if (step) input.step = step;
  return input;
}
function buildVariantRow(o1, o2, d){
  var tr = document.createElement("tr");
  tr.setAttribute("data-key", comboKey(o1, o2));
  var tdCheck = document.createElement("td");
  var check = document.createElement("input");
  check.type = "checkbox"; check.className = "pe-variant-check";
  tdCheck.appendChild(check); tr.appendChild(tdCheck);

  var tdImg = document.createElement("td"); tdImg.className = "pe-variant-img-cell";
  var thumb = document.createElement("button");
  thumb.type = "button"; thumb.className = "pe-variant-thumb"; thumb.title = "点击设置变体图";
  var imgInput = variantInput("v_image[]", d.image);
  imgInput.placeholder = "变体图 URL";
  function paintThumb(){
    thumb.innerHTML = "";
    if (imgInput.value.trim()) {
      var im = document.createElement("img"); im.src = resolveSrc(imgInput.value.trim()); im.alt = "";
      thumb.appendChild(im);
    } else thumb.textContent = "选图";
  }
  paintThumb();
  imgInput.addEventListener("input", paintThumb);
  thumb.addEventListener("click", function(){ openVariantImgModal(imgInput, paintThumb); });
  tdImg.appendChild(thumb); tdImg.appendChild(imgInput); tr.appendChild(tdImg);

  var tdCombo = document.createElement("td"); tdCombo.className = "pe-variant-combo";
  tdCombo.textContent = o2 ? o1 + " / " + o2 : o1;
  var h1 = variantInput("v_option1[]", o1, "hidden");
  var h2 = variantInput("v_option2[]", o2, "hidden");
  tdCombo.appendChild(h1); tdCombo.appendChild(h2); tr.appendChild(tdCombo);

  [["v_price[]", d.price, "number", "0.01"], ["v_compare[]", d.compare, "number", "0.01"],
   ["v_cost[]", d.cost, "number", "0.01"], ["v_stock[]", d.stock, "number", "1"],
   ["v_sku[]", d.sku, "text", ""], ["v_barcode[]", d.barcode, "text", ""],
   ["v_weight[]", d.weight, "number", "0.001"]].forEach(function(spec){
    var td = document.createElement("td");
    td.appendChild(variantInput(spec[0], spec[1], spec[2], spec[3]));
    tr.appendChild(td);
  });

  var tdDel = document.createElement("td");
  var del = document.createElement("button");
  del.type = "button"; del.className = "pe-variant-del"; del.textContent = "🗑"; del.title = "删除该变体";
  del.addEventListener("click", function(){
    collectRows();
    excluded[comboKey(o1, o2)] = true;
    tr.remove(); markDirty();
  });
  tdDel.appendChild(del); tr.appendChild(tdDel);
  return tr;
}
function regenVariants(){
  collectRows();
  var tbody = $("#peVariantBody");
  tbody.innerHTML = "";
  var combos = [];
  values[1].forEach(function(o1){
    (values[2].length ? values[2] : [""]).forEach(function(o2){ combos.push([o1, o2]); });
  });
  var shown = 0;
  combos.forEach(function(pair){
    var key = comboKey(pair[0], pair[1]);
    if (excluded[key]) return;
    var d = rowData[key] || {
      price: $('[name="price"]').value || "", compare: $('[name="compare_price"]').value || 0,
      cost: $('[name="cost_price"]').value || 0, stock: 0, sku: "", barcode: "",
      weight: $('[name="weight"]').value || 0, image: ""
    };
    tbody.appendChild(buildVariantRow(pair[0], pair[1], d));
    shown++;
  });
  $("#peVariantEmpty").classList.toggle("pe-hidden", shown > 0);
  var checkAll = $("#peVariantCheckAll"); if (checkAll) checkAll.checked = false;
  if (mode !== "multi") setMode(mode, false); // 新生成行跟随当前模式禁用状态
}
$("#peVariantReset").addEventListener("click", function(){
  excluded = {}; markDirty(); regenVariants();
});
$("#peVariantCheckAll").addEventListener("change", function(){
  var on = this.checked;
  $$(".pe-variant-check").forEach(function(c){ c.checked = on; });
});
$("#peBatchApply").addEventListener("click", function(){
  var price = $("#peBatchPrice").value, stock = $("#peBatchStock").value;
  var rows = $$("#peVariantBody tr").filter(function(tr){
    return tr.querySelector(".pe-variant-check").checked;
  });
  if (!rows.length) { alert("请先勾选要批量设置的变体行"); return; }
  if (price === "" && stock === "") { alert("请填写批量售价或批量库存"); return; }
  rows.forEach(function(tr){
    if (price !== "") tr.querySelector('[name="v_price[]"]').value = price;
    if (stock !== "") tr.querySelector('[name="v_stock[]"]').value = stock;
  });
  markDirty();
});

/* 变体图弹窗 */
var variantImgTarget = null, variantImgPaint = null;
function openVariantImgModal(input, paint){
  variantImgTarget = input; variantImgPaint = paint;
  $("#peVariantImgUrl").value = input.value;
  var grid = $("#peVariantImgGrid");
  grid.innerHTML = "";
  var paths = imgItems.filter(function(it){ return it.kind === "path"; });
  if (!paths.length) grid.innerHTML = '<p class="pe-muted">当前商品暂无已保存图片，可直接填 URL。</p>';
  paths.forEach(function(it){
    var item = document.createElement("button");
    item.type = "button"; item.className = "pe-material-item";
    var im = document.createElement("img"); im.src = it.src; im.alt = "";
    var label = document.createElement("span"); label.textContent = it.path.split("/").pop();
    item.appendChild(im); item.appendChild(label);
    item.addEventListener("click", function(){
      $("#peVariantImgUrl").value = it.path;
      $$(".pe-material-item", grid).forEach(function(el){ el.classList.remove("is-picked"); });
      item.classList.add("is-picked");
    });
    grid.appendChild(item);
  });
  openModal("peVariantImgModal");
}
$("#peVariantImgConfirm").addEventListener("click", function(){
  if (variantImgTarget) {
    variantImgTarget.value = $("#peVariantImgUrl").value.trim();
    if (variantImgPaint) variantImgPaint();
    markDirty();
  }
  closeModal(this);
});
$("#peVariantImgClear").addEventListener("click", function(){
  if (variantImgTarget) {
    variantImgTarget.value = "";
    if (variantImgPaint) variantImgPaint();
    markDirty();
  }
  closeModal(this);
});

/* ---------- 提交 ---------- */
form.addEventListener("keydown", function(e){
  if (e.key !== "Enter") return;
  var t = e.target;
  if (t.tagName === "INPUT" && t.type !== "file" && !t.classList.contains("pe-value-input")) {
    e.preventDefault(); // 防止回车误提交（向导第一步尤其重要）
  }
});
form.addEventListener("submit", function(e){
  if ($("#peTitle").value.trim() === "" && CFG.isNew && step !== 1) goStep(1);
  if (!validateTitle()) { e.preventDefault(); return; }
  // 描述未改动时恢复原文，避免纯文本描述被无谓转成 HTML
  descField.value = editorDirty ? editor.innerHTML : CFG.descOriginal;
  syncImages();
  if (mode === "multi") {
    // 属性名兜底 + 商品基础价取首个变体价（列表/搜索展示用）
    if (!$$("#peVariantBody tr").length) { $("#peOption1Name").value = ""; $("#peOption2Name").value = ""; }
    if (values[1].length && !$("#peOption1Name").value.trim()) $("#peOption1Name").value = "规格";
    if (values[2].length && !$("#peOption2Name").value.trim()) $("#peOption2Name").value = "规格";
    var priceInput = $('[name="price"]');
    var firstVariantPrice = $('#peVariantBody [name="v_price[]"]');
    if ((!priceInput.value || parseFloat(priceInput.value) === 0) && firstVariantPrice && firstVariantPrice.value) {
      priceInput.value = firstVariantPrice.value;
    }
  }
  submitting = true;
});

/* ---------- 初始化 ---------- */
renderValues(1); renderValues(2);
regenVariants();
setMode(mode, false);
refreshImages();
calcProfit();
})();
JS;
    echo '<script>' . str_replace('__PE_CONFIG__', $json, $js) . '</script>';
}
