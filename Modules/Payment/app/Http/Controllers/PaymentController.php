<?php

namespace Modules\Payment\Http\Controllers;

use App\Support\PanelList;
use Illuminate\Http\Request;
use Modules\Order\Models\Order;
use Modules\Order\Services\OrderService;
use Modules\Payment\Models\PaymentReceipt;
use Modules\Payment\Services\PaymentVerifier;

class PaymentController
{
    public function index(Request $request): array
    {
        $filters = $request->validate([
            'status' => 'nullable|in:paid,failed,payment_review',
            'search' => 'nullable|string|max:150',
        ]);
        $query = PaymentReceipt::query()->join('orders', 'orders.id', '=', 'payment_receipts.order_id')
            ->when($filters['search'] ?? null, fn ($q, $text) => $q->where(fn ($match) => $match
                ->where('payment_receipts.reference', 'like', '%'.$text.'%')->orWhere('orders.number', 'like', '%'.$text.'%')))
            ->when($filters['status'] ?? null, fn ($q, $status) => $status === 'payment_review'
                ? $q->whereNotIn('outcome', ['paid', 'failed']) : $q->where('outcome', $status));
        PanelList::dates($query, $request, 'payment_receipts.created_at');

        $totals = (clone $query)->toBase()->selectRaw("
            COUNT(CASE WHEN outcome = 'paid' THEN 1 END) AS paid,
            COUNT(CASE WHEN outcome = 'failed' THEN 1 END) AS failed,
            COUNT(CASE WHEN outcome NOT IN ('paid', 'failed') THEN 1 END) AS review,
            COALESCE(SUM(CASE WHEN outcome = 'paid' THEN amount ELSE 0 END), 0) AS paid_rials,
            COALESCE(SUM(CASE WHEN outcome = 'failed' THEN amount ELSE 0 END), 0) AS failed_rials,
            COALESCE(SUM(CASE WHEN outcome NOT IN ('paid', 'failed') THEN amount ELSE 0 END), 0) AS review_rials
        ")->first();
        $payments = $query->select('payment_receipts.*', 'orders.number as order_number',
            'orders.status as order_status', 'orders.total as order_total', 'orders.invoice_number',
            'orders.buyer->username as username', 'orders.buyer->lastname as lastname')
            ->latest('payment_receipts.created_at')->orderByDesc('payment_receipts.id')
            ->paginate(PanelList::limit($request))->withQueryString();

        return [
            'paid' => (int) $totals->paid, 'failed' => (int) $totals->failed, 'review' => (int) $totals->review,
            'paid_rials' => (string) $totals->paid_rials, 'failed_rials' => (string) $totals->failed_rials,
            'review_rials' => (string) $totals->review_rials,
            'gateway_configured' => app()->bound(PaymentVerifier::class), 'payments' => $payments,
        ];
    }

    public function verify(Request $request, Order $order, OrderService $service)
    {
        abort_unless(app()->bound(PaymentVerifier::class), 503, 'درگاه پرداخت هنوز متصل نشده است.');
        $data = $request->validate(['provider_token' => 'required|string|max:255']);
        $receipt = app(PaymentVerifier::class)->verify($order, $data['provider_token']);
        $result = $service->settle($order, $receipt);
        $outcome = $result->receipts()->where('reference', $receipt->reference)->value('outcome');
        $paid = $outcome === 'paid';

        $status = match ($outcome) {
            'paid' => 200,
            'failed' => 402,
            default => 409,
        };

        return response()->json(['number' => $result->number, 'status' => $result->status, 'payment_outcome' => $outcome,
            'invoice_number' => $paid ? $result->invoice_number : null,
            'invoice_number_display' => $paid ? $result->invoice_number_display : null], $status);
    }
}
