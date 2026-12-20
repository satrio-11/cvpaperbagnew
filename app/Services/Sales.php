<?php

namespace App\Services;

use App\Models\Agreement;
use App\Models\Customer;
use App\Models\Item;
use App\Models\Order;
use App\Models\OrderRevision;
use App\Models\Payment;
use App\Models\ProductionRequest;
use App\Models\Reservation;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

class Sales extends Operation
{
    public function create(array $data, string $token): int
    {
        return $this->run('sales.manage', $token, 'order.create', function () use ($data) {
            $customer = Customer::findOrFail($data['customer_id']);
            $address = $data['address'] ?? $customer->address ?? '';
            $this->ensure($data['delivery_method'] !== 'delivery' || trim($address) !== '', 'Isi alamat pengiriman atau lengkapi alamat pelanggan.');
            $custom = $data['type'] === 'custom';
            $official = null;
            $lines = [];
            $total = 0;
            if ($custom) {
                $price = (int) Settings::get('custom_price', 4000);
                $official = $price;
                $negotiated = (int) ($data['unit_price'] ?? $price);
                $discount = (int) Settings::get('discount_percent', 5);
                $this->ensure($negotiated >= (int) ceil($price * (100 - $discount) / 100) && $negotiated <= $price,
                    'Harga berada di luar tarif dan batas negosiasi yang berlaku.');
                $item = Item::create(['code' => self::number('CUS'), 'name' => $data['title'], 'kind' => 'custom', 'unit' => 'pcs',
                    'material' => $data['specification']['material'], 'dimensions' => $data['specification']['dimensions'], 'price' => $negotiated]);
                $lines[] = ['item_id' => $item->id, 'name' => $item->name, 'quantity' => $data['quantity'], 'unit_price' => $negotiated];
                $total = $negotiated * $data['quantity'];
            } else {
                foreach ($data['lines'] as $line) {
                    $item = Item::where('kind', 'product')->findOrFail($line['item_id']);
                    $this->ensure($item->active, 'Produk sudah nonaktif untuk pesanan baru.');
                    $this->ensure($item->price > 0, 'Harga resmi '.$item->name.' belum tersedia.');
                    $lines[] = ['item_id' => $item->id, 'name' => $item->name, 'quantity' => $line['quantity'], 'unit_price' => $item->price];
                    $total += $item->price * $line['quantity'];
                }
            }
            $order = Order::create(['number' => self::number('SO'), 'type' => $data['type'], 'customer_id' => $customer->id,
                'customer_name' => $customer->name, 'address' => $address,
                'delivery_method' => $data['delivery_method'], 'title' => $data['title'], 'due_date' => $data['due_date'],
                'total' => $total, 'deposit_percent' => $custom ? Settings::get('deposit_percent', 50) : 100,
                'official_unit_price' => $official,
                'specification' => $custom ? $data['specification'] : null, 'notes' => $data['notes'] ?? null, 'created_by' => $this->actor->id]);
            $order->lines()->createMany($lines);
            $this->audit('order', $order->id, 'Pesanan dibuat', ['total' => $total]);

            return $order->id;
        });
    }

    public function agreement(Order $order, array $data, string $token): int
    {
        return $this->run('sales.manage', $token, 'order.agreement.'.$order->id, function () use ($order, $data) {
            $order = $order->fresh();
            $this->ensure($order->type === 'custom' && $order->status === 'draft', 'Kesepakatan hanya untuk draf Custom.');
            $this->ensure(! $order->current_agreement, 'Versi ini sudah disepakati. Buat revisi untuk perubahan.');
            $this->ensure(! empty($data['proof_path']), 'Unggah bukti kesepakatan yang menyertakan desain final atau lampirkan desainnya.');
            Agreement::create(['order_id' => $order->id, 'version' => $order->version,
                'snapshot' => ['title' => $order->title, 'specification' => $order->specification, 'lines' => $order->lines->toArray(),
                    'total' => $order->total, 'official_unit_price' => $order->official_unit_price,
                    'due_date' => $order->due_date->toDateString(), 'deposit_percent' => $order->deposit_percent],
                'channel' => $data['channel'], 'contact' => $data['contact'], 'agreed_at' => $data['agreed_at'],
                'proof_path' => $data['proof_path'], 'design_path' => $data['design_path'] ?? $data['proof_path'], 'created_by' => $this->actor->id]);
            $this->audit('order', $order->id, 'Kesepakatan pelanggan dicatat', ['version' => $order->version]);

            return $order->id;
        });
    }

