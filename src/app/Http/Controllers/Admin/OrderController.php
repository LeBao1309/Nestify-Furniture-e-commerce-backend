<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CollectCodRequest;
use App\Http\Requests\Admin\CompleteManualRefundRequest;
use App\Http\Requests\Admin\RefundRequest;
use App\Http\Requests\Admin\UpdateOrderStatusRequest;
use App\Http\Requests\Admin\UpdateShipmentMetadataRequest;
use App\Http\Resources\Admin\OrderResource;
use App\Http\Resources\Admin\RefundResource;
use App\Models\Order;
use App\Models\Refund;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\RefundService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService,
        private readonly RefundService $refundService,
        private readonly PaymentService $paymentService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim($validated['q'] ?? '');

        $orders = Order::with(['user:id,name,email', 'items', 'latestPayment', 'returnRequest', 'cancellationAudit', 'deliveryFailureAudit'])
            ->when($search !== '', fn ($q) => $q->where(fn ($searchQuery) => $searchQuery
                ->whereLike('order_number', "%{$search}%", caseSensitive: false)
                ->orWhereLike('tracking_number', "%{$search}%", caseSensitive: false)
                ->orWhereHas('user', fn ($user) => $user
                    ->whereLike('name', "%{$search}%", caseSensitive: false)
                    ->orWhereLike('email', "%{$search}%", caseSensitive: false))))
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->query('status_group') === 'closed', fn ($q) => $q->whereIn('status', ['delivery_failed', 'returned_to_store', 'cancelled']))
            ->when($request->query('payment_method'), fn ($q, $method) => $q->where('payment_method', $method))
            ->when($request->query('payment_status'), fn ($q, $status) => $q
                ->whereHas('latestPayment', fn ($payment) => $payment->where('status', $status)))
            ->when($request->query('payment_method') === 'payos'
                && $request->query('payment_status') === 'pending'
                && ! $request->query('payment_queue'), fn ($q) => $q
                    ->whereIn('status', ['pending_confirmation', 'pending_payment']))
            ->when($request->query('payment_queue') === 'payos_pending_actionable', fn ($q) => $q
                ->whereIn('status', ['pending_confirmation', 'pending_payment']))
            ->when($request->query('payment_queue') === 'legacy_cancelled_pending', fn ($q) => $q
                ->where('status', 'cancelled')
                ->where('payment_method', 'payos')
                ->whereHas('latestPayment', fn ($payment) => $payment->where('status', 'pending')))
            ->when($request->query('confirmation_queue') === 'awaiting_online_payment', fn ($q) => $q
                ->where('status', 'pending_confirmation')->where('payment_method', 'payos')
                ->whereHas('latestPayment', fn ($payment) => $payment->whereIn('status', ['pending', 'failed'])))
            ->when($request->query('confirmation_queue') === 'ready_for_confirmation', fn ($q) => $q
                ->where('status', 'pending_confirmation')->whereHas('latestPayment', fn ($payment) => $payment
                ->where(fn ($payment) => $payment->where('status', 'waived')
                    ->orWhere(fn ($payment) => $payment->where('gateway', 'payos')->where('status', 'paid'))
                    ->orWhere(fn ($payment) => $payment->where('gateway', 'cod')->where('status', 'pending')))))
            ->when($request->query('confirmation_queue') === 'cod_to_confirm', fn ($q) => $q
                ->where('status', 'pending_confirmation')->where('payment_method', 'cod')
                ->whereHas('latestPayment', fn ($payment) => $payment->where('status', 'pending')))
            ->when($request->query('return_status'), fn ($q, $status) => $q
                ->whereHas('returnRequest', fn ($returnRequest) => $returnRequest->where('status', $status)))
            ->when($request->boolean('has_return'), fn ($q) => $q->whereHas('returnRequest'))
            ->latest()
            ->paginate(12);

        return response()->json([
            'data' => OrderResource::collection($orders->items()),
            'meta' => [
                'pagination' => [
                    'total' => $orders->total(),
                    'page' => $orders->currentPage(),
                    'last_page' => $orders->lastPage(),
                    'per_page' => $orders->perPage(),
                ],
            ],
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $order = Order::with(['user:id,name,email', 'items', 'shippingAddress', 'latestPayment', 'cancellationAudit', 'statusAudits.user:id,name', 'returnRequest', 'refunds.requestedBy:id,name', 'refunds.completedBy:id,name', 'refunds.payoutDetail.verifier:id,name', 'paymentExceptions.event', 'paymentExceptions.refund'])
            ->findOrFail($id);

        return response()->json(['data' => new OrderResource($order)]);
    }

    public function updateStatus(UpdateOrderStatusRequest $request, int $id): JsonResponse
    {
        $order = Order::with('latestPayment')->findOrFail($id);
        $newStatus = $request->validated('status');

        // A successful PayOS transfer may reach the merchant before its webhook reaches
        // Nestify. Confirming the order is an explicit, safe opportunity to ask PayOS
        // for the authoritative link status instead of making staff wait for the
        // periodic reconciliation job. OrderService still enforces the transition and
        // refuses fulfilment unless the payment has actually become paid.
        if ($newStatus === OrderStatus::Processing->value
            && $order->status === OrderStatus::PendingConfirmation
            && $order->payment_method === 'payos'
            && in_array($order->latestPayment?->status, [PaymentStatus::Pending, PaymentStatus::Failed], true)) {
            $result = $this->paymentService->reconcile($order);
            $order = $result['order']->fresh();
        }

        $order = $this->orderService->transition(
            $order,
            $newStatus,
            $request->safe()->except('status'),
        );

        return response()->json(['data' => new OrderResource($order)]);
    }

    public function updateShipmentMetadata(UpdateShipmentMetadataRequest $request, int $id): JsonResponse
    {
        $order = $this->orderService->updateShipmentMetadata(
            Order::findOrFail($id),
            $request->validated('carrier_name'),
            $request->validated('tracking_number'),
        );

        return response()->json(['data' => new OrderResource($order)]);
    }

    public function refund(RefundRequest $request, int $id): JsonResponse
    {
        $order = Order::findOrFail($id);

        $refund = $this->refundService->requestDirect(
            $order,
            (string) $request->validated('amount'),
            $request->validated('reason'),
            $request->validated('idempotency_key'),
            $request->user(),
        );

        return response()->json(['data' => new RefundResource($refund->load(['requestedBy:id,name', 'completedBy:id,name']))]);
    }

    public function completeManualRefund(CompleteManualRefundRequest $request, int $id): JsonResponse
    {
        $refund = Refund::query()->where('order_id', $id)->whereIn('status', ['requested', 'processing', 'needs_review', 'succeeded'])->latest('id')->firstOrFail();
        if ($refund->status === RefundStatus::Requested) {
            $refund = $this->refundService->startProcessing($refund, $request->user());
        }
        $refund = $this->refundService->complete(
            $refund,
            $request->validated('reference'),
            $request->validated('note'),
            $request->user(),
        );

        return response()->json(['data' => new RefundResource($refund)]);
    }

    public function startRefund(Request $request, int $refund): JsonResponse
    {
        return response()->json(['data' => new RefundResource($this->refundService->startProcessing(Refund::findOrFail($refund), $request->user()))]);
    }

    public function completeRefund(CompleteManualRefundRequest $request, int $refund): JsonResponse
    {
        $completed = $this->refundService->complete(
            Refund::findOrFail($refund),
            $request->validated('reference'),
            $request->validated('note'),
            $request->user(),
        );

        return response()->json(['data' => new RefundResource($completed)]);
    }

    public function failRefund(Request $request, int $refund): JsonResponse
    {
        $validated = $request->validate(['failure_reason' => ['required', 'string', 'max:1000']]);

        return response()->json(['data' => new RefundResource($this->refundService->markFailed(Refund::findOrFail($refund), $validated['failure_reason'], $request->user()))]);
    }

    public function reviewRefund(Request $request, int $refund): JsonResponse
    {
        $validated = $request->validate([
            'note' => ['required', 'string', 'max:1000'],
            'external_reference' => ['nullable', 'string', 'max:255'],
        ]);

        return response()->json(['data' => new RefundResource($this->refundService->markNeedsReview(Refund::findOrFail($refund), $validated['external_reference'] ?? null, $validated['note'], $request->user()))]);
    }

    public function cancelRefund(Request $request, int $refund): JsonResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        return response()->json(['data' => new RefundResource($this->refundService->cancel(Refund::findOrFail($refund), $validated['reason'], $request->user()))]);
    }

    public function collectCod(CollectCodRequest $request, int $id): JsonResponse
    {
        $order = Order::findOrFail($id);
        $order = $this->orderService->confirmCodDeliveryAndCollect(
            $order,
            (string) $request->validated('collected_amount'),
        );

        return response()->json(['data' => new OrderResource($order)]);
    }
}
