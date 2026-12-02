/* 公共工具：API 调用、提示、弹窗、登出 */
(function () {
  'use strict';

  const App = {
    async api(action, payload = {}) {
      const res = await fetch('?action=' + encodeURIComponent(action), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      });
      let data = null;
      const text = await res.text();
      try {
        data = text ? JSON.parse(text) : {};
      } catch (e) {
        throw new Error('服务器响应格式错误');
      }
      if (!res.ok) {
        const err = new Error(data.error || ('请求失败 (' + res.status + ')'));
        err.status = res.status;
        throw err;
      }
      return data;
    },

    toast(msg, isError) {
      const el = document.createElement('div');
      el.className = 'toast' + (isError ? ' error' : '');
      el.textContent = msg;
      document.body.appendChild(el);
      setTimeout(() => el.remove(), 2600);
    },

    esc(s) {
      return String(s ?? '')
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    },

    statusLabel(s) {
      return {
        pending: '待标注',
        annotated: '已标注',
        in_repair: '修复中',
        completed: '已完成',
      }[s] || s;
    },

    damageColor(t) {
      return { 虫蛀: '#5a3d26', 霉斑: '#5d6b4a', 絮化: '#a98f63', 粘连: '#8a6a45' }[t] || '#888';
    },

    /** 简单模态框：content 为 HTML 字符串，返回根节点 */
    modal(title, bodyHtml, actionsHtml) {
      const mask = document.createElement('div');
      mask.className = 'modal-mask';
      mask.innerHTML =
        '<div class="modal" role="dialog" aria-modal="true">' +
        '<h2>' + App.esc(title) + '</h2>' +
        '<div class="modal-body">' + bodyHtml + '</div>' +
        '<div class="modal-actions">' + (actionsHtml ||
          '<button class="btn btn-outline" data-close>关闭</button>') + '</div>' +
        '</div>';
      mask.addEventListener('click', (ev) => {
        if (ev.target === mask || ev.target.closest('[data-close]')) mask.remove();
      });
      document.body.appendChild(mask);
      return mask;
    },

    imgUrl(relPath) {
      return '?action=image&path=' + encodeURIComponent(relPath);
    },

    fmtNum(n, d = 2) {
      return Number(n).toLocaleString('zh-CN', { minimumFractionDigits: d, maximumFractionDigits: d });
    },
  };

  window.App = App;

  document.addEventListener('DOMContentLoaded', () => {
    const logoutBtn = document.getElementById('logoutBtn');
    if (logoutBtn) {
      logoutBtn.addEventListener('click', async () => {
        await App.api('logout');
        location.href = '?r=login';
      });
    }
  });
})();
