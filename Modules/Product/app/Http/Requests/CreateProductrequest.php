<?php

namespace Modules\Product\Http\Requests;

use Modules\Product\Services\Pricing;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateProductrequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['variants', 'category_id', 'new_categories', 'brand_ids', 'new_brands'] as $field) {
            if (is_string($this->input($field)) && ! $this->isJson()) {
                $decoded = json_decode($this->input($field), true);
                if (is_array($decoded)) {
                    $this->merge([$field => $decoded]);
                }
            }
        }

        if ($this->has('price')) {
            $this->merge(['price' => $this->normalizePrice($this->input('price'))]);
        }

        if (is_array($variants = $this->input('variants'))) {
            $this->merge(['variants' => array_map(function ($row) {
                if (is_array($row) && array_key_exists('price', $row)) {
                    $row['price'] = $this->normalizePrice($row['price']);
                }

                return $row;
            }, $variants)]);
        }
    }

    private function normalizePrice(mixed $price): mixed
    {
        if (! is_string($price)) {
            return $price;
        }

        $value = strtr(trim($price), array_combine(
            preg_split('//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY),
            str_split('01234567890123456789'),
        ) + ['٬' => ',', '٫' => '.']);

        return preg_match('/^(?:\d+|\d{1,3}(?:,\d{3})+)(?:\.0+)?$/D', $value)
            ? (ltrim(str_replace(',', '', explode('.', $value, 2)[0]), '0') ?: '0')
            : $price;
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
            'brand_ids' => 'sometimes|array|list|max:50',
            'brand_ids.*' => 'integer|distinct|exists:brands,id',
            'new_brands' => 'sometimes|array|list|max:50',
            'new_brands.*' => 'required|string|max:100',
            'category_id' => ['sometimes', 'array', 'max:50'], 'category_id.*' => 'integer|exists:categories,id',
            'new_categories' => 'sometimes|array|list|max:50',
            'new_categories.*' => 'array:name,parent_name,parent_id',
            'new_categories.*.name' => 'required|string|max:50',
            'new_categories.*.parent_id' => 'nullable|integer|exists:categories,id|prohibits:new_categories.*.parent_name',
            'new_categories.*.parent_name' => 'nullable|string|max:50',
            'price' => [$editing ? 'sometimes' : 'required_without:variants', ...$price],
            'quantity' => [$editing ? 'sometimes' : 'required_without:variants', ...$qty],
            'variants' => ['sometimes', 'array', 'list', 'min:1', 'max:500'],
            'variants.*' => 'array:id,price,quantity,color_id,color_name,color_code,size_id,size_name,material_id,material_name,weight_id,weight_unit_id,weight_unit_name,weight_amount,type,amount',
            'variants.*.id' => [$editing ? 'nullable' : 'prohibited', 'integer', 'distinct'],
            'variants.*.price' => ['required', ...$price], 'variants.*.quantity' => ['required', ...$qty],
            'variants.*.color_name' => 'nullable|string|max:50|prohibits:variants.*.color_id',
            'variants.*.color_code' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/D'],
            'variants.*.size_name' => 'nullable|string|max:20|prohibits:variants.*.size_id',
            'variants.*.material_name' => 'nullable|string|max:191|prohibits:variants.*.material_id',
            'variants.*.weight_unit_id' => 'nullable|integer|exists:weight_units,id|prohibits:variants.*.weight_id',
            'variants.*.weight_unit_name' => 'nullable|string|max:40|prohibits:variants.*.weight_unit_id,variants.*.weight_id',
            'variants.*.weight_amount' => 'nullable|required_with:variants.*.weight_unit_id,variants.*.weight_unit_name|numeric|gt:0|max:100000000|decimal:0,6',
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
