<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivityField extends Model
{
    protected $fillable = [
        'activity_id',
        'label',
        'type',
        'default_value',
        'required',
        'price_modifier',
    ];

    public function activity()
    {
        return $this->belongsTo(Activity::class);
    }

    public function options()
    {
        return $this->hasMany(ActivityFieldOption::class)->orderBy('id');
    }

    public function voterAnswers()
    {
        return $this->hasMany(VoterActivityField::class);
    }
}
