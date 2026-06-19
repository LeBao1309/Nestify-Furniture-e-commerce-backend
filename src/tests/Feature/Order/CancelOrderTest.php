<?php

declare(strict_types=1);

namespace Tests\Feature\Order;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CancelOrderTest extends TestCase
{
    use RefreshDatabase;

    // ─── Authentication ──────────────────────────────────────────────────────

    public function test_guest_cannot_cancel_order(): void
    {
        $this->postJson('/api/orders/1/cancel')
            ->assertUnauthorized();
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_user_can_cancel_pending_payment_order(): void
    {
        $user    = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create([
            'stock_quantity'    => 10,
            'reserved_quantity' => 3,
        ]);

        $order = Order::factory()->create([
            'user_id' => $user->id,
            'status'  => OrderStatus::PendingPayment,
        ]);

        OrderItem::factory()->create([
            'order_id'   => $order->id,
            'variant_id' => $variant->id,
            'quantity'   => 3,
            'unit_price' => 500000,
            'variant_snapshot' => ['sku' => 'TEST', 'name' => 'Test'],
        ]);

        $this->actingAs($user)
            ->postJson("/api/orders/{$order->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        // Order status should be cancelled in DB
        $this->assertDatabaseHas('orders', [
            'id'     => $order->id,
            'status' => 'cancelled',
        ]);

        // Reserved quantity should be released
        $this->assertDatabaseHas('product_variants', [
            'id'                => $variant->id,
            'reserved_quantity' => 0,
        ]);
    }

    // ─── Business Rules ──────────────────────────────────────────────────────

    public function test_cannot_cancel_paid_order(): void
    {
        $user  = User::factory()->verified()->create();
        $order = Order::factory()->paid()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->postJson("/api/orders/{$order->id}/cancel")
            ->assertStatus(422);
    }

    public function test_cannot_cancel_processing_order(): void
    {
        $user  = User::factory()->verified()->create();
        $order = Order::factory()->processing()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->postJson("/api/orders/{$order->id}/cancel")
            ->assertStatus(422);
    }

    public function test_cannot_cancel_shipped_order(): void
    {
        $user  = User::factory()->verified()->create();
        $order = Order::factory()->shipped()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->postJson("/api/orders/{$order->id}/cancel")
            ->assertStatus(422);
    }

    public function test_cannot_cancel_delivered_order(): void
    {
        $user  = User::factory()->verified()->create();
        $order = Order::factory()->delivered()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->postJson("/api/orders/{$order->id}/cancel")
            ->assertStatus(422);
    }

    // ─── Authorization ───────────────────────────────────────────────────────

    public function test_user_cannot_cancel_another_users_order(): void
    {
        $user      = User::factory()->verified()->create();
        $otherUser = User::factory()->verified()->create();
        $order     = Order::factory()->create([
            'user_id' => $otherUser->id,
            'status'  => OrderStatus::PendingPayment,
        ]);

        $this->actingAs($user)
            ->postJson("/api/orders/{$order->id}/cancel")
            ->assertForbidden();
    }

    // ─── Not Found ───────────────────────────────────────────────────────────

    public function test_cancel_non_existent_order_returns_404(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/orders/99999/cancel')
            ->assertNotFound();
    }

    // ─── Response Shape ──────────────────────────────────────────────────────

    public function test_cancel_returns_correct_response_structure(): void
    {
        $user  = User::factory()->verified()->create();
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'status'  => OrderStatus::PendingPayment,
        ]);

        $this->actingAs($user)
            ->postJson("/api/orders/{$order->id}/cancel")
            ->assertOk()
            ->assertJsonStructure(['data' => ['id', 'status', 'total', 'created_at']])
            ->assertJsonMissingPath('data.user_id');
    }
}
