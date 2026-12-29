<?php

namespace Modules\Product\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Category\Models\Category;
use Modules\Comment\Models\Comment;
use Modules\Favorite\Models\Favorite;
use Modules\Image\Models\Image;
use Modules\Property\Models\Property;
use Modules\Rating\Models\Rate;

// use Modules\Product\Database\Factories\ProductFactory;

class Product extends Model
{
    use HasFactory, \Illuminate\Database\Eloquent\SoftDeletes;

    protected $casts = [
        'stock_quantity' => 'integer',
        'stock_refreshed_at' => 'datetime',
    ];

    protected $fillable = [
        'name',
        'code',
        'description',
        'status',
        'thumbnail',
    ];

    public function brands()
    {
        return $this->belongsToMany(\Modules\Brand\Models\Brand::class);
    }

    public function categories()
    {
        return $this->belongsToMany(Category::class);
    }

    public function properties()
    {
        return $this->hasMany(Property::class)->where('active', true);
    }

    public function scopeAvailable($query)
    {
        return $query->where('status', true)->whereHas('properties', fn ($variants) => $variants->where('quantity', '>', 0));
    }

    public function scopeUnavailable($query)
    {
        return $query->where(fn ($products) => $products->where('status', false)
            ->orWhereDoesntHave('properties', fn ($variants) => $variants->where('quantity', '>', 0)));
    }

    public function cartItems()
    {
        return $this->hasMany(\Modules\Cart\Models\CartItem::class);
    }

    public function comments()
    {
        return $this->hasMany(Comment::class);
    }

    public function images()
    {
        return $this->hasMany(Image::class);
    }

    public function favorite()
    {
        return $this->hasMany(Favorite::class);
    }

    public function rates()
    {
        return $this->hasMany(Rate::class);
    }
}
