import {writeFile} from 'node:fs/promises';
import {Browser} from './browser-client.mjs';

const browser = new Browser(process.env.BROWSER_BASE_URL || 'http://127.0.0.1:8010', 9338);
const orders = '/penjualan/pesanan';
const production = '/produksi';
const inventory = '/gudang/persediaan';
const tasks = '/gudang/pekerjaan';
const purchases = '/gudang/pengadaan';
const reports = '/laporan';
const roles = {
  sales: [['dashboard','/'],['orders',orders],['ready',orders+'/buat?type=ready'],['custom',orders+'/buat?type=custom'],
    ['catalog','/penjualan/katalog'],['customers','/master/customers'],['payments','/penjualan/pembayaran'],['reports',reports]],
  production: [['dashboard','/'],['production',production],['bom','/bom'],['reports',reports]],
  operator: [['dashboard','/'],['production',production]],
  qc: [['dashboard','/'],['production',production],['quality',production+'/qc']],
  warehouse: [['dashboard','/'],['inventory',inventory],['purchases',purchases],['new-purchase',purchases+'/buat'],
    ['inbound',tasks],['outbound',tasks+'?group=out'],['returns',tasks+'?group=returns'],['suppliers','/master/suppliers'],['reports',reports]],
  clerk: [['dashboard','/'],['inventory',inventory],['purchases',purchases],['inbound',tasks],['outbound',tasks+'?group=out'],['returns',tasks+'?group=returns']],
  assistant: [['dashboard','/'],['pricing','/pengaturan-harga'],['payments','/penjualan/pembayaran'],['purchases',purchases],['reports',reports]],
  leader: [['dashboard','/'], ...['sales','payments','production','warehouse','inventory','procurement'].map(module =>
    ['report-'+module,reports+'?module='+module])],
  admin: [['dashboard','/pengaturan'],['users','/master/users'],['products','/master/products']],
};
const viewports = [[1366,768,false],[1920,1080,false],[390,844,true]];
for (const role of ['sales','production','operator','warehouse','clerk','qc','leader','assistant']) {
  roles[role].push(['schedule','/jadwal-produksi']);
}
for (const role of ['production','operator','warehouse','clerk']) {
  roles[role].push(['transfers','/serah-terima-bahan']);
}
roles.admin.push(['catalog-import','/katalog/impor']);
const readingSize = Number(process.env.BROWSER_READING_SIZE || 18);
if (![16,18,20,22].includes(readingSize)) throw new Error('BROWSER_READING_SIZE must be 16, 18, 20, or 22.');
const samples = new Set(['dashboard','login','ready','custom','production','payments','quality','inventory','new-purchase','outbound','reports','report-sales','schedule']);
const pages = [];

async function layout(role, page, width) {
  const info = await browser.eval(`({
    title: document.querySelector('h1')?.textContent.trim(),
    overflow: document.documentElement.scrollWidth > innerWidth + 1,
    scheduleOverflow: [...document.querySelectorAll('.schedule-panel .table-wrap, .schedule-panel .filters')].some(el => el.scrollWidth > el.clientWidth + 1),
    font: parseFloat(getComputedStyle(document.body).fontSize),
    sidebarOverlap: innerWidth > 760 && !!document.querySelector('.sidebar') && document.querySelector('.sidebar').getBoundingClientRect().right > document.querySelector('.app-shell').getBoundingClientRect().left + 1,
    workspace: !!document.querySelector('#workspace-sidebar'),
    readingInLoginFooter: !!document.querySelector('.login-footer [data-reading-preferences]'),
    readingInSidebarFooter: !!document.querySelector('.sidebar-bottom [data-reading-preferences]'),
    readingInHeader: !!document.querySelector('.topbar [data-reading-preferences]')
  })`);
  const readingInFooter = role === 'guest' ? info.readingInLoginFooter : info.readingInSidebarFooter;
  if (!info.title || (role !== 'guest' && !info.workspace) || !readingInFooter || info.readingInHeader ||
      info.overflow || info.scheduleOverflow || info.sidebarOverlap || info.font !== readingSize) {
    throw new Error(role+'/'+page+'/'+width+': '+JSON.stringify(info));
  }
  pages.push({role,page,width,title:info.title});
  if (samples.has(page)) await browser.screenshot(`workspace-${role}-${page}-${width}`);
}

