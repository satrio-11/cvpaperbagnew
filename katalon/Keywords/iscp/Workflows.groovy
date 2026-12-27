package iscp

import com.kms.katalon.core.annotation.Keyword
import com.kms.katalon.core.configuration.RunConfiguration
import com.kms.katalon.core.util.KeywordUtil
import com.kms.katalon.core.webui.driver.DriverFactory
import com.kms.katalon.core.webui.keyword.WebUiBuiltInKeywords as WebUI
import org.openqa.selenium.Dimension
import org.openqa.selenium.Keys

import java.time.LocalDate

class Workflows {
    final Workspace w = new Workspace()
    final String orders = '/penjualan/pesanan'
    final String production = '/produksi'
    final String purchases = '/gudang/pengadaan'
    final String inventory = '/gudang/persediaan'
    final String stockProduct = 'Katalon Paperbag Siap Jual'
    final String restockProduct = 'Katalon Paperbag Restock'
    final String catalogProduct = 'E2E Paperbag Kraft'
    final String supply = 'Katalon Kertas Restock'
    final String runId = UUID.randomUUID().toString().take(8)
    final String due = LocalDate.now().plusDays(7).toString()
    private int paymentSequence = 0

    @Keyword
    void runCase(String name) {
        try {
            w.start()
            switch (name) {
                case 'access': access(); break
                case 'masters': masters(); break
                case 'ready': ready('pickup'); break
                case 'custom': customDraft(true); break
                case 'spk': spk(); break
                case 'production': readyForQc(); break
                case 'qc': qc(); break
                case 'purchasing': procurement(8, true); break
                case 'movements': restock(); break
                case 'shipping': shipping(); break
                case 'reports': reports(); break
                case 'e2eReady': ready('delivery'); break
                case 'e2eCustom': customCompleted(); break
                case 'e2eRestock': restock(); break
                case 'e2ePurchase': procurement(8); break
                case 'ui': ui(); break
                default: throw new IllegalArgumentException('Skenario tidak dikenal: ' + name)
            }
        } catch (Throwable failure) {
            try { w.screenshotOnFailure() } catch (Exception ignored) {}
            throw failure
        } finally {
            WebUI.closeBrowser()
        }
    }

    private File dataFile(String filename) {
        new File(RunConfiguration.getProjectDir(), 'Data Files/' + filename)
    }

    private void access() {
        w.go('/login')
        WebUI.setText(w.obj('login-email'), 'sales@paperbag.test')
        WebUI.setText(w.obj('login-password'), 'kata-sandi-salah-untuk-uji')
        WebUI.click(w.obj('login-submit'))
        assert WebUI.waitForElementVisible(w.css('.alert-error'), w.timeout)
        dataFile('Roles.csv').readLines('UTF-8').drop(1).each { line ->
            def (role, allowed, denied) = line.split(',')
            w.login(role)
            assert w.status(allowed) == 200 : role + ' gagal membuka menu sendiri'
            assert w.status(denied) == 403 : role + ' berhasil membuka menu yang dilarang'
        }
        w.logout()
        assert w.path() == '/login'
        w.go('/pengaturan')
        assert w.path() == '/login'
    }

    private void masters() {
        w.login('sales')
        w.go('/master/customers')
        WebUI.click(w.css('[data-dialog-open="tambah-kontak"]'))
        w.submit('#tambah-kontak form', [name: 'Katalon Pelanggan ' + runId, phone: '081200000888', address: 'Alamat uji Katalon'])
        w.go('/master/customers?q='+runId)
        w.includes('tbody', 'Katalon Pelanggan ' + runId)
        w.go('/penjualan/katalog?q=KS-STOK')
        w.includes('main', stockProduct)
        w.login('warehouse')
        w.go('/master/suppliers')
        w.includes('tbody', 'PT Kertas Nusantara')
        w.go('/master/items?q=Katalon')
        w.includes('tbody', supply)
        w.login('admin')
        w.go('/master/products?q='+URLEncoder.encode(stockProduct,'UTF-8'))
        w.includes('tbody', stockProduct)
        w.go('/pengaturan')
        w.includes('main', 'CV Paperbag Abadi')
        w.login('assistant')
        w.go('/pengaturan-harga')
        w.includes('main', 'Kebijakan pengiriman')
        w.login('production')
        w.go('/bom?q=KS-RESTOCK')
        w.go(w.link('tbody a.document-link', restockProduct))
        String bom = 'form[action*="/bom/"]'
        assert (w.value(bom,'materials[0][per_unit]') as BigDecimal) == 0.5G
        assert w.status('/master/items') == 403
    }

