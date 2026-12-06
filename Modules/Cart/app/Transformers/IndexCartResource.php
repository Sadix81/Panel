<?php

namespace Modules\Cart\Transformers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class IndexCartResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [...$this->resource->only(['id','total_price','discounted_price','final_price','items','coupon','coupon_discount','after_item_discounts']),
            'notices' => $this->notices ?? [],
            'product_id' => array_column($this->items, 'product_id'), 'quantity' => array_column($this->items, 'quantity'),
            'cart_id' => [$this->id]];
    }
}
