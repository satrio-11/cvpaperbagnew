<?php

namespace App\Services;

use App\Models\MaterialRequirement;
use App\Models\MaterialReturn;
use App\Models\MaterialReturnLine;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\Gate;
use Ramsey\Uuid\Uuid;

class MaterialReturnService extends Operation
{
    public function requestReturn(WorkOrder $work, array $lines, string $notes, string $token, ?string $signaturePath = null): int
    {
        $permission = $this->actor->role === 'production' ? 'production.manage' : 'production.operate';

        return $this->run($permission, $token, 'return.request.'.$work->id, function () use ($work, $lines, $notes, $signaturePath) {
            $work = WorkOrder::lockForUpdate()->findOrFail($work->id)->load(['materials.item', 'stages']);
            if ($this->actor->role === 'operator') {
                $this->ensure($work->operator_id === $this->actor->id, 'SPK ditugaskan kepada operator lain.');
            }
            $this->ensure($work->status !== 'closed', 'SPK sudah ditutup.');
            $this->ensure($work->isHeld() || $work->stages->whereNotNull('started_at')->isNotEmpty(), 'Pengembalian sisa bahan baru diajukan setelah pekerjaan dimulai atau SPK ditahan.');
            $this->ensure(mb_strlen(trim($notes)) >= 5, 'Catat kondisi dan alasan pengembalian bahan.');

            $requested = collect($lines)->filter(fn ($row) => isset($row['material_requirement_id'], $row['quantity']) && (float) $row['quantity'] > 0);
            $this->ensure($requested->isNotEmpty() && $requested->pluck('material_requirement_id')->unique()->count() === $requested->count(),
                'Pilih minimal satu bahan dengan jumlah pengembalian yang valid dan tidak duplikat.');

            $materials = $work->materials->keyBy('id');
            $preparedLines = [];
            foreach ($requested as $row) {
                $req = $materials->get((int) $row['material_requirement_id']);
                $this->ensure($req !== null, 'Bahan pengembalian harus berasal dari SPK ini.');
                $qty = round((float) $row['quantity'], 3);
                $this->ensure($qty > 0 && $qty == (float) $row['quantity'] && $qty <= $req->returnable,
                    'Jumlah pengembalian '.$req->item->name.' melebihi sisa layak yang berada di Produksi.');
                $preparedLines[] = ['material_requirement_id' => $req->id, 'quantity' => $qty];
            }

            $return = MaterialReturn::create([
                'number' => self::number('SRB'),
                'work_order_id' => $work->id,
                'notes' => trim($notes),
                'created_by' => $this->actor->id,
                'ttd_pengirim_path' => $signaturePath,
            ]);
            foreach ($preparedLines as $prepared) {
                $return->lines()->create($prepared);
            }

            $this->audit('work', $work->id, 'Pengembalian sisa bahan diajukan', [
                'return_id' => $return->id,
                'number' => $return->number,
                'lines' => $preparedLines,
                'notes' => $return->notes,
            ]);
            NotificationHub::notifyRoles(
                ['warehouse', 'clerk'],
                'srb_requested',
                'Pengajuan pengembalian bahan',
                $return->number.' dari '.$work->number.' menunggu konfirmasi penerimaan fisik Gudang.',
                route('returns.show', $return),
                'return',
                $return->id,
                $this->actor
            );

            return $return->id;
        });
    }

    /** @param array<int, array{line_id: int|string, quantity: float|string}> $rows Semua bahan diambil dengan satu bukti. */
    public function receiveAll(MaterialReturn $return, array $rows, string $notes, string $token, array $evidence = []): int
    {
        return $this->run('warehouse.execute', $token, 'return.receive-all.'.$return->id, function () use ($return, $rows, $notes, $token, $evidence) {
            $lines = $return->lines()->get()->keyBy('id');
            $rows = collect($rows)->filter(fn ($row) => (float) $row['quantity'] > 0);
            $this->ensure($rows->isNotEmpty(), 'Isi jumlah minimal satu bahan yang diambil.');
            $this->ensure($rows->every(fn ($row) => $lines->has((int) $row['line_id']))
                && $rows->pluck('line_id')->unique()->count() === $rows->count(), 'Bahan harus berasal dari surat pengembalian ini.');
            foreach ($rows as $row) {
                $this->receiveReturn($lines->get((int) $row['line_id']), (float) $row['quantity'], $notes,
                    Uuid::uuid5($token, 'line-'.$row['line_id'])->toString(), $evidence);
            }

            return $return->id;
        });
    }

