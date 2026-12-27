<?php

namespace App\Services;

use App\Models\Item;
use App\Models\MaterialAddition;
use App\Models\MaterialRequirement;
use App\Models\MaterialTransfer;
use App\Models\MaterialTransferLine;
use App\Models\WorkOrder;
use App\Support\MaterialAvailability;
use Illuminate\Support\Facades\Gate;

class MaterialHandover extends Operation
{
    public function prepare(MaterialRequirement $material, float $quantity, string $notes, string $token, ?MaterialAddition $addition = null): int
    {
        $scope = 'transfer.prepare.'.$material->id.($addition ? '.'.$addition->id : '');

        return $this->run('warehouse.execute', $token, $scope, function () use ($material, $quantity, $notes, $addition) {
            $work = WorkOrder::lockForUpdate()->findOrFail($material->work_order_id);
            $material = $material->fresh();
            $this->ensure($work->status !== 'closed' && ! $work->isHeld(), 'SPK ditutup atau ditahan.');
            $addition = $addition ? $material->additions()->findOrFail($addition->id) : null;
            $this->ensure(! $addition || $material->initial_remaining <= 0, 'Keluarkan bahan awal terlebih dahulu.');
            $prepared = MaterialTransferLine::where('material_requirement_id', $material->id)->where('material_addition_id', $addition?->id)
                ->whereHas('transfer', fn ($q) => $q->whereNull('issued_at')->whereNull('cancelled_at'))->sum('quantity');
            $remaining = $addition?->remaining ?? $material->initial_remaining;
            $this->ensure($quantity > 0 && round($quantity, 3) === $quantity && $quantity <= round($remaining - $prepared, 3), 'Jumlah melebihi kebutuhan yang belum disiapkan.');
            $item = Item::lockForUpdate()->findOrFail($material->item_id);
            $balance = MaterialAvailability::forItems(collect([$item]), $work->id)[$item->id];
            $this->ensure($quantity <= $balance['available'], 'Saldo tersedia untuk SPK ini belum cukup untuk jumlah yang disiapkan.');
            $transfer = MaterialTransfer::create(['number' => self::number('STB'), 'work_order_id' => $work->id,
                'created_by' => $this->actor->id, 'notes' => $notes]);
            $transfer->lines()->create(['material_requirement_id' => $material->id, 'material_addition_id' => $addition?->id, 'quantity' => $quantity]);
            $this->audit('work', $work->id, 'Bahan disiapkan; belum keluar', ['transfer_id' => $transfer->id, 'quantity' => $quantity]);

            return $transfer->id;
        });
    }

    public function dispatch(MaterialTransfer $transfer, string $token): int
    {
        return $this->run('warehouse.execute', $token, 'transfer.dispatch.'.$transfer->id, function () use ($transfer, $token) {
            $work = WorkOrder::lockForUpdate()->findOrFail($transfer->work_order_id);
            $transfer = $transfer->fresh(['lines.requirement.item', 'lines.addition']);
            $this->ensure(! $transfer->issued_at && ! $transfer->cancelled_at && $work->status !== 'closed' && ! $work->isHeld(), 'Dokumen sudah keluar, dibatalkan atau SPK tidak aktif.');
            foreach ($transfer->lines as $line) {
                $material = $line->requirement;
                $remaining = $line->addition?->remaining ?? $material->initial_remaining;
                $this->ensure($line->quantity <= $remaining, 'Sisa kebutuhan berubah. Tinjau dokumen.');
                $item = Item::lockForUpdate()->findOrFail($material->item_id);
                $balance = MaterialAvailability::forItems(collect([$item]), $work->id)[$item->id];
                $this->ensure($line->quantity <= $balance['available'], 'Saldo bahan berubah sejak disiapkan. Periksa kartu stok Gudang.');
                Ledger::move($this->actor, $item, -$line->quantity, 'Pengeluaran bahan', $transfer->number, $token.'-'.$line->id);
                $material->increment('issued', $line->quantity);
                if ($line->addition) {
                    $line->addition->increment('issued', $line->quantity);
                }
            }
            $transfer->update(['issued_at' => now(), 'issued_by' => $this->actor->id]);
            $this->audit('work', $work->id, 'Bahan keluar; menunggu Produksi', ['transfer_id' => $transfer->id]);

            return $transfer->id;
        });
    }

    public function receive(MaterialTransferLine $line, float $quantity, string $notes, string $token): int
    {
        $permission = $this->actor->role === 'production' ? 'production.manage' : 'production.operate';

        return $this->run($permission, $token, 'transfer.receive.'.$line->id, function () use ($line, $quantity, $notes) {
            $line = $line->fresh(['transfer']);
            $work = WorkOrder::lockForUpdate()->findOrFail($line->transfer->work_order_id);
            Gate::forUser($this->actor)->authorize('work.read', $work);
            $line->load('receipts');
            $this->ensure($work->status !== 'closed' && $line->transfer->issued_at !== null, 'Barang belum dikeluarkan atau SPK ditutup.');
            $this->ensure($line->transfer->issued_by !== $this->actor->id, 'Penerima harus berbeda dari petugas yang mengeluarkan bahan.');
            $this->ensure($quantity > 0 && round($quantity, 3) === $quantity && $quantity <= $line->remaining, 'Penerimaan melebihi sisa barang keluar.');
            $this->ensure(mb_strlen(trim($notes)) >= 3, 'Catat kondisi fisik dan selisih yang ditemukan.');
            $line->receipts()->create(['quantity' => $quantity, 'received_by' => $this->actor->id, 'notes' => $notes]);
            if ($work->status === 'materials' && $work->fresh()->hasInitialMaterials()) {
                $work->update(['status' => 'ready']);
            }
            $this->audit('work', $work->id, 'Bahan diterima Produksi', ['transfer_id' => $line->transfer->id,
                'line_id' => $line->id, 'quantity' => $quantity, 'notes' => $notes]);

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
