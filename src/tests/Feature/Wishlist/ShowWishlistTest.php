<?php

declare(strict_types=1);

namespace Tests\Feature\Wishlist;

use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShowWishlistTest extends TestCase
{
    use RefreshDatabase;

    // ─── Authentication ──────────────────────────────────────────────────────

    public function test_guest_cannot_view_wishlist(): void
    {
        $this->getJson('/api/wishlist')
            ->assertUnauthorized();
    }

    // ─── Authorization ───────────────────────────────────────────────────────

    public function test_unverified_user_cannot_view_wishlist(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->getJson('/api/wishlist')
            ->assertForbidden();
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_user_sees_empty_wishlist_when_none_exists(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->getJson('/api/wishlist')
            ->assertOk()
            ->assertJsonStructure(['data' => ['id', 'items']])
            ->assertJsonCount(0, 'data.items');

        $this->assertDatabaseHas('wishlists', ['user_id' => $user->id]);
    }

    public function test_user_sees_wishlist_with_items(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['price' => 500000]);

        $this->actingAs($user)->postJson('/api/wishlist/items', [
            'variant_id' => $variant->id,
        ]);

        $this->actingAs($user)
            ->getJson('/api/wishlist')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'items' => [['id', 'variant', 'notify_on_restock', 'added_at']],
                ],
            ]);
    }

    // ─── Response shape ──────────────────────────────────────────────────────

    public function test_show_returns_correct_response_structure(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create();

        $this->actingAs($user)->postJson('/api/wishlist/items', [
            'variant_id' => $variant->id,
        ]);

        $this->actingAs($user)
            ->getJson('/api/wishlist')
            ->assertOk()
            ->assertJsonPath('data.items.0.variant.id', $variant->id)
            ->assertJsonMissingPath('data.user_id')
            ->assertJsonMissingPath('data.items.0.wishlist_id')
            ->assertJsonMissingPath('data.items.0.variant.reserved_quantity');
    }
}
