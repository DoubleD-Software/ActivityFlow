<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Voter extends Model
{
    protected $fillable = [
        'code',
        'priority_id',
        'voted_at',
        'paid_at',
        'consent_received_at',
        'amount_paid',
    ];

    public function priorities()
    {
        return $this->hasMany(VoterPriority::class);
    }

    public function finalPriority()
    {
        return $this->belongsTo(VoterPriority::class, 'priority_id');
    }
}
