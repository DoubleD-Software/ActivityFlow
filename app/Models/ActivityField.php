<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivityField extends Model
{
    protected $fillable = [
        'activity_id',
        'label',
        'type',
        'options',
        'is_required',
    ];

    protected $casts = [
        'options' => 'array',
    ];

    public function activity()
    {
        return $this->belongsTo(Activity::class);
    }

    public function voterAnswers()
    {
        return $this->hasMany(VoterActivityField::class);
    }
}
