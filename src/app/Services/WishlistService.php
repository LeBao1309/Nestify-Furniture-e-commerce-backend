<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\InactiveVariantException;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\Wishlist;
use App\Models\WishlistItem;
use Illuminate\Database\Eloquent\ModelNotFoundException;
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
        $variant = ProductVariant::active()->findOrFail($variantId);

        $timestamp = now();

        WishlistItem::query()->upsert(
            [[
                'wishlist_id' => $wishlist->id,
                'product_id' => $variant->product_id,
                'variant_id' => $variant->id,
                'notify_on_restock' => $notifyOnRestock,
                'added_at' => $timestamp,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]],
            ['wishlist_id', 'product_id'],
            ['variant_id', 'notify_on_restock', 'added_at', 'updated_at'],
        );

        $item = $wishlist->items()
            ->where('product_id', $variant->product_id)
            ->firstOrFail();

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

        if (! ProductVariant::active()->whereKey($item->variant_id)->exists()) {
            throw new InactiveVariantException;
        }

        DB::transaction(function () use ($user, $item, $cartService): void {
            try {
                $cartService->addItem($user, $item->variant_id, 1);
            } catch (ModelNotFoundException) {
                throw new InactiveVariantException;
            }
            $item->delete();
        });
    }
}
