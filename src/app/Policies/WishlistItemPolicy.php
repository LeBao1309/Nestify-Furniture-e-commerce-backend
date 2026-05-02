<?php
namespace App\Policies;
use App\Models\WishlistItem;
use App\Models\User;

class WishlistItemPolicy
{
    public function delete(User $user, WishlistItem $item): bool { return $user->id === $item->wishlist->user_id; }
}
