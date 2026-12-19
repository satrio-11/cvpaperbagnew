<?php

namespace App\Services;

use App\Models\Item;
use App\Models\MaterialRequirement;
use App\Models\OrderRevision;
use App\Models\ProductionRequest;
use App\Models\QcSubmission;
use App\Models\Stage;
use App\Models\User;
use App\Models\WorkOrder;

class Production extends Operation
{
    public function issue(ProductionRequest $request, array $data, string $token): int
    {
        return $this->run('production.manage', $token, 'production.issue.'.$request->id, function () use ($request, $data) {
            $request = $request->fresh(['workOrders', 'orderLine.order.agreements']);
            $this->ensure($data['quantity'] <= $request->remaining && $data['quantity'] > 0, 'Target SPK melebihi kebutuhan yang belum direncanakan.');
            $agreement = null;
            if ($request->type === 'custom') {
                $order = $request->orderLine->order;
                $this->ensure($order->status === 'confirmed', 'Pesanan asal belum disahkan atau dibatalkan.');
                $agreement = $order->current_agreement;
                $this->ensure((bool) $agreement, 'Desain belum disepakati.');
            }
            $this->ensure(User::whereKey($data['operator_id'])->where('role', 'operator')->where('active', true)->exists(), 'Operator tidak valid.');
            $work = WorkOrder::create(['number' => self::number('SPK'), 'production_request_id' => $request->id,
                'agreement_id' => $agreement?->id, 'quantity' => $data['quantity'], 'operator_id' => $data['operator_id'],
                'start_date' => $data['start_date'], 'due_date' => $data['due_date'], 'quality_standard' => $data['quality_standard'],
                'priority' => $data['priority'], 'created_by' => $this->actor->id]);
            $this->ensure(count($data['materials']) > 0, 'Tentukan kebutuhan bahan sebelum menerbitkan SPK.');
            foreach ($data['materials'] as $m) {
                $item = Item::where('kind', 'material')->findOrFail($m['item_id']);
                $work->materials()->create(['item_id' => $item->id, 'quantity' => $m['quantity']]);
            }
            $names = $data['stages'] ?? ['Potong & persiapan', 'Cetak', 'Lipat & rekat', 'Pasang tali', 'Pra-packing & QC final'];
            $this->ensure(count($names) > 0, 'Minimal satu tahap dan QC final wajib tersedia.');
            foreach (array_values($names) as $i => $name) {
                $work->stages()->create(['name' => $name, 'position' => $i + 1, 'is_final' => $i === count($names) - 1]);
            }
            $this->audit('work', $work->id, 'SPK diterbitkan', ['source' => $request->number, 'agreement_id' => $agreement?->id]);

            return $work->id;
        });
    }

    public function start(Stage $stage, string $token, ?string $obstacle = null): int
    {
        return $this->run('production.operate', $token, 'stage.start.'.$stage->id, function () use ($stage, $obstacle) {
            $stage = $stage->fresh();
            $work = $stage->workOrder;
            $this->operator($work);
            $this->notHeld($work);
            $this->ensure($work->status !== 'closed', 'SPK telah ditutup.');
            $this->ensure($work->materials->every(fn ($m) => $m->issued >= $m->quantity), 'Bahan awal belum seluruhnya diserahkan Gudang.');
            $previous = $work->stages->firstWhere('position', $stage->position - 1);
            $this->ensure(! $previous || $previous->passed > 0, 'Belum ada hasil lolos dari tahap sebelumnya.');
            $stage->update(['started_at' => $stage->started_at ?? now(), 'obstacle' => $obstacle]);
            $work->update(['status' => 'running']);
            $this->audit('work', $work->id, 'Tahap dimulai / hambatan diperbarui', ['stage' => $stage->name, 'obstacle' => $obstacle]);

            return $work->id;
        });
    }

