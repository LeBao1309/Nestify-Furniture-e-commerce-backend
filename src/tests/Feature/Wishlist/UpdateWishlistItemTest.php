<?php

declare(strict_types=1);

namespace Tests\Feature\Wishlist;

use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpdateWishlistItemTest extends TestCase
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

    public function test_guest_cannot_update_item(): void
    {
        $this->patchJson('/api/wishlist/items/1', ['notify_on_restock' => false])
            ->assertUnauthorized();
    }

    // ─── Authorization (ownership) ──────────────────────────────────────────

    public function test_user_cannot_update_other_users_wishlist_item(): void
    {
        $user1 = User::factory()->verified()->create();
        $user2 = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create();
        $itemId = $this->addItem($user1, $variant);

        $this->actingAs($user2)
            ->patchJson("/api/wishlist/items/{$itemId}", ['notify_on_restock' => false])
            ->assertNotFound()
            ->assertJsonStructure(['error' => ['code', 'message']]);

        $this->assertDatabaseHas('wishlist_items', ['id' => $itemId, 'notify_on_restock' => true]);
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_user_can_update_notify_on_restock(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create();
        $itemId = $this->addItem($user, $variant);

        $this->actingAs($user)
            ->patchJson("/api/wishlist/items/{$itemId}", ['notify_on_restock' => false])
            ->assertOk()
            ->assertJsonPath('data.notify_on_restock', false);

        $this->assertDatabaseHas('wishlist_items', ['id' => $itemId, 'notify_on_restock' => false]);
    }

    public function test_partial_update_does_not_affect_other_fields(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create();
        $itemId = $this->addItem($user, $variant);

        $this->actingAs($user)
            ->patchJson("/api/wishlist/items/{$itemId}", ['notify_on_restock' => false])
            ->assertOk()
            ->assertJsonPath('data.variant.id', $variant->id);

        $this->assertDatabaseHas('wishlist_items', [
            'id' => $itemId,
            'variant_id' => $variant->id,
        ]);
    }

    // ─── Not found ───────────────────────────────────────────────────────────

    public function test_update_returns_404_for_non_existent_item(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->patchJson('/api/wishlist/items/999999', ['notify_on_restock' => false])
            ->assertNotFound();
    }

    // ─── Validation ──────────────────────────────────────────────────────────

    public function test_update_fails_when_notify_on_restock_missing(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create();
        $itemId = $this->addItem($user, $variant);

        $this->actingAs($user)
            ->patchJson("/api/wishlist/items/{$itemId}", [])
            ->assertUnprocessable();
    }

    public function test_update_fails_when_notify_on_restock_is_not_boolean(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create();
        $itemId = $this->addItem($user, $variant);

        $this->actingAs($user)
            ->patchJson("/api/wishlist/items/{$itemId}", ['notify_on_restock' => 'maybe'])
            ->assertUnprocessable();
    }

    // ─── Response shape ──────────────────────────────────────────────────────

    public function test_update_returns_correct_response_structure(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create();
        $itemId = $this->addItem($user, $variant);

        $this->actingAs($user)
            ->patchJson("/api/wishlist/items/{$itemId}", ['notify_on_restock' => false])
            ->assertOk()
            ->assertJsonStructure(['data' => ['id', 'variant', 'notify_on_restock', 'added_at']]);
    }
}
