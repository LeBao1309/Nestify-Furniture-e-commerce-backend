<?php

declare(strict_types=1);

namespace Tests\Feature\Order;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommerceCoreOrderFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->staff = $this->makeSuperAdmin(User::factory()->verified()->create());
    }

    public function test_cod_is_committed_on_confirmation_and_collected_only_on_delivery(): void
    {
        [$order, $payment, $variant] = $this->codOrder();

        $this->actingAs($this->staff)
            ->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'processing'])
            ->assertOk()
            ->assertJsonPath('data.status', 'processing')
            ->assertJsonPath('data.payment.status', 'pending');

        $this->assertDatabaseHas('product_variants', [
            'id' => $variant->id, 'stock_quantity' => 8, 'reserved_quantity' => 0,
        ]);

        $this->actingAs($this->staff)
            ->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'shipped', 'carrier_name' => 'Nestify Delivery'])
            ->assertOk();

        $this->actingAs($this->staff)
            ->postJson("/api/admin/orders/{$order->id}/collect-cod", ['collected_amount' => 400000])
            ->assertOk()
            ->assertJsonPath('data.status', 'delivered')
            ->assertJsonPath('data.payment.status', 'paid')
            ->assertJsonPath('data.payment.paid_amount', 400000);

        $payment->refresh();
        $this->assertSame(PaymentStatus::Paid, $payment->status);
        $this->assertSame('400000.00', $payment->paid_amount);
        $this->assertSame($this->staff->id, $payment->confirmed_by);
        $this->assertNotNull($payment->paid_at);
    }

    public function test_cod_amount_mismatch_has_no_side_effect(): void
    {
        [$order, $payment] = $this->codOrder(OrderStatus::Shipped, committed: true);

        $this->actingAs($this->staff)
            ->postJson("/api/admin/orders/{$order->id}/collect-cod", ['collected_amount' => 399999])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'COD_AMOUNT_MISMATCH');

        $this->assertSame(OrderStatus::Shipped, $order->fresh()->status);
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
    }

    public function test_legacy_delivered_cod_pending_can_be_collected_without_reopening_fulfillment(): void
    {
        [$order, $payment] = $this->codOrder(OrderStatus::Delivered, committed: true);
        $deliveredAt = now()->subDay();
        $order->update(['delivered_at' => $deliveredAt]);

        $this->actingAs($this->staff)
            ->postJson("/api/admin/orders/{$order->id}/collect-cod", ['collected_amount' => 400000])
            ->assertOk()
            ->assertJsonPath('data.status', 'delivered')
            ->assertJsonPath('data.payment.status', 'paid');

        $this->assertSame($deliveredAt->toDateTimeString(), $order->fresh()->delivered_at->toDateTimeString());
        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'entity_type' => 'order',
            'entity_id' => $order->id,
            'action' => 'order.cod_collected',
        ]);
    }

    public function test_shipped_cannot_cancel_until_failed_delivery_returns_to_store(): void
    {
        [$order, , $variant] = $this->codOrder(OrderStatus::Shipped, committed: true);

        $this->actingAs($this->staff)
            ->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'cancelled'])
            ->assertStatus(422);

        foreach (['delivery_failed', 'returned_to_store', 'cancelled'] as $status) {
            $this->actingAs($this->staff)
                ->patchJson("/api/admin/orders/{$order->id}/status", ['status' => $status] + ($status === 'delivery_failed' ? ['reason' => 'Khách từ chối nhận hàng'] : []))
                ->assertOk()
                ->assertJsonPath('data.status', $status);
        }

        $this->assertDatabaseHas('product_variants', [
            'id' => $variant->id, 'stock_quantity' => 10, 'reserved_quantity' => 0,
        ]);
    }

    /** @return array{Order, Payment, ProductVariant} */
    private function codOrder(OrderStatus $status = OrderStatus::PendingConfirmation, bool $committed = false): array
    {
        $customer = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create([
            'stock_quantity' => $committed ? 8 : 10,
            'reserved_quantity' => $committed ? 0 : 2,
            'price' => 200000,
        ]);
        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'status' => $status,
            'payment_method' => 'cod',
            'subtotal' => 400000,
            'discount_amount' => 0,
            'total' => 400000,
        ]);
        OrderItem::factory()->create([
            'order_id' => $order->id,
            'variant_id' => $variant->id,
            'quantity' => 2,
            'unit_price' => 200000,
        ]);
        $payment = Payment::create([
            'order_id' => $order->id,
            'gateway' => 'cod',
            'gateway_transaction_id' => null,
            'status' => PaymentStatus::Pending,
            'amount' => 400000,
            'paid_amount' => 0,
        ]);

        return [$order, $payment, $variant];
    }
}
