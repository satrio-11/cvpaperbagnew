<?php

namespace App\Models;

class MaterialAddition extends Record
{
    protected $table = 'tambahan_bahan_spk';

    public const REASONS = [
        'shortage' => 'Kekurangan bahan',
        'damage' => 'Kerusakan bahan saat produksi',
        'transit' => 'Pengganti selisih / hilang transit',
        'rework' => 'Produk perlu perbaikan',
        'scrap' => 'Produk rusak permanen',
        'process' => 'Kesalahan proses produksi',
    ];

    public function requirement()
    {
        return $this->belongsTo(MaterialRequirement::class, 'material_requirement_id');
    }

    public function stage()
    {
        return $this->belongsTo(Stage::class, 'stage_id');
    }

    public function submission()
    {
        return $this->belongsTo(QcSubmission::class, 'qc_submission_id');
    }

    public function getRemainingAttribute(): float
    {
        return $this->cancelled_at ? 0.0 : round($this->quantity - $this->issued, 3);
    }

    public function getLabelAttribute(): string
    {
        return match (true) {
            $this->cancelled_at !== null => 'Sisa dibatalkan',
            $this->remaining === 0.0 => 'Terpenuhi',
            $this->issued > 0 => 'Terpenuhi sebagian',
            default => 'Menunggu pemenuhan',
        };
    }
}
