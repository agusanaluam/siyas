<?php

namespace App\Models\Master;

use Illuminate\Database\Eloquent\Model;

class ProgramActivityReport extends Model
{
    protected $table = 'program_activity_reports';
    protected $guarded = [];

    protected $casts = [
        'report_type' => 'string',
        'status' => 'string',
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'approved_at' => 'datetime',
    ];

    public function reviews()
    {
        return $this->hasMany(ProgramActivityReportReview::class, 'report_id');
    }

    public function program()
    {
        return $this->belongsTo(Campaign::class, 'program_id');
    }

    public function volunteer()
    {
        return $this->belongsTo(Volunteer::class, 'volunteer_id');
    }

    public function items()
    {
        return $this->hasMany(ProgramActivityReportItem::class, 'report_id');
    }
}
