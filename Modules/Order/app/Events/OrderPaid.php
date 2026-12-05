<?php

namespace Modules\Order\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class OrderPaid implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /** @param list<int> $productIds */
    public function __construct(public readonly array $productIds) {}
}
