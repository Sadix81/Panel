<?php

namespace Modules\Payment\Services;

use Modules\Order\Models\Order;

interface PaymentVerifier
{
    /**
     * Verify with the provider server-to-server, including merchant, order number,
     * amount in IRR and final payment status. Return only a verified captured receipt.
     */
    public function verify(Order $order, string $providerToken): VerifiedPayment;
}
