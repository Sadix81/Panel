<?php

namespace Modules\Weight\Models;

use Illuminate\Database\Eloquent\Model;

class WeightUnit extends Model
{
    public $timestamps = false;

    protected $fillable = ['name', 'kilograms'];
}
