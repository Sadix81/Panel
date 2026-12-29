<?php

namespace Modules\Brand\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Product\Models\Product;

class Brand extends Model
{
    protected $fillable = ['name'];

    public function products()
    {
        return $this->belongsToMany(Product::class);
    }
}