    public function receiveReturn(MaterialReturnLine $line, float $quantity, string $notes, string $token, array $evidence = []): int
    {
        return $this->run('warehouse.execute', $token, 'return.receive.'.$line->id, function () use ($line, $quantity, $notes, $token, $evidence) {
            $line = $line->fresh(['materialReturn', 'requirement.item']);
            $return = MaterialReturn::lockForUpdate()->findOrFail($line->material_return_id);
            $work = WorkOrder::lockForUpdate()->findOrFail($return->work_order_id);
            $line = MaterialReturnLine::lockForUpdate()->findOrFail($line->id);
            $requirement = MaterialRequirement::lockForUpdate()->findOrFail($line->material_requirement_id);

            $this->ensure(! $return->cancelled_at && $work->status !== 'closed', 'Pengembalian bahan dibatalkan atau SPK sudah ditutup.');
            $qty = round($quantity, 3);
            $this->ensure($qty > 0 && $qty === round((float) $quantity, 3) && $qty <= $line->remaining, 'Penerimaan melebihi sisa pengembalian.');
            $this->ensure(mb_strlen(trim($notes)) >= 5, 'Catat hasil pemeriksaan fisik dan kondisi penyimpanan.');
            $this->ensure($qty <= $requirement->unreconciled, 'Jumlah penerimaan melebihi saldo bahan yang belum direkonsiliasi.');

            $line->receipts()->create([
                'quantity' => $qty,
                'notes' => trim($notes),
                'received_by' => $this->actor->id,
                'ttd_penerima_path' => $evidence['ttd_penerima_path'] ?? null,
                'bukti_terima_path' => $evidence['bukti_terima_path'] ?? null,
            ]);
            $line->update(['received' => round((float) $line->received + $qty, 3)]);
            $requirement->update(['returned' => round((float) $requirement->returned + $qty, 3)]);

            Ledger::move($this->actor, $requirement->item, $qty, 'Bahan kembali', $return->number.' · '.$work->number, $token.'-'.$line->id,
                $notes === 'Diterima tanpa catatan.' ? null : $notes);

            $this->audit('work', $work->id, 'Sisa bahan diterima Gudang', [
                'return_id' => $return->id,
                'number' => $return->number,
                'line_id' => $line->id,
                'quantity' => $qty,
                'notes' => trim($notes),
            ]);

            return $return->id;
        });
    }

    public function cancelReturn(MaterialReturn $return, string $reason, string $token): int
    {
        $permission = $this->actor->role === 'production' ? 'production.manage' : 'production.operate';

        return $this->run($permission, $token, 'return.cancel.'.$return->id, function () use ($return, $reason) {
            $return = MaterialReturn::lockForUpdate()->findOrFail($return->id)->load('lines');
            $work = WorkOrder::lockForUpdate()->findOrFail($return->work_order_id);
            if ($this->actor->role === 'operator') {
                $this->ensure($work->operator_id === $this->actor->id && $return->created_by === $this->actor->id, 'Anda hanya dapat membatalkan pengembalian yang Anda ajukan.');
            }
            $this->ensure($work->status !== 'closed' && ! $return->cancelled_at, 'Pengembalian bahan sudah dibatalkan atau SPK ditutup.');
            $this->ensure(round((float) $return->lines->sum('received'), 3) === 0.0, 'Pengembalian yang sudah memiliki penerimaan fisik tidak dapat dibatalkan.');
            $this->ensure(mb_strlen(trim($reason)) >= 5, 'Alasan pembatalan wajib dicatat.');

            $return->update(['cancelled_at' => now(), 'cancelled_by' => $this->actor->id]);
            $this->audit('work', $work->id, 'Pengembalian bahan dibatalkan', ['return_id' => $return->id, 'reason' => trim($reason)]);

            return $return->id;
        });
    }
}
