<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\RefundResource;
use App\Models\PaymentException;
use App\Services\RefundService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentExceptionController extends Controller
{
    public function __construct(private readonly RefundService $refundService) {}

    public function index(Request $request): JsonResponse
    {
        $items = PaymentException::query()
            ->with(['event', 'order.user:id,name,email', 'refund'])
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->latest()->paginate(20);

        return response()->json([
            'data' => $items->map(fn (PaymentException $item) => $this->serialize($item)),
            'meta' => ['total' => $items->total(), 'last_page' => $items->lastPage()],
        ]);
    }

    public function resolveByRefund(Request $request, int $id): JsonResponse
    {
        $request->merge(['idempotency_key' => $request->header('Idempotency-Key')]);
        $validated = $request->validate([
            'idempotency_key' => ['required', 'string', 'min:16', 'max:128'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $exception = PaymentException::findOrFail($id);
        $refund = $this->refundService->requestForPaymentException($exception, $validated['idempotency_key'], $validated['note'] ?? null, $request->user());

        return response()->json(['data' => new RefundResource($refund->load(['requestedBy:id,name', 'completedBy:id,name']))]);
    }

    private function serialize(PaymentException $item): array
    {
        return [
            'id' => $item->id,
            'type' => $item->type,
            'status' => $item->status,
            'reason' => $item->reason,
            'order' => [
                'id' => $item->order->id,
                'order_number' => $item->order->order_number,
                'status' => $item->order->status->value,
                'customer' => $item->order->user ? ['id' => $item->order->user->id, 'name' => $item->order->user->name, 'email' => $item->order->user->email] : null,
            ],
            'amount' => (float) $item->event->amount,
            'gateway' => $item->event->gateway,
            'gateway_order_code' => $item->event->gateway_order_code,
            'gateway_payment_link_id' => $item->event->gateway_payment_link_id,
            'gateway_transaction_reference' => $item->event->gateway_transaction_reference,
            'refund_id' => $item->refund_id,
            'created_at' => $item->created_at?->toIso8601String(),
            'resolved_at' => $item->resolved_at?->toIso8601String(),
        ];
    }
}
