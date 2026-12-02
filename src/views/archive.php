<?php
$pageTitle = '修复档案';
require __DIR__ . '/_header.php';
?>
<div class="page-head">
  <div>
    <h1 class="page-title">修复档案</h1>
    <p class="page-sub">逐叶留档 · 修复前后扫描图对比 · 工时与手法记录</p>
  </div>
</div>

<div class="card">
  <?php if (!$records): ?>
    <div class="empty">暂无完成修复的书叶</div>
  <?php else: ?>
  <div class="table-wrap">
    <table class="data">
      <thead>
        <tr>
          <th>完成时间</th><th>古籍</th><th>书叶</th>
          <th>估算工时（分）</th><th>实耗工时（分）</th>
          <th>修复手法</th><th>修复师</th><th>操作</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($records as $r): ?>
        <tr>
          <td style="white-space:nowrap;"><?= e($r['completed_at']) ?></td>
          <td>
            <a href="?r=book&id=<?= (int)$r['book_id'] ?>"><?= e($r['title']) ?></a>
            <br><span class="muted" style="font-size:12px;"><?= e($r['accession_no']) ?></span>
          </td>
          <td>第 <?= (int)$r['leaf_no'] ?> 叶</td>
          <td><?= e(number_format((float)$r['estimated_min'], 1)) ?></td>
          <td><strong><?= e(number_format((float)$r['actual_min'], 1)) ?></strong></td>
          <td style="max-width:280px;font-size:12.5px;"><?= e($r['method'] ?: '—') ?></td>
          <td style="white-space:nowrap;"><?= e($r['restorer_name'] ?: '—') ?></td>
          <td><a class="btn btn-sm btn-outline" href="?r=leaf&id=<?= (int)$r['leaf_id'] ?>">查看对比</a></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
