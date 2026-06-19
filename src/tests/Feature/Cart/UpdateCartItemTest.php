<?php

declare(strict_types=1);

namespace Tests\Feature\Cart;

use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class UpdateCartItemTest extends TestCase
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

    public function test_guest_cannot_update_cart_item(): void
    {
        $this->patchJson('/api/cart/items/1', ['quantity' => 2])
            ->assertUnauthorized();
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_user_can_update_cart_item_quantity(): void
    {
        $user    = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10, 'price' => 300000]);
        $itemId  = $this->addItemToCart($user, $variant, 1);

        $this->actingAs($user)
            ->patchJson("/api/cart/items/{$itemId}", ['quantity' => 5])
            ->assertOk()
            ->assertJsonStructure(['data' => ['id', 'items', 'total']]);

        $this->assertDatabaseHas('cart_items', ['id' => $itemId, 'quantity' => 5]);
    }

    public function test_update_returns_correct_response_structure(): void
    {
        $user    = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10, 'price' => 200000]);
        $itemId  = $this->addItemToCart($user, $variant, 1);

        $this->actingAs($user)
            ->patchJson("/api/cart/items/{$itemId}", ['quantity' => 4])
            ->assertOk()
            ->assertJsonPath('data.total', 800000.0);
    }

    // ─── Business Rules ──────────────────────────────────────────────────────

    public function test_update_fails_with_insufficient_stock(): void
    {
        $user    = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 3]);
        $itemId  = $this->addItemToCart($user, $variant, 1);

        $this->actingAs($user)
            ->patchJson("/api/cart/items/{$itemId}", ['quantity' => 5])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'INSUFFICIENT_STOCK')
            ->assertJsonStructure(['error' => ['code', 'message', 'details']]);
    }

    // ─── Authorization (Ownership) ───────────────────────────────────────────

    public function test_user_cannot_update_other_users_cart_item(): void
    {
        $user1   = User::factory()->verified()->create();
        $user2   = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);
        $itemId  = $this->addItemToCart($user1, $variant, 1);

        $this->actingAs($user2)
            ->patchJson("/api/cart/items/{$itemId}", ['quantity' => 2])
            ->assertNotFound()
            ->assertJsonStructure(['error' => ['code', 'message']]);
    }

    public function test_update_returns_404_for_non_existent_item(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->patchJson('/api/cart/items/99999', ['quantity' => 2])
            ->assertNotFound();
    }

    // ─── Validation ──────────────────────────────────────────────────────────

    public function test_validation_fails_with_zero_quantity(): void
    {
        $user    = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);
        $itemId  = $this->addItemToCart($user, $variant, 1);

        $this->actingAs($user)
            ->patchJson("/api/cart/items/{$itemId}", ['quantity' => 0])
            ->assertUnprocessable();
    }

    public function test_validation_fails_without_quantity(): void
    {
        $user    = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);
        $itemId  = $this->addItemToCart($user, $variant, 1);

        $this->actingAs($user)
            ->patchJson("/api/cart/items/{$itemId}", [])
            ->assertUnprocessable();
    }
}
