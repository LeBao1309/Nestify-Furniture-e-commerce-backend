<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CollectCodRequest;
use App\Http\Requests\Admin\CompleteManualRefundRequest;
use App\Http\Requests\Admin\RefundRequest;
use App\Http\Requests\Admin\UpdateOrderStatusRequest;
use App\Http\Resources\Admin\OrderResource;
use App\Models\Order;
use App\Services\OrderService;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService,
        private readonly PaymentService $paymentService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $orders = Order::with(['user:id,name,email', 'items', 'latestPayment'])
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->query('payment_method'), fn ($q, $method) => $q->where('payment_method', $method))
            ->when($request->query('payment_status'), fn ($q, $status) => $q
                ->whereHas('latestPayment', fn ($payment) => $payment->where('status', $status)))
            ->when($request->query('return_status'), fn ($q, $status) => $q
                ->whereHas('returnRequest', fn ($returnRequest) => $returnRequest->where('status', $status)))
            ->latest()
            ->paginate(20);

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
        $order = Order::with(['user:id,name,email', 'items', 'shippingAddress', 'latestPayment', 'cancellationAudit', 'statusAudits.user:id,name', 'returnRequest'])
            ->findOrFail($id);

        return response()->json(['data' => new OrderResource($order)]);
    }

    public function updateStatus(UpdateOrderStatusRequest $request, int $id): JsonResponse
    {
        $order = Order::findOrFail($id);

        $order = $this->orderService->transition(
            $order,
            $request->validated('status'),
            $request->safe()->except('status'),
        );

        return response()->json(['data' => new OrderResource($order)]);
    }

    public function refund(RefundRequest $request, int $id): JsonResponse
    {
        $order = Order::findOrFail($id);

        $payment = $this->paymentService->refund(
            $order,
            (float) $request->validated('amount'),
            $request->validated('reason'),
        );

        return response()->json(['data' => [
            'order_id' => $order->id,
            'payment_id' => $payment->id,
            'status' => $payment->status->value,
            'refunded_amount' => (float) $payment->refunded_amount,
        ]]);
    }

    public function completeManualRefund(CompleteManualRefundRequest $request, int $id): JsonResponse
    {
        $order = Order::findOrFail($id);
        $payment = $this->paymentService->completeManualRefund(
            $order,
            $request->validated('reference'),
            $request->validated('note'),
        );

        return response()->json(['data' => [
            'order_id' => $order->id,
            'payment_id' => $payment->id,
            'completed_at' => $payment->manual_refund_completed_at?->toIso8601String(),
            'completed_by' => $payment->manual_refund_completed_by,
            'reference' => $payment->manual_refund_reference,
            'note' => $payment->manual_refund_note,
        ]]);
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
