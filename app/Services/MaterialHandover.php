<?php

namespace App\Services;

use App\Models\MaterialAddition;
use App\Models\MaterialRequirement;
use App\Models\MaterialTransfer;
use App\Models\MaterialTransferLine;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\Gate;

class MaterialHandover extends Operation
{
    public function prepare(MaterialRequirement $material, float $quantity, string $notes, string $token): int
    {
        return $this->run('warehouse.execute', $token, 'transfer.prepare.'.$material->id, function () use ($material, $quantity, $notes) {
            $work = WorkOrder::lockForUpdate()->findOrFail($material->work_order_id);
            $material = $material->fresh();
            $this->ensure($work->status !== 'closed' && ! $work->isHeld(), 'SPK ditutup atau ditahan.');
            $prepared = MaterialTransferLine::where('material_requirement_id', $material->id)->whereNull('material_addition_id')
                ->whereHas('transfer', fn ($q) => $q->whereNull('issued_at')->whereNull('cancelled_at'))->sum('quantity');
            $this->ensure($quantity > 0 && round($quantity, 3) === $quantity && $quantity <= round($material->initial_remaining - $prepared, 3), 'Jumlah melebihi kebutuhan yang belum disiapkan.');
            $this->ensure($quantity <= $material->item->available, 'Fisik tersedia belum cukup untuk jumlah yang disiapkan.');
            $transfer = MaterialTransfer::create(['number' => self::number('STB'), 'work_order_id' => $work->id,
                'created_by' => $this->actor->id, 'notes' => $notes]);
            $transfer->lines()->create(['material_requirement_id' => $material->id, 'quantity' => $quantity]);
            $this->audit('work', $work->id, 'Bahan disiapkan; belum keluar', ['transfer_id' => $transfer->id, 'quantity' => $quantity]);

            return $transfer->id;
        });
    }

    public function dispatch(MaterialTransfer $transfer, string $token, ?string $signaturePath = null, ?string $proofPath = null): int
    {
        return $this->run('warehouse.execute', $token, 'transfer.dispatch.'.$transfer->id, function () use ($transfer, $token, $signaturePath, $proofPath) {
            $work = WorkOrder::lockForUpdate()->findOrFail($transfer->work_order_id);
            $transfer = $transfer->fresh(['lines.requirement.item']);
            $this->ensure(! $transfer->issued_at && ! $transfer->cancelled_at && $work->status !== 'closed' && ! $work->isHeld(), 'Dokumen sudah keluar, dibatalkan atau SPK tidak aktif.');
            foreach ($transfer->lines as $line) {
                $material = $line->requirement;
                $this->ensure(! $line->material_addition_id && $line->quantity <= $material->initial_remaining, 'Sisa kebutuhan berubah. Tinjau dokumen.');
                Ledger::move($this->actor, $material->item, -$line->quantity, 'Pengeluaran bahan', $transfer->number, $token.'-'.$line->id);
                $material->increment('issued', $line->quantity);
            }
            $transfer->update([
                'issued_at' => now(),
                'issued_by' => $this->actor->id,
                'ttd_pengirim_path' => $signaturePath,
                'bukti_keluar_path' => $proofPath,
            ]);
            $this->audit('work', $work->id, 'Bahan keluar; menunggu Produksi', ['transfer_id' => $transfer->id]);
            $msg = $transfer->number.' untuk '.$work->number.' telah dikeluarkan Gudang dan menunggu konfirmasi penerimaan fisik.';
            $url = route('transfers.show', $transfer);
            NotificationHub::notifyUsers([$work->operator_id], 'stb_dispatched', 'STB bahan dikirim ke Produksi', $msg, $url, 'transfer', $transfer->id, $this->actor);
            NotificationHub::notifyRoles(['production'], 'stb_dispatched', 'STB bahan dikirim ke Produksi', $msg, $url, 'transfer', $transfer->id, $this->actor);

            return $transfer->id;
        });
    }

