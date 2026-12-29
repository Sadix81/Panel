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

    public function purchaseDay(): \Carbon\CarbonImmutable
    {
        return $this->created_at->toImmutable()->setTimezone('Asia/Tehran')->startOfDay();
    }

    public function samePurchaseDay()
    {
        $day = $this->purchaseDay();

        return self::where('user_id', $this->user_id)
            ->where('created_at', '>=', $day->utc())
            ->where('created_at', '<', $day->addDay()->utc())
            ->latest('created_at')->latest('id');
    }
}
