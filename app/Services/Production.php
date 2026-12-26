<?php

namespace App\Services;

use App\Models\Item;
use App\Models\MaterialAddition;
use App\Models\MaterialRequirement;
use App\Models\MaterialTransfer;
use App\Models\Order;
use App\Models\OrderRevision;
use App\Models\ProductionRequest;
use App\Models\QcSubmission;
use App\Models\Stage;
use App\Models\StageDailyLog;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\MaterialRecommendation;
use Illuminate\Support\Carbon;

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
            $bomId = $request->type === 'restock' ? $request->item_id : ($data['bom_item_id'] ?? null);
            $bom = $bomId ? Item::where('kind', 'product')->lockForUpdate()->findOrFail($bomId)->load('bom.material') : null;
            if ($bom && $order) {
                $this->ensure($bom->active && $bom->bom->isNotEmpty(), 'Acuan ini tidak aktif atau belum memiliki BOM.');
                $differences = MaterialRecommendation::differences($agreement->snapshot['specification'] ?? $order->specification, $bom->spesifikasi_bom);
                $this->ensure(! $differences || ! empty($data['tinjau_acuan']), 'Tinjau perbedaan spesifikasi sebelum menggunakan BOM acuan.');
            }
            if ($bom && ! empty($data['bom_revision'])) {
                $this->ensure($data['bom_revision'] === MaterialRecommendation::fingerprint($bom),
                    'BOM berubah sejak formulir dibuka. Periksa rekomendasi terbaru sebelum menerbitkan SPK.');
            }
            $standard = $bom?->bom->keyBy('material_id') ?? collect();
            $initial = collect($data['materials'])->keyBy('item_id');
            $this->ensure($initial->isNotEmpty() && $initial->count() === count($data['materials']), 'Periksa bahan dan jumlah awal setiap baris.');
            $itemIds = $initial->keys()->merge($standard->keys())->unique();
            $items = Item::where('kind', 'material')->whereIn('id', $itemIds)->get()->keyBy('id');
            $this->ensure($items->count() === $itemIds->count(), 'Gunakan bahan baku dari master Gudang.');
            $this->ensure(User::whereKey($data['operator_id'])->where('role', 'operator')->where('active', true)->exists(), 'Operator tidak valid.');
            $startDate = Carbon::parse($data['start_date']);
            $dueDate = Carbon::parse($data['due_date']);
            $materialDue = isset($data['material_due_date']) && $data['material_due_date'] !== ''
                ? Carbon::parse($data['material_due_date'])
                : ($startDate->gt(today()->addDay()) ? $startDate->copy()->subDays(2) : today());
            $this->ensure($materialDue->lte($dueDate), 'Tanggal wajib bahan siap tidak boleh melewati target selesai SPK.');

            $work = WorkOrder::create([
                'number' => self::number('SPK'),
                'production_request_id' => $request->id,
                'agreement_id' => $agreement?->id,
                'bom_item_id' => $bom?->id,
                'quantity' => $data['quantity'],
                'operator_id' => $data['operator_id'],
                'start_date' => $startDate,
                'due_date' => $dueDate,
                'material_due_date' => $materialDue,
                'require_material_handover' => (bool) ($data['require_material_handover'] ?? false),
                'quality_standard' => $data['quality_standard'],
                'priority' => $data['priority'],
                'created_by' => $this->actor->id,
            ]);
            foreach ($itemIds as $itemId) {
                $item = $items[$itemId];
                $line = $initial->get($itemId);
                $rate = $standard->get($itemId);
                $quantity = (float) ($line['quantity'] ?? 0);
                $reserve = isset($line['cadangan_persen']) ? (float) $line['cadangan_persen'] : (float) $rate?->cadangan_persen;
                $this->ensure(! $line || ($quantity > 0 && $quantity <= 10_000_000
                    && round($quantity, $item->planningStep() === 1.0 ? 0 : 3) === $quantity),
                    'Periksa jumlah dan satuan '.$item->name.'. Jumlah dalam pcs atau buah harus bulat.');
                $this->ensure($reserve >= 0 && $reserve <= 100 && round($reserve, 2) === $reserve
                    && ($rate || $reserve === 0.0), 'Cadangan hanya berlaku pada komponen BOM dan harus antara 0 sampai 100%.');
                $work->materials()->create(['item_id' => $itemId, 'quantity' => $quantity, 'initial_quantity' => $quantity,
                    'standard_quantity' => $rate?->quantityFor($work->quantity),
                    'dasar_perhitungan' => $rate ? ['per_unit' => (float) $rate->per_unit, 'satuan' => $item->unit,
                        'cadangan_bom' => (float) $rate->cadangan_persen, 'cadangan_dipilih' => $reserve,
                        'rekomendasi' => $rate->quantityFor($work->quantity, $reserve), 'catatan' => $rate->catatan,
                    ] : ['satuan' => $item->unit]]);
            }
            $names = $data['stages'] ?? ['Potong & persiapan', 'Cetak', 'Lipat & rekat', 'Pasang tali', 'Pra-packing & QC final'];
            $this->ensure(count($names) > 0, 'Minimal satu tahap dan QC final wajib tersedia.');
            foreach (array_values($names) as $i => $name) {
                $work->stages()->create(['name' => $name, 'position' => $i + 1, 'is_final' => $i === count($names) - 1]);
            }
            Scheduling::syncForWorkOrder($work, $this->actor->id);
            $this->audit('work', $work->id, 'SPK diterbitkan', ['source' => $request->number, 'agreement_id' => $agreement?->id, 'bom_item_id' => $bom?->id]);

            return $work->id;
        });
    }

    public function requestMaterial(WorkOrder $work, array $data, string $token): int
    {
        return $this->run('production.manage', $token, 'work.material-addition.'.$work->id, function () use ($work, $data) {
            $work = WorkOrder::lockForUpdate()->findOrFail($work->id);
            $this->notHeld($work);
            $this->ensure($work->status !== 'closed', 'SPK telah ditutup.');
            $this->ensure(array_key_exists($data['reason'], MaterialAddition::REASONS)
                && $data['quantity'] > 0 && round($data['quantity'], 3) == $data['quantity'], 'Alasan dan jumlah bahan tambahan harus valid.');
            $stage = $work->stages()->whereKey($data['stage_id'])->first();
            $this->ensure($stage !== null, 'Tahap harus berasal dari SPK ini.');
            $reference = $data['qc_submission_id'] ?? null;
            if ($reference) {
                $submission = QcSubmission::whereKey($reference)->whereHas('stage', fn ($stages) => $stages->where('work_order_id', $work->id))->first();
                $this->ensure($submission && $submission->failed > 0, 'Pilih hasil QC gagal dari SPK ini.');
                $this->ensure($data['reason'] !== 'scrap' || $submission->scrapped > 0, 'Hasil QC tersebut belum ditetapkan rusak permanen.');
            }
            $item = Item::where('kind', 'material')->findOrFail($data['item_id']);
            $requirement = $work->materials()->firstOrCreate(['item_id' => $item->id], ['quantity' => 0, 'initial_quantity' => 0]);
            $this->ensure(! $requirement->additions()->whereNull('cancelled_at')->whereColumn('issued', '<', 'quantity')->exists(),
                'Bahan ini sudah memiliki permintaan tambahan yang belum terpenuhi.');
            $addition = $requirement->additions()->create(['stage_id' => $stage->id, 'qc_submission_id' => $reference,
                'quantity' => $data['quantity'], 'reason' => $data['reason'], 'notes' => $data['notes'] ?? null, 'created_by' => $this->actor->id]);
            $requirement->update(['initial_quantity' => $requirement->initial, 'quantity' => round($requirement->quantity + $addition->quantity, 3)]);
            $this->audit('work', $work->id, 'Bahan tambahan diminta', ['addition_id' => $addition->id, 'quantity' => $addition->quantity,
                'stage' => $stage->name, 'reason' => MaterialAddition::REASONS[$addition->reason], 'submission_id' => $reference]);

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

    public function confirmMaterialReceipt(MaterialTransfer $transfer, array $data, string $token): int
    {
        return $this->run('production.view', $token, 'transfer.confirm.'.$transfer->id, function () use ($transfer, $data) {
            $work = WorkOrder::lockForUpdate()->findOrFail($transfer->work_order_id);
            $transfer = MaterialTransfer::lockForUpdate()->findOrFail($transfer->id);
            $this->ensure($this->actor->can('production.manage') || $work->operator_id === $this->actor->id,
                'Hanya Kepala Produksi atau Operator penanggung jawab yang dapat mengonfirmasi penerimaan bahan.');
            $this->ensure($transfer->status === 'pending', 'Transfer bahan ini sudah dikonfirmasi.');
            $received = round((float) $data['received_quantity'], 3);
            $this->ensure($received >= 0 && $received <= $transfer->issued_quantity,
                'Jumlah diterima harus antara 0 hingga jumlah yang diserahkan Gudang.');
            $discrepancy = round($transfer->issued_quantity - $received, 3);
            $notes = trim($data['notes'] ?? '');
            $this->ensure($discrepancy === 0.0 || mb_strlen($notes) >= 5,
                'Catatan selisih minimal 5 karakter wajib diisi bila jumlah diterima berbeda.');

            $status = $discrepancy > 0
                ? ($this->actor->can('production.manage') && ! empty($data['allow_proceed']) ? 'resolved' : 'discrepancy')
                : 'received';

            $transfer->update([
                'received_quantity' => $received,
                'discrepancy_quantity' => $discrepancy,
                'status' => $status,
                'received_by' => $this->actor->id,
                'received_at' => now(),
                'notes' => $notes !== '' ? $notes : 'Bahan fisik diterima sesuai jumlah serah.',
            ]);

            $work->refresh()->load(['materials', 'materialTransfers']);
            if ($work->status === 'materials' && $work->hasInitialMaterials() && $work->hasConfirmedMaterials()) {
                $work->update(['status' => 'ready']);
                Scheduling::syncForWorkOrder($work, $this->actor->id);
            }

            $this->audit('work', $work->id, $discrepancy > 0 ? 'Selisih penerimaan bahan dicatat Produksi' : 'Penerimaan bahan SPK dikonfirmasi Produksi', [
                'transfer_id' => $transfer->id,
                'transfer_number' => $transfer->number,
                'issued' => $transfer->issued_quantity,
                'received' => $received,
                'discrepancy' => $discrepancy,
                'notes' => $notes,
            ]);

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
            $this->ensure($work->hasInitialMaterials(), 'Bahan awal belum seluruhnya diserahkan Gudang.');
            $this->ensure($work->hasConfirmedMaterials(), 'Bahan awal menunggu konfirmasi penerimaan oleh Produksi/Operator.');
            $this->ensure($work->stageCapacity($stage) > 0, 'Belum ada hasil lolos dari tahap sebelumnya.');
            $stage->update(['started_at' => $stage->started_at ?? now(), 'obstacle' => $obstacle]);
            $work->update(['status' => 'running']);
            Scheduling::syncForWorkOrder($work->fresh(), $this->actor->id);
            $this->audit('work', $work->id, 'Tahap dimulai / hambatan diperbarui', ['stage' => $stage->name, 'obstacle' => $obstacle]);

            return $work->id;
        });
    }

    public function recordDailyLog(Stage $stage, array $data, string $token): int
    {
        return $this->run('production.operate', $token, 'stage.daily-log.'.$stage->id, function () use ($stage, $data) {
            $work = WorkOrder::lockForUpdate()->findOrFail($stage->work_order_id);
            $stage = $stage->fresh(['dailyLogs', 'submissions']);
            $this->operator($work);
            $this->notHeld($work);
            $this->ensure($work->status !== 'closed', 'SPK telah ditutup.');
            $this->ensure($work->hasInitialMaterials(), 'Bahan awal belum seluruhnya diserahkan Gudang.');
            $this->ensure($work->hasConfirmedMaterials(), 'Konfirmasi penerimaan bahan sebelum mencatat log harian.');
            $capacity = $work->stageCapacity($stage);
            $this->ensure($capacity > 0, 'Belum ada hasil lolos dari tahap sebelumnya.');

            $output = (int) $data['output_quantity'];
            $loggedTotal = (int) $stage->dailyLogs->sum('output_quantity');
            $this->ensure($output > 0 && ($loggedTotal + $output) <= $capacity,
                'Total output log harian ('.($loggedTotal + $output).' pcs) melebihi kapasitas tahap ('.$capacity.' pcs).');

            if (! $stage->started_at) {
                $stage->update(['started_at' => now()]);
                $work->update(['status' => 'running']);
                Scheduling::syncForWorkOrder($work->fresh(), $this->actor->id);
            }

            $log = $stage->dailyLogs()->create([
                'work_order_id' => $work->id,
                'operator_id' => $this->actor->id,
                'log_date' => $data['log_date'],
                'start_time' => $data['start_time'],
                'end_time' => $data['end_time'],
                'output_quantity' => $output,
                'obstacle' => $data['obstacle'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $this->audit('work', $work->id, 'Log progres harian operator dicatat', [
                'log_id' => $log->id,
                'stage' => $stage->name,
                'log_date' => $data['log_date'],
                'output_quantity' => $output,
            ]);

            return $work->id;
        });
    }

    public function submit(Stage $stage, int $quantity, ?int $parentId, string $notes, string $token): int
    {
        return $this->run('production.operate', $token, 'stage.submit.'.$stage->id, function () use ($stage, $quantity, $parentId, $notes) {
            $work = WorkOrder::lockForUpdate()->findOrFail($stage->work_order_id);
            $stage = $stage->fresh(['submissions']);
            $this->operator($work);
            $this->notHeld($work);
            $this->ensure($work->status !== 'closed' && (bool) $stage->started_at, 'Mulai tahap sebelum mengajukan QC.');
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
            $stage->submissions()->create(['parent_id' => $parentId, 'quantity' => $quantity, 'notes' => $notes, 'submitted_by' => $this->actor->id]);
            $this->audit('work', $work->id, $parentId ? 'Perbaikan diajukan QC ulang' : 'Hasil tahap diajukan QC', ['stage' => $stage->name, 'quantity' => $quantity]);

            return $work->id;
        });
    }

    public function inspect(QcSubmission $submission, array $data, string $token): int
    {
        return $this->run('quality.manage', $token, 'qc.inspect.'.$submission->id, function () use ($submission, $data) {
            $work = $this->lockSubmissionWork($submission);
            $submission = $submission->fresh();
            $this->ensure($work->status !== 'closed', 'SPK telah ditutup.');
            $this->ensure($submission->submitted_by !== $this->actor->id, 'Pengaju hasil tidak dapat memeriksa hasilnya sendiri.');
            $count = $data['passed'] + $data['failed'];
            $this->ensure($count > 0 && $count <= $submission->quantity - $submission->reviewed, 'Jumlah diperiksa melebihi sisa antrean atau kosong.');
            $this->ensure(! $submission->stage->is_final || $work->final_passed + $data['passed'] <= $work->quantity,
                'Jumlah lolos final melebihi target SPK.');
            $this->ensure(! $data['failed'] || (! empty($data['defect']) && ! empty($data['cause'])), 'Jenis cacat dan penyebab wajib untuk hasil gagal.');
            $submission->inspections()->create(['passed' => $data['passed'], 'failed' => $data['failed'], 'defect' => $data['defect'] ?? null,
                'cause' => $data['cause'] ?? null, 'notes' => $data['notes'] ?? null, 'inspected_by' => $this->actor->id]);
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
            $this->ensure($work->status !== 'closed', 'SPK sudah ditutup.');
            $available = $submission->availableForRework();
            $this->ensure($quantity > 0 && $quantity <= $available, 'Jumlah usulan melebihi sisa unit gagal.');
            $submission->increment('scrap_proposed', $quantity);
            $this->audit('work', $submission->stage->work_order_id, 'Rusak permanen diusulkan', ['submission_id' => $submission->id, 'quantity' => $quantity, 'reason' => $reason]);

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
        return $this->run('production.operate', $token, 'material.reconcile.'.$material->id, function () use ($material, $consumed, $waste) {
            $work = WorkOrder::lockForUpdate()->findOrFail($material->work_order_id);
            $material = $material->fresh();
            $this->operator($work);
            $this->ensure($work->status !== 'closed', 'SPK telah ditutup.');
            $this->ensure($consumed >= 0 && $waste >= 0 && round($consumed + $waste + $material->returned, 3) <= $material->issued, 'Realisasi melebihi bahan yang diserahkan.');
            $material->update(['consumed' => $consumed, 'waste' => $waste]);
            $this->audit('work', $work->id, 'Realisasi pemakaian bahan dicatat', ['material_id' => $material->id, 'consumed' => $consumed, 'waste' => $waste]);

            return $work->id;
        });
    }

    public function close(WorkOrder $work, string $reason, string $token, bool $allowShortage = false): int
    {
        return $this->run('production.manage', $token, 'work.close.'.$work->id, function () use ($work, $reason, $allowShortage) {
            $work = WorkOrder::lockForUpdate()->findOrFail($work->id)->load(['materials.item', 'materialAdditions', 'stages.submissions']);
            $this->ensure($work->status !== 'closed', 'SPK sudah ditutup.');
            $this->ensure($work->final_passed == $work->received, 'Masih ada hasil baik yang belum diterima Gudang.');
            $this->ensure($work->received >= $work->quantity || $allowShortage || $work->isHeld(),
                'Target hasil belum tercapai. Selesaikan pengganti atau catat penutupan dengan kekurangan.');
            $this->ensure($work->materialAdditions->every(fn ($addition) => $addition->remaining <= 0), 'Tuntaskan atau batalkan sisa permintaan bahan tambahan.');
            $this->ensure($work->stages->every(fn ($s) => $s->pending === 0 && $s->rework === 0 && $s->submissions->sum('scrap_proposed') === 0), 'Antrean QC, perbaikan, atau keputusan rusak belum selesai.');
            $this->ensure(! $work->materialTransfers()->where('status', 'pending')->exists(),
                'Masih ada serah terima bahan yang belum dikonfirmasi Produksi.');
            $unreconciled = $work->materials->first(fn ($m) => $m->unreconciled != 0);
            if ($unreconciled) {
                $remaining = \App\Support\Format::qty($unreconciled->unreconciled);
                $this->ensure(false, "Bahan belum direkonsiliasi. {$unreconciled->item->name} masih berselisih {$remaining} {$unreconciled->item->unit}. Operator mencatat pemakaian dan waste, lalu Gudang mencatat sisa fisik yang kembali.");
            }
            $work->update(['status' => 'closed', 'closing_reason' => $reason]);
            Scheduling::syncForWorkOrder($work->fresh(), $this->actor->id);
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
                    'due_date' => $p['due_date'], 'confirmed_at' => null]);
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
