<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Activity extends Model
{
    protected $fillable = [
        'name',
        'description',
        'terms',
        'base_price',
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
