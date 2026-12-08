<?php

namespace App\Models\Master;

use Illuminate\Database\Eloquent\Model;

class ProgramActivityReportItem extends Model
{
    public const UPDATED_AT = null;
    protected $table = 'program_activity_report_items';
    protected $guarded = [];

    public function report()
    {
        return $this->belongsTo(ProgramActivityReport::class, 'report_id');
    }

    public function analysis()
    {
        return $this->hasOne(ProgramActivityReportReceiptAnalysis::class, 'report_item_id');
    }
}
