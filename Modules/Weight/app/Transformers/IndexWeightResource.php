<?php

namespace Modules\Weight\Transformers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class IndexWeightResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'weight_value' => $this->weight_value,
            'weight_unit_id' => $this->weight_unit_id,
            'unit_amount' => $this->unit_amount,
            'unit_name' => $this->unit?->name,
        ];
    }
}
