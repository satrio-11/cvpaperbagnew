<?php

namespace App\Services;

use App\Models\Item;
use App\Models\MaterialAddition;
use App\Models\MaterialRequirement;
use App\Models\Order;
use App\Models\OrderRevision;
use App\Models\ProductionRequest;
use App\Models\QcSubmission;
use App\Models\Stage;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\ProductionDailyLog;
use App\Models\ProductionLogAllocation;
use App\Models\OutputHandover;
use App\Models\ScheduleResource;
use App\Models\ScheduleSlot;
use Carbon\Carbon;
use App\Support\MaterialRecommendation;

class Production extends Operation
{
    public function issue(ProductionRequest $request, array $data, string $token): int
    {
        return $this->run('production.manage', $token, 'production.issue.'.$request->id, function () use ($request, $data) {
            $order = $request->type === 'custom'
                ? Order::whereIn('id', $request->orderLine()->select('order_id'))->lockForUpdate()->firstOrFail()
                : null;
            $request = ProductionRequest::lockForUpdate()->findOrFail($request->id)->load('workOrders');
            $this->ensure($data['quantity'] <= $request->remaining && $data['quantity'] > 0, 'Target SPK melebihi kebutuhan yang belum direncanakan.');
            $agreement = null;
            if ($order) {
                $this->ensure($order->status === 'confirmed', 'Pesanan asal belum disahkan atau dibatalkan.');
                $agreement = $order->current_agreement;
                $this->ensure((bool) $agreement, 'Desain belum disepakati.');
                $this->ensure(! isset($data['versi_desain']) || (int) $data['versi_desain'] === $agreement->version,
                    'Versi desain sudah berubah. Buka kembali rencana bahan untuk memeriksa spesifikasi terbaru.');
            }
            $bomId = ! empty($data['bom_item_id'])
                ? (int) $data['bom_item_id']
                : ($request->type === 'restock' ? $request->item_id : null);
            $bom = $bomId ? Item::whereIn('kind', ['product', 'bom_template'])->lockForUpdate()->findOrFail($bomId)->load('bom.material') : null;
            if ($bom && $bom->kind === 'product' && $order) {
                $this->ensure($bom->active && $bom->bom->isNotEmpty(), 'Acuan ini tidak aktif atau belum memiliki BOM.');
                $differences = MaterialRecommendation::differences($agreement->snapshot['specification'] ?? $order->specification, $bom->spesifikasi_bom);
                $this->ensure(! $differences || ! empty($data['tinjau_acuan']), 'Tinjau perbedaan spesifikasi sebelum menggunakan BOM acuan.');
            }
            if ($bom && $bom->kind === 'bom_template') {
                $this->ensure($bom->bom->isNotEmpty(), 'Template BOM kategori belum memiliki daftar bahan.');
                $specForCheck = $order
                    ? ($agreement?->snapshot['specification'] ?? $order->specification ?? [])
                    : MaterialRecommendation::specification($request);
                $catForCheck = MaterialRecommendation::categoryFor($request, $specForCheck);
                if ($catForCheck && isset(MaterialRecommendation::CATEGORY_TEMPLATES[$catForCheck])) {
                    $expectedCode = MaterialRecommendation::CATEGORY_TEMPLATES[$catForCheck]['code'];
                    $this->ensure(
                        $bom->code === $expectedCode,
                        'Standar bahan kategori tidak sesuai dengan kategori produk.'
                    );
                }
            }
            if ($bom && ! empty($data['bom_revision'])) {
                $this->ensure($data['bom_revision'] === MaterialRecommendation::fingerprint($bom),
                    'BOM berubah sejak formulir dibuka. Periksa rekomendasi terbaru sebelum menerbitkan SPK.');
            }
            $specForPlan = $order
                ? ($agreement?->snapshot['specification'] ?? $order->specification ?? [])
                : MaterialRecommendation::specification($request);
            if ($bom && $bom->kind === 'bom_template') {
                $catForPlan = MaterialRecommendation::categoryFor($request, $specForPlan);
                $missingMats = [];
                $standard = MaterialRecommendation::adaptCategoryLines($bom->bom, $specForPlan, $catForPlan, $missingMats)->keyBy('material_id');
            } else {
                $standard = $bom?->bom->keyBy('material_id') ?? collect();
            }
            $initial = collect($data['materials'])->keyBy('item_id');
            $this->ensure($initial->isNotEmpty() && $initial->count() === count($data['materials']), 'Periksa bahan dan jumlah awal setiap baris.');
            $itemIds = $initial->keys()->merge($standard->keys())->unique();
            $items = Item::where('kind', 'material')->whereIn('id', $itemIds)->get()->keyBy('id');
            $this->ensure($items->count() === $itemIds->count(), 'Gunakan bahan baku dari master Gudang.');
            $this->ensure(User::whereKey($data['operator_id'])->where('role', 'operator')->where('active', true)->exists(), 'Operator tidak valid.');
            $slot = ScheduleSlot::where('status', 'confirmed')
                ->when($order, fn ($q) => $q->where('order_id', $order->id)->where('order_version', $order->version))
                ->when(! $order, fn ($q) => $q->where('production_request_id', $request->id))->lockForUpdate()->first();
            if ($slot) {
                $spkStart = Carbon::parse($data['start_date'])->startOfDay();
                $spkEnd = Carbon::parse($data['due_date'])->startOfDay();
                $this->ensure($spkStart->isSameDay($slot->start_date) && $spkEnd->gte($slot->end_date), 'Tanggal SPK harus mencakup alokasi jadwal yang disepakati.');
            }
            $explicitResource = ! empty($data['schedule_resource_id']) ? (int) $data['schedule_resource_id'] : null;
            $allowOvertime = ! empty($data['allow_overtime']);
            $category = DailyCapacity::categoryFor($request);
            $plannedAllocations = null;
            $targetResourceId = $explicitResource;

            if (! $slot) {
                $startDate = Carbon::parse($data['start_date'])->startOfDay();
                $dueDate = Carbon::parse($data['due_date'])->startOfDay();
                $resource = $explicitResource
                    ? ScheduleResource::where('active', true)->lockForUpdate()->findOrFail($explicitResource)
                    : ScheduleResource::where('active', true)->orderBy('id')->lockForUpdate()->first();
                if ($resource) {
                    $targetResourceId = $resource->id;
                    $this->ensure(DailyCapacity::isWorkingDay($resource, $startDate), 'Tanggal rencana mulai jatuh pada hari libur. Pilih hari kerja yang tersedia.');
                    $startUsage = DailyCapacity::dayUsage($resource, $startDate);
                    $this->ensure($startUsage['remaining_normal_load'] > 0, 'Kapasitas normal pada tanggal rencana mulai sudah penuh. Pilih tanggal kerja lain.');
                    $check = DailyCapacity::validateSpan($resource, (int) $data['quantity'], $startDate, $dueDate, $category, $allowOvertime);
                    $this->ensure($check['ok'], 'Kapasitas harian tidak mencukupi pada rentang tanggal ini (kurang '.number_format($check['unallocated'], 0, ',', '.').' pcs). Perpanjang estimasi siap atau setujui lembur bila masih dalam batas.');
                    $plannedAllocations = $check['allocations'];
                    if ($request->type === 'custom') {
                        $allocStart = Carbon::parse($plannedAllocations[0]['date'])->startOfDay();
                        $minCustomReady = DailyCapacity::addWorkingDays($resource, $allocStart, 3);
                        $this->ensure($dueDate->gte($minCustomReady), 'Estimasi siap produksi Custom minimal 3 hari kerja (paling cepat '.$minCustomReady->copy()->locale('id')->translatedFormat('j M Y').').');
                    }
                }
            }
            $materialDue = Carbon::parse($data['material_due_date'] ?? $data['start_date'])->startOfDay();
            $this->ensure($materialDue->lte(Carbon::parse($data['start_date'])->startOfDay()), 'Tanggal bahan siap tidak boleh melewati tanggal mulai SPK.');
            $qualityStandard = trim((string) ($data['quality_standard'] ?? ''));
            if ($qualityStandard === '') {
                $qualityStandard = DailyCapacity::defaultQualityStandard($category, $specForPlan['handle'] ?? null);
            }
            $work = WorkOrder::create(['number' => self::sequentialNumber('SPK', 'spk_produksi'), 'production_request_id' => $request->id,
                'agreement_id' => $agreement?->id, 'bom_item_id' => $bom?->id, 'quantity' => $data['quantity'], 'operator_id' => $data['operator_id'],
                'start_date' => $data['start_date'], 'due_date' => $data['due_date'], 'quality_standard' => $qualityStandard,
                'priority' => $data['priority'], 'created_by' => $this->actor->id, 'requires_material_receipt' => true]);
            // One capacity reservation covers the complete source quantity, including partial SPKs.
            if ($slot && ! $slot->work_order_id) {
                $slot->update(['work_order_id' => $work->id]);
                $slot->allocations()->update(['work_order_id' => $work->id]);
            } elseif (! $slot && $targetResourceId && $plannedAllocations) {
                $allocStart = Carbon::parse($plannedAllocations[0]['date'])->startOfDay();
                $effectiveEnd = Carbon::parse($data['due_date'])->startOfDay();
                ScheduleSlot::query()
                    ->when($order, fn ($q) => $q->where('order_id', $order->id)->where('order_version', $order->version))
                    ->when(! $order, fn ($q) => $q->where('production_request_id', $request->id))
                    ->whereNull('work_order_id')->active()->update(['status' => 'cancelled']);
                $newSlot = ScheduleSlot::create([
                    'schedule_resource_id' => $targetResourceId,
                    'order_id' => $order?->id,
                    'order_version' => $order?->version,
                    'production_request_id' => $request->id,
                    'work_order_id' => $work->id,
                    'start_date' => $allocStart,
                    'end_date' => $effectiveEnd,
                    'material_due_date' => $materialDue->lte($allocStart) ? $materialDue : $allocStart,
                    'status' => 'confirmed',
                    'created_by' => $this->actor->id,
                    'confirmed_by' => $this->actor->id,
                    'reason' => $order ? 'Jadwal penerbitan SPK Custom' : 'Jadwal penerbitan SPK Restock',
                ]);
                DailyCapacity::syncSlotAllocations($newSlot, $plannedAllocations);
            }
            if ($order && $order->type === 'custom' && $order->due_date && Carbon::parse($data['due_date'])->startOfDay()->gt($order->due_date)) {
                NotificationHub::notifyRoles(
                    ['sales'],
                    'schedule_exceeds_target',
                    'Estimasi produksi melewati target pelanggan',
                    $order->number.' ('.$work->number.'): estimasi siap '.Carbon::parse($data['due_date'])->locale('id')->translatedFormat('j M Y').' melewati target pelanggan '.$order->due_date->copy()->locale('id')->translatedFormat('j M Y').'.',
                    route('orders.show', $order),
                    'order',
                    $order->id,
                    $this->actor
                );
            }
            foreach ($itemIds as $itemId) {
                $item = $items[$itemId];
                $line = $initial->get($itemId);
                $rate = $standard->get($itemId);
                $quantity = (float) ($line['quantity'] ?? 0);
                $customPerUnit = isset($line['per_unit']) && $line['per_unit'] !== '' ? (float) $line['per_unit'] : null;
                $reserve = isset($line['cadangan_persen']) && $line['cadangan_persen'] !== ''
                    ? (float) $line['cadangan_persen']
                    : (float) ($rate?->cadangan_persen ?? 0);
                $this->ensure(! $line || ($quantity > 0 && $quantity <= 10_000_000
                    && round($quantity, $item->planningStep() === 1.0 ? 0 : 3) === $quantity),
                    'Periksa jumlah dan satuan '.$item->name.'. Jumlah dalam pcs atau buah harus bulat.');
                $this->ensure($reserve >= 0 && $reserve <= 100 && round($reserve, 2) === $reserve
                    && ($rate || $customPerUnit !== null || $reserve === 0.0), 'Cadangan hanya berlaku pada komponen dengan standar pemakaian dan harus antara 0 sampai 100%.');
                $effectivePerUnit = $customPerUnit ?? ($rate ? (float) $rate->per_unit : null);
                $basis = $rate ? [
                    'per_unit' => (float) $rate->per_unit,
                    'per_unit_dipilih' => $effectivePerUnit,
                    'satuan' => $item->unit,
                    'cadangan_bom' => (float) $rate->cadangan_persen,
                    'cadangan_dipilih' => $reserve,
                    'rekomendasi' => $rate->quantityFor($work->quantity, $reserve),
                    'catatan' => $rate->catatan,
                ] : array_filter([
                    'per_unit_dipilih' => $effectivePerUnit,
                    'cadangan_dipilih' => $customPerUnit !== null ? $reserve : null,
                    'satuan' => $item->unit,
                ], fn ($v) => $v !== null);
                $work->materials()->create(['item_id' => $itemId, 'quantity' => $quantity, 'initial_quantity' => $quantity,
                    'standard_quantity' => $rate?->quantityFor($work->quantity),
                    'dasar_perhitungan' => $basis]);
            }
            // Adapt required QC checkpoints dynamically to the actual product/specification
            // (e.g. Box & handleless bags do NOT require fake "Finishing penali").
            $spec = $order
                ? ($agreement?->snapshot['specification'] ?? $order->specification ?? [])
                : MaterialRecommendation::specification($request);
            $stagePlan = Stage::planFor($request, $spec);
            $requiredQc = $stagePlan['required_qc'];
            $checkpointPlan = ($data['qc_workflow'] ?? null) === 'three_checkpoints' || ! isset($data['stages'])
                || ! array_diff($requiredQc, $data['stages']);
            $names = $data['stages'] ?? $stagePlan['stages'];
            if ($checkpointPlan) {
                $this->ensure(count($names) === count(array_unique($names))
                    && ! array_diff($names, Stage::PRODUCTION_STAGES)
                    && ! array_diff($requiredQc, $names),
                    'Tahap QC wajib tidak boleh dilewati: '.implode(', ', $requiredQc).'.');
                $names = array_values(array_intersect(Stage::PRODUCTION_STAGES, $names));
            }
            $this->ensure(count($names) > 0, 'Minimal satu tahap dan QC final wajib tersedia.');
            foreach (array_values($names) as $i => $name) {
                $work->stages()->create(['name' => $name, 'position' => $i + 1, 'is_final' => $i === count($names) - 1,
                    'requires_qc' => ! $checkpointPlan || in_array($name, Stage::QC_CHECKPOINTS, true)]);
            }
            $this->audit('work', $work->id, 'SPK diterbitkan', ['source' => $request->number, 'agreement_id' => $agreement?->id, 'bom_item_id' => $bom?->id]);
            NotificationHub::notifyRoles(
                ['warehouse', 'clerk'],
                'spk_issued',
                'SPK baru diterbitkan',
                $work->number.' · '.$request->item->name.' membutuhkan penyiapan bahan.',
                route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan']),
                'work',
                $work->id,
                $this->actor
            );
            $shortItems = $work->materials()->with('item')->get()
                ->filter(fn ($req) => (float) $req->item->available < (float) $req->quantity);
            if ($shortItems->isNotEmpty()) {
                $shortNames = $shortItems->pluck('item.name')->take(3)->join(', ');
                NotificationHub::notifyRoles(
                    ['warehouse'],
                    'material_shortage',
                    'Bahan produksi belum mencukupi',
                    $work->number.' membutuhkan tambahan stok untuk '.$shortNames.'.',
                    route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan']),
                    'work',
                    $work->id,
                    $this->actor
                );
            }

            return $work->id;
        });
    }

