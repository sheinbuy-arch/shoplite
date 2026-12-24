<?php
// 仅供本地预览：php -S localhost:8080 router.php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = __DIR__ . $path;
$blocked = preg_match('#^/(inc|data|modules)/#', $path) || in_array(basename($path), ['config.php', 'install.lock'], true);
if (!$blocked && $path !== '/' && is_file($file)) return false;
$_GET['r'] = trim($path, '/');
require __DIR__ . '/index.php';
