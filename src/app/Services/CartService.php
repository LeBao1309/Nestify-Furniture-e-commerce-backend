<?php

declare(strict_types=1);

namespace App\Services;

use App\Actions\ApplyVoucher;
use App\Exceptions\FlashSaleUnavailableException;
use App\Exceptions\InsufficientStockException;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\Voucher;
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

        $cart->load('items.variant');
        foreach ($cart->items as $item) {
            $currentPrice = $item->variant->current_price;
            if (bccomp((string) $item->unit_price_snapshot, $currentPrice, 2) !== 0) {
                $item->update(['unit_price_snapshot' => $currentPrice]);
            }
        }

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
            if ($variant->is_flash_sale
                && ($totalQuantity > $variant->flash_sale_remaining
                    || ($variant->flash_sale_limit_per_order !== null && $totalQuantity > $variant->flash_sale_limit_per_order))) {
                throw new FlashSaleUnavailableException($variantId);
            }

            if ($existingItem) {
                $existingItem->update(array_filter([
                    'quantity' => $totalQuantity,
                    'unit_price_snapshot' => $variant->current_price,
                    'room_scene_id' => $roomSceneId,
                ], fn ($value, $key) => $key !== 'room_scene_id' || $value !== null, ARRAY_FILTER_USE_BOTH));
            } else {
                $cart->items()->create([
                    'variant_id' => $variantId,
                    'room_scene_id' => $roomSceneId,
                    'quantity' => $quantity,
                    'unit_price_snapshot' => $variant->current_price,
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
            if ($variant->is_flash_sale
                && ($quantity > $variant->flash_sale_remaining
                    || ($variant->flash_sale_limit_per_order !== null && $quantity > $variant->flash_sale_limit_per_order))) {
                throw new FlashSaleUnavailableException($variant->id);
            }

            $item->update([
                'quantity' => $quantity,
                'unit_price_snapshot' => $variant->current_price,
            ]);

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

        $containsSaleItems = $cart->items->contains(fn ($item) => $item->variant->is_on_sale);

        return $this->applyVoucherAction->execute($code, (float) $subtotal, $user->id, $containsSaleItems);
    }

    public function availableVouchers(User $user): array
    {
        $cart = $this->show($user);
        $subtotal = (float) $cart->items->sum(fn ($item) => (float) $item->unit_price_snapshot * $item->quantity);

        if ($subtotal <= 0) {
            return [];
        }

        return Voucher::query()
            ->active()
            ->where(fn ($query) => $query->where('claim_required', false)
                ->orWhereHas('claims', fn ($claim) => $claim->where('user_id', $user->id)))
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->where('min_order_value', '<=', $subtotal)
            ->whereColumn('current_usage', '<', 'max_usage_total')
            ->withCount(['usages as user_usage_count' => fn ($query) => $query->where('user_id', $user->id)])
            ->orderBy('expires_at')
            ->get()
            ->filter(fn (Voucher $voucher) => $voucher->user_usage_count < $voucher->max_usage_per_user)
            ->filter(fn (Voucher $voucher) => $voucher->stack_with_sale || ! $cart->items->contains(fn ($item) => $item->variant->is_on_sale))
            ->map(function (Voucher $voucher) use ($subtotal) {
                $discount = (float) $this->applyVoucherAction->calculateDiscount(
                    $voucher,
                    number_format($subtotal, 2, '.', ''),
                );

                return [
                    'code' => $voucher->code,
                    'type' => $voucher->type->value,
                    'value' => (float) $voucher->value,
                    'discount_amount' => $discount,
                    'final_total' => max(0, $subtotal - $discount),
                    'remaining_usage' => max(0, $voucher->max_usage_total - $voucher->current_usage),
                    'expires_at' => $voucher->expires_at?->toISOString(),
                ];
            })
            ->sort(function (array $left, array $right): int {
                $discountOrder = $right['discount_amount'] <=> $left['discount_amount'];
                if ($discountOrder !== 0) {
                    return $discountOrder;
                }

                return ($left['expires_at'] ?? '9999-12-31') <=> ($right['expires_at'] ?? '9999-12-31');
            })
            ->values()
            ->map(fn (array $voucher, int $index) => $voucher + ['is_best_value' => $index === 0])
            ->all();
    }

    public function clearAfterCheckout(Cart $cart): void
    {
        Log::info('[Cart] clearAfterCheckout', ['cart_id' => $cart->id]);

        $cart->items()->delete();
    }
}
