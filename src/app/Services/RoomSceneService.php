<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\CreateRoomSceneDTO;
use App\DTOs\OrderCreateDTO;
use App\DTOs\UpdateRoomSceneDTO;
use App\Exceptions\ForbiddenException;
use App\Exceptions\InsufficientStockException;
use App\Models\Cart;
use App\Models\Order;
use App\Models\RoomScene;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RoomSceneService
{
    public const MAX_ROOMS_PER_HOME = 8;

    public function __construct(
        private readonly CartService $cartService,
        private readonly OrderService $orderService,
    ) {}

    /**
     * Resolve MediaService lazily, only when a preview actually needs
     * uploading/deleting. Constructor-injecting MediaService would force the
     * Cloudinary client to be built on EVERY room-scene operation (list, show,
     * create, update, share…), and that client throws "Invalid configuration"
     * when CLOUDINARY_* env vars are absent (e.g. CI, local dev). Mirrors
     * CategoryService::media().
     */
    private function media(): MediaService
    {
        return app(MediaService::class);
    }

    /**
     * List the authenticated user's own room scenes, paginated.
     */
    public function listForUser(User $user): LengthAwarePaginator
    {
        return $user->roomScenes()
            ->with('items.variant.product.media')
            ->latest()
            ->paginate(10);
    }

    /**
     * Create a new room scene (with optional initial placed items) for the user.
     */
    public function create(CreateRoomSceneDTO $dto, User $user): RoomScene
    {
        return DB::transaction(function () use ($dto, $user) {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($user->roomScenes()->count() >= self::MAX_ROOMS_PER_HOME) {
                throw ValidationException::withMessages([
                    'room' => ['Mỗi căn hộ được lưu tối đa 8 phòng.'],
                ]);
            }

            $scene = $user->roomScenes()->create([
                'name' => $dto->name,
                'description' => $dto->description,
                'room_type' => $dto->roomType,
                'width' => $dto->width,
                'depth' => $dto->depth,
                'height' => $dto->height,
                'wall_back' => $dto->wallBack,
                'wall_left' => $dto->wallLeft,
                'wall_right' => $dto->wallRight,
                'obstacles' => $dto->obstacles,
                'is_public' => false,
                'share_token' => null,
            ]);

            foreach ($dto->items as $item) {
                $scene->items()->create($item);
            }

            return $scene->load('items.variant.product.media');
        });
    }

    /**
     * Fetch a scene for viewing: the owner can always view it,
     * anyone else only if the scene has been made public.
     *
     * @throws ForbiddenException
     */
    public function findForUser(int $id, User $user): RoomScene
    {
        $scene = RoomScene::with('items.variant.product.media')->findOrFail($id);

        if ($scene->user_id !== $user->id && ! $scene->is_public) {
            throw new ForbiddenException('Bạn không có quyền xem scene này.');
        }

        return $scene;
    }

    /**
     * Fetch a publicly-shared scene by its share token (no auth required).
     */
    public function findByToken(string $token): RoomScene
    {
        return RoomScene::with('items.variant.product.media')
            ->where('share_token', $token)
            ->where('is_public', true)
            ->firstOrFail();
    }

    /**
     * Update a scene's attributes and, if provided, replace its placed items.
     */
    public function update(RoomScene $scene, UpdateRoomSceneDTO $dto): RoomScene
    {
        return DB::transaction(function () use ($scene, $dto) {
            if (! empty($dto->attributes)) {
                $scene->update($dto->attributes);
            }

            if ($dto->items !== null) {
                $scene->items()->delete();

                foreach ($dto->items as $item) {
                    $scene->items()->create($item);
                }
            }

            return $scene->load('items.variant.product.media');
        });
    }

    /**
     * Upload/replace the scene's preview image on Cloudinary. Old asset is
     * destroyed so we never orphan previews. Caller treats this as best-effort.
     */
    public function attachPreview(RoomScene $scene, UploadedFile $file): RoomScene
    {
        $result = $this->media()->uploadRaw($file, 'image');
        if ($scene->preview_public_id) {
            $this->media()->destroyRaw($scene->preview_public_id);
        }
        $scene->update([
            'preview_url' => $result['url'],
            'preview_public_id' => $result['public_id'],
        ]);

        return $scene;
    }

    /**
     * Delete a room scene and its placed items (cascades via FK). Any Cloudinary
     * preview is cleaned up first (best-effort — a failed delete never blocks).
     */
    public function delete(RoomScene $scene): void
    {
        if ($scene->preview_public_id) {
            $this->media()->destroyRaw($scene->preview_public_id);
        }
        $scene->delete();
    }

    /**
     * Make a scene publicly viewable via its share token.
     * Idempotent — only generates a token if one doesn't already exist.
     */
    public function share(RoomScene $scene): RoomScene
    {
        $scene->update([
            'is_public' => true,
            'share_token' => $scene->share_token ?? Str::random(32),
        ]);

        return $scene;
    }

    /**
     * Convert a room scene's placed items into a new order.
     *
     * Replaces the user's cart with the scene's items, then reuses
     * OrderService::create() — which already reserves inventory,
     * applies vouchers, snapshots data, and clears the cart.
     */
    public function convertToOrder(RoomScene $scene, User $user, int $addressId, string $idempotencyKey): Order
    {
        // Atomic: clearing + repopulating the cart must roll back if order creation
        // fails (e.g. out of stock), otherwise a failed conversion would wipe the
        // user's existing cart with nothing to show for it. OrderService::create
        // opens a nested transaction (savepoint), so an exception unwinds everything.
        return DB::transaction(function () use ($scene, $user, $addressId, $idempotencyKey) {
            $cart = $this->cartService->show($user);
            $this->cartService->clearAfterCheckout($cart);

            foreach ($scene->items as $item) {
                $this->cartService->addItem($user, $item->variant_id, 1);
            }

            $dto = new OrderCreateDTO(
                addressId: $addressId,
                voucherCode: null,
                source: 'scene',
                sceneId: $scene->id,
                idempotencyKey: $idempotencyKey,
            );

            return $this->orderService->create($dto, $user);
        });
    }

    /**
     * Add a saved room scene's placed items into the user's cart (does NOT
     * clear the cart — this is the review-then-buy handoff, not a direct order).
     *
     * Each placed item adds one unit tagged with the scene id; CartService::addItem
     * merges duplicates by variant, accumulating quantity and carrying the room tag
     * (see the COALESCE rule there). Best-effort: a variant that can't be fully
     * stocked is skipped and reported, the rest still go in — a cart is a place to
     * adjust, unlike convertToOrder which is atomic.
     *
     * @return array{cart: Cart, skipped: list<string>}
     */
    public function addSceneToCart(RoomScene $scene, User $user): array
    {
        $scene->loadMissing('items.variant.product');

        $skipped = [];

        foreach ($scene->items as $item) {
            if (! $item->variant || ! $item->variant->is_active) {
                $skipped[$item->variant_id] = $item->variant?->product?->name
                    ?? ('Sản phẩm #'.$item->variant_id);

                continue;
            }

            try {
                $this->cartService->addItem($user, $item->variant_id, 1, $scene->id);
            } catch (InsufficientStockException|ModelNotFoundException) {
                // Dedupe by variant so a doubly-placed short item is named once.
                $skipped[$item->variant_id] = $item->variant?->product?->name
                    ?? ('Sản phẩm #'.$item->variant_id);
            }
        }

        return [
            'cart' => $this->cartService->show($user),
            'skipped' => array_values($skipped),
        ];
    }
}
