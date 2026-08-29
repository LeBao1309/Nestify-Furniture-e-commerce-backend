<?php

declare(strict_types=1);

namespace Tests\Feature\Order;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShowOrderTest extends TestCase
{
    use RefreshDatabase;

    // ─── Authentication ──────────────────────────────────────────────────────

    public function test_guest_cannot_view_order(): void
    {
        $this->getJson('/api/orders/1')
            ->assertUnauthorized();
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_user_can_view_own_order(): void
    {
        $user = User::factory()->verified()->create();
        $order = Order::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->getJson("/api/orders/{$order->id}")
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['id', 'status', 'subtotal', 'discount_amount', 'total', 'items', 'shipping_address', 'created_at'],
            ])
            ->assertJsonPath('data.id', $order->id);
    }

    public function test_delivered_order_item_reports_a_review_from_any_purchase_of_the_product(): void
    {
        $user = User::factory()->verified()->create();
        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
        $reviewedOrder = Order::factory()->delivered()->create(['user_id' => $user->id]);
        $currentOrder = Order::factory()->delivered()->create(['user_id' => $user->id]);
        OrderItem::factory()->create(['order_id' => $currentOrder->id, 'variant_id' => $variant->id]);
        $review = Review::factory()->create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'order_id' => $reviewedOrder->id,
        ]);

        $this->actingAs($user)
            ->getJson("/api/orders/{$currentOrder->id}")
            ->assertOk()
            ->assertJsonPath('data.items.0.product_id', $product->id)
            ->assertJsonPath('data.items.0.review.id', $review->id);
    }

    // ─── Authorization ───────────────────────────────────────────────────────

    public function test_user_cannot_view_another_users_order(): void
    {
        $user = User::factory()->verified()->create();
        $otherUser = User::factory()->verified()->create();
        $order = Order::factory()->create(['user_id' => $otherUser->id]);

        $this->actingAs($user)
            ->getJson("/api/orders/{$order->id}")
            ->assertForbidden();
    }

    // ─── Not Found ───────────────────────────────────────────────────────────

    public function test_returns_404_for_non_existent_order(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->getJson('/api/orders/99999')
            ->assertNotFound();
    }

    // ─── Response Shape ──────────────────────────────────────────────────────

    public function test_show_returns_correct_response_structure(): void
    {
        $user = User::factory()->verified()->create();
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'subtotal' => 500000,
            'total' => 500000,
        ]);

        $this->actingAs($user)
            ->getJson("/api/orders/{$order->id}")
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['id', 'status', 'subtotal', 'discount_amount', 'total', 'notes', 'items', 'shipping_address', 'created_at'],
            ])
            ->assertJsonMissingPath('data.user_id')
            ->assertJsonMissingPath('data.voucher_id');
    }
}