    public function requestMaterial(WorkOrder $work, array $data, string $token): int
    {
        return $this->run('production.manage', $token, 'work.material-addition.'.$work->id, function () use ($work, $data) {
            $work = WorkOrder::lockForUpdate()->findOrFail($work->id);
            $this->notHeld($work);
            $this->ensure($work->status !== 'closed', 'SPK telah ditutup.');
            $this->ensure(array_key_exists($data['reason'], MaterialAddition::REASONS), 'Alasan bahan tambahan harus valid.');
            $stage = $work->stages()->whereKey($data['stage_id'])->first();
            $this->ensure($stage !== null, 'Tahap harus berasal dari SPK ini.');
            $reference = $data['qc_submission_id'] ?? null;
            if ($reference) {
                $submission = QcSubmission::whereKey($reference)->whereHas('stage', fn ($stages) => $stages->where('work_order_id', $work->id))->first();
                $this->ensure($submission && $submission->failed > 0, 'Pilih hasil QC gagal dari SPK ini.');
                $this->ensure($data['reason'] !== 'scrap' || $submission->scrapped > 0, 'Hasil QC tersebut belum ditetapkan rusak permanen.');
            }
            $rows = $data['items'] ?? [['item_id' => $data['item_id'] ?? null, 'quantity' => $data['quantity'] ?? 0]];
            $rows = collect($rows)->filter(fn ($row) => (float) ($row['quantity'] ?? 0) > 0)->values();
            $this->ensure($rows->isNotEmpty(), 'Isi minimal satu bahan dengan jumlah lebih dari 0.');
            $summaryParts = [];
            foreach ($rows as $row) {
                $qty = round((float) $row['quantity'], 3);
                $this->ensure($qty > 0 && $qty == (float) $row['quantity'], 'Alasan dan jumlah bahan tambahan harus valid.');
                $item = Item::where('kind', 'material')->findOrFail($row['item_id']);
                $requirement = $work->materials()->firstOrCreate(['item_id' => $item->id], ['quantity' => 0, 'initial_quantity' => 0]);
                $this->ensure(! $requirement->additions()->whereNull('cancelled_at')->whereColumn('issued', '<', 'quantity')->exists(),
                    'Bahan '.$item->name.' sudah memiliki permintaan tambahan yang belum terpenuhi.');
                $addition = $requirement->additions()->create([
                    'stage_id' => $stage->id,
                    'qc_submission_id' => $reference,
                    'quantity' => $qty,
                    'reason' => $data['reason'],
                    'notes' => $data['notes'] ?? null,
                    'created_by' => $this->actor->id,
                ]);
                $requirement->update(['initial_quantity' => $requirement->initial, 'quantity' => round($requirement->quantity + $addition->quantity, 3)]);
                $this->audit('work', $work->id, 'Bahan tambahan diminta', [
                    'addition_id' => $addition->id,
                    'quantity' => $addition->quantity,
                    'stage' => $stage->name,
                    'reason' => MaterialAddition::REASONS[$addition->reason],
                    'submission_id' => $reference,
                ]);
                $summaryParts[] = $item->name.' ('.\App\Support\Format::qty($addition->quantity).' '.$item->unit.')';
            }
            NotificationHub::notifyRoles(
                ['warehouse', 'clerk'],
                'addition_requested',
                'Permintaan bahan tambahan',
                $work->number.' · '.implode(', ', $summaryParts).'.',
                route('warehouse.tasks', ['group' => 'out', 'tab' => 'bahan']),
                'work',
                $work->id,
                $this->actor
            );

            return $work->id;
        });
    }

