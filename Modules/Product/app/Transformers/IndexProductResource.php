<?php

namespace Modules\Product\Transformers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class IndexProductResource extends JsonResource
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
            'status' => $this->status,
            'price' => json_decode($this->properties->pluck('price')->unique()->values()->toJson()),
            'quantity' => $this->properties->pluck('quantity')->unique()->values(),
            'type' => $this->properties->pluck('type')->unique()->values(),
            'amount' => $this->properties->pluck('amount')->unique()->values(),
            'discounted_price' => $campaign ? $variants->pluck('payable_price')->unique()->values() : $this->properties->pluck('discounted_price')->unique()->values(),
        ];
    }
}
