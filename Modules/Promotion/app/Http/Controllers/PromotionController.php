<?php

namespace Modules\Promotion\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Promotion\Http\Requests\DiscountallProductRequest;
use Modules\Promotion\Models\Promotion;
use Modules\Promotion\Repository\PromotionRepository;

class PromotionController extends Controller
{
    private $promotionRepo;

    public function __construct(PromotionRepository $promotionRepo)
    {
        $this->promotionRepo = $promotionRepo;
    }

    public function show(): array
    {
        $campaign = Promotion::first();
        $start = $campaign?->starts_at?->copy()->timezone('Asia/Tehran');
        $end = $campaign?->ends_at?->copy()->timezone('Asia/Tehran');

        return [
            'status' => (bool) $campaign?->status,
            'active' => Promotion::active()->exists(),
            'type' => $campaign?->type ?? 'fixed', 'amount' => $campaign?->amount ?? 0,
            'start_date_iso' => $start?->toDateString(),
            'end_date_iso' => ($end?->isStartOfDay() ? $end->copy()->subDay() : $end)?->toDateString(),
            'start_datetime_local' => $start?->format('Y-m-d H:i'),
            'end_datetime_local' => $end?->format('Y-m-d H:i'),
        ];
    }

    public function allprductsdiscount(DiscountallProductRequest $request)
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json(['message' => __('messages.user.Inaccessibility')], 401);
        }

        if ($request->boolean('status') && $request->type === 'percentage' && $request->amount >= 100) {
            throw \Illuminate\Validation\ValidationException::withMessages(['amount' => 'درصد تخفیف باید کمتر از صد باشد.']);
        }
        $error = $this->promotionRepo->allprductsdiscount($request);
        if ($error === null) {
            return response()->json(['message' => 'تخفیف کلی ذخیره شد.', ...$this->show()], 200);
        }

        return response()->json(['message' => __('messages.discountAllProducts.update.failed')], 500);
    }
}
