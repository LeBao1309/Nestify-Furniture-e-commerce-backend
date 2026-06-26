<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Models\Wishlist;
use App\Models\WishlistItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WishlistService
{
    public function show(User $user): Wishlist
    {
        $wishlist = Wishlist::firstOrCreate(['user_id' => $user->id]);

        return $wishlist->load('items.variant.product.media');
    }

    public function addItem(User $user, int $variantId, bool $notifyOnRestock = true): WishlistItem
    {
        Log::info('[Wishlist] addItem', [
            'user_id' => $user->id,
            'variant_id' => $variantId,
        ]);

        $wishlist = Wishlist::firstOrCreate(['user_id' => $user->id]);

        $item = $wishlist->items()->firstOrCreate(
            ['variant_id' => $variantId],
            ['notify_on_restock' => $notifyOnRestock, 'added_at' => now()],
        );

        return $item->load('variant.product.media');
    }

    public function removeItem(User $user, int $itemId): void
    {
        Log::info('[Wishlist] removeItem', [
            'user_id' => $user->id,
            'item_id' => $itemId,
        ]);

        WishlistItem::whereHas('wishlist', fn ($q) => $q->where('user_id', $user->id))
            ->findOrFail($itemId)
            ->delete();
    }

    public function updateItem(User $user, int $itemId, array $data): WishlistItem
    {
        Log::info('[Wishlist] updateItem', [
            'user_id' => $user->id,
            'item_id' => $itemId,
        ]);

        $item = WishlistItem::whereHas('wishlist', fn ($q) => $q->where('user_id', $user->id))
            ->findOrFail($itemId);

        $item->update($data);

        return $item->fresh('variant.product.media');
    }

    public function moveToCart(User $user, int $itemId, CartService $cartService): void
    {
        Log::info('[Wishlist] moveToCart', [
            'user_id' => $user->id,
            'item_id' => $itemId,
        ]);

        $item = WishlistItem::whereHas('wishlist', fn ($q) => $q->where('user_id', $user->id))
            ->findOrFail($itemId);

        DB::transaction(function () use ($user, $item, $cartService): void {
            $cartService->addItem($user, $item->variant_id, 1);
            $item->delete();
        });
    }
}
