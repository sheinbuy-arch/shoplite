<?php
// ShopLite 独立站 - 入口与路由
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/cart.php';
require __DIR__ . '/inc/storefront.php';
require __DIR__ . '/inc/admin.php';
require __DIR__ . '/inc/storefront2.php';
require __DIR__ . '/inc/admin2.php';
require __DIR__ . '/inc/admin3.php';
require __DIR__ . '/inc/storefront3.php';
require __DIR__ . '/inc/shapes.php';
require __DIR__ . '/inc/product_wizard.php';
require __DIR__ . '/inc/shopify_import.php';
sl_session_id();

$route = trim($_GET['r'] ?? '', '/');
if ($route === '' && isset($_SERVER['REQUEST_URI'])) {
    $path = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
    $base = trim(base_path(), '/');
    if ($base !== '' && ($path === $base || strpos($path, $base . '/') === 0)) {
        $path = trim(substr($path, strlen($base)), '/');
    }
    if ($path !== 'index.php') $route = $path;
}
$parts = $route === '' ? [] : explode('/', $route);
$first = $parts[0] ?? '';

// 归因触点：仅前台页面（后台/API/邮件回传不记）
if (!in_array($first, ['admin', 'api', 'email'], true)) attribution_touch();
else sl_capture_utm();

// 自定义文件（robots.txt 等）与路径代理优先于店铺门禁
if ($route !== '' && !in_array($first, ['admin', 'api', 'email'], true)) {
    sf_custom_file($route);
    sf_proxy_rule($route);
}
// 店铺关闭 / 访问密码（后台/API/邮件回传不拦截）
if (!in_array($first, ['admin', 'api', 'email'], true)) sf_store_gate($route);

if (!$parts) { sf_home(); exit; }

