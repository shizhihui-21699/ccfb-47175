/* 纸库管理 */
(function () {
  'use strict';
  document.addEventListener('DOMContentLoaded', () => {
    const ptbody = document.querySelector('#paperTable tbody');
    const ltbody = document.querySelector('#ledgerTable tbody');

    async function loadPapers() {
      const papers = await App.api('papers');
      ptbody.innerHTML = papers.map((p) => `
        <tr>
          <td>${App.esc(p.paper_code)}</td>
          <td><strong>${App.esc(p.name)}</strong><br><span class="muted" style="font-size:12px;">${App.esc(p.origin || '—')}</span></td>
          <td><span class="color-swatch" style="background:rgb(${p.color_r},${p.color_g},${p.color_b})"></span>
              <span class="muted" style="font-size:11px;">${p.color_r},${p.color_g},${p.color_b}</span></td>
          <td>${App.fmtNum(p.screen_spacing_mm, 2)}</td>
          <td>${App.fmtNum(p.thickness_um, 1)}</td>
          <td>${App.esc(p.sheet_size_cm || '—')}</td>
          <td><strong style="font-size:16px;color:${p.stock_sheets <= 10 ? 'var(--seal)' : 'var(--ink)'}">${p.stock_sheets}</strong>
              ${p.stock_sheets <= 10 ? '<br><span class="tag tag-warn">库存偏低</span>' : ''}</td>
          <td style="max-width:220px;font-size:12px;color:var(--ink-soft);">${App.esc(p.remark || '—')}</td>
          <td><button class="btn btn-sm btn-outline" data-ledger="${p.id}">查看</button></td>
        </tr>`).join('');

      ptbody.querySelectorAll('[data-ledger]').forEach((b) => {
        b.addEventListener('click', () => loadLedger(Number(b.dataset.ledger)));
      });
    }

    async function loadLedger(paperId) {
      const rows = await App.api('ledger', paperId ? { paper_id: paperId } : {});
      if (!rows.length) {
        ltbody.innerHTML = '<tr><td colspan="6" class="muted">暂无记录</td></tr>';
        return;
      }
      ltbody.innerHTML = rows.map((r) => `
        <tr>
          <td>${App.esc(r.created_at)}</td>
          <td>${App.esc(r.paper_name)}（${App.esc(r.paper_code)}）</td>
          <td style="color:${r.change_qty < 0 ? 'var(--seal)' : 'var(--green)'};font-weight:700;">
            ${r.change_qty > 0 ? '+' : ''}${r.change_qty}
          </td>
          <td>${r.balance}</td>
          <td>${App.esc(r.reason)}</td>
          <td>${App.esc(r.operator || '—')}</td>
        </tr>`).join('');
    }

    /* 新纸入库 */
    document.getElementById('addPaperBtn').addEventListener('click', () => {
      const mask = App.modal('新纸入库', `
        <div class="form-grid">
          <label class="field"><span>编号 *</span><input id="f_code" placeholder="Z-009"></label>
          <label class="field"><span>纸名 *</span><input id="f_name" placeholder="如：仿宋藏经纸"></label>
          <label class="field"><span>产地</span><input id="f_origin"></label>
          <label class="field"><span>帘纹间距 (mm) *</span><input id="f_screen" type="number" step="0.01" min="0.1"></label>
          <label class="field"><span>厚度 (μm) *</span><input id="f_thick" type="number" step="0.1" min="1"></label>
          <label class="field"><span>库存（张）*</span><input id="f_stock" type="number" min="0" value="0"></label>
          <label class="field"><span>规格</span><input id="f_size" placeholder="60×120cm"></label>
          <label class="field"><span>颜色 R</span><input id="f_r" type="number" min="0" max="255" value="236"></label>
          <label class="field"><span>颜色 G</span><input id="f_g" type="number" min="0" max="255" value="220"></label>
          <label class="field"><span>颜色 B</span><input id="f_b" type="number" min="0" max="255" value="185"></label>
        </div>
        <label class="field"><span>备注</span><textarea id="f_remark"></textarea></label>
        <div class="form-error" id="paperErr" hidden></div>
      `, '<button class="btn btn-outline" data-close>取消</button><button class="btn btn-primary" id="paperSave">入库</button>');

      mask.querySelector('#paperSave').addEventListener('click', async () => {
        const errBox = mask.querySelector('#paperErr');
        const body = {
          paper_code: mask.querySelector('#f_code').value,
          name: mask.querySelector('#f_name').value,
          origin: mask.querySelector('#f_origin').value,
          screen_spacing_mm: mask.querySelector('#f_screen').value,
          thickness_um: mask.querySelector('#f_thick').value,
          stock_sheets: mask.querySelector('#f_stock').value,
          sheet_size_cm: mask.querySelector('#f_size').value,
          color_r: mask.querySelector('#f_r').value,
          color_g: mask.querySelector('#f_g').value,
          color_b: mask.querySelector('#f_b').value,
          remark: mask.querySelector('#f_remark').value,
        };
        try {
          await App.api('paper_create', body);
          mask.remove();
          App.toast('纸张已入库');
          await loadPapers();
          await loadLedger(null);
        } catch (e) {
          errBox.textContent = e.message;
          errBox.hidden = false;
        }
      });
    });

    /* 工时系数维护 */
    document.getElementById('coefBtn').addEventListener('click', async () => {
      const coef = await App.api('coefficients_get');
      const rows = Object.entries(coef).map(([t, v]) => `
        <label class="field"><span>${t}（分钟 / cm²）</span>
          <input type="number" step="0.1" min="0.1" data-coef="${t}" value="${v}">
        </label>`).join('');
      const mask = App.modal('工时系数维护', rows + '<div class="form-error" id="coefErr" hidden></div>',
        '<button class="btn btn-outline" data-close>取消</button><button class="btn btn-primary" id="coefSave">保存</button>');
      mask.querySelector('#coefSave').addEventListener('click', async () => {
        const values = {};
        mask.querySelectorAll('[data-coef]').forEach((i) => { values[i.dataset.coef] = i.value; });
        try {
          await App.api('coefficients_update', { coefficients: values });
          mask.remove();
          App.toast('工时系数已更新');
        } catch (e) {
          const errBox = mask.querySelector('#coefErr');
          errBox.textContent = e.message;
          errBox.hidden = false;
        }
      });
    });

    loadPapers();
    loadLedger(null);
  });
})();
