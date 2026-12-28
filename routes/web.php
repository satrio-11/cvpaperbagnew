<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\MasterController;
use App\Http\Controllers\PricingController;
use App\Http\Controllers\ProductionController;
use App\Http\Controllers\ReferenceController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SalesController;
use App\Http\Controllers\WarehouseController;
use App\Http\Controllers\WorkflowController;
use App\Http\Controllers\ScheduleController;
use App\Http\Middleware\ActiveUser;
use App\Support\Settings;
use Illuminate\Support\Facades\Route;

if (app()->environment('testing')) {
    Route::get('/__iscp-test', function () {
        $directory = dirname(config('database.connections.sqlite.database'));
        abort_unless(config('database.default') === 'sqlite' && str_starts_with(basename($directory), 'iscp-ui-')
            && Settings::get('automated_test_fixture') === 'ISCP_AUTOMATED_TEST', 404);

        return response('ISCP_AUTOMATED_TEST')->header('Content-Type', 'text/plain');
    });
}

Route::middleware('guest')->group(function () {
    Route::view('/login', 'auth.login')->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.store');
});
Route::middleware(['auth', ActiveUser::class])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/jadwal-produksi', [ScheduleController::class, 'index'])->can('schedule.view')->name('schedule.index');
    Route::post('/jadwal-produksi', [ScheduleController::class, 'store'])->can('schedule.request')->name('schedule.store');
    Route::post('/jadwal-produksi/antrean', [ScheduleController::class, 'resource'])->can('production.manage')->name('schedule.resource');
    Route::post('/jadwal-produksi/{slot}/keputusan', [ScheduleController::class, 'decide'])->can('production.manage')->name('schedule.decide');
    Route::post('/jadwal-produksi/{slot}/reschedule', [ScheduleController::class, 'reschedule'])->can('production.manage')->name('schedule.reschedule');
    Route::post('/produksi/serah-hasil/{work}', [ScheduleController::class, 'output'])->name('production.output');
    Route::get('/katalog/impor', [WorkflowController::class, 'catalog'])->can('products.manage')->name('catalog.import');
    Route::post('/katalog/impor', [WorkflowController::class, 'import'])->can('products.manage')->name('catalog.import.apply');
    Route::post('/penjualan/desain/{order}', [WorkflowController::class, 'design'])->can('sales.manage')->name('orders.design');
    Route::get('/serah-terima-bahan', [WorkflowController::class, 'transfers'])->can('transfers.view')->name('transfers.index');
    Route::get('/serah-terima-bahan/{transfer}', [WorkflowController::class, 'transfer'])->can('transfers.view')->name('transfers.show');
    Route::post('/serah-terima-bahan/siapkan/{material}', [WorkflowController::class, 'prepare'])->can('warehouse.execute')->name('transfers.prepare');
    Route::post('/serah-terima-bahan/{transfer}/keluar', [WorkflowController::class, 'dispatch'])->can('warehouse.execute')->name('transfers.dispatch');
    Route::post('/serah-terima-bahan/{transfer}/batalkan', [WorkflowController::class, 'cancel'])->can('warehouse.execute')->name('transfers.cancel');
    Route::post('/serah-terima-bahan/baris/{line}/terima', [WorkflowController::class, 'receive'])->name('transfers.receive');
    Route::post('/serah-terima-bahan/baris/{line}/selisih', [WorkflowController::class, 'resolveDiscrepancy'])->can('transfers.discrepancy')->name('transfers.discrepancy');
    Route::get('/pengembalian-bahan', [WorkflowController::class, 'returns'])->can('transfers.view')->name('returns.index');
    Route::get('/pengembalian-bahan/{materialReturn}', [WorkflowController::class, 'returnShow'])->can('transfers.view')->name('returns.show');
    Route::post('/pengembalian-bahan/ajukan/{work}', [WorkflowController::class, 'requestReturn'])->name('returns.request');
    Route::post('/pengembalian-bahan/baris/{line}/terima', [WorkflowController::class, 'receiveReturn'])->can('warehouse.execute')->name('returns.receive');
    Route::post('/pengembalian-bahan/{materialReturn}/batalkan', [WorkflowController::class, 'cancelReturn'])->name('returns.cancel');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/search', [DashboardController::class, 'search'])->name('search');
    Route::get('/referensi/{number}', [ReferenceController::class, 'show'])->name('references.show');
    Route::get('/penjualan/pesanan', [SalesController::class, 'index'])->name('orders.index');
    Route::get('/penjualan/pesanan/buat', [SalesController::class, 'create'])->name('orders.create');
    Route::post('/penjualan/pesanan', [SalesController::class, 'store'])->name('orders.store');
    Route::get('/penjualan/pesanan/{order}', [SalesController::class, 'show'])->name('orders.show');
    Route::post('/penjualan/pesanan/{order}/{action}', [SalesController::class, 'action'])->name('orders.action');
    Route::get('/penjualan/pembayaran', [SalesController::class, 'payments'])->can('payments.view')->name('payments.index');
    Route::post('/penjualan/pembayaran/{payment}/verifikasi', [SalesController::class, 'verify'])->can('payments.verify')->name('payments.verify');
    Route::get('/lampiran/{kind}/{id}', [SalesController::class, 'attachment'])->name('attachments.show');
    Route::get('/penjualan/katalog', [MasterController::class, 'catalog'])->name('catalog');
    Route::get('/penjualan/katalog/pdf', [MasterController::class, 'catalogPdf'])->can('sales.manage')->name('catalog.pdf');
    Route::get('/penjualan/katalog/foto/{item}', [MasterController::class, 'productPhoto'])->name('catalog.photo');
    Route::get('/produksi', [ProductionController::class, 'index'])->name('production.index');
    Route::get('/produksi/kebutuhan/{need}/spk', [ProductionController::class, 'create'])->name('production.create');
    Route::post('/produksi/kebutuhan/{need}/spk', [ProductionController::class, 'store'])->can('production.manage')->name('production.store');
    Route::get('/produksi/spk/{work}', [ProductionController::class, 'show'])->name('production.show');
    Route::post('/produksi/spk/{work}/tutup', [ProductionController::class, 'close'])->can('production.manage')->name('production.close');
    Route::post('/produksi/spk/{work}/bahan-tambahan', [ProductionController::class, 'requestMaterial'])->can('production.manage')->name('production.material.request');
    Route::post('/produksi/bahan-tambahan/{addition}/batalkan', [ProductionController::class, 'cancelMaterial'])->can('production.manage')->name('production.material.cancel');
    Route::post('/produksi/spk/{work}/pengganti', [ProductionController::class, 'replacement'])->can('production.manage')->name('production.replacement');
    Route::post('/produksi/revisi/{revision}', [ProductionController::class, 'decideRevision'])->can('production.manage')->name('revisions.decide');
    Route::post('/produksi/tahap/{stage}/{action}', [ProductionController::class, 'stageAction'])->can('production.operate')->name('stages.action');
    Route::get('/produksi/qc', [ProductionController::class, 'quality'])->name('quality.index');
    Route::post('/produksi/qc/{submission}/{action}', [ProductionController::class, 'qcAction'])->name('quality.action');
    Route::post('/produksi/bahan/{material}/realisasi', [ProductionController::class, 'reconcile'])->can('production.operate')->name('materials.reconcile');
    Route::get('/gudang/persediaan', [WarehouseController::class, 'inventory'])->name('inventory.index');
    Route::get('/gudang/persediaan/{item}', [WarehouseController::class, 'item'])->name('inventory.show');
    Route::post('/gudang/persediaan/{item}/{action}', [WarehouseController::class, 'itemAction'])->can('warehouse.manage')->name('inventory.action');
    Route::get('/gudang/pekerjaan', [WarehouseController::class, 'tasks'])->name('warehouse.tasks');
    Route::post('/gudang/bahan/{material}/{action}', [WarehouseController::class, 'material'])->can('warehouse.execute')->name('warehouse.material');
    Route::post('/gudang/bahan-tambahan/{addition}', [WarehouseController::class, 'issueAddition'])->can('warehouse.execute')->name('warehouse.material.addition');
    Route::post('/gudang/hasil/{work}', [WarehouseController::class, 'output'])->can('warehouse.execute')->name('warehouse.output');
    Route::post('/gudang/pengeluaran/{order}', [WarehouseController::class, 'ship'])->can('warehouse.execute')->name('warehouse.ship');
    Route::post('/gudang/pengeluaran/{order}/surat-jalan', [WarehouseController::class, 'previewShipment'])->can('warehouse.execute')->name('warehouse.ship.preview');
    Route::get('/gudang/surat-jalan/{shipment}/bukti', [WarehouseController::class, 'dispatchProof'])->can('sales.fulfillment')->name('warehouse.ship.proof');
    Route::post('/penjualan/pengiriman/{shipment}/diterima', [SalesController::class, 'confirmReceipt'])->name('shipments.received');
    Route::get('/penjualan/pengiriman/{shipment}/bukti', [SalesController::class, 'receiptProof'])->name('shipments.proof');
    Route::post('/gudang/retur-pelanggan/{line}', [WarehouseController::class, 'customerReturn'])->can('warehouse.execute')->name('warehouse.customer-return');
    Route::get('/gudang/pengadaan', [WarehouseController::class, 'purchases'])->name('purchases.index');
    Route::get('/gudang/pengadaan/buat', [WarehouseController::class, 'createPurchase'])->name('purchases.create');
    Route::post('/gudang/pengadaan', [WarehouseController::class, 'storePurchase'])->can('purchase.request')->name('purchases.store');
    Route::get('/gudang/pengadaan/{purchase}', [WarehouseController::class, 'purchase'])->name('purchases.show');
    Route::post('/gudang/pengadaan/{purchase}/{action}', [WarehouseController::class, 'purchaseAction'])->name('purchases.action');
    Route::post('/gudang/penerimaan/{line}', [WarehouseController::class, 'receivePurchase'])->can('warehouse.execute')->name('purchases.receive');
    Route::get('/gudang/penerimaan/{receipt}/bukti', [WarehouseController::class, 'receiptProof'])->name('purchases.receipt.proof');
    Route::post('/gudang/retur-supplier/{receipt}', [WarehouseController::class, 'supplierReturn'])->can('warehouse.execute')->name('purchases.return');
    Route::get('/master/{kind}', [MasterController::class, 'index'])->name('master.index');
    Route::get('/master/{kind}/buat', [MasterController::class, 'form'])->name('master.create');
    Route::get('/master/{kind}/{id}/ubah', [MasterController::class, 'form'])->name('master.edit');
    Route::post('/master/{kind}/{id?}', [MasterController::class, 'save'])->name('master.save');
    Route::get('/bom', [MasterController::class, 'bomIndex'])->name('bom.index');
    Route::get('/bom/{item}', [MasterController::class, 'bom'])->name('bom.edit');
    Route::post('/bom/{item}', [MasterController::class, 'saveBom'])->name('bom.save');
    Route::get('/pengaturan', [MasterController::class, 'settings'])->name('settings');
    Route::post('/pengaturan', [MasterController::class, 'saveSettings'])->name('settings.save');
    Route::get('/laporan', [ReportController::class, 'index'])->name('reports');
    Route::get('/pengaturan-harga', [PricingController::class, 'index'])->can('prices.manage')->name('pricing.index');
    Route::post('/pengaturan-harga', [PricingController::class, 'store'])->can('prices.manage')->name('pricing.store');
    Route::post('/pengaturan-harga/pembayaran', [PricingController::class, 'policy'])->can('prices.manage')->name('pricing.policy');
    Route::post('/pengaturan-harga/pengiriman', [PricingController::class, 'shippingPolicy'])->can('prices.manage')->name('pricing.shipping');
    Route::get('/dokumen/{kind}/{id}', [DocumentController::class, 'show'])->name('documents.show');
});
