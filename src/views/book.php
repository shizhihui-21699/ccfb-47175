<?php
$pageTitle = $book['title'];
require __DIR__ . '/_header.php';
?>
<div class="crumbs">
  <a href="?r=books">古籍库</a> / <?= e($book['title']) ?>
</div>

<div class="card">
  <h2>书籍信息</h2>
  <div class="form-grid">
    <div><span class="muted">书名</span><br><strong style="font-family:var(--font-serif);font-size:17px;"><?= e($book['title']) ?></strong></div>
    <div><span class="muted">馆藏号</span><br><?= e($book['accession_no']) ?></div>
    <div><span class="muted">朝代 / 版本</span><br><?= e($book['dynasty']) ?> · <?= e($book['edition']) ?></div>
    <div><span class="muted">装帧</span><br><?= e($book['binding']) ?></div>
    <div><span class="muted">原纸类型</span><br><?= e($book['paper_kind']) ?></div>
    <div><span class="muted">总叶数</span><br><?= (int)$book['total_leaves'] ?> 叶</div>
  </div>
  <p class="muted" style="margin-bottom:0;margin-top:12px;"><?= e($book['description']) ?></p>
</div>

<div class="card">
  <h2>书叶清单（点击进入标注工作台）</h2>
  <div class="leaf-grid">
    <?php foreach ($leaves as $l): ?>
    <a class="leaf-tile" href="?r=leaf&id=<?= (int)$l['id'] ?>">
      <div class="num">第 <?= (int)$l['leaf_no'] ?> 叶</div>
      <div class="mini">
        折边<?= $l['fold_edge'] === 'left' ? '在左' : '在右' ?> ·
        <?= (int)$l['region_count'] ?> 处破损
        <?php if ($l['area_cm2']): ?>· <?= e($l['area_cm2']) ?> cm²<?php endif; ?>
      </div>
      <span class="tag tag-<?= e($l['status']) ?>"><?= e(App_status($l['status'])) ?></span>
    </a>
    <?php endforeach; ?>
  </div>
</div>
<?php
require __DIR__ . '/_footer.php';

function App_status(string $s): string
{
    return ['pending' => '待标注', 'annotated' => '已标注', 'in_repair' => '修复中', 'completed' => '已完成'][$s] ?? $s;
}
?>
