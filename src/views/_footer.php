</main>
<footer class="footer">
  <span><?= e(APP_NAME) ?> · 线装古籍筒子叶修复数字化平台 · 演示数据均为模拟样例</span>
</footer>
<script src="assets/js/common.js"></script>
<?php foreach (($pageScripts ?? []) as $script): ?>
<script src="assets/js/<?= e($script) ?>"></script>
<?php endforeach; ?>
</body>
</html>
