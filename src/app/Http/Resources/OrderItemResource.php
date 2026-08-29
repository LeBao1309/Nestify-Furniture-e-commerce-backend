<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'variant_id' => $this->variant_id,
            'product_id' => $this->whenLoaded('variant', fn () => $this->variant?->product_id),
            'variant_snapshot' => $this->variant_snapshot,
            'room' => $this->room_snapshot,
            'quantity' => $this->quantity,
            'unit_price' => (float) $this->unit_price,
            'subtotal' => (float) $this->unit_price * $this->quantity,
            'review' => $this->whenLoaded('customerReview', fn () => $this->customerReview ? [
                'id' => $this->customerReview->id,
                'status' => $this->customerReview->status,
            ] : null),
        ];
    }
}
