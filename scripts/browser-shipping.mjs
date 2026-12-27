import {readFile,writeFile} from 'node:fs/promises';
import {Browser} from './browser-client.mjs';

const fixture = JSON.parse(await readFile('artifacts/browser-fixture.json', 'utf8'));
const browser = new Browser(process.env.BROWSER_BASE_URL || 'http://127.0.0.1:8010', 9337);
const create = '/penjualan/pesanan';
const checks = [];
const deliveryMethod = process.env.BROWSER_SHIPPING_METHOD || 'delivery';
if (!['delivery','expedition'].includes(deliveryMethod)) throw new Error('Metode uji tidak valid');

try {
  await browser.start();
  await browser.login('sales');
  await browser.go(create+'/buat');
  await browser.until(`[...document.querySelector('[name=delivery_method]').options].map(option => option.value).join(',') === 'pickup,delivery,expedition'`);
  const product = await browser.eval('(() => { const options = document.querySelector("[data-order-type=ready] select").options; return [...options].filter(option => Number(option.dataset.stock) >= 2).map(option=>({id:Number(option.value),price:Number(option.dataset.price)})); })()');
  const selected = product.find(row => row.id !== fixture.product_id);
  if (!selected) throw new Error('Produk uji pengiriman terpisah belum tersedia.');
  const fee = 20000;
  const total = selected.price*2 + fee;
  await browser.fill(create, {type:'ready',customer_id:fixture.customer_id,title:'E2E Pengiriman '+deliveryMethod,
    due_date:fixture.due_date,delivery_method:deliveryMethod,address:'Alamat tujuan simulasi',
    'lines[0][item_id]':selected.id,'lines[0][quantity]':2,ongkos_kirim:fee});
  await browser.until('Number(document.querySelector("[data-total]").textContent.replace(/[^0-9]/g,"")) === '+total);

  for (const [width,height,mobile] of [[1366,768,false],[390,844,true]]) {
    await browser.call('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile});
    if (await browser.eval('document.documentElement.scrollWidth > innerWidth')) throw new Error('Formulir melebar pada '+width);
    await browser.screenshot('shipping-order-'+width);
    checks.push('Formulir '+deliveryMethod+' '+width+' px dan ringkasan ongkir sesuai.');
  }
  await browser.submit(create);
  const order = await browser.eval('location.pathname');
  const number = await browser.eval('document.querySelector("h1").textContent.trim()');
  await browser.submit(order+'/payment',{amount:total,method:'cash',reference:'E2E-SHIPPING-CASH'},'confirm_order');

  await browser.login('clerk');
  await browser.go('/gudang/pekerjaan?group=out&q='+encodeURIComponent(number));
  await browser.until('document.querySelector("#pengiriman tbody a.document-link")?.pathname === '+JSON.stringify(order));
  await browser.go(order);
  const dispatch = '/gudang/pengeluaran/'+order.split('/').at(-1);
  await browser.fill(dispatch, {recipient:'Penerima simulasi','lines[0][quantity]':1});
  const printed = await browser.eval(`(async () => {
    const form = [...document.forms].find(form => new URL(form.action).pathname === ${JSON.stringify(dispatch)});
    const preview = await fetch(form.querySelector('[data-print-preview]').formAction, {method:'POST', body:new FormData(form)});
    const previewPage = new DOMParser().parseFromString(await preview.text(), 'text/html');
    return {ok:preview.ok, number:previewPage.querySelector('.doc-number')?.textContent.trim(),
      signatures:[...previewPage.querySelectorAll('.delivery-signatures td strong')].map(label => label.textContent.trim())};
  })()`);
  if (!printed.ok || !printed.number || printed.signatures.length !== (deliveryMethod === 'delivery' ? 3 : 2)) {
    throw new Error('Format surat jalan tidak sesuai: '+JSON.stringify(printed));
  }
  for (const sequence of [1,2]) {
    await browser.submit(dispatch,{recipient:'Penerima simulasi',...(deliveryMethod === 'expedition' ? {nama_ekspedisi:'Ekspedisi Simulasi'} : {}),'lines[0][quantity]':1,reference:'SJ-E2E-'+sequence});
  }
  await browser.until('document.querySelector("#retur-pelanggan").textContent.includes('+JSON.stringify(printed.number)+')');
  checks.push('Surat jalan dapat dicetak sebelum barang keluar dan nomornya sama setelah dikonfirmasi.');
  await browser.until('document.querySelector(".detail-title .badge").textContent.includes("Dikirim")');
  if (await browser.eval('[...document.forms].some(form=>new URL(form.action).pathname.endsWith("/diterima"))')) throw new Error('Gudang dapat membuka konfirmasi pelanggan.');
  await browser.login('sales');
  await browser.go('/penjualan/pesanan?penerimaan=menunggu&q='+encodeURIComponent(number));
  await browser.until('document.querySelector(".sales-order-table a.document-link")?.pathname === '+JSON.stringify(order));
  await browser.eval('document.querySelector(".sales-order-table a.document-link").click()');
  await browser.until('location.pathname === '+JSON.stringify(order));
  await browser.until('document.querySelector(".back-link").href.includes("penerimaan=menunggu")');
  await browser.until('[...document.forms].filter(form=>new URL(form.action).pathname.endsWith("/diterima")).length === 2');
  const receipts = await browser.eval('[...document.forms].filter(form=>new URL(form.action).pathname.endsWith("/diterima")).map(form=>new URL(form.action).pathname)');
  if (receipts.length !== 2) throw new Error('Dua surat jalan belum siap dikonfirmasi.');
  await browser.screenshot('shipping-in-transit');
  await browser.eval('document.querySelector("[data-dialog-open^=terima-]").click()');
  await browser.until('document.querySelector("dialog[open] .receipt-summary")?.textContent.includes("1 pcs") && document.querySelector("dialog[open] [name=diterima_oleh]").value === "Penerima simulasi"');
  await browser.until(`(() => {
    const dialog = document.querySelector('dialog[open]');
    const confirm = dialog.querySelector('.dialog-actions .btn-primary');
    return confirm.getBoundingClientRect().bottom <= dialog.getBoundingClientRect().bottom;
  })()`);
  await browser.screenshot('shipping-receipt-dialog');
  await browser.eval('document.querySelector("dialog[open]").close()');
  await browser.file('form[action*="'+receipts[0]+'"] input[name=bukti_penerimaan]',fixture.proof);
  await browser.submit(receipts[0],{diterima_oleh:'Penerima aktual pertama',catatan_penerimaan:'Konfirmasi pelanggan.'});
  await browser.until('document.querySelector(".detail-title .badge").textContent.includes("Dikirim")');
  await browser.file('form[action*="'+receipts[1]+'"] input[name=bukti_penerimaan]',fixture.proof);
  await browser.submit(receipts[1],{diterima_oleh:'Penerima aktual kedua',catatan_penerimaan:'Konfirmasi pelanggan.'});
  await browser.until('document.querySelector(".detail-title .badge").textContent.includes("Selesai")');
  checks.push('Dua surat jalan diterbitkan. Pesanan baru selesai setelah kedua penerimaan dicatat.');

  if (browser.errors.length) throw new Error(browser.errors.join('\n'));
  await writeFile(`artifacts/browser-shipping-${deliveryMethod}.json`, JSON.stringify({passed:true,checks,order,total,fee,itemId:selected.id},null,2));
  console.log(checks.join('\n'));
} finally {
  await browser.stop();
}
