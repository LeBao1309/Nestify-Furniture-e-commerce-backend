<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RefundResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'payment_id' => $this->payment_id,
            'amount' => (float) $this->amount,
            'currency' => $this->currency,
            'status' => $this->status->value,
            'reason' => $this->reason,
            'external_reference' => $this->external_reference,
            'requested_by' => $this->whenLoaded('requestedBy', fn () => $this->requestedBy ? ['id' => $this->requestedBy->id, 'name' => $this->requestedBy->name] : null),
            'completed_by' => $this->whenLoaded('completedBy', fn () => $this->completedBy ? ['id' => $this->completedBy->id, 'name' => $this->completedBy->name] : null),
            'requested_at' => $this->requested_at?->toIso8601String(),
            'processing_at' => $this->processing_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'failed_at' => $this->failed_at?->toIso8601String(),
            'failure_reason' => $this->failure_reason,
            'failed_by' => $this->failed_by,
            'needs_review_at' => $this->needs_review_at?->toIso8601String(),
        ];
    }
}
