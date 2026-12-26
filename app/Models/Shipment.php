<?php

namespace App\Models;

class Shipment extends Record
{
    public const CONFIRMATION_SOURCES = [
        'whatsapp' => 'WhatsApp',
        'telepon' => 'Telepon',
        'resi' => 'Status resi ekspedisi',
        'pengantar' => 'Informasi petugas pengantar',
        'lainnya' => 'Bukti penerimaan lainnya',
        'tanda_tangan' => 'Tanda terima bertanda tangan',
    ];

    protected function casts(): array
    {
        return ['waktu_kirim' => 'datetime', 'waktu_diterima' => 'datetime', 'dikonfirmasi_pada' => 'datetime'];
    }

    public function getAwaitingReceiptAttribute(): bool
    {
        return $this->waktu_kirim !== null && $this->waktu_diterima === null;
    }

    public function getLabelAttribute(): string
    {
        return match (true) {
            $this->waktu_diterima !== null => 'Diterima',
            $this->awaiting_receipt => $this->order->delivery_method === 'pickup' ? 'Menunggu bukti pengambilan' : 'Dikirim',
            $this->order->delivery_method === 'pickup' => 'Diserahkan',
            default => 'Pengiriman tercatat',
        };
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function lines()
    {
        return $this->hasMany(ShipmentLine::class);
    }
}
