<?php

declare(strict_types=1);

namespace Tests\Feature\Payment;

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

/**
 * Reconcile is the SYNCHRONOUS fallback for the async PayOS webhook: when the
 * customer returns to /checkout/return, the FE asks the BE to confirm payment by
 * querying PayOS get-payment-link-info directly, so a delayed/undelivered webhook
 * no longer leaves a paid order stuck in pending_payment. It must mark the order
 * Paid + commit inventory exactly once (idempotent with the webhook path).
 */
class PaymentReconcileTest extends TestCase
{
    use RefreshDatabase;

    private const STATUS_ENDPOINT = 'https://api-merchant.payos.vn/v2/payment-requests/*';

    private User $user;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('payment.payos.client_id', 'client-test');
        config()->set('payment.payos.api_key', 'api-test');
        config()->set('payment.payos.checksum_key', 'checksum-secret');

        $this->user = User::factory()->verified()->create();
        $this->order = Order::factory()->create([
            'user_id' => $this->user->id,
            'status' => OrderStatus::PendingPayment,
            'total' => '500000.00',
        ]);
    }

    private function fakePayosStatus(string $status): void
    {
        Http::fake([
            self::STATUS_ENDPOINT => Http::response([
                'code' => '00',
                'desc' => 'success',
                'data' => [
                    'id' => 'link123',
                    'orderCode' => $this->order->id,
                    'amount' => 500000,
                    'amountPaid' => $status === 'PAID' ? 500000 : 0,
                    'amountRemaining' => $status === 'PAID' ? 0 : 500000,
                    'status' => $status,
                    'transactions' => $status === 'PAID' ? [[
                        'reference' => 'FT260824998877',
                        'code' => '00',
                    ]] : [],
                ],
            ], 200),
        ]);
    }

    private function reconcile(?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)
            ->postJson("/api/orders/{$this->order->id}/payment/reconcile");
    }

    public function test_reconcile_marks_order_paid_when_payos_reports_paid(): void
    {
        $this->fakePayosStatus('PAID');

        $this->reconcile()
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Paid->value)
            ->assertJsonPath('meta.payment_status', 'success');

        $this->assertDatabaseHas('orders', [
            'id' => $this->order->id,
            'status' => OrderStatus::Paid->value,
        ]);
        $this->assertDatabaseHas('payments', [
            'order_id' => $this->order->id,
            'gateway' => 'payos',
            'status' => PaymentStatus::Paid->value,
            'gateway_order_code' => $this->order->id,
            'gateway_payment_link_id' => 'link123',
        ]);
        $this->assertDatabaseHas('payment_events', [
            'gateway_transaction_reference' => 'FT260824998877',
            'gateway_order_code' => $this->order->id,
            'gateway_payment_link_id' => 'link123',
        ]);
    }

    public function test_reconcile_accepts_a_paid_lookup_transaction_without_a_webhook_code(): void
    {
        Http::fake([
            self::STATUS_ENDPOINT => Http::response([
                'code' => '00',
                'data' => [
                    'id' => 'link-with-code-less-transaction',
                    'orderCode' => $this->order->id,
                    'amount' => 500000,
                    'amountPaid' => 500000,
                    'status' => 'PAID',
                    'transactions' => [[
                        'reference' => 'FT-CODELESS-001',
                        'amount' => 500000,
                    ]],
                ],
            ]),
        ]);

        $this->reconcile()
            ->assertOk()
            ->assertJsonPath('meta.payment_status', 'success');

        $this->assertDatabaseHas('payment_events', [
            'order_id' => $this->order->id,
            'gateway_transaction_reference' => 'FT-CODELESS-001',
        ]);
    }

    public function test_reconcile_uses_the_unique_payment_link_when_a_paid_lookup_omits_transactions(): void
    {
        Http::fake([
            self::STATUS_ENDPOINT => Http::response([
                'code' => '00',
                'data' => [
                    'id' => '480bfc9a8ac5420d88c39c9c1f9641d8',
                    'orderCode' => $this->order->id,
                    'amount' => 500000,
                    'amountPaid' => 500000,
                    'status' => 'PAID',
                    'transactions' => [],
                ],
            ]),
        ]);

        $this->reconcile()
            ->assertOk()
            ->assertJsonPath('meta.payment_status', 'success');

        $this->assertDatabaseHas('payment_events', [
            'order_id' => $this->order->id,
            'gateway_transaction_reference' => 'payos-link:480bfc9a8ac5420d88c39c9c1f9641d8',
        ]);
    }

    public function test_reconcile_commits_reserved_inventory_on_paid(): void
    {
        $variant = ProductVariant::factory()->create([
            'stock_quantity' => 10,
            'reserved_quantity' => 3,
        ]);
        OrderItem::factory()->create([
            'order_id' => $this->order->id,
            'variant_id' => $variant->id,
            'quantity' => 3,
        ]);
        $this->fakePayosStatus('PAID');

        $this->reconcile()->assertOk();

        $variant->refresh();
        $this->assertSame(7, $variant->stock_quantity);
        $this->assertSame(0, $variant->reserved_quantity);
    }

    public function test_reconcile_persists_paid_after_cancellation_without_recommitting_stock(): void
    {
        $this->order->update(['status' => OrderStatus::Cancelled, 'payment_method' => 'payos']);
        Payment::create([
            'order_id' => $this->order->id,
            'gateway' => 'payos',
            'status' => PaymentStatus::Failed,
            'terminal_reason' => 'reservation_expired',
            'amount' => '500000.00',
            'paid_amount' => 0,
        ]);
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10, 'reserved_quantity' => 0]);
        OrderItem::factory()->create(['order_id' => $this->order->id, 'variant_id' => $variant->id, 'quantity' => 3]);
        $this->fakePayosStatus('PAID');

        $this->reconcile()->assertOk()->assertJsonPath('data.status', OrderStatus::Cancelled->value);
        $this->reconcile()->assertOk()->assertJsonPath('data.status', OrderStatus::Cancelled->value);

        $this->assertDatabaseCount('payment_events', 1);
        $this->assertDatabaseCount('payment_exceptions', 1);
        $this->assertDatabaseHas('payment_exceptions', ['order_id' => $this->order->id, 'type' => 'PAID_AFTER_CANCELLATION', 'status' => 'open']);
        $this->assertSame(10, $variant->fresh()->stock_quantity);
        $this->assertSame(0, $variant->fresh()->reserved_quantity);
    }

    public function test_reconcile_leaves_order_pending_when_payos_reports_pending(): void
    {
        $this->fakePayosStatus('PENDING');

        $this->reconcile()
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::PendingPayment->value)
            ->assertJsonPath('meta.payment_status', 'pending');

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_reconcile_reports_a_terminal_failed_payment_without_cancelling_the_order(): void
    {
        $this->fakePayosStatus('CANCELLED');

        $this->reconcile()
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::PendingPayment->value)
            ->assertJsonPath('meta.payment_status', 'failed');

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseHas('orders', [
            'id' => $this->order->id,
            'status' => OrderStatus::PendingPayment->value,
        ]);
    }

    public function test_reconcile_is_idempotent_after_webhook_already_paid(): void
    {
        Payment::create([
            'order_id' => $this->order->id,
            'gateway' => 'payos',
            'gateway_transaction_id' => (string) $this->order->id,
            'status' => PaymentStatus::Paid->value,
            'amount' => '500000',
            'raw_response' => [],
        ]);
        $this->order->update(['status' => OrderStatus::Paid]);

        $this->reconcile()
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Paid->value)
            ->assertJsonPath('meta.payment_status', 'success');

        // Already settled ⇒ short-circuit, no PayOS call, no duplicate payment.
        $this->assertDatabaseCount('payments', 1);
        Http::assertNothingSent();
    }

    public function test_reconcile_reports_gateway_unavailable_instead_of_false_pending(): void
    {
        Http::fake([
            self::STATUS_ENDPOINT => Http::response(['desc' => 'down'], 500),
        ]);

        $this->reconcile()
            ->assertStatus(503)
            ->assertJsonPath('error.code', 'GATEWAY_UNAVAILABLE');

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_reconcile_reports_gateway_unavailable_on_transport_failure(): void
    {
        Http::fake([
            self::STATUS_ENDPOINT => Http::failedConnection('connection timed out'),
        ]);

        $this->reconcile()
            ->assertStatus(503)
            ->assertJsonPath('error.code', 'GATEWAY_UNAVAILABLE');

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_reconcile_requires_ownership(): void
    {
        $other = User::factory()->verified()->create();
        $this->fakePayosStatus('PAID');

        $this->reconcile($other)->assertStatus(403);
    }

    public function test_reconcile_requires_auth(): void
    {
        $this->fakePayosStatus('PAID');

        $this->postJson("/api/orders/{$this->order->id}/payment/reconcile")
            ->assertStatus(401);
    }
}
