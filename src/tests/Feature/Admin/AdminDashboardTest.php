<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\ReviewStatus;
use App\Models\AuditLog;
use App\Models\FlashSaleAllocation;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Refund;
use App\Models\Review;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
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
            'status' => ReviewStatus::Pending,
            'order_id' => $deliveredOrder->id,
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
            ->assertJsonPath('data.finance.net_collected_cash', 150000)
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
            'user_id' => $customer->id,
            'payment_method' => 'payos',
            'order_number' => 'NES-260815-0013',
        ]);
        $payment = Payment::create([
            'order_id' => $order->id,
            'gateway' => 'payos',
            'gateway_transaction_id' => 'tx-dashboard-refund',
            'status' => 'refunded',
            'amount' => '10000.00',
            'refunded_amount' => '10000.00',
            'raw_response' => [],
        ]);
        Refund::create([
            'order_id' => $order->id, 'payment_id' => $payment->id, 'amount' => '10000.00', 'currency' => 'VND',
            'status' => 'requested', 'reason' => 'Không còn nhu cầu', 'idempotency_key' => 'dashboard-refund-reminder',
            'request_fingerprint' => hash('sha256', 'dashboard-refund-reminder'), 'requested_at' => now(),
        ]);
        AuditLog::create([
            'user_id' => $customer->id,
            'action' => 'order.cancel',
            'entity_type' => 'order',
            'entity_id' => $order->id,
            'new_values' => ['reason' => 'Không còn nhu cầu', 'refund_recorded' => true],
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
        $completedPayment = Payment::create([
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
        Refund::create([
            'order_id' => $order->id, 'payment_id' => $completedPayment->id, 'amount' => '10000.00', 'currency' => 'VND',
            'status' => 'succeeded', 'reason' => 'Completed', 'idempotency_key' => 'dashboard-refund-completed',
            'request_fingerprint' => hash('sha256', 'dashboard-refund-completed'), 'requested_at' => now(),
            'external_reference' => 'BANK-001', 'completed_by' => $admin->id, 'completed_at' => now(),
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

    public function test_dashboard_uses_vietnam_paid_and_refund_boundaries_and_excludes_uncollected_cod(): void
    {
        $day = '2026-08-23';
        $paidOrder = Order::factory()->create(['total' => 120000]);
        Payment::create([
            'order_id' => $paidOrder->id,
            'gateway' => 'payos',
            'gateway_transaction_id' => 'tz-paid',
            'status' => 'paid',
            'amount' => 120000,
            'paid_amount' => 120000,
            'paid_at' => Carbon::parse("{$day} 00:30:00", 'Asia/Ho_Chi_Minh')->utc(),
        ]);
        $refundedOrder = Order::factory()->cancelled()->create(['total' => 50000]);
        $refundedPayment = Payment::create([
            'order_id' => $refundedOrder->id,
            'gateway' => 'payos',
            'gateway_transaction_id' => 'tz-refund',
            'status' => 'refunded',
            'amount' => 50000,
            'paid_amount' => 50000,
            'refunded_amount' => 50000,
            'paid_at' => Carbon::parse('2026-08-20 12:00:00', 'Asia/Ho_Chi_Minh')->utc(),
            'refunded_at' => Carbon::parse("{$day} 23:30:00", 'Asia/Ho_Chi_Minh')->utc(),
        ]);
        Refund::create([
            'order_id' => $refundedOrder->id, 'payment_id' => $refundedPayment->id, 'amount' => 50000, 'currency' => 'VND',
            'status' => 'succeeded', 'reason' => 'Period refund', 'idempotency_key' => 'dashboard-period-refund',
            'request_fingerprint' => hash('sha256', 'dashboard-period-refund'),
            'requested_at' => Carbon::parse("{$day} 22:30:00", 'Asia/Ho_Chi_Minh')->utc(),
            'external_reference' => 'PERIOD-REF', 'completed_at' => Carbon::parse("{$day} 23:30:00", 'Asia/Ho_Chi_Minh')->utc(),
        ]);

        $codOrder = Order::factory()->create(['payment_method' => 'cod', 'total' => 300000]);
        Payment::create([
            'order_id' => $codOrder->id,
            'gateway' => 'cod',
            'gateway_transaction_id' => 'cod-uncollected',
            'status' => 'pending',
            'amount' => 300000,
        ]);

        $this->actingAs($this->makeSuperAdmin())
            ->getJson("/api/admin/dashboard?date_from={$day}&date_to={$day}&interval=day")
            ->assertOk()
            ->assertJsonPath('data.finance.timezone', 'Asia/Ho_Chi_Minh')
            ->assertJsonPath('data.finance.cash_collected', 120000)
            ->assertJsonPath('data.finance.refunds', 50000)
            ->assertJsonPath('data.finance.net_collected_cash', 70000)
            ->assertJsonPath('data.finance.net_revenue', 70000)
            ->assertJsonPath('data.finance.cod_receivable', 300000)
            ->assertJsonPath('data.business_insights.payment_mix.payos.amount', 120000)
            ->assertJsonPath('data.business_insights.payment_mix.payos.payments_count', 1);
    }

    public function test_dashboard_reports_inventory_movements_and_delivered_top_sellers_for_period(): void
    {
        $slowProduct = Product::factory()->create(['name' => 'Tủ chưa bán']);
        $product = Product::factory()->create(['name' => 'Ghế bán chạy']);
        $variant = ProductVariant::factory()->for($product)->create([
            'stock_quantity' => 8,
            'reserved_quantity' => 2,
        ]);
        StockMovement::create([
            'variant_id' => $variant->id,
            'type' => 'sale',
            'quantity_delta' => -2,
            'stock_before' => 10,
            'stock_after' => 8,
            'reserved_before' => 4,
            'reserved_after' => 2,
            'reason' => 'Đơn đã giao',
            'idempotency_key' => 'dashboard-sale-'.$variant->id,
            'created_at' => now(),
        ]);
        $delivered = Order::factory()->delivered()->create(['delivered_at' => now()]);
        OrderItem::factory()->for($delivered)->for($variant, 'variant')->create([
            'quantity' => 3,
            'unit_price' => 200000,
        ]);
        $processing = Order::factory()->create(['status' => OrderStatus::Processing]);
        OrderItem::factory()->for($processing)->for($variant, 'variant')->create(['quantity' => 20]);

        $this->actingAs($this->makeSuperAdmin())->getJson('/api/admin/dashboard?interval=week')
            ->assertOk()
            ->assertJsonPath('data.inventory.on_hand', 8)
            ->assertJsonPath('data.inventory.reserved', 2)
            ->assertJsonPath('data.inventory.available', 6)
            ->assertJsonPath('data.inventory.stock_out', 2)
            ->assertJsonPath('data.inventory.reserved_out', 2)
            ->assertJsonPath('data.inventory.series.0.stock_out', 2)
            ->assertJsonPath('data.top_sellers.0.name', 'Ghế bán chạy')
            ->assertJsonPath('data.top_sellers.0.units_sold', 3)
            ->assertJsonPath('data.top_sellers.0.delivered_value', 600000)
            ->assertJsonPath('data.business_insights.bottom_sellers.0.id', $slowProduct->id)
            ->assertJsonPath('data.business_insights.bottom_sellers.0.units_sold', 0)
            ->assertJsonPath('data.business_insights.inventory_leaders.0.id', $product->id)
            ->assertJsonPath('data.business_insights.steady_sellers.0.id', $product->id)
            ->assertJsonPath('data.finance.units_sold', 3);
    }

    public function test_dashboard_ranks_vouchers_and_customers_for_campaign_decisions(): void
    {
        $admin = $this->makeSuperAdmin();
        $customer = User::factory()->create(['name' => 'Khách mua nhiều']);
        $popular = Voucher::factory()->create(['code' => 'POPULAR']);
        $unused = Voucher::factory()->create(['code' => 'UNUSED']);

        foreach ([300000, 200000] as $index => $total) {
            Order::factory()->delivered()->for($customer)->create([
                'voucher_id' => $popular->id,
                'voucher_code' => $popular->code,
                'discount_amount' => 50000,
                'total' => $total,
                'delivered_at' => now(),
                'created_at' => now(),
            ]);
        }

        $this->actingAs($admin)->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.business_insights.vouchers_most_used.0.code', 'POPULAR')
            ->assertJsonPath('data.business_insights.vouchers_most_used.0.orders_count', 2)
            ->assertJsonPath('data.business_insights.vouchers_least_used.0.code', 'UNUSED')
            ->assertJsonPath('data.business_insights.vouchers_least_used.0.orders_count', 0)
            ->assertJsonPath('data.business_insights.top_customers.0.name', 'Khách mua nhiều')
            ->assertJsonPath('data.business_insights.top_customers.0.delivered_value', 500000)
            ->assertJsonPath('data.business_insights.top_customers.0.voucher_orders', 2);
    }

    public function test_refund_reporting_keeps_each_transfer_in_its_own_period(): void
    {
        $order = Order::factory()->cancelled()->create(['total' => 150000]);
        $payment = Payment::create([
            'order_id' => $order->id, 'gateway' => 'payos', 'gateway_transaction_id' => 'period-split',
            'status' => 'refunded', 'amount' => 150000, 'paid_amount' => 150000, 'refunded_amount' => 150000,
        ]);
        foreach ([['july', 100000, '2026-07-15 10:00:00'], ['august', 50000, '2026-08-15 10:00:00']] as [$key, $amount, $time]) {
            Refund::create([
                'order_id' => $order->id, 'payment_id' => $payment->id, 'amount' => $amount, 'currency' => 'VND',
                'status' => 'succeeded', 'reason' => 'Period split', 'idempotency_key' => "period-{$key}",
                'request_fingerprint' => hash('sha256', "period-{$key}"), 'requested_at' => Carbon::parse($time, 'Asia/Ho_Chi_Minh')->utc(),
                'external_reference' => strtoupper($key), 'completed_at' => Carbon::parse($time, 'Asia/Ho_Chi_Minh')->utc(),
            ]);
        }

        $admin = $this->makeSuperAdmin();
        $this->actingAs($admin)->getJson('/api/admin/dashboard?date_from=2026-07-01&date_to=2026-07-31')
            ->assertOk()->assertJsonPath('data.finance.refund_transferred', 100000);
        $this->actingAs($admin)->getJson('/api/admin/dashboard?date_from=2026-08-01&date_to=2026-08-31')
            ->assertOk()->assertJsonPath('data.finance.refund_transferred', 50000);
    }

    public function test_customer_without_permission_cannot_access_dashboard(): void
    {
        $this->actingAs(User::factory()->verified()->create())
            ->getJson('/api/admin/dashboard')
            ->assertForbidden();
    }

    public function test_dashboard_reports_current_flash_sale_capacity_and_period_deliveries(): void
    {
        $product = Product::factory()->create(['name' => 'Sofa Flash']);
        $variant = ProductVariant::factory()->for($product)->create([
            'name' => 'Vải kem',
            'flash_sale_enabled' => true,
            'flash_sale_stock' => 10,
            'flash_sale_reserved_quantity' => 4,
            'sale_price' => 700000,
            'sale_starts_at' => now()->subDay(),
            'sale_ends_at' => now()->addDay(),
        ]);
        $delivered = Order::factory()->delivered()->create(['delivered_at' => now()]);
        $processing = Order::factory()->create(['status' => OrderStatus::Processing]);
        $cancelled = Order::factory()->cancelled()->create();
        foreach ([[$delivered, 2, 'allocated'], [$processing, 2, 'allocated'], [$cancelled, 1, 'released']] as [$order, $quantity, $status]) {
            OrderItem::factory()->for($order)->for($variant, 'variant')->create([
                'quantity' => $quantity,
                'unit_price' => 700000,
            ]);
            FlashSaleAllocation::create([
                'order_id' => $order->id,
                'variant_id' => $variant->id,
                'quantity' => $quantity,
                'status' => $status,
                'released_at' => $status === 'released' ? now() : null,
            ]);
        }

        $this->actingAs($this->makeSuperAdmin())->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.flash_sales.active_variants', 1)
            ->assertJsonPath('data.flash_sales.total_quota', 10)
            ->assertJsonPath('data.flash_sales.allocated_units', 4)
            ->assertJsonPath('data.flash_sales.released_units', 1)
            ->assertJsonPath('data.flash_sales.remaining_units', 6)
            ->assertJsonPath('data.flash_sales.delivered_units', 2)
            ->assertJsonPath('data.flash_sales.delivered_revenue', 1400000)
            ->assertJsonPath('data.flash_sales.variants.0.product_name', 'Sofa Flash')
            ->assertJsonPath('data.flash_sales.variants.0.orders_allocated', 2);
    }

    public function test_dashboard_rejects_invalid_or_unbounded_report_ranges(): void
    {
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin)->getJson('/api/admin/dashboard?date_from=not-a-date')
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['date_from']]]]);
        $this->actingAs($admin)->getJson('/api/admin/dashboard?date_from=2025-01-01&date_to=2026-08-23')
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['date_from']]]]);
    }

    public function test_dashboard_keeps_needs_review_refunds_in_current_obligations(): void
    {
        $order = Order::factory()->cancelled()->create(['total' => 100000]);
        $payment = Payment::create(['order_id' => $order->id, 'gateway' => 'payos', 'status' => 'paid', 'amount' => 100000, 'paid_amount' => 100000, 'paid_at' => now()]);
        Refund::create([
            'order_id' => $order->id, 'payment_id' => $payment->id, 'amount' => 100000, 'currency' => 'VND',
            'status' => 'needs_review', 'idempotency_key' => 'needs-review-dashboard',
            'request_fingerprint' => hash('sha256', 'needs-review-dashboard'), 'requested_at' => now(),
        ]);

        $this->actingAs($this->makeSuperAdmin())->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.manual_refunds.count', 1)
            ->assertJsonPath('data.finance.current_refund_obligation', 100000)
            ->assertJsonPath('data.operations.refunds_needs_review', 1);
    }
}