    private Map createOrder(String kind, String method, int quantity, int fee = 0) {
        w.login('sales')
        w.go(orders + '/buat?type=' + kind)
        String form = '[data-order-form]'
        String title = 'Katalon ' + kind + ' ' + runId
        w.fill(form, [type:kind, customer_id:w.option(form,'customer_id'), title:title, delivery_method:method])
        if (method != 'pickup') w.fill(form, [address:'Alamat penyerahan Katalon', ongkos_kirim:fee])
        Map fields = kind == 'ready'
            ? ['lines[0][item_id]':w.option(form,'lines[0][item_id]',stockProduct), 'lines[0][quantity]':quantity]
            : [produk_acuan_id:w.option(form,'produk_acuan_id',catalogProduct), quantity:quantity, unit_price:4000]
        if (kind == 'custom') {
            w.fill(form, [produk_acuan_id:fields.produk_acuan_id])
            WebUI.click(w.css('[data-copy-specification]'))
        }
        w.submit(form, fields)
        String number = w.text('h1')
        assert number.startsWith('SO-')
        KeywordUtil.logInfo('Pesanan ' + number + ' · ' + title)
        [url:w.path(), number:number, title:title]
    }

    private void payment(Map order, int amount, String intent = 'received') {
        w.go(order.url)
        w.submit('#catat-pembayaran form', [amount:amount, method:'cash', reference:'KS-'+runId+'-'+(++paymentSequence)], intent)
    }

    private Map ready(String method) {
        int total = 25000 + (method == 'pickup' ? 0 : 20000)
        Map order = createOrder('ready', method, 10, total - 25000)
        assert !w.exists('form[action$="/confirm"]')
        payment(order, total, 'confirm_order')
        w.login('clerk')
        w.go('/gudang/pekerjaan?group=out&q='+order.number)
        w.includes('#pengiriman', order.number)
        dispatch(order, 10, method)
        if (method != 'pickup') {
            w.includes('.detail-title', 'Dikirim')
        }
        w.login('sales')
        w.go(order.url)
        receiveShipment(method == 'pickup' ? 'tanda_tangan' : 'pengantar')
        w.includes('.detail-title', 'Selesai')
        order
    }

    private void dispatch(Map order, int quantity, String method) {
        w.go(order.url)
        Map fields = [recipient:'Penerima Katalon', 'lines[0][quantity]':quantity, reference:'KS-RESI-'+runId]
        if (method == 'expedition') fields.nama_ekspedisi = 'Ekspedisi Simulasi'
        w.submit('form[action*="/gudang/pengeluaran/"]', fields)
    }

    private void receiveShipment(String source) {
        String receipt = 'form[action$="/diterima"],form[action*="/diterima?"]'
        w.reveal(receipt)
        w.upload(':is('+receipt+') input[name="bukti_penerimaan"]', dataFile('Bukti-Uji.png'))
        w.submit('form[action$="/diterima"],form[action*="/diterima?"]',
            [diterima_oleh:'Penerima aktual Katalon', sumber_konfirmasi:source])
        w.includes('#retur-pelanggan', 'Diterima')
    }

    private Map customDraft(boolean verify = false) {
        Map order = createOrder('custom', 'delivery', 10)
        if (verify) w.includes('main', catalogProduct)
        scheduleCustom(order)
        String agreement = 'form[action$="/agreement"]'
        w.reveal(agreement)
        w.upload(agreement+' input[name="proof"]', dataFile('Bukti-Uji.png'))
        w.submit(agreement, [channel:'WhatsApp', contact:'Pelanggan Katalon'])
        payment(order, 20000)
        w.submit('form[action$="/confirm"]')
        if (verify) {
            w.includes('main', 'Rp20.000')
            w.login('production')
            w.go(production)
            w.includes('#needs', order.number)
        }
        order
    }

