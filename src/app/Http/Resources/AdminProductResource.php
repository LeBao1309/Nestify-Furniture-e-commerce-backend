<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class AdminProductResource extends ProductResource
{
    public function toArray(Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'variants' => AdminProductVariantResource::collection($this->whenLoaded('variants')),
        ]);
    }
}
