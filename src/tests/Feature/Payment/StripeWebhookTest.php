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
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StripeWebhookTest extends TestCase
{
    use RefreshDatabase;

    private Order $order;

    private const SECRET = 'whsec_test_secret';

    protected function setUp(): void
    {
        parent::setUp();

        config(['payment.stripe.webhook_secret' => self::SECRET]);
        config(['payment.stripe.webhook_tolerance' => 300]);

        $user        = User::factory()->create();
        $this->order = Order::factory()->create([
            'user_id' => $user->id,
            'status'  => OrderStatus::PendingPayment,
            'total'   => '500000.00',
        ]);
    }

    private function eventJson(string $type = 'payment_intent.succeeded', string $intentId = 'pi_test_1'): string
    {
        return json_encode([
            'type' => $type,
            'data' => ['object' => [
                'id'              => $intentId,
                'amount_received' => 50000000,
                'metadata'        => ['order_id' => $this->order->id],
            ]],
        ]);
    }

    private function postSigned(string $payload, ?string $signature = null, ?int $timestamp = null): TestResponse
    {
        $timestamp ??= time();
        $signature ??= hash_hmac('sha256', "{$timestamp}.{$payload}", self::SECRET);

        return $this->call(
            'POST',
            '/api/webhooks/payment/stripe',
            [],
            [],
            [],
            ['HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}", 'CONTENT_TYPE' => 'application/json'],
            $payload,
        );
    }

    public function test_valid_success_callback_marks_order_as_paid(): void
    {
        $this->postSigned($this->eventJson())
            ->assertOk()
            ->assertJsonPath('data.received', true);

        $this->assertDatabaseHas('payments', [
            'order_id'               => $this->order->id,
            'gateway'                => 'stripe',
            'gateway_transaction_id' => 'pi_test_1',
            'status'                 => PaymentStatus::Success->value,
        ]);
        $this->assertDatabaseHas('orders', [
            'id'     => $this->order->id,
            'status' => OrderStatus::Paid->value,
        ]);
    }

    public function test_successful_payment_commits_reserved_inventory(): void
    {
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10, 'reserved_quantity' => 3]);
        OrderItem::factory()->create(['order_id' => $this->order->id, 'variant_id' => $variant->id, 'quantity' => 3]);

        $this->postSigned($this->eventJson())->assertOk();

        $variant->refresh();
        $this->assertSame(7, $variant->stock_quantity);
        $this->assertSame(0, $variant->reserved_quantity);
    }

    public function test_duplicate_callback_is_idempotent(): void
    {
        $payload = $this->eventJson();
        $this->postSigned($payload)->assertOk();
        $this->postSigned($payload)->assertOk();

        $this->assertDatabaseCount('payments', 1);
    }

    public function test_invalid_signature_returns_400(): void
    {
        $this->postSigned($this->eventJson(), signature: 'deadbeef')
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'PAYMENT_SIGNATURE_INVALID');

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseHas('orders', [
            'id'     => $this->order->id,
            'status' => OrderStatus::PendingPayment->value,
        ]);
    }

    public function test_replayed_old_timestamp_is_rejected(): void
    {
        $this->postSigned($this->eventJson(), timestamp: time() - 1000)
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'PAYMENT_SIGNATURE_INVALID');
    }

    public function test_failed_event_records_payment_but_keeps_order_pending(): void
    {
        $this->postSigned($this->eventJson(type: 'payment_intent.payment_failed'))->assertOk();

        $this->assertDatabaseHas('payments', [
            'order_id' => $this->order->id,
            'status'   => PaymentStatus::Failed->value,
        ]);
        $this->assertDatabaseHas('orders', [
            'id'     => $this->order->id,
            'status' => OrderStatus::PendingPayment->value,
        ]);
    }

    public function test_webhook_endpoint_requires_no_auth_token(): void
    {
        $this->postSigned($this->eventJson(type: 'payment_intent.payment_failed'))->assertOk();
    }
}
