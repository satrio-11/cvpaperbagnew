<?php

namespace App\Services;

use App\Models\Item;
use App\Models\MaterialAddition;
use App\Models\MaterialDelivery;
use App\Models\MaterialDeliveryItem;
use App\Models\MaterialRequirement;
use App\Models\MaterialTransfer;
use App\Models\ScheduleResource;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\Format;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class MaterialDeliveryService extends Operation
{
    public static function productionResource(): ?ScheduleResource
    {
        return ScheduleResource::where('active', true)->orderBy('id')->first();
    }

    public static function isWorkingDay(Carbon $date): bool
    {
        $resource = self::productionResource();
        if ($resource) {
            return DailyCapacity::isWorkingDay($resource, $date);
        }

        return in_array($date->dayOfWeekIso, [1, 2, 3, 4, 5, 6], true);
    }

    public static function nextWorkingDay(Carbon $date): Carbon
    {
        $cursor = $date->copy()->startOfDay();
        for ($i = 0; $i < 60; $i++) {
            if (self::isWorkingDay($cursor)) {
                return $cursor;
            }
            $cursor->addDay();
        }

        return $date->copy()->startOfDay();
    }

    public static function previousWorkingDay(Carbon $date): Carbon
    {
        $cursor = $date->copy()->subDay()->startOfDay();
        for ($i = 0; $i < 30; $i++) {
            if (self::isWorkingDay($cursor)) {
                return $cursor;
            }
            $cursor->subDay();
        }

        return $date->copy()->startOfDay();
    }

    public static function recommendedDeliveryDate(WorkOrder $work): Carbon
    {
        $anchor = $work->scheduleSlot?->start_date ?? $work->need_by_date ?? today();
        $candidate = self::previousWorkingDay($anchor->copy());
        $today = today();

        if ($candidate->lt($today)) {
            return self::nextWorkingDay($today);
        }

        return $candidate;
    }

    /**
     * Active un-dispatched planned quantities grouped by item_id.
     * Ensures multiple scheduled deliveries cannot double-allocate the same stock.
     *
     * @return Collection<int, float>
     */
    public static function scheduledReservedByItem(): Collection
    {
        return MaterialDeliveryItem::query()
            ->join('pengiriman_bahan', 'pengiriman_bahan.id', '=', 'detail_pengiriman_bahan.material_delivery_id')
            ->join('kebutuhan_bahan_spk', 'kebutuhan_bahan_spk.id', '=', 'detail_pengiriman_bahan.material_requirement_id')
            ->whereNull('pengiriman_bahan.dispatched_at')
            ->whereNull('pengiriman_bahan.cancelled_at')
            ->groupBy('kebutuhan_bahan_spk.item_id')
            ->selectRaw('kebutuhan_bahan_spk.item_id as item_id, SUM(detail_pengiriman_bahan.planned_quantity) as total_planned')
            ->pluck('total_planned', 'item_id')
            ->map(fn ($qty) => round((float) $qty, 3));
    }

    /**
     * @return Collection<int, float>
     */
    public static function scheduledByRequirement(): Collection
    {
        return MaterialDeliveryItem::query()
            ->join('pengiriman_bahan', 'pengiriman_bahan.id', '=', 'detail_pengiriman_bahan.material_delivery_id')
            ->whereNull('pengiriman_bahan.dispatched_at')
            ->whereNull('pengiriman_bahan.cancelled_at')
            ->whereNull('detail_pengiriman_bahan.material_addition_id')
            ->groupBy('detail_pengiriman_bahan.material_requirement_id')
            ->selectRaw('detail_pengiriman_bahan.material_requirement_id as req_id, SUM(detail_pengiriman_bahan.planned_quantity) as total_planned')
            ->pluck('total_planned', 'req_id')
            ->map(fn ($qty) => round((float) $qty, 3));
    }

    /**
     * @return Collection<int, float>
     */
    public static function scheduledByAddition(): Collection
    {
        return MaterialDeliveryItem::query()
            ->join('pengiriman_bahan', 'pengiriman_bahan.id', '=', 'detail_pengiriman_bahan.material_delivery_id')
            ->whereNull('pengiriman_bahan.dispatched_at')
            ->whereNull('pengiriman_bahan.cancelled_at')
            ->whereNotNull('detail_pengiriman_bahan.material_addition_id')
            ->groupBy('detail_pengiriman_bahan.material_addition_id')
            ->selectRaw('detail_pengiriman_bahan.material_addition_id as add_id, SUM(detail_pengiriman_bahan.planned_quantity) as total_planned')
            ->pluck('total_planned', 'add_id')
            ->map(fn ($qty) => round((float) $qty, 3));
    }

    /**
     * Build compact per-SPK readiness and detailed line breakdown without summing mixed units.
     *
     * @return array<string, mixed>
     */
    public static function workOrderMaterialOverview(
        WorkOrder $work,
        ?Collection $scheduledByItem = null,
        ?Collection $scheduledByReq = null,
        ?Collection $scheduledByAdd = null
    ): array {
        $scheduledByItem ??= self::scheduledReservedByItem();
        $scheduledByReq ??= self::scheduledByRequirement();
        $scheduledByAdd ??= self::scheduledByAddition();

        $work->loadMissing([
            'productionRequest.item',
            'operator',
            'scheduleSlot',
            'materials.item',
            'materialAdditions.requirement.item',
            'materialTransfers.lines.receipts',
        ]);

        $lines = [];
        $allFull = true;
        $anySchedulableStock = false;
        $totalUnscheduled = 0.0;
        $totalScheduled = 0.0;
        $shortfallLabels = [];
        $additionPendingCount = 0;

        foreach ($work->materials as $req) {
            $item = $req->item;
            $unit = $item->unit ?: 'pcs';
            $itemScheduled = (float) ($scheduledByItem->get($item->id) ?? 0.0);
            $freeStock = max(0.0, round((float) $item->available - $itemScheduled, 3));

            $initialNeed = (float) $req->initial;
            $initialIssued = min($initialNeed, (float) $req->issued);
            $initialRemaining = (float) $req->initial_remaining;
            $reqScheduled = (float) ($scheduledByReq->get($req->id) ?? 0.0);
            $unscheduled = max(0.0, round($initialRemaining - $reqScheduled, 3));

            if ($unscheduled > 0) {
                $totalUnscheduled += $unscheduled;
                if ($freeStock > 0) {
                    $anySchedulableStock = true;
                }
                if ($freeStock + 1e-9 < $unscheduled) {
                    $allFull = false;
                    $short = round($unscheduled - $freeStock, 3);
                    $shortfallLabels[] = $item->name.' kurang '.Format::qty($short).' '.$unit;
                }
            }
            $totalScheduled += $reqScheduled;

            $lines[] = [
                'kind' => 'initial',
                'id' => $req->id,
                'item' => $item,
                'name' => $item->name,
                'code' => $item->code,
                'unit' => $unit,
                'need' => $initialNeed,
                'issued' => $initialIssued,
                'remaining' => $initialRemaining,
                'scheduled' => $reqScheduled,
                'unscheduled' => $unscheduled,
                'free_stock' => $freeStock,
                'transit_pending' => (float) $req->unreconciled,
                'reason_label' => null,
            ];
        }

        foreach ($work->materialAdditions->whereNull('cancelled_at') as $addition) {
            $req = $addition->requirement;
            $item = $req->item;
            $unit = $item->unit ?: 'pcs';
            $itemScheduled = (float) ($scheduledByItem->get($item->id) ?? 0.0);
            $freeStock = max(0.0, round((float) $item->available - $itemScheduled, 3));
            $addRem = (float) $addition->remaining;
            $addSched = (float) ($scheduledByAdd->get($addition->id) ?? 0.0);
            $unscheduled = max(0.0, round($addRem - $addSched, 3));

            if ($addRem > 0) {
                $additionPendingCount++;
            }
            if ($unscheduled > 0 && $req->initial_remaining <= 0) {
                $totalUnscheduled += $unscheduled;
                if ($freeStock > 0) {
                    $anySchedulableStock = true;
                }
                if ($freeStock + 1e-9 < $unscheduled) {
                    $allFull = false;
                    $short = round($unscheduled - $freeStock, 3);
                    $shortfallLabels[] = $item->name.' (Tambahan) kurang '.Format::qty($short).' '.$unit;
                }
            }
            $totalScheduled += $addSched;

            if ($addRem > 0 || $addSched > 0) {
                $lines[] = [
                    'kind' => 'addition',
                    'id' => $addition->id,
                    'addition' => $addition,
                    'requirement' => $req,
                    'item' => $item,
                    'name' => $item->name.' (Tambahan)',
                    'code' => $item->code,
                    'unit' => $unit,
                    'need' => (float) $addition->quantity,
                    'issued' => (float) $addition->issued,
                    'remaining' => $addRem,
                    'scheduled' => $addSched,
                    'unscheduled' => $unscheduled,
                    'free_stock' => $freeStock,
                    'transit_pending' => 0.0,
                    'reason_label' => MaterialAddition::REASONS[$addition->reason] ?? $addition->reason,
                ];
            }
        }

        $transitRemaining = round((float) $work->materialTransfers->whereNull('cancelled_at')->whereNotNull('issued_at')
            ->flatMap->lines->sum(fn ($l) => $l->remaining), 3);

        $alreadyIssuedTotal = round((float) $work->materials->sum('issued'), 3);

        if ($totalUnscheduled > 0) {
            if ($allFull && $alreadyIssuedTotal > 0) {
                $readinessCode = 'partial_ready';
                $readinessLabel = 'Diserahkan sebagian';
                $readinessTone = 'blue';
            } elseif ($allFull) {
                $readinessCode = 'ready';
                $readinessLabel = 'Siap dijadwalkan';
                $readinessTone = 'green';
            } elseif ($alreadyIssuedTotal > 0) {
                $readinessCode = 'shortage_partial';
                $readinessLabel = 'Diserahkan sebagian · Bahan kurang';
                $readinessTone = 'yellow';
            } else {
                $readinessCode = 'shortage';
                $readinessLabel = 'Bahan kurang';
                $readinessTone = 'red';
            }
        } elseif ($totalScheduled > 0) {
            $readinessCode = 'scheduled';
            $readinessLabel = 'Terjadwal';
            $readinessTone = 'blue';
        } elseif ($transitRemaining > 0) {
            $readinessCode = 'in_delivery';
            $readinessLabel = 'Dalam pengiriman';
            $readinessTone = 'blue';
        } else {
            $readinessCode = 'completed';
            $readinessLabel = 'Bahan lengkap';
            $readinessTone = 'green';
        }

        $deadlineDate = $work->scheduleSlot?->material_due_date ?? $work->scheduleSlot?->start_date ?? $work->need_by_date;
        $recommendedDate = self::recommendedDeliveryDate($work);

        return [
            'work' => $work,
            'lines' => $lines,
            'material_kind_count' => $work->materials->pluck('item_id')->unique()->count(),
            'addition_pending_count' => $additionPendingCount,
            'deadline_date' => $deadlineDate,
            'recommended_date' => $recommendedDate,
            'readiness_code' => $readinessCode,
            'readiness_label' => $readinessLabel,
            'readiness_tone' => $readinessTone,
            'can_schedule_full' => $totalUnscheduled > 0 && $allFull,
            'can_schedule_partial' => $totalUnscheduled > 0 && $anySchedulableStock,
            'has_unscheduled' => $totalUnscheduled > 0,
            'has_scheduled' => $totalScheduled > 0,
            'shortfall_labels' => $shortfallLabels,
            'transit_remaining' => $transitRemaining,
        ];
    }

    /**
     * Schedule a collective material delivery for one or more SPKs.
     */
    public function schedule(array $data, string $token): int
    {
        return $this->run('warehouse.manage', $token, 'delivery.schedule', function () use ($data) {
            $scheduledDate = Carbon::parse($data['scheduled_date'])->startOfDay();
            $scheduledTime = trim((string) ($data['scheduled_time'] ?? '08:00')) ?: '08:00';
            $isAdditional = (bool) ($data['is_additional'] ?? false);
            $additionalReason = trim((string) ($data['additional_reason'] ?? ''));
            $allowPartial = (bool) ($data['allow_partial'] ?? false);
            $notes = trim((string) ($data['notes'] ?? '')) ?: null;

            $this->ensure(! $scheduledDate->lt(today()), 'Tanggal pengiriman tidak boleh di masa lalu.');
            $this->ensure(self::isWorkingDay($scheduledDate), 'Tanggal pengiriman harus pada hari kerja aktif.');

            if ($isAdditional) {
                $this->ensure(mb_strlen($additionalReason) >= 5, 'Pengiriman tambahan wajib mencantumkan alasan minimal 5 karakter.');
            } else {
                $routineExists = MaterialDelivery::whereDate('scheduled_date', $scheduledDate->toDateString())
                    ->where('is_additional', false)
                    ->whereNull('cancelled_at')
                    ->lockForUpdate()
                    ->exists();
                $this->ensure(! $routineExists, 'Sudah terdapat 1 pengiriman rutin pada '.$scheduledDate->format('d/m/Y').'. Gabungkan ke jadwal tersebut atau tandai sebagai pengiriman tambahan mendesak.');
            }

            $assignee = User::whereKey((int) ($data['assigned_to'] ?? 0))
                ->where('active', true)
                ->lockForUpdate()
                ->first();
            $this->ensure($assignee !== null && $assignee->role === 'clerk', 'Pilih Petugas Gudang yang aktif untuk melaksanakan pengiriman.');

            $workOrderIds = collect($data['work_order_ids'] ?? [])
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0)
                ->unique()
                ->sort()
                ->values();
            $this->ensure($workOrderIds->isNotEmpty(), 'Pilih minimal satu SPK untuk dijadwalkan.');

            $works = WorkOrder::whereIn('id', $workOrderIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $this->ensure($works->count() === $workOrderIds->count(), 'Terdapat SPK yang tidak ditemukan.');

            // Lock active un-dispatched deliveries and involved items to prevent concurrent double-allocation.
            MaterialDelivery::whereNull('dispatched_at')->whereNull('cancelled_at')->orderBy('id')->lockForUpdate()->get();
            MaterialDeliveryItem::whereHas('delivery', fn ($q) => $q->whereNull('dispatched_at')->whereNull('cancelled_at'))
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $works->each(function (WorkOrder $work) {
                $work->load(['materials', 'materialAdditions', 'productionRequest.item', 'operator']);
                $this->ensure($work->status !== 'closed' && ! $work->isHeld(), 'SPK '.$work->number.' ditutup atau sedang ditahan sehingga tidak dapat dijadwalkan.');
            });

            $itemIds = $works->flatMap(fn ($w) => $w->materials->pluck('item_id'))->unique()->sort()->values();
            $items = Item::whereIn('id', $itemIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $reservedSoFar = self::scheduledReservedByItem()->all();
            $scheduledByReq = self::scheduledByRequirement();
            $scheduledByAdd = self::scheduledByAddition();

            $plannedRows = [];
            $selectedWorkIds = [];

            foreach ($works as $work) {
                foreach ($work->materials->sortBy('id') as $req) {
                    $item = $items->get($req->item_id);
                    $alreadyScheduled = (float) ($scheduledByReq->get($req->id) ?? 0.0);
                    $need = round($req->initial_remaining - $alreadyScheduled, 3);
                    if ($need <= 0) {
                        continue;
                    }

                    $free = max(0.0, round((float) $item->available - (float) ($reservedSoFar[$item->id] ?? 0.0), 3));
                    if ($free + 1e-9 < $need) {
                        $this->ensure(
                            $allowPartial,
                            'Stok bebas '.$item->name.' belum cukup untuk '.$work->number.' (butuh '.Format::qty($need).' '.$item->unit.', tersedia '.Format::qty($free).' '.$item->unit.'). Centang opsi pengiriman sebagian jika ingin menjadwalkan stok yang tersedia.'
                        );
                        $planQty = $free;
                    } else {
                        $planQty = $need;
                    }

                    if ($planQty > 0) {
                        $plannedRows[] = [
                            'work_order_id' => $work->id,
                            'material_requirement_id' => $req->id,
                            'material_addition_id' => null,
                            'planned_quantity' => $planQty,
                        ];
                        $reservedSoFar[$item->id] = round((float) ($reservedSoFar[$item->id] ?? 0.0) + $planQty, 3);
                        $selectedWorkIds[$work->id] = true;
                    }
                }

                foreach ($work->materialAdditions->whereNull('cancelled_at')->sortBy('id') as $addition) {
                    $req = $work->materials->firstWhere('id', $addition->material_requirement_id);
                    if (! $req || $req->initial_remaining > 0) {
                        continue;
                    }
                    $item = $items->get($req->item_id);
                    $alreadyScheduled = (float) ($scheduledByAdd->get($addition->id) ?? 0.0);
                    $need = round($addition->remaining - $alreadyScheduled, 3);
                    if ($need <= 0) {
                        continue;
                    }

                    $free = max(0.0, round((float) $item->available - (float) ($reservedSoFar[$item->id] ?? 0.0), 3));
                    if ($free + 1e-9 < $need) {
                        $this->ensure(
                            $allowPartial,
                            'Stok bebas '.$item->name.' untuk tambahan '.$work->number.' belum cukup (butuh '.Format::qty($need).' '.$item->unit.', tersedia '.Format::qty($free).' '.$item->unit.').'
                        );
                        $planQty = $free;
                    } else {
                        $planQty = $need;
                    }

                    if ($planQty > 0) {
                        $plannedRows[] = [
                            'work_order_id' => $work->id,
                            'material_requirement_id' => $req->id,
                            'material_addition_id' => $addition->id,
                            'planned_quantity' => $planQty,
                        ];
                        $reservedSoFar[$item->id] = round((float) ($reservedSoFar[$item->id] ?? 0.0) + $planQty, 3);
                        $selectedWorkIds[$work->id] = true;
                    }
                }
            }

            $this->ensure(! empty($plannedRows), 'Tidak ada bahan dengan stok tersedia yang dapat dijadwalkan untuk SPK terpilih.');

            $delivery = MaterialDelivery::create([
                'number' => self::sequentialNumber('KRM', 'pengiriman_bahan'),
                'scheduled_date' => $scheduledDate->toDateString(),
                'scheduled_time' => $scheduledTime,
                'is_additional' => $isAdditional,
                'additional_reason' => $isAdditional ? $additionalReason : null,
                'assigned_to' => $assignee->id,
                'created_by' => $this->actor->id,
                'notes' => $notes,
            ]);
            $delivery->items()->createMany($plannedRows);

            $spkCount = count($selectedWorkIds);
            $warehouseUrl = route('warehouse.deliveries.show', $delivery);
            $productionUrl = route('transfers.delivery', $delivery);
            $dateText = $scheduledDate->format('d/m/Y').' pukul '.$scheduledTime.' WIB';

            $this->audit('delivery', $delivery->id, 'Pengiriman kolektif bahan dijadwalkan', [
                'number' => $delivery->number,
                'scheduled_date' => $scheduledDate->toDateString(),
                'scheduled_time' => $scheduledTime,
                'assigned_to' => $assignee->id,
                'spk_ids' => array_keys($selectedWorkIds),
                'is_additional' => $isAdditional,
                'line_count' => count($plannedRows),
            ]);

            NotificationHub::notifyUsers(
                [$assignee->id],
                'delivery_assigned',
                'Tugas pengiriman bahan kolektif',
                $delivery->number.' untuk '.$spkCount.' SPK dijadwalkan '.$dateText.'. Siapkan seluruh bahan untuk diantar ke Produksi.',
                $warehouseUrl,
                'delivery',
                $delivery->id,
                $this->actor
            );

            NotificationHub::notifyRoles(
                ['production'],
                'delivery_scheduled',
                'Jadwal pengiriman bahan ditetapkan',
                $delivery->number.' ('.$spkCount.' SPK) dijadwalkan '.$dateText.' oleh '.$assignee->name.'.',
                $productionUrl,
                'delivery',
                $delivery->id,
                $this->actor
            );

            $operatorIds = $works->only(array_keys($selectedWorkIds))
                ->pluck('operator_id')
                ->filter()
                ->unique()
                ->values()
                ->all();

            if (! empty($operatorIds)) {
                NotificationHub::notifyUsers(
                    $operatorIds,
                    'delivery_scheduled',
                    'Rencana kedatangan bahan Produksi',
                    $delivery->number.' untuk SPK Anda dijadwalkan diantar ke area Produksi pada '.$dateText.'.',
                    $productionUrl,
                    'delivery',
                    $delivery->id,
                    $this->actor
                );
            }

            return $delivery->id;
        });
    }

    public function reschedule(MaterialDelivery $delivery, array $data, string $token): int
    {
        return $this->run('warehouse.manage', $token, 'delivery.reschedule.'.$delivery->id, function () use ($delivery, $data) {
            $delivery = MaterialDelivery::lockForUpdate()->findOrFail($delivery->id);
            $this->ensure(! $delivery->dispatched_at && ! $delivery->cancelled_at, 'Jadwal pengiriman yang sudah dikirim atau dibatalkan tidak dapat diubah.');

            $scheduledDate = Carbon::parse($data['scheduled_date'])->startOfDay();
            $scheduledTime = trim((string) ($data['scheduled_time'] ?? $delivery->scheduled_time ?: '08:00')) ?: '08:00';
            $isAdditional = array_key_exists('is_additional', $data) ? (bool) $data['is_additional'] : (bool) $delivery->is_additional;
            $additionalReason = trim((string) ($data['additional_reason'] ?? $delivery->additional_reason ?? ''));
            $notes = trim((string) ($data['notes'] ?? $delivery->notes ?? '')) ?: null;

            $this->ensure(! $scheduledDate->lt(today()), 'Tanggal pengiriman tidak boleh di masa lalu.');
            $this->ensure(self::isWorkingDay($scheduledDate), 'Tanggal pengiriman harus pada hari kerja aktif.');

            if ($isAdditional) {
                $this->ensure(mb_strlen($additionalReason) >= 5, 'Alasan pengiriman tambahan wajib diisi minimal 5 karakter.');
            } else {
                $routineExists = MaterialDelivery::where('id', '!=', $delivery->id)
                    ->whereDate('scheduled_date', $scheduledDate->toDateString())
                    ->where('is_additional', false)
                    ->whereNull('cancelled_at')
                    ->lockForUpdate()
                    ->exists();
                $this->ensure(! $routineExists, 'Sudah terdapat 1 pengiriman rutin pada '.$scheduledDate->format('d/m/Y').'.');
            }

            $assignee = User::whereKey((int) ($data['assigned_to'] ?? $delivery->assigned_to))
                ->where('active', true)
                ->lockForUpdate()
                ->first();
            $this->ensure($assignee !== null && $assignee->role === 'clerk', 'Petugas Gudang yang ditugaskan tidak valid atau tidak aktif.');

            $delivery->update([
                'scheduled_date' => $scheduledDate->toDateString(),
                'scheduled_time' => $scheduledTime,
                'is_additional' => $isAdditional,
                'additional_reason' => $isAdditional ? $additionalReason : null,
                'assigned_to' => $assignee->id,
                'notes' => $notes,
            ]);

            $this->audit('delivery', $delivery->id, 'Jadwal pengiriman diperbarui', [
                'scheduled_date' => $scheduledDate->toDateString(),
                'scheduled_time' => $scheduledTime,
                'assigned_to' => $assignee->id,
            ]);

            $url = route('warehouse.deliveries.show', $delivery);
            $dateText = $scheduledDate->format('d/m/Y').' pukul '.$scheduledTime.' WIB';
            NotificationHub::notifyUsers(
                [$assignee->id],
                'delivery_rescheduled',
                'Perubahan jadwal pengiriman bahan',
                $delivery->number.' diperbarui menjadi '.$dateText.'.',
                $url,
                'delivery',
                $delivery->id,
                $this->actor
            );

            return $delivery->id;
        });
    }

    public function cancel(MaterialDelivery $delivery, string $reason, string $token): int
    {
        return $this->run('warehouse.manage', $token, 'delivery.cancel.'.$delivery->id, function () use ($delivery, $reason) {
            $delivery = MaterialDelivery::lockForUpdate()->findOrFail($delivery->id);
            $this->ensure(! $delivery->dispatched_at && ! $delivery->cancelled_at, 'Pengiriman sudah dikirim atau sudah dibatalkan.');
            $cleanReason = trim($reason);
            $this->ensure(mb_strlen($cleanReason) >= 5, 'Alasan pembatalan wajib diisi minimal 5 karakter.');

            $delivery->update([
                'cancelled_at' => now(),
                'cancelled_by' => $this->actor->id,
                'cancel_reason' => $cleanReason,
            ]);

            $this->audit('delivery', $delivery->id, 'Jadwal pengiriman dibatalkan', ['reason' => $cleanReason]);

            return $delivery->id;
        });
    }

    /**
     * Petugas Gudang confirms collective preparation and physical dispatch to Production.
     * Deducts stock ONCE per line via Ledger::move and generates 1 STB (MaterialTransfer) per SPK.
     *
     * @param  array<int, array{delivery_item_id: int, quantity: float|int|string}>  $entries
     * @param  array{notes?: ?string, bukti_keluar_path?: ?string, ttd_pengirim_path?: ?string}  $evidence
     */
    public function dispatch(MaterialDelivery $delivery, array $entries, array $evidence, string $token): int
    {
        return $this->run('warehouse.execute', $token, 'delivery.dispatch.'.$delivery->id, function () use ($delivery, $entries, $evidence, $token) {
            $delivery = MaterialDelivery::lockForUpdate()->findOrFail($delivery->id);
            $this->ensure(! $delivery->dispatched_at && ! $delivery->cancelled_at, 'Pengiriman ini sudah dikirim atau dibatalkan.');
            $this->ensure((int) $delivery->assigned_to === (int) $this->actor->id, 'Pengiriman ini ditugaskan kepada petugas Gudang lain.');

            $delivery->load(['items.workOrder.operator', 'items.requirement.item', 'items.addition']);
            $this->ensure($delivery->items->isNotEmpty(), 'Daftar bahan pengiriman kosong.');

            $workIds = $delivery->items->pluck('work_order_id')->unique()->sort()->values();
            $works = WorkOrder::whereIn('id', $workIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $reqIds = $delivery->items->pluck('material_requirement_id')->unique()->sort()->values();
            $reqs = MaterialRequirement::whereIn('id', $reqIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $itemIds = $reqs->pluck('item_id')->unique()->sort()->values();
            $items = Item::whereIn('id', $itemIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $addIds = $delivery->items->pluck('material_addition_id')->filter()->unique()->sort()->values();
            $adds = $addIds->isNotEmpty()
                ? MaterialAddition::whereIn('id', $addIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id')
                : collect();

            $qtyByItemRowId = [];
            foreach ($entries as $entry) {
                $rowId = (int) ($entry['delivery_item_id'] ?? 0);
                $rawQty = $entry['quantity'] ?? 0;
                $qty = round((float) $rawQty, 3);
                $this->ensure($qty >= 0 && $qty == (float) $rawQty, 'Jumlah pengiriman aktual tidak valid atau melebihi 3 desimal.');
                $qtyByItemRowId[$rowId] = $qty;
            }

            $notes = trim((string) ($evidence['notes'] ?? '')) ?: $delivery->notes;
            $proofPath = $evidence['bukti_keluar_path'] ?? null;
            $sigPath = $evidence['ttd_pengirim_path'] ?? null;

            $initialRemainingByReq = $reqs->mapWithKeys(fn ($r) => [$r->id => (float) $r->initial_remaining])->all();
            $linesByWork = [];
            $dispatchedCount = 0;

            // Process initial material rows first so addition checks reflect this batch's initial issues cleanly.
            $orderedItems = $delivery->items->sortBy(fn ($row) => ($row->material_addition_id ? 1 : 0).'-'.$row->id);

            foreach ($orderedItems as $deliveryItem) {
                $qty = array_key_exists($deliveryItem->id, $qtyByItemRowId)
                    ? $qtyByItemRowId[$deliveryItem->id]
                    : round((float) $deliveryItem->planned_quantity, 3);

                $work = $works->get($deliveryItem->work_order_id);
                $req = $reqs->get($deliveryItem->material_requirement_id);
                $item = $items->get($req->item_id);

                if ($qty <= 0) {
                    $deliveryItem->update(['dispatched_quantity' => 0]);

                    continue;
                }

                $this->ensure($work->status !== 'closed' && ! $work->isHeld(), 'SPK '.$work->number.' ditutup atau ditahan sehingga pengeluaran ditolak.');

                if ($deliveryItem->material_addition_id) {
                    $addition = $adds->get($deliveryItem->material_addition_id);
                    $this->ensure($addition !== null && ! $addition->cancelled_at, 'Permintaan tambahan bahan tidak aktif.');
                    $this->ensure(($initialRemainingByReq[$req->id] ?? 0.0) <= 0, 'Sisa bahan awal '.$item->name.' pada '.$work->number.' harus diserahkan penuh terlebih dahulu.');
                    $this->ensure($qty <= $addition->remaining, 'Jumlah '.$item->name.' tambahan melebihi sisa kebutuhan pada '.$work->number.'.');

                    Ledger::move($this->actor, $item, -$qty, 'Penyerahan bahan tambahan', $delivery->number.' · '.$work->number, $token.'-di-'.$deliveryItem->id, $notes);
                    $addition->update(['issued' => round((float) $addition->issued + $qty, 3)]);
                    $req->update(['issued' => round((float) $req->issued + $qty, 3)]);
                } else {
                    $reqRem = round((float) ($initialRemainingByReq[$req->id] ?? 0.0), 3);
                    $this->ensure($qty <= $reqRem, 'Jumlah '.$item->name.' melebihi sisa kebutuhan pada '.$work->number.'.');

                    Ledger::move($this->actor, $item, -$qty, 'Penyerahan bahan', $delivery->number.' · '.$work->number, $token.'-di-'.$deliveryItem->id, $notes);
                    $req->update(['issued' => round((float) $req->issued + $qty, 3)]);
                    $initialRemainingByReq[$req->id] = max(0.0, round($reqRem - $qty, 3));
                }

                $deliveryItem->update(['dispatched_quantity' => $qty]);
                $linesByWork[$work->id][] = [
                    'material_requirement_id' => $req->id,
                    'material_addition_id' => $deliveryItem->material_addition_id,
                    'quantity' => $qty,
                ];
                $dispatchedCount++;
            }

            $this->ensure($dispatchedCount > 0, 'Isi minimal satu bahan dengan jumlah aktual lebih dari 0 untuk konfirmasi pengiriman.');

            $delivery->update([
                'dispatched_at' => now(),
                'dispatched_by' => $this->actor->id,
                'notes' => $notes,
                'bukti_keluar_path' => $proofPath,
                'ttd_pengirim_path' => $sigPath,
            ]);

            $transferNumbers = [];
            $operatorNotifyMap = [];

            foreach ($linesByWork as $workId => $linesToCreate) {
                $work = $works->get($workId);
                $transfer = MaterialTransfer::create([
                    'number' => self::number('STB'),
                    'work_order_id' => $work->id,
                    'material_delivery_id' => $delivery->id,
                    'created_by' => $this->actor->id,
                    'issued_by' => $this->actor->id,
                    'issued_at' => now(),
                    'notes' => $notes,
                    'ttd_pengirim_path' => $sigPath,
                    'bukti_keluar_path' => $proofPath,
                ]);
                $transfer->lines()->createMany($linesToCreate);
                $transferNumbers[] = $transfer->number;

                $this->audit('work', $work->id, 'Bahan dikirim melalui pengiriman kolektif', [
                    'delivery_id' => $delivery->id,
                    'delivery_number' => $delivery->number,
                    'transfer_id' => $transfer->id,
                    'transfer_number' => $transfer->number,
                    'line_count' => count($linesToCreate),
                ]);

                if ($work->operator_id) {
                    $operatorNotifyMap[$work->operator_id][] = $work->number.' ('.$transfer->number.')';
                }
            }

            $this->audit('delivery', $delivery->id, 'Pengiriman kolektif dikonfirmasi keluar Gudang', [
                'number' => $delivery->number,
                'transfers' => $transferNumbers,
                'has_proof' => (bool) $proofPath,
            ]);

            $prodUrl = route('transfers.delivery', $delivery);
            foreach ($operatorNotifyMap as $operatorId => $spkLabels) {
                NotificationHub::notifyUsers(
                    [(int) $operatorId],
                    'stb_dispatched',
                    'Bahan dikirim ke area Produksi',
                    $delivery->number.' membawa bahan untuk '.implode(', ', $spkLabels).'. Periksa fisik dan konfirmasi penerimaan.',
                    $prodUrl,
                    'delivery',
                    $delivery->id,
                    $this->actor
                );
            }

            NotificationHub::notifyRoles(
                ['production'],
                'stb_dispatched',
                'Pengiriman bahan dalam perjalanan ke Produksi',
                $delivery->number.' ('.count($linesByWork).' SPK) telah dikeluarkan oleh '.$this->actor->name.' dan menunggu konfirmasi Operator.',
                $prodUrl,
                'delivery',
                $delivery->id,
                $this->actor
            );
            NotificationHub::notifyRoles(
                ['warehouse'],
                'stb_dispatched',
                'Petugas sudah mengirim bahan',
                $delivery->number.' ('.count($linesByWork).' SPK) telah dikirim oleh '.$this->actor->name.' dan menunggu konfirmasi Operator.',
                route('warehouse.deliveries.show', $delivery),
                'delivery',
                $delivery->id,
                $this->actor
            );

            return $delivery->id;
        });
    }

    /**
     * Operator Produksi confirms physical receipt for ALL materials belonging to their SPKs in this delivery.
     * Multiple operators on the same collective delivery confirm strictly their own SPKs independently.
     * Does NOT deduct stock a second time.
     *
     * @param  array<int, array{line_id: int, quantity: float|int|string}>  $entries
     * @param  array{notes?: ?string, ttd_penerima_path?: ?string, bukti_terima_path?: ?string}  $evidence
     */
    public function receiveForOperator(MaterialDelivery $delivery, array $entries, array $evidence, string $token): int
    {
        return $this->run('production.operate', $token, 'delivery.receive.'.$delivery->id.'.op.'.$this->actor->id, function () use ($delivery, $entries, $evidence) {
            $delivery = MaterialDelivery::lockForUpdate()->findOrFail($delivery->id);
            $this->ensure($delivery->dispatched_at !== null && ! $delivery->cancelled_at, 'Pengiriman belum diberangkatkan oleh Gudang atau sudah dibatalkan.');

            $delivery->load(['transfers.workOrder.productionRequest.item', 'transfers.lines.receipts', 'transfers.lines.requirement.item']);

            $operatorTransfers = $delivery->transfers->filter(
                fn ($t) => ! $t->cancelled_at && (int) ($t->workOrder?->operator_id) === (int) $this->actor->id
            );
            $this->ensure($operatorTransfers->isNotEmpty(), 'Anda tidak memiliki SPK yang menjadi tanggung jawab Anda pada pengiriman ini.');

            $allowedLines = $operatorTransfers->flatMap->lines->keyBy('id');
            $allDeliveryLines = $delivery->transfers->flatMap->lines->keyBy('id');

            $this->ensure(! empty($entries), 'Tidak ada rincian bahan untuk dikonfirmasi.');

            $hasShortfall = false;
            $parsedEntries = [];
            $workIds = [];

            foreach ($entries as $entry) {
                $lineId = (int) ($entry['line_id'] ?? 0);
                $line = $allowedLines->get($lineId);
                if (! $line) {
                    $otherLine = $allDeliveryLines->get($lineId);
                    $this->ensure($otherLine === null, 'Anda tidak berwenang mengonfirmasi penerimaan untuk SPK operator lain.');
                    $this->ensure(false, 'Baris bahan tidak sesuai dengan dokumen pengiriman ini.');
                }

                $qty = round((float) ($entry['quantity'] ?? 0), 3);
                $this->ensure($qty >= 0 && $qty == (float) ($entry['quantity'] ?? 0), 'Jumlah diterima tidak valid atau melebihi 3 desimal.');
                $this->ensure($qty <= $line->remaining, 'Penerimaan '.$line->requirement->item->name.' melebihi sisa dikirim ('.Format::qty($line->remaining).' '.$line->requirement->item->unit.').');

                if ($qty + 1e-9 < $line->remaining) {
                    $hasShortfall = true;
                }

                if ($qty > 0) {
                    $parsedEntries[] = ['line' => $line, 'quantity' => $qty];
                    $workIds[$line->transfer->work_order_id] = true;
                }
            }

            $this->ensure(! empty($parsedEntries), 'Isi minimal satu jumlah penerimaan lebih dari 0.');

            $rawNotes = trim((string) ($evidence['notes'] ?? ''));
            if ($hasShortfall) {
                $this->ensure(mb_strlen($rawNotes) >= 3, 'Terdapat selisih penerimaan. Catat alasan selisih dan kondisi fisik minimal 3 karakter.');
            }
            $notes = $rawNotes !== '' ? $rawNotes : 'Diterima lengkap sesuai pengiriman fisik';

            // Lock affected WorkOrders cleanly in ID order.
            $works = WorkOrder::whereIn('id', array_keys($workIds))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $receivedCountByWork = [];
            foreach ($parsedEntries as $row) {
                $line = $row['line'];
                $work = $works->get($line->transfer->work_order_id);
                Gate::forUser($this->actor)->authorize('work.read', $work);
                $this->ensure($work->status !== 'closed', 'SPK '.$work->number.' sudah ditutup.');

                $line->receipts()->create([
                    'quantity' => $row['quantity'],
                    'received_by' => $this->actor->id,
                    'notes' => $notes,
                    'ttd_penerima_path' => $evidence['ttd_penerima_path'] ?? null,
                    'bukti_terima_path' => $evidence['bukti_terima_path'] ?? null,
                ]);
                $receivedCountByWork[$work->id][] = ['line_id' => $line->id, 'quantity' => $row['quantity']];
            }

            foreach ($works as $work) {
                $freshWork = $work->fresh();
                if ($freshWork->status === 'materials' && $freshWork->hasInitialMaterials()) {
                    $freshWork->update(['status' => 'ready']);
                    $freshWork->loadMissing(['productionRequest.item', 'operator']);
                    $productName = $freshWork->productionRequest?->item?->name ?? 'Produksi';
                    NotificationHub::notifyRoles(
                        ['production'],
                        'materials_ready',
                        'Bahan lengkap, SPK siap produksi',
                        $freshWork->number.' · '.$productName.' telah diterima lengkap oleh '.$this->actor->name.' melalui '.$delivery->number.' dan siap dilaksanakan.',
                        route('production.show', $freshWork),
                        'work',
                        $freshWork->id,
                        $this->actor
                    );
                }

                $this->audit('work', $work->id, 'Bahan diterima Operator melalui pengiriman kolektif', [
                    'delivery_id' => $delivery->id,
                    'delivery_number' => $delivery->number,
                    'lines' => $receivedCountByWork[$work->id] ?? [],
                    'notes' => $notes,
                ]);
            }

            $this->audit('delivery', $delivery->id, 'Penerimaan Operator dikonfirmasi', [
                'operator_id' => $this->actor->id,
                'work_ids' => array_keys($workIds),
                'has_shortfall' => $hasShortfall,
            ]);

            if (! $hasShortfall) {
                NotificationHub::notifyRoles(
                    ['warehouse'],
                    'delivery_received',
                    'Bahan diterima Operator',
                    $delivery->number.' telah diterima oleh '.$this->actor->name.' tanpa selisih.',
                    route('warehouse.deliveries.show', $delivery),
                    'delivery',
                    $delivery->id,
                    $this->actor
                );
            }

            if ($hasShortfall) {
                NotificationHub::notifyRoles(
                    ['warehouse'],
                    'delivery_discrepancy',
                    'Selisih penerimaan bahan dilaporkan',
                    $delivery->number.': '.$this->actor->name.' melaporkan selisih penerimaan ('.$notes.'). Tindak lanjuti selisih transit pada dokumen STB terkait.',
                    route('warehouse.deliveries.show', $delivery),
                    'delivery',
                    $delivery->id,
                    $this->actor
                );
                NotificationHub::notifyRoles(
                    ['production'],
                    'delivery_discrepancy',
                    'Selisih penerimaan bahan dilaporkan',
                    $delivery->number.': '.$this->actor->name.' melaporkan selisih penerimaan ('.$notes.'). Tindak lanjuti selisih transit pada dokumen STB terkait.',
                    route('transfers.delivery', $delivery),
                    'delivery',
                    $delivery->id,
                    $this->actor
                );
            }

            return $delivery->id;
        });
    }
}
