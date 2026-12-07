<?php

namespace App\Models\Master;

use Illuminate\Database\Eloquent\Model;

class ProgramLifecycleState extends Model
{
    protected $table = 'program_lifecycle_states';
    protected $guarded = [];

    public function program()
    {
        return $this->belongsTo(Campaign::class, 'program_id');
    }

    public function transitions()
    {
        return $this->hasMany(ProgramLifecycleTransition::class, 'program_id', 'program_id');
    }
}
