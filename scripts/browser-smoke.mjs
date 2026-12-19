import {spawn} from 'node:child_process';
import {mkdir,mkdtemp,writeFile} from 'node:fs/promises';
import path from 'node:path';

// Native Chrome DevTools protocol: no npm packages, extensions, or remote services.
const base=process.env.BROWSER_BASE_URL || 'http://127.0.0.1:8000';
const output=path.resolve('artifacts'); await mkdir(output,{recursive:true});
const profile=await mkdtemp(path.join(output,'chrome-smoke-'));
const chrome=spawn(process.env.CHROME_PATH || 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',[
  '--headless','--disable-gpu','--no-first-run','--no-default-browser-check','--remote-debugging-port=9333',
  '--user-data-dir='+profile,'about:blank'
],{windowsHide:true,stdio:'ignore'});
const delay=ms=>new Promise(r=>setTimeout(r,ms));
let ws;const pending=new Map();let seq=0;const errors=[];const checks=[];
async function cdp(method,params={}) { return new Promise((resolve,reject)=>{const id=++seq;const timeout=setTimeout(()=>{pending.delete(id);reject(new Error('Timeout: '+method));},15000);pending.set(id,{resolve,reject,timeout});ws.send(JSON.stringify({id,method,params}));}); }
async function evaluate(expression){const r=await cdp('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(r.exceptionDetails)throw new Error(r.exceptionDetails.text+': '+r.exceptionDetails.exception?.description);return r.result.value;}
async function waitFor(expression){for(let i=0;i<100;i++){if(await evaluate(expression))return;await delay(100);}throw new Error('Condition timed out: '+expression);}
async function go(url){await cdp('Page.navigate',{url:base+url});await delay(250);await waitFor('document.readyState === "complete"');}
async function screenshot(name){const r=await cdp('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});await writeFile(path.join(output,name+'.png'),Buffer.from(r.data,'base64'));}
async function login(role){await go('/login');if(!await evaluate('!!document.querySelector("[name=email]")')){await evaluate(`document.querySelector('form[action$="/logout"]').requestSubmit()`);await delay(300);await go('/login');}
await evaluate(`document.querySelector('[name=email]').value=${JSON.stringify(role+'@paperbag.test')};document.querySelector('[name=password]').value='PaperbagDemo!2026';document.querySelector('form').requestSubmit();`);
await waitFor(`!!document.querySelector('form[action$="/logout"]')`);
}
try {
  let targets;
  for(let i=0;i<100;i++){try{targets=await(await fetch('http://127.0.0.1:9333/json')).json();break;}catch{await delay(100);}}
  if(!targets)throw new Error('Chrome DevTools unavailable');
  ws=new WebSocket(targets.find(t=>t.type==='page').webSocketDebuggerUrl);await new Promise((r,j)=>{ws.addEventListener('open',r,{once:true});ws.addEventListener('error',j,{once:true});});
  ws.addEventListener('message',event=>{const data=JSON.parse(event.data);if(data.id){const p=pending.get(data.id);if(p){clearTimeout(p.timeout);pending.delete(data.id);data.error?p.reject(new Error(data.error.message)):p.resolve(data.result);}}else if(data.method==='Runtime.exceptionThrown')errors.push(data.params.exceptionDetails.exception?.description || data.params.exceptionDetails.text);else if(data.method==='Network.responseReceived'&&data.params.response.status>=500)errors.push(data.params.response.status+' '+data.params.response.url);});
  await cdp('Page.enable');await cdp('Runtime.enable');await cdp('Network.enable');await cdp('Emulation.setDeviceMetricsOverride',{width:1440,height:1100,deviceScaleFactor:1,mobile:false});
  await cdp('Network.clearBrowserCookies');await cdp('Network.setCacheDisabled',{cacheDisabled:true});
  await go('/login');await screenshot('login-desktop');
  for(const role of ['sales','leader','assistant','production','operator','qc','warehouse','clerk','admin']){
    await login(role);checks.push({role,page:'dashboard',title:await evaluate('document.title')});
    if(role==='sales'){await screenshot('dashboard-desktop');for(const [url,name]of [['/penjualan/pesanan','orders-desktop'],['/penjualan/katalog','catalog-desktop'],['/penjualan/pesanan/buat','order-form-desktop']]){await go(url);if(url.endsWith('/buat')&&!await evaluate('document.querySelectorAll("form[data-order-form] input[name=type]").length === 2'))throw new Error('Order form is incomplete');await screenshot(name);checks.push({role,page:url,overflow:await evaluate('document.documentElement.scrollWidth > innerWidth')});}
    }
    if(role==='production'){await go('/produksi');await screenshot('production-desktop');}
    if(role==='leader'){
      for(const [url,name]of [['/laporan?print=1','laporan-demo'],['/laporan?module=procurement&print=1','pengadaan-demo']]){await go(url);const pdf=await cdp('Page.printToPDF',{printBackground:true,preferCSSPageSize:true});await writeFile(path.join(output,name+'.pdf'),Buffer.from(pdf.data,'base64'));checks.push({role,page:url,pdf:true});}
    }
    if(role==='assistant'){await go('/penjualan/pembayaran');await screenshot('assistant-payments');await go('/pengaturan-harga');await screenshot('assistant-pricing');}
    if(role==='qc'){await go('/produksi/qc');await screenshot('quality-desktop');}
    if(role==='warehouse'){await go('/gudang/persediaan');await screenshot('inventory-desktop');await go('/gudang/pengadaan');await screenshot('purchases-desktop');}
    await cdp('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true});await go('/');
    checks.push({role,page:'mobile',overflow:await evaluate('document.documentElement.scrollWidth > innerWidth')});
    await evaluate('document.querySelector("[data-sidebar-toggle]").click()');
    if(!await evaluate('document.body.classList.contains("sidebar-open")'))throw new Error('Mobile menu did not open for '+role);
    await cdp('Emulation.setDeviceMetricsOverride',{width:1440,height:1100,deviceScaleFactor:1,mobile:false});
  }
  await writeFile(path.join(output,'browser-smoke.json'),JSON.stringify({checks,errors},null,2));
  console.log(JSON.stringify({checks:checks.length,errors,overflow:checks.filter(c=>c.overflow)},null,2));
  if(errors.length||checks.some(check=>check.overflow))process.exitCode=1;
}finally{if(ws){await cdp('Browser.close').catch(()=>{});ws.close();}chrome.kill();}
