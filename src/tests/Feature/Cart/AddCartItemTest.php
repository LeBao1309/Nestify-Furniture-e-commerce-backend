<?php

declare(strict_types=1);

namespace Tests\Feature\Cart;

use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AddCartItemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    // ─── Authentication ──────────────────────────────────────────────────────

    public function test_guest_cannot_add_item(): void
    {
        $this->postJson('/api/cart/items', ['variant_id' => 1, 'quantity' => 1])
            ->assertUnauthorized();
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_user_can_add_item_to_cart(): void
    {
        $user    = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10, 'price' => 500000]);

        $this->actingAs($user)
            ->postJson('/api/cart/items', [
                'variant_id' => $variant->id,
                'quantity'   => 2,
            ])
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonStructure(['data' => ['id', 'items', 'total']]);

        $this->assertDatabaseHas('cart_items', [
            'variant_id' => $variant->id,
            'quantity'   => 2,
        ]);
    }

    public function test_adding_same_variant_merges_quantity(): void
    {
        $user    = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);

        $this->actingAs($user)->postJson('/api/cart/items', [
            'variant_id' => $variant->id,
            'quantity'   => 2,
        ])->assertOk();

        $this->actingAs($user)->postJson('/api/cart/items', [
            'variant_id' => $variant->id,
            'quantity'   => 3,
        ])->assertOk();

        // Should merge into one item with quantity 5
        $this->actingAs($user)
            ->getJson('/api/cart')
            ->assertJsonCount(1, 'data.items');

        $this->assertDatabaseHas('cart_items', [
            'variant_id' => $variant->id,
            'quantity'   => 5,
        ]);
    }

    public function test_add_item_stores_unit_price_snapshot(): void
    {
        $user    = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['price' => 750000, 'stock_quantity' => 10]);

        $this->actingAs($user)
            ->postJson('/api/cart/items', [
                'variant_id' => $variant->id,
                'quantity'   => 1,
            ])
            ->assertOk();

        $this->assertDatabaseHas('cart_items', [
            'variant_id'          => $variant->id,
            'unit_price_snapshot' => '750000.00',
        ]);
    }

    // ─── Business Rules ──────────────────────────────────────────────────────

    public function test_rejects_adding_item_with_insufficient_stock(): void
    {
        $user    = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->outOfStock()->create();

        $this->actingAs($user)
            ->postJson('/api/cart/items', [
                'variant_id' => $variant->id,
                'quantity'   => 1,
            ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'INSUFFICIENT_STOCK')
            ->assertJsonStructure(['error' => ['code', 'message', 'details']]);
    }

    public function test_rejects_when_total_quantity_exceeds_stock(): void
    {
        $user    = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 5, 'reserved_quantity' => 0]);

        // Add 3 first
        $this->actingAs($user)->postJson('/api/cart/items', [
            'variant_id' => $variant->id,
            'quantity'   => 3,
        ])->assertOk();

        // Try to add 3 more (total 6 > available 5)
        $this->actingAs($user)
            ->postJson('/api/cart/items', [
                'variant_id' => $variant->id,
                'quantity'   => 3,
            ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'INSUFFICIENT_STOCK');
    }

    public function test_rejects_reserved_stock_exceeding_available(): void
    {
        $user    = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 5, 'reserved_quantity' => 3]);

        // Available = 5 - 3 = 2, requesting 3
        $this->actingAs($user)
            ->postJson('/api/cart/items', [
                'variant_id' => $variant->id,
                'quantity'   => 3,
            ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'INSUFFICIENT_STOCK');
    }

    // ─── Validation ──────────────────────────────────────────────────────────

    public function test_validation_fails_without_variant_id(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/cart/items', ['quantity' => 1])
            ->assertUnprocessable();
    }

    public function test_validation_fails_with_zero_quantity(): void
    {
        $user    = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);

        $this->actingAs($user)
            ->postJson('/api/cart/items', ['variant_id' => $variant->id, 'quantity' => 0])
            ->assertUnprocessable();
    }

    public function test_validation_fails_with_non_existent_variant(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/cart/items', ['variant_id' => 99999, 'quantity' => 1])
            ->assertUnprocessable();
    }

    public function test_validation_fails_with_quantity_over_max(): void
    {
        $user    = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 200]);

        $this->actingAs($user)
            ->postJson('/api/cart/items', ['variant_id' => $variant->id, 'quantity' => 101])
            ->assertUnprocessable();
    }

    public function test_validation_fails_with_empty_payload(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/cart/items', [])
            ->assertUnprocessable();
    }
}
