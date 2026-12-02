<?php
/**
 * PHP 内置服务器路由（推荐启动方式）：
 *   php -S 127.0.0.1:8000 -t public router.php
 * 静态资源直接返回，其余请求交给 public/index.php。
 * 不带 -t 启动时同样兼容（从项目根定位 public/ 下的资源）。
 */
declare(strict_types=1);

$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');
$candidates = [__DIR__ . '/public' . $uri, __DIR__ . $uri];

$mime = [
    'css' => 'text/css; charset=utf-8',
    'js'  => 'application/javascript; charset=utf-8',
    'svg' => 'image/svg+xml',
    'png' => 'image/png',
    'jpg' => 'image/jpeg',
    'ico' => 'image/x-icon',
];

foreach ($candidates as $file) {
    if ($uri !== '/' && is_file($file)) {
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        header('Content-Type: ' . ($mime[$ext] ?? 'application/octet-stream'));
        header('Cache-Control: no-cache');
        readfile($file);
        return true;
    }
}

require __DIR__ . '/public/index.php';
