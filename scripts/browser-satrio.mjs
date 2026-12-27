import { strict as assert } from 'node:assert';
import { spawn } from 'node:child_process';
import { mkdir, mkdtemp, readFile } from 'node:fs/promises';
import path from 'node:path';
import { Browser } from './browser-client.mjs';

class PipeBrowser extends Browser {
  async start() {
    await mkdir('artifacts', {recursive: true});
    const profile = await mkdtemp(path.resolve('artifacts/satrio-browser-'));
    const executable = process.env.CHROME_PATH || 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    this.process = spawn(executable, ['--headless', '--disable-gpu', '--no-first-run', '--no-default-browser-check',
      '--remote-debugging-pipe', '--user-data-dir=' + profile, 'about:blank'],
    {windowsHide: true, stdio: ['ignore', 'ignore', 'ignore', 'pipe', 'pipe']});
    this.process.stdio[4].setEncoding('utf8');
    let buffered = '';
    this.process.stdio[4].on('data', chunk => {
      buffered += chunk;
      let end = buffered.indexOf('\0');
      while (end !== -1) {
        this.handle(JSON.parse(buffered.slice(0, end)));
        buffered = buffered.slice(end + 1);
        end = buffered.indexOf('\0');
      }
    });
    const {targetId} = await this.call('Target.createTarget', {url: 'about:blank'});
    const {sessionId} = await this.call('Target.attachToTarget', {targetId, flatten: true});
    this.pageSession = sessionId;
    await this.call('Page.enable');
    await this.call('Runtime.enable');
    await this.call('Network.enable');
    await this.go('/__iscp-test');
    assert.equal(await this.eval('document.body.textContent.trim()'), 'ISCP_AUTOMATED_TEST');
  }

  handle(message) {
    const pending = this.pending.get(message.id);
    if (pending) {
      clearTimeout(pending.timer);
      this.pending.delete(message.id);
      if (message.error) pending.reject(new Error(message.error.message));
      else pending.resolve(message.result);
    }
    if (message.method === 'Page.frameNavigated' && !message.params.frame.parentId) this.navigations++;
    if (message.method === 'Runtime.exceptionThrown') this.errors.push(message.params.exceptionDetails.text);
    if (message.method === 'Network.responseReceived' && message.params.response.status >= 500) {
      this.errors.push(String(message.params.response.status) + ' ' + message.params.response.url);
    }
  }

  call(method, params = {}) {
    return new Promise((resolve, reject) => {
      const id = ++this.seq;
      const timer = setTimeout(() => {
        this.pending.delete(id);
        reject(new Error('Tidak ada respons CDP untuk ' + method));
      }, 10000);
      this.pending.set(id, {resolve, reject, timer});
      const sessionId = method.startsWith('Browser.') || method.startsWith('Target.') ? undefined : this.pageSession;
      this.process.stdio[3].write(JSON.stringify({id, method, params, sessionId}) + '\0');
    });
  }

  async stop() {
    this.process?.kill();
  }
}

const base = process.env.BROWSER_BASE_URL || 'http://127.0.0.1:8068';
const fixture = JSON.parse(await readFile('artifacts/browser-fixture.json', 'utf8'));
const sales = new PipeBrowser(base);
const production = new PipeBrowser(base);
const screens = [[1366, 768, 16], [390, 844, 18], [320, 844, 22]];

async function viewport(browser, width, height, size, url) {
  await browser.call('Emulation.setDeviceMetricsOverride', {width, height, deviceScaleFactor: 1, mobile: false});
  await browser.eval("localStorage.setItem('iscp.reading-size', " + size + ')');
  await browser.go(url);
  assert.equal(await browser.eval("document.documentElement.style.getPropertyValue('--reading-size')"), size + 'px');
  assert.ok(await browser.eval('document.documentElement.scrollWidth <= innerWidth + 2'), 'Halaman melampaui lebar ' + width);
}

try {
  await sales.start();
  await production.start();
  await sales.login('sales');
  await production.login('production');
  for (const [width, height, size] of screens) {
    await viewport(sales, width, height, size, '/penjualan/pesanan/buat');
    assert.equal(await sales.eval("!!document.querySelector('a[href$=\"/jadwal-produksi\"]')"), false);
  }
  await sales.fill('/penjualan/pesanan', {type: 'custom', produk_acuan_id: fixture.product_id});
  assert.equal(await sales.eval("document.querySelector('[name=\"specification[grammage]\"]').value"), '150');
  await sales.fill('/penjualan/pesanan', {type: 'ready'});
  assert.ok(await sales.eval("document.querySelector('[name=\"specification[grammage]\"]').disabled"));
  await sales.submit('/penjualan/pesanan', {type: 'custom', customer_id: fixture.customer_id,
    produk_acuan_id: fixture.product_id, title: 'SATRIO UJI BROWSER', quantity: 200, unit_price: 5500, due_date: fixture.due_date});
  const orderPath = await sales.eval('location.pathname');
  const orderNumber = await sales.eval('document.querySelector("main h1").textContent.trim()');
  const getConfirm = '() => Array.from(document.querySelectorAll("tr")).find(row => row.innerText.includes('
    + JSON.stringify(orderNumber) + '))?.querySelector(\'button[value="confirm"]\')';
  assert.match(orderPath, /^\/penjualan\/pesanan\/\d+$/);
  assert.ok(await sales.eval("document.body.innerText.includes('Menunggu konfirmasi Kepala Produksi')"));

  for (const [width, height, size] of screens) {
    await viewport(production, width, height, size, '/jadwal-produksi?status=tentative');
    const layout = await production.eval('(() => {const button = (' + getConfirm
      + ')(); return {height: button?.offsetHeight, width: button?.offsetWidth, cell: button?.closest("td").clientWidth};})()');
    assert.ok(layout.height >= 44, 'Tombol konfirmasi kurang dari 44 px');
    assert.ok(layout.width < layout.cell, 'Tombol konfirmasi memenuhi kolom');
    console.log(width + '×' + height + ', huruf ' + size + ' px, tombol ' + layout.width + '×' + layout.height + ' px');
  }

  await production.call('Page.bringToFront');
  await production.eval('(' + getConfirm + ')().focus()');
  assert.ok(await production.eval("document.activeElement.matches('button[value=\"confirm\"]')"));
  assert.equal(await production.eval('document.activeElement.tabIndex'), 0);
  await production.eval('(() => {const button = (' + getConfirm + ')(); button.form.requestSubmit(button);})()');
  await production.until("document.body.innerText.includes('Keputusan jadwal tercatat')");
  await sales.go(orderPath);
  assert.ok(await sales.eval("!document.body.innerText.includes('Menunggu konfirmasi Kepala Produksi')"));
  assert.deepEqual([...sales.errors, ...production.errors], []);
  console.log('Dua sesi browser, pilihan master, akses Penjualan, fokus tombol, dan konfirmasi jadwal lulus.');
} finally {
  await sales.stop();
  await production.stop();
}