async function checkDialog() {
  await browser.login('sales');
  await browser.go('/master/customers');
  const open = 'document.querySelector("[data-dialog-open=tambah-kontak]")';
  await browser.eval(open+'.click()');
  await browser.until('document.querySelector("#tambah-kontak").open && document.activeElement.name === "name"');
  await browser.call('Input.dispatchKeyEvent',{type:'rawKeyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
  await browser.call('Input.dispatchKeyEvent',{type:'keyUp',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
  await browser.until('!document.querySelector("#tambah-kontak").open && document.activeElement === '+open);

  const before = browser.navigations;
  await browser.eval(`(() => {
    const form = document.querySelector("#tambah-kontak form");
    form.elements.name.value = "";
    form.noValidate = true;
    form.requestSubmit(form.querySelector('button[type="submit"]'));
  })()`);
  for (let attempt=0; attempt<100 && browser.navigations===before; attempt++) await new Promise(resolve => setTimeout(resolve,100));
  await browser.until('document.querySelector("#tambah-kontak").open && document.activeElement.name === "name" && !!document.querySelector("[aria-invalid=true]")');
  await browser.screenshot('workspace-validation-dialog');
  await browser.until('!!document.querySelector("[data-flash-error][role=alert]")');
  await browser.eval('document.querySelector("#tambah-kontak").close()');
  await browser.eval('document.querySelector("[data-flash-error] [data-dismiss]").click()');
  await browser.until('!document.querySelector("[data-flash-error]")');

  await browser.eval(`(() => {
    const form = document.querySelector("#tambah-kontak form");
    const button = form.querySelector('button[type="submit"]');
    form.addEventListener('submit', event => event.preventDefault(), {once:true});
    form.elements.name.value = 'Pelanggan uji antarmuka';
    form.requestSubmit(button);
    if (!button.disabled || button.getAttribute('aria-busy') !== 'true' || !form.hasAttribute('data-submitting')) {
      throw new Error('Status penyimpanan tidak aktif');
    }
    window.dispatchEvent(new Event('pageshow'));
    if (button.disabled || form.hasAttribute('data-submitting')) throw new Error('Status simpan belum pulih');
  })()`);
  const headingTop = await browser.eval('document.querySelector("h1").getBoundingClientRect().top');
  await browser.submit('/master/customers',{name:'Pelanggan uji antarmuka'});
  await browser.until('document.querySelector("[data-toast][role=status]")?.textContent.includes("tersimpan")');
  const unchanged = await browser.eval(`getComputedStyle(document.querySelector(".toast-stack")).position === "fixed" &&
    document.querySelector("h1").getBoundingClientRect().top === ${headingTop}`);
  if (!unchanged) throw new Error('Notifikasi menggeser halaman.');
  await browser.screenshot('workspace-success-toast');
  await browser.until('!document.querySelector("[data-toast][role=status]")');
}

try {
  await browser.start();
  await browser.go('/login');
  await browser.eval('localStorage.removeItem("iscp.reading-size")');
  await browser.go('/login');
  await browser.eval('document.querySelector(".login-footer [data-reading-preferences] summary").click()');
  await browser.eval('document.querySelector("[data-reading-smaller]").click()');
  if (!await browser.eval('getComputedStyle(document.body).fontSize === "16px" && document.querySelector("[data-reading-smaller]").disabled')) {
    throw new Error('Ukuran tulisan standar tidak bisa diperkecil ke 16 px.');
  }
  await browser.eval('document.querySelector("[data-reading-larger]").click()');
  await browser.eval('document.querySelector("[data-reading-larger]").click(); document.querySelector("[data-reading-larger]").click()');
  await browser.go('/login');
  if (!await browser.eval('getComputedStyle(document.body).fontSize === "22px" && document.querySelector("[data-reading-larger]").disabled')) {
    throw new Error('Ukuran tulisan tidak tersimpan setelah pindah halaman.');
  }
  await browser.eval('document.querySelector(".login-footer [data-reading-preferences] summary").click()');
  await browser.eval('document.querySelector("[data-reading-smaller]").click()');
  if (!await browser.eval('getComputedStyle(document.body).fontSize === "20px" && !document.querySelector("[data-reading-larger]").disabled')) {
    throw new Error('Ukuran tulisan maksimum tidak bisa diturunkan kembali.');
  }
  await browser.login('sales');
  await browser.call('Emulation.setDeviceMetricsOverride', {width: 390, height: 844, deviceScaleFactor: 1, mobile: true});
  await browser.eval('document.querySelector("[data-sidebar-toggle]").click()');
  await browser.eval('document.querySelector(".sidebar-bottom [data-reading-preferences] summary").click()');
  await browser.eval('document.querySelector(".sidebar-bottom [data-reading-larger]").click()');
  await browser.eval('document.querySelector("[data-sidebar-close]").click()');
  await browser.go('/jadwal-produksi');
  if (!await browser.eval('getComputedStyle(document.body).fontSize === "22px" && !document.body.classList.contains("sidebar-open")')) {
    throw new Error('Ukuran dari menu ponsel tidak tersimpan setelah navigasi.');
  }
  await browser.submit('/logout', {}, null, false);
  await browser.eval(`localStorage.setItem('iscp.reading-size', '${readingSize}')`);
  for (const [role, routes] of Object.entries({guest:[['login','/login']],...roles})) {
    if (role !== 'guest') await browser.login(role);
    for (const [width,height,mobile] of viewports) {
      await browser.call('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile});
      for (const [page,url] of routes) {
        await browser.go(url);
        await layout(role,page,width);
        if (page === 'outbound' && mobile && !await browser.eval(`
          (() => {
            const row = document.querySelector('.outbound-order');
            const table = document.querySelector('.outbound-order-table');
            return table && table.scrollWidth <= table.clientWidth + 1 && (!row || getComputedStyle(row).display === 'grid');
          })()
        `)) throw new Error('Daftar barang keluar masih melebar pada perangkat kecil.');
      }
    }
    console.log(role+' '+routes.length+' halaman lulus pada 3 ukuran');
  }
  await browser.call('Emulation.setDeviceMetricsOverride',{width:1366,height:768,deviceScaleFactor:1,mobile:false});
  await checkDialog();
  if (browser.errors.length) throw new Error(browser.errors.join('\n'));
  await browser.go('/contoh-tampilan');
  if (!await browser.eval('document.title.includes("404")')) throw new Error('Halaman contoh masih tersedia.');
  await writeFile(`artifacts/browser-workspace-result-${readingSize}.json`,JSON.stringify({passed:true,readingSize,pages,readingPersistence:true,previewRemoved:true,modal:true,validation:true,loading:true,toast:true},null,2));
  console.log(pages.length+' pemeriksaan halaman lulus. Modal, validasi, status simpan, dan toast lulus.');
} finally {
  await browser.stop();
}
