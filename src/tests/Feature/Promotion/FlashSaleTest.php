<?php

namespace Tests\Feature\Promotion;

use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FlashSaleTest extends TestCase
{
    use RefreshDatabase;

    private function checkout(User $user, Address $address, ProductVariant $variant, int $quantity = 1)
    {
        $cart = Cart::firstOrCreate(['user_id' => $user->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'variant_id' => $variant->id,
            'quantity' => $quantity,
            'unit_price_snapshot' => $variant->sale_price,
        ]);

        return $this->actingAs($user)->withHeader('Idempotency-Key', 'flash-sale-'.str()->uuid())->postJson('/api/orders', [
            'address_id' => $address->id,
            'source' => 'cart',
            'payment_method' => 'cod',
        ]);
    }

    public function test_checkout_atomically_allocates_flash_quota_and_exposes_remaining_quantity(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);
        $variant = ProductVariant::factory()->create([
            'price' => 1000000,
            'sale_price' => 700000,
            'sale_starts_at' => now()->subMinute(),
            'sale_ends_at' => now()->addHour(),
            'flash_sale_enabled' => true,
            'flash_sale_stock' => 3,
            'flash_sale_limit_per_order' => 2,
            'stock_quantity' => 10,
        ]);

        $response = $this->checkout($user, $address, $variant, 2)
            ->assertCreated()
            ->assertJsonPath('data.total', 1400000);

        $this->assertDatabaseHas('flash_sale_allocations', [
            'order_id' => $response->json('data.id'),
            'variant_id' => $variant->id,
            'quantity' => 2,
            'status' => 'allocated',
        ]);
        $this->assertSame(2, $variant->fresh()->flash_sale_reserved_quantity);
        $this->getJson("/api/products/{$variant->product->slug}")
            ->assertOk()
            ->assertJsonPath('data.variants.0.is_flash_sale', true)
            ->assertJsonPath('data.variants.0.flash_sale_remaining', 1)
            ->assertJsonPath('data.variants.0.flash_sale_limit_per_order', 2);
    }

    public function test_flash_sale_limit_or_exhausted_quota_rejects_checkout_without_partial_side_effects(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);
        $variant = ProductVariant::factory()->create([
            'price' => 1000000,
            'sale_price' => 700000,
            'sale_starts_at' => now()->subMinute(),
            'sale_ends_at' => now()->addHour(),
            'flash_sale_enabled' => true,
            'flash_sale_stock' => 2,
            'flash_sale_reserved_quantity' => 1,
            'flash_sale_limit_per_order' => 1,
            'stock_quantity' => 10,
        ]);

        $this->checkout($user, $address, $variant, 2)
            ->assertConflict()
            ->assertJsonPath('error.code', 'FLASH_SALE_UNAVAILABLE');

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(1, $variant->fresh()->flash_sale_reserved_quantity);
        $this->assertSame(0, $variant->fresh()->reserved_quantity);
    }

    public function test_cancelling_order_releases_flash_quota_exactly_once(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);
        $variant = ProductVariant::factory()->create([
            'price' => 1000000,
            'sale_price' => 700000,
            'sale_starts_at' => now()->subMinute(),
            'sale_ends_at' => now()->addHour(),
            'flash_sale_enabled' => true,
            'flash_sale_stock' => 2,
            'flash_sale_limit_per_order' => 1,
            'stock_quantity' => 10,
        ]);
        $orderId = $this->checkout($user, $address, $variant)->assertCreated()->json('data.id');

        $this->actingAs($user)->postJson("/api/orders/{$orderId}/cancel")->assertOk();
        $this->actingAs($user)->postJson("/api/orders/{$orderId}/cancel")->assertOk();

        $this->assertSame(0, $variant->fresh()->flash_sale_reserved_quantity);
        $this->assertDatabaseHas('flash_sale_allocations', [
            'order_id' => $orderId,
            'variant_id' => $variant->id,
            'status' => 'released',
        ]);
    }

    public function test_admin_cannot_enable_incomplete_flash_sale_or_reduce_below_allocated_quantity(): void
    {
        $variant = ProductVariant::factory()->create([
            'price' => 1000000,
            'flash_sale_reserved_quantity' => 2,
        ]);
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin)->patchJson("/api/admin/variants/{$variant->id}", [
            'flash_sale_enabled' => true,
        ])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['fields' => ['flash_sale_enabled']]]]);

        $this->actingAs($admin)->patchJson("/api/admin/variants/{$variant->id}", [
            'flash_sale_stock' => 1,
        ])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['fields' => ['flash_sale_stock']]]]);
    }
}
