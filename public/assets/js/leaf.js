/* =====================================================================
 * 书叶标注工作台
 * 画布圈选 / 筒子叶正反面镜像联动 / 工时估算 / 补纸选配领用 / 修复留档
 * =================================================================== */
(function () {
  'use strict';

  const W = 900, H = 1260;
  const root = document.querySelector('.workbench');
  if (!root) return;

  const LEAF_ID = Number(root.dataset.leafId);
  const state = {
    face: 'front',
    tool: 'polygon',
    damageType: '虫蛀',
    through: false,
    note: '',
    regions: [],
    images: {},
    estimate: null,
    coefficients: {},
    requisitions: [],
    record: null,
    selectedId: null,
    draft: null,          // 绘制中的临时顶点
    drawing: false,
  };

  const $ = (sel) => root.querySelector(sel);
  const svg = $('#overlay');
  const img = $('#scanImg');

  /* ---------------- 数据加载 ---------------- */
  async function load() {
    const data = await App.api('leaf_detail', { leaf_id: LEAF_ID });
    state.regions = data.regions;
    state.images = Object.fromEntries(data.images.map((im) => [im.face, im]));
    state.estimate = data.estimate;
    state.coefficients = data.coefficients;
    state.requisitions = data.requisitions;
    state.record = data.record;
    renderAll();
  }

  function renderAll() {
    renderImage();
    renderRegions();
    renderRegionList();
    renderEstimate();
    renderSuggestHint();
    renderRepairBox();
    document.getElementById('compareBtn').style.display = state.record ? '' : 'none';
    const tag = document.getElementById('leafStatusTag');
    const st = state.regions.length ? 'annotated' : 'pending';
  }

  function renderImage() {
    const im = state.images[state.face];
    if (im) {
      img.src = App.imgUrl(im.file_path);
    }
  }

  /* ---------------- SVG 区域渲染 ---------------- */
  function faceRegions() {
    return state.regions.filter((r) => r.face === state.face);
  }

  function renderRegions() {
    const selected = state.regions.find((r) => r.id === state.selectedId);
    const pairOfSelected = selected && selected.pair_id
      ? state.regions.find((r) => r.id === selected.pair_id) : null;

    svg.innerHTML = '';
    for (const r of faceRegions()) {
      const color = App.damageColor(r.damage_type);
      const isSel = r.id === state.selectedId;
      const isPair = pairOfSelected && r.id === pairOfSelected.id;
      const poly = document.createElementNS('http://www.w3.org/2000/svg', 'polygon');
      poly.setAttribute('points', r.points.map((p) => `${p[0] * W},${p[1] * H}`).join(' '));
      poly.setAttribute('fill', color);
      poly.setAttribute('fill-opacity', isSel ? '0.28' : '0.14');
      poly.setAttribute('stroke', isPair ? '#c9962e' : color);
      poly.setAttribute('stroke-width', isSel ? '3.5' : '2.2');
      if (isPair) poly.setAttribute('stroke-dasharray', '9 6');
      if (r.is_through) poly.setAttribute('stroke-dasharray', isPair ? '9 6' : '5 4');
      poly.style.cursor = 'pointer';
      poly.dataset.regionId = String(r.id);
      poly.addEventListener('click', (ev) => {
        ev.stopPropagation();
        selectRegion(r.id);
      });
      // 悬停穿透区域：在当前面叠加其“翻面后”的镜像虚影，直观呈现筒子页正反对应
      poly.addEventListener('mouseenter', () => {
        if (r.is_through) drawMirrorGhost(r);
      });
      poly.addEventListener('mouseleave', clearMirrorGhost);
      svg.appendChild(poly);

      // 类型标签
      const c = centroid(r.points);
      const label = document.createElementNS('http://www.w3.org/2000/svg', 'text');
      label.setAttribute('x', c[0] * W);
      label.setAttribute('y', c[1] * H);
      label.setAttribute('fill', '#fff');
      label.setAttribute('font-size', '20');
      label.setAttribute('text-anchor', 'middle');
      label.setAttribute('pointer-events', 'none');
      label.textContent = r.damage_type + (r.is_through ? '·透' : '');
      svg.appendChild(label);
    }
    renderDraft();
  }

  /* 镜像虚影：把当前面区域按 x'=1-x 翻到另一面的坐标，仍画在当前画布上 */
  function drawMirrorGhost(region) {
    clearMirrorGhost();
    const mirrored = region.points.map((p) => [round(1 - p[0]), p[1]]);
    const ghost = document.createElementNS('http://www.w3.org/2000/svg', 'polygon');
    ghost.setAttribute('points', mirrored.map((p) => `${p[0] * W},${p[1] * H}`).join(' '));
    ghost.setAttribute('fill', 'none');
    ghost.setAttribute('stroke', '#c9962e');
    ghost.setAttribute('stroke-width', '3');
    ghost.setAttribute('stroke-dasharray', '10 7');
    ghost.setAttribute('pointer-events', 'none');
    ghost.classList.add('mirror-ghost');
    svg.appendChild(ghost);

    const c = centroid(mirrored);
    const tag = document.createElementNS('http://www.w3.org/2000/svg', 'text');
    tag.setAttribute('x', c[0] * W);
    tag.setAttribute('y', c[1] * H);
    tag.setAttribute('fill', '#c9962e');
    tag.setAttribute('font-size', '18');
    tag.setAttribute('text-anchor', 'middle');
    tag.setAttribute('pointer-events', 'none');
    tag.classList.add('mirror-ghost');
    tag.textContent = '翻面镜像位置';
    svg.appendChild(tag);
  }

  function clearMirrorGhost() {
    svg.querySelectorAll('.mirror-ghost').forEach((n) => n.remove());
  }

  function renderDraft() {
    const old = svg.querySelector('.draft-layer');
    if (old) old.remove();
    if (!state.draft || !state.draft.length) return;

    const layer = document.createElementNS('http://www.w3.org/2000/svg', 'g');
    layer.classList.add('draft-layer');
    const color = App.damageColor(state.damageType);
    const pts = state.draft;

    if (pts.length >= 2) {
      const pl = document.createElementNS('http://www.w3.org/2000/svg', 'polyline');
      pl.setAttribute('points', pts.map((p) => `${p[0] * W},${p[1] * H}`).join(' '));
      pl.setAttribute('fill', 'none');
      pl.setAttribute('stroke', color);
      pl.setAttribute('stroke-width', '2.5');
      pl.setAttribute('stroke-dasharray', '7 5');
      layer.appendChild(pl);
    }
    for (const p of pts) {
      const c = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
      c.setAttribute('cx', p[0] * W);
      c.setAttribute('cy', p[1] * H);
      c.setAttribute('r', '5');
      c.setAttribute('fill', color);
      layer.appendChild(c);
    }
    // 跟随鼠标的预览线
    if (state.tool === 'polygon' && state.hoverPt && pts.length) {
      const ln = document.createElementNS('http://www.w3.org/2000/svg', 'line');
      ln.setAttribute('x1', pts[pts.length - 1][0] * W);
      ln.setAttribute('y1', pts[pts.length - 1][1] * H);
      ln.setAttribute('x2', state.hoverPt[0] * W);
      ln.setAttribute('y2', state.hoverPt[1] * H);
      ln.setAttribute('stroke', color);
      ln.setAttribute('stroke-width', '1.5');
      ln.setAttribute('stroke-dasharray', '3 4');
      layer.appendChild(ln);
    }
    svg.appendChild(layer);
  }

  function centroid(pts) {
    let x = 0, y = 0;
    for (const p of pts) { x += p[0]; y += p[1]; }
    return [x / pts.length, y / pts.length];
  }

  /* ---------------- 坐标换算 ---------------- */
  function toNorm(ev) {
    const rect = svg.getBoundingClientRect();
    const x = Math.min(1, Math.max(0, (ev.clientX - rect.left) / rect.width));
    const y = Math.min(1, Math.max(0, (ev.clientY - rect.top) / rect.height));
    return [round(x), round(y)];
  }
  const round = (n) => Math.round(n * 1000) / 1000;

  /* ---------------- 绘制交互 ---------------- */
  let dragStart = null;

  svg.addEventListener('click', (ev) => {
    if (state.tool !== 'polygon' || ev.target.dataset.regionId) return;
    if (!state.draft) state.draft = [];
    state.drawing = true;
    document.getElementById('cancelDrawBtn').style.display = '';
    state.draft.push(toNorm(ev));
    renderDraft();
  });

  svg.addEventListener('dblclick', (ev) => {
    ev.preventDefault();
    if (state.tool === 'polygon') finishPolygon();
  });

  svg.addEventListener('mousemove', (ev) => {
    state.hoverPt = toNorm(ev);
    if (state.tool === 'polygon' && state.draft) renderDraft();

    if (dragStart) {
      const [x1, y1] = dragStart;
      const [x2, y2] = state.hoverPt;
      state.draft = state.tool === 'ellipse'
        ? ellipsePts(x1, y1, Math.abs(x2 - x1) / 2, Math.abs(y2 - y1) / 2,
            (x1 + x2) / 2, (y1 + y2) / 2)
        : rectPts(x1, y1, x2, y2);
      renderDraft();
    }
  });

  svg.addEventListener('mousedown', (ev) => {
    if (state.tool === 'polygon' || ev.target.dataset.regionId) return;
    dragStart = toNorm(ev);
    state.draft = [];
    state.drawing = true;
    document.getElementById('cancelDrawBtn').style.display = '';
  });

  svg.addEventListener('mouseup', () => {
    if (!dragStart) return;
    dragStart = null;
    if (state.draft && state.draft.length >= 3) saveDraft();
    else cancelDraw();
  });

  document.addEventListener('keydown', (ev) => {
    if (ev.key === 'Enter' && state.tool === 'polygon' && state.draft) finishPolygon();
    if (ev.key === 'Escape') cancelDraw();
  });

  function finishPolygon() {
    if (state.draft && state.draft.length >= 3) saveDraft();
    else App.toast('至少需要 3 个顶点', true);
  }

  function cancelDraw() {
    state.draft = null;
    state.drawing = false;
    dragStart = null;
    document.getElementById('cancelDrawBtn').style.display = 'none';
    renderDraft();
  }

  function rectPts(x1, y1, x2, y2) {
    return [
      [Math.min(x1, x2), Math.min(y1, y2)],
      [Math.max(x1, x2), Math.min(y1, y2)],
      [Math.max(x1, x2), Math.max(y1, y2)],
      [Math.min(x1, x2), Math.max(y1, y2)],
    ].map((p) => [round(p[0]), round(p[1])]);
  }

  function ellipsePts(x1, y1, rx, ry, cx, cy) {
    const pts = [];
    for (let i = 0; i < 36; i++) {
      const a = (i * 10 * Math.PI) / 180;
      pts.push([
        round(Math.min(1, Math.max(0, cx + rx * Math.cos(a)))),
        round(Math.min(1, Math.max(0, cy + ry * Math.sin(a)))),
      ]);
    }
    return pts;
  }

  async function saveDraft() {
    const points = state.draft;
    const payload = {
      leaf_id: LEAF_ID,
      face: state.face,
      damage_type: state.damageType,
      shape_kind: state.tool === 'polygon' ? 'polygon' : state.tool,
      points,
      is_through: state.through,
      note: state.note,
    };
    try {
      const res = await App.api('region_create', payload);
      cancelDraw();
      App.toast(res.pair_id ? '已保存，并在反面生成镜像破损对' : '破损区域已保存');
      await load();
      if (res.pair_id) {
        state.selectedId = res.id;
        renderRegions();
        renderRegionList();
      }
    } catch (e) {
      App.toast(e.message, true);
    }
  }

  document.getElementById('cancelDrawBtn').addEventListener('click', cancelDraw);

  /* ---------------- 工具栏 ---------------- */
  root.querySelectorAll('[data-tool]').forEach((btn) => {
    btn.addEventListener('click', () => {
      cancelDraw();
      state.tool = btn.dataset.tool;
      root.querySelectorAll('[data-tool]').forEach((b) => b.classList.toggle('active', b === btn));
    });
  });

  root.querySelectorAll('[data-type]').forEach((btn) => {
    btn.addEventListener('click', () => {
      state.damageType = btn.dataset.type;
      root.querySelectorAll('[data-type]').forEach((b) => b.classList.toggle('active', b === btn));
    });
  });

  document.getElementById('throughChk').addEventListener('change', (ev) => {
    state.through = ev.target.checked;
  });
  document.getElementById('regionNote').addEventListener('input', (ev) => {
    state.note = ev.target.value;
  });

  root.querySelectorAll('.face-tab').forEach((tab) => {
    tab.addEventListener('click', () => {
      state.face = tab.dataset.face;
      state.selectedId = null;
      cancelDraw();
      root.querySelectorAll('.face-tab').forEach((t) => t.classList.toggle('active', t === tab));
      renderImage();
      renderRegions();
      renderRegionList();
    });
  });

  /* ---------------- 区域列表与选中 ---------------- */
  function selectRegion(id) {
    state.selectedId = id;
    const r = state.regions.find((x) => x.id === id);
    if (r && r.face !== state.face) {
      // 选中的是另一面的镜像对：切到对应面
      state.face = r.face;
      root.querySelectorAll('.face-tab').forEach((t) => t.classList.toggle('active', t.dataset.face === r.face));
      renderImage();
    }
    renderRegions();
    renderRegionList();
  }

  function renderRegionList() {
    const box = $('#regionList');
    const list = faceRegions();
    if (!list.length) {
      box.innerHTML = '<div class="empty" style="padding:20px;">本面暂无破损标注</div>';
      return;
    }
    box.innerHTML = list.map((r) => {
      const pair = r.pair_id ? state.regions.find((x) => x.id === r.pair_id) : null;
      const otherFace = r.face === 'front' ? '反面' : '正面';
      return `
        <div class="region-item ${r.id === state.selectedId ? 'selected' : ''}" data-id="${r.id}">
          <div class="ri-head">
            <strong><span class="dot" style="background:${App.damageColor(r.damage_type)}"></span>${App.esc(r.damage_type)}</strong>
            <span>
              ${r.is_through ? '<span class="tag tag-through">穿透·成对</span>' : '<span class="tag tag-surface">表面</span>'}
            </span>
          </div>
          <div class="ri-meta">
            面积 ${App.fmtNum(r.area_cm2)} cm² · ${r.face === 'front' ? '正面' : '反面'}
            ${pair ? ` · 镜像于${otherFace} #${pair.id}` : ''}
            ${r.note ? `<br>备注：${App.esc(r.note)}` : ''}
          </div>
          <div style="margin-top:8px;display:flex;gap:8px;">
            ${pair ? `<button class="btn btn-sm btn-outline" data-jump="${pair.id}">查看镜像对</button>` : ''}
            <button class="btn btn-sm btn-danger" data-del="${r.id}">删除${r.is_through ? '（成对）' : ''}</button>
          </div>
        </div>`;
    }).join('');

    box.querySelectorAll('[data-id]').forEach((el) => {
      el.addEventListener('click', (ev) => {
        if (ev.target.closest('button')) return;
        selectRegion(Number(el.dataset.id));
      });
    });
    box.querySelectorAll('[data-jump]').forEach((b) => {
      b.addEventListener('click', (ev) => {
        ev.stopPropagation();
        selectRegion(Number(b.dataset.jump));
      });
    });
    box.querySelectorAll('[data-del]').forEach((b) => {
      b.addEventListener('click', async (ev) => {
        ev.stopPropagation();
        const id = Number(b.dataset.del);
        const r = state.regions.find((x) => x.id === id);
        const msg = r.is_through
          ? '该破损贯穿纸张，删除将同时移除正反面的镜像对，确认？'
          : '确认删除该破损区域？';
        if (!confirm(msg)) return;
        try {
          await App.api('region_delete', { region_id: id });
          state.selectedId = null;
          App.toast('已删除');
          await load();
        } catch (e) {
          App.toast(e.message, true);
        }
      });
    });
  }

  /* ---------------- 工时估算 ---------------- */
  function renderEstimate() {
    const es = state.estimate;
    if (!es) return;
    $('#estimateStats').innerHTML = `
      <div class="stat-box"><div class="k">破损总面积</div><div class="v">${App.fmtNum(es.total_area_cm2)}</div><div class="k">cm²</div></div>
      <div class="stat-box"><div class="k">估算总工时</div><div class="v">${App.fmtNum(es.total_hours)}</div><div class="k">小时（${App.fmtNum(es.total_minutes, 1)} 分）</div></div>`;
    const tb = $('#estimateTable tbody');
    tb.innerHTML = Object.entries(es.by_type).map(([type, row]) => `
      <tr>
        <td><span class="dot" style="background:${App.damageColor(type)}"></span>${type}</td>
        <td>${App.fmtNum(row.area_cm2)}</td>
        <td>${App.fmtNum(state.coefficients[type] ?? 0, 1)}</td>
        <td>${App.fmtNum(row.minutes, 1)}</td>
      </tr>`).join('');
  }

  /* ---------------- 补纸选配 ---------------- */
  async function renderSuggestHint() {
    const box = $('#suggestBox');
    if (!state.regions.length) {
      box.innerHTML = '<p class="muted" style="font-size:13px;">标注破损后自动推荐相近补纸</p>';
      return;
    }
    box.innerHTML = '<p class="muted" style="font-size:13px;">正在计算匹配度…</p>';
    try {
      const papers = await App.api('papers');
      // 以纸库中的中性基准纸（净皮宣纸）作为比对参照，输出全库三维偏差排序
      const baseline = papers.find((p) => p.paper_code === 'Z-003');
      const list = await App.api('paper_suggest', { paper_id: baseline.id });
      const top = list.slice(0, 5);

      box.innerHTML = `
        <p style="font-size:12.5px;margin:0 0 8px;">比对基准：${App.esc(baseline.name)}（帘纹 ${baseline.screen_spacing_mm}mm / 厚度 ${baseline.thickness_um}μm）</p>
        <div class="table-wrap"><table class="data">
          <thead><tr><th>纸张</th><th>匹配分</th><th>帘纹差</th><th>厚度差</th><th>库存</th><th></th></tr></thead>
          <tbody>
          ${top.map((p) => {
            const pct = Math.min(100, Math.round(p.match_score * 220));
            const cls = p.match_score <= 0.35 ? '' : p.match_score <= 0.6 ? 'mid' : 'bad';
            return `
            <tr class="match-row">
              <td><span class="color-swatch" style="background:rgb(${p.color_r},${p.color_g},${p.color_b})"></span>${App.esc(p.name)}<br><span class="muted" style="font-size:11px;">${App.esc(p.paper_code)}</span></td>
              <td><span class="score-bar"><i class="${cls}" style="width:${100 - pct}%"></i></span> ${App.fmtNum(p.match_score, 3)}<br>
                  <span class="tag ${p.match_level === '相近' ? 'tag-good' : 'tag-warn'}">${p.match_level}</span></td>
              <td>${p.delta_screen_mm.toFixed(2)} mm</td>
              <td>${p.delta_thickness_um.toFixed(1)} μm</td>
              <td>${p.stock_sheets} 张</td>
              <td><button class="btn btn-sm btn-outline" data-requisition="${p.id}" ${p.stock_sheets <= 0 ? 'disabled' : ''}>领用</button></td>
            </tr>`;
          }).join('')}
          </tbody>
        </table></div>
        <div id="reqList" style="margin-top:10px;"></div>`;

      box.querySelectorAll('[data-requisition]').forEach((b) => {
        b.addEventListener('click', () => openRequisition(Number(b.dataset.requisition), top));
      });
      renderRequisitionList();
    } catch (e) {
      box.innerHTML = `<div class="form-error">${App.esc(e.message)}</div>`;
    }
  }

  function renderRequisitionList() {
    const box = document.getElementById('reqList');
    if (!box) return;
    if (!state.requisitions.length) {
      box.innerHTML = '<p class="muted" style="font-size:12.5px;margin:0;">本叶暂无领用记录</p>';
      return;
    }
    box.innerHTML = '<p style="font-size:12.5px;font-weight:600;margin:0 0 6px;">领用记录（库存已实时扣减）</p>' +
      state.requisitions.map((q) => `
        <div style="font-size:12.5px;padding:6px 0;border-bottom:1px dashed var(--line);">
          ${App.esc(q.paper_name)}（${App.esc(q.paper_code)}）× ${q.sheets} 张 ·
          <span class="tag ${q.status === '已领用' ? 'tag-in_repair' : 'tag-completed'}">${q.status}</span>
          <span class="muted"> ${q.created_at}</span>
        </div>`).join('');
  }

  function openRequisition(paperId, paperList) {
    const p = paperList.find((x) => x.id === paperId);
    const mask = App.modal('领用补纸', `
      <p>纸张：<strong>${App.esc(p.name)}</strong>（${App.esc(p.paper_code)}）</p>
      <p class="muted" style="font-size:13px;">当前库存：${p.stock_sheets} 张 · 规格 ${App.esc(p.sheet_size_cm || '—')}</p>
      <label class="field"><span>领用数量（张）</span>
        <input type="number" id="reqSheets" min="1" max="${p.stock_sheets}" value="1">
      </label>
      <div class="form-error" id="reqErr" hidden></div>
    `, '<button class="btn btn-outline" data-close>取消</button><button class="btn btn-primary" id="reqConfirm">确认领用</button>');

    mask.querySelector('#reqConfirm').addEventListener('click', async () => {
      const sheets = Number(mask.querySelector('#reqSheets').value);
      const errBox = mask.querySelector('#reqErr');
      try {
        const res = await App.api('requisition_create', {
          leaf_id: LEAF_ID, paper_id: paperId, sheets,
        });
        mask.remove();
        App.toast(`领用成功，该纸剩余库存 ${res.balance} 张`);
        await load();
      } catch (e) {
        errBox.textContent = e.message;
        errBox.hidden = false;
      }
    });
  }

  /* ---------------- 修复留档与对比 ---------------- */
  function renderRepairBox() {
    const box = $('#repairBox');
    if (state.record) {
      const r = state.record;
      box.innerHTML = `
        <p style="margin-top:0;"><span class="tag tag-completed">已留档</span>
          完成于 ${App.esc(r.completed_at)}</p>
        <p style="font-size:13px;margin:6px 0;">估算工时 <strong>${App.fmtNum(r.estimated_min, 1)}</strong> 分 /
          实耗 <strong>${App.fmtNum(r.actual_min, 1)}</strong> 分</p>
        <p style="font-size:13px;margin:6px 0;"><strong>修复手法：</strong>${App.esc(r.method || '—')}</p>
        <p style="font-size:13px;margin:6px 0;"><strong>修复说明：</strong>${App.esc(r.summary || '—')}</p>
        <button class="btn btn-outline btn-sm" id="redoBtn">重新填写档案</button>`;
      box.querySelector('#redoBtn').addEventListener('click', openCompleteModal);
    } else {
      const canComplete = state.regions.length > 0;
      box.innerHTML = `
        <p class="muted" style="font-size:13px;margin-top:0;">完成修复并生成修复后扫描图，逐叶留档。</p>
        <button class="btn btn-primary btn-block" id="completeBtn" ${canComplete ? '' : 'disabled'}>
          ${canComplete ? '完成修复并留档' : '请先标注破损区域'}
        </button>`;
      if (canComplete) box.querySelector('#completeBtn').addEventListener('click', openCompleteModal);
    }
  }

  function openCompleteModal() {
    const est = state.estimate ? state.estimate.total_minutes : 0;
    const mask = App.modal('修复完成留档', `
      <label class="field"><span>实耗工时（分钟，默认取估算值 ${App.fmtNum(est, 1)}）</span>
        <input type="number" id="actualMin" min="0" step="0.1" value="${est}">
      </label>
      <label class="field"><span>修复手法</span>
        <textarea id="methodText" placeholder="如：干揭霉结，选相近帘纹补纸补缀虫蛀，浆糊比例 1:8，书口溜口加固"></textarea>
      </label>
      <label class="field"><span>修复说明</span>
        <textarea id="summaryText" placeholder="补纸色泽、压平时间、修复后书叶状态等"></textarea>
      </label>
      <div class="form-error" id="completeErr" hidden></div>
    `, '<button class="btn btn-outline" data-close>取消</button><button class="btn btn-primary" id="completeConfirm">生成修复图并留档</button>');

    mask.querySelector('#completeConfirm').addEventListener('click', async () => {
      const errBox = mask.querySelector('#completeErr');
      try {
        await App.api('repair_complete', {
          leaf_id: LEAF_ID,
          actual_min: Number(mask.querySelector('#actualMin').value),
          method: mask.querySelector('#methodText').value,
          summary: mask.querySelector('#summaryText').value,
        });
        mask.remove();
        App.toast('修复档案已生成，可查看前后对比');
        await load();
      } catch (e) {
        errBox.textContent = e.message;
        errBox.hidden = false;
      }
    });
  }

  document.getElementById('compareBtn').addEventListener('click', openCompare);

  function openCompare() {
    let face = state.face;
    const mask = App.modal('修复前后逐叶对比', '<div id="compareBody"></div>',
      '<button class="btn btn-outline" data-close>关闭</button>');
    const body = mask.querySelector('#compareBody');

    function draw() {
      const before = `scans/leaf_${LEAF_ID}_${face}_before.svg`;
      const after = `scans/leaf_${LEAF_ID}_${face}_after.svg`;
      body.innerHTML = `
        <div style="display:flex;gap:8px;margin-bottom:12px;">
          <button class="face-tab ${face === 'front' ? 'active' : ''}" data-cface="front">正面对比</button>
          <button class="face-tab ${face === 'back' ? 'active' : ''}" data-cface="back">反面对比</button>
        </div>
        <div class="compare-stage" id="cmpStage">
          <img src="${App.imgUrl(before)}" alt="修复前">
          <span class="compare-label before">修复前</span>
          <div class="compare-after" id="cmpAfter" style="width:50%;">
            <img src="${App.imgUrl(after)}" alt="修复后">
          </div>
          <span class="compare-label after">修复后</span>
          <div class="compare-handle" id="cmpHandle" style="left:50%;"></div>
        </div>`;

      // 修复后图片按舞台全宽铺底，由 after 层 overflow:hidden 裁剪出左半
      const stage = body.querySelector('#cmpStage');
      const afterLayer = body.querySelector('#cmpAfter');
      const afterImg = body.querySelector('.compare-after img');
      afterImg.style.width = stage.clientWidth + 'px';
      afterImg.style.maxWidth = 'none';

      body.querySelectorAll('[data-cface]').forEach((b) => {
        b.addEventListener('click', () => { face = b.dataset.cface; draw(); });
      });

      const handle = body.querySelector('#cmpHandle');
      let dragging = false;
      const move = (clientX) => {
        const rect = stage.getBoundingClientRect();
        const pct = Math.min(100, Math.max(0, ((clientX - rect.left) / rect.width) * 100));
        afterLayer.style.width = pct + '%';
        handle.style.left = pct + '%';
        afterImg.style.width = rect.width + 'px';
      };
      handle.addEventListener('mousedown', () => { dragging = true; });
      document.addEventListener('mousemove', (ev) => { if (dragging) move(ev.clientX); });
      document.addEventListener('mouseup', () => { dragging = false; });
      stage.addEventListener('click', (ev) => {
        if (ev.target === handle) return;
        move(ev.clientX);
      });
    }
    draw();
  }

  /* ---------------- 启动 ---------------- */
  load().catch((e) => App.toast(e.message, true));
})();
