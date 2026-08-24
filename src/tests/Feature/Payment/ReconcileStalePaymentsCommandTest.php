<?php

declare(strict_types=1);

namespace Tests\Feature\Payment;

use App\Actions\ReleaseExpiredReservations;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ReconcileStalePaymentsCommandTest extends TestCase
{
    use RefreshDatabase;

    private const STATUS_ENDPOINT = 'https://api-merchant.payos.vn/v2/payment-requests/*';

    public function test_legacy_cancelled_pending_payment_is_closed_only_after_payos_reports_failure(): void
    {
        $order = Order::factory()->create([
            'status' => OrderStatus::Cancelled,
            'payment_method' => 'payos',
            'total' => '500000.00',
            'created_at' => now()->subDays(2),
        ]);
        $payment = Payment::create([
            'order_id' => $order->id,
            'gateway' => 'payos',
            'status' => PaymentStatus::Pending,
            'amount' => $order->total,
        ]);
        Http::fake([
            self::STATUS_ENDPOINT => Http::response([
                'code' => '00',
                'data' => [
                    'orderCode' => $order->id,
                    'amount' => (int) $order->total,
                    'amountPaid' => 0,
                    'status' => 'CANCELLED',
                    'paymentLinkId' => 'plink-legacy-cancelled',
                    'transactions' => [],
                ],
            ]),
        ]);

        $this->artisan('payments:reconcile-stale')->assertSuccessful();

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame(PaymentStatus::Failed, $payment->fresh()->status);
        $this->assertSame('gateway_failed', $payment->fresh()->terminal_reason);
        $this->assertNotNull($payment->fresh()->reconciled_at);
        $this->assertDatabaseCount('payment_events', 0);
    }

    public function test_legacy_cancelled_pending_payment_becomes_a_repairable_exception_when_payos_reports_paid(): void
    {
        $order = Order::factory()->create([
            'status' => OrderStatus::Cancelled,
            'payment_method' => 'payos',
            'total' => '500000.00',
            'created_at' => now()->subDays(2),
        ]);
        Payment::create([
            'order_id' => $order->id,
            'gateway' => 'payos',
            'status' => PaymentStatus::Pending,
            'amount' => $order->total,
        ]);
        Http::fake([
            self::STATUS_ENDPOINT => Http::response([
                'code' => '00',
                'data' => [
                    'orderCode' => $order->id,
                    'amount' => (int) $order->total,
                    'amountPaid' => (int) $order->total,
                    'status' => 'PAID',
                    'paymentLinkId' => 'plink-legacy-paid',
                    'transactions' => [['reference' => 'FT-LEGACY-PAID', 'amount' => (int) $order->total, 'code' => '00']],
                ],
            ]),
        ]);

        $this->artisan('payments:reconcile-stale')->assertSuccessful();
        $this->artisan('payments:reconcile-stale')->assertSuccessful();

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertDatabaseCount('payment_events', 1);
        $this->assertDatabaseCount('payment_exceptions', 1);
        $this->assertDatabaseHas('payment_exceptions', [
            'order_id' => $order->id,
            'type' => 'PAID_AFTER_CANCELLATION',
            'status' => 'open',
        ]);
    }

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
                    'paymentLinkId' => 'plink-stale-paid',
                    'transactions' => [['reference' => 'FT-STALE-PAID', 'amount' => 500000, 'code' => '00']],
                ],
            ]),
        ]);

        $this->artisan('payments:reconcile-stale')->assertSuccessful();

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'status' => PaymentStatus::Paid->value,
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

    public function test_expiry_winner_prevents_a_late_paid_callback_from_committing_released_stock(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10, 'reserved_quantity' => 2]);
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'status' => OrderStatus::PendingConfirmation,
            'payment_method' => 'payos',
            'total' => '500000.00',
            'created_at' => now()->subMinutes(35),
        ]);
        OrderItem::factory()->create(['order_id' => $order->id, 'variant_id' => $variant->id, 'quantity' => 2]);
        Payment::create([
            'order_id' => $order->id,
            'gateway' => 'payos',
            'status' => PaymentStatus::Pending,
            'amount' => '500000.00',
        ]);

        app(ReleaseExpiredReservations::class)->execute();
        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame(0, $variant->fresh()->reserved_quantity);

        Http::fake([
            self::STATUS_ENDPOINT => Http::response([
                'code' => '00',
                'data' => [
                    'orderCode' => $order->id,
                    'amount' => 500000,
                    'amountPaid' => 500000,
                    'status' => 'PAID',
                    'paymentLinkId' => 'plink-late-paid',
                    'transactions' => [['reference' => 'FT-LATE-PAID', 'amount' => 500000, 'code' => '00']],
                ],
            ]),
        ]);
        $this->actingAs($user)->postJson("/api/orders/{$order->id}/payment/reconcile", ['gateway' => 'payos'])
            ->assertOk()
            ->assertJsonPath('meta.payment_status', 'success');

        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'status' => PaymentStatus::Paid->value,
            'terminal_reason' => 'paid_after_cancellation',
        ]);
        $this->assertDatabaseHas('payment_events', ['gateway_transaction_reference' => 'FT-LATE-PAID']);
        $this->assertDatabaseHas('payment_exceptions', ['order_id' => $order->id, 'type' => 'PAID_AFTER_CANCELLATION', 'status' => 'open']);
        $this->assertSame(10, $variant->fresh()->stock_quantity);
        $this->assertSame(0, $variant->fresh()->reserved_quantity);
    }
}
