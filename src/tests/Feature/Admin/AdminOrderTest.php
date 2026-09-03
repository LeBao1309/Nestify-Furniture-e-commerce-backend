<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderShippingAddress;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\Refund;
use App\Models\RefundPayoutDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeSuperAdmin();
        $this->customer = User::factory()->create();
    }

    // ── Happy path ────────────────────────────────────────────────────────────

    public function test_admin_can_close_a_manual_refund_with_a_traceable_reference(): void
    {
        $order = Order::factory()->cancelled()->create(['user_id' => $this->customer->id, 'payment_method' => 'payos']);
        $payment = Payment::create([
            'order_id' => $order->id,
            'gateway' => 'payos',
            'gateway_transaction_id' => 'tx-manual-payout',
            'status' => PaymentStatus::Refunded,
            'amount' => '10000.00',
            'refunded_amount' => '10000.00',
        ]);
        $refund = Refund::create([
            'order_id' => $order->id, 'payment_id' => $payment->id, 'amount' => '10000.00', 'currency' => 'VND',
            'status' => RefundStatus::Requested, 'reason' => 'Legacy cancellation', 'idempotency_key' => 'test-manual-refund',
            'request_fingerprint' => hash('sha256', 'test-manual-refund'), 'requested_at' => now(),
        ]);
        RefundPayoutDetail::create([
            'refund_id' => $refund->id, 'bank_name' => 'MB Bank', 'account_holder_name' => 'BAO LE',
            'account_number' => '0123456789', 'account_number_last4' => '6789', 'status' => 'verified',
            'submitted_at' => now(), 'verified_by' => $this->admin->id, 'verified_at' => now(),
        ]);

        $this->actingAs($this->admin)
            ->postJson("/api/admin/orders/{$order->id}/refund/complete", [
                'reference' => 'PAYOS-REF-001',
                'note' => 'Đã kiểm tra sao kê',
            ])
            ->assertOk()
            ->assertJsonPath('data.external_reference', 'PAYOS-REF-001')
            ->assertJsonPath('data.completed_by.id', $this->admin->id);

        $this->assertNotNull($payment->fresh()->manual_refund_completed_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'refund.succeeded',
        ]);
    }

    public function test_manual_refund_completion_requires_a_reference(): void
    {
        $order = Order::factory()->cancelled()->create(['user_id' => $this->customer->id]);
        $this->actingAs($this->admin)
            ->postJson("/api/admin/orders/{$order->id}/refund/complete", [])
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['reference']]]]);
    }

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

    public function test_admin_order_list_is_limited_to_twelve_rows_per_page(): void
    {
        Order::factory()->count(13)->create();

        $this->actingAs($this->admin)
            ->getJson('/api/admin/orders')
            ->assertOk()
            ->assertJsonCount(12, 'data')
            ->assertJsonPath('meta.pagination.per_page', 12)
            ->assertJsonPath('meta.pagination.last_page', 2);
    }

    public function test_admin_can_search_orders_by_number_customer_or_tracking_while_preserving_filters(): void
    {
        $namedCustomer = User::factory()->create([
            'name' => 'Nguyễn Minh An',
            'email' => 'minh.an@example.com',
        ]);
        $byNumber = Order::factory()->processing()->create([
            'order_number' => 'NES-SEARCH-1001',
            'user_id' => $this->customer->id,
        ]);
        $byCustomer = Order::factory()->paid()->create([
            'order_number' => 'NES-OTHER-1002',
            'user_id' => $namedCustomer->id,
        ]);
        $byTracking = Order::factory()->shipped()->create([
            'order_number' => 'NES-OTHER-1003',
            'user_id' => $this->customer->id,
            'tracking_number' => 'GHN-TRACK-7788',
        ]);
        Order::factory()->create([
            'order_number' => 'NES-UNRELATED-1004',
            'user_id' => $this->customer->id,
        ]);

        $this->actingAs($this->admin)
            ->getJson('/api/admin/orders?q=search-1001')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $byNumber->id);

        $this->actingAs($this->admin)
            ->getJson('/api/admin/orders?q=minh.an%40example.com')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $byCustomer->id);

        $this->actingAs($this->admin)
            ->getJson('/api/admin/orders?q=ghn-track-7788')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $byTracking->id);

        $this->actingAs($this->admin)
            ->getJson('/api/admin/orders?q=nguy%E1%BB%85n&status=processing')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.pagination.page', 1);
    }

    public function test_admin_order_search_rejects_an_excessively_long_query(): void
    {
        $this->actingAs($this->admin)
            ->getJson('/api/admin/orders?q='.str_repeat('a', 101))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['q']]]]);
    }

    public function test_admin_order_resource_exposes_the_order_time_voucher_code_snapshot(): void
    {
        $order = Order::factory()->create([
            'voucher_code' => 'NESTIFY100',
            'discount_amount' => '100000.00',
        ]);

        $this->actingAs($this->admin)
            ->getJson('/api/admin/orders')
            ->assertOk()
            ->assertJsonPath('data.0.id', $order->id)
            ->assertJsonPath('data.0.voucher_code', 'NESTIFY100')
            ->assertJsonPath('data.0.discount_amount', 100000);
    }

    public function test_admin_can_use_the_closed_operational_group_and_see_failure_reason(): void
    {
        $failed = Order::factory()->create(['status' => OrderStatus::DeliveryFailed]);
        Order::factory()->create(['status' => OrderStatus::ReturnedToStore]);
        Order::factory()->cancelled()->create();
        Order::factory()->create(['status' => OrderStatus::Processing]);
        AuditLog::create([
            'user_id' => $this->admin->id,
            'action' => 'order.status_transition',
            'entity_type' => 'order',
            'entity_id' => $failed->id,
            'old_values' => ['status' => 'shipped'],
            'new_values' => ['status' => 'delivery_failed', 'reason' => 'Khách từ chối nhận hàng'],
        ]);

        $this->actingAs($this->admin)
            ->getJson('/api/admin/orders?status_group=closed')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonFragment([
                'id' => $failed->id,
                'delivery_failure_reason' => 'Khách từ chối nhận hàng',
            ]);
    }

    public function test_delivery_failure_requires_an_operational_reason(): void
    {
        $order = Order::factory()->create(['status' => OrderStatus::Shipped]);

        $this->actingAs($this->admin)
            ->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'delivery_failed'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['reason']]]]);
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

    public function test_admin_can_filter_cod_receivable_from_dashboard_queue(): void
    {
        $cod = Order::factory()->create(['payment_method' => 'cod']);
        Payment::create([
            'order_id' => $cod->id,
            'gateway' => 'cod',
            'gateway_transaction_id' => 'cod-dashboard-filter',
            'status' => PaymentStatus::Pending,
            'amount' => $cod->total,
        ]);
        $payos = Order::factory()->create(['payment_method' => 'payos']);
        Payment::create([
            'order_id' => $payos->id,
            'gateway' => 'payos',
            'gateway_transaction_id' => 'payos-dashboard-filter',
            'status' => PaymentStatus::Pending,
            'amount' => $payos->total,
        ]);

        $this->actingAs($this->admin)
            ->getJson('/api/admin/orders?payment_method=cod&payment_status=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $cod->id)
            ->assertJsonPath('data.0.payment.gateway', 'cod')
            ->assertJsonPath('data.0.payment.status', 'pending');
    }

    public function test_payos_pending_queue_excludes_cancelled_legacy_orders_but_keeps_them_discoverable(): void
    {
        $active = Order::factory()->create(['status' => OrderStatus::PendingConfirmation, 'payment_method' => 'payos']);
        $legacy = Order::factory()->cancelled()->create(['payment_method' => 'payos']);
        foreach ([$active, $legacy] as $order) {
            Payment::create([
                'order_id' => $order->id,
                'gateway' => 'payos',
                'status' => PaymentStatus::Pending,
                'amount' => $order->total,
            ]);
        }

        $this->actingAs($this->admin)
            ->getJson('/api/admin/orders?payment_method=payos&payment_status=pending&payment_queue=payos_pending_actionable')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id);

        $this->actingAs($this->admin)
            ->getJson('/api/admin/orders?payment_method=payos&payment_status=pending&payment_queue=legacy_cancelled_pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $legacy->id);
    }

    public function test_admin_can_show_order_detail(): void
    {
        $order = Order::factory()->paid()->create([
            'user_id' => $this->customer->id,
            'payment_method' => 'payos',
        ]);
        OrderItem::factory()->create(['order_id' => $order->id]);
        OrderShippingAddress::create([
            'order_id' => $order->id,
            'recipient_name' => 'Bao Le',
            'phone' => '0901234567',
            'address_line1' => '123 Nguyen Hue',
            'address_line2' => null,
            'city' => 'Quan 1',
            'province' => 'TP. Ho Chi Minh',
            'postal_code' => '700000',
        ]);

        $this->actingAs($this->admin)
            ->getJson("/api/admin/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $order->id)
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.payment_method', 'payos')
            ->assertJsonPath('data.user.id', $this->customer->id)
            ->assertJsonPath('data.user.name', $this->customer->name)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.shipping_address.recipient_name', 'Bao Le')
            ->assertJsonPath('data.shipping_address.address_line1', '123 Nguyen Hue');
    }

    public function test_order_detail_exposes_a_safe_traceable_status_timeline(): void
    {
        $order = Order::factory()->create(['user_id' => $this->customer->id]);
        AuditLog::create([
            'user_id' => $this->admin->id,
            'action' => 'order.status_transition',
            'entity_type' => 'order',
            'entity_id' => $order->id,
            'old_values' => ['status' => 'processing', 'internal_note' => 'must stay private'],
            'new_values' => [
                'status' => 'shipped',
                'carrier_name' => 'GHN',
                'tracking_number' => 'GHN-001',
                'internal_note' => 'must stay private',
            ],
        ]);

        $response = $this->actingAs($this->admin)->getJson("/api/admin/orders/{$order->id}");

        $response->assertOk()
            ->assertJsonPath('data.timeline.0.action', 'order.status_transition')
            ->assertJsonPath('data.timeline.0.from_status', 'processing')
            ->assertJsonPath('data.timeline.0.status', 'shipped')
            ->assertJsonPath('data.timeline.0.carrier_name', 'GHN')
            ->assertJsonPath('data.timeline.0.tracking_number', 'GHN-001')
            ->assertJsonPath('data.timeline.0.actor.id', $this->admin->id)
            ->assertJsonMissing(['internal_note' => 'must stay private']);
    }

    public function test_cancelled_order_detail_exposes_recorded_refund_and_customer_reason(): void
    {
        $order = Order::factory()->cancelled()->create([
            'user_id' => $this->customer->id,
            'payment_method' => 'payos',
            'total' => '10000.00',
        ]);
        $payment = Payment::create([
            'order_id' => $order->id,
            'gateway' => 'payos',
            'gateway_transaction_id' => 'tx-customer-cancel',
            'status' => PaymentStatus::Refunded,
            'amount' => '10000.00',
            'refunded_amount' => '10000.00',
            'raw_response' => [],
        ]);
        AuditLog::create([
            'user_id' => $this->customer->id,
            'action' => 'order.cancel',
            'entity_type' => 'order',
            'entity_id' => $order->id,
            'old_values' => ['status' => 'paid'],
            'new_values' => ['status' => 'cancelled', 'reason' => 'Không còn nhu cầu', 'refund_recorded' => true],
        ]);

        $this->actingAs($this->admin)
            ->getJson("/api/admin/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.payment.id', $payment->id)
            ->assertJsonPath('data.payment.gateway', 'payos')
            ->assertJsonPath('data.payment.status', 'refunded')
            ->assertJsonPath('data.payment.amount', 10000)
            ->assertJsonPath('data.payment.refunded_amount', 10000)
            ->assertJsonPath('data.cancellation.reason', 'Không còn nhu cầu')
            ->assertJsonPath('data.cancellation.refund_recorded', true);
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

    public function test_admin_confirmation_reconciles_a_pending_payos_payment_before_processing(): void
    {
        $order = Order::factory()->create([
            'user_id' => $this->customer->id,
            'status' => OrderStatus::PendingConfirmation,
            'payment_method' => 'payos',
            'total' => '10000.00',
        ]);
        Payment::create([
            'order_id' => $order->id,
            'gateway' => 'payos',
            'status' => PaymentStatus::Pending,
            'amount' => '10000.00',
        ]);
        Http::fake([
            'https://api-merchant.payos.vn/v2/payment-requests/*' => Http::response([
                'code' => '00',
                'data' => [
                    'id' => 'payos-link-admin-confirm',
                    'orderCode' => $order->id,
                    'amount' => 10000,
                    'amountPaid' => 10000,
                    'status' => 'PAID',
                    'transactions' => [[
                        'reference' => 'PAYOS-ADMIN-CONFIRM-001',
                        'code' => '00',
                    ]],
                ],
            ]),
        ]);

        $this->actingAs($this->admin)
            ->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'processing'])
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Processing->value);

        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'status' => PaymentStatus::Paid->value,
            'gateway_transaction_id' => 'PAYOS-ADMIN-CONFIRM-001',
        ]);
        $this->assertDatabaseHas('payment_events', [
            'order_id' => $order->id,
            'gateway_transaction_reference' => 'PAYOS-ADMIN-CONFIRM-001',
        ]);
        Http::assertSentCount(1);
    }

    public function test_admin_confirmation_stays_blocked_when_payos_still_reports_pending(): void
    {
        $order = Order::factory()->create([
            'user_id' => $this->customer->id,
            'status' => OrderStatus::PendingConfirmation,
            'payment_method' => 'payos',
            'total' => '10000.00',
        ]);
        Payment::create([
            'order_id' => $order->id,
            'gateway' => 'payos',
            'status' => PaymentStatus::Pending,
            'amount' => '10000.00',
        ]);
        Http::fake([
            'https://api-merchant.payos.vn/v2/payment-requests/*' => Http::response([
                'code' => '00',
                'data' => [
                    'id' => 'payos-link-still-pending',
                    'orderCode' => $order->id,
                    'amount' => 10000,
                    'amountPaid' => 0,
                    'status' => 'PENDING',
                    'transactions' => [],
                ],
            ]),
        ]);

        $this->actingAs($this->admin)
            ->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'processing'])
            ->assertUnprocessable();

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => OrderStatus::PendingConfirmation->value,
        ]);
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'status' => PaymentStatus::Pending->value,
        ]);
        Http::assertSentCount(1);
    }

    public function test_admin_can_add_shipment_metadata_without_changing_order_status(): void
    {
        $shippedAt = now()->subDay()->startOfSecond();
        $order = Order::factory()->shipped()->create([
            'carrier_name' => 'GHN',
            'tracking_number' => null,
            'shipped_at' => $shippedAt,
        ]);

        $this->actingAs($this->admin)
            ->patchJson("/api/admin/orders/{$order->id}/shipment", [
                'carrier_name' => 'Giao Hàng Nhanh',
                'tracking_number' => 'GHN-101',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'shipped')
            ->assertJsonPath('data.fulfillment.carrier_name', 'Giao Hàng Nhanh')
            ->assertJsonPath('data.fulfillment.tracking_number', 'GHN-101');

        $order->refresh();
        $this->assertSame(OrderStatus::Shipped, $order->status);
        $this->assertTrue($order->shipped_at->equalTo($shippedAt));
        $this->assertDatabaseHas('audit_logs', [
            'entity_type' => 'order',
            'entity_id' => $order->id,
            'action' => 'order.shipment_metadata_updated',
        ]);
    }

    public function test_shipment_metadata_update_is_idempotent_for_an_identical_retry(): void
    {
        $order = Order::factory()->shipped()->create([
            'carrier_name' => 'GHN',
            'tracking_number' => null,
        ]);
        $payload = ['carrier_name' => 'GHN', 'tracking_number' => 'GHN-101'];

        $this->actingAs($this->admin)->patchJson("/api/admin/orders/{$order->id}/shipment", $payload)->assertOk();
        $this->actingAs($this->admin)->patchJson("/api/admin/orders/{$order->id}/shipment", $payload)->assertOk();

        $this->assertSame(1, AuditLog::query()
            ->where('entity_type', 'order')
            ->where('entity_id', $order->id)
            ->where('action', 'order.shipment_metadata_updated')
            ->count());
    }

    public function test_shipment_metadata_update_rejects_non_shipped_orders_and_missing_tracking(): void
    {
        $processing = Order::factory()->processing()->create();

        $this->actingAs($this->admin)
            ->patchJson("/api/admin/orders/{$processing->id}/shipment", [
                'carrier_name' => 'GHN',
                'tracking_number' => 'GHN-101',
            ])
            ->assertConflict();

        $shipped = Order::factory()->shipped()->create(['tracking_number' => null]);
        $this->actingAs($this->admin)
            ->patchJson("/api/admin/orders/{$shipped->id}/shipment", ['carrier_name' => 'GHN'])
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['tracking_number']]]]);

        $this->assertNull($processing->fresh()->tracking_number);
        $this->assertNull($shipped->fresh()->tracking_number);
    }

    public function test_admin_partial_refund_is_rejected_for_current_whole_order_scope(): void
    {
        // Real path: no gateway mock. A PARTIAL refund records money, order stays paid, no restock.
        $order = Order::factory()->create(['status' => OrderStatus::PendingConfirmation, 'payment_method' => 'payos', 'total' => '500000.00']);
        $payment = Payment::create([
            'order_id' => $order->id,
            'gateway' => 'payos',
            'gateway_transaction_id' => 'tx-1',
            'status' => PaymentStatus::Paid,
            'amount' => '500000.00',
            'paid_amount' => '500000.00',
            'refunded_amount' => '0.00',
            'raw_response' => [],
        ]);

        $this->actingAs($this->admin)->withHeader('Idempotency-Key', 'admin-partial-refund-test')
            ->postJson("/api/admin/orders/{$order->id}/refund", ['amount' => 200000, 'reason' => 'Khách đổi ý'])
            ->assertConflict()
            ->assertJsonPath('error.code', 'PARTIAL_REFUND_UNSUPPORTED');
        $this->assertDatabaseCount('refunds', 0);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => OrderStatus::PendingConfirmation->value]);
    }

    public function test_admin_full_refund_cancels_order_and_restocks(): void
    {
        // Real path: a FULL refund cancels the order, restocking inventory + releasing voucher (single restock point).
        $variant = ProductVariant::factory()->create(['stock_quantity' => 8]);
        $order = Order::factory()->create(['status' => OrderStatus::PendingConfirmation, 'payment_method' => 'payos', 'total' => '500000.00']);
        OrderItem::factory()->create([
            'order_id' => $order->id,
            'variant_id' => $variant->id,
            'quantity' => 2,
        ]);
        $payment = Payment::create([
            'order_id' => $order->id,
            'gateway' => 'payos',
            'gateway_transaction_id' => 'tx-2',
            'status' => PaymentStatus::Paid,
            'amount' => '500000.00',
            'paid_amount' => '500000.00',
            'refunded_amount' => '0.00',
            'raw_response' => [],
        ]);

        $this->actingAs($this->admin)->withHeader('Idempotency-Key', 'admin-full-refund-test')
            ->postJson("/api/admin/orders/{$order->id}/refund", ['amount' => 500000, 'reason' => 'Hoàn toàn bộ'])
            ->assertOk()
            ->assertJsonPath('data.status', 'requested')
            ->assertJsonPath('data.amount', 500000);

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => 'paid',
            'refunded_amount' => '0.00',
        ]);
        // Order cancelled and stock returned (8 + 2 = 10).
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => OrderStatus::Cancelled->value]);
        $this->assertDatabaseHas('product_variants', ['id' => $variant->id, 'stock_quantity' => 10]);
        $this->assertDatabaseCount('refunds', 1);

        $this->actingAs($this->admin)->withHeader('Idempotency-Key', 'admin-full-refund-test')
            ->postJson("/api/admin/orders/{$order->id}/refund", ['amount' => 500000, 'reason' => 'Hoàn toàn bộ'])
            ->assertOk()->assertJsonPath('data.status', 'requested');
        $this->assertDatabaseCount('refunds', 1);
        $this->assertDatabaseHas('product_variants', ['id' => $variant->id, 'stock_quantity' => 10]);

        $this->actingAs($this->admin)->withHeader('Idempotency-Key', 'admin-full-refund-test')
            ->postJson("/api/admin/orders/{$order->id}/refund", ['amount' => 500000, 'reason' => 'Lý do khác'])
            ->assertConflict()->assertJsonPath('error.code', 'REFUND_IDEMPOTENCY_CONFLICT');
    }

    public function test_manual_refund_failure_unknown_outcome_and_retry_transitions_are_safe(): void
    {
        $order = Order::factory()->cancelled()->create(['user_id' => $this->customer->id, 'total' => '100000.00']);
        $payment = Payment::create([
            'order_id' => $order->id, 'gateway' => 'payos', 'status' => PaymentStatus::Refunded,
            'amount' => '100000.00', 'paid_amount' => '100000.00', 'refunded_amount' => '100000.00',
        ]);
        $refund = Refund::create([
            'order_id' => $order->id, 'payment_id' => $payment->id, 'amount' => '100000.00',
            'currency' => 'VND', 'status' => RefundStatus::Requested, 'reason' => 'Hoàn toàn bộ',
            'idempotency_key' => 'transition-test', 'request_fingerprint' => hash('sha256', 'transition-test'),
            'requested_at' => now(),
        ]);
        RefundPayoutDetail::create([
            'refund_id' => $refund->id, 'bank_name' => 'MB Bank', 'account_holder_name' => 'BAO LE',
            'account_number' => '0123456789', 'account_number_last4' => '6789', 'status' => 'verified',
            'submitted_at' => now(), 'verified_by' => $this->admin->id, 'verified_at' => now(),
        ]);

        $this->actingAs($this->admin)->postJson("/api/admin/refunds/{$refund->id}/processing")
            ->assertOk()->assertJsonPath('data.status', 'processing');
        $this->actingAs($this->admin)->postJson("/api/admin/refunds/{$refund->id}/failed", ['failure_reason' => 'Ngân hàng từ chối'])
            ->assertOk()->assertJsonPath('data.status', 'failed');
        $this->assertDatabaseHas('refunds', ['id' => $refund->id, 'failed_by' => $this->admin->id, 'failure_reason' => 'Ngân hàng từ chối']);

        $this->actingAs($this->admin)->postJson("/api/admin/refunds/{$refund->id}/processing")
            ->assertOk()->assertJsonPath('data.status', 'processing');
        $this->actingAs($this->admin)->postJson("/api/admin/refunds/{$refund->id}/needs-review", [
            'note' => 'Đã gửi lệnh nhưng chưa nhận được kết quả', 'external_reference' => 'BANK-UNKNOWN-1',
        ])->assertOk()->assertJsonPath('data.status', 'needs_review');

        $this->actingAs($this->admin)->postJson("/api/admin/refunds/{$refund->id}/processing")
            ->assertConflict()->assertJsonPath('error.code', 'REFUND_STATE_CONFLICT');
        $this->actingAs($this->admin)->postJson("/api/admin/refunds/{$refund->id}/complete", [
            'reference' => 'BANK-CONFIRMED-1',
        ])->assertOk()->assertJsonPath('data.status', 'succeeded');
        $this->actingAs($this->admin)->postJson("/api/admin/refunds/{$refund->id}/processing")
            ->assertConflict()->assertJsonPath('error.code', 'REFUND_STATE_CONFLICT');
    }

    // ── Authentication ────────────────────────────────────────────────────────

    public function test_guest_cannot_list_orders(): void
    {
        $this->getJson('/api/admin/orders')->assertUnauthorized();
    }

    public function test_guest_cannot_show_order_detail(): void
    {
        $order = Order::factory()->create();

        $this->getJson("/api/admin/orders/{$order->id}")
            ->assertUnauthorized();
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

    public function test_customer_without_permission_cannot_show_order_detail(): void
    {
        $order = Order::factory()->create();

        $this->actingAs($this->customer)
            ->getJson("/api/admin/orders/{$order->id}")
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

        $this->actingAs($this->admin)->withHeader('Idempotency-Key', 'missing-payment-refund-test')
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

        $this->actingAs($this->admin)->withHeader('Idempotency-Key', 'missing-payment-refund-test')
            ->postJson("/api/admin/orders/{$order->id}/refund", ['amount' => 1000])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_refund_fails_when_amount_exceeds_payment(): void
    {
        $order = Order::factory()->paid()->create();
        Payment::create([
            'order_id' => $order->id,
            'gateway' => 'payos',
            'gateway_transaction_id' => 'tx-2',
            'status' => PaymentStatus::Paid,
            'amount' => '100000.00',
            'paid_amount' => '100000.00',
            'refunded_amount' => '0.00',
            'raw_response' => [],
        ]);

        $this->actingAs($this->admin)->withHeader('Idempotency-Key', 'excess-payment-refund-test')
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

    public function test_show_order_not_found(): void
    {
        $this->actingAs($this->admin)
            ->getJson('/api/admin/orders/999999')
            ->assertNotFound();
    }

    public function test_refund_order_not_found(): void
    {
        $this->actingAs($this->admin)->withHeader('Idempotency-Key', 'missing-order-refund-test')
            ->postJson('/api/admin/orders/999999/refund', ['amount' => 1000])
            ->assertNotFound();
    }
}
