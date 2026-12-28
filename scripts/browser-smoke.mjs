import { spawn } from 'node:child_process';
import { mkdir, mkdtemp, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';

// Native Chrome DevTools protocol: no npm packages, extensions, or remote services.
const base = process.env.BROWSER_BASE_URL || 'http://127.0.0.1:8000';
const stockFixture = process.env.BROWSER_STOCK_FIXTURE
  ? JSON.parse(await readFile('artifacts/browser-fixture.json', 'utf8')) : null;
const output = path.resolve('artifacts'); await mkdir(output, { recursive: true });
const profile = await mkdtemp(path.join(output, 'chrome-smoke-'));
const chrome = spawn(process.env.CHROME_PATH || 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe', [
  '--headless', '--disable-gpu', '--no-first-run', '--no-default-browser-check', '--remote-debugging-port=9333',
  '--user-data-dir=' + profile, 'about:blank'
], { windowsHide: true, stdio: 'ignore' });
const delay = ms => new Promise(r => setTimeout(r, ms));
let ws; const pending = new Map(); let seq = 0; const errors = []; const checks = [];
async function cdp(method, params = {}) { return new Promise((resolve, reject) => { const id = ++seq; const timeout = setTimeout(() => { pending.delete(id); reject(new Error('Timeout: ' + method)); }, 15000); pending.set(id, { resolve, reject, timeout }); ws.send(JSON.stringify({ id, method, params })); }); }
async function evaluate(expression) { const r = await cdp('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true }); if (r.exceptionDetails) throw new Error(r.exceptionDetails.text + ': ' + r.exceptionDetails.exception?.description); return r.result.value; }
async function waitFor(expression) { for (let i = 0; i < 100; i++) { if (await evaluate(expression)) return; await delay(100); } throw new Error('Condition timed out: ' + expression); }
async function go(url) { await cdp('Page.navigate', { url: base + url }); await delay(250); await waitFor('document.readyState === "complete"'); }
async function screenshot(name) { const r = await cdp('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false }); await writeFile(path.join(output, name + '.png'), Buffer.from(r.data, 'base64')); }
async function checkPage(url, role, width, expected, name) {
  await go(url);
  await waitFor('document.body.innerText.includes(' + JSON.stringify(expected) + ')');
  checks.push({ role, page: url, width, overflow: await evaluate('document.documentElement.scrollWidth > innerWidth') });
  await screenshot(name);
}
async function checkSalesDetails(role) {
  await go('/penjualan/pesanan?status=draft');
  const order = await evaluate('document.querySelector(".sales-order-table .document-link")?.pathname');
  if (!order) throw new Error('No draft available for payment layout check');
  for (const [width, height, mobile] of [[1366, 768, false], [1920, 1080, false], [768, 1024, false], [390, 844, true]]) {
    await cdp('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile });
    await checkPage('/penjualan/pesanan', role, width, 'Pesanan', 'orders-final-' + width);
    const tableOverflow = await evaluate('(() => { const area=document.querySelector(".sales-order-table").parentElement; return area.scrollWidth > area.clientWidth+1; })()');
    if (width === 1366 && tableOverflow) throw new Error('Sales table still scrolls at 1366px');
    await checkPage(order, role, width, 'Catat pembayaran', 'order-detail-' + width);
    const clipped = await evaluate('(() => { const actions=document.querySelector("#catat-pembayaran .dialog-actions"); if (!actions) return true; document.querySelector("[data-dialog-open=catat-pembayaran]").click(); actions.scrollIntoView({block:"center"}); const box=actions.getBoundingClientRect(); return [...actions.children].some(button=>button.getBoundingClientRect().right > box.right+1 || button.scrollWidth > button.clientWidth+1); })()');
    if (clipped) throw new Error('Payment action is clipped at ' + width + 'px');
    await screenshot('order-payment-' + width);
  }
  await cdp('Emulation.setDeviceMetricsOverride', { width: 1366, height: 768, deviceScaleFactor: 1, mobile: false });
}
async function checkCatalogPdf(role) {
  await go('/penjualan/katalog');
  await evaluate('document.querySelector(\'a[href="#katalog-pdf"]\').click()');
  if (!await evaluate('document.querySelector("[data-catalog-export]").open')) throw new Error('Catalog export options did not open');
  const pick = await evaluate('(() => { const item=document.querySelector("#catalog-ids option"); return {id:item.value,code:item.textContent.trim().split(" · ")[0]}; })()');
  for (const [scope, query] of [['all', ''], ['filtered', '&q=' + encodeURIComponent(pick.code)], ['selected', '&ids%5B%5D=' + pick.id]]) {
    const url = '/penjualan/katalog/pdf?scope=' + scope + query;
    const file = await evaluate('(async () => { const response=await fetch(' + JSON.stringify(url) + '); if (!response.ok) throw new Error("Catalog export: "+response.status); const bytes=await response.blob(); return {name:response.headers.get("Content-Disposition"), type:bytes.type, data:await new Promise(resolve=>{const reader=new FileReader(); reader.onload=()=>resolve(reader.result.split(",")[1]); reader.readAsDataURL(bytes);})}; })()');
    const bytes = Buffer.from(file.data, 'base64');
    if (file.type !== 'application/pdf' || !file.name.includes('Katalog_Produk_Paperbag_Abadi_') || bytes.subarray(0, 5).toString() !== '%PDF-') throw new Error('Invalid catalog attachment ' + scope);
    await writeFile(path.join(output, 'catalog-' + scope + '.pdf'), bytes);
    checks.push({ role, page: url, pdf: true });
  }
}
async function checkFilters(url, role) {
  await go(url);
  await waitFor(`location.pathname === ${JSON.stringify(new URL(url, base).pathname)} && !!document.querySelector('.filters')`);
  const layout = await evaluate(`(() => {
    const filters = document.querySelector('.filters');
    const controls = [...filters.querySelectorAll('.search-input, select, input[type=date], .filter-actions button')];
    const sizes = controls.map(el => el.getBoundingClientRect());
    return {overflow: document.documentElement.scrollWidth > innerWidth,
      misaligned: sizes.length < 2 || sizes.some(rect => Math.abs(rect.height - sizes[0].height) > 1 || rect.right > innerWidth)};
  })()`);
  checks.push({ role, page: url, ...layout });
}
async function login(role) {
  await go('/login'); if (!await evaluate('!!document.querySelector("[name=email]")')) { await evaluate(`document.querySelector('form[action$="/logout"]').requestSubmit()`); await delay(300); await go('/login'); }
  await evaluate(`document.querySelector('[name=email]').value=${JSON.stringify(role + '@paperbag.test')};document.querySelector('[name=password]').value='PaperbagDemo!2026';document.querySelector('form').requestSubmit();`);
  await waitFor(`!!document.querySelector('form[action$="/logout"]')`);
}
try {
  let targets;
  for (let i = 0; i < 100; i++) { try { targets = await (await fetch('http://127.0.0.1:9333/json')).json(); break; } catch { await delay(100); } }
  if (!targets) throw new Error('Chrome DevTools unavailable');
  ws = new WebSocket(targets.find(t => t.type === 'page').webSocketDebuggerUrl); await new Promise((r, j) => { ws.addEventListener('open', r, { once: true }); ws.addEventListener('error', j, { once: true }); });
  ws.addEventListener('message', event => { const data = JSON.parse(event.data); if (data.id) { const p = pending.get(data.id); if (p) { clearTimeout(p.timeout); pending.delete(data.id); data.error ? p.reject(new Error(data.error.message)) : p.resolve(data.result); } } else if (data.method === 'Runtime.exceptionThrown') errors.push(data.params.exceptionDetails.exception?.description || data.params.exceptionDetails.text); else if (data.method === 'Network.responseReceived' && data.params.response.status >= 500) errors.push(data.params.response.status + ' ' + data.params.response.url); });
  await cdp('Page.enable'); await cdp('Runtime.enable'); await cdp('Network.enable'); await cdp('Emulation.setDeviceMetricsOverride', { width: 1366, height: 768, deviceScaleFactor: 1, mobile: false });
  await cdp('Network.clearBrowserCookies'); await cdp('Network.setCacheDisabled', { cacheDisabled: true });
  await go('/login'); await screenshot('login-desktop');
  for (const role of ['sales', 'leader', 'assistant', 'production', 'operator', 'qc', 'warehouse', 'clerk', 'admin']) {
    await login(role); checks.push({ role, page: 'dashboard', title: await evaluate('document.title') });
    if (role === 'sales') {
      await screenshot('dashboard-desktop'); for (const [url, name] of [['/penjualan/pesanan', 'orders-desktop'], ['/penjualan/katalog', 'catalog-desktop'], ['/penjualan/pesanan/buat', 'order-form-desktop']]) { await go(url); if (url.endsWith('/buat') && !await evaluate('document.querySelectorAll("form[data-order-form] input[name=type]").length === 2')) throw new Error('Order form is incomplete'); await screenshot(name); checks.push({ role, page: url, overflow: await evaluate('document.documentElement.scrollWidth > innerWidth') }); }
      for (const url of ['/penjualan/pesanan', '/penjualan/katalog', '/master/customers', '/master/products']) await checkFilters(url, role);
      const shortcut = await evaluate(`(() => {
        document.body.dispatchEvent(new KeyboardEvent('keydown',{key:'/',bubbles:true,cancelable:true}));
        return document.activeElement.matches('[data-workspace-search]');
      })()`);
      if (!shortcut) throw new Error('Workspace search shortcut did not focus the field');
    }
    if (role === 'sales' && stockFixture) {
      await checkSalesDetails(role);
      await checkCatalogPdf(role);
    }
    if (role === 'production') {
      await checkFilters('/produksi', role); await screenshot('production-desktop');
      await checkPage('/bom', role, 1366, 'Standar bahan produksi', 'bom-desktop');
      const work = await evaluate('document.querySelector(\'main a[href*="/produksi/spk/"]\')?.pathname');
      if (work) await checkPage(work, role, 1366, 'Tahap produksi', 'spk-desktop');
    }
    if (role === 'leader') {
      await checkFilters('/laporan', role);
      await checkPage('/laporan?module=inventory', role, 1366, 'Habis atau stok rendah', 'stock-report-desktop');
      for (const [url, name] of [['/laporan?print=1', 'laporan-demo'], ['/laporan?module=procurement&print=1', 'pengadaan-demo']]) { await go(url); const pdf = await cdp('Page.printToPDF', { printBackground: true, preferCSSPageSize: true }); await writeFile(path.join(output, name + '.pdf'), Buffer.from(pdf.data, 'base64')); checks.push({ role, page: url, pdf: true }); }
    }
    if (role === 'assistant') {
      await checkFilters('/penjualan/pembayaran', role); await screenshot('assistant-payments');
      await go('/penjualan/pembayaran?status=verified&q=SO');
      await waitFor(`location.search.includes('status=verified') && document.querySelector('.filters input[type=search]')?.value === 'SO'`);
      if (!await evaluate(`new URL(document.querySelector('a[aria-label="Reset filter"]').href).search === ''`)) throw new Error('Payment reset does not clear the filters');
      await go('/pengaturan-harga'); await screenshot('assistant-pricing');
    }
    if (role === 'qc') { await go('/produksi/qc'); await screenshot('quality-desktop'); }
    if (role === 'warehouse') {
      await screenshot('warehouse-desktop');
      await checkFilters('/gudang/persediaan', role); await screenshot('inventory-desktop');
      await checkFilters('/gudang/pengadaan', role); await screenshot('purchases-desktop');
      if (stockFixture) {
        const pages = [
          ['/gudang/persediaan?kind=material&filter=attention', 'Stok rendah', 'stock-attention'],
          ['/gudang/persediaan/' + stockFixture.material_id, 'Rekomendasi pembelian', 'material-plan'],
          ['/gudang/pengadaan/buat?recommendation=1&item_id=' + stockFixture.material_id, 'Saran pembelian', 'purchase-recommendation'],
        ];
        for (const [width, height, mobile] of [[1366, 768, false], [768, 1024, false], [360, 780, true], [320, 720, true], [390, 844, true]]) {
          await cdp('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile });
          for (const [url, label, name] of pages) await checkPage(url, role, width, label, name + '-' + width);
          const prefilled = await evaluate('document.querySelector(\'[name="lines[0][item_id]"]\').value === ' + JSON.stringify(String(stockFixture.material_id)) +
            ' && Number(document.querySelector(\'[name="lines[0][quantity]"]\').value) > 0' +
            ' && document.querySelector(\'[name="lines[0][unit_price]"]\').value === ""');
          if (!prefilled) throw new Error('Purchase recommendation prefill is incomplete at ' + width + 'px');
        }
      }
    }
    await cdp('Emulation.setDeviceMetricsOverride', { width: 390, height: 844, deviceScaleFactor: 1, mobile: true }); await go('/');
    checks.push({ role, page: 'mobile', overflow: await evaluate('document.documentElement.scrollWidth > innerWidth') });
    await evaluate('document.querySelector("[data-sidebar-toggle]").click()');
    if (!await evaluate('document.body.classList.contains("sidebar-open")')) throw new Error('Mobile menu did not open for ' + role);
    if (role === 'sales') {
      await cdp('Emulation.setDeviceMetricsOverride', { width: 320, height: 720, deviceScaleFactor: 1, mobile: true });
      await checkFilters('/penjualan/pesanan?status=confirmed', role);
      await evaluate('document.querySelector("[data-mobile-search]").click()');
      await waitFor(`location.pathname === '/search' && !!document.querySelector('main [data-workspace-search]')`);
    }
    if (role === 'assistant') {
      await cdp('Emulation.setDeviceMetricsOverride', { width: 320, height: 720, deviceScaleFactor: 1, mobile: true });
      await checkFilters('/penjualan/pembayaran?status=verified&q=SO', role);
      await screenshot('payments-mobile');
    }
    if (role === 'leader') await checkFilters('/laporan', role);
    await cdp('Emulation.setDeviceMetricsOverride', { width: 1366, height: 768, deviceScaleFactor: 1, mobile: false });
  }
  await writeFile(path.join(output, 'browser-smoke.json'), JSON.stringify({ checks, errors }, null, 2));
  const layoutIssues = checks.filter(check => check.overflow || check.misaligned);
  console.log(JSON.stringify({ checks: checks.length, errors, layoutIssues }, null, 2));
  if (errors.length || layoutIssues.length) process.exitCode = 1;
} finally { if (ws) { await cdp('Browser.close').catch(() => { }); ws.close(); } chrome.kill(); }
