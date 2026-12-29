<?php

namespace Modules\Brand\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Brand\Models\Brand;

class BrandController
{
    public function index(Request $request)
    {
        $values = $request->validate(['limit' => 'sometimes|integer|between:1,100']);

        return Brand::withCount('products')->latest('id')->paginate($values['limit'] ?? 20);
    }

    private function fields(Request $request, ?Brand $brand = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('brands')->ignore($brand)],
        ], ['name.required' => 'نام برند را وارد کنید.', 'name.unique' => 'این برند قبلاً ثبت شده است.',
            'name.max' => 'نام برند حداکثر ۱۰۰ نویسه است.']);
    }

    public function store(Request $request)
    {
        return response()->json(Brand::create($this->fields($request)), 201);
    }

    public function update(Request $request, Brand $brand): Brand
    {
        $brand->update($this->fields($request, $brand));

        return $brand;
    }

    public function destroy(Brand $brand): array
    {
        DB::transaction(function () use ($brand) {
            $locked = Brand::lockForUpdate()->findOrFail($brand->id);
            if ($locked->products()->withTrashed()->exists()) {
                throw ValidationException::withMessages(['brand' => 'این برند به محصول متصل است و قابل حذف نیست.']);
            }
            $locked->delete();
        });

        return ['message' => 'برند حذف شد.'];
    }
}
