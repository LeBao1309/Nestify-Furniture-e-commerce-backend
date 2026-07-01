<?php

declare(strict_types=1);

namespace Tests\Feature\Personalization;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecordProductViewTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $slug = 'ghe-sofa'): Product
    {
        $cat = Category::create(['name' => 'Ghế', 'slug' => 'ghe-' . uniqid()]);

        return Product::create([
            'category_id' => $cat->id,
            'name'        => 'Ghế Sofa',
            'slug'        => $slug,
            'description' => 'mô tả',
            'attributes'  => [],
            'status'      => ProductStatus::Active,
        ]);
    }

    public function test_customer_view_is_recorded(): void
    {
        $user = User::factory()->verified()->create();
        $product = $this->product();

        $this->actingAs($user)
            ->postJson("/api/products/{$product->slug}/view")
            ->assertNoContent();

        $this->assertDatabaseHas('audit_logs', [
            'user_id'     => $user->id,
            'action'      => 'product_viewed',
            'entity_type' => 'product',
            'entity_id'   => $product->id,
        ]);
    }

    public function test_guest_cannot_record_view(): void
    {
        $product = $this->product();
        $this->postJson("/api/products/{$product->slug}/view")->assertUnauthorized();
    }

    public function test_unknown_slug_returns_404(): void
    {
        $user = User::factory()->verified()->create();
        $this->actingAs($user)
            ->postJson('/api/products/khong-ton-tai/view')
            ->assertNotFound();
    }
}
