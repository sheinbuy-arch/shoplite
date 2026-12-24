<?php
// ShopLite 升级工具 v1.5.2：旧版覆盖新文件后，保留 config.php/install.lock/uploads，
// 以管理员身份登录后台后访问本页，点确认按钮才迁移数据库。未登录访问不执行任何迁移。
// 迁移幂等：可重复执行，不重复建表/不重复种子。升级完成后请立即删除本文件与 install.php。
define('SL_INSTALLING', true);
require __DIR__ . '/inc/helpers.php';
require __DIR__ . '/inc/features.php';
require __DIR__ . '/inc/v12.php';
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'httponly' => true,
        'samesite' => 'Lax',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ]);
    session_start();
}
$root = __DIR__;
$configFile = $root . '/config.php';
$message = '';
$error = '';
$loggedIn = !empty($_SESSION['admin_id']);
$confirmed = $loggedIn && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['confirm_upgrade'] ?? '') === '1';
if (!file_exists($configFile)) {
    $error = '未找到 config.php，请先完成安装（install.php）。';
} elseif ($confirmed) {
    csrf_check();
    $CONFIG = require $configFile;
    try {
        if (($CONFIG['driver'] ?? 'mysql') === 'sqlite') {
            $db = new PDO('sqlite:' . $root . '/' . ($CONFIG['sqlite_path'] ?? 'data/store.sqlite'));
        } else {
            $db = new PDO('mysql:host=' . $CONFIG['host'] . ';port=' . ($CONFIG['port'] ?? 3306)
                . ';dbname=' . $CONFIG['dbname'] . ';charset=utf8mb4', $CONFIG['user'], $CONFIG['pass']);
        }
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        $before = 0;
        try { $before = (int)$db->query("SELECT v FROM settings WHERE k = 'schema_version'")->fetchColumn(); } catch (Throwable $ex) {}
        $changes = sl_migrate($db, $CONFIG['driver'] ?? 'mysql');
        $message = '升级完成：schema v' . $before . ' → v' . SL_SCHEMA_VERSION
            . '（新建表 ' . $changes . ' 项，含新字段检测）。确认后台正常后，请立即删除 upgrade.php 与 install.php。';
    } catch (Throwable $ex) {
        $error = '升级失败：' . $ex->getMessage();
    }
}
?><!DOCTYPE html>
<html lang="zh-CN"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>ShopLite 升级到 v1.5.2</title>
<style>body{font-family:-apple-system,"PingFang SC","Microsoft YaHei",sans-serif;background:#f4f6fb;color:#1c1c1a;margin:0;padding:32px 16px}
.card{max-width:560px;margin:0 auto;background:#fff;border:1px solid #e3e3de;border-radius:14px;padding:32px}
.ok{background:#e7f6ec;color:#146c2e;padding:14px;border-radius:8px;line-height:1.7}
.err{background:#fdecea;color:#9b2226;padding:14px;border-radius:8px;line-height:1.7}
.warn{background:#fff4e0;color:#8a5a00;padding:14px;border-radius:8px;line-height:1.7;margin-bottom:14px}
button{width:100%;margin-top:18px;padding:13px;background:#6c4cf1;color:#fff;border:0;border-radius:9px;font-size:16px;cursor:pointer}
a{color:#6c4cf1;font-weight:600}</style></head><body><div class="card">
<h1>ShopLite 升级到 v1.5.2</h1>
<div class="warn"><strong>安全提示：</strong>升级完成后请立即删除 <code>upgrade.php</code> 与 <code>install.php</code>，不要长期留在站点根目录。</div>
<?php if ($message): ?><div class="ok"><?= e($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="err"><?= e($error) ?></div><?php endif; ?>
<?php if (!$message && !$error && !$loggedIn): ?>
  <p>本页不会自动执行升级。请先<a href="index.php?r=admin/login">登录后台</a>，再回到本页确认升级。</p>
<?php elseif (!$message && !$error && $loggedIn): ?>
  <p>已以管理员身份登录。点击下方按钮开始迁移数据库（幂等，可重复执行，不会重复建表/种子）。</p>
  <form method="post"><?= csrf_field() ?>
    <input type="hidden" name="confirm_upgrade" value="1">
    <button type="submit">确认升级到 v1.5.2</button>
  </form>
<?php endif; ?>
<p><a href="index.php">打开店铺</a> · <a href="index.php?r=admin">进入后台</a></p>
</div></body></html>
