<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReturnRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'status' => $this->status->value,
            'reason_category' => $this->reason_category?->value,
            'reason' => $this->reason,
            'resolution_note' => $this->resolution_note,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'return_carrier' => $this->return_carrier,
            'return_tracking_number' => $this->return_tracking_number,
            'shipped_at' => $this->shipped_at?->toIso8601String(),
            'inspection_note' => $this->inspection_note,
            'received_at' => $this->received_at?->toIso8601String(),
            'restocked_at' => $this->restocked_at?->toIso8601String(),
            'refund_amount' => (float) $this->refund_amount,
            'refund_recorded_at' => $this->refund_recorded_at?->toIso8601String(),
            'refund_reference' => $this->refund_reference,
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
