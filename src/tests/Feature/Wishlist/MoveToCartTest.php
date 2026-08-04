<?php

declare(strict_types=1);

namespace Tests\Feature\Wishlist;

use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MoveToCartTest extends TestCase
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

    public function test_guest_cannot_move_item_to_cart(): void
    {
        $this->postJson('/api/wishlist/items/1/move-to-cart')
            ->assertUnauthorized();
    }

    // ─── Authorization (ownership) ──────────────────────────────────────────

    public function test_user_cannot_move_other_users_wishlist_item_to_cart(): void
    {
        $user1 = User::factory()->verified()->create();
        $user2 = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);
        $itemId = $this->addItem($user1, $variant);

        $this->actingAs($user2)
            ->postJson("/api/wishlist/items/{$itemId}/move-to-cart")
            ->assertNotFound()
            ->assertJsonStructure(['error' => ['code', 'message']]);

        $this->assertDatabaseHas('wishlist_items', ['id' => $itemId]);
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_user_can_move_item_to_cart(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);
        $itemId = $this->addItem($user, $variant);

        $this->actingAs($user)
            ->postJson("/api/wishlist/items/{$itemId}/move-to-cart")
            ->assertOk();

        $this->assertDatabaseMissing('wishlist_items', ['id' => $itemId]);
        $this->assertDatabaseHas('cart_items', ['variant_id' => $variant->id, 'quantity' => 1]);
    }

    // ─── Not found ───────────────────────────────────────────────────────────

    public function test_move_to_cart_returns_404_for_non_existent_item(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/wishlist/items/999999/move-to-cart')
            ->assertNotFound();
    }

    // ─── Business Rules ──────────────────────────────────────────────────────

    public function test_move_to_cart_fails_when_variant_out_of_stock(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->outOfStock()->create();
        $itemId = $this->addItem($user, $variant);

        $this->actingAs($user)
            ->postJson("/api/wishlist/items/{$itemId}/move-to-cart")
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'INSUFFICIENT_STOCK')
            ->assertJsonStructure(['error' => ['code', 'message', 'details']]);

        // Item must remain in the wishlist when the move fails
        $this->assertDatabaseHas('wishlist_items', ['id' => $itemId]);
    }

    public function test_move_to_cart_reports_a_deactivated_saved_variant(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);
        $itemId = $this->addItem($user, $variant);
        $variant->update(['is_active' => false]);

        $this->actingAs($user)
            ->postJson("/api/wishlist/items/{$itemId}/move-to-cart")
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'INACTIVE_VARIANT')
            ->assertJsonPath('error.message', 'Phiên bản sản phẩm đã dừng bán.');

        $this->assertDatabaseHas('wishlist_items', ['id' => $itemId]);
        $this->assertDatabaseMissing('cart_items', ['variant_id' => $variant->id]);
    }

    // ─── Response shape ──────────────────────────────────────────────────────

    public function test_move_to_cart_returns_correct_response_structure(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);
        $itemId = $this->addItem($user, $variant);

        $this->actingAs($user)
            ->postJson("/api/wishlist/items/{$itemId}/move-to-cart")
            ->assertOk()
            ->assertJsonStructure(['data' => ['message']]);
    }
}
