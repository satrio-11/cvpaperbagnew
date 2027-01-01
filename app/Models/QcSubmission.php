<?php

namespace App\Models;

class QcSubmission extends Record
{
    protected $table = 'pengajuan_qc';

    public function stage()
    {
        return $this->belongsTo(Stage::class, 'stage_id');
    }

    public function submitter()
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function inspections()
    {
        return $this->hasMany(QcInspection::class, 'qc_submission_id');
    }

    public function reworks()
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function availableForRework(): int
    {
        return max(0, $this->failed - $this->scrapped - $this->scrap_proposed - $this->reworks->sum('quantity'));
    }
}
