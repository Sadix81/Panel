<?php

namespace Modules\Slider\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

// use Modules\Slider\Database\Factories\SliderFactory;

class Slider extends Model
{
    use HasFactory;

    protected $fillable = [
        'slider_image_url',
        'slider_image_type',
        'slider_image_size',
    ];

    public function scopeOnHomepage($query)
    {
        return $query->whereBetween('homepage_position', [1, 4])->whereNotNull('slider_image_url')->orderBy('homepage_position');
    }
}