    private void scheduleCustom(Map order) {
        w.login('production')
        w.go('/jadwal-produksi')
        String resourceName = 'SIMULASI Katalon '+order.number
        w.submit('form[action$="/jadwal-produksi/antrean"]', [name:resourceName, notes:'Antrean terpisah untuk isolasi pengujian, bukan kapasitas perusahaan.'])
        String form = 'form[action$="/jadwal-produksi"]'
        w.submit(form, [order_id:order.url.tokenize('/').last(), schedule_resource_id:w.option(form,'schedule_resource_id',resourceName),
            start_date:LocalDate.now().toString(), end_date:due, material_due_date:LocalDate.now().toString(), reason:'Jadwal simulasi lintas divisi.'])
        String action = w.js('''
            const row = [...document.querySelectorAll('tr')].find(row => row.textContent.includes(arguments[0]));
            return new URL(row.querySelector('form[action$="/keputusan"]').action).pathname;
        ''', [order.number]) as String
        w.submit('form[action$="'+action+'"]', [reason:'Kapasitas fixture sudah diperiksa.'], 'confirm')
        w.login('sales')
        w.go(order.url)
    }

    private Map makeWork(String source, int pieces, String material, int cadence = -1) {
        w.login('production')
        w.go(production)
        String need = w.js('''
            const row = [...document.querySelectorAll('#needs tr')].find(row => row.textContent.includes(arguments[0]));
            if (!row) throw new Error('Kebutuhan produksi tidak ditemukan: ' + arguments[0]);
            return row.querySelector('a[href*="/kebutuhan/"]').pathname;
        ''', [source]) as String
        w.go(need)
        String form = '[data-work-plan]'
        WebUI.waitForElementVisible(w.obj('bahan-rekomendasi'), w.timeout)
        w.includes(form, material)
        if (cadence >= 0) w.fill(form, ['materials[0][cadangan_persen]':cadence])
        if (cadence == 25) assert (w.value(form,'materials[0][quantity]') as BigDecimal) == 13G
        int demand = (w.value(form,'materials[0][quantity]') as BigDecimal).intValueExact()
        w.js('''
            const stages = document.querySelectorAll('input[type="checkbox"][name="stages[]"]');
            stages.forEach(item => { if (!item.disabled) item.checked = false; });
        ''')
        w.submit(form, [quantity:pieces, operator_id:w.option(form,'operator_id'), start_date:LocalDate.now().toString(), due_date:due])
        String number = w.text('h1')
        assert number.startsWith('SPK-')
        KeywordUtil.logInfo('SPK ' + number + ' · ' + source)
        w.includes('.detail-title', 'Menunggu bahan')
        [url:w.path(), number:number, quantity:pieces, demand:demand]
    }

    private Map spk() {
        Map order = customDraft()
        makeWork(order.number, 10, 'E2E Kraft 150 gsm', 25) + [order:order]
    }

    private void issue(Map work) {
        w.login('warehouse')
        w.go(work.url)
        w.submit('form[action*="/gudang/bahan/"][action$="/issue"]', [quantity:work.demand])
        w.login('operator')
        w.go(work.url)
        List links = w.js('''
            return [...document.querySelectorAll('#penerimaan-bahan a')].map(a=>new URL(a.href).pathname)
                .filter(path=>new RegExp('^/serah-terima-bahan/[0-9]+$').test(path));
        ''') as List
        links.each { String link ->
            w.go(link)
            if (w.exists('form[action$="/terima"]')) {
                String amount = w.js('return document.querySelector(\'form[action$="/terima"]\').elements.quantity.max;') as String
                w.submit('form[action$="/terima"]', [quantity:amount, notes:'Fisik simulasi diterima lengkap oleh operator.'])
            }
        }
        w.go(work.url)
        w.includes('.detail-title', 'Siap dikerjakan')
    }

    private Map readyForQc() {
        Map work = spk()
        w.login('operator')
        w.go(work.url)
        assert !w.exists('form[action$="/start"]')
        issue(work)
        startStage(work)
        work
    }

    private void startStage(Map work) {
        w.login('operator')
        w.go(work.url)
        w.submit('.stage-card form[action$="/start"]')
        w.submit('.stage-card form[action$="/submit"]', [quantity:work.quantity, notes:'Hasil siap diperiksa.'])
        w.includes('.detail-title', 'Menunggu QC')
    }

    private Map qc() {
        Map work = readyForQc()
        inspect(work, true)
        work
    }

