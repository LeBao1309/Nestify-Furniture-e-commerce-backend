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
use Tests\TestCase;

class PayosWebhookTest extends TestCase
{
    use RefreshDatabase;

    private Order $order;

    private const CHECKSUM_KEY = 'test_checksum_key';

    protected function setUp(): void
    {
        parent::setUp();

        config(['payment.payos.checksum_key' => self::CHECKSUM_KEY]);

        $user = User::factory()->verified()->create();
        $this->order = Order::factory()->create([
            'user_id' => $user->id,
            'status' => OrderStatus::PendingPayment,
            'total' => '500000.00',
        ]);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Build a webhook payload matching PayOS's real nested envelope:
     * { code, desc, success, data: {...}, signature } where `signature` is an
     * HMAC-SHA256 over the `data` object's fields (sorted alphabetically,
     * joined as key=value&...).
     *
     * @param  array<string, mixed>  $dataOverrides  merged into the inner `data` object
     * @param  array<string, mixed>  $rootOverrides  merged into the outer envelope
     */
    private function buildPayload(array $dataOverrides = [], array $rootOverrides = []): array
    {
        $data = array_merge([
            'orderCode' => $this->order->id,
            'amount' => 500000,
            'description' => "Don hang #{$this->order->id}",
            'accountNumber' => '12345678',
            'reference' => 'TF230204212323',
            'transactionDateTime' => '2026-06-24 18:25:00',
            'currency' => 'VND',
            'paymentLinkId' => '124c33293c43417ab7879e14c8d9eb18',
            'code' => '00',
            'desc' => 'success',
            'counterAccountBankId' => '',
            'counterAccountBankName' => '',
            'counterAccountName' => '',
            'counterAccountNumber' => '',
            'virtualAccountName' => '',
            'virtualAccountNumber' => '',
        ], $dataOverrides);

        return array_merge([
            'code' => '00',
            'desc' => 'success',
            'success' => true,
            'data' => $data,
            'signature' => $this->signData($data),
        ], $rootOverrides);
    }

    /**
     * Reproduce PayOS's data-object signature.
     *
     * @param  array<string, mixed>  $data
     */
    private function signData(array $data): string
    {
        ksort($data);
        $payload = collect($data)->map(fn ($v, $k) => "{$k}=".($v ?? ''))->implode('&');

        return hash_hmac('sha256', $payload, self::CHECKSUM_KEY);
    }

    // ── Happy path ────────────────────────────────────────────────────────────

    public function test_valid_success_callback_marks_order_as_paid(): void
    {
        $payload = $this->buildPayload();

        $this->postJson('/api/webhooks/payment/payos', $payload)
            ->assertOk()
            ->assertJsonPath('data.received', true);

        $this->assertDatabaseHas('payments', [
            'order_id' => $this->order->id,
            'gateway' => 'payos',
            'gateway_transaction_id' => 'TF230204212323',
            'gateway_order_code' => $this->order->id,
            'gateway_payment_link_id' => '124c33293c43417ab7879e14c8d9eb18',
            'status' => PaymentStatus::Paid->value,
        ]);
        $this->assertDatabaseHas('payment_events', [
            'gateway_transaction_reference' => 'TF230204212323',
            'gateway_order_code' => $this->order->id,
            'gateway_payment_link_id' => '124c33293c43417ab7879e14c8d9eb18',
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $this->order->id,
            'status' => OrderStatus::Paid->value,
        ]);
    }

    public function test_successful_payment_commits_reserved_inventory(): void
    {
        // 3 units were reserved at checkout; on payment they should leave stock for good.
        $variant = ProductVariant::factory()->create([
            'stock_quantity' => 10,
            'reserved_quantity' => 3,
        ]);
        OrderItem::factory()->create([
            'order_id' => $this->order->id,
            'variant_id' => $variant->id,
            'quantity' => 3,
        ]);

        $this->postJson('/api/webhooks/payment/payos', $this->buildPayload())->assertOk();

        $variant->refresh();
        $this->assertSame(7, $variant->stock_quantity, 'stock_quantity should be decremented by the sold qty');
        $this->assertSame(0, $variant->reserved_quantity, 'reservation should be released on commit');
    }

    public function test_duplicate_success_callback_does_not_double_commit_inventory(): void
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

        $payload = $this->buildPayload();
        $this->postJson('/api/webhooks/payment/payos', $payload)->assertOk();
        $this->postJson('/api/webhooks/payment/payos', $payload)->assertOk();

