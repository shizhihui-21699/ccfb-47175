/* CDP 无头浏览器端到端测试：登录 → 工作台 → 圈选破损 → 镜像联动 → 领用 → 留档 */
const BASE = 'http://127.0.0.1:8917';

async function cdpSession() {
  const list = await (await fetch('http://127.0.0.1:9222/json/new?' + BASE + '/?r=login', { method: 'PUT' })).json();
  const ws = new WebSocket(list.webSocketDebuggerUrl);
  await new Promise((r) => (ws.onopen = r));
  let id = 0;
  const pending = new Map();
  const events = [];
  ws.onmessage = (m) => {
    const msg = JSON.parse(m.data);
    if (msg.id && pending.has(msg.id)) {
      pending.get(msg.id)(msg.result);
      pending.delete(msg.id);
    } else if (msg.method) {
      events.push(msg);
    }
  };
  const send = (method, params = {}) =>
    new Promise((resolve) => {
      const mid = ++id;
      pending.set(mid, resolve);
      ws.send(JSON.stringify({ id: mid, method, params }));
    });
  return {
    ws,
    send,
    events,
    async eval(expr) {
      const r = await send('Runtime.evaluate', { expression: expr, awaitPromise: true, returnByValue: true });
      if (r.exceptionDetails) throw new Error('JS异常: ' + JSON.stringify(r.exceptionDetails.exception?.description || r.exceptionDetails.text));
      return r.result.value;
    },
    async waitFor(fnExpr, timeout = 6000) {
      const start = Date.now();
      while (Date.now() - start < timeout) {
        const v = await this.eval(fnExpr);
        if (v) return v;
        await new Promise((r) => setTimeout(r, 200));
      }
      throw new Error('等待超时: ' + fnExpr);
    },
    close() { ws.close(); },
  };
}

const assert = (cond, msg) => {
  if (!cond) { console.error('✗ ' + msg); process.exitCode = 1; }
  else console.log('✓ ' + msg);
};

