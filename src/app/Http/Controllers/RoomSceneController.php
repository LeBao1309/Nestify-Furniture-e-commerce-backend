<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\DTOs\CreateRoomSceneDTO;
use App\DTOs\UpdateRoomSceneDTO;
use App\Http\Requests\RoomScene\ConvertToOrderRequest;
use App\Http\Requests\RoomScene\StoreRoomSceneRequest;
use App\Http\Requests\RoomScene\UpdateRoomSceneRequest;
use App\Http\Requests\RoomScene\UploadScenePreviewRequest;
use App\Http\Resources\CartResource;
use App\Http\Resources\OrderResource;
use App\Http\Resources\RoomSceneResource;
use App\Services\RoomSceneService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Enums\ProductStatus;

class RoomSceneController extends Controller
{
    public function __construct(private readonly RoomSceneService $service) {}

    public function index(Request $request): JsonResponse
    {
        $scenes = $this->service->listForUser($request->user());

        return response()->json([
            'data' => RoomSceneResource::collection($scenes->items()),
            'meta' => [
                'limits' => [
                    'max_rooms' => RoomSceneService::MAX_ROOMS_PER_HOME,
                    'remaining_rooms' => max(0, RoomSceneService::MAX_ROOMS_PER_HOME - $scenes->total()),
                ],
                'pagination' => [
                    'total'     => $scenes->total(),
                    'page'      => $scenes->currentPage(),
                    'last_page' => $scenes->lastPage(),
                    'per_page'  => $scenes->perPage(),
                ],
            ],
        ]);
    }

    public function store(StoreRoomSceneRequest $request): JsonResponse
    {
        $scene = $this->service->create(CreateRoomSceneDTO::fromRequest($request), $request->user());

        return response()->json(['data' => new RoomSceneResource($scene)], 201);
    }

    public function show(int $id, Request $request): JsonResponse
    {
        try {
            $scene = $this->service->findForUser($id, $request->user());

            return response()->json(['data' => new RoomSceneResource($scene)]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Phòng thiết kế không tồn tại.'],
            ], 404);
        }
    }

    public function review(int $id, Request $request): JsonResponse
    {
        $scene = $request->user()->roomScenes()->with('items.variant.product')->find($id);
        if (! $scene) {
            return response()->json(['error' => ['code' => 'NOT_FOUND', 'message' => 'Phòng thiết kế không tồn tại.']], 404);
        }

        $items = $scene->items->map(function ($item): array {
            $variant = $item->variant;
            $product = $variant?->product;
            $purchasable = $variant !== null
                && $variant->is_active
                && $product?->status === ProductStatus::Active
                && $variant->available_stock > 0;

            return [
                'placement_id' => $item->id,
                'product_name' => $product?->name ?? 'Sản phẩm không còn tồn tại',
                'variant_id' => $variant?->id,
                'variant_name' => $variant?->name,
                'price' => $variant ? (float) $variant->price : null,
                'available_stock' => $variant?->available_stock ?? 0,
                'purchasable' => $purchasable,
                'reason' => $purchasable ? null : ($variant?->available_stock <= 0 ? 'out_of_stock' : 'unavailable'),
            ];
        });

        return response()->json(['data' => ['scene_id' => $scene->id, 'items' => $items, 'can_continue' => $items->isNotEmpty() && $items->every(fn ($item) => $item['purchasable'])]]);
    }

    public function update(UpdateRoomSceneRequest $request, int $id): JsonResponse
    {
        $scene = $request->user()->roomScenes()->find($id);

        if (! $scene) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Phòng thiết kế không tồn tại.'],
            ], 404);
        }

        $scene = $this->service->update($scene, UpdateRoomSceneDTO::fromRequest($request));

        return response()->json(['data' => new RoomSceneResource($scene)]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $scene = $request->user()->roomScenes()->find($id);

        if (! $scene) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Phòng thiết kế không tồn tại.'],
            ], 404);
        }

        $this->service->delete($scene);

        return response()->json(null, 204);
    }

    public function uploadPreview(UploadScenePreviewRequest $request, int $id): JsonResponse
    {
        $scene = $request->user()->roomScenes()->find($id);

        if (! $scene) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Phòng thiết kế không tồn tại.'],
            ], 404);
        }

        $scene = $this->service->attachPreview($scene, $request->file('image'));

        return response()->json(['data' => new RoomSceneResource($scene)]);
    }

    public function showByToken(string $token): JsonResponse
    {
        try {
            $scene = $this->service->findByToken($token);

            return response()->json(['data' => new RoomSceneResource($scene)]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Phòng thiết kế không tồn tại.'],
            ], 404);
        }
    }

    public function share(Request $request, int $id): JsonResponse
    {
        $scene = $request->user()->roomScenes()->find($id);

        if (! $scene) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Phòng thiết kế không tồn tại.'],
            ], 404);
        }

        $scene = $this->service->share($scene);

        return response()->json(['data' => new RoomSceneResource($scene->load('items.variant'))]);
    }

    public function convertToOrder(ConvertToOrderRequest $request, int $id): JsonResponse
    {
        $scene = $request->user()->roomScenes()->with('items')->find($id);

        if (! $scene) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Phòng thiết kế không tồn tại.'],
            ], 404);
        }

        $order = $this->service->convertToOrder($scene, $request->user(), (int) $request->validated('address_id'), $request->validated('idempotency_key'));

        return response()->json(['data' => new OrderResource($order)], 201);
    }

    /**
     * Planner → Cart handoff: add the saved scene's placed items to the cart,
     * each tagged with this scene so the Cart can show its "confirmed fit" callback.
     */
    public function addToCart(Request $request, int $id): JsonResponse
    {
        $scene = $request->user()->roomScenes()->with('items')->find($id);

        if (! $scene) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Phòng thiết kế không tồn tại.'],
            ], 404);
        }

        $result = $this->service->addSceneToCart($scene, $request->user());

        return response()->json([
            'data' => new CartResource($result['cart']),
            'meta' => ['skipped' => $result['skipped']],
        ], 200, [], JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES);
    }
}
