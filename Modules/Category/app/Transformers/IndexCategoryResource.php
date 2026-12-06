<?php

namespace Modules\Category\Transformers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class IndexCategoryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'children_count' => (int) $this->children_count,
            'name' => $this->name,
            'image' => $this->image ? asset($this->image) : null,
            'parent_id' => $this->parent_id,
            'parent_id_name' => $this->parent?->name,
            // Null-Safe Operator (?->) =>
            // If $this->parent is null, the ?-> operator will prevent the code from trying to access the name property,
            // and parent_id_name will simply be null.
        ];
    }
}
