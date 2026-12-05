<?php

namespace Modules\Promotion\Repository;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Promotion\Models\Promotion;
use Modules\Property\Models\Property;

class PromotionRepository implements PromotionRepositoryInterface
{
    public function allprductsdiscount($request)
    {
        DB::transaction(function () use ($request) {
            $campaign = Promotion::lockForUpdate()->first() ?? new Promotion;
            if ($request->boolean('status') && $request->type === 'fixed' &&
                Property::where('active', true)->where('price', '<=', $request->amount)->exists()) {
                throw ValidationException::withMessages(['amount' => 'مبلغ تخفیف باید از قیمت هر تنوع کمتر باشد.']);
            }
            $campaign->fill(['status' => $request->boolean('status'), 'type' => $request->type ?? 'fixed',
                'amount' => $request->amount ?? 0])->save();
        });
    }
}
