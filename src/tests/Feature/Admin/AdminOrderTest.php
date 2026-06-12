<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payment\PaymentGatewayRegistry;
use App\Services\Payment\PayOsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class AdminOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin    = User::factory()->create();
        $this->customer = User::factory()->create();

        Gate::define('manage_orders', fn (User $u) => $u->id === $this->admin->id);
        Gate::define('refund', fn (User $u) => $u->id === $this->admin->id);
    }

    // ── Happy path ────────────────────────────────────────────────────────────

    public function test_admin_can_list_orders(): void
    {
        Order::factory()->count(3)->create();

        $this->actingAs($this->admin)
            ->getJson('/api/admin/orders')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonStructure([
                'data' => [['id', 'status', 'total', 'user', 'created_at']],
                'meta' => ['pagination' => ['total', 'page', 'last_page', 'per_page']],
            ]);
    }

    public function test_admin_can_filter_orders_by_status(): void
    {
        Order::factory()->paid()->create();
        Order::factory()->cancelled()->create();

        $this->actingAs($this->admin)
            ->getJson('/api/admin/orders?status=paid')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'paid');
    }

    public function test_admin_can_update_order_status(): void
    {
        $order = Order::factory()->paid()->create();

        $this->actingAs($this->admin)
            ->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'processing'])
            ->assertOk()
            ->assertJsonPath('data.status', 'processing');

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'processing']);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'order', 'entity_id' => $order->id, 'action' => 'order.status_transition']);
    }

    public function test_admin_can_refund_payment(): void
    {
        $order   = Order::factory()->paid()->create(['total' => '500000.00']);
        $payment = Payment::create([
            'order_id'               => $order->id,
            'gateway'                => 'payos',
            'gateway_transaction_id' => 'tx-1',
            'status'                 => PaymentStatus::Success,
            'amount'                 => '500000.00',
            'refunded_amount'        => '0.00',
            'raw_response'           => [],
        ]);

        $mockGateway = $this->createMock(PayOsGateway::class);
        $mockGateway->method('slug')->willReturn('payos');
        $mockGateway->method('refund')->willReturn(true);

        $registry = new PaymentGatewayRegistry();
        $registry->register($mockGateway);
        $this->app->instance(PaymentGatewayRegistry::class, $registry);

        $this->actingAs($this->admin)
            ->postJson("/api/admin/orders/{$order->id}/refund", ['amount' => 200000, 'reason' => 'Khách đổi ý'])
            ->assertOk()
            ->assertJsonPath('data.order_id', $order->id)
            ->assertJsonPath('data.payment_id', $payment->id)
            ->assertJsonPath('data.status', 'partially_refunded')
            ->assertJsonPath('data.refunded_amount', 200000);

        $this->assertDatabaseHas('payments', [
            'id'              => $payment->id,
            'refunded_amount' => 200000,
            'status'          => 'partially_refunded',
        ]);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'payment', 'entity_id' => $payment->id, 'action' => 'payment.refund']);
    }

    // ── Authentication ────────────────────────────────────────────────────────

    public function test_guest_cannot_list_orders(): void
    {
        $this->getJson('/api/admin/orders')->assertUnauthorized();
    }

    public function test_guest_cannot_update_order_status(): void
    {
        $order = Order::factory()->paid()->create();

        $this->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'processing'])
            ->assertUnauthorized();
    }

    public function test_guest_cannot_refund_payment(): void
    {
        $order = Order::factory()->paid()->create();

        $this->postJson("/api/admin/orders/{$order->id}/refund", ['amount' => 1000])
            ->assertUnauthorized();
    }

    // ── Authorization ─────────────────────────────────────────────────────────

    public function test_customer_without_permission_cannot_list_orders(): void
    {
        $this->actingAs($this->customer)
            ->getJson('/api/admin/orders')
            ->assertForbidden();
    }

    public function test_customer_without_permission_cannot_update_order_status(): void
    {
        $order = Order::factory()->paid()->create();

        $this->actingAs($this->customer)
            ->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'processing'])
            ->assertForbidden();
    }

    public function test_customer_without_permission_cannot_refund_payment(): void
    {
        $order = Order::factory()->paid()->create();

        $this->actingAs($this->customer)
            ->postJson("/api/admin/orders/{$order->id}/refund", ['amount' => 1000])
            ->assertForbidden();
    }

    // ── Validation ────────────────────────────────────────────────────────────

    public function test_update_order_status_fails_with_invalid_status_value(): void
    {
        $order = Order::factory()->paid()->create();

        $this->actingAs($this->admin)
            ->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'paid'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_refund_fails_without_amount(): void
    {
        $order = Order::factory()->paid()->create();

        $this->actingAs($this->admin)
            ->postJson("/api/admin/orders/{$order->id}/refund", [])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    // ── Business rules ────────────────────────────────────────────────────────

    public function test_update_order_status_fails_with_invalid_transition(): void
    {
        $order = Order::factory()->delivered()->create();

        $this->actingAs($this->admin)
            ->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'cancelled'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonPath('error.message', 'Không thể chuyển từ delivered sang cancelled.');
    }

    public function test_refund_fails_when_payment_not_found(): void
    {
        $order = Order::factory()->paid()->create();

        $this->actingAs($this->admin)
            ->postJson("/api/admin/orders/{$order->id}/refund", ['amount' => 1000])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_refund_fails_when_amount_exceeds_payment(): void
    {
        $order   = Order::factory()->paid()->create();
        Payment::create([
            'order_id'               => $order->id,
            'gateway'                => 'payos',
            'gateway_transaction_id' => 'tx-2',
            'status'                 => PaymentStatus::Success,
            'amount'                 => '100000.00',
            'refunded_amount'        => '0.00',
            'raw_response'           => [],
        ]);

        $this->actingAs($this->admin)
            ->postJson("/api/admin/orders/{$order->id}/refund", ['amount' => 200000])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'REFUND_EXCEEDS_PAYMENT');
    }

    // ── Not found ─────────────────────────────────────────────────────────────

    public function test_update_order_status_not_found(): void
    {
        $this->actingAs($this->admin)
            ->patchJson('/api/admin/orders/999999/status', ['status' => 'processing'])
            ->assertNotFound();
    }

    public function test_refund_order_not_found(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/api/admin/orders/999999/refund', ['amount' => 1000])
            ->assertNotFound();
    }
}
