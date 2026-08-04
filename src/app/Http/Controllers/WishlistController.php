<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\InactiveVariantException;
use App\Exceptions\InsufficientStockException;
use App\Http\Requests\Wishlist\AddWishlistItemRequest;
use App\Http\Requests\Wishlist\UpdateWishlistItemRequest;
use App\Http\Resources\WishlistItemResource;
use App\Http\Resources\WishlistResource;
use App\Services\CartService;
use App\Services\WishlistService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WishlistController extends Controller
{
    public function __construct(
        private readonly WishlistService $service,
        private readonly CartService $cartService,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $wishlist = $this->service->show($request->user());

        return response()->json(['data' => new WishlistResource($wishlist)], 200, [], JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES);
    }

    public function addItem(AddWishlistItemRequest $request): JsonResponse
    {
        $item = $this->service->addItem(
            $request->user(),
            (int) $request->validated('variant_id'),
            $request->boolean('notify_on_restock', true),
        );

        return response()->json(['data' => new WishlistItemResource($item)], 201, [], JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES);
    }

    public function removeItem(Request $request, int $id): JsonResponse
    {
        try {
            $this->service->removeItem($request->user(), $id);

            return response()->json(null, 204);
        } catch (ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Mục yêu thích không tồn tại.'],
            ], 404);
        }
    }

    public function updateItem(UpdateWishlistItemRequest $request, int $id): JsonResponse
    {
        try {
            $item = $this->service->updateItem($request->user(), $id, $request->validated());

            return response()->json(['data' => new WishlistItemResource($item)], 200, [], JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES);
        } catch (ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Mục yêu thích không tồn tại.'],
            ], 404);
        }
    }

    public function moveToCart(Request $request, int $id): JsonResponse
    {
        try {
            $this->service->moveToCart($request->user(), $id, $this->cartService);

            return response()->json(['data' => ['message' => 'Sản phẩm đã được thêm vào giỏ hàng.']], 200, [], JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES);
        } catch (ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Mục yêu thích không tồn tại.'],
            ], 404);
        } catch (InsufficientStockException $e) {
            return response()->json([
                'error' => [
                    'code' => 'INSUFFICIENT_STOCK',
                    'message' => $e->getMessage(),
                    'details' => $e->details(),
                ],
            ], 409);
        } catch (InactiveVariantException $e) {
            return response()->json([
                'error' => ['code' => 'INACTIVE_VARIANT', 'message' => $e->getMessage()],
            ], 409);
        }
    }
}
