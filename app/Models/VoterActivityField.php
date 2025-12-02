<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VoterActivityField extends Model
{
    protected $fillable = [
        'priority_id',
        'activity_field_id',
        'value',
    ];

    public function field()
    {
        return $this->belongsTo(ActivityField::class, 'activity_field_id');
    }

    public function priority()
    {
        return $this->belongsTo(VoterPriority::class);
    }
}
