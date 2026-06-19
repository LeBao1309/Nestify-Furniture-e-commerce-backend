<?php

declare(strict_types=1);

namespace Tests\Feature\Cart;

use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RemoveCartItemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function addItemToCart(User $user, ProductVariant $variant, int $quantity = 1): int
    {
        $this->actingAs($user)->postJson('/api/cart/items', [
            'variant_id' => $variant->id,
            'quantity'   => $quantity,
        ]);

        return $user->cart->items()->where('variant_id', $variant->id)->first()->id;
    }

    // ─── Authentication ──────────────────────────────────────────────────────

    public function test_guest_cannot_remove_cart_item(): void
    {
        $this->deleteJson('/api/cart/items/1')
            ->assertUnauthorized();
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_user_can_remove_item_from_cart(): void
    {
        $user    = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);
        $itemId  = $this->addItemToCart($user, $variant);

        $this->actingAs($user)
            ->deleteJson("/api/cart/items/{$itemId}")
            ->assertNoContent();

        $this->assertDatabaseMissing('cart_items', ['id' => $itemId]);
    }

    public function test_cart_is_empty_after_removing_only_item(): void
    {
        $user    = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);
        $itemId  = $this->addItemToCart($user, $variant);

        $this->actingAs($user)->deleteJson("/api/cart/items/{$itemId}");

        $this->actingAs($user)
            ->getJson('/api/cart')
            ->assertOk()
            ->assertJsonCount(0, 'data.items')
            ->assertJsonPath('data.total', 0.0);
    }

    // ─── Authorization (Ownership) ───────────────────────────────────────────

    public function test_user_cannot_remove_other_users_cart_item(): void
    {
        $user1   = User::factory()->verified()->create();
        $user2   = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);
        $itemId  = $this->addItemToCart($user1, $variant);

        $this->actingAs($user2)
            ->deleteJson("/api/cart/items/{$itemId}")
            ->assertNotFound()
            ->assertJsonStructure(['error' => ['code', 'message']]);

        // Item should still exist
        $this->assertDatabaseHas('cart_items', ['id' => $itemId]);
    }

    // ─── Not Found ───────────────────────────────────────────────────────────

    public function test_remove_returns_404_for_non_existent_item(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->deleteJson('/api/cart/items/99999')
            ->assertNotFound();
    }
}
