<?php

namespace Modules\Favorite\Transformers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class IndexFavoriteResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'product_id' => $this->product_id,
            'property_id' => $this->property_id,
            'product' => $this->whenLoaded('product', fn ($product) => [
                ...$product->only(['id', 'name']),
                'image' => app(\Modules\Product\Services\StorefrontCatalog::class)->image($product->thumbnail),
            ]),
            'variant' => $this->whenLoaded('property', fn ($property) => [
                'color' => $property->color?->name, 'size' => $property->size?->title,
                'material' => $property->material?->title, 'weight' => $property->weight?->title,
            ]),
        ];
    }
}
