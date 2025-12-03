<?php

namespace App\Models;

use App\Enums\ActivityFieldType;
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

    public function fields()
    {
        return $this->hasMany(VoterActivityField::class, 'priority_id');
    }

    public function calculatePrice(): float
    {
        $basePrice = $this->activity->base_price;
        $fields = $this->fields()->with('field')->get();
        $modifierSum = $fields
            ->filter(function ($field) {
                return $field->field
                    && $field->field->type === ActivityFieldType::Select->value;
            })
            ->map(function ($field) {
                $data = is_array($field->value)
                    ? $field->value
                    : json_decode($field->value ?? '{}', true);
                return $data['price_modifier'] ?? 0;
            })->sum();
        return $basePrice + $modifierSum;
    }
}
