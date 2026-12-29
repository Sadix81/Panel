<?php

namespace Modules\Payment\Services;

/** A final rejection confirmed by the bank, with a unique payment attempt reference. */
final readonly class VerifiedPaymentFailure
{
    public function __construct(public string $orderNumber, public string $reference, public int $rials) {}
}
