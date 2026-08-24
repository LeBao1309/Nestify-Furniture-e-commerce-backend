<?php

use App\Exceptions\AiServiceUnavailableException;
use App\Exceptions\AiTokenBudgetExceededException;
use App\Exceptions\CodAmountMismatchException;
use App\Exceptions\DuplicateIdempotencyKeyException;
use App\Exceptions\DuplicateReviewException;
use App\Exceptions\FlashSaleUnavailableException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\GatewayUnavailableException;
use App\Exceptions\InactiveVariantException;
use App\Exceptions\InventoryInvariantException;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\InvalidOrderTransitionException;
use App\Exceptions\NotVerifiedPurchaseException;
use App\Exceptions\OrderAlreadyPaidException;
use App\Exceptions\PaymentNotFoundException;
use App\Exceptions\PaymentSignatureInvalidException;
use App\Exceptions\RefundExceedsPaymentException;
use App\Exceptions\RefundConflictException;
use App\Exceptions\RoleInUseException;
use App\Exceptions\StaffCannotPurchaseException;
use App\Exceptions\VoucherExhaustedException;
use App\Exceptions\VoucherNotApplicableException;
use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureEmailVerified;
use App\Http\Middleware\ForceJsonResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/api/health',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->prepend(ForceJsonResponse::class);
        $middleware->alias([
            'check.permission' => CheckPermission::class,
            'verified' => EnsureEmailVerified::class,
        ]);

        // Global API rate limit (anti-DDoS). The `api` limiter is defined in
        // AppServiceProvider; stricter per-route limiters (`auth`, `ai`) are applied
        // in routes/api.php.
        $middleware->api(prepend: [
            ThrottleRequests::class.':api',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (InsufficientStockException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'INSUFFICIENT_STOCK', 'message' => $e->getMessage(), 'details' => $e->details()]], 409);
        });
        $exceptions->render(function (FlashSaleUnavailableException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'FLASH_SALE_UNAVAILABLE', 'message' => $e->getMessage(), 'details' => ['variant_id' => $e->variantId]]], 409);
        });
        $exceptions->render(function (CodAmountMismatchException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'COD_AMOUNT_MISMATCH', 'message' => $e->getMessage()]], 422);
        });
        $exceptions->render(function (InactiveVariantException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'INACTIVE_VARIANT', 'message' => $e->getMessage()]], 409);
        });
        $exceptions->render(function (InventoryInvariantException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'INVENTORY_INVARIANT_VIOLATION', 'message' => 'Dữ liệu tồn kho không nhất quán; thao tác đã dừng an toàn.']], 409);
        });
        $exceptions->render(function (VoucherExhaustedException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'VOUCHER_EXHAUSTED', 'message' => $e->getMessage()]], 409);
        });
        $exceptions->render(function (VoucherNotApplicableException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'VOUCHER_NOT_APPLICABLE', 'message' => $e->getMessage()]], 400);
        });
        $exceptions->render(function (OrderAlreadyPaidException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'ORDER_ALREADY_PAID', 'message' => $e->getMessage()]], 409);
        });
        $exceptions->render(function (PaymentSignatureInvalidException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'PAYMENT_SIGNATURE_INVALID', 'message' => $e->getMessage()]], 400);
        });
        $exceptions->render(function (GatewayUnavailableException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'GATEWAY_UNAVAILABLE', 'message' => $e->getMessage()]], 503);
        });
        $exceptions->render(function (DuplicateReviewException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'DUPLICATE_REVIEW', 'message' => $e->getMessage()]], 409);
        });
        $exceptions->render(function (DuplicateIdempotencyKeyException $e): JsonResponse {
            return response()->json([
                'error' => [
                    'code' => 'DUPLICATE_IDEMPOTENCY_KEY',
                    'message' => $e->getMessage(),
                    'details' => ['order_id' => $e->orderId],
                ],
            ], 409);
        });
        $exceptions->render(function (NotVerifiedPurchaseException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'FORBIDDEN', 'message' => $e->getMessage()]], 403);
        });
        $exceptions->render(function (StaffCannotPurchaseException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'STAFF_CANNOT_PURCHASE', 'message' => $e->getMessage()]], 403);
        });
        $exceptions->render(function (ForbiddenException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'FORBIDDEN', 'message' => $e->getMessage()]], 403);
        });
        $exceptions->render(function (InvalidOrderTransitionException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'VALIDATION_FAILED', 'message' => $e->getMessage()]], 422);
        });
        $exceptions->render(function (PaymentNotFoundException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'NOT_FOUND', 'message' => $e->getMessage()]], 404);
        });
        $exceptions->render(function (RefundExceedsPaymentException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'REFUND_EXCEEDS_PAYMENT', 'message' => $e->getMessage()]], 409);
        });
        $exceptions->render(function (RefundConflictException $e): JsonResponse {
            return response()->json(['error' => ['code' => $e->errorCode, 'message' => $e->getMessage()]], 409);
        });
        $exceptions->render(function (RoleInUseException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'ROLE_IN_USE', 'message' => 'Không thể xoá vai trò đang được gán. Hãy gỡ vai trò khỏi tất cả nhân viên trước.', 'details' => ['users_count' => $e->usageCount]]], 409);
        });
        $exceptions->render(function (AiTokenBudgetExceededException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'AI_TOKEN_BUDGET_EXCEEDED', 'message' => $e->getMessage()]], 429);
        });
        $exceptions->render(function (AiServiceUnavailableException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'AI_SERVICE_UNAVAILABLE', 'message' => $e->getMessage()]], 503);
        });
        $exceptions->render(function (ThrottleRequestsException $e): JsonResponse {
            $retryAfter = $e->getHeaders()['Retry-After'] ?? null;

            return response()->json([
                'error' => ['code' => 'TOO_MANY_REQUESTS', 'message' => 'Bạn thao tác quá nhanh. Vui lòng thử lại sau.'],
            ], 429, $retryAfter !== null ? ['Retry-After' => $retryAfter] : []);
        });
        $exceptions->render(function (AuthenticationException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'UNAUTHENTICATED', 'message' => 'Vui lòng đăng nhập.']], 401);
        });
        $exceptions->render(function (ValidationException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'VALIDATION_FAILED', 'message' => 'Dữ liệu không hợp lệ.', 'details' => ['fields' => $e->errors()]]], 422);
        });
    })
    ->create();
