<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class AdminProductResource extends ProductResource
{
    public function toArray(Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'is_featured' => (bool) $this->is_featured,
            'featured_position' => $this->featured_position !== null ? (int) $this->featured_position : null,
            'variants' => AdminProductVariantResource::collection($this->whenLoaded('variants')),
        ]);
    }
}
