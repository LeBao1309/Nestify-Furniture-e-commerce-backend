<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VoucherResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'type' => $this->type->value,
            'value' => $this->value,
            'max_discount' => $this->max_discount,
            'min_order_value' => $this->min_order_value,
            'max_usage_total' => $this->max_usage_total,
            'current_usage' => $this->current_usage,
            'max_usage_per_user' => $this->max_usage_per_user,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'status' => $this->status,
            'is_public' => $this->is_public,
            'claim_required' => $this->claim_required,
            'stack_with_sale' => $this->stack_with_sale,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
