<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivityFieldOption extends Model
{
    protected $fillable = [
        'activity_field_id',
        'label',
        'price_modifier',
    ];

    protected $casts = [
        'price_modifier' => 'float',
    ];

    public function field()
    {
        return $this->belongsTo(ActivityField::class, 'activity_field_id');
    }
}