    public function revise(Order $order, array $data, string $token): int
    {
        return $this->run('sales.manage', $token, 'order.revise.'.$order->id, function () use ($order, $data) {
            $order = $order->fresh();
            $this->ensure($order->type === 'custom' && $order->status === 'draft', 'Revisi langsung hanya sebelum pengesahan. Pesanan berjalan memerlukan penyelesaian pekerjaan terdahulu.');
            $before = ['version' => $order->version, 'specification' => $order->specification];
            $quantity = (int) ($data['quantity'] ?? $order->lines->sum('quantity'));
            $oldPrice = (int) $order->lines->first()->unit_price;
            $price = (int) ($data['unit_price'] ?? $oldPrice);
            $official = $price === $oldPrice ? $order->official_unit_price : $this->priceAllowed($price);
            $order->lines->first()->update(['quantity' => $quantity, 'unit_price' => $price]);
            $order->update(['version' => $order->version + 1, 'specification' => $data['specification'], 'notes' => $data['reason'],
                'total' => $quantity * $price, 'official_unit_price' => $official, 'due_date' => $data['due_date'] ?? $order->due_date]);
            $this->audit('order', $order->id, 'Revisi spesifikasi; kesepakatan ulang diperlukan', ['before' => $before, 'after' => $data]);

            return $order->id;
        });
    }

    public function requestRevision(Order $order, array $data, string $token): int
    {
        return $this->run('sales.manage', $token, 'order.revision-request.'.$order->id, function () use ($order, $data) {
            $order = $order->fresh(['lines']);
            $this->ensure($order->type === 'custom' && $order->status === 'confirmed', 'Permintaan perubahan hanya untuk Custom yang sedang berjalan.');
            $this->ensure($order->lines->sum('delivered') === 0, 'Barang sudah diserahkan. Selesaikan retur sebelum mengubah kesepakatan.');
            $data['official_unit_price'] = (int) $data['unit_price'] === (int) $order->lines->first()->unit_price
                ? $order->official_unit_price : $this->priceAllowed((int) $data['unit_price']);
            OrderRevision::create(['order_id' => $order->id, 'proposal' => $data, 'reason' => $data['reason'], 'requested_by' => $this->actor->id]);
            $order->update(['status' => 'revision']);
            $this->audit('order', $order->id, 'Perubahan diajukan; produksi baru dan pengeluaran ditahan', ['reason' => $data['reason']]);

            return $order->id;
        });
    }

    private function priceAllowed(int $price): int
    {
        $tariff = (int) Settings::get('custom_price', 4000);
        $discount = (int) Settings::get('discount_percent', 5);
        $this->ensure($price >= ceil($tariff * (100 - $discount) / 100) && $price <= $tariff, 'Harga revisi berada di luar kebijakan harga.');

        return $tariff;
    }

