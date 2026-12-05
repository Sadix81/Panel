<?php

namespace Modules\Product\Listeners;

use Modules\Order\Events\OrderPaid;
use Modules\Product\Jobs\RefreshProductStock;

class RefreshPurchasedProducts
{
    public function handle(OrderPaid $event): void
    {
        RefreshProductStock::dispatch($event->productIds);
    }
}