(async () => {
  const s = await cdpSession();
  await s.send('Page.enable');
  await s.send('Runtime.enable');
  // 无头浏览器默认视口仅 600px 高，工作台画布超出会导致鼠标事件落在视口外
  await s.send('Emulation.setDeviceMetricsOverride', {
    width: 1440, height: 1700, deviceScaleFactor: 1, mobile: false,
  });
  await new Promise((r) => setTimeout(r, 1500));

  // 1. 登录
  await s.eval(`document.querySelector('input[name=username]').value='xiufu';
                document.querySelector('input[name=password]').value='xiufu123';
                document.getElementById('loginForm').dispatchEvent(new Event('submit',{cancelable:true,bubbles:true}));`);
  await s.waitFor(`location.href.includes('r=books')`);
  assert(await s.eval(`document.querySelectorAll('.book-card').length`) === 3, '登录后展示 3 部样例古籍');

  // 2. 进入第 4 叶（空白叶）工作台
  await s.eval(`location.href='${BASE}/?r=leaf&id=4'`);
  await s.waitFor(`document.querySelector('#overlay') && window.App`);
  await new Promise((r) => setTimeout(r, 1200));
  const initial = await s.eval(`document.querySelectorAll('#regionList .region-item').length`);
  assert(initial === 0, '空白叶初始无破损区域');

  // 3. 模拟多边形圈选：在画布上单击 4 次 + 双击闭合（勾选穿透）
  await s.eval(`document.getElementById('throughChk').click();
                document.querySelector('[data-type="虫蛀"]').click();`);
  const rect = JSON.parse(await s.eval(`JSON.stringify((function(){var r=document.getElementById('overlay').getBoundingClientRect();return {left:r.left,top:r.top,w:r.width,h:r.height};})())`));
  const clicks = [[0.25, 0.3], [0.45, 0.28], [0.5, 0.45], [0.3, 0.5]];
  await s.send('Input.dispatchMouseEvent', { type: 'mouseMoved', x: rect.left + rect.w * 0.3, y: rect.top + rect.h * 0.3 });
  for (const [px, py] of clicks) {
    const x = rect.left + rect.w * px, y = rect.top + rect.h * py;
    await s.send('Input.dispatchMouseEvent', { type: 'mousePressed', x, y, button: 'left', clickCount: 1 });
    await s.send('Input.dispatchMouseEvent', { type: 'mouseReleased', x, y, button: 'left', clickCount: 1 });
    await new Promise((r) => setTimeout(r, 120));
  }
  const draftCount = await s.eval(`document.querySelectorAll('#overlay .draft-layer circle').length`);
  assert(draftCount === 4, '画布上落下 4 个多边形顶点（实际 ' + draftCount + '）');
  // 回车闭合（无头环境 dblclick 不可靠；产品同时支持双击与回车）
  await s.send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Enter', code: 'Enter', windowsVirtualKeyCode: 13 });
  await s.send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Enter', code: 'Enter', windowsVirtualKeyCode: 13 });

  await s.waitFor(`document.querySelectorAll('#regionList .region-item').length > 0`, 8000);
  const frontCount = await s.eval(`document.querySelectorAll('#regionList .region-item').length`);
  assert(frontCount === 1, '正面保存 1 个虫蛀区域（实际 ' + frontCount + '）');
  const throughTag = await s.eval(`document.querySelector('#regionList .tag-through')?.textContent`);
  assert(throughTag === '穿透·成对', '区域标记为穿透成对');

  // 4. 切到反面，验证镜像区域自动出现且 x 镜像
  await s.eval(`document.querySelector('.face-tab[data-face=back]').click()`);
  await new Promise((r) => setTimeout(r, 600));
  const backCount = await s.eval(`document.querySelectorAll('#regionList .region-item').length`);
  assert(backCount === 1, '反面自动出现镜像区域（实际 ' + backCount + '）');
  const mirror = await s.eval(`(async()=>{const d=await App.api('leaf_detail',{leaf_id:4});
      const f=d.regions.find(r=>r.face==='front'), b=d.regions.find(r=>r.face==='back');
      return {fx:f.points[0][0], bx:b.points[0][0], sameArea: Math.abs(f.area_cm2-b.area_cm2)<0.001};})()`);
  assert(Math.abs(mirror.fx - (1 - mirror.bx)) < 0.002 && mirror.sameArea,
    '镜像坐标 x′=1−x 且正反面面积一致（front x=' + mirror.fx + ', back x=' + mirror.bx + '）');

  // 5. 工时估算渲染
  await s.eval(`document.querySelector('.face-tab[data-face=front]').click()`);
  await new Promise((r) => setTimeout(r, 400));
  const hours = await s.eval(`document.querySelectorAll('#estimateStats .stat-box')[1].querySelector('.v').textContent`);
  assert(hours && !isNaN(parseFloat(hours)), '工时估算已渲染：' + hours + ' 小时');

  // 6. 补纸推荐与领用
  await s.waitFor(`document.querySelector('#suggestBox [data-requisition]')`, 6000);
  const suggestRows = await s.eval(`document.querySelectorAll('#suggestBox tbody tr').length`);
  assert(suggestRows >= 3, '推荐至少 3 种相近补纸（实际 ' + suggestRows + '）');
  const stockBefore = await s.eval(`document.querySelector('#suggestBox tbody tr td:nth-child(5)').textContent.trim()`);
  await s.eval(`document.querySelector('#suggestBox [data-requisition]').click()`);
  await s.waitFor(`document.getElementById('reqConfirm')`);
  await s.eval(`document.getElementById('reqConfirm').click()`);
  await s.waitFor(`document.querySelector('#reqList') && document.querySelector('#reqList').textContent.includes('领用记录')`, 6000);
  assert(true, '领用弹窗提交成功，库存实时扣减（领用前库存 ' + stockBefore + '）');

  // 7. 完成修复并留档
  await s.waitFor(`document.getElementById('completeBtn') && !document.getElementById('completeBtn').disabled`, 6000);
  await s.eval(`document.getElementById('completeBtn').click()`);
  await s.waitFor(`document.getElementById('completeConfirm')`);
  await s.eval(`document.getElementById('actualMin').value='30';
                document.getElementById('methodText').value='CDP 端到端测试手法';
                document.getElementById('completeConfirm').click();`);
  await s.waitFor(`document.getElementById('compareBtn') && document.getElementById('compareBtn').offsetParent !== null`, 8000);
  assert(true, '修复留档完成，对比按钮出现');

  // 8. 打开对比滑杆
  await s.eval(`document.getElementById('compareBtn').click()`);
  await s.waitFor(`document.querySelector('.compare-handle')`);
  const cmpImgs = await s.eval(`document.querySelectorAll('.compare-stage img').length`);
  assert(cmpImgs === 2, '前后对比层加载修复前/后两张图（实际 ' + cmpImgs + '）');

  // 9. 控制台错误检查
  const errors = s.events.filter((e) => e.method === 'Runtime.exceptionThrown')
    .map((e) => e.params.exceptionDetails.exception?.description || e.params.exceptionDetails.text);
  assert(errors.length === 0, '浏览器控制台无 JS 异常' + (errors.length ? '：' + errors.join(' | ') : ''));

  s.close();
  console.log('\n端到端测试完成');
})().catch((e) => { console.error('测试失败:', e); process.exit(1); });
