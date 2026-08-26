<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\OrderStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $returnEligibleUntil = $this->delivered_at?->copy()->addDays(7);
        $hasReturnRequest = $this->relationLoaded('returnRequest') && $this->returnRequest !== null;
        $canRequestReturn = $this->status === OrderStatus::Delivered
            && ! $hasReturnRequest
            && $returnEligibleUntil !== null
            && now()->lte($returnEligibleUntil);
        $returnWindowExpired = $returnEligibleUntil !== null
            && now()->gt($returnEligibleUntil);
        $returnIneligibleReason = match (true) {
            $hasReturnRequest => 'already_requested',
            $this->status !== OrderStatus::Delivered => 'not_delivered',
            $returnEligibleUntil === null => 'missing_delivery_evidence',
            $returnWindowExpired => 'window_expired',
            default => null,
        };

        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'status' => $this->status,
            'payment_method' => $this->payment_method,
            'voucher_code' => $this->voucher_code,
            'subtotal' => (float) $this->subtotal,
            'discount_amount' => (float) $this->discount_amount,
            'total' => (float) $this->total,
            'notes' => $this->notes,
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
            'shipping_address' => $this->whenLoaded('shippingAddress'),
            'payment' => $this->whenLoaded('latestPayment', fn () => $this->latestPayment ? [
                'status' => $this->latestPayment->status->value,
                'method' => $this->latestPayment->gateway,
                'amount' => (float) $this->latestPayment->amount,
                'paid_amount' => (float) $this->latestPayment->paid_amount,
                'paid_at' => $this->latestPayment->paid_at?->toIso8601String(),
                'refunded_amount' => (float) $this->latestPayment->refunded_amount,
                'refund_pending_amount' => (float) $this->latestPayment->refundPendingAmount(),
                'refundable_amount' => (float) $this->latestPayment->refundableAmount(),
            ] : null),
            'fulfillment' => [
                'carrier_name' => $this->carrier_name,
                'tracking_number' => $this->tracking_number,
                'shipped_at' => $this->shipped_at?->toIso8601String(),
                'delivered_at' => $this->delivered_at?->toIso8601String(),
                'delivery_failed_at' => $this->delivery_failed_at?->toIso8601String(),
                'returned_to_store_at' => $this->returned_to_store_at?->toIso8601String(),
            ],
            'return_request' => $this->whenLoaded('returnRequest', fn () => $this->returnRequest ? new ReturnRequestResource($this->returnRequest) : null),
            'refunds' => RefundResource::collection($this->whenLoaded('refunds')),
            'return_policy' => [
                'window_days' => 7,
                'eligible_until' => $returnEligibleUntil?->toIso8601String(),
                'can_request' => $canRequestReturn,
                'ineligible_reason' => $returnIneligibleReason,
            ],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
