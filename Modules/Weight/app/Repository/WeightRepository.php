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
        $filters = request()->validate([
            'weight_unit_id' => 'nullable|integer|exists:weight_units,id',
            'sort' => 'sometimes|in:id,title,weight_value,unit_amount,created_at,updated_at',
            'order' => 'sometimes|in:asc,desc',
            'search' => 'nullable|string|max:191',
        ]);

        return Weight::with('unit')
            ->when($filters['weight_unit_id'] ?? null, fn ($query, $unit) => $query->where('weight_unit_id', $unit))
            ->when($filters['search'] ?? null, fn ($query, $text) => $query->where('title', 'like', '%'.$text.'%'))
            ->orderBy($filters['sort'] ?? 'updated_at', $filters['order'] ?? 'desc')
            ->orderByDesc('id')
            ->paginate(\App\Support\PanelList::limit())->withQueryString();
    }

    public function store($request)
    {
        if ($request->filled('unit_amount')) {
            return $this->resolveAmount($request->weight_unit_id, $request->unit_amount, $request->unit_name);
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
        if ($request->filled('unit_amount')) {
            $this->resolveAmount($request->weight_unit_id, $request->unit_amount, $request->unit_name, $weight);

            return;
        }

        $weight->update([
            'title' => $request->title ? $request->title : $weight->title,
            'weight_value' => $request->weight_value ? $request->weight_value : $weight->weight_value,
            ...($request->filled('weight_value') ? ['weight_unit_id' => WeightUnit::where('name', 'کیلوگرم')->value('id'),
                'unit_amount' => $request->weight_value] : []),
        ]);
    }

    public function resolveAmount(?int $unitId, string|int|float $amount, ?string $unitName = null, ?Weight $weight = null): Weight
    {
        return DB::transaction(function () use ($unitId, $amount, $unitName, $weight) {
            if ($unitName !== null) {
                $unitId = WeightUnit::firstOrCreate(['name' => trim($unitName)])->id;
            }
            $unit = WeightUnit::lockForUpdate()->findOrFail($unitId);
            $attributes = $this->weightAttributes($unit, $amount);
            $matching = Weight::where('weight_unit_id', $unit->id)->where('unit_amount', $amount)
                ->when($weight, fn ($query) => $query->whereKeyNot($weight->id))
                ->orderBy('id')->lockForUpdate()->first();

            if (! $weight) {
                return $matching ?? Weight::create($attributes);
            }

            abort_if($matching, 409, 'این مقدار برای واحد انتخاب‌شده قبلاً ثبت شده است.');
            $weight->update($attributes);

            return $weight;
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
