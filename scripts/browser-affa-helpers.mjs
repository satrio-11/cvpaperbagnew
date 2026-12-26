export async function scheduleCustom(browser, fixture, orderPath) {
  await browser.login('sales');
  await browser.go('/jadwal-produksi');
  await browser.submit('/jadwal-produksi', {order_id: orderPath.split('/').at(-1), start_date: fixture.today,
    end_date: fixture.due_date, material_due_date: fixture.today, reason: 'Jadwal simulasi pengujian lintas bagian.'});
  await browser.login('production');
  await browser.go('/jadwal-produksi');
  const action = await browser.eval(`new URL([...document.forms].filter(f=>f.action.includes('/jadwal-produksi/') && f.action.endsWith('/keputusan')).at(-1).action).pathname`);
  await browser.submit(action, {reason: 'Antrean dan durasi simulasi sudah diperiksa.'}, 'confirm');
  await browser.login('sales');
  await browser.go(orderPath);
}

export async function acceptMaterials(browser, workPath) {
  await browser.login('operator');
  await browser.go(workPath);
  const links = await browser.eval(`[...document.querySelectorAll('#penerimaan-bahan a')].map(a=>new URL(a.href).pathname).filter(p=>new RegExp('^/serah-terima-bahan/[0-9]+$').test(p))`);
  for (const link of links) {
    await browser.go(link);
    const forms = await browser.eval(`[...document.forms].filter(f=>f.action.endsWith('/terima')).map(f=>({action:new URL(f.action).pathname, quantity:f.elements.quantity.max}))`);
    for (const form of forms) await browser.submit(form.action, {quantity: form.quantity, notes: 'Fisik simulasi diterima lengkap oleh akun operator.'});
  }
  await browser.go(workPath);
}

export async function proposeOutput(browser, workPath) {
  await browser.login('production');
  await browser.go(workPath);
  const form = await browser.eval(`(()=>{const f=document.querySelector('form[action*="/produksi/serah-hasil/"]');return f?{action:new URL(f.action).pathname, quantity:f.elements.quantity.max}:null;})()`);
  if (form) await browser.submit(form.action, {quantity: form.quantity, notes: 'Hasil baik simulasi diserahkan untuk pemeriksaan Gudang.'});
}

export async function receiveCustomer(browser, fixture, orderPath) {
  await browser.login('sales');
  await browser.go(orderPath);
  const actions = await browser.eval(`[...document.forms].filter(f=>new URL(f.action).pathname.endsWith('/diterima')).map(f=>new URL(f.action).pathname)`);
  for (const action of actions) {
    await browser.file(`form[action*="${action}"] input[name=bukti_penerimaan]`, fixture.receipt_proof || fixture.proof);
    await browser.submit(action, {diterima_oleh: 'Penerima simulasi browser', sumber_konfirmasi: 'tanda_tangan'});
  }
}
