<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\Item;
use App\Models\MaterialRequirement;
use App\Models\Order;
use App\Models\OrderRevision;
use App\Models\Payment;
use App\Models\ProductionRequest;
use App\Models\ProductionSchedule;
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
            $openPurchases = PurchaseOrder::whereIn('status', PurchaseOrder::OPEN_SENT)->count();
            $activeWorks = WorkOrder::where('status', '!=', 'closed')->count();
            $criticalMaterials = Item::where('kind', 'material')->stockCondition('attention')->count();
            $confirmedOrders = Order::with('payments')->whereIn('status', ['confirmed', 'completed'])->get();
            $monthOrders = $confirmedOrders->filter(fn ($o) => $o->confirmed_at?->isCurrentMonth());
            $openReceivables = $confirmedOrders->where('status', 'confirmed')->sum('outstanding');
            $pendingPayments = Payment::where('status', 'pending')->count();
            $chart = [];
            foreach (range(6, 0) as $ago) {
                $day = today()->subDays($ago);
                $amount = $confirmedOrders->filter(fn ($o) => $o->confirmed_at?->isSameDay($day))->sum('total');
                $chart[] = ['label' => $day->translatedFormat('D'), 'amount' => $amount];
            }
            $upcomingSchedules = ProductionSchedule::whereIn('status', ['planned', 'in_progress', 'rescheduled'])
                ->orderBy('planned_end')->limit(5)->get();
            $recentEvents = AuditEvent::with('user')->latest('id')->limit(6)->get();

            return view('management-dashboard', compact(
                'pendingPurchases', 'approvedPurchases', 'openPurchases', 'activeWorks',
                'criticalMaterials', 'monthOrders', 'openReceivables', 'pendingPayments',
                'chart', 'upcomingSchedules', 'recentEvents'
            ));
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
            ? WorkOrder::with(['stages.submissions'])->where('status', '!=', 'closed')
                ->when($role === 'operator', fn ($query) => $query->where('operator_id', $user->id))->get()
            : collect();
        $low = $user->can('warehouse.view') ? Item::where('kind', 'material')->stockCondition('attention')->count() : 0;
        $awaitingMaterials = $user->can('warehouse.execute') ? MaterialRequirement::awaitingIssue()->distinct()->count('work_order_id') : 0;
        $needs = $user->can('production.manage')
            ? ProductionRequest::with(['workOrders', 'orderLine.order'])->get()->filter(fn ($n) => $n->remaining > 0 && (! $n->orderLine || $n->orderLine->order->status === 'confirmed'))
            : collect();
        $qc = $user->can('quality.manage') ? (int) QcSubmission::selectRaw('COALESCE(SUM(quantity - reviewed),0) as total')->value('total') : 0;
        $pendingPayments = $user->can('sales.view') ? Payment::where('status', 'pending')->count() : 0;
        $openPurchases = $user->can('warehouse.execute') ? PurchaseOrder::whereIn('status', PurchaseOrder::OPEN_SENT)->count() : 0;
        $readyOrders = $user->can('warehouse.execute')
            ? $orders->where('status', 'confirmed')->filter(fn ($order) => $order->outstanding === 0 && $order->available_to_ship > 0)->count()
            : 0;
        $month = $orders->filter(fn ($o) => $o->confirmed_at?->isCurrentMonth() && in_array($o->status, ['confirmed', 'completed']));
        $cards = match ($role) {
            'sales' => [
                ['label' => 'Penjualan bulan ini', 'value' => Format::short($month->sum('total')), 'icon' => 'wallet', 'note' => $month->count().' pesanan disahkan', 'tone' => 'blue', 'href' => route('orders.index')],
                ['label' => 'Pesanan berjalan', 'value' => $orders->where('status', 'confirmed')->count(), 'icon' => 'bag', 'note' => 'Pantau proses pemenuhan', 'tone' => 'yellow', 'href' => route('orders.index', ['status' => 'confirmed'])],
                ['label' => 'Pesanan Custom berjalan', 'value' => $orders->where('type', 'custom')->whereIn('status', ['confirmed', 'revision'])->count(), 'icon' => 'bag', 'note' => 'Lihat progres dari detail pesanan', 'tone' => 'purple', 'href' => route('orders.index', ['type' => 'custom'])],
                ['label' => 'Bukti menunggu konfirmasi', 'value' => $pendingPayments, 'icon' => 'check', 'note' => 'Cocokkan dengan penerimaan dana', 'tone' => 'yellow', 'href' => route('payments.index', ['status' => 'pending'])],
            ],
            'production','operator' => [
                ['label' => 'SPK aktif', 'value' => $works->count(), 'icon' => 'factory', 'note' => 'Pekerjaan yang sedang berjalan', 'tone' => 'blue', 'href' => route('production.index')],
                ['label' => 'Menunggu bahan', 'value' => $works->where('status', 'materials')->count(), 'icon' => 'box', 'note' => 'Koordinasikan dengan Gudang', 'tone' => 'yellow', 'href' => route('production.index')],
                ['label' => 'Menunggu QC', 'value' => $works->sum(fn ($w) => $w->stages->sum(fn ($s) => $s->pending)), 'icon' => 'check', 'note' => 'Unit pada antrean pemeriksaan', 'tone' => 'purple', 'href' => route('production.index')],
                $role === 'production'
                    ? ['label' => 'Kebutuhan baru', 'value' => $needs->count(), 'icon' => 'clipboard', 'note' => 'Custom dan pengisian stok', 'tone' => 'green', 'href' => route('production.index').'#needs']
                    : ['label' => 'Perlu perbaikan', 'value' => $works->sum(fn ($w) => $w->stages->sum(fn ($s) => $s->rework)), 'icon' => 'tool', 'note' => 'Unit pada pekerjaan Anda', 'tone' => 'green', 'href' => route('production.index')],
            ],
            'qc' => [
                ['label' => 'Unit menunggu QC', 'value' => $qc, 'icon' => 'check', 'note' => 'Periksa berdasarkan tahap', 'tone' => 'blue', 'href' => route('quality.index')],
                ['label' => 'Perlu perbaikan', 'value' => $works->sum(fn ($w) => $w->stages->sum(fn ($s) => $s->rework)), 'icon' => 'tool', 'note' => 'Unit gagal yang belum tuntas', 'tone' => 'yellow', 'href' => route('production.index')],
                ['label' => 'SPK aktif', 'value' => $works->count(), 'icon' => 'factory', 'note' => 'Lihat spesifikasi dan standar', 'tone' => 'purple', 'href' => route('production.index')],
                ['label' => 'Siap diterima', 'value' => $works->sum(fn ($w) => $w->final_passed - $w->received), 'icon' => 'box', 'note' => 'Unit lolos QC final', 'tone' => 'green', 'href' => route('production.index')],
            ],
            default => [
                ['label' => 'Bahan habis atau rendah', 'value' => $low, 'icon' => 'box', 'note' => $low ? 'Periksa stok dan pasokan aktif' : 'Tidak ada bahan di bawah batas', 'tone' => 'yellow', 'href' => route('inventory.index', ['kind' => 'material', 'filter' => 'attention'])],
                ['label' => 'PO terbuka', 'value' => $openPurchases, 'icon' => 'truck', 'note' => 'Menunggu pemenuhan supplier', 'tone' => 'blue', 'href' => route('purchases.index')],
                ['label' => 'Menunggu bahan', 'value' => $awaitingMaterials, 'icon' => 'factory', 'note' => 'SPK membutuhkan penyerahan', 'tone' => 'purple', 'href' => route('warehouse.tasks', ['group' => 'out'])],
                ['label' => 'Siap diserahkan', 'value' => $readyOrders, 'icon' => 'bag', 'note' => 'Lunas dan memiliki alokasi barang', 'tone' => 'green', 'href' => route('warehouse.tasks', ['group' => 'out'])],
            ],
        };
        $priorities = [];
        if ($role === 'production' && $revisionCount = OrderRevision::where('status', 'pending')->count()) {
            $priorities[] = ['icon' => 'edit', 'tone' => 'yellow', 'title' => $revisionCount.' revisi Custom perlu ditinjau', 'description' => 'Nilai dampak pekerjaan dan bahan sebelum memutuskan perubahan.', 'href' => route('production.index')];
        }
        if ($user->can('sales.manage')) {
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
                $priorities[] = ['icon' => 'wallet', 'tone' => 'yellow', 'title' => $pendingPayments.' bukti menunggu konfirmasi', 'description' => 'Konfirmasi setelah dana diterima.', 'href' => route('payments.index', ['status' => 'pending'])];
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
        if ($needs->count()) {
            $priorities[] = ['icon' => 'factory', 'tone' => 'purple', 'title' => $needs->count().' kebutuhan produksi baru', 'description' => 'Tentukan operator, bahan, dan target melalui SPK.', 'href' => route('production.index').'#needs'];
        }
        if ($role === 'qc' && $qc) {
            $priorities[] = ['icon' => 'check', 'tone' => 'purple', 'title' => $qc.' unit menunggu pemeriksaan', 'description' => 'Hasil baru dan perbaikan ada di antrean QC.', 'href' => route('quality.index')];
        }
        if (in_array($role, ['production', 'operator'], true)) {
            $readyWorks = $works->where('status', 'ready')->count();
            $rework = $works->sum(fn ($work) => $work->stages->sum(fn ($stage) => $stage->rework));
            if ($readyWorks) {
                $priorities[] = ['icon' => 'factory', 'tone' => 'blue', 'title' => $readyWorks.' SPK siap dikerjakan',
                    'description' => 'Bahan sudah diserahkan oleh Gudang.', 'href' => route('production.index')];
            }
            if ($rework) {
                $priorities[] = ['icon' => 'tool', 'tone' => 'yellow', 'title' => $rework.' unit perlu perbaikan',
                    'description' => 'Periksa catatan QC pada tahap terkait.', 'href' => route('production.index')];
            }
        }
        if ($user->can('warehouse.execute')) {
            if ($awaitingMaterials) {
                $priorities[] = ['icon' => 'factory', 'tone' => 'yellow', 'title' => $awaitingMaterials.' SPK menunggu bahan',
                    'description' => 'Siapkan bahan sesuai kebutuhan SPK.', 'href' => route('warehouse.tasks', ['group' => 'out'])];
            }
            if ($readyOrders) {
                $priorities[] = ['icon' => 'truck', 'tone' => 'blue', 'title' => $readyOrders.' pesanan siap dikeluarkan',
                    'description' => 'Periksa jumlah dan metode penyerahan sebelum membuat surat jalan.', 'href' => route('warehouse.tasks', ['group' => 'out']).'#pengiriman'];
            }
            if ($readyOutputs = $works->filter(fn ($work) => $work->final_passed > $work->received)->count()) {
                $priorities[] = ['icon' => 'box', 'tone' => 'green', 'title' => $readyOutputs.' SPK memiliki hasil siap diterima',
                    'description' => 'Terima fisik hasil yang lolos QC final.', 'href' => route('warehouse.tasks', ['group' => 'in'])];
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
            $priorities[] = ['icon' => 'truck', 'tone' => 'blue', 'title' => $openPurchases.' PO belum terpenuhi', 'description' => 'Catat jumlah datang, lolos, dan ditolak.', 'href' => route('purchases.index')];
        }
        if ($role === 'operator' && $works->count()) {
            $priorities[] = ['icon' => 'tool', 'tone' => 'blue', 'title' => $works->count().' pekerjaan ditugaskan kepada Anda', 'description' => 'Lihat bahan, instruksi, tahap, dan hasil perbaikan.', 'href' => route('production.index')];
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
