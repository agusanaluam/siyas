<?php

namespace App\Models\Master;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ProgramLifecycleTransition extends Model
{
    protected $table = 'program_lifecycle_transitions';
    protected $guarded = [];

    public function program()
    {
        return $this->belongsTo(Campaign::class, 'program_id');
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
