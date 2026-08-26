<?php

declare(strict_types=1);

namespace Tests\Feature\Order;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\Voucher;
use App\Models\VoucherUsage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * When an admin cancels an order via the status endpoint, the inventory and voucher
 * side-effects must be reversed — exactly like the owner cancel() and the expiry sweep.
 */
class AdminCancelReversalTest extends TestCase
{
    use RefreshDatabase;

    private function seedOrder(OrderStatus $status, ProductVariant $variant, Voucher $voucher): Order
    {
        $order = Order::factory()->create([
            'status' => $status,
            'voucher_id' => $voucher->id,
        ]);
        OrderItem::factory()->create([
            'order_id' => $order->id,
            'variant_id' => $variant->id,
            'quantity' => 3,
        ]);
        VoucherUsage::create([
            'voucher_id' => $voucher->id,
            'user_id' => $order->user_id,
            'order_id' => $order->id,
        ]);

        return $order;
    }

    public function test_cancelling_a_pending_order_releases_reservation_and_voucher(): void
    {
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10, 'reserved_quantity' => 3]);
        $voucher = Voucher::factory()->create(['current_usage' => 1]);
        $order = $this->seedOrder(OrderStatus::PendingPayment, $variant, $voucher);

        $this->actingAs($this->makeSuperAdmin())
            ->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'cancelled'])
            ->assertOk();

        $variant->refresh();
        $this->assertSame(10, $variant->stock_quantity, 'physical stock unchanged for a never-paid order');
        $this->assertSame(0, $variant->reserved_quantity, 'reservation must be released');

        $this->assertSame(0, $voucher->fresh()->current_usage, 'voucher use must be refunded');
        $this->assertDatabaseMissing('voucher_usages', ['order_id' => $order->id]);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'cancelled']);
    }

    public function test_cancelling_a_paid_order_restocks_inventory_and_refunds_voucher(): void
    {
        // Paid order: stock was already committed (decremented), reservation cleared.
        $variant = ProductVariant::factory()->create(['stock_quantity' => 7, 'reserved_quantity' => 0]);
        $voucher = Voucher::factory()->create(['current_usage' => 1]);
        $order = $this->seedOrder(OrderStatus::Paid, $variant, $voucher);

        $this->actingAs($this->makeSuperAdmin())
            ->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'cancelled'])
            ->assertOk();

        $variant->refresh();
        $this->assertSame(10, $variant->stock_quantity, 'sold stock must be restocked on cancel');
        $this->assertSame(0, $variant->reserved_quantity);

        $this->assertSame(0, $voucher->fresh()->current_usage);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'cancelled']);
    }

    public function test_failed_cod_shipment_restocks_only_when_returned_then_terminalizes_payment_on_cancel(): void
    {
        $variant = ProductVariant::factory()->create(['stock_quantity' => 7, 'reserved_quantity' => 0]);
        $voucher = Voucher::factory()->create(['current_usage' => 1]);
        $order = $this->seedOrder(OrderStatus::Shipped, $variant, $voucher);
        $order->update(['payment_method' => 'cod']);
        Payment::create([
            'order_id' => $order->id,
            'gateway' => 'cod',
            'status' => PaymentStatus::Pending,
            'amount' => $order->total,
            'paid_amount' => 0,
        ]);
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin)
            ->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'delivery_failed', 'reason' => 'Khách từ chối nhận hàng'])
            ->assertOk();
        $this->assertSame(7, $variant->fresh()->stock_quantity);

        $this->actingAs($admin)
            ->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'returned_to_store'])
            ->assertOk();
        $this->assertSame(10, $variant->fresh()->stock_quantity);

        $this->actingAs($admin)
            ->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'cancelled'])
            ->assertOk();

        $this->assertSame(10, $variant->fresh()->stock_quantity);
        $this->assertSame(1, StockMovement::where('idempotency_key', "order:{$order->id}:restock:{$variant->id}")->count());
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'status' => PaymentStatus::Failed->value,
            'terminal_reason' => 'order_cancelled',
        ]);
        $this->assertSame(0, $voucher->fresh()->current_usage);
    }

    public function test_admin_cancel_of_paid_payos_order_records_full_refund_obligation_and_manual_payout_work(): void
    {
        $variant = ProductVariant::factory()->create(['stock_quantity' => 7, 'reserved_quantity' => 0]);
        $voucher = Voucher::factory()->create(['current_usage' => 1]);
        $order = $this->seedOrder(OrderStatus::Processing, $variant, $voucher);
        $order->update(['payment_method' => 'payos', 'total' => 500000]);
        Payment::create([
            'order_id' => $order->id,
            'gateway' => 'payos',
            'gateway_transaction_id' => 'payos-admin-cancel',
            'status' => PaymentStatus::Paid,
            'amount' => 500000,
            'paid_amount' => 500000,
            'paid_at' => now(),
            'refunded_amount' => 0,
        ]);

        $admin = $this->makeSuperAdmin();
        $this->actingAs($admin)
            ->patchJson("/api/admin/orders/{$order->id}/status", [
                'status' => 'cancelled',
                'reason' => 'Khách yêu cầu hủy trước khi giao',
            ])
            ->assertOk();

        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'status' => PaymentStatus::Paid->value,
            'refunded_amount' => 0,
            'manual_refund_completed_at' => null,
        ]);
        $this->assertDatabaseHas('refunds', [
            'order_id' => $order->id,
            'status' => 'requested',
            'amount' => 500000,
            'reason' => 'Khách yêu cầu hủy trước khi giao',
        ]);
        $this->assertSame(10, $variant->fresh()->stock_quantity);
        $this->assertSame(0, $voucher->fresh()->current_usage);
        $this->actingAs($admin)
            ->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.manual_refunds.count', 1)
            ->assertJsonPath('data.manual_refunds.orders.0.reason', 'Khách yêu cầu hủy trước khi giao');
    }
}
