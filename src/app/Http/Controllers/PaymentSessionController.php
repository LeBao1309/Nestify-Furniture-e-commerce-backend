<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\DTOs\PaymentSessionDTO;
use App\Http\Requests\Payment\CreatePaymentSessionRequest;
use App\Services\OrderService;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;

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
}
