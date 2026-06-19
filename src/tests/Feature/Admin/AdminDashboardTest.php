<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\ReviewStatus;
use App\Models\Order;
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

        Order::factory()->paid()->create(['total' => '100000.00']);
        Order::factory()->paid()->create(['total' => '50000.00']);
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
            ->assertJsonPath('data.catalog.products', 3)
            ->assertJsonPath('data.pending_reviews', 1)
            ->assertJsonStructure(['data' => ['orders', 'revenue', 'catalog' => ['products', 'active_products'], 'customers', 'pending_reviews']]);
    }

    public function test_guest_cannot_access_dashboard(): void
    {
        $this->getJson('/api/admin/dashboard')->assertUnauthorized();
    }

    public function test_customer_without_permission_cannot_access_dashboard(): void
    {
        $this->actingAs(User::factory()->verified()->create())
            ->getJson('/api/admin/dashboard')
            ->assertForbidden();
    }
}
