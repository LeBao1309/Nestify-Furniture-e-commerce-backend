<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\CreateRoomSceneDTO;
use App\DTOs\OrderCreateDTO;
use App\DTOs\UpdateRoomSceneDTO;
use App\Exceptions\ForbiddenException;
use App\Models\Order;
use App\Models\RoomScene;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RoomSceneService
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly OrderService $orderService,
    ) {}

    /**
     * List the authenticated user's own room scenes, paginated.
     */
    public function listForUser(User $user): LengthAwarePaginator
    {
        return $user->roomScenes()
            ->with('items.variant')
            ->latest()
            ->paginate(10);
    }

    /**
     * Create a new room scene (with optional initial placed items) for the user.
     */
    public function create(CreateRoomSceneDTO $dto, User $user): RoomScene
    {
        return DB::transaction(function () use ($dto, $user) {
            $scene = $user->roomScenes()->create([
                'name'        => $dto->name,
                'description' => $dto->description,
                'width'       => $dto->width,
                'depth'       => $dto->depth,
                'height'      => $dto->height,
                'is_public'   => false,
                'share_token' => null,
            ]);

            foreach ($dto->items as $item) {
                $scene->items()->create($item);
            }

            return $scene->load('items.variant');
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
        $scene = RoomScene::with('items.variant')->findOrFail($id);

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
        return RoomScene::with('items.variant')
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

            return $scene->load('items.variant');
        });
    }

    /**
     * Delete a room scene and its placed items (cascades via FK).
     */
    public function delete(RoomScene $scene): void
    {
        $scene->delete();
    }

    /**
     * Make a scene publicly viewable via its share token.
     * Idempotent — only generates a token if one doesn't already exist.
     */
    public function share(RoomScene $scene): RoomScene
    {
        $scene->update([
            'is_public'   => true,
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
    public function convertToOrder(RoomScene $scene, User $user, int $addressId): Order
    {
        // Atomic: clearing + repopulating the cart must roll back if order creation
        // fails (e.g. out of stock), otherwise a failed conversion would wipe the
        // user's existing cart with nothing to show for it. OrderService::create
        // opens a nested transaction (savepoint), so an exception unwinds everything.
        return DB::transaction(function () use ($scene, $user, $addressId) {
            $cart = $this->cartService->show($user);
            $this->cartService->clearAfterCheckout($cart);

            foreach ($scene->items as $item) {
                $this->cartService->addItem($user, $item->variant_id, 1);
            }

            $dto = new OrderCreateDTO(
                addressId:   $addressId,
                voucherCode: null,
                source:      'scene',
                sceneId:     $scene->id,
            );

            return $this->orderService->create($dto, $user);
        });
    }
}
