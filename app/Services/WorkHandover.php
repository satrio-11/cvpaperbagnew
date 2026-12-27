<?php

namespace App\Services;

use App\Models\MaterialAddition;
use App\Models\MaterialRequirement;
use App\Models\WorkOrder;
use App\Models\WorkTransfer;
use Illuminate\Support\Str;

class WorkHandover extends Operation
{
    public function prepare(WorkOrder $work, string $kind, int $source, float $quantity, string $token): int
    {
        return $this->run('warehouse.execute', $token, 'work-transfer.prepare.'.$work->id, function () use ($work, $kind, $source, $quantity) {
            $work = $this->lockWork($work->id);
            $this->ensure(! $work->isHeld(), 'Penyerahan bahan baru ditahan karena status pesanan.');
            $addition = $kind === 'addition' ? $work->materialAdditions()->where('material_additions.id', $source)->first() : null;
            $material = $work->materials()->findOrFail($addition?->material_requirement_id ?? $source);
            $this->ensure($kind === 'initial' || $addition !== null, 'Permintaan tambahan bukan bagian dari SPK ini.');
            $this->ensure(! $addition || $material->initial_remaining <= 0, 'Catat keluarnya bahan awal terlebih dahulu.');
            $prepared = $work->transfers()->open()->whereNull('sent_at')->where('kind', $kind)
                ->where('material_requirement_id', $material->id)->where('material_addition_id', $addition?->id)->sum('quantity');
            $limit = $addition ? $addition->remaining : $material->initial_remaining;
            $this->limit($quantity, $limit - $prepared);
            $transfer = $this->create($work, $kind, $quantity, $material, $addition);
            $this->event($transfer, 'prepare', $quantity);

            return $transfer->id;
        });
    }

    public function dispatchMaterial(WorkTransfer $transfer, string $token): int
    {
        return $this->run('warehouse.execute', $token, 'work-transfer.dispatch.'.$transfer->id, function () use ($transfer) {
            $this->lockWork($transfer->work_order_id);
            $transfer = $transfer->fresh(['material']);
            $this->ensure($transfer->operatorIsReceiver() && ! $transfer->sent_at && ! $transfer->cancelled_at, 'Hanya bahan yang masih disiapkan dapat dikeluarkan.');
            $warehouse = new Warehouse($this->actor);
            $quantity = (float) $transfer->quantity;
            if ($transfer->kind === 'initial') {
                $warehouse->issueMaterial($transfer->material, $quantity, (string) Str::uuid());
            } else {
                $warehouse->issueAddition(MaterialAddition::findOrFail($transfer->material_addition_id), $quantity, (string) Str::uuid());
            }
            $this->markSent($transfer);

            return $transfer->id;
        });
    }

    public function cancelPreparation(WorkTransfer $transfer, string $notes, string $token): int
    {
        return $this->run('warehouse.execute', $token, 'work-transfer.cancel.'.$transfer->id, function () use ($transfer, $notes) {
            $this->lockWork($transfer->work_order_id);
            $transfer = $transfer->fresh();
            $this->ensure(! $transfer->sent_at && ! $transfer->cancelled_at, 'Persiapan ini sudah keluar atau dibatalkan.');
            $transfer->update(['cancelled_at' => now()]);
            $this->event($transfer, 'cancel', (float) $transfer->quantity, $notes);

            return $transfer->id;
        });
    }

    public function sendFromProduction(WorkOrder $work, string $kind, ?int $source, float $quantity, string $token): int
    {
        return $this->run('production.operate', $token, 'work-transfer.send.'.$work->id, function () use ($work, $kind, $source, $quantity) {
            $work = $this->lockWork($work->id);
            $this->assigned($work);
            $material = $source !== null ? $work->materials()->findOrFail($source) : null;
            $this->ensure(($kind === 'output' && ! $material) || ($kind === 'return' && $material), 'Jenis serah terima tidak sesuai.');
            $balance = $kind === 'return' ? 'quantity - received - resolved' : 'quantity - received';
            $alreadySent = $work->transfers()->where('kind', $kind)->where('material_requirement_id', $material?->id)
                ->selectRaw("COALESCE(SUM($balance), 0) AS total")->value('total');
            if ($material) {
                $limit = $work->materialAtProduction($material) - $material->consumed - $material->waste - $material->returned - $alreadySent;
            } else {
                $this->ensure(floor($quantity) === $quantity, 'Jumlah hasil harus berupa pcs utuh.');
                $limit = $work->final_passed - $work->received - $alreadySent;
            }
            $this->limit($quantity, $limit);
            $transfer = $this->create($work, $kind, $quantity, $material);
            $this->markSent($transfer);

            return $transfer->id;
        });
    }

