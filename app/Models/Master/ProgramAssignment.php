<?php

namespace App\Models\Master;

use Illuminate\Database\Eloquent\Model;

class ProgramAssignment extends Model
{
    protected $table = 'program_assignments';

    protected $guarded = [];

    protected $casts = [
        'assigned_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    public function program()
    {
        return $this->belongsTo(Campaign::class, 'program_id');
    }

    public function volunteer()
    {
        return $this->belongsTo(Volunteer::class, 'volunteer_id');
    }
}