switch ($parts[0]) {
    case 'products': sf_products(); break;
    case 'product': sf_product($parts[1] ?? ''); break;
    case 'cart': sf_cart_page(); break;
    case 'checkout': sf_checkout(); break;
    case 'quick-checkout': case 'qc': sf_quick_checkout(); break;
    case 'currency': sf_currency_switch(); break;
    case 'order-success': sf_order_success(); break;
    case 'page': sf_page($parts[1] ?? ''); break;
    case 'collections': sf_collection($parts[1] ?? ''); break;
    case 'blog': isset($parts[1]) && $parts[1] !== '' ? sf_blog_post($parts[1]) : sf_blog(); break;
    case 'topics': sf_topic($parts[1] ?? ''); break;
    case 'landing': sf_landing($parts[1] ?? ''); break;
    case 'promotions': sf_promotion_page((int)($parts[1] ?? 0)); break;
    case 'recover': sf_recover_cart(); break;
    case 'review-submit': sf_review_submit(); break;
    case 'account': sf_account('account'); break;
    case 'login': sf_account('login'); break;
    case 'register': sf_account('register'); break;
    case 'logout': sf_account('logout'); break;
    case 'forgot-password': sf_account('forgot'); break;
    case 'reset-password': sf_account('reset'); break;
    case 'email':
        if (($parts[1] ?? '') === 'open') sf_email_open();
        elseif (($parts[1] ?? '') === 'click') sf_email_click();
        else { http_response_code(404); echo 'Not found'; }
        break;
    case 'api':
        if (($parts[1] ?? '') === 'cart') sf_api_cart($parts[2] ?? 'get');
        elseif (($parts[1] ?? '') === 'favorite') sf_api_favorite();
        elseif (($parts[1] ?? '') === 'review-helpful') sf_api_review_helpful();
        elseif (($parts[1] ?? '') === 'abandoned') sf_api_abandoned();
        elseif (($parts[1] ?? '') === 'track') sf_api_track();
        elseif (($parts[1] ?? '') === 'v1') sf_api_v1($parts[2] ?? '');
        else { http_response_code(404); header('Content-Type: application/json'); echo json_encode(['error' => 'not found']); }
        break;
    case 'admin':
        $sub = $parts[1] ?? '';
        if ($sub === 'login') adm_login();
        elseif ($sub === 'logout') { unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_role'], $_SESSION['admin_perms'], $_SESSION['admin_mask']); redirect('admin/login'); }
        elseif ($sub === '') adm_dashboard();
        elseif ($sub === 'guide') adm_guide();
        elseif ($sub === 'notices') adm_notices_admin();
        elseif ($sub === 'products') adm_products();
        elseif ($sub === 'product-edit') { if ($_SERVER['REQUEST_METHOD'] === 'POST') adm_product_edit(); else adm_product_edit_v13(); }
        elseif ($sub === 'bulk-edit') adm_bulk_edit();
        elseif ($sub === 'product-tools') adm_product_tools();
        elseif ($sub === 'shopify-import') adm_shopify_import();
        elseif ($sub === 'quick-checkout') adm_quick_checkout();
        elseif ($sub === 'categories') adm_categories();
        elseif ($sub === 'orders') adm_orders();
        elseif ($sub === 'order') adm_order();
        elseif ($sub === 'customers') adm_customers();
        elseif ($sub === 'coupons') adm_coupons();
        elseif ($sub === 'pages') adm_pages();
        elseif ($sub === 'page-edit') adm_page_edit();
        elseif ($sub === 'themes') adm_themes();
        elseif ($sub === 'theme-editor') adm_theme_editor();
        elseif ($sub === 'global-config') adm_global_config();
        elseif ($sub === 'settings') adm_settings();
        elseif ($sub === 'system') adm_system_card($parts[2] ?? 'basic');
        elseif ($sub === 'module') adm_placeholder();
        elseif ($sub === 'search') adm_search();
        elseif ($sub === 'materials') adm_materials();
        elseif ($sub === 'media-upload') adm_media_upload_api();
        elseif ($sub === 'media-list') adm_media_list_api();
        elseif ($sub === 'product-search') adm_product_search_api();
        elseif ($sub === 'abandoned') adm_abandoned();
        elseif ($sub === 'abandoned-detail') adm_abandoned_detail();
        elseif ($sub === 'collections') adm_collections();
        elseif ($sub === 'reviews') adm_reviews();
        elseif ($sub === 'review-settings') adm_review_settings();
        elseif ($sub === 'favorites') adm_favorites();
        elseif ($sub === 'tags') adm_tags();
        elseif ($sub === 'customer') adm_customer_detail();
        elseif ($sub === 'points') adm_points();
        elseif ($sub === 'points-settings') adm_points_settings();
        elseif ($sub === 'full-reduction') adm_promotions('full_reduction');
        elseif ($sub === 'shipping-discount') adm_promotions('shipping_discount');
        elseif (strpos($sub, 'data-') === 0) adm_data_page($sub);
        elseif ($sub === 'blog') adm_blog();
        elseif ($sub === 'blog-collections') adm_blog_categories();
        elseif ($sub === 'menus') adm_menus();
        elseif ($sub === 'home-seo') adm_home_seo();
        elseif ($sub === 'domains') adm_domains();
        elseif ($sub === 'topics') adm_topics();
        elseif ($sub === 'ab-test') adm_ab_tests();
        elseif ($sub === 'shipping') adm_shipping_zones();
        elseif ($sub === 'tax') adm_tax();
        elseif ($sub === 'payment') adm_payment_settings();
        elseif ($sub === 'staff') adm_staff();
        elseif ($sub === 'tasks') adm_tasks();
        elseif ($sub === 'import-export') adm_import_export();
        elseif ($sub === 'export') adm_export();
        elseif ($sub === 'logs') adm_logs();
        elseif ($sub === 'apps') adm_apps();
        elseif ($sub === 'order-create') adm_order_create();
        else { http_response_code(404); adm_require_login(); adm_header('页面不存在'); echo '<p>后台页面不存在。</p>'; adm_footer(); }
        break;
    default:
        http_response_code(404);
        render('page', ['pageTitle' => 'Page not found', 'page' => ['title' => 'Page not found', 'body' => 'The page you are looking for does not exist.']]);
}
