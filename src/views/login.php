<?php $pageTitle = '登录'; require __DIR__ . '/_header.php'; ?>
<div class="login-wrap">
  <form class="login-card" id="loginForm">
    <div class="login-seal">籍</div>
    <h1>古籍修复档案管理系统</h1>
    <p class="login-sub">线装古籍 · 筒子叶破损标注与修复留档</p>
    <label class="field">
      <span>账号</span>
      <input type="text" name="username" autocomplete="username" required placeholder="xiufu">
    </label>
    <label class="field">
      <span>密码</span>
      <input type="password" name="password" autocomplete="current-password" required placeholder="xiufu123">
    </label>
    <div class="form-error" id="loginError" hidden></div>
    <button class="btn btn-primary btn-block" type="submit">登 录</button>
    <div class="login-hint">
      <p>演示账号</p>
      <ul>
        <li>管理员 <code>admin / admin123</code></li>
        <li>修复师 <code>xiufu / xiufu123</code></li>
        <li>查阅员 <code>chayue / chayue123</code></li>
      </ul>
    </div>
  </form>
</div>
<?php $pageScripts = ['login.js']; require __DIR__ . '/_footer.php'; ?>
