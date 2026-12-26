import {readFile, writeFile} from 'node:fs/promises';
import {Browser} from './browser-client.mjs';
import {receiveCustomer} from './browser-affa-helpers.mjs';

const fixture = JSON.parse(await readFile('artifacts/browser-fixture.json', 'utf8'));
const b = new Browser(process.env.ISCP_BASE_URL || 'http://127.0.0.1:8010', 9338);
const checks = [];
async function assert(expression, label) {
  if (!await b.eval(expression)) throw new Error(label);
  checks.push(label);
}
async function capture(label, url) {
  await b.go(url);
  for (const [width, height] of [[1366, 768], [1920, 1080], [390, 844]]) {
    await b.call('Emulation.setDeviceMetricsOverride', {width, height, deviceScaleFactor: 1, mobile: width < 600});
    await assert('document.documentElement.scrollWidth <= innerWidth + 1', label + ': tanpa luapan halaman pada ' + width);
    await b.screenshot('affa-' + label + '-' + width);
  }
  await b.call('Emulation.setDeviceMetricsOverride', {width: 1366, height: 768, deviceScaleFactor: 1, mobile: false});
}
try {
  await b.start();
  await b.login('admin');
  await capture('impor', '/katalog/impor');
  await b.submit('/katalog/impor', {confirm: true});
  await assert('document.body.innerText.includes("0 produk baru")', 'Impor ulang lewat browser tidak menggandakan produk');
  await b.go('/master/products?q=Tb%201%20Batik');
  const itemPath = await b.eval('new URL(document.querySelector(\'a[href$="/ubah"]\').href).pathname');
  const itemId = itemPath.split('/').at(-2);
  await b.login('sales');
  await capture('katalog', '/penjualan/katalog?q=Tb%201');
  await assert('[...document.images].some(img=>img.classList.contains("product-photo") && img.complete && img.naturalWidth>0)', 'Foto katalog lokal berhasil ditampilkan');
  await b.login('assistant');
  await b.go('/pengaturan-harga');
  await b.submit('/pengaturan-harga', {item_id: itemId, price: 1000, reason: 'SIMULASI pengesahan harga untuk uji katalog asli.'});
  await b.login('warehouse');
  await b.go('/gudang/persediaan/' + itemId);
  await b.submit('/gudang/persediaan/' + itemId + '/adjust', {counted: 100, reason: 'SIMULASI hasil hitung fisik seratus pcs untuk pengujian.'});
  await b.login('sales');
  await b.go('/penjualan/pesanan/buat');
  await b.fill('/penjualan/pesanan', {type: 'ready', customer_id: fixture.customer_id, title: 'AFFA Tb 1 Batik 40 pcs',
    due_date: fixture.due_date, delivery_method: 'pickup', address: 'Alamat simulasi'});
  await b.submit('/penjualan/pesanan', {'lines[0][item_id]': itemId, 'lines[0][quantity]': 40});
  const orderPath = await b.eval('location.pathname');
  await b.submit(orderPath + '/payment', {amount: 40000, method: 'cash', reference: 'AFFA-CATALOG-PAY', notes: 'Dana simulasi diterima.'}, 'confirm_order');
  const orderId = orderPath.split('/').at(-1);
  await assert(`(async()=>{const r=await fetch('/dokumen/pickup/${orderId}?pdf=1');const bytes=new Uint8Array(await r.arrayBuffer());return r.ok && r.headers.get('content-type').includes('application/pdf') && String.fromCharCode(...bytes.slice(0,5))==='%PDF-';})()`, 'PDF otorisasi pengambilan terbuka di browser');
  await b.login('clerk');
  await b.go(orderPath);
  await b.submit('/gudang/pengeluaran/' + orderId, {recipient: 'Penerima simulasi', 'lines[0][quantity]': 25});
  await assert('document.querySelector(".detail-title").innerText.includes("Menunggu bukti pengambilan")', 'Barang keluar belum dianggap selesai tanpa bukti');
  await capture('pengambilan', orderPath);
  await receiveCustomer(b, fixture, orderPath);
  await assert('!document.querySelector(".detail-title").innerText.includes("Selesai")', 'Penerimaan parsial belum menyelesaikan pesanan');
  await b.login('clerk');
  await b.go(orderPath);
  await b.submit('/gudang/pengeluaran/' + orderId, {recipient: 'Penerima simulasi', 'lines[0][quantity]': 15});
  await receiveCustomer(b, fixture, orderPath);
  await assert('document.querySelector(".detail-title").innerText.includes("Selesai")', 'Empat puluh pcs selesai setelah dua penyerahan dan dua bukti');
  await b.login('production');
  await capture('jadwal', '/jadwal-produksi');
  await b.login('operator');
  await capture('penerimaan-bahan', '/serah-terima-bahan');
  await b.go('/produksi?status=open');
  const paths = await b.eval('[...document.querySelectorAll(".work-card a.document-link")].map(a=>new URL(a.href).pathname)');
  let dailyRecorded = false;
  for (const path of paths) {
    await b.go(path);
    const form = await b.eval(`(()=>{const f=document.querySelector('form[action$="/daily"]');return f?{action:new URL(f.action).pathname,start:f.elements.started_at.min,end:f.elements.finished_at.max}:null;})()`);
    if (form) {
      await b.submit(form.action, {target: 20, quantity: 0, started_at: form.start, finished_at: form.end,
        notes: 'SIMULASI target belum tercapai; menunggu hasil rework dan tindak lanjut.'});
      await capture('log-harian', path);
      dailyRecorded = true;
      break;
    }
  }
  if (!dailyRecorded) throw new Error('Fixture tidak menyediakan tahap aktif untuk uji log harian');
  checks.push('Log harian nol hasil, kendala dan tindak lanjut tersimpan melalui UI');
  if (b.errors.length) throw new Error(b.errors.join('\n'));
  await writeFile('artifacts/browser-affa-result.json', JSON.stringify({passed: true, browser: process.env.CHROME_PATH || 'Chrome', checks,
    item_id: Number(itemId), order_id: Number(orderId), errors: b.errors}, null, 2));
  console.log(JSON.stringify({passed: true, checks: checks.length, item_id: itemId, order_id: orderId}));
} catch (error) {
  await b.screenshot('affa-failure').catch(()=>{});
  await writeFile('artifacts/browser-affa-result.json', JSON.stringify({passed: false, checks, error: error.message, errors: b.errors}, null, 2));
  console.error(error);
  process.exitCode = 1;
} finally {
  await b.stop();
}
