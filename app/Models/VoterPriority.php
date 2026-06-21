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
        'fallback',
    ];

    protected $casts = [
        'fallback' => 'bool',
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
        $basePrice = (float) ($this->activity->base_price ?? 0);
        $fields = $this->fields()->with('field.options')->get();
        $modifierSum = $fields
            ->filter(function ($field) {
                return $field->field
                    && $field->field->type === ActivityFieldType::Select->value;
            })
            ->map(function ($field) {
                $optionId = (int) $field->value;
                if (!$optionId) {
                    return 0;
                }
                return (float) ($field->field->options->firstWhere('id', $optionId)?->price_modifier ?? 0);
            })->sum();
        return $basePrice + $modifierSum;
    }
}