    private void inspect(Map work, boolean rework = false) {
        String inspect = '.stage-card form[action$="/inspect"]'
        w.login('qc')
        w.go(work.url)
        if (rework) {
            w.submit(inspect, [passed:work.quantity+1, failed:0], '', true)
            w.includes('[data-flash-error]', 'melebihi')
        }
        w.submit(inspect, [passed:work.quantity-(rework ? 1 : 0), failed:rework ? 1 : 0,
            defect:rework ? 'Lem terlepas' : '', cause:rework ? 'proses' : '', notes:'Pemeriksaan Katalon.'])
        if (rework) {
            assert w.text('.stage-counts span:nth-child(3) strong') == '1'
            w.login('operator')
            w.go(work.url)
            String form = '.stage-card form[action$="/submit"]'
            w.submit(form, [parent_id:w.option(form,'parent_id'), quantity:1, notes:'Perekatan ulang satu produk.'])
            w.login('qc')
            w.go(work.url)
            w.submit(inspect, [passed:1, failed:0, notes:'Lolos setelah perekatan ulang.'])
        }
        // The first checkpoint and its rework are complete. Inspect the penali
        // deposit and the final pre-packing checkpoint before warehouse receipt.
        for (int checkpoint = 1; checkpoint < 3; checkpoint++) {
            startStage(work)
            w.login('qc')
            w.go(work.url)
            w.submit(inspect, [passed:work.quantity, failed:0, notes:'Pemeriksaan titik QC berikutnya.'])
        }
        assert w.text('.detail-overview > div:nth-child(2) dd') == work.quantity+' pcs'
    }

    private void receiveWork(Map work) {
        w.login('production')
        w.go(work.url)
        w.submit('form[action*="/produksi/serah-hasil/"]', [quantity:work.quantity, notes:'Hasil baik simulasi diserahkan untuk pemeriksaan Gudang.'])
        w.login('clerk')
        w.go(work.url)
        w.submit('form[action*="/gudang/hasil/"]', [quantity:work.quantity,notes:'Jumlah fisik sesuai QC final.'])
        w.includes('.detail-title', 'Hasil diterima Gudang')
    }

    private void customCompleted() {
        Map work = qc()
        receiveWork(work)
        Map order = work.order
        w.go(order.url)
        assert !w.exists('form[action*="/gudang/pengeluaran/"]')
        w.login('sales')
        payment(order, 20000)
        w.login('clerk')
        dispatch(order, 10, 'delivery')
        w.includes('.detail-title', 'Dikirim')
        w.login('sales')
        w.go(order.url)
        receiveShipment('pengantar')
        w.includes('.detail-title', 'Selesai')
    }

    private String inventoryItem(String label) {
        w.go(inventory+'?q='+URLEncoder.encode(label,'UTF-8'))
        w.link('tbody a.document-link', label)
    }

    private BigDecimal available(String path) {
        w.go(path)
        String amount = w.js('''
            const labels = [...document.querySelectorAll('.metric small, .stat-card small, .metric span, .metric dt')];
            const label = labels.find(item => item.textContent.trim() === 'Tersedia');
            if (!label) throw new Error('Saldo tersedia tidak ditemukan');
            return label.closest('.metric,.stat-card').querySelector('strong').textContent;
        ''') as String
        amount.replaceAll(/[^0-9,.-]/,'').replace('.','').replace(',','.') as BigDecimal
    }

    private void procurement(int quantity, boolean partial = false) {
        w.login('warehouse')
        String location = inventoryItem(supply)
        BigDecimal before = available(location)
        w.go(purchases+'/buat')
        String create = 'form[action$="/gudang/pengadaan"][method="post"]'
        w.submit(create, [supplier_id:w.option(create,'supplier_id','PT Kertas Nusantara'),
            expected_date:due, reason:'Kebutuhan simulasi Katalon '+runId, channel:'WhatsApp',
            'lines[0][item_id]':w.option(create,'lines[0][item_id]',supply),
            'lines[0][quantity]':quantity, 'lines[0][unit_price]':1200])
        String order = w.path()
        String number = w.text('h1')
        assert number.startsWith('PO-')
        KeywordUtil.logInfo('Pengadaan ' + number)
        w.login('assistant')
        w.go(order)
        w.submit('form[action$="/review"]', [reason:'Kebutuhan dan jumlah diperiksa.'], 'accept')
        w.submit('form[action$="/contact"]', [channel:'WhatsApp',contact:'Supplier simulasi'], 'dispatch')
        w.login('warehouse')
        w.go(order)
        String receive = 'form[action*="/gudang/penerimaan/"]'
        if (partial) {
            w.submit(receive, [accepted:quantity-2, rejected:2, rejection_reason:'Kertas basah', notes:'Cek fisik penerimaan parsial.'])
            assert available(location) == before + quantity - 2
            w.go(order)
            w.submit(receive, [accepted:2, rejected:0, notes:'Pengganti tiba dan layak.'])
        } else w.submit(receive, [accepted:quantity, rejected:0, notes:'Seluruh bahan diterima layak.'])
        assert available(location) == before + quantity
    }

