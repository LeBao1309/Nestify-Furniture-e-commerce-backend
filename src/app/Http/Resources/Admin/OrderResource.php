<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Http\Resources\OrderItemResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'order_number'    => $this->order_number,
            'status'          => $this->status,
            'payment_method'  => $this->payment_method,
            'subtotal'        => (float) $this->subtotal,
            'discount_amount' => (float) $this->discount_amount,
            'total'           => (float) $this->total,
            'notes'           => $this->notes,
            'user'            => $this->whenLoaded('user', fn () => [
                'id'    => $this->user->id,
                'name'  => $this->user->name,
                'email' => $this->user->email,
            ]),
            'items'           => OrderItemResource::collection($this->whenLoaded('items')),
            'shipping_address' => $this->whenLoaded('shippingAddress'),
            'payment'         => $this->whenLoaded('latestPayment', fn () => $this->latestPayment ? [
                'id'              => $this->latestPayment->id,
                'gateway'         => $this->latestPayment->gateway,
                'status'          => $this->latestPayment->status->value,
                'amount'          => (float) $this->latestPayment->amount,
                'refunded_amount' => (float) $this->latestPayment->refunded_amount,
                'paid_amount'     => (float) $this->latestPayment->paid_amount,
                'paid_at'         => $this->latestPayment->paid_at?->toIso8601String(),
                'manual_refund'   => [
                    'completed_at' => $this->latestPayment->manual_refund_completed_at?->toIso8601String(),
                    'completed_by' => $this->latestPayment->manual_refund_completed_by,
                    'reference'    => $this->latestPayment->manual_refund_reference,
                    'note'         => $this->latestPayment->manual_refund_note,
                ],
            ] : null),
            'fulfillment' => [
                'carrier_name' => $this->carrier_name,
                'tracking_number' => $this->tracking_number,
                'shipped_at' => $this->shipped_at?->toIso8601String(),
                'delivered_at' => $this->delivered_at?->toIso8601String(),
                'delivery_failed_at' => $this->delivery_failed_at?->toIso8601String(),
                'returned_to_store_at' => $this->returned_to_store_at?->toIso8601String(),
            ],
            'cancellation'    => $this->whenLoaded('cancellationAudit', fn () => $this->cancellationAudit ? [
                'reason'          => $this->cancellationAudit->new_values['reason'] ?? null,
                'refund_recorded' => (bool) ($this->cancellationAudit->new_values['refund_recorded'] ?? false),
                'cancelled_at'    => $this->cancellationAudit->created_at?->toIso8601String(),
            ] : null),
            'created_at'      => $this->created_at?->toIso8601String(),
        ];
    }
}
