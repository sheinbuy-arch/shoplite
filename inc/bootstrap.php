<?php
// ShopLite 独立站 - 启动：会话、配置、数据库、设置、主题
define('SL_ROOT', dirname(__DIR__));
require SL_ROOT . '/inc/helpers.php';
require SL_ROOT . '/inc/features.php';
require SL_ROOT . '/inc/v12.php';

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'httponly' => true,
        'samesite' => 'Lax',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ]);
    session_start();
}

$configFile = SL_ROOT . '/config.php';
if (!file_exists($configFile)) {
    if (defined('SL_INSTALLING')) return;
    header('Location: ' . base_path() . '/install.php');
    exit;
}
$CONFIG = require $configFile;

try {
    if (($CONFIG['driver'] ?? 'mysql') === 'sqlite') {
        $DB = new PDO('sqlite:' . SL_ROOT . '/' . ($CONFIG['sqlite_path'] ?? 'data/store.sqlite'));
    } else {
        $dsn = 'mysql:host=' . $CONFIG['host'] . ';port=' . ($CONFIG['port'] ?? 3306)
             . ';dbname=' . $CONFIG['dbname'] . ';charset=utf8mb4';
        $DB = new PDO($dsn, $CONFIG['user'], $CONFIG['pass']);
    }
    $DB->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $DB->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    $DB->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $ex) {
    http_response_code(500);
    exit('Database connection failed. Please check config.php. (' . e($ex->getMessage()) . ')');
}

// 自动迁移：旧版数据升级到 v1.2 schema（幂等，重复运行无副作用）
try {
    $ver = $DB->query("SELECT v FROM settings WHERE k = 'schema_version'")->fetchColumn();
    if ((int)$ver < SL_SCHEMA_VERSION) sl_migrate($DB, $CONFIG['driver'] ?? 'mysql');
} catch (Throwable $ex) { /* settings 表不存在等情况由安装向导处理 */ }

$SETTINGS = [];
foreach (db_all("SELECT k, v FROM settings") as $row) $SETTINGS[$row['k']] = $row['v'];

// ---- 主题系统 ----
function theme_dir($slug) { return SL_ROOT . '/themes/' . preg_replace('/[^a-z0-9\-]/', '', $slug); }
function theme_exists($slug) { return file_exists(theme_dir($slug) . '/theme.json'); }
function list_themes() {
    $out = [];
    foreach (glob(SL_ROOT . '/themes/*/theme.json') as $file) {
        $meta = json_decode(file_get_contents($file), true);
        if (!$meta) continue;
        $meta['slug'] = basename(dirname($file));
        $out[] = $meta;
    }
    usort($out, function ($a, $b) { return strcmp($a['slug'], $b['slug']); });
    return $out;
}
$ACTIVE_THEME = setting('active_theme', 'default');
if (!theme_exists($ACTIVE_THEME)) $ACTIVE_THEME = 'default';
$THEME_META = json_decode(file_get_contents(theme_dir($ACTIVE_THEME) . '/theme.json'), true) ?: [];

function theme_setting($key, $default = '') {
    global $ACTIVE_THEME, $THEME_META;
    $all = json_decode(setting('theme_settings', '{}'), true) ?: [];
    if (isset($all[$ACTIVE_THEME][$key]) && $all[$ACTIVE_THEME][$key] !== '') return $all[$ACTIVE_THEME][$key];
    if (isset($THEME_META['settings'][$key]['default'])) return $THEME_META['settings'][$key]['default'];
    return $default;
}
function theme_asset($path) {
    global $ACTIVE_THEME;
    $file = theme_dir($ACTIVE_THEME) . '/' . $path;
    $ver = (defined('SL_VERSION') ? SL_VERSION . '-' : '') . (file_exists($file) ? filemtime($file) : 1);
    return url('themes/' . $ACTIVE_THEME . '/' . $path) . '?v=' . $ver;
}

// 渲染前台模板：header + 模板 + footer（全部来自当前主题）
function render($template, $data = []) {
    global $ACTIVE_THEME;
    extract($data);
    $dir = theme_dir($ACTIVE_THEME) . '/templates';
    $pageTitle = $data['pageTitle'] ?? setting('store_name', 'ShopLite');
    $seoDesc = $data['seoDesc'] ?? '';
    include $dir . '/header.php';
    include $dir . '/' . $template . '.php';
    include $dir . '/footer.php';
}
