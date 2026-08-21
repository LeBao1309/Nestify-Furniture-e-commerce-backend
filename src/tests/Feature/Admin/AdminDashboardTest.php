<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\ReviewStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\AuditLog;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_aggregated_stats(): void
    {
        $products = Product::factory()->count(3)->create();

        $firstPaidOrder = Order::factory()->paid()->create(['total' => '100000.00']);
        $secondPaidOrder = Order::factory()->paid()->create(['total' => '50000.00']);
        foreach ([[$firstPaidOrder, '100000.00'], [$secondPaidOrder, '50000.00']] as [$order, $amount]) {
            Payment::create([
                'order_id' => $order->id,
                'gateway' => 'payos',
                'gateway_transaction_id' => 'dashboard-'.$order->id,
                'status' => 'paid',
                'amount' => $amount,
                'paid_amount' => $amount,
                'paid_at' => now(),
            ]);
        }
        Order::factory()->create(['status' => OrderStatus::PendingPayment, 'total' => '999.00']); // excluded from revenue
        Order::factory()->create(['status' => OrderStatus::Cancelled, 'total' => '777.00']);      // excluded from revenue

        // Pending review needs a delivered order; pin its order (total 0) + product so it
        // doesn't perturb the revenue / product counts asserted below.
        $deliveredOrder = Order::factory()->delivered()->create(['total' => '0.00']);
        Review::factory()->create([
            'status'     => ReviewStatus::Pending,
            'order_id'   => $deliveredOrder->id,
            'product_id' => $products->first()->id,
        ]);

        $this->actingAs($this->makeSuperAdmin())
            ->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.orders.total', 5)
            ->assertJsonPath('data.orders.paid', 2)
            ->assertJsonPath('data.orders.pending_payment', 1)
            ->assertJsonPath('data.orders.cancelled', 1)
            ->assertJsonPath('data.orders.delivered', 1)
            ->assertJsonPath('data.revenue', 150000)
            ->assertJsonPath('data.finance.cash_collected', 150000)
            ->assertJsonPath('data.finance.net_revenue', 150000)
            ->assertJsonPath('data.catalog.products', 3)
            ->assertJsonPath('data.pending_reviews', 1)
            ->assertJsonStructure(['data' => ['orders', 'revenue', 'catalog' => ['products', 'active_products'], 'customers', 'pending_reviews']]);
    }

    public function test_guest_cannot_access_dashboard(): void
    {
        $this->getJson('/api/admin/dashboard')->assertUnauthorized();
    }

    public function test_dashboard_lists_customer_cancellation_refund_reminders(): void
    {
        $customer = User::factory()->create();
        $order = Order::factory()->cancelled()->create([
            'user_id'        => $customer->id,
            'payment_method' => 'payos',
            'order_number'   => 'NES-260815-0013',
        ]);
        Payment::create([
            'order_id'               => $order->id,
            'gateway'                => 'payos',
            'gateway_transaction_id' => 'tx-dashboard-refund',
            'status'                 => 'refunded',
            'amount'                 => '10000.00',
            'refunded_amount'        => '10000.00',
            'raw_response'           => [],
        ]);
        AuditLog::create([
            'user_id'     => $customer->id,
            'action'      => 'order.cancel',
            'entity_type' => 'order',
            'entity_id'   => $order->id,
            'new_values'  => ['reason' => 'Không còn nhu cầu', 'refund_recorded' => true],
        ]);

        $this->actingAs($this->makeSuperAdmin())
            ->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.manual_refunds.count', 1)
            ->assertJsonPath('data.manual_refunds.total_amount', 10000)
            ->assertJsonPath('data.manual_refunds.orders.0.id', $order->id)
            ->assertJsonPath('data.manual_refunds.orders.0.order_number', 'NES-260815-0013')
            ->assertJsonPath('data.manual_refunds.orders.0.amount', 10000)
            ->assertJsonPath('data.manual_refunds.orders.0.reason', 'Không còn nhu cầu');
    }

    public function test_dashboard_hides_a_completed_manual_refund(): void
    {
        $customer = User::factory()->create();
        $admin = $this->makeSuperAdmin();
        $order = Order::factory()->cancelled()->create(['user_id' => $customer->id, 'payment_method' => 'payos']);
        Payment::create([
            'order_id' => $order->id,
            'gateway' => 'payos',
            'gateway_transaction_id' => 'tx-completed-refund',
            'status' => 'refunded',
            'amount' => '10000.00',
            'refunded_amount' => '10000.00',
            'manual_refund_completed_at' => now(),
            'manual_refund_completed_by' => $admin->id,
            'manual_refund_reference' => 'BANK-001',
        ]);
        AuditLog::create([
            'user_id' => $customer->id,
            'action' => 'order.cancel',
            'entity_type' => 'order',
            'entity_id' => $order->id,
            'new_values' => ['refund_recorded' => true],
        ]);

        $this->actingAs($admin)->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.manual_refunds.count', 0)
            ->assertJsonPath('data.manual_refunds.total_amount', 0);
    }

    public function test_customer_without_permission_cannot_access_dashboard(): void
    {
        $this->actingAs(User::factory()->verified()->create())
            ->getJson('/api/admin/dashboard')
            ->assertForbidden();
    }
}
