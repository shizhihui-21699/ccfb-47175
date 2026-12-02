<?php
/** 公共布局头 */
$user = current_user();
$pageTitle = $pageTitle ?? APP_NAME;
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> · <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="assets/css/app.css">
</head>
<body>
<header class="topbar">
  <div class="topbar-inner">
    <a class="brand" href="?r=books">
      <span class="brand-seal">籍</span>
      <span><?= e(APP_NAME) ?></span>
    </a>
    <?php if ($user): ?>
    <nav class="mainnav">
      <a href="?r=books" class="<?= ($route ?? '') === 'books' ? 'active' : '' ?>">古籍库</a>
      <a href="?r=papers" class="<?= ($route ?? '') === 'papers' ? 'active' : '' ?>">纸库</a>
      <a href="?r=archive" class="<?= ($route ?? '') === 'archive' ? 'active' : '' ?>">修复档案</a>
    </nav>
    <div class="userbox">
      <span class="user-name"><?= e($user['display_name']) ?></span>
      <span class="role-badge"><?= e($user['role']) ?></span>
      <button class="btn btn-ghost btn-sm" id="logoutBtn">退出</button>
    </div>
    <?php endif; ?>
  </div>
</header>
<main class="container">