    public function cancelMaterial(MaterialAddition $addition, string $reason, string $token): int
    {
        return $this->run('production.manage', $token, 'work.material-cancel.'.$addition->id, function () use ($addition, $reason) {
            $work = WorkOrder::whereHas('materialAdditions', fn ($rows) => $rows->whereKey($addition->id))->lockForUpdate()->firstOrFail();
            $addition = $addition->fresh(['requirement']);
            $this->ensure($work->status !== 'closed' && $addition->remaining > 0, 'Tidak ada permintaan aktif yang bisa dibatalkan.');
            $requirement = $addition->requirement;
            $requirement->update(['quantity' => round($requirement->quantity - $addition->remaining, 3)]);
            $addition->update(['cancelled_at' => now()]);
            $this->audit('work', $work->id, 'Sisa permintaan bahan dibatalkan', ['addition_id' => $addition->id, 'reason' => $reason]);

            return $work->id;
        });
    }

    public function authorizeReplacement(WorkOrder $work, int $quantity, string $reason, string $token): int
    {
        return $this->run('production.manage', $token, 'work.replacement.'.$work->id, function () use ($work, $quantity, $reason) {
            $work = WorkOrder::lockForUpdate()->findOrFail($work->id);
            $this->notHeld($work);
            $this->ensure($work->status !== 'closed' && $quantity > 0 && $quantity <= $work->unplanned_replacement,
                'Jumlah pengganti melebihi rusak permanen yang belum direncanakan.');
            $this->ensure($work->replacementMaterialsReady(), 'Tuntaskan penyerahan bahan tambahan untuk produksi pengganti.');
            $work->increment('replacement_quantity', $quantity);
            $this->audit('work', $work->id, 'Produksi pengganti dibuka', ['quantity' => $quantity, 'reason' => $reason]);

            return $work->id;
        });
    }

