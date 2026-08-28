<?php

namespace Tests\Feature\Order;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\Refund;
use App\Models\RefundPayoutDetail;
use App\Models\ReturnRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReturnRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_requests_return_for_recent_delivered_order_idempotently(): void
    {
        $customer = User::factory()->verified()->create();
        $order = Order::factory()->delivered()->create(['user_id' => $customer->id, 'delivered_at' => now()->subDay()]);

        $this->actingAs($customer)->postJson("/api/orders/{$order->id}/return-request", ['reason_category' => 'damaged', 'reason' => 'Sản phẩm bị trầy xước khi nhận hàng.'])
            ->assertCreated()->assertJsonPath('data.status', 'requested')->assertJsonPath('data.reason_category', 'damaged');
        $this->actingAs($customer)->postJson("/api/orders/{$order->id}/return-request", ['reason_category' => 'changed_mind', 'reason' => 'Nội dung gửi lại không được ghi đè.'])
            ->assertOk()->assertJsonPath('data.reason_category', 'damaged')->assertJsonPath('data.reason', 'Sản phẩm bị trầy xước khi nhận hàng.');
        $this->assertDatabaseCount('return_requests', 1);
    }

    public function test_return_request_requires_a_supported_reason_category_and_description(): void
    {
        $customer = User::factory()->verified()->create();
        $order = Order::factory()->delivered()->create(['user_id' => $customer->id, 'delivered_at' => now()]);

        $this->actingAs($customer)
            ->postJson("/api/orders/{$order->id}/return-request", ['reason' => 'Sản phẩm cần được đổi trả.'])
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['reason_category']]]]);
        $this->actingAs($customer)
            ->postJson("/api/orders/{$order->id}/return-request", ['reason_category' => 'unsupported', 'reason' => 'Sản phẩm cần được đổi trả.'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_return_request_rejects_wrong_owner_non_delivered_and_expired_orders(): void
    {
        $customer = User::factory()->verified()->create();
        $other = User::factory()->verified()->create();
        $processing = Order::factory()->create(['user_id' => $customer->id, 'status' => 'processing']);
        $expired = Order::factory()->delivered()->create(['user_id' => $customer->id, 'delivered_at' => now()->subDays(8)]);

        $this->actingAs($other)->postJson("/api/orders/{$processing->id}/return-request", ['reason_category' => 'other', 'reason' => 'Không thuộc về khách hàng này.'])->assertNotFound();
        $this->actingAs($customer)->postJson("/api/orders/{$processing->id}/return-request", ['reason_category' => 'other', 'reason' => 'Đơn hàng chưa được giao thành công.'])->assertStatus(409);
        $this->actingAs($customer)->postJson("/api/orders/{$expired->id}/return-request", ['reason_category' => 'other', 'reason' => 'Đơn hàng đã quá thời hạn đổi trả.'])->assertStatus(409);

        $this->actingAs($customer)->getJson("/api/orders/{$expired->id}")
            ->assertOk()
            ->assertJsonPath('data.return_policy.window_days', 7)
            ->assertJsonPath('data.return_policy.can_request', false)
            ->assertJsonPath('data.return_policy.ineligible_reason', 'window_expired');
    }

    public function test_order_detail_exposes_the_server_return_deadline_before_request(): void
    {
        $customer = User::factory()->verified()->create();
        $deliveredAt = now()->subDay()->startOfSecond();
        $order = Order::factory()->delivered()->create([
            'user_id' => $customer->id,
            'delivered_at' => $deliveredAt,
        ]);

        $this->actingAs($customer)->getJson("/api/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.return_policy.can_request', true)
            ->assertJsonPath('data.return_policy.ineligible_reason', null)
            ->assertJsonPath('data.return_policy.eligible_until', $deliveredAt->copy()->addDays(7)->toIso8601String());
    }

    public function test_admin_reviews_request_once_and_audits_decision(): void
    {
        $customer = User::factory()->verified()->create();
        $order = Order::factory()->delivered()->create(['user_id' => $customer->id, 'delivered_at' => now()]);
        $requestId = $this->actingAs($customer)->postJson("/api/orders/{$order->id}/return-request", ['reason_category' => 'not_as_described', 'reason' => 'Sản phẩm không đúng màu đã xác nhận.'])->json('data.id');
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin)->patchJson("/api/admin/return-requests/{$requestId}", [
            'status' => 'approved', 'resolution_note' => 'Đã duyệt, bộ phận vận chuyển sẽ liên hệ.',
        ])->assertOk()->assertJsonPath('data.status', 'approved');
        $this->actingAs($admin)->patchJson("/api/admin/return-requests/{$requestId}", [
            'status' => 'rejected', 'resolution_note' => 'Không được xử lý lần hai.',
        ])->assertStatus(409);
        $this->assertDatabaseHas('audit_logs', ['action' => 'return_request.review', 'entity_id' => $requestId]);
    }

    public function test_approved_return_is_shipped_by_owner_and_received_with_exactly_once_restock(): void
    {
        $customer = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 5, 'reserved_quantity' => 0]);
        $order = Order::factory()->delivered()->create(['user_id' => $customer->id, 'delivered_at' => now()]);
        Payment::create([
            'order_id' => $order->id,
            'gateway' => 'payos',
            'gateway_transaction_id' => 'return-refund-1',
            'status' => 'paid',
            'amount' => $order->total,
            'paid_amount' => $order->total,
            'paid_at' => now(),
        ]);
        OrderItem::factory()->for($order)->for($variant, 'variant')->create(['quantity' => 2]);
        $requestId = $this->actingAs($customer)->postJson("/api/orders/{$order->id}/return-request", [
            'reason_category' => 'damaged',
            'reason' => 'Sản phẩm bị móp khi giao tới nhà.',
        ])->json('data.id');
        $admin = $this->makeSuperAdmin();
        $this->actingAs($admin)->patchJson("/api/admin/return-requests/{$requestId}", [
            'status' => 'approved', 'resolution_note' => 'Đồng ý nhận lại toàn bộ đơn hàng.',
        ])->assertOk();

        $this->actingAs($customer)->patchJson("/api/return-requests/{$requestId}/ship", [
            'return_carrier' => 'GHTK', 'return_tracking_number' => 'RTN-001',
        ])->assertOk()->assertJsonPath('data.status', 'in_transit');
        $this->actingAs($admin)->patchJson("/api/admin/return-requests/{$requestId}/receive", [
            'inspection_note' => 'Đã nhận đủ, sản phẩm có thể bán lại.', 'restock' => true,
        ])->assertOk()->assertJsonPath('data.status', 'received');
        $this->actingAs($admin)->patchJson("/api/admin/return-requests/{$requestId}/receive", [
            'inspection_note' => 'Không được nhập kho lần thứ hai.', 'restock' => true,
        ])->assertStatus(409);

        $this->actingAs($admin)->withHeader('Idempotency-Key', 'return-refund-request-1')->postJson("/api/admin/return-requests/{$requestId}/refund", [
            'reason' => 'Hoàn đủ sau khi nhận hàng đổi trả.',
        ])->assertOk()->assertJsonPath('data.status', 'refund_pending');
        $this->actingAs($admin)->withHeader('Idempotency-Key', 'different-return-refund')->postJson("/api/admin/return-requests/{$requestId}/refund", [
            'reason' => 'Không được hoàn lần hai.',
        ])->assertStatus(409);
        $refund = Refund::where('order_id', $order->id)->latest('id')->firstOrFail();
        RefundPayoutDetail::create([
            'refund_id' => $refund->id, 'bank_name' => 'MB Bank', 'account_holder_name' => 'CUSTOMER',
            'account_number' => '0123456789', 'account_number_last4' => '6789', 'status' => 'verified',
            'submitted_at' => now(), 'verified_by' => $admin->id, 'verified_at' => now(),
        ]);
        $this->actingAs($admin)->postJson("/api/admin/return-requests/{$requestId}/complete", [
            'reference' => 'PAYOS-RETURN-001', 'note' => 'Đã chuyển khoản cho khách.',
        ])->assertOk()->assertJsonPath('data.status', 'completed');

        $this->assertSame(7, $variant->fresh()->stock_quantity);
        $this->assertSame('delivered', $order->fresh()->status->value);
        $this->assertSame('refunded', Payment::where('order_id', $order->id)->first()->status->value);
        $this->assertSame('PAYOS-RETURN-001', Payment::where('order_id', $order->id)->first()->manual_refund_reference);
        $this->assertDatabaseHas('stock_movements', ['idempotency_key' => "return:{$requestId}:restock:{$variant->id}"]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'return_request.receive', 'entity_id' => $requestId]);
    }

    public function test_owner_can_save_return_carrier_before_tracking_is_available(): void
    {
        $customer = User::factory()->verified()->create();
        $order = Order::factory()->delivered()->create(['user_id' => $customer->id, 'delivered_at' => now()]);
        $return = ReturnRequest::create([
            'order_id' => $order->id,
            'user_id' => $customer->id,
            'status' => 'approved',
            'reason_category' => 'other',
            'reason' => 'Khách đã thống nhất gửi lại sản phẩm.',
        ]);

        $this->actingAs($customer)->patchJson("/api/return-requests/{$return->id}/ship", [
            'return_carrier' => 'GHTK',
        ])->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.return_carrier', 'GHTK')
            ->assertJsonPath('data.return_tracking_number', null)
            ->assertJsonPath('data.shipped_at', null);

        $this->actingAs($customer)->patchJson("/api/return-requests/{$return->id}/ship", [
            'return_carrier' => 'GHTK',
            'return_tracking_number' => 'RTN-002',
        ])->assertOk()
            ->assertJsonPath('data.status', 'in_transit')
            ->assertJsonPath('data.return_tracking_number', 'RTN-002');

        $return->refresh();
        $this->assertNotNull($return->shipped_at);
        $this->assertSame('GHTK', $return->return_carrier);

        $shippedAt = $return->shipped_at->copy();
        $this->travel(1)->minute();
        $this->actingAs($customer)->patchJson("/api/return-requests/{$return->id}/ship", [
            'return_carrier' => 'GHTK',
            'return_tracking_number' => 'RTN-002',
        ])->assertOk()
            ->assertJsonPath('data.status', 'in_transit')
            ->assertJsonPath('data.return_tracking_number', 'RTN-002');
        $this->assertTrue($return->fresh()->shipped_at->equalTo($shippedAt));

        $this->actingAs($customer)->patchJson("/api/return-requests/{$return->id}/ship", [
            'return_carrier' => 'GHTK',
            'return_tracking_number' => 'RTN-DIFFERENT',
        ])->assertConflict();
        $this->assertSame('RTN-002', $return->fresh()->return_tracking_number);
    }

    public function test_cod_return_refund_requires_traceable_manual_payout_reference(): void
    {
        $customer = User::factory()->verified()->create();
        $order = Order::factory()->delivered()->create(['user_id' => $customer->id, 'payment_method' => 'cod', 'delivered_at' => now(), 'total' => 500000]);
        Payment::create([
            'order_id' => $order->id, 'gateway' => 'cod', 'gateway_transaction_id' => 'cod-return-1',
            'status' => 'paid', 'amount' => 500000, 'paid_amount' => 500000, 'paid_at' => now(),
        ]);
        $return = ReturnRequest::create([
            'order_id' => $order->id, 'user_id' => $customer->id, 'status' => 'received',
            'reason' => 'Sản phẩm lỗi.', 'inspection_note' => 'Đã nhận hàng lỗi.', 'received_at' => now(),
        ]);
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin)->withHeader('Idempotency-Key', 'cod-return-refund-1')->postJson("/api/admin/return-requests/{$return->id}/refund")->assertOk()
            ->assertJsonPath('data.status', 'refund_pending');
        $refund = Refund::where('order_id', $order->id)->latest('id')->firstOrFail();
        RefundPayoutDetail::create([
            'refund_id' => $refund->id, 'bank_name' => 'ACB', 'account_holder_name' => 'CUSTOMER',
            'account_number' => '9876543210', 'account_number_last4' => '3210', 'status' => 'verified',
            'submitted_at' => now(), 'verified_by' => $admin->id, 'verified_at' => now(),
        ]);
        $this->actingAs($admin)->postJson("/api/admin/return-requests/{$return->id}/complete", [
            'reference' => 'COD-TRANSFER-001',
        ])->assertOk()->assertJsonPath('data.status', 'completed');

        $payment = Payment::where('order_id', $order->id)->first();
        $this->assertSame('refunded', $payment->status->value);
        $this->assertSame('COD-TRANSFER-001', $payment->manual_refund_reference);
    }
}
