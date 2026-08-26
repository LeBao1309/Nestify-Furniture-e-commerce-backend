<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Enums\RefundStatus;
use App\Http\Resources\OrderItemResource;
use App\Http\Resources\ReturnRequestResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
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
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
            ]),
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
            'shipping_address' => $this->whenLoaded('shippingAddress'),
            'payment' => $this->whenLoaded('latestPayment', fn () => $this->latestPayment ? [
                'id' => $this->latestPayment->id,
                'gateway' => $this->latestPayment->gateway,
                'status' => $this->latestPayment->status->value,
                'amount' => (float) $this->latestPayment->amount,
                'refunded_amount' => (float) $this->latestPayment->refunded_amount,
                'refund_pending_amount' => (float) $this->latestPayment->refundPendingAmount(),
                'refundable_amount' => (float) $this->latestPayment->refundableAmount(),
                'paid_amount' => (float) $this->latestPayment->paid_amount,
                'paid_at' => $this->latestPayment->paid_at?->toIso8601String(),
                'terminal_reason' => $this->latestPayment->terminal_reason,
                'manual_refund' => [
                    'completed_at' => $this->latestPayment->manual_refund_completed_at?->toIso8601String(),
                    'completed_by' => $this->latestPayment->manual_refund_completed_by,
                    'reference' => $this->latestPayment->manual_refund_reference,
                    'note' => $this->latestPayment->manual_refund_note,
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
            'cancellation' => $this->whenLoaded('cancellationAudit', fn () => $this->cancellationAudit ? [
                'reason' => $this->cancellationAudit->new_values['reason'] ?? null,
                'refund_recorded' => (bool) ($this->cancellationAudit->new_values['refund_recorded'] ?? false),
                'cancelled_at' => $this->cancellationAudit->created_at?->toIso8601String(),
            ] : null),
            'delivery_failure_reason' => $this->whenLoaded('deliveryFailureAudit', fn () => $this->deliveryFailureAudit?->new_values['reason'] ?? null),
            'timeline' => $this->whenLoaded('statusAudits', fn () => $this->statusAudits->map(fn ($audit) => [
                'id' => $audit->id,
                'action' => $audit->action,
                'from_status' => $audit->old_values['status'] ?? null,
                'status' => $audit->new_values['status'] ?? null,
                'payment_status' => $audit->new_values['payment_status'] ?? null,
                'carrier_name' => $audit->new_values['carrier_name'] ?? null,
                'tracking_number' => $audit->new_values['tracking_number'] ?? null,
                'reason' => $audit->new_values['reason'] ?? null,
                'actor' => $audit->user ? [
                    'id' => $audit->user->id,
                    'name' => $audit->user->name,
                ] : null,
                'occurred_at' => $audit->created_at?->toIso8601String(),
            ])->values()),
            'return_request' => $this->whenLoaded('returnRequest', fn () => $this->returnRequest ? new ReturnRequestResource($this->returnRequest) : null),
            'refunds' => RefundResource::collection($this->whenLoaded('refunds')),
            'refund_summary' => $this->whenLoaded('refunds', function () {
                $pending = $this->refunds->whereIn('status', [RefundStatus::Requested, RefundStatus::Processing]);
                $transferred = $this->refunds->where('status', RefundStatus::Succeeded);

                return [
                    'pending_transfer' => (float) $pending->sum('amount'),
                    'transferred' => (float) $transferred->sum('amount'),
                    'has_legacy_unknown' => $this->refunds->contains('status', RefundStatus::LegacyUnknown),
                ];
            }),
            'payment_exceptions' => $this->whenLoaded('paymentExceptions', fn () => $this->paymentExceptions->map(fn ($exception) => [
                'id' => $exception->id,
                'type' => $exception->type,
                'status' => $exception->status,
                'reason' => $exception->reason,
                'amount' => (float) $exception->event?->amount,
                'gateway_order_code' => $exception->event?->gateway_order_code,
                'gateway_payment_link_id' => $exception->event?->gateway_payment_link_id,
                'gateway_transaction_reference' => $exception->event?->gateway_transaction_reference,
                'refund_id' => $exception->refund_id,
                'resolution' => $exception->resolution,
                'resolution_note' => $exception->resolution_note,
                'created_at' => $exception->created_at?->toIso8601String(),
                'resolved_at' => $exception->resolved_at?->toIso8601String(),
            ])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