    public function start(Stage $stage, string $token, ?string $obstacle = null): int
    {
        return $this->run('production.operate', $token, 'stage.start.'.$stage->id, function () use ($stage, $obstacle) {
            $work = WorkOrder::lockForUpdate()->findOrFail($stage->work_order_id);
            $stage = $stage->fresh();
            $this->operator($work);
            $this->notHeld($work);
            $this->ensure($work->status !== 'closed', 'SPK telah ditutup.');
            $this->ensure($work->hasInitialMaterials(), 'Bahan awal belum seluruhnya diserahkan dan diterima Produksi.');
            $this->ensure($work->stageCapacity($stage) > 0, 'Belum ada hasil lolos dari tahap sebelumnya.');
            $stage->update(['started_at' => $stage->started_at ?? now(), 'obstacle' => $obstacle]);
            $work->update(['status' => 'running']);
            $this->audit('work', $work->id, 'Tahap dimulai / hambatan diperbarui', ['stage' => $stage->name, 'obstacle' => $obstacle]);

            return $work->id;
        });
    }

    public function logDaily(Stage $stage, array $data, string $token): int
    {
        return $this->run('production.operate', $token, 'stage.daily.'.$stage->id, function () use ($stage, $data) {
            $work = WorkOrder::lockForUpdate()->findOrFail($stage->work_order_id);
            $stage = $stage->fresh(['submissions']);
            $this->operator($work);
            $this->notHeld($work);
            $this->ensure($work->status !== 'closed' && $stage->started_at !== null, 'Mulai tahap sebelum mencatat hasil.');
            $start = Carbon::parse($data['started_at']);
            $end = Carbon::parse($data['finished_at']);
            $this->ensure($start->gte($stage->started_at) && $end->gte($start) && $end->lte(now()), 'Periksa waktu aktual; tidak boleh sebelum tahap dimulai atau di masa depan.');
            $this->ensure($data['target'] > 0 && $data['quantity'] >= 0 && mb_strlen(trim($data['notes'])) >= 5, 'Target, jumlah aktual dan catatan kendala/tindak lanjut wajib valid.');
            $fresh = $stage->submissions->whereNull('parent_id');
            $unlogged = $fresh->sum('quantity') - ProductionLogAllocation::whereIn('qc_submission_id', $fresh->pluck('id'))->sum('quantity');
            $logged = ProductionDailyLog::where('stage_id', $stage->id)->sum('quantity');
            $this->ensure($data['quantity'] <= $work->stageCapacity($stage) - $logged - $unlogged, 'Hasil baru melebihi kapasitas tahap atau sudah dicatat. Rework dicatat melalui pengajuan ulang sumber gagal.');
            $log = ProductionDailyLog::create(['stage_id' => $stage->id, 'operator_id' => $this->actor->id,
                'work_date' => $start->toDateString(), 'target' => $data['target'], 'quantity' => $data['quantity'],
                'started_at' => $start, 'finished_at' => $end, 'notes' => $data['notes']]);
            $this->audit('work', $work->id, 'Hasil kerja harian dicatat', ['log_id' => $log->id, 'stage_id' => $stage->id, 'quantity' => $log->quantity]);

            return $work->id;
        });
    }

