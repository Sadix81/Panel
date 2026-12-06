<?php

namespace Modules\Order\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Payment\Models\PaymentReceipt;

class Order extends Model
{
    protected $guarded = [];

    protected $hidden = ['request_key'];

    protected $casts = ['buyer' => 'array', 'seller' => 'array', 'coupon' => 'array',
        'paid_at' => 'datetime', 'invoice_number' => 'integer'];

    public function getInvoiceNumberDisplayAttribute(): ?string
    {
        $number = $this->invoice_number;

        return $number === null ? null : str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }

    public function lines()
    {
        return $this->hasMany(OrderLine::class);
    }

    public function receipts()
    {
        return $this->hasMany(PaymentReceipt::class);
    }
}
