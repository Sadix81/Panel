<?php

namespace Modules\Weight\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Weight\Http\Requests\CreateWeightRequest;
use Modules\Weight\Http\Requests\UpdateWeightRequest;
use Modules\Weight\Models\Weight;
use Modules\Weight\Models\WeightUnit;
use Illuminate\Http\Request;
use Modules\Weight\Repository\WeightRepository;
use Modules\Weight\Transformers\IndexWeightResource;
use Modules\Weight\Transformers\ShowWeightResource;

class WeightController extends Controller
{
    private $weightRepo;

    public function __construct(WeightRepository $weightRepo)
    {
        $this->weightRepo = $weightRepo;
    }

    public function index()
    {

        $user = Auth::id();

        if (! $user) {
            return response()->json(['message' => __('messages.user.Inaccessibility')], 401);
        }

        return IndexWeightResource::collection($this->weightRepo->index());
    }

    public function store(CreateWeightRequest $request)
    {
        $user = Auth::id();

        if (! $user) {
            return response()->json(['message' => __('messages.user.Inaccessibility')], 401);
        }

        $weight = $this->weightRepo->store($request);

        return response()->json(['message' => 'وزن ایجاد شد.', 'data' => [
            'id' => $weight->id, 'label' => $weight->title, 'weight_unit_id' => $weight->weight_unit_id,
            'unit_name' => $weight->unit?->name, 'unit_amount' => $weight->unit_amount,
        ]], 201);
    }

    public function units()
    {
        return WeightUnit::orderBy('id')->get(['id', 'name', 'kilograms']);
    }

    public function createUnit(Request $request)
    {
        $fields = $request->validate(['name' => 'required|string|max:40|unique:weight_units', 'kilograms' => 'nullable|numeric|gt:0|max:1000|decimal:0,9']);

        return response()->json(['data' => WeightUnit::create($fields)], 201);
    }

    public function show(Weight $weight)
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json(['message' => __('messages.user.Inaccessibility')], 401);
        }

        return new ShowWeightResource($weight->load('unit'));

    }

    public function update(Weight $weight, UpdateWeightRequest $request)
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json(['message' => __('messages.user.Inaccessibility')], 401);
        }

        $error = $this->weightRepo->update($weight, $request);
        if ($error === null) {
            return response()->json([
                'message' => __('messages.weight.update.success', ['title' => $weight->title]),
                'data' => new ShowWeightResource($weight->load('unit')),
            ]);
        }

        return response()->json(['message' => __('messages.weight.update.failed', ['title' => $weight->title])], 500);
    }

    public function destroy($weight)
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json(['message' => __('messages.user.Inaccessibility')], 401);
        }

        $error = $this->weightRepo->delete($weight);
        if ($error === null) {
            return response()->json(['message' => __('messages.weight.delete.success')], 200);
        }

        return response()->json(['message' => __('messages.weight.delete.failed')], 500);
    }
}
