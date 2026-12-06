<?php

namespace Modules\Product\Http\Requests;

use Modules\Product\Services\Pricing;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateProductrequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $variants = $this->input('variants');

        if (is_string($variants) && ! $this->isJson()) {
            $decoded = json_decode($variants, true);

            if (is_array($decoded)) {
                $this->merge(['variants' => $decoded]);
            }
        }
    }

    public function rules(): array
    {
        $editing = $this->route('product') !== null;
        $required = $editing ? 'sometimes' : 'required';
        $price = ['integer', 'between:1,'.Pricing::MAX_PRICE];
        $qty = ['integer', 'between:0,1000000'];
        $rules = [
            'name' => [$required, 'string', 'max:191'],
            'code' => ['nullable', 'string', 'max:191', Rule::unique('products')->ignore($this->route('product'))],
            'description' => ['nullable', 'string', 'max:191'], 'status' => [$required, 'boolean'],
            'category_id' => [$required, 'array', 'min:1', 'max:50'], 'category_id.*' => 'integer|distinct|exists:categories,id',
            'price' => [$editing ? 'sometimes' : 'required_without:variants', ...$price],
            'quantity' => [$editing ? 'sometimes' : 'required_without:variants', ...$qty],
            'variants' => ['sometimes', 'array', 'list', 'min:1', 'max:500'],
            'variants.*' => 'array:id,price,quantity,color_id,size_id,material_id,weight_id,type,amount',
            'variants.*.id' => [$editing ? 'nullable' : 'prohibited', 'integer', 'distinct'],
            'variants.*.price' => ['required', ...$price], 'variants.*.quantity' => ['required', ...$qty],
            'thumbnail' => 'nullable|image|mimes:jpeg,jpg,png|max:2048|dimensions:max_width=4096,max_height=4096',
            'image_url' => 'nullable|array|max:4',
            'image_url.*' => 'image|mimes:jpeg,jpg,png|max:2048|dimensions:max_width=4096,max_height=4096',
        ];
        foreach (['', 'variants.*.'] as $prefix) {
            $rules[$prefix.'type'] = 'nullable|in:fixed,percentage';
            $rules[$prefix.'amount'] = ['required_with:'.$prefix.'type', 'nullable', 'numeric', 'gt:0', 'decimal:0,2', 'max:'.Pricing::MAX_PRICE];
        }
        foreach (['color', 'size', 'material', 'weight'] as $axis) {
            $rules[$axis.'_id'] = 'sometimes|nullable|array|max:500';
            $rules[$axis.'_id.*'] = "integer|distinct|exists:{$axis}s,id";
            $rules['variants.*.'.$axis.'_id'] = "nullable|integer|exists:{$axis}s,id";
        }

        return $rules;
    }
}