    public function handoverOutput(WorkOrder $work, int $quantity, string $notes, string $token, ?string $signaturePath = null, ?string $proofPath = null, bool $allowShortage = false): int
    {
        $permission = $this->actor->role === 'production' ? 'production.manage' : 'production.operate';

        return $this->run($permission, $token, 'work.output-handover.'.$work->id, function () use ($work, $quantity, $notes, $signaturePath, $proofPath, $allowShortage) {
            $work = WorkOrder::lockForUpdate()->findOrFail($work->id)->load('stages.submissions', 'productionRequest.orderLine.order');
            if ($this->actor->role === 'operator') {
                $this->operator($work);
            }
            $this->notHeld($work);
            $this->ensure(
                $work->pendingQualityCount() === 0 && $work->activeReworkCount() === 0 && $work->scrapProposedCount() === 0,
                'Masih ada antrean QC, perbaikan, atau usulan rusak yang tertahan sebelum serah hasil ke Gudang.'
            );
            if (! ($allowShortage && $this->actor->role === 'production')) {
                $this->ensure(
                    $work->unplanned_replacement === 0 && $work->final_passed >= $work->quantity,
                    'Hasil lolos QC final harus genap memenuhi target SPK ('.$work->final_passed.'/'.$work->quantity.' pcs) sebelum mengajukan jemput Gudang.'
                );
            }
            $submitted = OutputHandover::where('work_order_id', $work->id)->sum('quantity');
            $this->ensure($work->status !== 'closed' && $quantity > 0 && $quantity <= $work->final_passed - max($submitted, $work->received), 'Jumlah melebihi hasil lolos final yang belum diajukan.');
            $handover = OutputHandover::create(['number' => self::number('STH'), 'work_order_id' => $work->id,
                'quantity' => $quantity, 'notes' => $notes, 'created_by' => $this->actor->id,
                'ttd_pengirim_path' => $signaturePath, 'bukti_serah_path' => $proofPath]);
            $this->audit('work', $work->id, 'Produksi menyatakan selesai & meminta Gudang menjemput hasil', [
                'handover_id' => $handover->id,
                'quantity' => $quantity,
                'has_proof' => (bool) $proofPath,
            ]);
            NotificationHub::notifyRoles(
                ['warehouse', 'clerk'],
                'sth_issued',
                'Permintaan jemput hasil produksi',
                $handover->number.' dari '.$work->number.' ('.$quantity.' pcs lolos final) selesai di area Produksi dan siap dijemput Petugas Gudang.',
                route('warehouse.tasks', ['group' => 'in', 'tab' => 'produksi']),
                'work',
                $work->id,
                $this->actor
            );

            return $handover->id;
        });
    }

