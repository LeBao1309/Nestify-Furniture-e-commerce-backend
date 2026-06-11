<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CartResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $items = $this->whenLoaded('items', fn () => CartItemResource::collection($this->items));

        $total = $this->relationLoaded('items')
            ? $this->items->sum(fn ($i) => $i->unit_price_snapshot * $i->quantity)
            : 0;

        return [
            'id'    => $this->id,
            'items' => $items,
            'total' => (float) $total,
        ];
    }
}
