<?php
$pageTitle = '古籍库';
require __DIR__ . '/_header.php';
?>
<div class="page-head">
  <div>
    <h1 class="page-title">古籍库</h1>
    <p class="page-sub">线装古籍 · 筒子叶修复档案总览</p>
  </div>
</div>

<div class="book-grid" id="bookGrid">
  <?php foreach ($books as $b): ?>
  <a class="book-card" href="?r=book&id=<?= (int)$b['id'] ?>">
    <div class="title"><?= e($b['title']) ?></div>
    <div class="book-meta">
      馆藏号 <?= e($b['accession_no']) ?> · <?= e($b['dynasty']) ?> · <?= e($b['edition']) ?>
    </div>
    <div class="book-desc"><?= e($b['description']) ?></div>
    <div>
      <div class="book-meta" style="margin-bottom:5px;">
        修复进度 <?= (int)$b['done_count'] ?> / <?= (int)$b['leaf_count'] ?> 叶
      </div>
      <div class="progress">
        <i style="width: <?= $b['leaf_count'] ? round($b['done_count'] / $b['leaf_count'] * 100) : 0 ?>%"></i>
      </div>
    </div>
    <div class="book-foot">
      <span class="muted">用纸：<?= e($b['paper_kind']) ?></span>
      <span class="tag tag-completed">进入修书 →</span>
    </div>
  </a>
  <?php endforeach; ?>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