    public function receive(WorkTransfer $transfer, float $quantity, ?string $notes, string $token): int
    {
        $permission = $transfer->operatorIsReceiver() ? 'production.operate' : 'warehouse.execute';

        return $this->run($permission, $token, 'work-transfer.receive.'.$transfer->id, function () use ($transfer, $quantity, $notes) {
            $work = $this->lockWork($transfer->work_order_id);
            $transfer = $transfer->fresh(['material']);
            $this->ensure($transfer->sent_at && $transfer->sent_by !== $this->actor->id && $transfer->remaining > 0, 'Penerima harus berbeda dari pengirim dan masih ada jumlah dalam perjalanan.');
            $this->ensure($quantity >= 0 && round($quantity, 3) === $quantity && $quantity <= $transfer->remaining, 'Jumlah penerimaan melebihi sisa perjalanan atau presisinya tidak valid.');
            $partial = $quantity < $transfer->remaining;
            $this->ensure(! $partial || mb_strlen(trim($notes ?? '')) >= 5, 'Jelaskan selisih berdasarkan hasil hitung fisik.');
            if ($transfer->operatorIsReceiver()) {
                $this->assigned($work);
            } elseif ($quantity > 0) {
                $warehouse = new Warehouse($this->actor);
                if ($transfer->kind === 'output') {
                    $this->ensure(floor($quantity) === $quantity, 'Jumlah hasil harus berupa pcs utuh.');
                    $warehouse->receiveOutput($work, (int) $quantity, $notes ?? 'Hasil fisik diperiksa dan diterima.', (string) Str::uuid());
                } else {
                    $warehouse->returnMaterial($transfer->material, $quantity, $notes ?? 'Sisa bahan diperiksa dan diterima.', (string) Str::uuid());
                }
            }
            $transfer->update(['received' => round($transfer->received + $quantity, 3)]);
            $this->event($transfer, $partial ? 'received_partial' : 'receive', $quantity, $notes);
            if ($work->status === 'materials' && $work->hasInitialMaterials()) {
                $work->update(['status' => 'ready']);
            }

            return $transfer->id;
        });
    }

    public function resolve(WorkTransfer $transfer, string $disposition, float $quantity, string $notes, string $token): int
    {
        return $this->run('warehouse.manage', $token, 'work-transfer.resolve.'.$transfer->id, function () use ($transfer, $disposition, $quantity, $notes) {
            $work = $this->lockWork($transfer->work_order_id);
            $transfer = $transfer->fresh(['material.item', 'events']);
            $this->ensure($transfer->sent_at && $transfer->events->contains('action', 'received_partial'), 'Penerima harus mencatat selisih sebelum diselesaikan.');
            $this->ensure($transfer->operatorIsReceiver() || $disposition === 'lost', 'Barang kembali dicatat melalui penerimaan fisik.');
            $this->limit($quantity, $transfer->remaining);
            if ($transfer->kind === 'output') {
                $this->ensure(floor($quantity) === $quantity, 'Jumlah hasil harus berupa pcs utuh.');
            }
            if ($transfer->operatorIsReceiver()) {
                $transfer->material->decrement('issued', $quantity);
                if ($transfer->material_addition_id) {
                    MaterialAddition::whereKey($transfer->material_addition_id)->decrement('issued', $quantity);
                }
                if ($disposition === 'returned') {
                    Ledger::move($this->actor, $transfer->material->item, $quantity, 'Selisih bahan kembali', $transfer->number, $token, $notes);
                }
            } elseif ($transfer->kind === 'return') {
                $transfer->material->increment('waste', $quantity);
            }
            $transfer->update(['resolved' => round($transfer->resolved + $quantity, 3)]);
            $this->event($transfer, $disposition, $quantity, $notes);
            $this->audit('work', $work->id, 'Selisih serah terima diselesaikan', ['transfer' => $transfer->number, 'disposition' => $disposition, 'quantity' => $quantity]);

            return $transfer->id;
        });
    }

    private function lockWork(int $id): WorkOrder
    {
        $work = WorkOrder::lockForUpdate()->findOrFail($id);
        $this->ensure($work->two_party_handover && $work->status !== 'closed', 'Serah terima tersedia untuk SPK baru yang masih aktif.');

        return $work;
    }

    private function assigned(WorkOrder $work): void
    {
        $this->ensure($work->operator_id === $this->actor->id, 'Serah terima harus dicatat oleh operator yang ditugaskan.');
    }

    private function limit(float $quantity, float $limit): void
    {
        $this->ensure($quantity > 0 && round($quantity, 3) === $quantity && $quantity <= round($limit, 3), 'Jumlah melebihi sisa atau presisinya tidak valid.');
    }

    private function create(WorkOrder $work, string $kind, float $quantity, ?MaterialRequirement $material, ?MaterialAddition $addition = null): WorkTransfer
    {
        return $work->transfers()->create(['number' => self::number('ST'), 'kind' => $kind, 'quantity' => $quantity,
            'material_requirement_id' => $material?->id, 'material_addition_id' => $addition?->id, 'created_by' => $this->actor->id]);
    }

    private function markSent(WorkTransfer $transfer): void
    {
        $transfer->update(['sent_at' => now(), 'sent_by' => $this->actor->id]);
        $this->event($transfer, 'send', (float) $transfer->quantity);
    }

    private function event(WorkTransfer $transfer, string $action, float $quantity, ?string $notes = null): void
    {
        $transfer->events()->create(['actor_id' => $this->actor->id, 'action' => $action, 'quantity' => $quantity, 'notes' => $notes]);
    }
}