    public function receive(MaterialTransferLine $line, float $quantity, string $notes, string $token, array $evidence = []): int
    {
        return $this->run('production.operate', $token, 'transfer.receive.'.$line->id, function () use ($line, $quantity, $notes, $evidence) {
            $line = $line->fresh(['transfer']);
            $work = WorkOrder::lockForUpdate()->findOrFail($line->transfer->work_order_id);
            Gate::forUser($this->actor)->authorize('work.read', $work);
            $this->ensure((int) $work->operator_id === (int) $this->actor->id, 'Hanya Operator Produksi yang ditugaskan pada SPK ini yang dapat mengonfirmasi penerimaan bahan.');
            $line->load('receipts');
            $this->ensure($work->status !== 'closed' && $line->transfer->issued_at !== null, 'Barang belum dikeluarkan atau SPK ditutup.');
            $this->ensure($quantity > 0 && round($quantity, 3) === $quantity && $quantity <= $line->remaining, 'Penerimaan melebihi sisa barang keluar.');
            $this->ensure(mb_strlen(trim($notes)) >= 3, 'Catat kondisi fisik dan selisih yang ditemukan.');
            $line->receipts()->create([
                'quantity' => $quantity,
                'received_by' => $this->actor->id,
                'notes' => $notes,
                'ttd_penerima_path' => $evidence['ttd_penerima_path'] ?? null,
                'bukti_terima_path' => $evidence['bukti_terima_path'] ?? null,
            ]);
            if ($work->status === 'materials' && $work->fresh()->hasInitialMaterials()) {
                $work->update(['status' => 'ready']);
                $this->notifyMaterialsReady($work);
            }
            $this->audit('work', $work->id, 'Bahan diterima Produksi', ['transfer_id' => $line->transfer->id,
                'line_id' => $line->id, 'quantity' => $quantity, 'notes' => $notes]);

            return $line->transfer->id;
        });
    }

    public function receiveAll(MaterialTransfer $transfer, array $entries, string $notes, string $token, array $evidence = []): int
    {
        return $this->run('production.operate', $token, 'transfer.receive-all.'.$transfer->id, function () use ($transfer, $entries, $notes, $evidence) {
            $transfer = MaterialTransfer::lockForUpdate()->findOrFail($transfer->id)->load(['lines.receipts', 'lines.requirement.item']);
            $work = WorkOrder::lockForUpdate()->findOrFail($transfer->work_order_id);
            Gate::forUser($this->actor)->authorize('work.read', $work);
            $this->ensure((int) $work->operator_id === (int) $this->actor->id, 'Hanya Operator Produksi yang ditugaskan pada SPK ini yang dapat mengonfirmasi penerimaan bahan.');
            $this->ensure($work->status !== 'closed' && $transfer->issued_at !== null && ! $transfer->cancelled_at, 'Barang belum dikeluarkan, dibatalkan, atau SPK ditutup.');
            $this->ensure(mb_strlen(trim($notes)) >= 3, 'Catat kondisi fisik dan selisih yang ditemukan.');

            $linesById = $transfer->lines->keyBy('id');
            $acceptedCount = 0;
            $receivedSummary = [];

            foreach ($entries as $entry) {
                $qty = round((float) ($entry['quantity'] ?? 0), 3);
                if ($qty <= 0) {
                    $this->ensure($qty == 0.0, 'Jumlah diterima tidak boleh negatif.');

                    continue;
                }
                $lineId = (int) ($entry['line_id'] ?? 0);
                $line = $linesById->get($lineId);
                $this->ensure($line !== null, 'Baris barang tidak sesuai dengan dokumen STB ini.');
                $this->ensure($qty == (float) ($entry['quantity'] ?? 0) && $qty <= $line->remaining, 'Penerimaan '.$line->requirement->item->name.' melebihi sisa transit.');

                $line->receipts()->create([
                    'quantity' => $qty,
                    'received_by' => $this->actor->id,
                    'notes' => $notes,
                    'ttd_penerima_path' => $evidence['ttd_penerima_path'] ?? null,
                    'bukti_terima_path' => $evidence['bukti_terima_path'] ?? null,
                ]);
                $receivedSummary[] = ['line_id' => $line->id, 'quantity' => $qty];
                $acceptedCount++;
            }

            $this->ensure($acceptedCount > 0, 'Isi minimal satu jumlah barang yang diterima.');

            if ($work->status === 'materials' && $work->fresh()->hasInitialMaterials()) {
                $work->update(['status' => 'ready']);
                $this->notifyMaterialsReady($work);
            }
            $this->audit('work', $work->id, 'Bahan diterima Produksi', [
                'transfer_id' => $transfer->id,
                'lines' => $receivedSummary,
                'notes' => $notes,
            ]);

            return $transfer->id;
        });
    }

