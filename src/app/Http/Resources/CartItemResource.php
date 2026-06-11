<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CartItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                  => $this->id,
            'variant'             => new ProductVariantResource($this->whenLoaded('variant')),
            'quantity'            => $this->quantity,
            'unit_price_snapshot' => (float) $this->unit_price_snapshot,
            'subtotal'            => (float) ($this->unit_price_snapshot * $this->quantity),
        ];
    }
}
