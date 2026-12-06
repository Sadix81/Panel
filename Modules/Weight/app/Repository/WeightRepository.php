<?php

namespace Modules\Weight\Repository;

use Illuminate\Support\Facades\DB;
use Modules\Weight\Models\Weight;
use Modules\Weight\Models\WeightUnit;
use Modules\Property\Models\Property;

class WeightRepository implements WeightRepositoryInterface
{
    public function index()
    {
        $req = [
            'sort' => request()->has('sort') ? request('sort') : 'updated_at',
            'order' => request()->has('order') ? request('order') : 'desc',
            'limit' => request()->has('limit') ? request('limit') : '25',
            'search' => request()->has('search') ? request('search') : null,
        ];

        $weight = Weight::with('unit')->where(function ($query) use ($req) {
            if ($req['search']) {
                $query->where('title', 'like', '%'.$req['search'].'%');
            }
        })
            ->orderBy($req['sort'], $req['order'])
            ->paginate($req['limit']);

        return $weight;
    }

    public function store($request)
    {
        if ($request->filled('weight_unit_id')) {
            return $this->resolveAmount($request->weight_unit_id, $request->unit_amount);
        }

        return Weight::create([
            'title' => $request->title,
            'weight_value' => $request->weight_value,
            'weight_unit_id' => WeightUnit::where('name', 'کیلوگرم')->value('id'),
            'unit_amount' => $request->weight_value,
        ]);
    }

    public function update($weight, $request)
    {
        if ($request->filled('weight_unit_id')) {
            $attributes = $this->weightAttributes(WeightUnit::findOrFail($request->weight_unit_id), $request->unit_amount);
            abort_if(Weight::whereKeyNot($weight->id)->where('weight_unit_id', $attributes['weight_unit_id'])
                ->where('unit_amount', $attributes['unit_amount'])->exists(), 409, 'این مقدار برای واحد انتخاب‌شده قبلاً ثبت شده است.');
            $weight->update($attributes);

            return;
        }

        $weight->update([
            'title' => $request->title ? $request->title : $weight->title,
            'weight_value' => $request->weight_value ? $request->weight_value : $weight->weight_value,
            ...($request->filled('weight_value') ? ['weight_unit_id' => WeightUnit::where('name', 'کیلوگرم')->value('id'),
                'unit_amount' => $request->weight_value] : []),
        ]);
    }

    public function resolveAmount(int $unitId, string|int|float $amount): Weight
    {
        return DB::transaction(function () use ($unitId, $amount) {
            $unit = WeightUnit::lockForUpdate()->findOrFail($unitId);

            return Weight::orderBy('id')->firstOrCreate(
                ['weight_unit_id' => $unit->id, 'unit_amount' => $amount],
                $this->weightAttributes($unit, $amount),
            );
        }, 3);
    }

    private function weightAttributes(WeightUnit $unit, string|int|float $amount): array
    {
        return [
            'title' => rtrim(rtrim(number_format((float) $amount, 6, '.', ''), '0'), '.').' '.$unit->name,
            'weight_unit_id' => $unit->id,
            'unit_amount' => $amount,
            'weight_value' => $unit->kilograms === null ? null : (float) $amount * (float) $unit->kilograms,
        ];
    }

    public function delete($weight)
    {

        $weight = Weight::find($weight);

        if (! $weight) {
            return response()->json(['message' => __('messages.weight.not_found')], 404);
        }
        abort_if(Property::where('weight_id', $weight->id)->exists(), 409, 'این ویژگی به یک تنوع محصول متصل است.');
        $weight->delete();
    }
}
