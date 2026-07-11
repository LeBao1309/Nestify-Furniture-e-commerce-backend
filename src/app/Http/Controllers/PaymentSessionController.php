<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\DTOs\PaymentSessionDTO;
use App\Http\Requests\Payment\CreatePaymentSessionRequest;
use App\Http\Resources\OrderResource;
use App\Services\OrderService;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentSessionController extends Controller
{
    public function __construct(
        private readonly PaymentService $paymentService,
        private readonly OrderService   $orderService,
    ) {}

    /**
     * POST /api/orders/{id}/payment-session
     * Exceptions bubble to bootstrap/app.php global handlers:
     *   OrderAlreadyPaidException    → 409
     *   GatewayUnavailableException  → 503
     *   ModelNotFoundException       → 404
     *   HttpException (abort 403)    → 403 (ownership in OrderService)
     */
    public function store(CreatePaymentSessionRequest $request, int $id): JsonResponse
    {
        $order   = $this->orderService->show($id, $request->user());
        $dto     = PaymentSessionDTO::fromRequest($request, $id);
        $session = $this->paymentService->createSession($order, $dto);

        return response()->json(['data' => $session]);
    }

    /**
     * POST /api/orders/{id}/payment/reconcile
     * Confirm payment synchronously by querying the gateway — the fallback for a
     * delayed/undelivered webhook. Idempotent; returns the (possibly updated) order.
     * Ownership + 404 enforced by OrderService::show.
     */
    public function reconcile(Request $request, int $id): JsonResponse
    {
        $order  = $this->orderService->show($id, $request->user());
        $result = $this->paymentService->reconcile($order);

        return response()->json([
            'data' => new OrderResource($result['order']),
            'meta' => ['payment_status' => $result['payment_status']],
        ]);
    }
}
