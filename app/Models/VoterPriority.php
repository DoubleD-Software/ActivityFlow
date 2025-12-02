<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VoterPriority extends Model
{
    protected $fillable = [
        'voter_id',
        'activity_id',
        'priority',
    ];

    public function voter()
    {
        return $this->belongsTo(Voter::class);
    }

    public function activity()
    {
        return $this->belongsTo(Activity::class);
    }

    public function voterActivityFields()
    {
        return $this->hasMany(VoterActivityField::class);
    }
}
