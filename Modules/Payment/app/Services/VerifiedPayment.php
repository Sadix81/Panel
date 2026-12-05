<?php

namespace Modules\Payment\Services;

final readonly class VerifiedPayment
{
    public function __construct(public string $orderNumber, public string $reference, public int $rials) {}
}
