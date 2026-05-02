<?php
namespace App\Services;
use App\Models\Cart;
use App\Models\User;

class CartService
{
    public function getOrCreate(User $user): Cart
    {
        return Cart::firstOrCreate(['user_id' => $user->id]);
    }

    public function addItem(User $user, int $variantId, int $quantity): Cart { /* TODO */ return $this->getOrCreate($user); }
    public function updateItem(int $cartItemId, int $quantity, User $user): void { /* TODO */ }
    public function removeItem(int $cartItemId, User $user): void { /* TODO */ }
    public function applyVoucher(User $user, string $code): array { /* TODO */ return []; }
    public function clearAfterCheckout(Cart $cart): void { /* TODO */ }
}
