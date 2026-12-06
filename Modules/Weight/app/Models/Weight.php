<?php

namespace Modules\Weight\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Property\Models\Property;

// use Modules\Weight\Database\Factories\WeightFactory;

class Weight extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'title',
        'weight_value',
        'weight_unit_id',
        'unit_amount',
    ];

    public function unit()
    {
        return $this->belongsTo(WeightUnit::class, 'weight_unit_id');
    }

    public function property()
    {
        return $this->hasMany(Property::class);
    }
}