    public function submit(Stage $stage, int $quantity, ?int $parentId, string $notes, string $token, ?string $proofPath = null): int
    {
        return $this->run('production.operate', $token, 'stage.submit.'.$stage->id, function () use ($stage, $quantity, $parentId, $notes, $proofPath) {
            $work = WorkOrder::lockForUpdate()->findOrFail($stage->work_order_id);
            $stage = $stage->fresh(['submissions']);
            $this->operator($work);
            $this->notHeld($work);
            $this->ensure($work->status !== 'closed' && (bool) $stage->started_at, 'Mulai tahap sebelum menyetor hasil.');
            $this->ensure(! $stage->is_final || $stage->requires_qc, 'Tahap terakhir wajib melalui QC sebelum packing.');
            $this->ensure($stage->requires_qc || ! $parentId, 'Pengajuan rework hanya berlaku pada titik pemeriksaan QC.');
            if ($parentId) {
                $parent = $stage->submissions->firstWhere('id', $parentId);
                $this->ensure((bool) $parent, 'Sumber rework bukan milik tahap ini.');
                $this->ensure($quantity <= $parent->availableForRework(), 'Jumlah rework melebihi unit gagal yang belum ditangani.');
            } else {
                if ($stage->position === 1 && $quantity > $stage->remainingFresh($work->quantity)) {
                    $this->ensure($work->replacementMaterialsReady(), 'Bahan tambahan untuk produksi pengganti belum terpenuhi.');
                }
                $this->ensure($quantity <= $stage->remainingFresh($work->stageCapacity($stage)), 'Pengajuan melebihi hasil lolos tahap sebelumnya atau sudah diajukan.');
            }
            $this->ensure($quantity > 0, 'Jumlah harus positif.');
            $logs = $parentId ? collect() : ProductionDailyLog::where('stage_id', $stage->id)->with('allocations')->orderBy('id')->get();
            $unsubmittedLogs = (int) $logs->sum('unsubmitted');
            if (! $parentId && $unsubmittedLogs === 0) {
                // Unified atomic recording: create daily log + allocation in the same transaction so Operator inputs one quantity without double-counting.
                $autoLog = ProductionDailyLog::create([
                    'stage_id' => $stage->id,
                    'operator_id' => $this->actor->id,
                    'work_date' => today()->toDateString(),
                    'target' => $work->quantity,
                    'quantity' => $quantity,
                    'started_at' => $stage->started_at ?? now(),
                    'finished_at' => now(),
                    'notes' => $notes,
                ]);
                $autoLog->setRelation('allocations', collect());
                $logs = collect([$autoLog]);
            } elseif (! $parentId) {
                $this->ensure($quantity <= $unsubmittedLogs, 'Jumlah melebihi hasil harian yang belum diajukan. Catat hasil baru terlebih dahulu.');
            }
            $submission = $stage->submissions()->create(['parent_id' => $parentId, 'quantity' => $quantity, 'notes' => $notes,
                'submitted_by' => $this->actor->id] + ($proofPath ? ['bukti_pengajuan_path' => $proofPath] : []));
            if (! $stage->requires_qc) {
                // This is a production output record, not a QC decision: no
                // inspection is created and the output never enters the QC queue.
                $submission->update(['reviewed' => $quantity, 'passed' => $quantity]);
            }
            $remaining = $quantity;
            foreach ($logs as $log) {
                $use = min($remaining, $log->unsubmitted);
                if ($use > 0) {
                    $log->allocations()->create(['qc_submission_id' => $submission->id, 'quantity' => $use]);
                    $remaining -= $use;
                }
            }
            // Sync daily realization on the canonical Stage #1 measurement point only (no cross-stage double counting).
            if (! $parentId && (int) $stage->position === 1 && $work->scheduleSlot) {
                $toCredit = $quantity;
                foreach ($work->scheduleSlot->allocations()->orderBy('work_date')->get() as $alloc) {
                    $space = max(0, (int) $alloc->quantity - (int) $alloc->completed_qty);
                    if ($space > 0 && $toCredit > 0) {
                        $add = min($space, $toCredit);
                        $alloc->update(['completed_qty' => (int) $alloc->completed_qty + $add]);
                        $toCredit -= $add;
                    }
                }
            }
            $action = ! $stage->requires_qc ? 'Hasil tahap dicatat' : ($parentId ? 'Perbaikan diajukan QC ulang' : 'Hasil tahap diajukan QC');
            $this->audit('work', $work->id, $action, ['stage' => $stage->name, 'quantity' => $quantity]);
            if ($stage->requires_qc) {
                NotificationHub::notifyRoles(
                    ['qc'],
                    'qc_submitted',
                    $parentId ? 'Pengajuan QC ulang (Rework)' : 'Setoran pemeriksaan QC baru',
                    $work->number.' · '.$stage->name.' ('.$quantity.' pcs) masuk antrean QC.',
                    route('quality.index'),
                    'work',
                    $work->id,
                    $this->actor
                );
            }

            return $work->id;
        });
    }

    public function inspect(QcSubmission $submission, array $data, string $token): int
    {
        return $this->run('quality.manage', $token, 'qc.inspect.'.$submission->id, function () use ($submission, $data) {
            $work = $this->lockSubmissionWork($submission);
            $submission = $submission->fresh();
            $this->ensure($submission->stage->requires_qc, 'Tahap ini hanya mencatat hasil produksi dan bukan titik pemeriksaan QC.');
            $this->ensure($work->status !== 'closed', 'SPK telah ditutup.');
            $this->ensure($submission->submitted_by !== $this->actor->id, 'Pengaju hasil tidak dapat memeriksa hasilnya sendiri.');
            $count = $data['passed'] + $data['failed'];
            $remainingBefore = max(0, (int) $submission->quantity - (int) $submission->reviewed);
            $this->ensure($count > 0 && $count <= $remainingBefore, 'Jumlah diperiksa melebihi sisa antrean atau kosong.');
            $this->ensure(! $submission->stage->is_final || $work->final_passed + $data['passed'] <= $work->quantity,
                'Jumlah lolos final melebihi target SPK.');
            $this->ensure(! $data['failed'] || (! empty($data['defect']) && ! empty($data['cause'])), 'Jenis cacat dan penyebab wajib untuk hasil gagal.');
            $scrapProposedQty = (int) ($data['propose_scrap_qty'] ?? 0);
            $this->ensure($scrapProposedQty >= 0 && $scrapProposedQty <= (int) $data['failed'], 'Usulan rusak permanen tidak boleh melebihi jumlah tidak lolos.');
            $reworkQty = max(0, (int) $data['failed'] - $scrapProposedQty);
            $remainingAfter = max(0, $remainingBefore - $count);
            $submission->inspections()->create([
                'number' => self::sequentialNumber('QC', 'pemeriksaan_qc'),
                'passed' => $data['passed'],
                'failed' => $data['failed'],
                'remaining_after' => $remainingAfter,
                'defect' => $data['defect'] ?? null,
                'cause' => $data['cause'] ?? null,
                'notes' => $data['notes'] ?? null,
                'rework_qty' => $reworkQty,
                'scrap_proposed_qty' => $scrapProposedQty,
                'scrap_reason' => $scrapProposedQty > 0 ? ($data['scrap_reason'] ?? null) : null,
                'bukti_qc_path' => $data['bukti_qc_path'] ?? null,
                'inspected_by' => $this->actor->id,
            ]);
            $submission->update(['reviewed' => $submission->reviewed + $count, 'passed' => $submission->passed + $data['passed'], 'failed' => $submission->failed + $data['failed']]);
            $this->audit('work', $work->id, 'QC diperiksa', ['submission_id' => $submission->id, 'passed' => $data['passed'], 'failed' => $data['failed']]);

            return $work->id;
        });
    }