    private function notifyMaterialsReady(WorkOrder $work): void
    {
        $work->loadMissing(['productionRequest.item', 'operator']);
        $productName = $work->productionRequest?->item?->name ?? 'Produksi';
        $operatorName = $work->operator?->name ?? 'Operator Produksi';
        NotificationHub::notifyRoles(
            ['production'],
            'materials_ready',
            'Bahan lengkap, SPK siap produksi',
            $work->number.' · '.$productName.' telah diterima lengkap oleh '.$operatorName.' dan siap dilaksanakan.',
            route('production.show', $work),
            'work',
            $work->id,
            $this->actor
        );
    }

    public function resolveDiscrepancy(MaterialTransferLine $line, array $data, string $token): int
    {
        return $this->run('transfers.discrepancy', $token, 'transfer.discrepancy.'.$line->id, function () use ($line, $data) {
            $line = $line->fresh(['transfer', 'requirement.item', 'receipts']);
            $work = WorkOrder::lockForUpdate()->findOrFail($line->transfer->work_order_id);
            Gate::forUser($this->actor)->authorize('work.read', $work);
            $requirement = MaterialRequirement::lockForUpdate()->findOrFail($line->material_requirement_id);
            $this->ensure($work->status !== 'closed' && $line->transfer->issued_at !== null && ! $line->transfer->cancelled_at, 'Dokumen belum keluar, dibatalkan, atau SPK ditutup.');

            $qty = round((float) ($data['quantity'] ?? 0), 3);
            $this->ensure($qty > 0 && $qty == (float) ($data['quantity'] ?? 0) && $qty <= $line->remaining, 'Jumlah selisih melebihi sisa transit dokumen ini.');
            $disposition = (string) ($data['disposition'] ?? '');
            $this->ensure(in_array($disposition, ['waste', 'shortage'], true), 'Pilih kategori penyelesaian selisih transit yang valid.');
            $reason = trim((string) ($data['reason'] ?? ''));
            $this->ensure(mb_strlen($reason) >= 5, 'Alasan penyelesaian selisih transit wajib minimal 5 karakter.');

            $combinedReason = $line->discrepancy_reason ? $line->discrepancy_reason."\n".$reason : $reason;
            $line->update([
                'discrepancy_quantity' => round((float) $line->discrepancy_quantity + $qty, 3),
                'discrepancy_disposition' => $disposition,
                'discrepancy_reason' => $combinedReason,
                'discrepancy_proof_path' => $data['proof_path'] ?? $line->discrepancy_proof_path,
                'discrepancy_resolved_by' => $this->actor->id,
                'discrepancy_resolved_at' => now(),
            ]);

            if ($disposition === 'waste') {
                $requirement->update(['waste' => round((float) $requirement->waste + $qty, 3)]);
            } else {
                $requirement->update(['transit_loss' => round((float) $requirement->transit_loss + $qty, 3)]);
            }

            if ($work->status === 'materials' && $work->fresh()->hasInitialMaterials()) {
                $work->update(['status' => 'ready']);
                $this->notifyMaterialsReady($work);
            }

            $this->audit('work', $work->id, 'Selisih transit STB diselesaikan', [
                'transfer_id' => $line->transfer->id,
                'line_id' => $line->id,
                'quantity' => $qty,
                'disposition' => $disposition,
                'reason' => $reason,
                'has_proof' => (bool) ($data['proof_path'] ?? $line->discrepancy_proof_path),
            ]);

            return $line->transfer->id;
        });
    }

    public function cancel(MaterialTransfer $transfer, string $reason, string $token): int
    {
        return $this->run('warehouse.execute', $token, 'transfer.cancel.'.$transfer->id, function () use ($transfer, $reason) {
            WorkOrder::lockForUpdate()->findOrFail($transfer->work_order_id);
            $transfer = $transfer->fresh();
            $this->ensure(! $transfer->issued_at && ! $transfer->cancelled_at, 'Hanya persiapan yang belum keluar dapat dibatalkan.');
            $this->ensure(mb_strlen(trim($reason)) >= 5, 'Alasan pembatalan wajib dicatat.');
            $transfer->update(['cancelled_at' => now(), 'cancelled_by' => $this->actor->id]);
            $this->audit('work', $transfer->work_order_id, 'Persiapan bahan dibatalkan tanpa mutasi', ['transfer_id' => $transfer->id, 'reason' => $reason]);

            return $transfer->id;
        });
    }
}