    private void restock() {
        procurement(8)
        String product = inventoryItem(restockProduct)
        BigDecimal before = available(product)
        w.submit('form[action$="/restock"]', [quantity:8, reason:'Restock di bawah batas stok.'])
        Map work = makeWork(restockProduct, 8, supply)
        assert work.demand == 5
        issue(work)
        startStage(work)
        inspect(work)
        receiveWork(work)
        assert available(product) == before + 8
        w.login('operator')
        w.go(work.url)
        w.submit('form[action$="/realisasi"]', [consumed:work.demand, waste:0])
        w.login('production')
        w.go(work.url)
        w.submit('form[action$="/tutup"]', [reason:'Bahan yang diserahkan dan dipakai sudah direkonsiliasi.'])
        w.includes('.detail-title', 'Selesai')
    }

    private void shipping() {
        Map order = createOrder('ready', 'expedition', 10, 20000)
        payment(order, 45000, 'confirm_order')
        w.login('clerk')
        dispatch(order, 6, 'expedition')
        dispatch(order, 4, 'expedition')
        w.includes('.detail-title', 'Dikirim')
        assert !w.exists('form[action$="/diterima"]')
        w.login('sales')
        w.go(order.url)
        receiveShipment('resi')
        w.includes('.detail-title', 'Dikirim')
        receiveShipment('whatsapp')
        w.includes('.detail-title', 'Selesai')
        w.login('clerk')
        w.go(order.url)
        w.submit('form[action*="/gudang/retur-pelanggan/"]', [quantity:1, accepted:1, reason:'Barang kembali dan layak setelah pemeriksaan.'])
        w.includes('#retur-pelanggan', 'Retur 1 pcs')
        w.login('sales')
        w.go(order.url)
        w.submit('#catat-refund form', [amount:2500, method:'cash', reference:'KS-REFUND-'+runId, notes:'Pengembalian dana aktual simulasi.'], 'received')
        w.includes('main', 'Rp2.500')
    }

    private void reports() {
        Map order = ready('pickup')
        w.login('sales')
        w.go(order.url)
        String invoice = w.link('a[href*="/dokumen/invoice/"]')
        w.go(invoice)
        w.includes('body', order.number)
        w.includes('body', 'Rp25.000')
        w.go(order.url)
        w.go(w.link('a[href*="/dokumen/delivery/"]'))
        w.includes('body', order.number)
        w.go('/penjualan/katalog')
        List pdf = w.response('/penjualan/katalog/pdf?scope=filtered&q=KS-STOK')
        assert pdf[0] == 200 && pdf[2].contains('application/pdf') && pdf[1].startsWith('%PDF')
        w.login('leader')
        w.go('/laporan?module=sales&type=ready')
        List csv = w.response('/laporan?module=sales&type=ready&export=csv')
        assert csv[0] == 200 && csv[1].contains(order.number) && csv[1].contains('25000')
        assert w.status('/laporan?module=production') == 200
        assert w.status('/laporan?module=warehouse') == 200
    }

    private void ui() {
        w.login('sales')
        w.go(orders+'/buat')
        boolean required = w.js('return document.querySelector("[name=customer_id]").required;') as boolean
        assert required
        w.submit('[data-order-form]', [customer_id:''], '', true)
        w.includes('[data-flash-error]', 'pelanggan')
        w.go('/master/customers')
        WebUI.click(w.css('[data-dialog-open="tambah-kontak"]'))
        assert w.exists('#tambah-kontak[open]')
        WebUI.sendKeys(w.css('#tambah-kontak input[name=name]'), Keys.chord(Keys.ESCAPE))
        assert WebUI.waitForElementNotPresent(w.css('#tambah-kontak[open]'), w.timeout)
        assert w.js('return document.activeElement.dataset.dialogOpen === "tambah-kontak";')
        for (Dimension size : [new Dimension(1366,768), new Dimension(1920,1080), new Dimension(390,844)]) {
            DriverFactory.getWebDriver().manage().window().setSize(size)
            assert w.js('return document.documentElement.scrollWidth <= innerWidth + 1;')
        }
        w.go(orders+'?q=nomor-yang-tidak-ada')
        w.includes('main', 'Tidak ada pesanan yang sesuai')
    }
}
