<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\Item;
use App\Models\MaterialRequirement;
use App\Models\Order;
use App\Models\OrderRevision;
use App\Models\Payment;
use App\Models\ProductionRequest;
use App\Models\PurchaseOrder;
use App\Models\QcSubmission;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\Format;
use App\Support\MaterialPurchasePlan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DashboardController extends Controller
{
    public function index(Request $r)
    {
        $user = $r->user();
        if ($user->can('reports.all')) {
            $pendingPurchases = PurchaseOrder::awaitingApproval()->count();
            $approvedPurchases = PurchaseOrder::where('status', 'supplier')->count();
            $activeWorks = WorkOrder::where('status', '!=', 'closed')->count();

            return view('management-dashboard', compact('pendingPurchases', 'approvedPurchases', 'activeWorks'));
        }
        if ($user->can('settings.manage')) {
            return redirect()->route('settings');
        }

        $role = $user->role;
        $orders = collect();
        if ($user->canAny(['sales.view', 'warehouse.execute'])) {
            $orders = Order::with(['lines.reservation', 'lines.item', 'payments', 'agreements', 'shipments'])
                ->when($user->cannot('sales.view'), fn ($query) => $query->whereIn('status', ['confirmed', 'completed']))
                ->latest('id')->get();
        }
        $works = $user->canAny(['production.view', 'warehouse.execute'])
            ? WorkOrder::with(['stages.submissions', 'scheduleSlot'])->where('status', '!=', 'closed')
                ->when($role === 'operator', fn ($query) => $query->where('operator_id', $user->id))->get()
            : collect();
        $low = $user->can('warehouse.view') ? Item::where('kind', 'material')->stockCondition('attention')->count() : 0;
        $awaitingMaterials = $user->can('warehouse.execute') ? MaterialRequirement::awaitingIssue()->distinct()->count('work_order_id') : 0;
        $needs = $user->can('production.manage')
            ? ProductionRequest::with(['workOrders', 'orderLine.order'])->get()->filter(fn ($n) => $n->remaining > 0 && (! $n->orderLine || $n->orderLine->order->status === 'confirmed'))
            : collect();
        $qc = $user->can('quality.manage') ? (int) QcSubmission::whereHas('stage', fn ($q) => $q->where('requires_qc', true)
            ->whereHas('workOrder', fn ($w) => $w->where('status', '!=', 'closed')))
            ->selectRaw('COALESCE(SUM(quantity - reviewed),0) as total')->value('total') : 0;
        $scrapProposedCount = $works->sum(fn ($w) => $w->stages->sum(fn ($s) => $s->submissions->sum('scrap_proposed')));
        $reworkActiveUnits = $works->sum(fn ($w) => $w->stages->sum(fn ($s) => $s->submissions->sum(fn ($sub) => $sub->availableForRework())));
        $pendingQcUnits = $works->sum(fn ($w) => $w->stages->sum(fn ($s) => $s->pending));
        $readyHandoverSpks = $works->filter(fn ($w) => $w->final_passed > $w->received)->count();
        $readyHandoverUnits = $works->sum(fn ($w) => max(0, $w->final_passed - $w->received));
        $revisionsPending = $user->can('production.manage') ? OrderRevision::where('status', 'pending')->count() : 0;
        $pendingPayments = $user->can('sales.view') ? Payment::where('status', 'pending')->count() : 0;
        $openPurchases = $user->can('warehouse.view') ? PurchaseOrder::whereIn('status', PurchaseOrder::OPEN_SENT)->count() : 0;
        $readyOrders = $user->can('warehouse.execute')
            ? $orders->where('status', 'confirmed')->filter(fn ($order) => $order->outstanding === 0 && $order->available_to_ship > 0)->count()
            : 0;
        $month = $orders->filter(fn ($o) => $o->confirmed_at?->isCurrentMonth() && in_array($o->status, ['confirmed', 'completed']));
        $cards = match ($role) {
            'sales' => [
                ['label' => 'Menunggu kesepakatan', 'value' => $orders->where('type', 'custom')->where('status', 'draft')->filter(fn ($o) => ! $o->current_agreement)->count(), 'icon' => 'edit', 'note' => 'Desain & spek Custom', 'tone' => 'purple', 'href' => route('orders.index', ['type' => 'custom', 'tindak_lanjut' => 'sepakat'])],
                ['label' => 'Menunggu pembayaran', 'value' => $orders->whereNotIn('status', ['cancelled', 'completed'])->filter(fn ($o) => $o->outstanding > 0)->count(), 'icon' => 'wallet', 'note' => 'Belum lunas / DP', 'tone' => 'yellow', 'href' => route('orders.index', ['pembayaran' => 'belum_lunas'])],
                ['label' => 'Dalam produksi', 'value' => $orders->where('type', 'custom')->whereIn('status', ['confirmed', 'revision'])->filter(fn ($o) => $o->available_to_ship <= 0 && $o->lines->sum('delivered') < $o->lines->sum('quantity'))->count(), 'icon' => 'factory', 'note' => 'Pantau estimasi selesai', 'tone' => 'blue', 'href' => route('orders.index', ['type' => 'custom', 'tindak_lanjut' => 'produksi'])],
                ['label' => 'Siap diserahkan', 'value' => $orders->where('status', 'confirmed')->filter(fn ($o) => $o->outstanding === 0 && $o->available_to_ship > 0)->count(), 'icon' => 'box', 'note' => 'Lunas & stok siap', 'tone' => 'green', 'href' => route('orders.index', ['tindak_lanjut' => 'siap_serah'])],
                ['label' => 'Dikirim · Menunggu terima', 'value' => $orders->where('status', 'confirmed')->sum(fn ($o) => $o->shipments->where('awaiting_receipt')->count()), 'icon' => 'truck', 'note' => 'Konfirmasi penerimaan', 'tone' => 'blue', 'href' => route('orders.index', ['penerimaan' => 'menunggu'])],
            ],
            'production' => [
                ['label' => 'Belum ada SPK', 'value' => $needs->count(), 'icon' => 'clipboard', 'note' => 'Kebutuhan siap diterbitkan', 'tone' => 'blue', 'href' => route('production.index', ['status' => 'needs'])],
                ['label' => 'Menunggu bahan', 'value' => $works->where('status', 'materials')->count(), 'icon' => 'box', 'note' => 'Tunggu STB Gudang', 'tone' => 'yellow', 'href' => route('production.index', ['status' => 'materials'])],
                ['label' => 'Pekerjaan berjalan', 'value' => $works->whereIn('status', ['ready', 'running'])->count(), 'icon' => 'factory', 'note' => 'SPK aktif di lantai kerja', 'tone' => 'blue', 'href' => route('production.index', ['status' => 'running'])],
                ['label' => 'Kendala / terlambat', 'value' => $works->filter(fn ($w) => $w->due_date->lt(today()) || $w->stages->sum(fn ($s) => $s->rework) > 0 || $w->stages->sum(fn ($s) => $s->submissions->sum('scrap_proposed')) > 0)->count(), 'icon' => 'clock', 'note' => $scrapProposedCount > 0 ? $scrapProposedCount.' usulan rusak perlu keputusan' : 'Lewat tenggat atau rework', 'tone' => 'red', 'href' => route('production.index', ['status' => $scrapProposedCount > 0 ? 'scrap' : 'open'])],
                ['label' => 'Siap diserahkan', 'value' => $readyHandoverSpks, 'icon' => 'check', 'note' => $readyHandoverUnits.' pcs lolos QC final', 'tone' => 'green', 'href' => route('production.index', ['status' => 'handover'])],
            ],
            'operator' => [
                ['label' => 'Pekerjaan aktif', 'value' => $works->whereIn('status', ['ready', 'running'])->count(), 'icon' => 'factory', 'note' => 'SPK ditugaskan ke saya', 'tone' => 'blue', 'href' => route('production.index', ['status' => 'open'])],
                ['label' => 'Menunggu bahan', 'value' => $works->where('status', 'materials')->count(), 'icon' => 'box', 'note' => 'Tunggu penerimaan STB', 'tone' => 'yellow', 'href' => route('production.index', ['status' => 'materials'])],
                ['label' => 'Perlu perbaikan', 'value' => $reworkActiveUnits, 'icon' => 'tool', 'note' => 'Unit gagal QC untuk rework', 'tone' => 'purple', 'href' => route('production.index', ['status' => 'rework'])],
                ['label' => 'Lolos QC akhir', 'value' => $readyHandoverUnits, 'icon' => 'check', 'note' => 'Menunggu serah ke Gudang', 'tone' => 'green', 'href' => route('production.index', ['status' => 'handover'])],
            ],
            'qc' => [
                ['label' => 'Antrean QC', 'value' => $qc, 'icon' => 'check', 'note' => 'Setoran menunggu diperiksa', 'tone' => 'blue', 'href' => route('quality.index')],
                ['label' => 'Perlu perbaikan', 'value' => $reworkActiveUnits, 'icon' => 'tool', 'note' => 'Menunggu setoran ulang Operator', 'tone' => 'yellow', 'href' => route('quality.index', ['history' => 1])],
                ['label' => 'Usulan rusak', 'value' => $scrapProposedCount, 'icon' => 'clock', 'note' => 'Menunggu keputusan Kepala Produksi', 'tone' => 'purple', 'href' => route('quality.index', ['history' => 1])],
                ['label' => 'Lolos QC akhir', 'value' => $readyHandoverUnits, 'icon' => 'box', 'note' => 'Siap diserahkan ke Gudang', 'tone' => 'green', 'href' => route('quality.index', ['history' => 1])],
            ],
            default => [
                ['label' => 'Stok di bawah minimum', 'value' => $low, 'icon' => 'box', 'note' => $low ? 'Periksa saldo & pasokan' : 'Semua aman', 'tone' => 'yellow', 'href' => route('inventory.index', ['kind' => 'material', 'filter' => 'attention'])],
                ['label' => 'Pengadaan aktif', 'value' => $openPurchases, 'icon' => 'truck', 'note' => 'PO menunggu supplier', 'tone' => 'blue', 'href' => $user->can('warehouse.manage') ? route('purchases.index') : route('warehouse.tasks', ['group' => 'in', 'tab' => 'pembelian'])],
                ['label' => 'Kebutuhan bahan', 'value' => $awaitingMaterials, 'icon' => 'factory', 'note' => 'SPK menunggu bahan', 'tone' => 'purple', 'href' => route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan'])],
                ['label' => 'Barang siap diterima', 'value' => $openPurchases + $readyHandoverSpks, 'icon' => 'clipboard', 'note' => 'PO & hasil lolos QC', 'tone' => 'blue', 'href' => route('warehouse.tasks', ['group' => 'in', 'tab' => $readyHandoverSpks > 0 ? 'produksi' : 'pembelian'])],
                ['label' => 'Barang siap diserahkan', 'value' => $readyOrders, 'icon' => 'bag', 'note' => 'Pesanan lunas & siap', 'tone' => 'green', 'href' => route('warehouse.tasks', ['group' => 'out', 'tab' => 'pelanggan'])],
            ],
        };
        $priorities = [];
        if ($role === 'production' && $revisionCount = OrderRevision::where('status', 'pending')->count()) {
            $priorities[] = ['icon' => 'edit', 'tone' => 'yellow', 'title' => $revisionCount.' revisi Custom perlu ditinjau', 'description' => 'Nilai dampak pekerjaan dan bahan sebelum memutuskan perubahan.', 'href' => route('production.index')];
        }
        if ($user->can('sales.manage')) {
            $activeOrders = $orders->whereNotIn('status', ['completed', 'cancelled']);
            $overdueOrders = $activeOrders->filter(fn ($o) => $o->due_date?->lt(today()))->count();
            $soonOrders = $activeOrders->filter(fn ($o) => $o->due_date?->between(today(), today()->addDays(2)))->count();
            if ($overdueOrders || $soonOrders) {
                $parts = array_filter([
                    $overdueOrders ? $overdueOrders.' pesanan melewati tenggat' : null,
                    $soonOrders ? $soonOrders.' pesanan tenggat ≤ 2 hari' : null,
                ]);
                $priorities[] = ['icon' => 'clock', 'tone' => $overdueOrders ? 'red' : 'yellow', 'title' => implode(' · ', $parts),
                    'description' => 'Tinjau pesanan yang mendekati atau melewati tanggal target selesai.', 'href' => route('orders.index')];
            }
            $pendingReceipts = $orders->where('status', 'confirmed')->sum(fn ($order) => $order->shipments->where('awaiting_receipt')->count());
            if ($pendingReceipts) {
                $priorities[] = ['icon' => 'truck', 'tone' => 'blue', 'title' => $pendingReceipts.' pengiriman menunggu konfirmasi pelanggan',
                    'description' => 'Catat penerimaan sesuai nomor surat jalan.', 'href' => route('orders.index', ['penerimaan' => 'menunggu'])];
            }
            $readyToConfirm = $orders->filter(fn ($order) => $order->can_confirm);
            if ($readyToConfirm->isNotEmpty()) {
                $priorities[] = ['icon' => 'check', 'tone' => 'green', 'title' => $readyToConfirm->count().' pesanan siap disahkan',
                    'description' => $readyToConfirm->take(3)->pluck('number')->join(', '), 'href' => route('orders.index', ['status' => 'draft'])];
            }
            if ($pendingPayments) {
                $priorities[] = ['icon' => 'wallet', 'tone' => 'yellow', 'title' => $pendingPayments.' bukti menunggu konfirmasi', 'description' => 'Konfirmasi dari riwayat pembayaran pesanan setelah dana diterima.', 'href' => route('orders.index', ['status' => 'draft'])];
            }
            $unpaid = $orders->where('status', 'confirmed')->filter(fn ($o) => $o->outstanding > 0);
            if ($unpaid->count()) {
                $priorities[] = ['icon' => 'clock', 'tone' => 'blue', 'title' => $unpaid->count().' pesanan belum lunas', 'description' => 'Catat pelunasan sebelum penyerahan barang.', 'href' => route('orders.index', ['status' => 'confirmed'])];
            }
            $readyCustom = $orders->where('type', 'custom')->where('status', 'confirmed')->filter(fn ($order) => $order->available_to_ship > 0 && $order->outstanding === 0)->count();
            if ($readyCustom) {
                $priorities[] = ['icon' => 'box', 'tone' => 'green', 'title' => $readyCustom.' pesanan Custom siap diserahkan',
                    'description' => 'Hasil produksi tersedia dan pembayaran lunas.', 'href' => route('orders.index', ['type' => 'custom', 'status' => 'confirmed'])];
            }
        }
        if (in_array($role, ['production', 'operator', 'qc'], true)) {
            $overdueWorks = $works->filter(fn ($w) => $w->due_date->lt(today()))->count();
            $soonWorks = $works->filter(fn ($w) => $w->due_date->between(today(), today()->addDays(2)))->count();
            $matDueWorks = $works->filter(fn ($w) => $w->status === 'materials' && $w->scheduleSlot?->material_due_date && $w->scheduleSlot->material_due_date->lte(today()->addDays(2)))->count();
            if ($overdueWorks || $soonWorks || $matDueWorks) {
                $parts = array_filter([
                    $overdueWorks ? $overdueWorks.' SPK terlambat' : null,
                    $soonWorks ? $soonWorks.' SPK tenggat ≤ 2 hari' : null,
                    $matDueWorks ? $matDueWorks.' SPK tenggat bahan ≤ 2 hari' : null,
                ]);
                $priorities[] = ['icon' => 'clock', 'tone' => $overdueWorks ? 'red' : 'yellow', 'title' => implode(' · ', $parts),
                    'description' => 'Periksa jadwal SPK dan kesiapan bahan agar tidak menghambat penyerahan.', 'href' => route('production.index')];
            }
            $readyWorks = $works->where('status', 'ready')->count();
            $materialsWorks = $works->where('status', 'materials')->count();
            if ($revisionsPending) {
                $priorities[] = ['icon' => 'clipboard', 'tone' => 'purple', 'title' => $revisionsPending.' revisi Custom menunggu keputusan',
                    'description' => 'Nilai dampak pekerjaan, bahan, dan penutupan SPK sebelum melanjutkan versi baru.', 'href' => route('production.index')];
            }
            if ($readyWorks && in_array($role, ['production', 'operator'], true)) {
                $priorities[] = ['icon' => 'factory', 'tone' => 'blue', 'title' => $readyWorks.' SPK siap mulai',
                    'description' => 'Seluruh bahan awal sudah diterima Produksi.', 'href' => route('production.index', ['status' => 'ready'])];
            }
            if ($materialsWorks && in_array($role, ['production', 'operator'], true)) {
                $priorities[] = ['icon' => 'box', 'tone' => 'yellow', 'title' => $materialsWorks.' SPK menunggu penerimaan bahan',
                    'description' => 'Pantau pengeluaran Gudang dan konfirmasi penerimaan fisik STB.', 'href' => route('production.index', ['status' => 'materials'])];
            }
            if ($role === 'qc' && $qc) {
                $priorities[] = ['icon' => 'check', 'tone' => 'purple', 'title' => $qc.' unit dalam antrean QC',
                    'description' => 'Periksa hasil setoran finishing pelipat, penali, sebelum packing, atau rework.', 'href' => route('quality.index')];
            } elseif ($pendingQcUnits && $role !== 'qc') {
                $priorities[] = ['icon' => 'check', 'tone' => 'purple', 'title' => $pendingQcUnits.' unit dalam antrean QC',
                    'description' => 'Menunggu hasil pemeriksaan Staf QC pada titik wajib.', 'href' => route('production.index', ['status' => 'qc'])];
            }
            if ($reworkActiveUnits) {
                $priorities[] = ['icon' => 'tool', 'tone' => 'yellow', 'title' => $reworkActiveUnits.' unit rework aktif',
                    'description' => 'Periksa cacat dan ajukan perbaikan ke QC ulang atau usulan rusak.', 'href' => route('production.index', ['status' => 'rework'])];
            }
            if ($scrapProposedCount) {
                $priorities[] = ['icon' => 'clock', 'tone' => 'yellow', 'title' => $scrapProposedCount.' unit usulan rusak permanen',
                    'description' => $role === 'production' ? 'Tinjau usulan QC untuk ditetapkan rusak atau dikembalikan ke rework.' : 'Menunggu keputusan Kepala Produksi.', 'href' => route('production.index', ['status' => 'scrap'])];
            }
            if ($readyHandoverSpks) {
                $priorities[] = ['icon' => 'clipboard', 'tone' => 'green', 'title' => $readyHandoverSpks.' SPK siap serah hasil (STH)',
                    'description' => $readyHandoverUnits.' pcs lolos QC final menunggu dokumen STH atau penerimaan Gudang.', 'href' => route('production.index', ['status' => 'handover'])];
            }
            if ($role === 'production' && $needs->isNotEmpty()) {
                $priorities[] = ['icon' => 'clipboard', 'tone' => 'blue', 'title' => $needs->count().' kebutuhan siap diterbitkan SPK',
                    'description' => 'Susun rencana bahan dan tetapkan operator penanggung jawab.', 'href' => route('production.index', ['status' => 'needs'])];
            }
        }
        if ($user->can('warehouse.execute')) {
            $matAlertWorks = $works->filter(fn ($w) => $w->status === 'materials'
                && (($w->scheduleSlot?->material_due_date && $w->scheduleSlot->material_due_date->lte(today()->addDays(2))) || $w->due_date->lte(today()->addDays(2))))->count();
            if ($awaitingMaterials) {
                $priorities[] = [
                    'icon' => $matAlertWorks ? 'clock' : 'factory',
                    'tone' => 'yellow',
                    'title' => $matAlertWorks
                        ? $awaitingMaterials.' SPK menunggu bahan ('.$matAlertWorks.' dekat/lewat tenggat)'
                        : $awaitingMaterials.' SPK menunggu bahan',
                    'description' => $matAlertWorks
                        ? 'Prioritaskan pengeluaran bahan sesuai kebutuhan dan tenggat SPK.'
                        : 'Siapkan bahan sesuai kebutuhan SPK.',
                    'href' => route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan']),
                ];
            }
            if ($readyOrders) {
                $priorities[] = ['icon' => 'truck', 'tone' => 'blue', 'title' => $readyOrders.' pesanan siap dikeluarkan',
                    'description' => 'Periksa jumlah dan metode penyerahan sebelum membuat surat jalan.', 'href' => route('warehouse.tasks', ['group' => 'out', 'tab' => 'pelanggan']).'#pengiriman'];
            }
            if ($readyOutputs = $works->filter(fn ($work) => $work->final_passed > $work->received)->count()) {
                $priorities[] = ['icon' => 'box', 'tone' => 'green', 'title' => $readyOutputs.' SPK memiliki hasil siap diterima',
                    'description' => 'Terima fisik hasil yang lolos QC final.', 'href' => route('warehouse.tasks', ['group' => 'in', 'tab' => 'produksi'])];
            }
        }
        if ($user->can('purchase.request')) {
            $materials = Item::where('kind', 'material')->orderBy('name')->get();
            $plans = MaterialPurchasePlan::forItems($materials);
            $supplies = $materials->filter(fn ($item) => $plans[$item->id]['deadline_gap'] > 0 || $plans[$item->id]['overdue'] > 0
                || $plans[$item->id]['suggested'] > 0 || in_array($item->stock_state, ['empty', 'low']))
                ->sortBy(fn ($item) => match (true) {
                    $plans[$item->id]['deadline_gap'] > 0 || $plans[$item->id]['overdue'] > 0 => 0,
                    $item->stock_state === 'empty' => 1,
                    $item->stock_state === 'low' => 2,
                    default => 3,
                });
            foreach ($supplies->take(4) as $item) {
                $plan = $plans[$item->id];
                $notes = [Item::STOCK_LABELS[$item->stock_state].' · '.Format::qty($item->available).' '.$item->unit];
                if ($plan['suggested'] > 0) {
                    $notes[] = 'Saran beli '.Format::qty($plan['suggested']).' '.$item->unit;
                }
                if ($plan['deadline_gap'] > 0 || $plan['overdue'] > 0) {
                    $notes[] = 'Periksa tenggat pasokan';
                }
                $priorities[] = ['icon' => 'box', 'tone' => 'yellow', 'title' => $item->name, 'description' => implode(' · ', $notes),
                    'href' => route('inventory.show', $item).'#rencana-pasokan'];
            }
        }
        if (in_array($role, ['warehouse', 'clerk']) && $openPurchases) {
            $openPoList = PurchaseOrder::with('lines')->whereIn('status', PurchaseOrder::OPEN_SENT)->get()
                ->filter(fn ($po) => $po->lines->sum(fn ($l) => max(0, (float) $l->quantity - (float) $l->accepted)) > 0);
            $overduePos = $openPoList->filter(fn ($po) => $po->expected_date->lt(today()))->count();
            $soonPos = $openPoList->filter(fn ($po) => $po->expected_date->between(today(), today()->addDays(2)))->count();
            $poHref = $user->can('warehouse.manage')
                ? route('purchases.index')
                : route('warehouse.tasks', ['group' => 'in', 'tab' => 'pembelian']);
            $poParts = array_filter([
                $overduePos ? $overduePos.' melewati perkiraan tiba' : null,
                $soonPos ? $soonPos.' tiba ≤ 2 hari' : null,
            ]);
            $priorities[] = [
                'icon' => $overduePos ? 'clock' : 'truck',
                'tone' => $overduePos ? 'red' : 'blue',
                'title' => $poParts
                    ? $openPurchases.' PO belum terpenuhi ('.implode(' · ', $poParts).')'
                    : $openPurchases.' PO belum terpenuhi',
                'description' => $poParts
                    ? 'Tindak lanjuti penerimaan barang atau koordinasi supplier.'
                    : 'Catat jumlah datang, lolos, dan ditolak.',
                'href' => $poHref,
            ];
        }
        $recent = $orders->take(5);
        $activity = AuditEvent::with('user');
        $activity = match ($role) {
            'sales' => $activity->whereIn('subject_type', ['order', 'payment', 'customers']),
            'production' => $activity->whereIn('subject_type', ['work', 'request']),
            'operator' => $activity->where('subject_type', 'work')->whereIn('subject_id', WorkOrder::where('operator_id', $user->id)->select('id')),
            'qc' => $activity->where('subject_type', 'work')->whereIn('action', ['Hasil tahap diajukan QC', 'Perbaikan diajukan QC ulang', 'QC diperiksa', 'Rusak permanen diusulkan', 'Rusak permanen ditetapkan', 'Usulan rusak ditolak']),
            'warehouse', 'clerk' => $activity->whereIn('subject_type', ['work', 'item', 'request', 'items', 'suppliers'])->whereIn('user_id', User::whereIn('role', ['warehouse', 'clerk'])->select('id')),
        };
        $events = $activity->latest('id')->limit(5)->get();
        $chart = [];
        foreach (range(6, 0) as $ago) {
            $day = today()->subDays($ago);
            $amount = $orders->filter(fn ($o) => $o->confirmed_at?->isSameDay($day) && in_array($o->status, ['confirmed', 'completed']))->sum('total');
            $chart[] = ['label' => $day->translatedFormat('D'), 'amount' => $amount];
        }

        return view('dashboard', compact('cards', 'priorities', 'recent', 'works', 'events', 'chart', 'month', 'role'));
    }

    public function search(Request $r)
    {
        Gate::authorize('workspace.search');
        $term = $r->validate(['q' => 'nullable|string|min:2|max:100'])['q'] ?? null;
        $results = [];
        if ($term === null) {
            return view('search', compact('results', 'term'));
        }
        $q = '%'.$term.'%';
        $user = $r->user();
        if ($user->canAny(['sales.view', 'warehouse.execute'])) {
            $orders = Order::where(fn ($query) => $query->where('number', 'like', $q)->orWhere('title', 'like', $q))
                ->when($user->cannot('sales.view'), fn ($query) => $query->whereIn('status', ['confirmed', 'completed']))->limit(12)->get();
            $results[] = ['label' => $user->can('sales.view') ? 'Pesanan' : 'Pemenuhan pesanan', 'rows' => $orders, 'route' => 'orders.show', 'icon' => 'bag'];
        }
        if ($user->canAny(['production.view', 'warehouse.execute'])) {
            $works = WorkOrder::where('number', 'like', $q)
                ->when($user->role === 'operator', fn ($query) => $query->where('operator_id', $user->id))->limit(12)->get();
            $results[] = ['label' => 'SPK', 'rows' => $works, 'route' => 'production.show', 'icon' => 'factory'];
        }
        if ($user->can('warehouse.view')) {
            $items = Item::where(fn ($query) => $query->where('name', 'like', $q)->orWhere('code', 'like', $q))->limit(12)->get();
            $results[] = ['label' => 'Item persediaan', 'rows' => $items, 'route' => 'inventory.show', 'icon' => 'box'];
        } elseif ($user->canAny(['catalog.view', 'production.manage'])) {
            $isProduction = $user->can('production.manage');
            $items = Item::where('kind', 'product')->when(! $isProduction, fn ($query) => $query->where('active', true))
                ->where(fn ($query) => $query->where('name', 'like', $q)->orWhere('code', 'like', $q))->limit(12)->get();
            $results[] = ['label' => $isProduction ? 'Standar bahan produk' : 'Produk katalog',
                'rows' => $items, 'route' => $isProduction ? 'bom.edit' : 'catalog', 'icon' => 'box'];
        }
        if ($user->can('purchase.view')) {
            $purchases = PurchaseOrder::where('number', 'like', $q)
                ->when($user->cannot('purchase.financial'), fn ($query) => $query->released())->limit(12)->get();
            $results[] = ['label' => 'Pesanan pembelian', 'rows' => $purchases, 'route' => 'purchases.show', 'icon' => 'truck'];
        }

        $results = array_filter($results, fn ($group) => $group['rows']->isNotEmpty());

        return view('search', compact('results', 'term'));
    }
}
