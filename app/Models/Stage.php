<?php

namespace App\Models;

class Stage extends Record
{
    protected $table = 'tahap_produksi';

    public const PRODUCTION_STAGES = ['Potong & persiapan', 'Cetak', 'Finishing pelipat', 'Finishing penali', 'Sebelum packing'];

    public const QC_CHECKPOINTS = ['Finishing pelipat', 'Finishing penali', 'Sebelum packing'];

    public static function planFor(ProductionRequest $need, array $spec = []): array
    {
        $category = \App\Support\MaterialRecommendation::categoryFor($need, $spec);
        $hasHandle = \App\Support\MaterialRecommendation::needsHandle($spec, $category);
        $hasPrint = \App\Support\MaterialRecommendation::needsPrint($spec);

        $stages = ['Potong & persiapan'];
        if ($hasPrint) {
            $stages[] = 'Cetak';
        }
        $stages[] = 'Finishing pelipat';
        if ($hasHandle) {
            $stages[] = 'Finishing penali';
        }
        $stages[] = 'Sebelum packing';

        $requiredQc = array_values(array_intersect(self::QC_CHECKPOINTS, $stages));

        $labels = [
            'Potong & persiapan' => 'Potong & persiapan',
            'Cetak' => 'Cetak',
            'Finishing pelipat' => match ($category) {
                'packaging' => 'Pembentukan & perakitan',
                'fabric' => 'Perakitan & penjahitan',
                default => 'Finishing pelipat',
            },
            'Finishing penali' => match ($category) {
                'fabric' => 'Pemasangan pegangan',
                default => 'Finishing penali',
            },
            'Sebelum packing' => 'Sebelum packing',
        ];

        return [
            'category' => $category,
            'has_handle' => $hasHandle,
            'has_print' => $hasPrint,
            'stages' => $stages,
            'required_qc' => $requiredQc,
            'labels' => $labels,
        ];
    }

    protected function casts(): array
    {
        return ['is_final' => 'boolean', 'requires_qc' => 'boolean', 'started_at' => 'datetime'];
    }

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }

    public function submissions()
    {
        return $this->hasMany(QcSubmission::class, 'stage_id');
    }

    public function remainingFresh(int $capacity): int
    {
        return max(0, $capacity - $this->submissions->whereNull('parent_id')->sum('quantity'));
    }

    public function getPassedAttribute(): int
    {
        return (int) $this->submissions->sum('passed');
    }

    public function getPendingAttribute(): int
    {
        return (int) $this->submissions->sum(fn ($q) => $q->quantity - $q->reviewed);
    }

    public function getReworkAttribute(): int
    {
        return (int) $this->submissions->sum(fn ($q) => max(0, $q->failed - $q->scrapped - $q->scrap_proposed - $this->submissions->where('parent_id', $q->id)->sum('quantity')));
    }

    public function getScrapProposedAttribute(): int
    {
        return (int) $this->submissions->sum('scrap_proposed');
    }
}
