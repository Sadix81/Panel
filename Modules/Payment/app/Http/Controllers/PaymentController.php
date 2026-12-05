<?php

namespace Modules\Payment\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Order\Models\Order;
use Modules\Order\Services\OrderService;
use Modules\Payment\Services\PaymentVerifier;

class PaymentController
{
    public function verify(Request $request, Order $order, OrderService $service)
    {
        abort_unless(app()->bound(PaymentVerifier::class), 503, 'درگاه پرداخت هنوز متصل نشده است.');
        $data = $request->validate(['provider_token' => 'required|string|max:255']);
        $receipt = app(PaymentVerifier::class)->verify($order, $data['provider_token']);
        $result = $service->settle($order, $receipt);
        $outcome = $result->receipts()->where('reference', $receipt->reference)->value('outcome');

        return response()->json(['number' => $result->number, 'status' => $result->status, 'payment_outcome' => $outcome], $outcome === 'paid' ? 200 : 409);
    }
}
