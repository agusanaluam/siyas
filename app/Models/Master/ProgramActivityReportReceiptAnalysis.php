<?php

namespace App\Models\Master;

use Illuminate\Database\Eloquent\Model;

class ProgramActivityReportReceiptAnalysis extends Model
{
    protected $table = 'program_activity_report_receipt_analyses';
    protected $guarded = [];
    protected $casts = [
        'extracted_amount' => 'decimal:2',
        'verified_amount' => 'decimal:2',
        'extracted_date' => 'date:Y-m-d',
        'verified_date' => 'date:Y-m-d',
        'verified_at' => 'datetime',
        'verification_status' => 'string',
        'confidence' => 'decimal:4',
        'processing_started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function item()
    {
        return $this->belongsTo(ProgramActivityReportItem::class, 'report_item_id');
    }
}
