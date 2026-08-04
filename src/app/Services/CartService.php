<?php

declare(strict_types=1);

namespace App\Services;

use App\Actions\ApplyVoucher;
use App\Exceptions\InsufficientStockException;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CartService
{
    public function __construct(
        private readonly ApplyVoucher $applyVoucherAction,
    ) {}

    public function getOrCreate(User $user): Cart
    {
        return Cart::firstOrCreate(['user_id' => $user->id]);
    }

    public function show(User $user): Cart
    {
        $cart = $this->getOrCreate($user);

        return $cart->load(['items.variant.product.media', 'items.room']);
    }

    public function addItem(User $user, int $variantId, int $quantity, ?int $roomSceneId = null): Cart
    {
        Log::info('[Cart] addItem', [
            'user_id' => $user->id,
            'variant_id' => $variantId,
            'quantity' => $quantity,
            'room_scene_id' => $roomSceneId,
        ]);

        $cartId = $this->getOrCreate($user)->id;

        return DB::transaction(function () use ($cartId, $variantId, $quantity, $roomSceneId) {
            // Serialize every quantity mutation for one cart. Locking the cart row
            // also covers first-time adds, where no cart_items row exists to lock.
            $cart = Cart::query()->whereKey($cartId)->lockForUpdate()->firstOrFail();
            $variant = ProductVariant::active()->findOrFail($variantId);
            $existingItem = $cart->items()->where('variant_id', $variantId)->first();
            $totalQuantity = $existingItem ? $existingItem->quantity + $quantity : $quantity;

            if ($variant->available_stock < $totalQuantity) {
                throw new InsufficientStockException($variantId, $totalQuantity, $variant->available_stock);
            }

            if ($existingItem) {
                $existingItem->increment('quantity', $quantity);
                if ($roomSceneId !== null) {
                    $existingItem->update(['room_scene_id' => $roomSceneId]);
                }
            } else {
                $cart->items()->create([
                    'variant_id' => $variantId,
                    'room_scene_id' => $roomSceneId,
                    'quantity' => $quantity,
                    'unit_price_snapshot' => $variant->price,
                ]);
            }

            return $cart->load(['items.variant.product.media', 'items.room']);
        });
    }

    public function updateItem(int $cartItemId, int $quantity, User $user): Cart
    {
        Log::info('[Cart] updateItem', [
            'user_id' => $user->id,
            'cart_item_id' => $cartItemId,
            'quantity' => $quantity,
        ]);

        $cartId = CartItem::whereHas('cart', fn ($q) => $q->where('user_id', $user->id))
            ->findOrFail($cartItemId)
            ->cart_id;

        return DB::transaction(function () use ($cartId, $cartItemId, $quantity) {
            $cart = Cart::query()->whereKey($cartId)->lockForUpdate()->firstOrFail();
            $item = $cart->items()->whereKey($cartItemId)->firstOrFail();
            $variant = ProductVariant::active()->findOrFail($item->variant_id);

            if ($variant->available_stock < $quantity) {
                throw new InsufficientStockException($item->variant_id, $quantity, $variant->available_stock);
            }

            $item->update(['quantity' => $quantity]);

            return $cart->load(['items.variant.product.media', 'items.room']);
        });
    }

    public function removeItem(int $cartItemId, User $user): void
    {
        Log::info('[Cart] removeItem', [
            'user_id' => $user->id,
            'cart_item_id' => $cartItemId,
        ]);

        CartItem::whereHas('cart', fn ($q) => $q->where('user_id', $user->id))
            ->findOrFail($cartItemId)
            ->delete();
    }

    public function applyVoucher(User $user, string $code): array
    {
        Log::info('[Cart] applyVoucher', ['user_id' => $user->id]);

        $cart = $this->show($user);
        $subtotal = $cart->items->sum(fn ($i) => $i->unit_price_snapshot * $i->quantity);

        return $this->applyVoucherAction->execute($code, (float) $subtotal, $user->id);
    }

    public function clearAfterCheckout(Cart $cart): void
    {
        Log::info('[Cart] clearAfterCheckout', ['cart_id' => $cart->id]);

        $cart->items()->delete();
    }
}
