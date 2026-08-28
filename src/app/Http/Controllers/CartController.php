<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\CartRestoreException;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\VoucherExhaustedException;
use App\Exceptions\VoucherNotApplicableException;
use App\Http\Requests\Cart\AddCartItemRequest;
use App\Http\Requests\Cart\ApplyVoucherRequest;
use App\Http\Requests\Cart\UpdateCartItemRequest;
use App\Http\Resources\CartResource;
use App\Services\CartService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function __construct(
        private readonly CartService $service,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $cart = $this->service->show($request->user());

        return response()->json(['data' => new CartResource($cart)], 200, [], JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES);
    }

    public function addItem(AddCartItemRequest $request): JsonResponse
    {
        try {
            $roomSceneId = $request->validated('room_scene_id');

            $cart = $this->service->addItem(
                $request->user(),
                (int) $request->validated('variant_id'),
                (int) $request->validated('quantity'),
                $roomSceneId !== null ? (int) $roomSceneId : null,
            );

            return response()->json(['data' => new CartResource($cart)], 200, [], JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES);
        } catch (InsufficientStockException $e) {
            return response()->json([
                'error' => [
                    'code' => 'INSUFFICIENT_STOCK',
                    'message' => $e->getMessage(),
                    'details' => $e->details(),
                ],
            ], 409);
        } catch (ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Sản phẩm không tồn tại hoặc đã ngừng bán.'],
            ], 404);
        }
    }

    public function updateItem(UpdateCartItemRequest $request, int $id): JsonResponse
    {
        try {
            $cart = $this->service->updateItem(
                $id,
                (int) $request->validated('quantity'),
                $request->user(),
            );

            return response()->json(['data' => new CartResource($cart)], 200, [], JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES);
        } catch (InsufficientStockException $e) {
            return response()->json([
                'error' => [
                    'code' => 'INSUFFICIENT_STOCK',
                    'message' => $e->getMessage(),
                    'details' => $e->details(),
                ],
            ], 409);
        } catch (ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Mục trong giỏ hàng không tồn tại.'],
            ], 404);
        }
    }

    public function removeItem(Request $request, int $id): JsonResponse
    {
        try {
            $this->service->removeItem($id, $request->user());

            return response()->json(null, 204);
        } catch (ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Mục trong giỏ hàng không tồn tại.'],
            ], 404);
        }
    }

    public function removeItemWithRestore(Request $request, int $id): JsonResponse
    {
        try {
            $result = $this->service->removeItemWithRestore($id, $request->user());

            return response()->json([
                'data' => new CartResource($result['cart']),
                'meta' => ['removal' => [
                    'restore_token' => $result['token'],
                    'expires_at' => $result['expires_at']->toISOString(),
                ]],
            ], 200, [], JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES);
        } catch (ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Mục trong giỏ hàng không tồn tại.'],
            ], 404);
        }
    }

    public function restoreRemovedItem(Request $request, string $token): JsonResponse
    {
        if (! preg_match('/^[A-Za-z0-9]{64}$/', $token)) {
            return response()->json([
                'error' => ['code' => 'CART_RESTORE_NOT_FOUND', 'message' => 'Không tìm thấy lựa chọn có thể khôi phục.'],
            ], 404);
        }

        try {
            $result = $this->service->restoreRemovedItem($token, $request->user());

            return response()->json([
                'data' => new CartResource($result['cart']),
                'meta' => ['already_restored' => $result['already_restored']],
            ], 200, [], JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES);
        } catch (CartRestoreException $e) {
            return response()->json([
                'error' => ['code' => $e->errorCode, 'message' => $e->getMessage()],
            ], $e->status);
        } catch (InsufficientStockException $e) {
            return response()->json([
                'error' => ['code' => 'INSUFFICIENT_STOCK', 'message' => $e->getMessage(), 'details' => $e->details()],
            ], 409);
        } catch (ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Sản phẩm không tồn tại hoặc đã ngừng bán.'],
            ], 404);
        }
    }

    public function applyVoucher(ApplyVoucherRequest $request): JsonResponse
    {
        try {
            $result = $this->service->applyVoucher(
                $request->user(),
                $request->validated('code'),
            );

            return response()->json(['data' => $result], 200, [], JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES);
        } catch (VoucherNotApplicableException $e) {
            return response()->json([
                'error' => ['code' => 'VOUCHER_NOT_APPLICABLE', 'message' => $e->getMessage()],
            ], 409);
        } catch (VoucherExhaustedException $e) {
            return response()->json([
                'error' => ['code' => 'VOUCHER_EXHAUSTED', 'message' => $e->getMessage()],
            ], 409);
        }
    }

    public function availableVouchers(Request $request): JsonResponse
    {
        return response()->json(
            ['data' => $this->service->availableVouchers($request->user())],
            200,
            [],
            JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES,
        );
    }
}
