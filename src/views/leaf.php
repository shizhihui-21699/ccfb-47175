<?php
$pageTitle = '第' . $leaf['leaf_no'] . '叶 · 标注工作台';
require __DIR__ . '/_header.php';
?>
<div class="crumbs">
  <a href="?r=books">古籍库</a> /
  <a href="?r=book&id=<?= (int)$book['id'] ?>"><?= e($book['title']) ?></a> /
  第 <?= (int)$leaf['leaf_no'] ?> 叶
</div>

<div class="page-head">
  <div>
    <h1 class="page-title">
      <?= e($book['title']) ?> · 第 <?= (int)$leaf['leaf_no'] ?> 叶
      <span class="tag tag-<?= e($leaf['status']) ?>" id="leafStatusTag" style="vertical-align:middle;margin-left:8px;">
        <?= e(['pending'=>'待标注','annotated'=>'已标注','in_repair'=>'修复中','completed'=>'已完成'][$leaf['status']]) ?>
      </span>
    </h1>
    <p class="page-sub">
      筒子叶 · 折边<?= $leaf['fold_edge'] === 'left' ? '在左（右半叶为版心）' : '在右（左半叶为版心）' ?> ·
      穿透性破损将自动镜像到同一张纸的另一面
    </p>
  </div>
  <div>
    <button class="btn btn-outline" id="compareBtn" style="display:none;">修复前后对比</button>
  </div>
</div>

<div class="workbench"
     data-leaf-id="<?= (int)$leaf['id'] ?>"
     data-fold-edge="<?= e($leaf['fold_edge']) ?>"
     data-canvas-w="900" data-canvas-h="1260">

  <!-- 左：标注画布 -->
  <section class="canvas-panel">
    <div class="face-tabs">
      <button class="face-tab active" data-face="front">正面（版心外侧）</button>
      <button class="face-tab" data-face="back">反面（筒子页内侧）</button>
    </div>

    <div class="toolbar">
      <span class="muted" style="font-size:13px;">画法：</span>
      <button class="tool-btn active" data-tool="polygon">多边形圈选</button>
      <button class="tool-btn" data-tool="rect">矩形</button>
      <button class="tool-btn" data-tool="ellipse">椭圆</button>
      <span style="width:1px;height:22px;background:var(--line);margin:0 6px;"></span>
      <label style="display:flex;align-items:center;gap:6px;font-size:13px;cursor:pointer;">
        <input type="checkbox" id="throughChk" style="width:auto;"> 穿透纸张（正反面成对）
      </label>
      <button class="btn btn-sm btn-outline" id="cancelDrawBtn" style="display:none;">取消绘制</button>
    </div>

    <div class="canvas-stage">
      <img class="scan-img" id="scanImg" alt="书叶扫描图">
      <svg class="overlay-svg" id="overlay" viewBox="0 0 900 1260" preserveAspectRatio="none"></svg>
    </div>
    <p class="muted" style="font-size:12px;margin:8px 2px 0;">
      操作：多边形模式单击落顶点、双击或回车闭合；矩形/椭圆按住拖动。点击已有区域可选中查看，选中后可删除。
    </p>
  </section>

  <!-- 右：操作面板 -->
  <aside class="side-panel">
    <div class="card">
      <h2>破损类型</h2>
      <div class="damage-type-picker" id="typePicker">
        <?php foreach (['虫蛀','霉斑','絮化','粘连'] as $t): ?>
        <button class="dtype-btn <?= $t === '虫蛀' ? 'active' : '' ?>" data-type="<?= e($t) ?>"><?= e($t) ?></button>
        <?php endforeach; ?>
      </div>
      <label class="field" style="margin-top:12px;margin-bottom:0;">
        <span>备注（可选）</span>
        <input type="text" id="regionNote" placeholder="如：蛀洞贯穿、受潮霉斑…">
      </label>
    </div>

    <div class="card">
      <h2>本叶破损区域</h2>
      <div id="regionList"></div>
    </div>

    <div class="card">
      <h2>工时估算</h2>
      <div class="stat-grid" id="estimateStats"></div>
      <table class="data" style="margin-top:12px;font-size:12.5px;" id="estimateTable">
        <thead><tr><th>类型</th><th>面积 cm²</th><th>系数 分/cm²</th><th>工时 分</th></tr></thead>
        <tbody></tbody>
      </table>
      <p class="muted" style="font-size:12px;margin:8px 0 0;">
        穿透破损正反两面为同一处，仅计一次。
      </p>
    </div>

    <div class="card">
      <h2>补纸选配与领用</h2>
      <p class="muted" style="font-size:12.5px;margin-top:0;">
        按帘纹间距、厚度、颜色与原纸（<?= e($book['paper_kind']) ?>）综合打分，分数越低越相近。
      </p>
      <div id="suggestBox"><p class="muted" style="font-size:13px;">标注破损后自动推荐相近补纸</p></div>
    </div>

    <div class="card">
      <h2>修复留档</h2>
      <div id="repairBox"></div>
    </div>
  </aside>
</div>

<?php
$pageScripts = ['leaf.js'];
require __DIR__ . '/_footer.php';
?>
