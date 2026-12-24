<?php
// ShopLite 独立站 - 安装向导
define('SL_INSTALLING', true);
require __DIR__ . '/inc/helpers.php';
require __DIR__ . '/inc/db.php';
require __DIR__ . '/inc/features.php';
require __DIR__ . '/inc/v12.php';
if (session_status() === PHP_SESSION_NONE) session_start();

$root = __DIR__;
$locked = file_exists($root . '/install.lock') || file_exists($root . '/config.php');
$done = false;
$errors = [];

if (!$locked && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $driver = ($_POST['driver'] ?? 'mysql') === 'sqlite' ? 'sqlite' : 'mysql';
    $storeName = trim($_POST['store_name'] ?? '') ?: 'My Store';
    $adminUser = trim($_POST['admin_user'] ?? '');
    $adminPass = $_POST['admin_pass'] ?? '';
    if ($adminUser === '') $errors[] = '请填写管理员账号';
    if (strlen($adminPass) < 6) $errors[] = '管理员密码至少 6 位';

    $config = ['driver' => $driver];
    if ($driver === 'mysql') {
        $config += [
            'host' => trim($_POST['db_host'] ?? 'localhost'),
            'port' => (int)($_POST['db_port'] ?? 3306),
            'dbname' => trim($_POST['db_name'] ?? ''),
            'user' => trim($_POST['db_user'] ?? ''),
            'pass' => $_POST['db_pass'] ?? '',
        ];
        if ($config['dbname'] === '' || $config['user'] === '') $errors[] = '请填写数据库名和数据库用户';
    } else {
        $config['sqlite_path'] = 'data/store.sqlite';
    }

    if (!$errors) {
        try {
            if ($driver === 'sqlite') {
                if (!is_dir($root . '/data')) mkdir($root . '/data', 0755, true);
                $db = new PDO('sqlite:' . $root . '/' . $config['sqlite_path']);
            } else {
                $db = new PDO('mysql:host=' . $config['host'] . ';port=' . $config['port']
                    . ';dbname=' . $config['dbname'] . ';charset=utf8mb4', $config['user'], $config['pass']);
            }
            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
            foreach (sl_schema($driver) as $sql) $db->exec($sql);
            sl_migrate($db, $driver);
            sl_seed($db, $storeName);
            sl_migrate($db, $driver); // 种子后再跑一次：演示标签/分类图等依赖商品行
            $stmt = $db->prepare("SELECT id FROM admins WHERE username = ?");
            $stmt->execute([$adminUser]);
            if (!$stmt->fetch()) {
                $db->prepare("INSERT INTO admins (username, password_hash, role, permissions, active) VALUES (?, ?, 'super', '[]', 1)")
                   ->execute([$adminUser, password_hash($adminPass, PASSWORD_DEFAULT)]);
            }
            $configPhp = "<?php\n// ShopLite 配置文件 - 请勿公开此文件内容\nreturn " . var_export($config, true) . ";\n";
            if (file_put_contents($root . '/config.php', $configPhp) === false) {
                throw new RuntimeException('无法写入 config.php，请检查站点根目录写权限（755/777 或给 www 用户写权限）');
            }
            @chmod($root . '/config.php', 0640);
            file_put_contents($root . '/install.lock', date('c'));
            $done = true;
        } catch (Throwable $ex) {
            $errors[] = '安装失败：' . $ex->getMessage();
            @unlink($root . '/config.php');
        }
    }
}
?><!DOCTYPE html>
<html lang="zh-CN"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>安装 ShopLite 独立站</title>
<style>
body{font-family:-apple-system,"PingFang SC","Microsoft YaHei",sans-serif;background:#f4f4f2;color:#1c1c1a;margin:0;padding:32px 16px}
.card{max-width:560px;margin:0 auto;background:#fff;border:1px solid #e3e3de;border-radius:14px;padding:32px}
h1{font-size:24px;margin:0 0 6px} p.sub{color:#6b6b66;margin:0 0 24px}
label{display:block;font-size:14px;margin:14px 0 6px;color:#3d3d38}
input,select{width:100%;box-sizing:border-box;padding:11px 12px;border:1px solid #cfcfc8;border-radius:8px;font-size:15px}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}
button{width:100%;margin-top:26px;padding:13px;background:#1c1c1a;color:#fff;border:0;border-radius:9px;font-size:16px;cursor:pointer}
.err{background:#fdecea;color:#9b2226;padding:12px 14px;border-radius:8px;margin-bottom:14px}
.ok{background:#e7f6ec;color:#146c2e;padding:14px;border-radius:8px;line-height:1.7}
a{color:#146c2e;font-weight:600}
</style></head><body><div class="card">
<h1>安装 ShopLite 独立站</h1>
<p class="sub">ShopLite v<?= SL_VERSION ?> · 自部署 · 非 SaaS · PHP + MySQL（正式站推荐 MySQL；SQLite 仅供本地演示）</p>
<?php if ($done): ?>
  <div class="ok"><strong>🎉 安装完成！</strong><br>
  前台：<a href="index.php">打开店铺</a> · 后台：<a href="index.php?r=admin">进入后台</a><br>
  <strong>安全提示：请立即删除 install.php 与 upgrade.php</strong>，不要长期留在站点根目录（install.lock 锁定只是第二道防线）。</div>
<?php elseif ($locked): ?>
  <div class="err">系统已安装，install.php 已锁定。<strong>请立即删除 install.php 与 upgrade.php。</strong>如需重装，请先删除 config.php 与 install.lock，并清空数据库后再访问本页。</div>
  <p><a href="index.php">打开店铺</a> · <a href="index.php?r=admin">进入后台</a></p>
<?php else: ?>
  <?php foreach ($errors as $err): ?><div class="err"><?= e($err) ?></div><?php endforeach; ?>
  <form method="post"><?= csrf_field() ?>
    <label>店铺名称</label><input name="store_name" value="<?= e($_POST['store_name'] ?? 'My Store') ?>" required>
    <label>数据库类型</label>
    <select name="driver" id="driver" onchange="document.getElementById('mysqlFields').style.display=this.value==='mysql'?'block':'none'">
      <option value="mysql">MySQL（正式站推荐，宝塔建库后填下面信息）</option>
      <option value="sqlite">SQLite（仅本地演示，无需建库）</option>
    </select>
    <div id="mysqlFields">
      <div class="grid">
        <div><label>数据库主机</label><input name="db_host" value="<?= e($_POST['db_host'] ?? 'localhost') ?>"></div>
        <div><label>端口</label><input name="db_port" value="<?= e($_POST['db_port'] ?? '3306') ?>"></div>
      </div>
      <label>数据库名</label><input name="db_name" value="<?= e($_POST['db_name'] ?? '') ?>">
      <div class="grid">
        <div><label>数据库用户</label><input name="db_user" value="<?= e($_POST['db_user'] ?? '') ?>"></div>
        <div><label>数据库密码</label><input type="password" name="db_pass"></div>
      </div>
    </div>
    <div class="grid">
      <div><label>管理员账号</label><input name="admin_user" value="<?= e($_POST['admin_user'] ?? 'admin') ?>" required></div>
      <div><label>管理员密码（≥6 位）</label><input type="password" name="admin_pass" required></div>
    </div>
    <button type="submit">一键安装（含演示商品）</button>
  </form>
<?php endif; ?>
</div></body></html>
