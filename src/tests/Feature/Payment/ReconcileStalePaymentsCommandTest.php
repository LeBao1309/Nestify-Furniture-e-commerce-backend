<?php

declare(strict_types=1);

namespace Tests\Feature\Payment;

use App\Actions\ReleaseExpiredReservations;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ReconcileStalePaymentsCommandTest extends TestCase
{
    use RefreshDatabase;

    private const STATUS_ENDPOINT = 'https://api-merchant.payos.vn/v2/payment-requests/*';

    public function test_stale_paid_order_is_reconciled_once_and_cannot_be_cancelled_by_expiry_sweep(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create([
            'stock_quantity' => 10,
            'reserved_quantity' => 3,
        ]);
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'status' => OrderStatus::PendingPayment,
            'total' => '500000.00',
            'created_at' => now()->subMinutes(15),
            'updated_at' => now()->subMinutes(15),
        ]);
        OrderItem::factory()->create([
            'order_id' => $order->id,
            'variant_id' => $variant->id,
            'quantity' => 3,
        ]);

        Http::fake([
            self::STATUS_ENDPOINT => Http::response([
                'code' => '00',
                'data' => [
                    'orderCode' => $order->id,
                    'amount' => 500000,
                    'amountPaid' => 500000,
                    'status' => 'PAID',
                ],
            ]),
        ]);

        $this->artisan('payments:reconcile-stale')->assertSuccessful();

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'status' => PaymentStatus::Success->value,
        ]);
        $this->assertSame(7, $variant->fresh()->stock_quantity);
        $this->assertSame(0, $variant->fresh()->reserved_quantity);

        // A second scheduled run excludes the settled order and therefore cannot
        // create another payment or commit inventory a second time.
        $this->artisan('payments:reconcile-stale')->assertSuccessful();
        $this->assertDatabaseCount('payments', 1);
        $this->assertSame(7, $variant->fresh()->stock_quantity);
        $this->assertSame(0, $variant->fresh()->reserved_quantity);
        Http::assertSentCount(1);

        // Simulate the later expiry window: even if the timestamp is old enough,
        // the sweep's locked status re-check must preserve the paid order.
        $order->forceFill(['created_at' => now()->subMinutes(35)])->saveQuietly();
        app(ReleaseExpiredReservations::class)->execute();

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertSame(7, $variant->fresh()->stock_quantity);
        $this->assertSame(0, $variant->fresh()->reserved_quantity);
    }
}
