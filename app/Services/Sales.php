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
use App\Models\Shipment;
use App\Models\ScheduleSlot;
use App\Support\Format;
use App\Support\OrderPricing;
use App\Support\Settings;
use App\Support\ShippingTerms;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Sales extends Operation
{
    public function issuePickupAuthorization(Order $order, string $token): int
    {
        return $this->run('sales.manage', $token, 'order.pickup-authorization.'.$order->id, function () use ($order) {
            $order = Order::with(['lines.reservation', 'payments'])->lockForUpdate()->findOrFail($order->id);
            $this->ensure($order->canIssuePickupAuthorization(), 'Otorisasi tersedia untuk pesanan ambil sendiri yang sah, lunas, dan memiliki stok teralokasi.');
            if (! $order->pickupAuthorization()) {
                $revision = $order->pickupShippingRevision();
                $this->audit('order', $order->id, 'Otorisasi pengambilan diterbitkan', [
                    'number' => 'BPB-'.$order->number.'-V'.$order->version.($revision ? '-R'.$revision : ''),
                    'version' => (int) $order->version,
                    'shipping_revision' => $revision,
                    'issuer_name' => $this->actor->name,
                ]);
            }

            return $order->id;
        });
    }

    public function create(array $data, string $token): int
    {
        return $this->run('sales.manage', $token, 'order.create', function () use ($data) {
            $customer = Customer::findOrFail($data['customer_id']);
            $address = $data['address'] ?? $customer->address ?? '';
            $custom = $data['type'] === 'custom';
            $official = null;
            $reference = null;
            $lines = [];
            $total = 0;
            $title = trim($data['title'] ?? '');
            if ($custom) {
                if (! empty($data['produk_acuan_id'])) {
                    $reference = Item::whereKey($data['produk_acuan_id'])->where('kind', 'product')->where('active', true)->first();
                    $this->ensure($reference !== null, 'Pilih produk katalog aktif sebagai acuan.');
                }
                $official = OrderPricing::tariff();
                $negotiated = OrderPricing::validatePrice($data['unit_price'] ?? $official, $official);
                $total = OrderPricing::total($negotiated, (int) $data['quantity']);
                $title = $title ?: Str::limit($reference?->name ?? 'Pesanan Custom - '.$customer->name, 150, '');
                $item = Item::create(['code' => self::number('CUS'), 'name' => $title, 'kind' => 'custom', 'unit' => 'pcs',
                    'material' => $data['specification']['material'], 'dimensions' => $data['specification']['dimensions'], 'price' => $negotiated]);
                $lines[] = ['item_id' => $item->id, 'name' => $item->name, 'quantity' => $data['quantity'], 'unit_price' => $negotiated];
            } else {
                foreach ($data['lines'] as $line) {
                    $item = Item::where('kind', 'product')->findOrFail($line['item_id']);
                    $this->ensure($item->active, 'Produk sudah nonaktif untuk pesanan baru.');
                    $this->ensure($item->sale_verified, 'Harga resmi dan stok '.$item->name.' belum diverifikasi.');
                    $this->ensure($item->price > 0, 'Harga resmi '.$item->name.' belum tersedia.');
                    $lines[] = ['item_id' => $item->id, 'name' => $item->name, 'quantity' => $line['quantity'], 'unit_price' => $item->price];
                    $total += $item->price * $line['quantity'];
                }
                $title = $title ?: Str::limit($lines[0]['name'] ?? 'Pesanan Ready Stock - '.$customer->name, 150, '');
            }
            $shipping = ShippingTerms::forOrder($data, $total, $address);
            $bill = $custom ? OrderPricing::total($total, 1, $shipping['ongkos_kirim']) : $total + $shipping['ongkos_kirim'];
            $order = Order::create($shipping + ['number' => self::number('SO'), 'type' => $data['type'], 'customer_id' => $customer->id,
                'customer_name' => $customer->name, 'title' => $title,
                'due_date' => ! empty($data['due_date']) ? $data['due_date'] : null,
                'total' => $bill, 'deposit_percent' => $custom ? Settings::get('deposit_percent', 50) : 100,
                'official_unit_price' => $official, 'produk_acuan_id' => $reference?->id,
                'specification' => $custom ? $data['specification'] : null, 'notes' => $data['notes'] ?? null, 'created_by' => $this->actor->id, 'requires_schedule' => false]);
            $order->lines()->createMany($lines);
            $this->audit('order', $order->id, 'Pesanan dibuat', ['total' => $order->total, 'ongkos_kirim' => $shipping['ongkos_kirim'], 'produk_acuan_id' => $reference?->id]);

            if ($custom && (! empty($data['design_reference_files']) || trim((string) ($data['design_notes'] ?? '')) !== '')) {
                $this->audit('order', $order->id, 'Referensi desain awal dicatat', [
                    'files' => array_values($data['design_reference_files'] ?? []),
                    'notes' => trim((string) ($data['design_notes'] ?? '')) ?: null,
                ]);
            }

            return $order->id;
        });
    }

    public function agreement(Order $order, array $data, string $token): int
    {
        return $this->run('sales.manage', $token, 'order.agreement.'.$order->id, function () use ($order, $data) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            $this->ensure($order->type === 'custom' && $order->status === 'draft', 'Kesepakatan hanya untuk draf Custom.');
            $this->ensure(! $order->current_agreement, 'Versi ini sudah disepakati. Buat revisi untuk perubahan.');
            $schedule = ScheduleSlot::where('order_id', $order->id)->where('order_version', $order->version)->where('status', 'confirmed')->first();
            $this->ensure(! empty($data['proof_path']), 'Unggah bukti kesepakatan yang menyertakan desain final atau lampirkan desainnya.');
            Agreement::create(['order_id' => $order->id, 'version' => $order->version,
                'snapshot' => ['title' => $order->title, 'specification' => $order->specification, 'lines' => $order->lines->toArray(),
                    'total' => $order->total, 'subtotal_produk' => $order->subtotal_produk, 'official_unit_price' => $order->official_unit_price,
                    ...$order->only(['delivery_method', 'address', 'ongkos_kirim', 'ketentuan_pengiriman', 'produk_acuan_id']),
                    'due_date' => $order->due_date?->toDateString(), 'deposit_percent' => $order->deposit_percent,
                    'schedule' => $schedule?->only(['id', 'start_date', 'end_date', 'material_due_date', 'schedule_resource_id'])],
                'channel' => $data['channel'], 'contact' => $data['contact'], 'agreed_at' => $data['agreed_at'],
                'proof_path' => $data['proof_path'], 'design_path' => $data['design_path'] ?? $order->draft_design_path ?? $data['proof_path'], 'created_by' => $this->actor->id]);
            $this->audit('order', $order->id, 'Kesepakatan pelanggan dicatat', ['version' => $order->version]);

            return $order->id;
        });
    }

    public function revise(Order $order, array $data, string $token): int
    {
        return $this->run('sales.manage', $token, 'order.revise.'.$order->id, function () use ($order, $data) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            $this->ensure($order->type === 'custom' && $order->status === 'draft', 'Revisi langsung hanya sebelum pengesahan. Pesanan berjalan memerlukan penyelesaian pekerjaan terdahulu.');
            $before = ['version' => $order->version, 'specification' => $order->specification];
            $quantity = (int) ($data['quantity'] ?? $order->lines->sum('quantity'));
            $oldPrice = (int) $order->lines->first()->unit_price;
            $price = (int) ($data['unit_price'] ?? $oldPrice);
            $official = $price === $oldPrice ? $order->official_unit_price : $this->priceAllowed($price);
            $total = OrderPricing::total($price, $quantity, $order->ongkos_kirim);
            $order->lines->first()->update(['quantity' => $quantity, 'unit_price' => $price]);
            $order->update(['version' => $order->version + 1, 'specification' => $data['specification'], 'notes' => $data['reason'],
                'total' => $total, 'official_unit_price' => $official, 'due_date' => $data['due_date'] ?? $order->due_date, 'draft_design_path' => null]);
            $this->audit('order', $order->id, 'Revisi spesifikasi; kesepakatan ulang diperlukan', ['before' => $before, 'after' => $data]);
            ScheduleSlot::where('order_id', $order->id)->whereNull('work_order_id')->active()->update(['status' => 'cancelled']);

            return $order->id;
        });
    }

    public function requestRevision(Order $order, array $data, string $token): int
    {
        return $this->run('sales.manage', $token, 'order.revision-request.'.$order->id, function () use ($order, $data) {
            $order = Order::lockForUpdate()->findOrFail($order->id)->load('lines');
            $this->ensure($order->type === 'custom' && $order->status === 'confirmed', 'Permintaan perubahan hanya untuk Custom yang sedang berjalan.');
            $this->ensure($order->lines->sum('delivered') === 0, 'Barang sudah diserahkan. Selesaikan retur sebelum mengubah kesepakatan.');
            $this->ensure($order->can_revise, 'Pesanan yang sudah lunas tidak dapat direvisi.');
            $data['official_unit_price'] = (int) $data['unit_price'] === (int) $order->lines->first()->unit_price
                ? $order->official_unit_price : $this->priceAllowed((int) $data['unit_price']);
            OrderPricing::total((int) $data['unit_price'], (int) $data['quantity'], $order->ongkos_kirim);
            OrderRevision::create(['order_id' => $order->id, 'proposal' => $data, 'reason' => $data['reason'], 'requested_by' => $this->actor->id]);
            $order->update(['status' => 'revision']);
            $this->audit('order', $order->id, 'Perubahan diajukan; produksi baru dan pengeluaran ditahan', ['reason' => $data['reason']]);

            return $order->id;
        });
    }

    public function reviseShipping(Order $order, array $data, string $token): int
    {
        return $this->run('sales.manage', $token, 'order.shipping-revise.'.$order->id, function () use ($order, $data) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            $this->ensure(in_array($order->status, ['draft', 'confirmed'], true) && ! $order->shipments()->exists(),
                'Revisi pengiriman tersedia sebelum barang pertama keluar dari Gudang.');
            $this->ensure($order->can_revise, 'Pesanan yang sudah lunas tidak dapat direvisi.');
            $this->ensure(! empty($data['disetujui_pelanggan']) && mb_strlen(trim($data['reason'] ?? '')) >= 5,
                'Catat kesepakatan pelanggan beserta alasan revisi.');
            $shipping = ShippingTerms::forOrder($data, $order->subtotal_produk, $data['address'] ?? '');
            $before = $order->only(array_keys($shipping));
            $subtotal = $order->subtotal_produk;
            $after = $shipping + ['total' => $order->type === 'custom' ? OrderPricing::total($subtotal, 1, $shipping['ongkos_kirim']) : $subtotal + $shipping['ongkos_kirim']];
            $order->update($after);
            $revision = $order->revisions()->create(['proposal' => ['jenis' => 'pengiriman', 'sebelum' => $before, 'sesudah' => $after],
                'status' => 'accepted', 'reason' => $data['reason'],
                'decision_reason' => 'Kesepakatan pelanggan dicatat oleh Penjualan.',
                'requested_by' => $this->actor->id, 'decided_by' => $this->actor->id, 'decided_at' => now()]);
            $this->audit('order', $order->id, 'Pengiriman direvisi sesuai kesepakatan pelanggan',
                ['revision_id' => $revision->id, 'reason' => $data['reason'], 'ongkos_lama' => $before['ongkos_kirim'], 'ongkos_baru' => $after['ongkos_kirim']]);

            return $order->id;
        });
    }

    public function reviseOrder(Order $order, array $data, string $token): int
    {
        return $this->run('sales.manage', $token, 'order.revise-unified.'.$order->id, function () use ($order, $data) {
            $order = Order::with(['lines.reservation', 'payments', 'shipments'])->lockForUpdate()->findOrFail($order->id);
            $this->ensure(in_array($order->status, ['draft', 'confirmed'], true), 'Pesanan selesai atau batal tidak dapat direvisi.');
            $this->ensure($order->shipments->isEmpty(), 'Pesanan yang sudah memiliki pengeluaran barang tidak dapat direvisi dari form ini.');
            $this->ensure($order->can_revise, 'Pesanan yang sudah lunas tidak dapat direvisi.');

            $before = [
                'delivery_method' => $order->delivery_method,
                'address' => $order->address,
                'ongkos_kirim' => (int) $order->ongkos_kirim,
                'due_date' => $order->due_date?->toDateString(),
                'notes' => $order->notes,
                'waiting_stock' => (bool) $order->waiting_stock,
                'total' => (int) $order->total,
                'lines' => $order->lines->map->only(['id', 'name', 'quantity', 'unit_price'])->all(),
            ];

            $subtotal = $order->subtotal_produk;
            if ($order->type === 'ready' && $order->status === 'draft' && ! empty($data['lines'])) {
                $this->ensure(count($data['lines']) === $order->lines->count(), 'Semua baris pesanan harus disertakan.');
                $subtotal = 0;
                foreach ($data['lines'] as $row) {
                    $line = $order->lines->firstWhere('id', (int) $row['line_id']);
                    $this->ensure((bool) $line && (int) $row['quantity'] > 0, 'Baris pesanan tidak valid.');
                    $line->update(['quantity' => (int) $row['quantity']]);
                    $subtotal += (int) $row['quantity'] * (int) $line->unit_price;
                }
            }

            $method = $data['delivery_method'] ?? $order->delivery_method;
            $rawAddress = $method === 'pickup' ? '' : (string) ($data['address'] ?? '');
            $shipping = ShippingTerms::forOrder($data + ['delivery_method' => $method], $subtotal, $rawAddress);
            $newTotal = $order->type === 'custom'
                ? OrderPricing::total($subtotal, 1, $shipping['ongkos_kirim'])
                : $subtotal + $shipping['ongkos_kirim'];

            $update = $shipping + [
                'total' => $newTotal,
                'due_date' => array_key_exists('due_date', $data) ? ($data['due_date'] ?: null) : $order->due_date,
                'notes' => $data['notes'] ?? $order->notes,
                'waiting_stock' => $order->type === 'ready' && $order->status === 'draft' ? ! empty($data['wait_stock']) : (bool) $order->waiting_stock,
                'version' => $order->version + 1,
            ];
            $order->update($update);
            $order->load('lines');

            $after = [
                'delivery_method' => $order->delivery_method,
                'address' => $order->address,
                'ongkos_kirim' => (int) $order->ongkos_kirim,
                'due_date' => $order->due_date?->toDateString(),
                'notes' => $order->notes,
                'waiting_stock' => (bool) $order->waiting_stock,
                'total' => (int) $order->total,
                'lines' => $order->lines->map->only(['id', 'name', 'quantity', 'unit_price'])->all(),
            ];

            $revision = $order->revisions()->create([
                'proposal' => ['jenis' => 'pesanan', 'sebelum' => $before, 'sesudah' => $after],
                'status' => 'accepted',
                'reason' => $data['reason'],
                'decision_reason' => 'Revisi pesanan dicatat oleh Penjualan.',
                'requested_by' => $this->actor->id,
                'decided_by' => $this->actor->id,
                'decided_at' => now(),
            ]);

            $this->audit('order', $order->id, 'Pesanan direvisi', [
                'revision_id' => $revision->id,
                'reason' => $data['reason'],
                'total_lama' => $before['total'],
                'total_baru' => $after['total'],
            ]);

            return $order->id;
        });
    }

    private function priceAllowed(int $price): int
    {
        $tariff = OrderPricing::tariff();
        OrderPricing::validatePrice($price, $tariff);

        return $tariff;
    }

    public function payment(Order $order, array $data, string $token, bool $confirmed = false): int
    {
        $kind = $data['kind'] ?? 'receipt';
        $scope = 'order.payment.'.$order->id.'.'.$kind.'.'.($confirmed ? 'confirmed' : 'pending');

        return $this->run('sales.manage', $token, $scope, function () use ($order, $data, $kind, $confirmed) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            $rawRef = trim((string) ($data['reference'] ?? ''));
            $reference = $rawRef !== '' ? $rawRef : $this->nextPaymentReference($order, $kind, $data['method'] ?? 'transfer');
            $this->ensure($data['amount'] > 0, 'Nominal pembayaran harus positif.');
            if ($kind === 'refund') {
                $this->ensure($confirmed, 'Catat refund setelah pengembalian benar-benar dilakukan.');
                $this->ensure(mb_strlen(trim($data['notes'] ?? '')) >= 5, 'Catat alasan pengembalian dana.');
                $this->ensure($data['amount'] <= $order->paid, 'Pengembalian melebihi uang yang telah diterima.');
            }
            if ($kind === 'receipt') {
                $this->ensure($order->status !== 'cancelled', 'Pesanan batal hanya dapat menerima pengembalian dana.');
                $order->load('payments');
                $this->ensure($order->outstanding > 0, 'Pesanan ini sudah lunas.');
                $this->ensure($data['amount'] <= $order->outstanding, 'Nominal pembayaran melebihi sisa tagihan ('.Format::money($order->outstanding).').');
            }
            if ($rawRef !== '') {
                $this->ensure(! $this->paymentByReference($order, $kind, $reference)->whereIn('status', ['pending', 'verified'])->exists(),
                    'Referensi ini sudah tercatat untuk pesanan dan jenis pembayaran yang sama. Periksa riwayat pembayaran.');
            }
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
            if ($confirmed && $kind === 'receipt' && $order->completeWhenFulfilled()) {
                $this->audit('order', $order->id, 'Pesanan selesai setelah pelunasan');
            }
            if ($confirmed && $kind === 'receipt') {
                $this->notifyReadyToShip($order->id);
            }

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
            if ($accepted && $payment->kind === 'receipt' && $order->completeWhenFulfilled()) {
                $this->audit('order', $order->id, 'Pesanan selesai setelah pelunasan');
            }
            if ($accepted && $payment->kind === 'receipt') {
                $this->notifyReadyToShip($order->id);
            }

            return $payment->order_id;
        });
    }

    /** Pelunasan adalah tanda bagi Gudang bahwa barang yang sudah siap boleh dikirim. */
    private function notifyReadyToShip(int $orderId): void
    {
        $order = Order::with(['lines.reservation', 'payments'])->findOrFail($orderId);
        if ($order->status !== 'confirmed' || $order->outstanding > 0 || $order->available_to_ship <= 0) {
            return;
        }
        NotificationHub::notifyRoles(
            ['clerk', 'warehouse'],
            'order_ready_to_ship',
            'Pesanan lunas, barang boleh dikirim',
            $order->number.' · '.$order->customer_name.' sudah lunas. '.$order->available_to_ship.' pcs siap diserahkan dari Gudang.',
            route('orders.show', $order),
            'order',
            $order->id,
            $this->actor
        );
    }

    public function confirmReceipt(Shipment $shipment, array $data, string $token): int
    {
        $permission = $shipment->order->delivery_method === 'pickup' ? 'warehouse.execute' : 'sales.manage';
        return $this->run($permission, $token, 'shipment.received.'.$shipment->id, function () use ($shipment, $data) {
            $order = Order::lockForUpdate()->findOrFail($shipment->order_id);
            $shipment = $shipment->fresh();
            $this->ensure($order->status === 'confirmed' && $shipment->awaiting_receipt,
                'Surat jalan ini tidak sedang menunggu konfirmasi penerimaan.');
            $this->ensure($data['tanggal_diterima'] >= $shipment->waktu_kirim->toDateString()
                && $data['tanggal_diterima'] <= today()->toDateString(), 'Tanggal penerimaan harus antara tanggal kirim dan hari ini.');
            $this->ensure(isset(Shipment::confirmationSources($order->delivery_method)[$data['sumber_konfirmasi']]), 'Pilih sumber konfirmasi yang sesuai.');
            $requiresProof = $order->delivery_method !== 'pickup' && ($order->delivery_method === 'delivery' || $shipment->requires_receipt);
            $this->ensure(! $requiresProof || ! empty($data['bukti_penerimaan_path']), 'Bukti serah terima wajib dilampirkan sebelum pesanan diselesaikan.');
            $shipment->update(['waktu_diterima' => $data['tanggal_diterima'].' 00:00:00', 'diterima_oleh' => $data['diterima_oleh'],
                'dikonfirmasi_oleh' => $this->actor->id, 'dikonfirmasi_pada' => now(), 'sumber_konfirmasi' => $data['sumber_konfirmasi'],
                'bukti_penerimaan_path' => $data['bukti_penerimaan_path'] ?? null,
                'ttd_penerima_path' => $data['ttd_penerima_path'] ?? null,
                'catatan_penerimaan' => $data['catatan_penerimaan'] ?? null]);
            $completed = $order->completeWhenFulfilled();
            $this->audit('order', $order->id, 'Barang diterima pelanggan', ['shipment_id' => $shipment->id,
                'recipient' => $shipment->diterima_oleh, 'tanggal_diterima' => $data['tanggal_diterima'],
                'sumber_konfirmasi' => $data['sumber_konfirmasi'], 'pesanan_selesai' => $completed]);

            return $order->id;
        });
    }

    private function nextPaymentReference(Order $order, string $kind, string $method): string
    {
        $prefix = $kind === 'refund' ? 'RFD' : ($method === 'cash' ? 'KAS' : 'TRF');
        $seq = $order->payments()->count() + 1;
        do {
            $candidate = sprintf('%s-%s-%02d', $prefix, $order->number, $seq);
            $seq++;
        } while ($this->paymentByReference($order, $kind, $candidate)->exists());

        return $candidate;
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
                    $this->ensure($line->item->sale_verified, 'Harga resmi dan stok produk belum diverifikasi.');
                    $changed = DB::table('barang')->where('id', $line->item_id)->whereRaw('stock - reserved >= ?', [$line->quantity])
                        ->increment('reserved', $line->quantity);
                    $this->ensure($changed === 1, 'Stok '.$line->name.' tidak cukup. Pembayaran tetap tercatat; tunggu restock, ubah pemenuhan, atau batalkan dan refund.');
                    Reservation::create(['order_line_id' => $line->id, 'item_id' => $line->item_id, 'quantity' => $line->quantity]);
                }
            }
            $order->update(['status' => 'confirmed', 'confirmed_at' => now()]);
            $this->audit('order', $order->id, 'Pesanan disahkan', ['version' => $order->version]);
            if ($order->type === 'custom') {
                NotificationHub::notifyRoles(
                    ['production'],
                    'custom_confirmed',
                    'Pesanan Custom disahkan',
                    $order->number.' · '.$order->title.' siap direncanakan SPK.',
                    route('production.index').'#needs',
                    'order',
                    $order->id,
                    $this->actor
                );
            } else {
                NotificationHub::notifyRoles(
                    ['clerk', 'warehouse'],
                    'ready_confirmed',
                    'Pesanan Ready Stock siap diproses',
                    $order->number.' · '.$order->customer_name.' sudah lunas dan teralokasi untuk Barang keluar.',
                    route('orders.show', $order),
                    'order',
                    $order->id,
                    $this->actor
                );
            }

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
            ScheduleSlot::where('order_id', $order->id)->active()->update(['status' => 'cancelled']);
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
            $order = Order::lockForUpdate()->findOrFail($order->id)->load('lines');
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
            $order->update(['total' => $total + $order->ongkos_kirim, 'version' => $order->version + 1]);
            $this->audit('order', $order->id, 'Jumlah Ready Stock direvisi sesuai keputusan pelanggan', ['before' => $before, 'total' => $total, 'reason' => $reason]);

            return $order->id;
        });
    }
}