        $variant->refresh();
        $this->assertSame(7, $variant->stock_quantity);
        $this->assertSame(0, $variant->reserved_quantity);
    }

    public function test_expiry_winner_keeps_a_late_success_webhook_from_committing_released_stock(): void
    {
        $this->order->update([
            'status' => OrderStatus::PendingConfirmation,
            'payment_method' => 'payos',
        ]);
        $this->order->forceFill(['created_at' => now()->subMinutes(35)])->saveQuietly();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10, 'reserved_quantity' => 3]);
        OrderItem::factory()->create([
            'order_id' => $this->order->id,
            'variant_id' => $variant->id,
            'quantity' => 3,
        ]);
        Payment::create([
            'order_id' => $this->order->id,
            'gateway' => 'payos',
            'status' => PaymentStatus::Pending,
            'amount' => '500000.00',
        ]);

        app(ReleaseExpiredReservations::class)->execute();
        $this->postJson('/api/webhooks/payment/payos', $this->buildPayload())->assertOk();

        $this->assertSame(OrderStatus::Cancelled, $this->order->fresh()->status);
        $this->assertDatabaseHas('payments', [
            'order_id' => $this->order->id,
            'status' => PaymentStatus::Paid->value,
            'terminal_reason' => 'paid_after_cancellation',
        ]);
        $this->assertDatabaseHas('payment_events', ['order_id' => $this->order->id, 'event_type' => 'payment_succeeded']);
        $this->assertDatabaseHas('payment_exceptions', ['order_id' => $this->order->id, 'type' => 'PAID_AFTER_CANCELLATION', 'status' => 'open']);
        $this->postJson('/api/webhooks/payment/payos', $this->buildPayload())->assertOk();
        $this->assertDatabaseCount('payment_events', 1);
        $this->assertDatabaseCount('payment_exceptions', 1);
        $this->assertSame(10, $variant->fresh()->stock_quantity);
        $this->assertSame(0, $variant->fresh()->reserved_quantity);
    }

    public function test_valid_failed_callback_creates_payment_but_does_not_change_order_status(): void
    {
        $payload = $this->buildPayload(['code' => '01', 'desc' => 'failed']);

        $this->postJson('/api/webhooks/payment/payos', $payload)->assertOk();

        $this->assertDatabaseHas('payments', [
            'order_id' => $this->order->id,
            'status' => PaymentStatus::Failed->value,
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $this->order->id,
            'status' => OrderStatus::PendingPayment->value,
        ]);
    }

    // ── Idempotency ───────────────────────────────────────────────────────────

    public function test_duplicate_callback_is_idempotent(): void
    {
        $payload = $this->buildPayload();

        $this->postJson('/api/webhooks/payment/payos', $payload)->assertOk();
        $this->postJson('/api/webhooks/payment/payos', $payload)->assertOk();

        $this->assertDatabaseCount('payments', 1);
    }

    // ── Security ──────────────────────────────────────────────────────────────

    public function test_invalid_signature_returns_400(): void
    {
        $payload = $this->buildPayload();
        $payload['signature'] = 'tampered_signature_value';

        $this->postJson('/api/webhooks/payment/payos', $payload)
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'PAYMENT_SIGNATURE_INVALID');

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseHas('orders', [
            'id' => $this->order->id,
            'status' => OrderStatus::PendingPayment->value,
        ]);
    }

    public function test_missing_signature_returns_400(): void
    {
        $payload = $this->buildPayload();
        unset($payload['signature']);

        $this->postJson('/api/webhooks/payment/payos', $payload)
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'PAYMENT_SIGNATURE_INVALID');
    }

    // ── Webhook accessible without auth ──────────────────────────────────────

    public function test_webhook_endpoint_requires_no_auth_token(): void
    {
        $payload = $this->buildPayload(['code' => '99', 'desc' => 'unknown']);

        // No actingAs — unauthenticated request must reach the handler (not 401)
        $this->postJson('/api/webhooks/payment/payos', $payload)
            ->assertOk();
    }

    public function test_signed_payos_webhook_registration_probe_is_acknowledged_without_creating_payment_data(): void
    {
        $payload = $this->buildPayload([
            'orderCode' => 123,
            'amount' => 3000,
            'description' => 'VQRIO123',
            'reference' => 'TF230204212323',
        ]);

        $this->postJson('/api/webhooks/payment/payos', $payload)
            ->assertOk()
            ->assertJsonPath('data.received', true);

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('payment_events', 0);
        $this->assertSame(OrderStatus::PendingPayment, $this->order->fresh()->status);
    }

    // ── Response shape ────────────────────────────────────────────────────────

    public function test_success_callback_returns_correct_response_structure(): void
    {
        $payload = $this->buildPayload();

        $this->postJson('/api/webhooks/payment/payos', $payload)
            ->assertOk()
            ->assertJsonStructure(['data' => ['received']]);
    }
}
