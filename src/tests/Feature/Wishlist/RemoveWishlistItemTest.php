<?php

declare(strict_types=1);

namespace Tests\Feature\Wishlist;

use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RemoveWishlistItemTest extends TestCase
{
    use RefreshDatabase;

    private function addItem(User $user, ProductVariant $variant): int
    {
        $this->actingAs($user)->postJson('/api/wishlist/items', [
            'variant_id' => $variant->id,
        ]);

        return $user->wishlist()->with('items')->first()->items->first()->id;
    }

    // ─── Authentication ──────────────────────────────────────────────────────

    public function test_guest_cannot_remove_item(): void
    {
        $this->deleteJson('/api/wishlist/items/1')
            ->assertUnauthorized();
    }

    // ─── Authorization (ownership) ──────────────────────────────────────────

    public function test_user_cannot_remove_other_users_wishlist_item(): void
    {
        $user1 = User::factory()->verified()->create();
        $user2 = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create();
        $itemId = $this->addItem($user1, $variant);

        $this->actingAs($user2)
            ->deleteJson("/api/wishlist/items/{$itemId}")
            ->assertNotFound()
            ->assertJsonStructure(['error' => ['code', 'message']]);

        $this->assertDatabaseHas('wishlist_items', ['id' => $itemId]);
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_user_can_remove_item_from_wishlist(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create();
        $itemId = $this->addItem($user, $variant);

        $this->actingAs($user)
            ->deleteJson("/api/wishlist/items/{$itemId}")
            ->assertNoContent();

        $this->assertDatabaseMissing('wishlist_items', ['id' => $itemId]);
    }

    // ─── Not found ───────────────────────────────────────────────────────────

    public function test_remove_returns_404_for_non_existent_item(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->deleteJson('/api/wishlist/items/999999')
            ->assertNotFound()
            ->assertJsonStructure(['error' => ['code', 'message']]);
    }

    // ─── Response shape ──────────────────────────────────────────────────────

    public function test_remove_returns_no_content_on_success(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create();
        $itemId = $this->addItem($user, $variant);

        $response = $this->actingAs($user)
            ->deleteJson("/api/wishlist/items/{$itemId}");

        $response->assertNoContent();
        $this->assertEmpty($response->getContent());
    }
}
