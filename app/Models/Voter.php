<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Voter extends Model
{
    protected $fillable = [
        'code',
        'activity_id',
        'voted_at',
        'paid_at',
        'amount_paid',
    ];

    public function activity()
    {
        return $this->belongsTo(Activity::class);
    }

    public function priorities()
    {
        return $this->hasMany(VoterPriority::class);
    }
}