    public function payment(Order $order, array $data, string $token, bool $confirmed = false): int
    {
        $kind = $data['kind'] ?? 'receipt';
        $scope = 'order.payment.'.$order->id.'.'.$kind.'.'.($confirmed ? 'confirmed' : 'pending');

        return $this->run('sales.manage', $token, $scope, function () use ($order, $data, $kind, $confirmed) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            $reference = trim($data['reference']);
            $this->ensure($data['amount'] > 0, 'Nominal pembayaran harus positif.');
            $this->ensure($reference !== '', 'Isi referensi penerimaan atau pengembalian yang bisa diperiksa.');
            if ($kind === 'refund') {
                $this->ensure($confirmed, 'Catat refund setelah pengembalian benar-benar dilakukan.');
                $this->ensure(mb_strlen(trim($data['notes'] ?? '')) >= 5, 'Catat alasan pengembalian dana.');
                $this->ensure($data['amount'] <= $order->paid, 'Pengembalian melebihi uang yang telah diterima.');
            }
            if ($kind === 'receipt') {
                $this->ensure($order->status !== 'cancelled', 'Pesanan batal hanya dapat menerima pengembalian dana.');
            }
            $this->ensure(! $this->paymentByReference($order, $kind, $reference)->whereIn('status', ['pending', 'verified'])->exists(),
                'Referensi ini sudah tercatat untuk pesanan dan jenis pembayaran yang sama. Periksa riwayat pembayaran.');
            $payment = $order->payments()->create(['amount' => $data['amount'], 'kind' => $kind, 'method' => $data['method'],
                'reference' => $reference, 'proof_path' => $data['proof_path'] ?? null, 'notes' => $data['notes'] ?? null,
                'created_by' => $this->actor->id, 'status' => $confirmed ? 'verified' : 'pending',
                'verified_by' => $confirmed ? $this->actor->id : null, 'verified_at' => $confirmed ? now() : null]);
            $action = match (true) {
                $kind === 'refund' => 'Refund yang telah dilakukan dicatat',
                $confirmed => 'Pembayaran diterima dan dicatat',
                default => 'Bukti pembayaran menunggu konfirmasi',
            };
            $this->audit('order', $order->id, $action, ['payment_id' => $payment->id, 'amount' => $payment->amount, 'kind' => $kind]);

            return $order->id;
        });
    }

    public function verify(Payment $payment, bool $accepted, string $token, ?string $note = null): int
    {
        return $this->run('payments.verify', $token, 'payment.verify.'.$payment->id.'.'.($accepted ? 'accept' : 'reject'), function () use ($payment, $accepted, $note) {
            $order = Order::lockForUpdate()->findOrFail($payment->order_id);
            $payment = Payment::lockForUpdate()->findOrFail($payment->id);
            $this->ensure($payment->status === 'pending', 'Pembayaran sudah ditindaklanjuti.');
            $this->ensure($accepted || mb_strlen(trim($note ?? '')) >= 5, 'Catat alasan penolakan bukti.');
            if ($accepted) {
                $this->ensure(! $this->paymentByReference($order, $payment->kind, trim($payment->reference))->where('status', 'verified')->exists(),
                    'Referensi ini sudah dikonfirmasi untuk pesanan dan jenis pembayaran yang sama.');
                if ($payment->kind === 'refund') {
                    $this->ensure($payment->amount <= $order->paid, 'Saldo pengembalian tidak cukup.');
                }
            }
            $payment->update(['status' => $accepted ? 'verified' : 'rejected', 'verified_by' => $this->actor->id, 'verified_at' => now(), 'decision_note' => $note]);
            $action = match (true) {
                ! $accepted => 'Bukti pembayaran ditolak',
                $payment->kind === 'refund' => 'Refund aktual dikonfirmasi Penjualan',
                default => 'Pembayaran dikonfirmasi Penjualan',
            };
            $this->audit('order', $payment->order_id, $action,
                ['payment_id' => $payment->id, 'amount' => $payment->amount, 'reason' => $note]);

            return $payment->order_id;
        });
    }

    private function paymentByReference(Order $order, string $kind, string $reference)
    {
        return $order->payments()->where('kind', $kind)->whereRaw('LOWER(TRIM(reference)) = ?', [mb_strtolower($reference)]);
    }

    public function confirm(Order $order, string $token): int
    {
        return $this->run('sales.manage', $token, 'order.confirm.'.$order->id, function () use ($order) {
            $order = Order::with(['lines.item', 'payments', 'agreements'])->lockForUpdate()->findOrFail($order->id);
            $this->ensure($order->status === 'draft', 'Pesanan sudah disahkan atau tidak dapat diproses.');
            $this->ensure($order->paid >= $order->confirmation_amount, $order->type === 'ready'
                ? 'Pembayaran belum memenuhi syarat pengesahan. Lunasi Ready Stock sebelum diteruskan ke Gudang.'
                : 'Pembayaran yang diterima belum memenuhi syarat pengesahan.');
            if ($order->type === 'custom') {
                $this->ensure((bool) $order->current_agreement, 'Kesepakatan versi desain terbaru belum dicatat.');
                foreach ($order->lines as $line) {
                    ProductionRequest::create(['number' => self::number('KEB'), 'type' => 'custom',
                        'order_line_id' => $line->id, 'item_id' => $line->item_id, 'quantity' => $line->quantity, 'due_date' => $order->due_date]);
                }
            } else {
                foreach ($order->lines as $line) {
                    $changed = DB::table('items')->where('id', $line->item_id)->whereRaw('stock - reserved >= ?', [$line->quantity])
                        ->increment('reserved', $line->quantity);
                    $this->ensure($changed === 1, 'Stok '.$line->name.' tidak cukup. Pembayaran tetap tercatat; tunggu restock, ubah pemenuhan, atau batalkan dan refund.');
                    Reservation::create(['order_line_id' => $line->id, 'item_id' => $line->item_id, 'quantity' => $line->quantity]);
                }
            }
            $order->update(['status' => 'confirmed', 'confirmed_at' => now()]);
            $this->audit('order', $order->id, 'Pesanan disahkan', ['version' => $order->version]);

            return $order->id;
        });
    }

    public function cancel(Order $order, string $reason, string $token): int
    {
        return $this->run('sales.manage', $token, 'order.cancel.'.$order->id, function () use ($order, $reason) {
            $order = Order::with(['lines.reservation', 'lines.productionRequest.workOrders'])->lockForUpdate()->findOrFail($order->id);
            $this->ensure(in_array($order->status, ['draft', 'confirmed']), 'Pesanan ini tidak dapat dibatalkan.');
            $this->ensure($order->lines->sum('delivered') == 0, 'Barang sudah diserahkan. Gunakan retur, bukan pembatalan.');
            foreach ($order->lines as $line) {
                $this->ensure(! $line->productionRequest || $line->productionRequest->workOrders->every(fn ($w) => $w->status === 'closed'), 'SPK masih berjalan. Selesaikan dampak produksi sebelum pembatalan.');
                if ($r = $line->reservation) {
                    Item::whereKey($r->item_id)->decrement('reserved', $r->quantity);
                    $r->update(['quantity' => 0]);
                }
            }
            $order->update(['status' => 'cancelled']);
            $this->audit('order', $order->id, 'Pesanan dibatalkan; pembayaran tetap tersimpan', ['reason' => $reason]);

            return $order->id;
        });
    }

    public function waitStock(Order $order, string $reason, string $token): int
    {
        return $this->run('sales.manage', $token, 'order.wait-stock.'.$order->id, function () use ($order, $reason) {
            $order = $order->fresh();
            $this->ensure($order->type === 'ready' && $order->status === 'draft', 'Pilihan menunggu stok hanya untuk draf Ready Stock.');
            $order->update(['waiting_stock' => true]);
            $this->audit('order', $order->id, 'Pelanggan memilih menunggu restock', ['reason' => $reason]);

            return $order->id;
        });
    }

    public function adjustReady(Order $order, array $rows, string $reason, string $token): int
    {
        return $this->run('sales.manage', $token, 'order.adjust-ready.'.$order->id, function () use ($order, $rows, $reason) {
            $order = $order->fresh(['lines']);
            $this->ensure($order->type === 'ready' && $order->status === 'draft', 'Kuantitas hanya dapat diubah sebelum pesanan disahkan.');
            $this->ensure(count($rows) === $order->lines->count(), 'Semua baris pesanan harus disertakan.');
            $before = $order->lines->map->only(['id', 'quantity', 'unit_price'])->all();
            $total = 0;
            foreach ($rows as $row) {
                $line = $order->lines->firstWhere('id', (int) $row['line_id']);
                $this->ensure((bool) $line && $row['quantity'] > 0, 'Baris pesanan tidak valid.');
                $line->update(['quantity' => $row['quantity']]);
                $total += $row['quantity'] * $line->unit_price;
            }
            $order->update(['total' => $total, 'version' => $order->version + 1]);
            $this->audit('order', $order->id, 'Jumlah Ready Stock direvisi sesuai keputusan pelanggan', ['before' => $before, 'total' => $total, 'reason' => $reason]);

            return $order->id;
        });
    }
}
