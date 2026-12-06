<?php

namespace Modules\Promotion\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Property\Models\Property;

class Promotion extends Model
{
    use HasFactory;

    protected $fillable = [
        'status',
        'type',
        'amount',
        'starts_at',
        'ends_at',
    ];

    protected $casts = ['status' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];

    public function scopeScheduled($query)
    {
        return $query->where('status', true)->where(fn ($period) => $period->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    public function scopeActive($query)
    {
        return $query->scheduled()->where(fn ($period) => $period->whereNull('starts_at')->orWhere('starts_at', '<=', now()));
    }

    public function properties()
    {
        return $this->belongsToMany(Property::class);
    }
}
