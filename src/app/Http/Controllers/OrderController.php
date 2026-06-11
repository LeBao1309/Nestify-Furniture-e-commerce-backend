<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\DTOs\OrderCreateDTO;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\VoucherExhaustedException;
use App\Exceptions\VoucherNotApplicableException;
use App\Http\Requests\Order\CreateOrderRequest;
use App\Http\Resources\OrderResource;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService $service,
    ) {}

    /**
     * GET /api/orders — list authenticated user's orders (paginated).
     */
    public function index(Request $request): JsonResponse
    {
        $page = $this->service->list($request->user());

        return response()->json([
            'data' => OrderResource::collection($page->items()),
            'meta' => [
                'total'     => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    /**
     * POST /api/orders — create order from cart.
     */
    public function store(CreateOrderRequest $request): JsonResponse
    {
        try {
            $dto   = OrderCreateDTO::fromRequest($request);
            $order = $this->service->create($dto, $request->user());

            return response()->json(['data' => new OrderResource($order)], 201);
        } catch (InsufficientStockException $e) {
            return response()->json([
                'error' => [
                    'code'    => 'INSUFFICIENT_STOCK',
                    'message' => $e->getMessage(),
                    'details' => $e->details(),
                ],
            ], 409);
        } catch (VoucherExhaustedException $e) {
            return response()->json([
                'error' => ['code' => 'VOUCHER_EXHAUSTED', 'message' => $e->getMessage()],
            ], 409);
        } catch (VoucherNotApplicableException $e) {
            return response()->json([
                'error' => ['code' => 'VOUCHER_NOT_APPLICABLE', 'message' => $e->getMessage()],
            ], 422);
        }
    }

    /**
     * GET /api/orders/{id} — show order detail.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $order = $this->service->show($id, $request->user());

        return response()->json(['data' => new OrderResource($order)]);
    }

    /**
     * POST /api/orders/{id}/cancel — cancel a pending_payment order.
     */
    public function cancel(Request $request, int $id): JsonResponse
    {
        $order = $this->service->cancel($id, $request->user());

        return response()->json(['data' => new OrderResource($order)]);
    }

    /**
     * POST /api/orders/{id}/payment-session — placeholder for 06-payment module.
     */
    public function createPaymentSession(Request $request, int $id): JsonResponse
    {
        return response()->json([
            'error' => ['code' => 'NOT_IMPLEMENTED', 'message' => 'Payment session — implement ở 06-payment.md'],
        ], 501);
    }
}
