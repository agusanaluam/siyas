<?php

namespace App\Models\Master;

use Illuminate\Database\Eloquent\Model;

class ProgramActivityReportReview extends Model
{
    protected $table = 'program_activity_report_reviews';
    protected $guarded = [];

    public function report()
    {
        return $this->belongsTo(ProgramActivityReport::class, 'report_id');
    }
}
