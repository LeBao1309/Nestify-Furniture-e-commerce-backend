<?php

declare(strict_types=1);

namespace Tests\Feature\Cart;

use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ShowCartTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    public function test_guest_cannot_view_cart(): void
    {
        $this->getJson('/api/cart')
            ->assertUnauthorized();
    }

    public function test_authenticated_user_sees_empty_cart(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->getJson('/api/cart')
            ->assertOk()
            ->assertJsonStructure(['data' => ['id', 'items', 'total']])
            ->assertJsonCount(0, 'data.items')
            ->assertJsonPath('data.total', 0.0);
    }

    public function test_authenticated_user_sees_cart_with_items(): void
    {
        $user    = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['price' => 500000, 'stock_quantity' => 10]);

        // Add item to cart
        $this->actingAs($user)->postJson('/api/cart/items', [
            'variant_id' => $variant->id,
            'quantity'   => 2,
        ]);

        $this->actingAs($user)
            ->getJson('/api/cart')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'items' => [['id', 'variant', 'quantity', 'unit_price_snapshot', 'subtotal']],
                    'total',
                ],
            ]);
    }

    public function test_cart_returns_correct_total(): void
    {
        $user    = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['price' => 250000, 'stock_quantity' => 10]);

        $this->actingAs($user)->postJson('/api/cart/items', [
            'variant_id' => $variant->id,
            'quantity'   => 3,
        ]);

        $this->actingAs($user)
            ->getJson('/api/cart')
            ->assertOk()
            ->assertJsonPath('data.total', 750000.0);
    }

    public function test_cart_does_not_expose_user_id(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->getJson('/api/cart')
            ->assertOk()
            ->assertJsonMissingPath('data.user_id');
    }
}
