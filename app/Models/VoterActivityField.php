<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VoterActivityField extends Model
{
    protected $fillable = [
        'voter_id',
        'activity_field_id',
        'value',
        'price_modifier',
    ];

    public function field()
    {
        return $this->belongsTo(ActivityField::class, 'activity_field_id');
    }

    public function voter()
    {
        return $this->belongsTo(Voter::class);
    }
}
