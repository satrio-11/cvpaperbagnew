<?php

namespace App\Models;

class QcInspection extends Record
{
    protected $table = 'pemeriksaan_qc';

    public function submission()
    {
        return $this->belongsTo(QcSubmission::class, 'qc_submission_id');
    }

    public function inspector()
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }

    public function getCheckedQtyAttribute(): int
    {
        return (int) $this->passed + (int) $this->failed;
    }

    public function getPassRateAttribute(): float
    {
        $checked = $this->checked_qty;

        return $checked > 0 ? round(((int) $this->passed / $checked) * 100, 1) : 0.0;
    }

    public function getPassRateLabelAttribute(): string
    {
        return number_format($this->pass_rate, 1, ',', '.').'%';
    }

    public function getDocumentNumberAttribute(): string
    {
        if (! $this->exists) {
            return 'DRAF-QC (Pratinjau)';
        }

        return $this->number ?: ('QC-HIST-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT));
    }
}
