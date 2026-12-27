import {readFile, writeFile} from 'node:fs/promises';
import {Browser} from './browser-client.mjs';

const result = JSON.parse(await readFile('artifacts/browser-e2e-result.json', 'utf8'));
if (!result.passed) throw new Error('Jalankan browser-e2e.mjs hingga lulus lebih dahulu.');
const browser = new Browser(process.env.BROWSER_BASE_URL || 'http://127.0.0.1:8012', 9351);
const checks = [];
try {
  await browser.start();
  await browser.login('production');
  await browser.go('/produksi');
  // E2E may have planned every open need. The seeded need still has a read-only
  // planning form after its quantity has been allocated (issuance is disabled).
  const plan = await browser.eval(`document.querySelector('#needs a[href*="/kebutuhan/"]')?.getAttribute('href') || '/produksi/kebutuhan/1/spk'`);
  await browser.go(plan);
  const controls = await browser.eval(`(() => {
    const inputs = [...document.querySelectorAll('input[name="stages[]"]')];
    return {
      locked: inputs.filter(i => i.type === 'checkbox' && i.disabled && i.checked).map(i => i.value),
      sent: inputs.filter(i => i.type === 'hidden').map(i => i.value),
      optional: inputs.filter(i => i.type === 'checkbox' && !i.disabled).map(i => i.value)
    };
  })()`);
  const checkpoints = ['Finishing pelipat', 'Finishing penali', 'Sebelum packing'];
  if (JSON.stringify(controls.locked) !== JSON.stringify(checkpoints)
      || JSON.stringify(controls.sent) !== JSON.stringify(checkpoints)
      || JSON.stringify(controls.optional) !== JSON.stringify(['Potong & persiapan', 'Cetak'])) {
    throw new Error('Rencana QC wajib tidak sesuai: '+JSON.stringify(controls));
  }
  checks.push('Formulir SPK mengunci tiga titik QC wajib dan mengirim ketiganya; potong dan cetak opsional.');
  for (const [width,height,mobile] of [[1366,900,false],[390,844,true]]) {
    await browser.call('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile});
    if (await browser.eval('document.documentElement.scrollWidth > innerWidth + 1')) throw new Error('Formulir SPK melebar pada '+width);
    await browser.eval(`[...document.querySelectorAll('.form-panel')].find(e=>e.querySelector('h2')?.textContent === 'Tahap produksi dan pemeriksaan').scrollIntoView({block:'start'})`);
    await browser.screenshot('qc-checkpoint-plan-'+width);
  }
  await browser.login('operator');
  await browser.go(result.work);
  const stages = await browser.eval('[...document.querySelectorAll(".stage-card")].map(s=>({qc:s.dataset.qcRequired, name:s.querySelector("h3").textContent.trim()}))');
  if (stages.map(s=>s.qc).join(',') !== 'false,false,true,true,true') throw new Error('Penanda tahap QC tidak sesuai.');
  if (!await browser.eval('document.querySelector(".stage-card").textContent.includes("hasil tercatat")')) throw new Error('Hasil produksi ditampilkan sebagai keputusan QC.');
  checks.push('Detail SPK membedakan dua tahap pencatatan hasil dan tiga pemeriksaan QC.');
  await browser.screenshot('qc-checkpoint-work-mobile');
  await browser.login('qc');
  await browser.go('/produksi/qc');
  if (!await browser.eval('document.querySelector("main").textContent.includes("setoran finishing pelipat, setoran finishing penali, dan sebelum packing")')) throw new Error('Petunjuk antrean QC belum diperbarui.');
  checks.push('Antrean QC menjelaskan tiga titik pemeriksaan yang baru.');
  if (browser.errors.length) throw new Error(browser.errors.join('\n'));
  await writeFile('artifacts/browser-qc-checkpoints.json',JSON.stringify({passed:true,checks,controls,stages,errors:browser.errors},null,2));
  console.log(checks.join('\n'));
} finally {
  await browser.stop();
}