    public function proposeScrap(QcSubmission $submission, int $quantity, string $reason, string $token): int
    {
        return $this->run('quality.manage', $token, 'qc.scrap-propose.'.$submission->id, function () use ($submission, $quantity, $reason) {
            $work = $this->lockSubmissionWork($submission);
            $submission = $submission->fresh();
            $this->ensure($submission->stage->requires_qc, 'Usulan rusak permanen hanya berlaku untuk titik pemeriksaan QC.');
            $this->ensure($work->status !== 'closed', 'SPK sudah ditutup.');
            $available = $submission->availableForRework();
            $this->ensure($quantity > 0 && $quantity <= $available, 'Jumlah usulan melebihi sisa unit gagal.');
            $submission->increment('scrap_proposed', $quantity);
            $this->audit('work', $submission->stage->work_order_id, 'Rusak permanen diusulkan', ['submission_id' => $submission->id, 'quantity' => $quantity, 'reason' => $reason]);
            NotificationHub::notifyRoles(
                ['production'],
                'scrap_proposed',
                'Usulan rusak permanen QC',
                $work->number.' · '.$quantity.' pcs pada '.$submission->stage->name.' menunggu keputusan Kepala Produksi.',
                route('production.show', $work),
                'work',
                $work->id,
                $this->actor
            );

            return $submission->stage->work_order_id;
        });
    }

    public function decideScrap(QcSubmission $submission, bool $accepted, string $reason, string $token): int
    {
        return $this->run('production.manage', $token, 'qc.scrap-decide.'.$submission->id, function () use ($submission, $accepted, $reason) {
            $work = $this->lockSubmissionWork($submission);
            $submission = $submission->fresh();
            $this->ensure($work->status !== 'closed' && $submission->scrap_proposed > 0, 'Tidak ada usulan rusak permanen pada SPK aktif.');
            $quantity = $submission->scrap_proposed;
            $submission->update(['scrapped' => $submission->scrapped + ($accepted ? $quantity : 0), 'scrap_proposed' => 0]);
            $this->audit('work', $submission->stage->work_order_id, $accepted ? 'Rusak permanen ditetapkan' : 'Usulan rusak ditolak', ['submission_id' => $submission->id, 'quantity' => $quantity, 'reason' => $reason]);

            return $submission->stage->work_order_id;
        });
    }

    public function reconcile(MaterialRequirement $material, float $consumed, float $waste, string $token): int
    {
        return $this->recordMaterialUsage($material->workOrder, [$material->id => ['consumed' => $consumed, 'waste' => $waste]], $token);
    }

    /** @param array<int, array{consumed: float|string, waste: float|string}> $usage Jumlah kumulatif per kebutuhan bahan. */
    public function recordMaterialUsage(WorkOrder $work, array $usage, string $token): int
    {
        return $this->run('production.operate', $token, 'material.usage.'.$work->id, function () use ($work, $usage) {
            $work = WorkOrder::lockForUpdate()->findOrFail($work->id);
            $this->operator($work);
            $this->ensure($work->status !== 'closed', 'SPK telah ditutup.');
            $materials = $work->materials()->with('item')->whereIn('id', array_keys($usage))->get();
            $this->ensure($usage !== [] && $materials->count() === count($usage), 'Bahan tidak termasuk dalam SPK ini. Muat ulang halaman.');

            foreach ($materials as $material) {
                $consumed = (float) $usage[$material->id]['consumed'];
                $waste = (float) $usage[$material->id]['waste'];
                $this->ensure($consumed >= 0 && $waste >= $material->transit_waste
                    && round($consumed + $waste + $material->transit_loss + $material->returned, 3) <= (float) $material->issued,
                    "{$material->item->name}: jumlah terpakai dan rusak melebihi bahan yang diserahkan atau mengurangi selisih transit tercatat.");
                if ($consumed === (float) $material->consumed && $waste === (float) $material->waste) {
                    continue;
                }
                $material->update(['consumed' => $consumed, 'waste' => $waste]);
                $this->audit('work', $work->id, 'Pemakaian bahan dicatat', ['material_id' => $material->id, 'consumed' => $consumed, 'waste' => $waste]);
            }

            return $work->id;
        });
    }

