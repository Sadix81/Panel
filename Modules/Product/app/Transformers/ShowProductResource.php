<?php

namespace Modules\Product\Transformers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShowProductResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        $campaign = \Modules\Promotion\Models\Promotion::active()->first();
        $variants = $this->properties->map(fn ($v) => [
            ...$v->only(['id','price','quantity','color_id','size_id','material_id','weight_id','type','amount']),
            'payable_price' => \Modules\Product\Services\Pricing::unit($v, $campaign),
        ]);
        return [
            'variants' => $variants,
            'stock_quantity' => (int) $variants->sum('quantity'),
            'in_stock' => (bool) $this->status && $variants->contains(fn ($variant) => $variant['quantity'] > 0),
            'stock_refreshed_at' => $this->stock_refreshed_at,
            'id' => $this->id,
            'has_open_cart_items' => $this->when($request->user('api')?->can('products.delete'), (bool) $this->has_open_cart_items),
            'name' => $this->name,
            'code' => $this->code,
            'thumbnail' => app(\Modules\Product\Services\StorefrontCatalog::class)->image($this->thumbnail),
            'description' => $this->description,
            'status' => $this->status,
            'brands' => $this->brands->map->only(['id', 'name'])->values(),
            'category_id' => $this->categories->map(function ($category) {
                return [
                    'id' => $category->id,
                    'name' => $category->name,
                    'parent_id' => $category->parent_id,
                ];
            })->unique('id')->values(), // حذف مقادیر تکراری بر اساس 'id'
            'price' => json_decode($this->properties->pluck('price')->unique()->values()->toJson()),
            'quantity' => $this->properties->pluck('quantity')->unique()->values(),
            'color' => $this->properties->pluck('color')->unique()->values(),
            'size' => $this->properties->pluck('size')->unique()->values(),
            'material' => $this->properties->pluck('material')->unique()->values(),
            'weight' => $this->properties->pluck('weight')->unique()->values(),
            'images' => $this->images->map(function ($image) {
                return [
                    'image_url' => app(\Modules\Product\Services\StorefrontCatalog::class)->image($image->image_url),
                    'image_type' => $image->image_type,
                    'image_size' => $image->image_size,
                ];
            })->unique()->values(),
            'type' => $this->properties->pluck('type')->unique()->values(),
            'amount' => $this->properties->pluck('amount')->unique()->values(),
            'discounted_price' => $campaign ? $variants->pluck('payable_price')->unique()->values() : $this->properties->pluck('discounted_price')->unique()->values(),
            // 'quantity' => $this->properties->pluck('quantity')->unique()->values(), //تعداد کمتر از شیش تا رو نشون بده روی بنر
        ];
    }
}
