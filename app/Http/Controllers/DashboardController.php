<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\Item;
use App\Models\MaterialDelivery;
use App\Models\MaterialRequirement;
use App\Models\MaterialTransfer;
use App\Models\Order;
use App\Models\OrderRevision;
use App\Models\Payment;
use App\Models\PriceProposal;
use App\Models\ProductionRequest;
use App\Models\PurchaseOrder;
use App\Models\QcInspection;
use App\Models\QcSubmission;
use App\Models\ScheduleResource;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\DailyCapacity;
use App\Services\MaterialDeliveryService;
use App\Support\Access;
use App\Support\DeliveryFlow;
use App\Support\Format;
use App\Support\MaterialPurchasePlan;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DashboardController extends Controller
{
    public function index(Request $r)
    {
        $user = $r->user();
        $role = $user->role;

        if ($user->can('reports.all')) {
            return $this->managementDashboard($role);
        }
        if ($user->can('settings.manage')) {
            return $this->adminDashboard();
        }

        $orders = collect();
        if ($user->canAny(['sales.view', 'warehouse.execute'])) {
            $orders = Order::with(['lines.reservation', 'lines.item', 'payments', 'agreements', 'shipments'])
                ->when($user->cannot('sales.view'), fn ($query) => $query->whereIn('status', ['confirmed', 'completed']))
                ->latest('id')->get();
        }

        $works = $user->canAny(['production.view', 'warehouse.view'])
            ? WorkOrder::with([
                'productionRequest.item',
                'operator',
                'stages.submissions.reworks',
                'scheduleSlot.allocations',
                'outputHandovers.receipts',
            ])
                ->where('status', '!=', 'closed')
                ->when($role === 'operator', fn ($query) => $query->where('operator_id', $user->id))
                ->get()
            : collect();

        $low = $user->can('warehouse.view') ? Item::where('kind', 'material')->stockCondition('attention')->count() : 0;
        $lowProducts = $user->can('warehouse.view') ? Item::where('kind', 'product')->stockCondition('attention')->count() : 0;
        $awaitingMaterials = $user->can('warehouse.view') ? MaterialRequirement::awaitingIssue()->distinct()->count('work_order_id') : 0;
        $needs = $user->can('production.manage')
            ? ProductionRequest::with(['workOrders', 'orderLine.order'])->get()->filter(fn ($n) => $n->remaining > 0 && (! $n->orderLine || $n->orderLine->order->status === 'confirmed'))
            : collect();

        // QC canonical metrics (never mixing submissions count with pcs count)
        $pendingQcSubmissions = $user->can('quality.manage')
            ? QcSubmission::with(['stage.workOrder.productionRequest.item', 'stage.workOrder.operator', 'submitter'])
                ->whereHas('stage', fn ($q) => $q->where('requires_qc', true)->whereHas('workOrder', fn ($w) => $w->where('status', '!=', 'closed')))
                ->whereColumn('quantity', '>', 'reviewed')
                ->oldest()
                ->orderBy('id')
                ->get()
            : collect();
        $qc = (int) $pendingQcSubmissions->sum(fn ($s) => max(0, (int) $s->quantity - (int) $s->reviewed));
        $qcSubmissionCount = $pendingQcSubmissions->count();

        $scrapProposedCount = $works->sum(fn ($w) => $w->stages->sum(fn ($s) => $s->submissions->sum('scrap_proposed')));
        $scrapProposedSubCount = $works->sum(fn ($w) => $w->stages->sum(fn ($s) => $s->submissions->where('scrap_proposed', '>', 0)->count()));
        $reworkActiveUnits = $works->sum(fn ($w) => $w->stages->sum(fn ($s) => $s->submissions->sum(fn ($sub) => $sub->availableForRework())));
        $reworkSubmissionsCount = $works->sum(fn ($w) => $w->stages->sum(fn ($s) => $s->submissions->filter(fn ($sub) => $sub->availableForRework() > 0)->count()));
        $reworkWorksCount = $works->filter(fn ($w) => $w->stages->sum(fn ($s) => $s->submissions->sum(fn ($sub) => $sub->availableForRework())) > 0)->count();
        $pendingQcUnits = $works->sum(fn ($w) => $w->stages->sum(fn ($s) => $s->pending));
        $readyHandoverSpks = $works->filter(fn ($w) => ($w->isReadyForOutputHandover() && $w->final_passed > $w->received) || $w->outputHandovers->sum('remaining') > 0)->count();
        $readyHandoverUnits = $works->sum(fn ($w) => ($w->isReadyForOutputHandover() || $w->outputHandovers->sum('remaining') > 0) ? max(0, $w->final_passed - $w->received) : 0);
        $revisionsPending = $user->can('production.manage') ? OrderRevision::where('status', 'pending')->count() : 0;
        $pendingPayments = $user->can('sales.view') ? Payment::where('status', 'pending')->count() : 0;
        $openPurchases = $user->can('warehouse.view') ? PurchaseOrder::whereIn('status', PurchaseOrder::OPEN_SENT)->count() : 0;
        $awaitingApprovalPurchases = $role === 'warehouse' ? PurchaseOrder::awaitingApproval()->count() : 0;

        // Unique final QC passed units today (capped per SPK at SPK target)
        $finalPassedTodayUnits = 0;
        $finalPassedTodaySpks = 0;
        if ($role === 'qc') {
            $todayFinalInspections = QcInspection::with('submission.stage.workOrder')
                ->whereDate('created_at', today())
                ->whereHas('submission.stage', fn ($q) => $q->where('is_final', true))
                ->get();
            $bySpk = $todayFinalInspections->groupBy(fn ($i) => $i->submission->stage->work_order_id);
            $finalPassedTodaySpks = $bySpk->count();
            $finalPassedTodayUnits = (int) $bySpk->sum(function ($rows) {
                $workQty = (int) ($rows->first()->submission->stage->workOrder->quantity ?? 0);

                return min($workQty, (int) $rows->sum('passed'));
            });
        }

        // Warehouse & Clerk collective material delivery metrics
        $activeDeliveries = collect();
        $unscheduledOverviewCount = 0;
        $unscheduledKindCount = 0;
        $assignedDeliveries = collect();
        if (in_array($role, ['warehouse', 'clerk', 'production'], true)) {
            $activeDeliveries = MaterialDelivery::with([
                'assignee',
                'dispatcher',
                'items.workOrder.operator',
                'items.workOrder.productionRequest.item',
                'items.requirement.item',
                'transfers.workOrder',
                'transfers.lines.receipts',
            ])
                ->whereNull('cancelled_at')
                ->orderBy('scheduled_date')
                ->orderBy('scheduled_time')
                ->get()
                ->filter(fn ($d) => in_array($d->status_code, ['scheduled', 'in_delivery', 'partial'], true))
                ->values();
        }
        if ($role === 'warehouse') {
            $awaitingMats = MaterialRequirement::with([
                'item', 'workOrder.scheduleSlot', 'workOrder.operator', 'workOrder.productionRequest.item',
                'workOrder.materials.item', 'workOrder.materialAdditions.requirement.item',
                'workOrder.materialAdditions.stage', 'workOrder.materialTransfers.lines.receipts', 'additions.stage',
            ])->awaitingIssue()->get();
            $scheduledByItem = MaterialDeliveryService::scheduledReservedByItem();
            $scheduledByReq = MaterialDeliveryService::scheduledByRequirement();
            $scheduledByAdd = MaterialDeliveryService::scheduledByAddition();
            $overviews = $awaitingMats->groupBy('work_order_id')
                ->map(fn ($rows) => MaterialDeliveryService::workOrderMaterialOverview($rows->first()->workOrder, $scheduledByItem, $scheduledByReq, $scheduledByAdd));
            $unscheduledOverviews = $overviews->filter(fn ($ov) => collect($ov['lines'])->contains(fn ($l) => $l['unscheduled'] > 0));
            $unscheduledOverviewCount = $unscheduledOverviews->count();
            $unscheduledKindCount = (int) $unscheduledOverviews->sum(fn ($ov) => collect($ov['lines'])->filter(fn ($l) => $l['unscheduled'] > 0)->count());
        }
        if ($role === 'clerk') {
            $assignedDeliveries = $activeDeliveries->filter(fn ($d) => (int) $d->assigned_to === (int) $user->id)->values();
        }

        // Operator pending material receipts (collective deliveries + legacy direct STB)
        $operatorPendingDeliveries = collect();
        $operatorLegacyPendingTransfers = collect();
        if ($role === 'operator') {
            $operatorPendingDeliveries = MaterialDelivery::with(['dispatcher', 'assignee', 'items.workOrder', 'transfers.workOrder', 'transfers.lines.receipts'])
                ->whereNotNull('dispatched_at')
                ->whereNull('cancelled_at')
                ->whereHas('transfers', fn ($tq) => $tq->whereNull('cancelled_at')
                    ->whereHas('workOrder', fn ($wq) => $wq->where('operator_id', $user->id))
                    ->whereHas('lines', fn ($lq) => $lq->whereRaw('quantity > (SELECT COALESCE(SUM(quantity), 0) FROM penerimaan_serah_bahan WHERE material_transfer_line_id = detail_serah_bahan.id) + COALESCE(discrepancy_quantity, 0)')))
                ->latest('dispatched_at')
                ->get();
            $operatorLegacyPendingTransfers = MaterialTransfer::with(['workOrder', 'lines.receipts'])
                ->whereNull('material_delivery_id')
                ->whereNotNull('issued_at')
                ->whereNull('cancelled_at')
                ->whereHas('workOrder', fn ($wq) => $wq->where('operator_id', $user->id))
                ->get()
                ->filter(fn ($t) => $t->lines->contains(fn ($l) => $l->remaining > 0))
                ->values();
        }

        // Clerk receivable STH outputs (strictly issued STH or legacy)
        $clerkReceivableOutputs = collect();
        if ($role === 'clerk') {
            $clerkReceivableOutputs = $works->filter(function ($w) {
                $sthRem = (int) $w->outputHandovers->sum('remaining');
                $maxRec = $sthRem > 0 ? min($sthRem, max(0, $w->final_passed - $w->received)) : (! $w->requires_material_receipt ? max(0, $w->final_passed - $w->received) : 0);

                return $maxRec > 0;
            })->values();
        }

        $readyOrders = $user->can('warehouse.execute')
            ? $orders->where('status', 'confirmed')->filter(fn ($order) => $order->outstanding === 0 && $order->available_to_ship > 0)->count()
            : 0;
        $month = $orders->filter(fn ($o) => $o->confirmed_at?->isCurrentMonth() && in_array($o->status, ['confirmed', 'completed']));

        // Production daily capacity summary for Kepala Produksi
        $todayCapacity = null;
        if ($role === 'production') {
            $primaryResource = ScheduleResource::where('active', true)->orderBy('id')->first();
            if ($primaryResource) {
                $todayCapacity = DailyCapacity::dayUsage($primaryResource, today());
            }
        }

        // Sales exact filtered counts matching SalesController::index
        $pendingReceiptOrdersCount = $orders->where('status', 'confirmed')->filter(fn ($o) => $o->shipments->contains(fn ($s) => $s->awaiting_receipt))->count();
        $pendingReceiptShipmentsCount = $orders->where('status', 'confirmed')->sum(fn ($o) => $o->shipments->filter(fn ($s) => $s->awaiting_receipt)->count());

        $troubledWorksCount = $works->filter(fn ($w) => $w->due_date->lt(today())
            || $w->stages->sum(fn ($s) => $s->rework) > 0
            || $w->stages->sum(fn ($s) => $s->submissions->sum('scrap_proposed')) > 0
            || $w->unplanned_replacement > 0)->count();
        $unplannedReplacementUnits = (int) $works->sum(fn ($w) => $w->unplanned_replacement);
        $unplannedReplacementSpks = $works->filter(fn ($w) => $w->unplanned_replacement > 0)->count();
        $operatorReadySthSpks = $role === 'operator'
            ? $works->filter(fn ($w) => $w->handover_available > 0)->values()
            : collect();

        $cards = match ($role) {
            'sales' => [
                ['label' => 'Menunggu kesepakatan', 'value' => $orders->where('type', 'custom')->where('status', 'draft')->filter(fn ($o) => ! $o->current_agreement)->count(), 'icon' => 'edit', 'note' => 'Pesanan Custom', 'tone' => 'purple', 'href' => route('orders.index', ['type' => 'custom', 'tindak_lanjut' => 'sepakat'])],
                ['label' => 'Menunggu pembayaran', 'value' => $orders->whereNotIn('status', ['cancelled', 'completed'])->filter(fn ($o) => $o->outstanding > 0)->count(), 'icon' => 'wallet', 'note' => 'Pesanan belum lunas', 'tone' => 'yellow', 'href' => route('orders.index', ['pembayaran' => 'belum_lunas'])],
                ['label' => 'Custom dalam produksi', 'value' => $orders->where('type', 'custom')->whereIn('status', ['confirmed', 'revision'])->filter(fn ($o) => $o->available_to_ship <= 0 && $o->lines->sum('delivered') < $o->lines->sum('quantity'))->count(), 'icon' => 'factory', 'note' => 'Pesanan', 'tone' => 'blue', 'href' => route('orders.index', ['type' => 'custom', 'tindak_lanjut' => 'produksi'])],
                ['label' => 'Siap diserahkan', 'value' => $orders->where('status', 'confirmed')->filter(fn ($o) => $o->outstanding === 0 && $o->available_to_ship > 0)->count(), 'icon' => 'box', 'note' => 'Lunas & stok siap', 'tone' => 'green', 'href' => route('orders.index', ['tindak_lanjut' => 'siap_serah'])],
                ['label' => 'Menunggu diterima', 'value' => $pendingReceiptOrdersCount, 'icon' => 'truck', 'note' => $pendingReceiptShipmentsCount.' surat jalan dikirim', 'tone' => 'blue', 'href' => route('orders.index', ['penerimaan' => 'menunggu'])],
            ],
            'production' => [
                ['label' => 'Belum ada SPK', 'value' => $needs->count(), 'icon' => 'clipboard', 'note' => 'Kebutuhan produksi', 'tone' => 'blue', 'href' => route('production.index', ['status' => 'needs'])],
                ['label' => 'Menunggu bahan', 'value' => $works->where('status', 'materials')->count(), 'icon' => 'box', 'note' => 'SPK', 'tone' => 'yellow', 'href' => route('production.index', ['status' => 'materials'])],
                ['label' => 'Pekerjaan berjalan', 'value' => $works->whereIn('status', ['ready', 'running'])->count(), 'icon' => 'factory', 'note' => 'SPK aktif', 'tone' => 'blue', 'href' => route('production.index', ['status' => 'active'])],
                ['label' => 'Kendala / terlambat', 'value' => $troubledWorksCount, 'icon' => 'clock', 'note' => $scrapProposedCount > 0 ? $scrapProposedCount.' pcs usulan rusak tunggu putusan' : ($unplannedReplacementUnits > 0 ? $unplannedReplacementUnits.' pcs kekurangan target pengganti' : 'Lewat tenggat atau rework'), 'tone' => 'red', 'href' => route('production.index', ['status' => 'troubled'])],
                ['label' => 'Siap diserahkan', 'value' => $readyHandoverSpks, 'icon' => 'check', 'note' => $readyHandoverUnits.' pcs lolos QC final', 'tone' => 'green', 'href' => route('production.index', ['status' => 'handover'])],
            ],
            'operator' => [
                ['label' => 'Bahan menunggu diterima', 'value' => $operatorPendingDeliveries->count() + $operatorLegacyPendingTransfers->count(), 'icon' => 'clipboard', 'note' => $works->where('status', 'materials')->count().' SPK terkait', 'tone' => 'yellow', 'href' => route('transfers.index')],
                ['label' => 'Pekerjaan siap dimulai', 'value' => $works->where('status', 'ready')->count(), 'icon' => 'box', 'note' => 'SPK', 'tone' => 'blue', 'href' => route('production.index', ['status' => 'ready'])],
                ['label' => 'Pekerjaan sedang berjalan', 'value' => $works->where('status', 'running')->count(), 'icon' => 'factory', 'note' => 'SPK', 'tone' => 'blue', 'href' => route('production.index', ['status' => 'running'])],
                ['label' => 'Perlu perbaikan', 'value' => $reworkWorksCount, 'icon' => 'tool', 'note' => $reworkActiveUnits.' pcs gagal QC', 'tone' => 'purple', 'href' => route('production.index', ['status' => 'rework'])],
            ],
            'qc' => [
                ['label' => 'Menunggu pemeriksaan', 'value' => $qcSubmissionCount, 'icon' => 'check', 'note' => number_format($qc, 0, ',', '.').' pcs belum diperiksa', 'tone' => 'blue', 'href' => route('quality.index')],
                ['label' => 'Menunggu perbaikan', 'value' => $reworkSubmissionsCount, 'icon' => 'tool', 'note' => $reworkActiveUnits.' pcs rework', 'tone' => 'yellow', 'href' => route('quality.index', ['history' => 1, 'filter' => 'rework'])],
                ['label' => 'Usulan rusak permanen', 'value' => $scrapProposedSubCount, 'icon' => 'clock', 'note' => $scrapProposedCount.' pcs menunggu keputusan', 'tone' => 'purple', 'href' => route('quality.index', ['history' => 1, 'filter' => 'scrap'])],
                ['label' => 'Lolos QC final hari ini', 'value' => $finalPassedTodayUnits, 'icon' => 'box', 'note' => 'pcs dari '.$finalPassedTodaySpks.' SPK', 'tone' => 'green', 'href' => route('quality.index', ['history' => 1, 'filter' => 'final_today'])],
            ],
            'warehouse' => [
                ['label' => 'Stok di bawah minimum', 'value' => $low, 'icon' => 'box', 'note' => $lowProducts > 0 ? $lowProducts.' produk standar rendah' : ($low ? 'Periksa saldo & pasokan' : 'Semua bahan aman'), 'tone' => 'yellow', 'href' => route('inventory.index', ['kind' => 'material', 'filter' => 'attention'])],
                ['label' => 'Pengadaan aktif', 'value' => $openPurchases, 'icon' => 'truck', 'note' => $awaitingApprovalPurchases > 0 ? $awaitingApprovalPurchases.' permintaan tunggu Asisten' : 'PO berjalan di supplier', 'tone' => 'blue', 'href' => route('purchases.index')],
                ['label' => 'Bahan belum dijadwalkan', 'value' => $unscheduledOverviewCount, 'icon' => 'factory', 'note' => $unscheduledKindCount.' jenis bahan', 'tone' => 'purple', 'href' => route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan', 'sub' => 'kebutuhan'])],
                ['label' => 'Pengiriman terjadwal', 'value' => $activeDeliveries->count(), 'icon' => 'clipboard', 'note' => $activeDeliveries->sum('spk_count').' SPK', 'tone' => 'blue', 'href' => route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan', 'sub' => 'pengiriman'])],
                ['label' => 'Hasil siap diterima', 'value' => $readyHandoverSpks, 'icon' => 'check', 'note' => $readyHandoverUnits.' pcs lolos QC final', 'tone' => 'green', 'href' => route('warehouse.tasks', ['group' => 'in', 'tab' => 'produksi'])],
            ],
            default => [ // 'clerk'
                ['label' => 'Pembelian siap diterima', 'value' => $openPurchases, 'icon' => 'truck', 'note' => 'PO dipesan / datang sebagian', 'tone' => 'blue', 'href' => route('warehouse.tasks', ['group' => 'in', 'tab' => 'pembelian'])],
                ['label' => 'Pengiriman ditugaskan', 'value' => $assignedDeliveries->count(), 'icon' => 'clipboard', 'note' => $assignedDeliveries->sum('spk_count').' SPK', 'tone' => 'purple', 'href' => route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan', 'sub' => 'pengiriman'])],
                ['label' => 'Hasil siap diterima', 'value' => $clerkReceivableOutputs->count(), 'icon' => 'box', 'note' => $clerkReceivableOutputs->sum(fn ($w) => max(0, $w->final_passed - $w->received)).' pcs lolos QC final', 'tone' => 'green', 'href' => route('warehouse.tasks', ['group' => 'in', 'tab' => 'produksi'])],
                ['label' => 'Pesanan siap diserahkan', 'value' => $readyOrders, 'icon' => 'bag', 'note' => 'Lunas & stok siap', 'tone' => 'green', 'href' => route('warehouse.tasks', ['group' => 'out', 'tab' => 'pelanggan'])],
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
            if ($pendingReceiptOrdersCount) {
                $priorities[] = ['icon' => 'truck', 'tone' => 'blue', 'title' => $pendingReceiptShipmentsCount.' pengiriman menunggu konfirmasi pelanggan',
                    'description' => 'Catat penerimaan sesuai nomor surat jalan.', 'href' => route('orders.index', ['penerimaan' => 'menunggu'])];
            }
            $readyToConfirm = $orders->filter(fn ($order) => $order->can_confirm);
            if ($readyToConfirm->isNotEmpty()) {
                $priorities[] = ['icon' => 'check', 'tone' => 'green', 'title' => $readyToConfirm->count().' pesanan siap disahkan',
                    'description' => $readyToConfirm->take(3)->pluck('number')->join(', '), 'href' => route('orders.index', ['status' => 'draft'])];
            }
            if ($pendingPayments) {
                $priorities[] = ['icon' => 'wallet', 'tone' => 'yellow', 'title' => $pendingPayments.' bukti pembayaran menunggu konfirmasi', 'description' => 'Konfirmasi dari riwayat pembayaran pesanan setelah dana diterima.', 'href' => route('orders.index', ['status' => 'draft'])];
            }
            $unpaid = $orders->where('status', 'confirmed')->filter(fn ($o) => $o->outstanding > 0);
            if ($unpaid->count()) {
                $priorities[] = ['icon' => 'clock', 'tone' => 'blue', 'title' => $unpaid->count().' pesanan aktif belum lunas', 'description' => 'Catat pelunasan sebelum penyerahan barang.', 'href' => route('orders.index', ['pembayaran' => 'belum_lunas'])];
            }
            $readyCustom = $orders->where('type', 'custom')->where('status', 'confirmed')->filter(fn ($order) => $order->available_to_ship > 0 && $order->outstanding === 0)->count();
            if ($readyCustom) {
                $priorities[] = ['icon' => 'box', 'tone' => 'green', 'title' => $readyCustom.' pesanan Custom siap diserahkan',
                    'description' => 'Hasil produksi tersedia dan pembayaran lunas.', 'href' => route('orders.index', ['type' => 'custom', 'tindak_lanjut' => 'siap_serah'])];
            }
        }
        if ($role === 'qc') {
            if ($qcSubmissionCount > 0) {
                $priorities[] = ['icon' => 'check', 'tone' => 'blue', 'title' => $qcSubmissionCount.' pengajuan ('.$qc.' pcs) menunggu pemeriksaan QC',
                    'description' => 'Periksa hasil setoran finishing pelipat, penali, atau sebelum packing.', 'href' => route('quality.index')];
            }
            if ($reworkSubmissionsCount > 0) {
                $priorities[] = ['icon' => 'tool', 'tone' => 'yellow', 'title' => $reworkSubmissionsCount.' pengajuan memiliki '.$reworkActiveUnits.' pcs menunggu perbaikan',
                    'description' => 'Menunggu Operator menyelesaikan rework dan menyetor ulang ke QC.', 'href' => route('quality.index', ['history' => 1, 'filter' => 'rework'])];
            }
            if ($scrapProposedSubCount > 0) {
                $priorities[] = ['icon' => 'clock', 'tone' => 'purple', 'title' => $scrapProposedCount.' pcs usulan rusak permanen menunggu keputusan',
                    'description' => 'Kepala Produksi memutuskan apakah ditetapkan rusak atau dikembalikan ke rework.', 'href' => route('quality.index', ['history' => 1, 'filter' => 'scrap'])];
            }
        } elseif ($role === 'operator') {
            if ($operatorPendingDeliveries->isNotEmpty()) {
                $firstDeliv = $operatorPendingDeliveries->first();
                $priorities[] = ['icon' => 'clipboard', 'tone' => 'blue', 'title' => $operatorPendingDeliveries->count().' kiriman bahan menunggu konfirmasi terima',
                    'description' => 'Konfirmasi penerimaan fisik bahan agar SPK siap dijalankan.', 'href' => route('transfers.delivery', $firstDeliv).'#konfirmasi-penerimaan'];
            } elseif ($operatorLegacyPendingTransfers->isNotEmpty()) {
                $firstStb = $operatorLegacyPendingTransfers->first();
                $priorities[] = ['icon' => 'clipboard', 'tone' => 'blue', 'title' => $operatorLegacyPendingTransfers->count().' kiriman bahan menunggu konfirmasi terima',
                    'description' => 'Konfirmasi penerimaan fisik bahan untuk SPK Anda.', 'href' => route('transfers.show', $firstStb)];
            }
            if ($readyWorks = $works->where('status', 'ready')->count()) {
                $priorities[] = ['icon' => 'factory', 'tone' => 'blue', 'title' => $readyWorks.' SPK siap dimulai',
                    'description' => 'Seluruh bahan awal sudah diterima.', 'href' => route('production.index', ['status' => 'ready'])];
            }
            if ($reworkWorksCount > 0) {
                $priorities[] = ['icon' => 'tool', 'tone' => 'yellow', 'title' => $reworkActiveUnits.' pcs pada '.$reworkWorksCount.' SPK perlu perbaikan',
                    'description' => 'Periksa temuan cacat QC dan setor ulang hasil perbaikan.', 'href' => route('production.index', ['status' => 'rework']).'#daftar-perbaikan-qc'];
            }
            if ($operatorReadySthSpks->isNotEmpty()) {
                $firstSthWork = $operatorReadySthSpks->first();
                $priorities[] = ['icon' => 'check', 'tone' => 'green', 'title' => $operatorReadySthSpks->count().' SPK lolos QC final siap ajukan jemput Gudang',
                    'description' => 'Nyatakan produksi selesai & lampirkan bukti serah hasil untuk '.$firstSthWork->number.'.', 'href' => route('production.show', $firstSthWork)];
            }
            $overdueMyWorks = $works->filter(fn ($w) => $w->due_date->lt(today()))->count();
            if ($overdueMyWorks > 0) {
                $priorities[] = ['icon' => 'clock', 'tone' => 'red', 'title' => $overdueMyWorks.' SPK melewati tenggat target',
                    'description' => 'Prioritaskan penyelesaian tahap dan setoran ke QC.', 'href' => route('production.index', ['status' => 'open'])];
            }
        } elseif ($role === 'production') {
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
                    'description' => 'Periksa jadwal SPK dan kesiapan bahan agar tidak menghambat penyerahan.', 'href' => route('production.index', ['status' => $overdueWorks ? 'troubled' : 'open'])];
            }
            if ($needs->isNotEmpty()) {
                $priorities[] = ['icon' => 'clipboard', 'tone' => 'blue', 'title' => $needs->count().' kebutuhan siap diterbitkan SPK',
                    'description' => 'Susun rencana bahan dan tetapkan operator penanggung jawab.', 'href' => route('production.index', ['status' => 'needs'])];
            }
            if ($scrapProposedCount) {
                $priorities[] = ['icon' => 'clock', 'tone' => 'red', 'title' => $scrapProposedCount.' unit usulan rusak permanen',
                    'description' => 'Tinjau usulan QC untuk ditetapkan rusak atau dikembalikan ke rework.', 'href' => route('production.index', ['status' => 'scrap'])];
            }
            if ($unplannedReplacementUnits > 0) {
                $priorities[] = ['icon' => 'tool', 'tone' => 'red', 'title' => $unplannedReplacementUnits.' pcs kekurangan target akibat rusak permanen',
                    'description' => 'Rencanakan produksi pengganti pada '.$unplannedReplacementSpks.' SPK terkait (cek sisa bahan atau ajukan tambahan).', 'href' => route('production.index', ['status' => 'troubled'])];
            }
            $transitDiscrepancies = $activeDeliveries->filter(fn ($d) => $d->has_transit_discrepancy)->count();
            if ($transitDiscrepancies > 0) {
                $priorities[] = ['icon' => 'box', 'tone' => 'red', 'title' => $transitDiscrepancies.' pengiriman bahan memiliki selisih transit',
                    'description' => 'Selesaikan selisih transit dan ajukan bahan pengganti bila diperlukan.', 'href' => route('transfers.index')];
            }
            if ($readyHandoverSpks) {
                $priorities[] = ['icon' => 'check', 'tone' => 'green', 'title' => $readyHandoverSpks.' SPK siap serah hasil',
                    'description' => $readyHandoverUnits.' pcs lolos QC final siap diajukan untuk dijemput Gudang.', 'href' => route('production.index', ['status' => 'handover'])];
            }
        }

        if ($role === 'clerk') {
            $toDispatch = $assignedDeliveries->where('status_code', 'scheduled');
            if ($toDispatch->isNotEmpty()) {
                $firstAssigned = $toDispatch->first();
                $priorities[] = ['icon' => 'truck', 'tone' => 'blue', 'title' => $toDispatch->count().' pengiriman bahan ditugaskan ke saya',
                    'description' => $firstAssigned->number.' · '.$firstAssigned->spk_count.' SPK · '.$firstAssigned->scheduled_date->translatedFormat('d M Y').' '.$firstAssigned->scheduled_time.' WIB',
                    'href' => route('warehouse.deliveries.show', $firstAssigned)];
            }
            if ($readyOrders) {
                $priorities[] = ['icon' => 'bag', 'tone' => 'green', 'title' => $readyOrders.' pesanan siap dikeluarkan',
                    'description' => 'Periksa jumlah dan metode penyerahan sebelum membuat surat jalan.', 'href' => route('warehouse.tasks', ['group' => 'out', 'tab' => 'pelanggan']).'#pengiriman'];
            }
            if ($clerkReceivableOutputs->isNotEmpty()) {
                $priorities[] = ['icon' => 'box', 'tone' => 'green', 'title' => $clerkReceivableOutputs->count().' SPK menunggu diterima Gudang',
                    'description' => 'Terima fisik hasil produksi yang telah lolos QC final.', 'href' => route('warehouse.tasks', ['group' => 'in', 'tab' => 'produksi'])];
            }
        } elseif ($role === 'warehouse') {
            if ($unscheduledOverviewCount > 0) {
                $priorities[] = ['icon' => 'factory', 'tone' => 'yellow', 'title' => $unscheduledOverviewCount.' SPK membutuhkan penjadwalan kirim bahan',
                    'description' => 'Susun pengiriman kolektif sesuai tenggat SPK dan stok tersedia.', 'href' => route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan', 'sub' => 'kebutuhan'])];
            }
            if ($readyHandoverSpks > 0) {
                $priorities[] = ['icon' => 'box', 'tone' => 'green', 'title' => $readyHandoverSpks.' SPK memiliki hasil siap diterima Petugas Gudang',
                    'description' => $readyHandoverUnits.' pcs lolos QC final siap masuk persediaan.', 'href' => route('warehouse.tasks', ['group' => 'in', 'tab' => 'produksi'])];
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

        if (in_array($role, ['warehouse', 'clerk'], true) && $openPurchases) {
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
            'production' => $activity->whereIn('subject_type', ['work', 'request', 'delivery']),
            'operator' => $activity->where('subject_type', 'work')->whereIn('subject_id', WorkOrder::where('operator_id', $user->id)->select('id')),
            'qc' => $activity->where('subject_type', 'work')->whereIn('action', ['Hasil tahap diajukan QC', 'Perbaikan diajukan QC ulang', 'QC diperiksa', 'Rusak permanen diusulkan', 'Rusak permanen ditetapkan', 'Usulan rusak ditolak']),
            'warehouse', 'clerk' => $activity->whereIn('subject_type', ['work', 'item', 'request', 'items', 'suppliers', 'delivery'])
                ->where(fn ($query) => $query->where('subject_type', 'delivery')->orWhereIn('user_id', User::whereIn('role', ['warehouse', 'clerk'])->select('id'))),
        };
        $events = $activity->latest('id')->limit(5)->get();
        $chart = [];
        foreach (range(6, 0) as $ago) {
            $day = today()->subDays($ago);
            $amount = $orders->filter(fn ($o) => $o->confirmed_at?->isSameDay($day) && in_array($o->status, ['confirmed', 'completed']))->sum('total');
            $chart[] = ['label' => $day->translatedFormat('D'), 'amount' => $amount];
        }

        $team = match ($role) {
            'warehouse' => DeliveryFlow::clerkBoard($activeDeliveries),
            'production' => DeliveryFlow::operatorBoard($works, $activeDeliveries),
            default => null,
        };

        return view('dashboard', compact(
            'cards', 'priorities', 'recent', 'works', 'events', 'chart', 'month', 'role',
            'pendingQcSubmissions', 'todayCapacity', 'activeDeliveries', 'assignedDeliveries',
            'operatorPendingDeliveries', 'operatorLegacyPendingTransfers', 'clerkReceivableOutputs', 'team'
        ));
    }

    private function managementDashboard(string $role)
    {
        $pendingPurchases = PurchaseOrder::awaitingApproval()->count();
        $pendingPurchasesValue = (int) PurchaseOrder::awaitingApproval()->sum('total');
        $approvedPurchases = PurchaseOrder::where('status', 'supplier')->count();
        $openSentPurchases = PurchaseOrder::whereIn('status', PurchaseOrder::OPEN_SENT)->count();
        $activeWorksQuery = WorkOrder::where('status', '!=', 'closed');
        $activeWorks = (clone $activeWorksQuery)->count();
        $overdueWorks = (clone $activeWorksQuery)->whereDate('due_date', '<', today())->count();

        $monthStart = today()->startOfMonth()->startOfDay();
        $monthEnd = today()->endOfDay();

        $monthOrders = Order::with('payments')
            ->whereIn('status', ['confirmed', 'completed'])
            ->whereBetween('confirmed_at', [$monthStart, $monthEnd])
            ->get();
        $monthSalesCount = $monthOrders->count();
        $monthSalesTotal = (int) $monthOrders->sum('total');

        $monthPayments = Payment::where('status', 'verified')
            ->whereBetween('verified_at', [$monthStart, $monthEnd])
            ->get();
        $monthNetReceipts = (int) $monthPayments->where('kind', 'receipt')->sum('amount')
            - (int) $monthPayments->where('kind', 'refund')->sum('amount');
        $openReceivables = (int) Order::with('payments')
            ->whereIn('status', ['confirmed', 'revision'])
            ->get()
            ->sum('outstanding');
        $pendingPaymentProofs = Payment::where('status', 'pending')->count();
        $pendingPriceProposals = PriceProposal::where('status', 'pending')->count();
        $lowMaterials = Item::where('kind', 'material')->stockCondition('attention')->count();

        $monthWorks = WorkOrder::with('stages.submissions')
            ->whereBetween('created_at', [$monthStart, $monthEnd])
            ->get();
        $initialSubs = $monthWorks->flatMap(fn ($w) => $w->stages->where('requires_qc', true)->flatMap->submissions->whereNull('parent_id'));
        $initPassed = (int) $initialSubs->sum('passed');
        $initFailed = (int) $initialSubs->sum('failed');
        $initChecked = $initPassed + $initFailed;
        $fpyLabel = $initChecked > 0 ? number_format(($initPassed / $initChecked) * 100, 1, ',', '.').'%' : '—';
        $monthRework = (int) $monthWorks->flatMap(fn ($w) => $w->stages->where('requires_qc', true)->flatMap->submissions->whereNotNull('parent_id'))->sum('quantity');
        $monthScrap = (int) $monthWorks->sum('scrapped');

        return view('management-dashboard', compact(
            'role', 'pendingPurchases', 'pendingPurchasesValue', 'approvedPurchases', 'openSentPurchases',
            'activeWorks', 'overdueWorks', 'monthSalesCount', 'monthSalesTotal', 'monthNetReceipts',
            'openReceivables', 'pendingPaymentProofs', 'pendingPriceProposals', 'lowMaterials',
            'fpyLabel', 'monthRework', 'monthScrap'
        ));
    }

    private function adminDashboard()
    {
        $users = User::orderBy('role')->get();
        $activeUsers = $users->where('active', true)->count();
        $inactiveUsers = $users->where('active', false)->count();
        $roleCounts = collect(Access::ROLES)->map(fn ($label, $key) => [
            'role' => $key,
            'label' => $label,
            'active' => $users->where('role', $key)->where('active', true)->count(),
            'total' => $users->where('role', $key)->count(),
        ])->values();

        $activeProducts = Item::where('kind', 'product')->where('active', true)->count();
        $inactiveProducts = Item::where('kind', 'product')->where('active', false)->count();
        $importedProducts = Item::where('kind', 'product')->whereNotNull('catalog_source_id')->count();

        $companyName = Settings::get('company_name', 'CV Paperbag Abadi');
        $companyAddress = trim((string) Settings::get('company_address', ''));
        $recentEvents = AuditEvent::with('user')
            ->whereIn('subject_type', ['settings', 'users', 'products', 'catalog_import'])
            ->latest('id')
            ->limit(6)
            ->get();

        return view('admin-dashboard', compact(
            'activeUsers', 'inactiveUsers', 'roleCounts', 'activeProducts',
            'inactiveProducts', 'importedProducts', 'companyName', 'companyAddress', 'recentEvents'
        ));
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
        if ($user->can('production.view')) {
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
