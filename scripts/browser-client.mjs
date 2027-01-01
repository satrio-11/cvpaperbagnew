import {spawn} from 'node:child_process';
import {mkdir,mkdtemp,writeFile} from 'node:fs/promises';
import path from 'node:path';
const delay=ms=>new Promise(r=>setTimeout(r,ms));
export class Browser {
  constructor(base,port=9334){this.base=base;this.port=port;this.pending=new Map();this.seq=0;this.errors=[];this.navigations=0;}
  async start(){await mkdir('artifacts',{recursive:true});const profile=await mkdtemp(path.resolve('artifacts/chrome-e2e-'));this.process=spawn(process.env.CHROME_PATH||'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',['--headless','--disable-gpu','--no-first-run','--no-default-browser-check','--remote-debugging-port='+this.port,'--user-data-dir='+profile,'about:blank'],{windowsHide:true,stdio:'ignore'});
    let targets;for(let i=0;i<100;i++){try{targets=await(await fetch('http://127.0.0.1:'+this.port+'/json')).json();break;}catch{await delay(100);}}if(!targets)throw new Error('Chrome unavailable');
    this.ws=new WebSocket(targets.find(t=>t.type==='page').webSocketDebuggerUrl);await new Promise((r,j)=>{this.ws.addEventListener('open',r,{once:true});this.ws.addEventListener('error',j,{once:true});});
    this.ws.addEventListener('message',event=>{const d=JSON.parse(event.data);if(d.id){const p=this.pending.get(d.id);if(p){clearTimeout(p.timer);this.pending.delete(d.id);d.error?p.reject(new Error(d.error.message)):p.resolve(d.result);}}else{
      if(d.method==='Page.frameNavigated'&&!d.params.frame.parentId)this.navigations++;
      if(d.method==='Page.javascriptDialogOpening')this.call('Page.handleJavaScriptDialog',{accept:true}).catch(()=>{});
      if(d.method==='Runtime.exceptionThrown')this.errors.push(d.params.exceptionDetails.exception?.description||d.params.exceptionDetails.text);
      if(d.method==='Network.responseReceived'&&d.params.response.status>=500)this.errors.push(d.params.response.status+' '+d.params.response.url);
    }});await this.call('Page.enable');await this.call('Runtime.enable');await this.call('Network.enable');await this.call('Emulation.setDeviceMetricsOverride',{width:1440,height:1100,deviceScaleFactor:1,mobile:false});
    await this.go('/__iscp-test');
    if (!await this.eval('document.body.textContent.trim() === "ISCP_AUTOMATED_TEST"')) {
      throw new Error('Gunakan URL server dari Start-AutomatedTests.ps1 untuk pengujian yang mengubah data.');
    }
    return this;
  }
  call(method,params={}){return new Promise((resolve,reject)=>{const id=++this.seq;const timer=setTimeout(()=>{this.pending.delete(id);reject(new Error('CDP timeout '+method));},20000);this.pending.set(id,{resolve,reject,timer});this.ws.send(JSON.stringify({id,method,params}));});}
  async eval(expression){const r=await this.call('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(r.exceptionDetails)throw new Error(r.exceptionDetails.exception?.description||r.exceptionDetails.text);return r.result.value;}
  async until(expression){for(let i=0;i<150;i++){try{if(await this.eval(expression))return;}catch{}await delay(100);}throw new Error('Browser condition timed out: '+expression);}
  async go(url){const before=this.navigations;await this.call('Page.navigate',{url:url.startsWith('http')?url:this.base+url});for(let i=0;i<100&&this.navigations===before;i++)await delay(50);await this.until('document.readyState === "complete"');}
  async login(role){await this.go('/');if(await this.eval(`!!document.querySelector('form[action$="/logout"]')`))await this.submit('/logout',{},null,false);await this.go('/login');await this.submit('/login',{email:role+'@paperbag.test',password:'PaperbagDemo!2026'});await this.until(`!!document.querySelector('form[action$="/logout"]')`);}
  async fill(action,data){return this.eval(`(()=>{const f=[...document.forms].find(f=>f.getAttribute('method')?.toLowerCase() === 'post' && new URL(f.action).pathname.endsWith(${JSON.stringify(action)}));if(!f)throw new Error('Form missing: '+${JSON.stringify(action)});for(const [name,value] of Object.entries(${JSON.stringify(data)})){const field=[...f.elements].find(e=>e.name===name && (e.type!=='radio'||e.value===String(value)));if(!field)throw new Error('Field missing: '+name);if(field.type==='radio'||field.type==='checkbox')field.checked=true;else field.value=String(value);field.dispatchEvent(new Event('input',{bubbles:true}));field.dispatchEvent(new Event('change',{bubbles:true}));}for(let p=f.parentElement;p;p=p.parentElement)if(p.tagName==='DETAILS')p.open=true;else if(p.tagName==='DIALOG'&&!p.open)p.showModal();return true;})()`);}
  async attachRequiredProof(action){const find=`[...document.forms].find(f=>f.dataset.proofForm && new URL(f.action).pathname.endsWith(${JSON.stringify(action)}))`;
    if(await this.eval(`(()=>{const f=${find};const i=f?.querySelector('[data-proof-input]');const b=f?.querySelector('[data-use-sample-btn]');if(!b||!i.required||i.files.length)return false;b.click();return true;})()`))await this.until(`${find}.querySelector('[data-proof-input]').files.length===1`);}
  async submit(action,data={},button=null,assertSuccess=true){await this.fill(action,data);await this.attachRequiredProof(action);const before=this.navigations;
    await this.eval(`(()=>{const f=[...document.forms].find(f=>f.getAttribute('method')?.toLowerCase() === 'post' && new URL(f.action).pathname.endsWith(${JSON.stringify(action)}));const bad=[...f.elements].filter(e=>e.willValidate&&!e.checkValidity()).map(e=>e.name+': '+e.validationMessage);if(bad.length)throw new Error(bad.join('; '));const b=${button?`[...f.querySelectorAll('button')].find(b=>b.value===${JSON.stringify(button)})`:'f.querySelector("button[type=submit],button:not([type])")'};f.requestSubmit(b||undefined);})()`);
    for(let i=0;i<150&&this.navigations===before;i++)await delay(100);if(this.navigations===before)throw new Error('No navigation after '+action);await this.until('document.readyState === "complete"');
    const message=await this.eval('document.querySelector("[data-flash-error], .alert-error")?.innerText || ""');if(assertSuccess&&message)throw new Error(action+': '+message);return message;
  }
  async file(selector,file){const doc=await this.call('DOM.getDocument');const node=await this.call('DOM.querySelector',{nodeId:doc.root.nodeId,selector});if(!node.nodeId)throw new Error('File input missing '+selector);await this.call('DOM.setFileInputFiles',{nodeId:node.nodeId,files:[file]});}
  async screenshot(name){const r=await this.call('Page.captureScreenshot',{format:'png'});await writeFile(path.resolve('artifacts',name+'.png'),Buffer.from(r.data,'base64'));}
  async stop(){if(this.ws){await this.call('Browser.close').catch(()=>{});this.ws.close();}this.process?.kill();}
}