    public function close(WorkOrder $work, string $reason, string $token, bool $allowShortage = false): int
    {
        return $this->run('production.manage', $token, 'work.close.'.$work->id, function () use ($work, $reason, $allowShortage) {
            $work = WorkOrder::lockForUpdate()->findOrFail($work->id)->load(['materials.item', 'materialAdditions', 'stages.submissions']);
            $this->ensure($work->status !== 'closed', 'SPK sudah ditutup.');
            $this->ensure($work->final_passed >= $work->quantity || $allowShortage || $work->isHeld(),
                'Target hasil belum tercapai. Selesaikan pengganti atau catat penutupan dengan kekurangan.');
            $this->ensure($work->final_passed == $work->received, 'Masih ada hasil baik yang belum diterima Gudang.');
            $this->ensure($work->received >= $work->quantity || $allowShortage || $work->isHeld(),
                'Target hasil belum tercapai. Selesaikan pengganti atau catat penutupan dengan kekurangan.');
            $this->ensure($work->materialAdditions->every(fn ($addition) => $addition->remaining <= 0), 'Tuntaskan atau batalkan sisa permintaan bahan tambahan.');
            $this->ensure($work->materialReturns()->with('lines')->whereNull('cancelled_at')->get()->every(fn ($ret) => $ret->remaining <= 0), 'Tuntaskan atau batalkan pengembalian sisa bahan yang masih menunggu Gudang.');
            $this->ensure($work->stages->every(fn ($s) => $s->pending === 0 && $s->rework === 0 && $s->submissions->sum('scrap_proposed') === 0), 'Antrean QC, perbaikan, atau keputusan rusak belum selesai.');
            $unreconciled = $work->materials->first(fn ($m) => $m->unreconciled != 0);
            if ($unreconciled) {
                $remaining = \App\Support\Format::qty($unreconciled->unreconciled);
                $this->ensure(false, "Pemakaian bahan belum lengkap. {$unreconciled->item->name} masih tersisa {$remaining} {$unreconciled->item->unit}. Operator mencatat bahan terpakai dan rusak, lalu sisanya dikembalikan ke Gudang.");
            }
            $work->update(['status' => 'closed', 'closing_reason' => $reason]);
            $this->audit('work', $work->id, 'SPK ditutup', ['reason' => $reason, 'shortage' => $work->quantity - $work->received]);

            return $work->id;
        });
    }

    private function lockSubmissionWork(QcSubmission $submission): WorkOrder
    {
        return WorkOrder::whereHas('stages.submissions', fn ($rows) => $rows->whereKey($submission->id))->lockForUpdate()->firstOrFail();
    }

    private function operator(WorkOrder $work): void
    {
        $this->ensure($work->operator_id === $this->actor->id, 'SPK ditugaskan kepada operator lain.');
    }

    private function notHeld(WorkOrder $work): void
    {
        $this->ensure(! $work->isHeld(), 'Pesanan asal sedang direvisi atau tidak aktif. Pekerjaan baru ditahan; tuntaskan QC/bahan terdahulu bersama Kepala Produksi.');
    }

    public function decideRevision(OrderRevision $revision, bool $accepted, string $reason, string $token): int
    {
        return $this->run('production.manage', $token, 'revision.decide.'.$revision->id, function () use ($revision, $accepted, $reason) {
            $revision = $revision->fresh();
            $order = \App\Models\Order::lockForUpdate()->findOrFail($revision->order_id);
            $this->ensure($revision->status === 'pending' && $order->status === 'revision', 'Permintaan revisi sudah diputuskan.');
            if ($accepted) {
                $lines = $order->lines()->with('productionRequest.workOrders', 'reservation')->get();
                $this->ensure($lines->every(fn ($l) => ! $l->productionRequest || $l->productionRequest->workOrders->every(fn ($w) => $w->status === 'closed')),
                    'Rekonsiliasi bahan, QC, dan hasil; tutup SPK lama sebelum menerima revisi. Catat dampak biaya dalam alasan keputusan.');
                foreach ($lines as $line) {
                    if ($r = $line->reservation) {
                        Item::whereKey($r->item_id)->decrement('reserved', $r->quantity);
                        $r->update(['quantity' => 0]);
                    }
                    $line->update(['active' => false]);
                }
                $p = $revision->proposal;
                $item = Item::create(['code' => self::number('CUS'), 'name' => $order->title.' v'.($order->version + 1), 'kind' => 'custom', 'unit' => 'pcs',
                    'material' => $p['specification']['material'], 'dimensions' => $p['specification']['dimensions'], 'price' => $p['unit_price']]);
                $order->allLines()->create(['item_id' => $item->id, 'name' => $item->name, 'quantity' => $p['quantity'], 'unit_price' => $p['unit_price'], 'active' => true]);
                $order->update(['version' => $order->version + 1, 'status' => 'draft', 'specification' => $p['specification'],
                    'total' => $p['quantity'] * $p['unit_price'] + $order->ongkos_kirim, 'official_unit_price' => $p['official_unit_price'] ?? null,
                    'due_date' => $p['due_date'], 'confirmed_at' => null, 'draft_design_path' => null]);
            } else {
                $order->update(['status' => 'confirmed']);
            }
            $revision->update(['status' => $accepted ? 'accepted' : 'rejected', 'decision_reason' => $reason, 'decided_by' => $this->actor->id, 'decided_at' => now()]);
            $this->audit('order', $order->id, $accepted ? 'Revisi diterima; tunggu kesepakatan versi baru' : 'Revisi ditolak; lanjut versi lama',
                ['reason' => $reason, 'revision_id' => $revision->id, 'old_stock' => 'Hasil versi lama tetap terkait item Custom lama; tidak menjadi Ready Stock.']);

            return $order->id;
        });
    }
}
