<?php

declare(strict_types=1);

namespace Tests\Feature\Personalization;

use App\Enums\ProductStatus;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecentlyViewedTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->category = Category::create(['name' => 'Ghế', 'slug' => 'ghe']);
    }

    private function product(string $slug, ProductStatus $status = ProductStatus::Active): Product
    {
        $p = Product::create([
            'category_id' => $this->category->id,
            'name'        => "SP {$slug}",
            'slug'        => $slug,
            'description' => 'mô tả',
            'attributes'  => [],
            'status'      => $status,
        ]);
        ProductVariant::create([
            'product_id'     => $p->id,
            'name'           => 'Mặc định',
            'sku'            => strtoupper($slug) . '-01',
            'price'          => 1000000,
            'stock_quantity' => 5,
            'is_active'      => true,
        ]);

        return $p;
    }

    private function recordView(User $user, Product $product, string $at): void
    {
        $log = AuditLog::create([
            'user_id'     => $user->id,
            'action'      => 'product_viewed',
            'entity_type' => 'product',
            'entity_id'   => $product->id,
        ]);
        $log->forceFill(['created_at' => $at, 'updated_at' => $at])->saveQuietly();
    }

    public function test_returns_deduped_products_most_recent_first(): void
    {
        $user = User::factory()->verified()->create();
        $a = $this->product('ghe-a');
        $b = $this->product('ghe-b');

        $this->recordView($user, $a, '2026-06-30 10:00:00');
        $this->recordView($user, $b, '2026-06-30 11:00:00');
        $this->recordView($user, $a, '2026-06-30 12:00:00'); // a xem lại → mới nhất

        $this->actingAs($user)
            ->getJson('/api/me/recently-viewed')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.slug', 'ghe-a')
            ->assertJsonPath('data.1.slug', 'ghe-b');
    }

    public function test_excludes_archived_products(): void
    {
        $user = User::factory()->verified()->create();
        $archived = $this->product('ghe-cu', ProductStatus::Archived);
        $this->recordView($user, $archived, '2026-06-30 10:00:00');

        $this->actingAs($user)
            ->getJson('/api/me/recently-viewed')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_respects_limit(): void
    {
        $user = User::factory()->verified()->create();
        foreach (range(1, 5) as $i) {
            $p = $this->product("ghe-{$i}");
            $this->recordView($user, $p, '2026-06-30 10:0' . $i . ':00');
        }

        $this->actingAs($user)
            ->getJson('/api/me/recently-viewed?limit=3')
            ->assertOk()
            ->assertJsonCount(3, 'data');
    }

    public function test_only_returns_own_history(): void
    {
        $user  = User::factory()->verified()->create();
        $other = User::factory()->verified()->create();
        $p = $this->product('ghe-x');
        $this->recordView($other, $p, '2026-06-30 10:00:00');

        $this->actingAs($user)
            ->getJson('/api/me/recently-viewed')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_guest_is_unauthorized(): void
    {
        $this->getJson('/api/me/recently-viewed')->assertUnauthorized();
    }
}