    public function submit(Stage $stage, int $quantity, ?int $parentId, string $notes, string $token): int
    {
        return $this->run('production.operate', $token, 'stage.submit.'.$stage->id, function () use ($stage, $quantity, $parentId, $notes) {
            $stage = $stage->fresh(['submissions']);
            $work = $stage->workOrder;
            $this->operator($work);
            $this->notHeld($work);
            $this->ensure($work->status !== 'closed' && (bool) $stage->started_at, 'Mulai tahap sebelum mengajukan QC.');
            if ($parentId) {
                $parent = $stage->submissions->firstWhere('id', $parentId);
                $this->ensure((bool) $parent, 'Sumber rework bukan milik tahap ini.');
                $available = $parent->failed - $parent->scrapped - $parent->scrap_proposed - $parent->reworks()->sum('quantity');
                $this->ensure($quantity <= $available, 'Jumlah rework melebihi unit gagal yang belum ditangani.');
            } else {
                $previous = $work->stages->firstWhere('position', $stage->position - 1);
                $capacity = $previous ? $previous->passed : $work->quantity;
                $submitted = $stage->submissions->whereNull('parent_id')->sum('quantity');
                $this->ensure($quantity <= $capacity - $submitted, 'Pengajuan melebihi hasil lolos tahap sebelumnya atau sudah diajukan.');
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
            $submission = $submission->fresh();
            $work = $submission->stage->workOrder;
            $this->ensure($work->status !== 'closed', 'SPK telah ditutup.');
            $this->ensure($submission->submitted_by !== $this->actor->id, 'Pengaju hasil tidak dapat memeriksa hasilnya sendiri.');
            $count = $data['passed'] + $data['failed'];
            $this->ensure($count > 0 && $count <= $submission->quantity - $submission->reviewed, 'Jumlah diperiksa melebihi sisa antrean atau kosong.');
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
            $submission = $submission->fresh();
            $this->ensure($submission->stage->workOrder->status !== 'closed', 'SPK sudah ditutup.');
            $available = $submission->failed - $submission->scrapped - $submission->scrap_proposed - $submission->reworks()->sum('quantity');
            $this->ensure($quantity > 0 && $quantity <= $available, 'Jumlah usulan melebihi sisa unit gagal.');
            $submission->increment('scrap_proposed', $quantity);
            $this->audit('work', $submission->stage->work_order_id, 'Rusak permanen diusulkan', ['submission_id' => $submission->id, 'quantity' => $quantity, 'reason' => $reason]);

            return $submission->stage->work_order_id;
        });
    }

    public function decideScrap(QcSubmission $submission, bool $accepted, string $reason, string $token): int
    {
        return $this->run('production.manage', $token, 'qc.scrap-decide.'.$submission->id, function () use ($submission, $accepted, $reason) {
            $submission = $submission->fresh();
            $this->ensure($submission->scrap_proposed > 0, 'Tidak ada usulan rusak permanen.');
            $quantity = $submission->scrap_proposed;
            $submission->update(['scrapped' => $submission->scrapped + ($accepted ? $quantity : 0), 'scrap_proposed' => 0]);
            $this->audit('work', $submission->stage->work_order_id, $accepted ? 'Rusak permanen ditetapkan' : 'Usulan rusak ditolak', ['submission_id' => $submission->id, 'quantity' => $quantity, 'reason' => $reason]);

            return $submission->stage->work_order_id;
        });
    }

    public function reconcile(MaterialRequirement $material, float $consumed, float $waste, string $token): int
    {
        return $this->run('production.operate', $token, 'material.reconcile.'.$material->id, function () use ($material, $consumed, $waste) {
            $material = $material->fresh();
            $work = $material->workOrder;
            $this->operator($work);
            $this->ensure($work->status !== 'closed', 'SPK telah ditutup.');
            $this->ensure($consumed >= 0 && $waste >= 0 && round($consumed + $waste + $material->returned, 3) <= $material->issued, 'Realisasi melebihi bahan yang diserahkan.');
            $material->update(['consumed' => $consumed, 'waste' => $waste]);
            $this->audit('work', $work->id, 'Realisasi pemakaian bahan dicatat', ['material_id' => $material->id, 'consumed' => $consumed, 'waste' => $waste]);

            return $work->id;
        });
    }

    public function close(WorkOrder $work, string $reason, string $token): int
    {
        return $this->run('production.manage', $token, 'work.close.'.$work->id, function () use ($work, $reason) {
            $work = $work->fresh(['materials', 'stages.submissions']);
            $this->ensure($work->status !== 'closed', 'SPK sudah ditutup.');
            $this->ensure($work->final_passed == $work->received, 'Masih ada hasil baik yang belum diterima Gudang.');
            $this->ensure($work->stages->every(fn ($s) => $s->pending === 0 && $s->rework === 0 && $s->submissions->sum('scrap_proposed') === 0), 'Antrean QC, perbaikan, atau keputusan rusak belum selesai.');
            $this->ensure($work->materials->every(fn ($m) => round($m->issued - $m->returned - $m->consumed - $m->waste, 3) == 0), 'Bahan belum direkonsiliasi: keluar = terpakai + waste + kembali.');
            $work->update(['status' => 'closed', 'closing_reason' => $reason]);
            $this->audit('work', $work->id, 'SPK ditutup', ['reason' => $reason, 'shortage' => $work->quantity - $work->received]);

            return $work->id;
        });
    }

    private function operator(WorkOrder $work): void
    {
        $this->ensure($work->operator_id === $this->actor->id, 'SPK ditugaskan kepada operator lain.');
    }

    private function notHeld(WorkOrder $work): void
    {
        $order = $work->productionRequest->orderLine?->order;
        $this->ensure(! $order || $order->status === 'confirmed', 'Pesanan asal sedang direvisi atau tidak aktif. Pekerjaan baru ditahan; tuntaskan QC/bahan terdahulu bersama Kepala Produksi.');
    }

    public function decideRevision(OrderRevision $revision, bool $accepted, string $reason, string $token): int
    {
        return $this->run('production.manage', $token, 'revision.decide.'.$revision->id, function () use ($revision, $accepted, $reason) {
            $revision = $revision->fresh();
            $order = $revision->order;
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
                    'total' => $p['quantity'] * $p['unit_price'], 'due_date' => $p['due_date'], 'confirmed_at' => null]);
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
