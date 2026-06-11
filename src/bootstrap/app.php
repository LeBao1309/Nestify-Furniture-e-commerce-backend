<?php

use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureEmailVerified;
use App\Http\Middleware\ForceJsonResponse;
use App\Exceptions\DuplicateReviewException;
use App\Exceptions\GatewayUnavailableException;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\NotVerifiedPurchaseException;
use App\Exceptions\OrderAlreadyPaidException;
use App\Exceptions\PaymentSignatureInvalidException;
use App\Exceptions\VoucherExhaustedException;
use App\Exceptions\VoucherNotApplicableException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\AuthenticationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/api/health',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->prepend(ForceJsonResponse::class);
        $middleware->alias([
            'check.permission' => CheckPermission::class,
            'verified'         => EnsureEmailVerified::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (InsufficientStockException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'INSUFFICIENT_STOCK', 'message' => $e->getMessage(), 'details' => $e->details()]], 409);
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
        $exceptions->render(function (NotVerifiedPurchaseException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'FORBIDDEN', 'message' => $e->getMessage()]], 403);
        });
        $exceptions->render(function (AuthenticationException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'UNAUTHENTICATED', 'message' => 'Vui lòng đăng nhập.']], 401);
        });
        $exceptions->render(function (ValidationException $e): JsonResponse {
            return response()->json(['error' => ['code' => 'VALIDATION_FAILED', 'message' => 'Dữ liệu không hợp lệ.', 'details' => ['fields' => $e->errors()]]], 422);
        });
    })
    ->create();
