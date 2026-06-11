<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WishlistItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'variant' => new ProductVariantResource($this->whenLoaded('variant')),
            'notify_on_restock' => $this->notify_on_restock,
            'added_at' => $this->added_at?->toIso8601String(),
        ];
    }
}
