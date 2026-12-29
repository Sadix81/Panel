<?php

namespace Modules\Product\Models;

use Illuminate\Database\Eloquent\Model;

class StorefrontSetting extends Model
{
    public $timestamps = false;

    protected $casts = [
        'latest' => 'array',
        'bestsellers' => 'array',
        'categories' => 'array',
        'categories_days' => 'integer',
        'bestsellers_days' => 'integer',
        'offers' => 'array',
        'deadline' => 'integer',
        'starts' => 'integer',
        'footer' => 'array',
    ];

    public static function current(): self
    {
        return self::findOrFail(1);
    }

    public function offersActive(): bool
    {
        $time = now()->timestamp;

        return ($this->starts ?? 0) <= $time && $this->deadline > $time && ! empty($this->offers);
    }
}
