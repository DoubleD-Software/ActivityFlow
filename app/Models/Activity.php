<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Activity extends Model
{
    protected $fillable = [
        'name',
        'description',
        'terms',
        'template_description',
        'template_terms',
        'base_price',
        'operating_cost',
        'max_participants',
        'info_file'
    ];

    public function voters()
    {
        return $this->hasMany(Voter::class);
    }

    public function fields()
    {
        return $this->hasMany(ActivityField::class);
    }
}
