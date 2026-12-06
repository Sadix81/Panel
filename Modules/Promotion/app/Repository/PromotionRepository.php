<?php

namespace Modules\Promotion\Repository;

use Carbon\CarbonImmutable;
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
                'amount' => $request->amount ?? 0]);
            if ($request->has('start_date')) {
                $campaign->starts_at = $request->start_date ? CarbonImmutable::parse($request->start_date, 'Asia/Tehran')->utc() : null;
            }
            if ($request->has('end_date')) {
                $end = $request->end_date ? CarbonImmutable::parse($request->end_date, 'Asia/Tehran') : null;
                $campaign->ends_at = ($end && strlen($request->end_date) === 10 ? $end->addDay() : $end)?->utc();
            }
            if ($campaign->starts_at && $campaign->ends_at && $campaign->starts_at >= $campaign->ends_at) {
                throw ValidationException::withMessages(['end_date' => 'تاریخ و ساعت پایان باید بعد از تاریخ و ساعت شروع باشد.']);
            }
            $campaign->save();
        });
    }
}
