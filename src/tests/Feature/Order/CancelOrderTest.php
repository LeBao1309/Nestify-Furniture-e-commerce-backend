<?php

declare(strict_types=1);

namespace Tests\Feature\Order;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderCancelledByCustomer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherUsage;
use App\Notifications\OrderCancelledNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CancelOrderTest extends TestCase
{
    use RefreshDatabase;

    // ─── Authentication ──────────────────────────────────────────────────────

    public function test_guest_cannot_cancel_order(): void
    {
        $this->postJson('/api/orders/1/cancel')
            ->assertUnauthorized();
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_user_can_cancel_pending_payment_order(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create([
            'stock_quantity' => 10,
            'reserved_quantity' => 3,
        ]);

        $order = Order::factory()->create([
            'user_id' => $user->id,
            'status' => OrderStatus::PendingPayment,
        ]);

        OrderItem::factory()->create([
            'order_id' => $order->id,
            'variant_id' => $variant->id,
            'quantity' => 3,
            'unit_price' => 500000,
            'variant_snapshot' => ['sku' => 'TEST', 'name' => 'Test'],
        ]);

        $this->actingAs($user)
            ->postJson("/api/orders/{$order->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        // Order status should be cancelled in DB
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'cancelled',
        ]);

        // Reserved quantity should be released
        $this->assertDatabaseHas('product_variants', [
            'id' => $variant->id,
            'reserved_quantity' => 0,
        ]);
    }

    public function test_repeated_cancel_is_idempotent_and_dispatches_once(): void
    {
        Event::fake([OrderCancelledByCustomer::class]);
        $user = User::factory()->verified()->create();
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'status' => OrderStatus::PendingPayment,
        ]);

        $this->actingAs($user)->postJson("/api/orders/{$order->id}/cancel")->assertOk();
        $this->actingAs($user)->postJson("/api/orders/{$order->id}/cancel")->assertOk();

        $this->assertDatabaseCount('audit_logs', 1);
        Event::assertDispatchedTimes(OrderCancelledByCustomer::class, 1);
    }

    // ─── Pre-shipment cancel (paid/processing) ───────────────────────────────

    /** Build an order + one item on $variant, with an optional captured payment. */
    private function orderWithItem(User $user, ProductVariant $variant, string $state, int $qty, float $total, bool $withPayment): Order
    {
        $order = Order::factory()->{$state}()->create(['user_id' => $user->id, 'total' => $total]);

        OrderItem::factory()->create([
            'order_id' => $order->id,
            'variant_id' => $variant->id,
            'quantity' => $qty,
            'unit_price' => $total / $qty,
            'variant_snapshot' => ['sku' => 'TEST', 'name' => 'Test'],
        ]);

        if ($withPayment) {
            Payment::create([
                'order_id' => $order->id,
                'gateway' => 'payos',
                'gateway_transaction_id' => 'tx-'.$order->id,
                'status' => PaymentStatus::Paid,
                'amount' => $total,
                'paid_amount' => $total,
                'refunded_amount' => 0,
                'raw_response' => [],
            ]);
        }

        return $order;
    }

    public function test_cancelling_a_paid_order_restocks_and_records_a_refund(): void
    {
        Event::fake([OrderCancelledByCustomer::class]);

        $user = User::factory()->verified()->create();
        // A paid order already committed stock (3 sold out of an original 10).
        $variant = ProductVariant::factory()->create(['stock_quantity' => 7, 'reserved_quantity' => 0]);
        $order = $this->orderWithItem($user, $variant, 'paid', 3, 1_500_000, withPayment: true);

        $this->actingAs($user)
            ->postJson("/api/orders/{$order->id}/cancel", ['reason' => 'Đổi ý'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        // Sold units returned to physical stock.
        $this->assertDatabaseHas('product_variants', ['id' => $variant->id, 'stock_quantity' => 10]);
        // Refund obligation recorded; payout remains a separate manual completion.
        $this->assertDatabaseHas('refunds', ['order_id' => $order->id, 'status' => 'requested', 'amount' => 1_500_000]);
        // Reason captured for the admin.
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.cancel', 'entity_id' => $order->id]);

        Event::assertDispatched(OrderCancelledByCustomer::class, fn ($e) => $e->order->id === $order->id && $e->refundOwed === true);
    }

    public function test_cancelling_a_cod_processing_order_restocks_without_a_refund(): void
    {
        Event::fake([OrderCancelledByCustomer::class]);

        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 8, 'reserved_quantity' => 0]);
        // COD order sits in `processing` with no Payment row.
        $order = $this->orderWithItem($user, $variant, 'processing', 2, 800_000, withPayment: false);

        $this->actingAs($user)
            ->postJson("/api/orders/{$order->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertDatabaseHas('product_variants', ['id' => $variant->id, 'stock_quantity' => 10]);
        $this->assertDatabaseMissing('payments', ['order_id' => $order->id]);

        Event::assertDispatched(OrderCancelledByCustomer::class, fn ($e) => $e->refundOwed === false);
    }

    public function test_cancelling_a_paid_order_notifies_refund_staff(): void
    {
        Notification::fake();

        // A user who can process refunds (role → permission pivot the listener queries).
        $refundPerm = Permission::create(['slug' => 'refund', 'display_name' => 'Process Refunds']);
        $role = Role::create(['name' => 'refund_staff', 'display_name' => 'Refund Staff']);
        $role->permissions()->attach($refundPerm->id);
        $staff = User::factory()->verified()->create();
        $staff->roles()->attach($role->id);

        $customer = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 7, 'reserved_quantity' => 0]);
        $order = $this->orderWithItem($customer, $variant, 'paid', 3, 1_500_000, withPayment: true);

        $this->actingAs($customer)->postJson("/api/orders/{$order->id}/cancel")->assertOk();

        Notification::assertSentTo($staff, OrderCancelledNotification::class);
    }

    public function test_releases_the_voucher_hold_on_cancel(): void
    {
        $user = User::factory()->verified()->create();
        $variant = ProductVariant::factory()->create(['stock_quantity' => 7, 'reserved_quantity' => 0]);
        $voucher = Voucher::factory()->create(['current_usage' => 1, 'max_usage_total' => 10]);
        $order = $this->orderWithItem($user, $variant, 'paid', 1, 500_000, withPayment: true);
        $order->update(['voucher_id' => $voucher->id]);
        VoucherUsage::create(['voucher_id' => $voucher->id, 'user_id' => $user->id, 'order_id' => $order->id]);

        $this->actingAs($user)->postJson("/api/orders/{$order->id}/cancel")->assertOk();

        $this->assertDatabaseMissing('voucher_usages', ['voucher_id' => $voucher->id, 'order_id' => $order->id]);
        $this->assertDatabaseHas('vouchers', ['id' => $voucher->id, 'current_usage' => 0]);
    }

    // ─── Business Rules (blocked states) ─────────────────────────────────────

    public function test_cannot_cancel_shipped_order(): void
    {
        $user = User::factory()->verified()->create();
        $order = Order::factory()->shipped()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->postJson("/api/orders/{$order->id}/cancel")
            ->assertStatus(422);
    }

    public function test_cannot_cancel_delivered_order(): void
    {
        $user = User::factory()->verified()->create();
        $order = Order::factory()->delivered()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->postJson("/api/orders/{$order->id}/cancel")
            ->assertStatus(422);
    }

    // ─── Authorization ───────────────────────────────────────────────────────

    public function test_user_cannot_cancel_another_users_order(): void
    {
        $user = User::factory()->verified()->create();
        $otherUser = User::factory()->verified()->create();
        $order = Order::factory()->create([
            'user_id' => $otherUser->id,
            'status' => OrderStatus::PendingPayment,
        ]);

        $this->actingAs($user)
            ->postJson("/api/orders/{$order->id}/cancel")
            ->assertForbidden();
    }

    // ─── Not Found ───────────────────────────────────────────────────────────

    public function test_cancel_non_existent_order_returns_404(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/orders/99999/cancel')
            ->assertNotFound();
    }

    // ─── Response Shape ──────────────────────────────────────────────────────

    public function test_cancel_returns_correct_response_structure(): void
    {
        $user = User::factory()->verified()->create();
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'status' => OrderStatus::PendingPayment,
        ]);

        $this->actingAs($user)
            ->postJson("/api/orders/{$order->id}/cancel")
            ->assertOk()
            ->assertJsonStructure(['data' => ['id', 'status', 'total', 'created_at']])
            ->assertJsonMissingPath('data.user_id');
    }
}
