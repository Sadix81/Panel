<?php

namespace Modules\Promotion\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Promotion\Http\Requests\DiscountallProductRequest;
use Modules\Promotion\Repository\PromotionRepository;

class PromotionController extends Controller
{
    private $promotionRepo;

    public function __construct(PromotionRepository $promotionRepo)
    {
        $this->promotionRepo = $promotionRepo;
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
            return response()->json(['message' => __('messages.discountAllProducts.update.success')], 200);
        }

        return response()->json(['message' => __('messages.discountAllProducts.update.failed')], 500);
    }
}
