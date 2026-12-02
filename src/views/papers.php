<?php
$pageTitle = '纸库';
require __DIR__ . '/_header.php';
?>
<div class="page-head">
  <div>
    <h1 class="page-title">补纸纸库</h1>
    <p class="page-sub">按帘纹间距、厚度、颜色三维参数管理；领用实时扣减并自动登记台账</p>
  </div>
  <div style="display:flex;gap:10px;">
    <button class="btn btn-outline" id="coefBtn">工时系数维护</button>
    <button class="btn btn-primary" id="addPaperBtn">新纸入库</button>
  </div>
</div>

<div class="card">
  <h2>在库纸张</h2>
  <div class="table-wrap">
    <table class="data" id="paperTable">
      <thead>
        <tr>
          <th>编号</th><th>纸名 / 产地</th><th>色样</th>
          <th>帘纹间距 (mm)</th><th>厚度 (μm)</th><th>规格</th>
          <th>库存（张）</th><th>备注</th><th>台账</th>
        </tr>
      </thead>
      <tbody></tbody>
    </table>
  </div>
</div>

<div class="card">
  <h2>出入库台账</h2>
  <div class="table-wrap">
    <table class="data" id="ledgerTable">
      <thead><tr><th>时间</th><th>纸张</th><th>变动</th><th>结余</th><th>事由</th><th>经办人</th></tr></thead>
      <tbody></tbody>
    </table>
  </div>
</div>
<?php
$pageScripts = ['papers.js'];
require __DIR__ . '/_footer.php';
?>
