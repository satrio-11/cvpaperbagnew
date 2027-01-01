import {readFile,writeFile} from 'node:fs/promises';
import {Browser} from './browser-client.mjs';
import {scheduleCustom,acceptMaterials,proposeOutput} from './browser-affa-helpers.mjs';
const fixture=JSON.parse(await readFile('artifacts/browser-fixture.json','utf8'));
const b=new Browser(process.env.BROWSER_BASE_URL||'http://127.0.0.1:8010');
const checks=[];
const record=message=>{checks.push(message);console.log(message);};
async function currentPath(){return b.eval('location.pathname');}
async function recordUsage(consumed,waste){const action=await findAction('/produksi/spk/','/pemakaian-bahan');const name=await b.eval(`document.querySelector('[data-usage-consumed]').name`);await b.submit(action,{[name]:consumed,[name.replace('[consumed]','[waste]')]:waste});}
async function findAction(fragment,ending=''){return b.eval(`(()=>{const f=[...document.forms].find(f=>new URL(f.action).pathname.includes(${JSON.stringify(fragment)})&&new URL(f.action).pathname.endsWith(${JSON.stringify(ending)}));if(!f)throw new Error('Action missing '+${JSON.stringify(fragment+ending)});return new URL(f.action).pathname;})()`);}
async function payment(orderPath,amount,intent='received'){
  await b.go(orderPath);
  await b.submit(orderPath+'/payment',{amount,method:'cash',reference:'E2E-CASH-'+checks.length,notes:'Pembayaran simulasi untuk pengujian browser.'},intent);
}
async function order(kind,title,qty=100){await b.go('/penjualan/pesanan/buat');await b.fill('/penjualan/pesanan',{type:kind,customer_id:fixture.customer_id,title,address:'Alamat simulasi browser',delivery_method:kind==='custom'?'delivery':'pickup',due_date:fixture.due_date});const data=kind==='ready'?{'lines[0][item_id]':fixture.product_id,'lines[0][quantity]':qty}:{quantity:qty,unit_price:4000,produk_acuan_id:fixture.product_id,'specification[material]':'Kraft Paper','specification[grammage]':150,'specification[dimensions]':'25 × 12 × 32 cm','specification[print]':'Logo 1 warna','specification[handle]':'Tali kertas pilin','specification[finishing]':'Tanpa laminasi'};await b.submit('/penjualan/pesanan',data);return {path:await currentPath(),number:await b.eval('document.querySelector("h1").innerText')};}
async function makeWork(needPath,qty,materials){
  await b.go(needPath);
  await b.until('Number(document.querySelector("[data-plan-quantity]").value) === '+materials);
  if (!await b.eval('Number(document.querySelector("[data-plan-item]").value) === '+fixture.material_id)) throw new Error('Material acuan berbeda');
  if (qty === 500) {
    await b.until('document.querySelector("[data-plan-missing]").textContent.includes("220")');
    await b.eval(`(() => {
      const reserve=document.querySelector('[data-plan-reserve]');
      reserve.value=5;
      reserve.dispatchEvent(new Event('input',{bubbles:true}));
    })()`);
    await b.until('Number(document.querySelector("[data-plan-quantity]").value) === 546');
    await b.eval('document.querySelector("[data-use-recommendation]").click()');
    await b.until('Number(document.querySelector("[data-plan-quantity]").value) === 520');
    for (const [width,height,mobile] of [[1366,768,false],[390,844,true]]) {
      await b.call('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile});
      if (await b.eval('document.documentElement.scrollWidth > innerWidth + 1')) throw new Error('Rencana bahan melebar pada '+width);
      await b.eval('document.querySelector("[data-testid=bahan-rekomendasi]").scrollIntoView({block:"start"})');
      await b.screenshot('e2e-bom-'+width);
    }
    await b.call('Emulation.setDeviceMetricsOverride',{width:1440,height:1100,deviceScaleFactor:1,mobile:false});
    record('B: BOM Custom mengisi 520 lembar; stok menyisakan kekurangan 220. Cadangan 5% mengubah total jadi 546; rekomendasi awal dapat dipulihkan.');
  }
  await b.submit(needPath,{quantity:qty,operator_id:fixture.operator_id,start_date:fixture.today,due_date:fixture.due_date,priority:'normal',quality_standard:'Ukuran sesuai; cetakan rapi; lem dan tali kuat; QC final wajib.'});
  return currentPath();
}
async function releasePurchase(po,channel){
  await b.login('assistant');await b.go(po);await b.submit(po+'/review',{reason:'Jumlah dan kebutuhan sudah diperiksa.'},'accept');
  await b.submit(po+'/contact',{channel,contact:'Supplier simulasi',notes:'PO telah dikirim ke supplier simulasi.'},'dispatch');
  await b.login('warehouse');await b.go(po);
}
async function stageCycle(workPath,index,qty,withRework=false){
  await acceptMaterials(b,workPath);await b.login('operator');await b.go(workPath);const start=await b.eval(`new URL(document.querySelectorAll('.stage-card')[${index}].querySelector('form[action$="/start"]').action).pathname`);await b.submit(start,{obstacle:''});
  const submit=await b.eval(`new URL(document.querySelectorAll('.stage-card')[${index}].querySelector('form[action$="/submit"]').action).pathname`);await b.submit(submit,{quantity:qty,notes:'Tahap selesai dan diajukan untuk QC.'});
  if (await b.eval(`document.querySelectorAll('.stage-card')[${index}].dataset.qcRequired === 'false'`)) {
    if (withRework) throw new Error('Rework test must target a QC checkpoint');
    return;
  }
  await b.login('qc');await b.go(workPath);const inspect=await b.eval(`new URL(document.querySelectorAll('.stage-card')[${index}].querySelector('form[action$="/inspect"]').action).pathname`);
  await b.submit(inspect,{passed:withRework?qty-20:qty,failed:withRework?20:0,defect:withRework?'Lem terlepas':'',cause:withRework?'proses':'',notes:'Pemeriksaan aktual simulasi browser.'});
  if(withRework){await b.login('operator');await b.go(workPath);const parent=await b.eval(`document.querySelectorAll('.stage-card')[${index}].querySelector('select[name=parent_id] option:not([value=""])').value`);await b.submit(submit,{parent_id:parent,quantity:20,notes:'Lem diperbaiki pada 20 unit gagal.'});await b.login('qc');await b.go(workPath);const retry=await b.eval(`new URL([...document.querySelectorAll('.stage-card')[${index}].querySelectorAll('form[action$="/inspect"]')].at(-1).action).pathname`);await b.submit(retry,{passed:20,failed:0,defect:'',cause:'',notes:'Seluruh perbaikan lolos.'});}
}
try{await b.start();await b.login('sales');
  const a=await order('ready','E2E Ready Stock',100);
  if(await b.eval('[...document.forms].some(f=>f.action.endsWith("/confirm"))'))throw new Error('Unpaid confirmation visible');record('A: pengesahan masih terkunci sebelum pembayaran diterima.');
  await payment(a.path,250000,'confirm_order');record('A: Penjualan mencatat dana diterima dan mengesahkan Ready Stock dalam satu tindakan.');
  await b.login('clerk');await b.go(a.path);const shipA=await findAction('/gudang/pengeluaran/');await b.submit(shipA,{recipient:'Pelanggan E2E','lines[0][quantity]':100});if(!await b.eval('document.querySelector(".detail-title").innerText.includes("Selesai")'))throw new Error('Ready Stock not complete');record('A: Gudang menyerahkan 100 pcs; pesanan selesai saat Gudang mengonfirmasi pengambilan.');
  await b.login('sales');const c=await order('custom','E2E Custom Nusantara',500);await scheduleCustom(b,fixture,c.path);
  await b.file('form[action$="/agreement"] input[name=proof]',fixture.proof);await b.submit(c.path+'/agreement',{channel:'WhatsApp',contact:'Pelanggan simulasi browser'});await payment(c.path,1000000);await b.submit(c.path+'/confirm');record('B: kesepakatan, desain, dan DP 50% dicatat melalui UI.');
  await b.login('production');await b.go('/produksi');const need=await b.eval(`new URL([...document.querySelectorAll('tr')].find(r=>r.innerText.includes(${JSON.stringify(c.number)})).querySelector('a[href*="/kebutuhan/"]').href).pathname`);const work=await makeWork(need,500,520);record('B: SPK 500 pcs dengan kebutuhan 520 lembar diterbitkan.');
  await b.login('warehouse');await b.go('/gudang/pengadaan/buat');await b.submit('/gudang/pengadaan',{supplier_id:fixture.supplier_id,work_order_id:work.split('/').at(-1),expected_date:fixture.due_date,reason:'Kekurangan 220 lembar kraft pada SPK E2E',channel:'WhatsApp','lines[0][item_id]':fixture.material_id,'lines[0][quantity]':250,'lines[0][unit_price]':1200});const po=await currentPath();await releasePurchase(po,'WhatsApp');const receipt=await findAction('/gudang/penerimaan/');await b.submit(receipt,{accepted:240,rejected:10,rejection_reason:'Kertas basah saat tiba',notes:'240 lembar layak dan 10 lembar basah ditolak.'});const supplierReturn=await findAction('/gudang/retur-supplier/');await b.submit(supplierReturn,{quantity:10,reason:'Barang basah dikembalikan; supplier mengganti kemudian.'});record('B: PO 250 diterima 240 layak / 10 ditolak tanpa nomor supplier; retur tidak menambah stok.');
  await b.go(work);const issue=await findAction('/gudang/bahan/','/issue');await b.submit(issue,{quantity:520});
  for(let i=0;i<5;i++){await stageCycle(work,i,500,i===2);record('B: tahap '+(i+1)+(i<2?' tercatat tanpa QC':' lolos QC')+' 500 pcs'+(i===2?' setelah rework 20 pcs.':'.'));}
  await proposeOutput(b,work);await b.login('clerk');await b.go(work);await b.submit(await findAction('/gudang/hasil/'),{quantity:500,notes:'Diterima 500 produk baik sesuai hasil QC final.'});const materialReturn=await findAction('/gudang/bahan/','/return');await b.submit(materialReturn,{quantity:10,notes:'10 lembar sisa diterima layak setelah diperiksa.'});
  await b.go(c.path);if(await b.eval("[...document.forms].some(f=>f.action.includes('/gudang/pengeluaran/'))"))throw new Error('Unpaid delivery form is visible');record('B: hasil Custom diterima; pengeluaran sebelum lunas ditolak.');
  await b.login('operator');await b.go(work);await recordUsage(500,10);await b.login('production');await b.go(work);await b.submit(work+'/tutup',{reason:'500 hasil baik diterima; konsumsi 500, waste 10 dan kembali 10 lembar.'});
  await b.login('sales');await payment(c.path,1000000);await b.login('clerk');await b.go(c.path);const shipB=await findAction('/gudang/pengeluaran/');await b.submit(shipB,{recipient:'Kedai Kopi',nama_kurir:'Kurir Simulasi','lines[0][quantity]':500,reference:'E2E-CUSTOM-SELESAI'});await b.until('document.querySelector(".detail-title .badge").textContent.includes("Dikirim")');
  await b.login('sales');await b.go(c.path);const receiptB=await findAction('/penjualan/pengiriman/');await b.file('form[action*="/diterima"] input[name=bukti_penerimaan]',fixture.proof);await b.submit(receiptB,{diterima_oleh:'Kedai Kopi'});
  await b.until('document.querySelector(".detail-title .badge").textContent.includes("Selesai")');
  record('B: setelah lunas dan 500 pcs diantar perusahaan, Penjualan mencatat penerimaan. Bahan akhir 30 lembar diverifikasi terpisah.');await b.screenshot('e2e-custom-complete');
  await b.login('warehouse');await b.go('/gudang/persediaan/'+fixture.product_id);await b.submit('/gudang/persediaan/'+fixture.product_id+'/restock',{quantity:100,reason:'Stok 100 di bawah minimum 120; target 200 pcs.'});
  await b.login('production');await b.go('/produksi');const restockNeed=await b.eval(`new URL([...document.querySelectorAll('#needs tr')].find(r=>r.innerText.includes('E2E Paperbag Kraft')).querySelector('a[href*="/kebutuhan/"]').href).pathname`);const restockWork=await makeWork(restockNeed,100,104);
  // The B material has 30 left, so buy a separate 104-sheet restock supply through normal PO receipt.
  await b.login('warehouse');await b.go('/gudang/pengadaan/buat');await b.submit('/gudang/pengadaan',{supplier_id:fixture.supplier_id,work_order_id:restockWork.split('/').at(-1),expected_date:fixture.due_date,reason:'Bahan tersendiri untuk restock E2E',channel:'Email','lines[0][item_id]':fixture.material_id,'lines[0][quantity]':104,'lines[0][unit_price]':1200});await releasePurchase(await currentPath(),'Email');await b.submit(await findAction('/gudang/penerimaan/'),{accepted:104,rejected:0,reference:'E2E-SJ-RESTOCK',notes:'104 lembar diterima dan layak.'});await b.go(restockWork);await b.submit(await findAction('/gudang/bahan/','/issue'),{quantity:104});
  for(let i=0;i<5;i++)await stageCycle(restockWork,i,100);
  await proposeOutput(b,restockWork);await b.login('clerk');await b.go(restockWork);await b.submit(await findAction('/gudang/hasil/'),{quantity:100,notes:'100 produk standar diterima ke stok Ready Stock.'});await b.login('operator');await b.go(restockWork);await recordUsage(104,0);await b.login('production');await b.go(restockWork);await b.submit(restockWork+'/tutup',{reason:'Restock target penuh dan seluruh bahan selesai direkonsiliasi.'});record('C: SPK Restock tanpa pelanggan selesai; stok Ready Stock kembali 200 pcs.');
  await b.login('sales');const exception=await order('ready','E2E Bukti dan Refund',25);
  await payment(exception.path,62500,'pending');
  if(await b.eval('[...document.forms].some(f=>f.action.endsWith("/confirm"))'))throw new Error('Pending receipt authorized Ready Stock');
  await b.go(exception.path);
  await b.submit(await findAction('/penjualan/pembayaran/','/verifikasi'),{},'accept');
  await b.go(exception.path);await b.submit(exception.path+'/cancel',{reason:'Pembatalan simulasi sebelum barang diserahkan.'});
  await b.submit(exception.path+'/payment',{amount:62500,method:'cash',reference:'E2E-REFUND-1',notes:'Uang simulasi dikembalikan kepada pelanggan.'},'received');
  record('D: bukti sementara tidak dihitung hingga dikonfirmasi Penjualan. Refund aktual tercatat terpisah.');
  if(b.errors.length)throw new Error(b.errors.join('\n'));
  await writeFile('artifacts/browser-e2e-result.json',JSON.stringify({passed:true,checks,errors:b.errors,ready:a,custom:c,work,restockWork,exception,database:fixture.database},null,2));
}catch(error){await b.screenshot('e2e-failure').catch(()=>{});await writeFile('artifacts/browser-e2e-result.json',JSON.stringify({passed:false,checks,error:error.message,errors:b.errors},null,2));console.error(error);process.exitCode=1;}finally{await b.stop();}
