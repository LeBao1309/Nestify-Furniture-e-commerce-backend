<?php

declare(strict_types=1);

namespace Tests\Feature\Payment;

use App\Enums\OrderStatus;
use App\Exceptions\GatewayUnavailableException;
use App\Models\Order;
use App\Models\User;
use App\Services\Payment\PaymentGatewayRegistry;
use App\Services\Payment\PayOsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreatePaymentSessionTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = User::factory()->verified()->create();
        $this->order = Order::factory()->create([
            'user_id' => $this->customer->id,
            'status' => OrderStatus::PendingPayment,
            'total' => '500000.00',
        ]);
    }

    // ── Happy path ────────────────────────────────────────────────────────────

    public function test_customer_can_create_payment_session(): void
    {
        config(['payment.payos.return_url' => 'https://nestify.test/checkout/return']);
        $mockGateway = $this->createMock(PayOsGateway::class);
        $mockGateway->method('slug')->willReturn('payos');
        $mockGateway->expects($this->once())
            ->method('createSession')
            ->with(
                $this->callback(fn (Order $order) => $order->is($this->order)),
                'https://nestify.test/checkout/return?order_id='.$this->order->id,
            )
            ->willReturn([
                'payment_url' => 'https://pay.payos.vn/web/test123',
                'order_code' => $this->order->id,
                'payment_link_id' => 'plink_test123',
            ]);

        $registry = new PaymentGatewayRegistry;
        $registry->register($mockGateway);
        $this->app->instance(PaymentGatewayRegistry::class, $registry);

        $this->actingAs($this->customer)
            ->postJson("/api/orders/{$this->order->id}/payment-session", [
                'gateway' => 'payos',
                'return_url' => 'https://attacker.example/phishing',
            ])
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['payment_url', 'gateway', 'expires_at'],
            ])
            ->assertJsonPath('data.gateway', 'payos');
    }

    public function test_repeated_request_reuses_the_active_session_without_calling_gateway_again(): void
    {
        $mockGateway = $this->createMock(PayOsGateway::class);
        $mockGateway->method('slug')->willReturn('payos');
        $mockGateway->expects($this->once())
            ->method('createSession')
            ->willReturn([
                'payment_url' => 'https://pay.payos.vn/web/retry-safe',
                'order_code' => $this->order->id,
                'payment_link_id' => 'plink_retry',
            ]);

        $registry = new PaymentGatewayRegistry;
        $registry->register($mockGateway);
        $this->app->instance(PaymentGatewayRegistry::class, $registry);

        $payload = [
            'gateway' => 'payos',
            'return_url' => 'https://example.com/checkout/return?order_id='.$this->order->id,
        ];

        $first = $this->actingAs($this->customer)
            ->postJson("/api/orders/{$this->order->id}/payment-session", $payload)
            ->assertOk();

        $second = $this->actingAs($this->customer)
            ->postJson("/api/orders/{$this->order->id}/payment-session", $payload)
            ->assertOk();

        $this->assertSame($first->json('data.payment_url'), $second->json('data.payment_url'));
        $this->assertSame($first->json('data.expires_at'), $second->json('data.expires_at'));
        $this->assertDatabaseHas('orders', [
            'id' => $this->order->id,
            'payment_url' => 'https://pay.payos.vn/web/retry-safe',
        ]);
    }

    public function test_unknown_create_outcome_recovers_existing_provider_session(): void
    {
        $mockGateway = $this->createMock(PayOsGateway::class);
        $mockGateway->method('slug')->willReturn('payos');
        $mockGateway->expects($this->once())->method('createSession')->willThrowException(new GatewayUnavailableException('payos'));
        $mockGateway->expects($this->once())->method('recoverSession')->willReturn([
            'payment_url' => 'https://pay.payos.vn/web/recovered',
            'order_code' => $this->order->id,
            'payment_link_id' => 'plink_recovered',
        ]);
        $registry = new PaymentGatewayRegistry;
        $registry->register($mockGateway);
        $this->app->instance(PaymentGatewayRegistry::class, $registry);

        $this->actingAs($this->customer)->postJson("/api/orders/{$this->order->id}/payment-session", ['gateway' => 'payos'])
            ->assertOk()->assertJsonPath('data.payment_url', 'https://pay.payos.vn/web/recovered');
        $this->assertDatabaseHas('orders', ['id' => $this->order->id, 'payment_url' => 'https://pay.payos.vn/web/recovered']);
    }

    // ── Authentication ────────────────────────────────────────────────────────

    public function test_guest_cannot_create_payment_session(): void
    {
        $this->postJson("/api/orders/{$this->order->id}/payment-session", [
            'gateway' => 'payos',
            'return_url' => 'https://example.com/callback',
        ])->assertUnauthorized();
    }

    // ── Validation ────────────────────────────────────────────────────────────

    public function test_payment_session_fails_without_gateway(): void
    {
        $this->actingAs($this->customer)
            ->postJson("/api/orders/{$this->order->id}/payment-session", [
                'return_url' => 'https://example.com/callback',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonPath('error.details.fields.gateway.0', 'The gateway field is required.');
    }

    public function test_payment_session_fails_with_invalid_gateway(): void
    {
        $this->actingAs($this->customer)
            ->postJson("/api/orders/{$this->order->id}/payment-session", [
                'gateway' => 'invalid_gateway',
                'return_url' => 'https://example.com/callback',
            ])
            ->assertUnprocessable();
    }

    public function test_payment_session_does_not_require_a_client_return_url(): void
    {
        $mockGateway = $this->createMock(PayOsGateway::class);
        $mockGateway->method('slug')->willReturn('payos');
        $mockGateway->method('createSession')->willReturn([
            'payment_url' => 'https://pay.payos.vn/web/server-owned-return',
            'order_code' => $this->order->id,
            'payment_link_id' => 'plink_server_return',
        ]);
        $registry = new PaymentGatewayRegistry;
        $registry->register($mockGateway);
        $this->app->instance(PaymentGatewayRegistry::class, $registry);

        $this->actingAs($this->customer)
            ->postJson("/api/orders/{$this->order->id}/payment-session", [
                'gateway' => 'payos',
            ])
            ->assertOk();
    }

    public function test_payment_session_ignores_a_client_return_url(): void
    {
        $mockGateway = $this->createMock(PayOsGateway::class);
        $mockGateway->method('slug')->willReturn('payos');
        $mockGateway->method('createSession')->willReturn([
            'payment_url' => 'https://pay.payos.vn/web/ignored-client-return',
            'order_code' => $this->order->id,
            'payment_link_id' => 'plink_ignore_return',
        ]);
        $registry = new PaymentGatewayRegistry;
        $registry->register($mockGateway);
        $this->app->instance(PaymentGatewayRegistry::class, $registry);

        $this->actingAs($this->customer)
            ->postJson("/api/orders/{$this->order->id}/payment-session", [
                'gateway' => 'payos',
                'return_url' => 'not-a-url',
            ])
            ->assertOk();
    }

    // ── Authorization ─────────────────────────────────────────────────────────

    public function test_other_user_cannot_create_payment_session_for_another_users_order(): void
    {
        $otherUser = User::factory()->verified()->create();

        $this->actingAs($otherUser)
            ->postJson("/api/orders/{$this->order->id}/payment-session", [
                'gateway' => 'payos',
                'return_url' => 'https://example.com/callback',
            ])
            ->assertForbidden();
    }

    // ── Business rules ────────────────────────────────────────────────────────

    public function test_payment_session_fails_when_order_already_paid(): void
    {
        $this->order->update(['status' => OrderStatus::Paid]);

        $this->actingAs($this->customer)
            ->postJson("/api/orders/{$this->order->id}/payment-session", [
                'gateway' => 'payos',
                'return_url' => 'https://example.com/callback',
            ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'ORDER_ALREADY_PAID');
    }

    public function test_payment_session_fails_when_order_not_found(): void
    {
        $this->actingAs($this->customer)
            ->postJson('/api/orders/99999/payment-session', [
                'gateway' => 'payos',
                'return_url' => 'https://example.com/callback',
            ])
            ->assertNotFound();
    }

    // ── Response shape ────────────────────────────────────────────────────────

    public function test_payment_session_returns_correct_response_structure(): void
    {
        $mockGateway = $this->createMock(PayOsGateway::class);
        $mockGateway->method('slug')->willReturn('payos');
        $mockGateway->method('createSession')->willReturn([
            'payment_url' => 'https://pay.payos.vn/web/abc',
            'order_code' => $this->order->id,
            'payment_link_id' => 'plink_response',
        ]);

        $registry = new PaymentGatewayRegistry;
        $registry->register($mockGateway);
        $this->app->instance(PaymentGatewayRegistry::class, $registry);

        $response = $this->actingAs($this->customer)
            ->postJson("/api/orders/{$this->order->id}/payment-session", [
                'gateway' => 'payos',
                'return_url' => 'https://example.com/callback',
            ])
            ->assertOk()
            ->assertJsonStructure(['data' => ['payment_url', 'gateway', 'expires_at']]);

        $this->assertStringStartsWith('https://', $response->json('data.payment_url'));
        $this->assertNotNull($response->json('data.expires_at'));

        $response->assertJsonMissingPath('data.password');
        $response->assertJsonMissingPath('data.gateway_transaction_id');
    }
}
