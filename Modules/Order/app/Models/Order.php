<?php

namespace Modules\Order\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Payment\Models\PaymentReceipt;

class Order extends Model
{
    protected $guarded = [];

    protected $hidden = ['request_key'];

    protected $casts = ['buyer' => 'array', 'seller' => 'array', 'coupon' => 'array', 'paid_at' => 'datetime'];

    public function lines()
    {
        return $this->hasMany(OrderLine::class);
    }

    public function receipts()
    {
        return $this->hasMany(PaymentReceipt::class);
    }
}
