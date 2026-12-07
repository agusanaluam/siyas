<?php

namespace App\Models\Master;

use Illuminate\Database\Eloquent\Model;

class ProgramActivityReportReceiptCleanup extends Model
{
    protected $table = 'program_activity_report_receipt_cleanups';
    protected $guarded = [];

    protected $casts = [
        'processing_started_at' => 'datetime',
        'processed_at' => 'datetime',
    ];
}
