<?php

namespace App\Models;

class QcInspection extends Record
{
    public function submission()
    {
        return $this->belongsTo(QcSubmission::class, 'qc_submission_id');
    }

    public function inspector()
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }
}
