<?php

declare(strict_types=1);

namespace Tests\Feature\Order;

use App\Actions\ReleaseExpiredReservations;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReleaseExpiredReservationsConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_same_expired_order_cannot_release_other_orders_reservations_on_second_execution(): void
    {
        $variant = ProductVariant::factory()->create([
            'stock_quantity' => 10,
            // 3 belong to the expired order; 7 belong to other active orders.
            'reserved_quantity' => 10,
        ]);
        $order = Order::factory()->create([
            'user_id' => User::factory()->verified()->create()->id,
            'status' => OrderStatus::PendingPayment,
            'created_at' => now()->subMinutes(35),
            'updated_at' => now()->subMinutes(35),
        ]);
        OrderItem::factory()->create([
            'order_id' => $order->id,
            'variant_id' => $variant->id,
            'quantity' => 3,
        ]);

        $action = app(ReleaseExpiredReservations::class);
        $action->execute();
        $action->execute(); // simulates a second scheduler arriving after the first claim

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame(
            7,
            $variant->fresh()->reserved_quantity,
            'The second execution must not erase three units reserved by other orders.',
        );
        $this->assertSame(10, $variant->fresh()->stock_quantity);
    }
}
