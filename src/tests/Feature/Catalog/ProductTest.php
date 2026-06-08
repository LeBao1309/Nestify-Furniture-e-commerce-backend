<?php

namespace Tests\Feature\Catalog;

use App\Enums\OrderStatus;
use App\Enums\ProductStatus;
use App\Enums\ReviewStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    private function createCategory(array $attrs = []): Category
    {
        return Category::create(array_merge([
            'name' => 'Test Category',
            'slug' => 'test-category-' . uniqid(),
        ], $attrs));
    }

    private function createProduct(Category $category, array $attrs = []): Product
    {
        return Product::create(array_merge([
            'category_id' => $category->id,
            'name'        => 'Test Product',
            'slug'        => 'test-product-' . uniqid(),
            'description' => 'A test product description.',
            'attributes'  => ['brand' => 'TestBrand'],
            'status'      => ProductStatus::Active,
        ], $attrs));
    }

    // ─── Public Product Listing ───────────────────────────────────────────────

    public function test_lists_only_active_products(): void
    {
        $cat = $this->createCategory();
        $this->createProduct($cat);
        $this->createProduct($cat, ['slug' => 'product-2-' . uniqid()]);
        $this->createProduct($cat, ['slug' => 'product-3-' . uniqid()]);
        $this->createProduct($cat, [
            'slug'   => 'archived-' . uniqid(),
            'status' => ProductStatus::Archived,
        ]);

        $response = $this->getJson('/api/products');

        $response->assertOk()
                 ->assertJsonCount(3, 'data')
                 ->assertJsonStructure([
                     'data' => [['id', 'name', 'slug', 'status', 'created_at']],
                     'meta' => ['pagination' => ['next_cursor', 'has_more', 'limit']],
                 ]);
    }

    public function test_returns_product_detail_by_slug(): void
    {
        $cat     = $this->createCategory();
        $product = $this->createProduct($cat, ['slug' => 'sofa-detail-test']);

        ProductVariant::create([
            'product_id'        => $product->id,
            'sku'               => 'SKU-DETAIL-' . uniqid(),
            'name'              => 'Variant A',
            'price'             => 5000000,
            'stock_quantity'    => 10,
            'reserved_quantity' => 0,
            'attributes'        => ['color' => 'black'],
            'is_active'         => true,
        ]);

        $response = $this->getJson('/api/products/sofa-detail-test');

        $response->assertOk()
                 ->assertJsonPath('data.slug', 'sofa-detail-test')
                 ->assertJsonStructure([
                     'data' => ['id', 'name', 'slug', 'description', 'attributes', 'status', 'category', 'variants', 'created_at'],
                 ]);
    }

    public function test_returns_404_for_unknown_slug(): void
    {
        $response = $this->getJson('/api/products/non-existent-product');

        $response->assertNotFound()
                 ->assertJsonPath('error.code', 'NOT_FOUND')
                 ->assertJsonStructure(['error' => ['code', 'message']]);
    }

    public function test_filters_products_by_category_slug(): void
    {
        $sofa = $this->createCategory(['name' => 'Sofa', 'slug' => 'sofa-filter-test']);
        $ban  = $this->createCategory(['name' => 'Bàn', 'slug' => 'ban-filter-test']);
        $this->createProduct($sofa, ['slug' => 'sofa-a-' . uniqid()]);
        $this->createProduct($sofa, ['slug' => 'sofa-b-' . uniqid()]);
        $this->createProduct($ban, ['slug' => 'ban-a-' . uniqid()]);

        $response = $this->getJson('/api/products?filter[category]=sofa-filter-test');

        $response->assertOk()
                 ->assertJsonCount(2, 'data');
    }

    // ─── Public Categories ────────────────────────────────────────────────────

    public function test_lists_root_categories_with_children(): void
    {
        $parent = $this->createCategory(['name' => 'Parent', 'slug' => 'parent-tree-test']);
        Category::create(['name' => 'Child 1', 'slug' => 'child-1-tree-test', 'parent_id' => $parent->id]);
        Category::create(['name' => 'Child 2', 'slug' => 'child-2-tree-test', 'parent_id' => $parent->id]);

        $response = $this->getJson('/api/categories');

        $response->assertOk()
                 ->assertJsonStructure([
                     'data' => [['id', 'name', 'slug', 'children']],
                 ]);
    }

    public function test_returns_404_for_unknown_category_slug(): void
    {
        $response = $this->getJson('/api/categories/non-existent');

        $response->assertNotFound()
                 ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    // ─── Public Reviews ───────────────────────────────────────────────────────

    public function test_lists_only_approved_reviews(): void
    {
        $cat     = $this->createCategory(['slug' => 'review-cat-' . uniqid()]);
        $product = $this->createProduct($cat, ['slug' => 'review-product-test']);
        $user1   = User::factory()->create();
        $user2   = User::factory()->create();

        // Create a minimal order for the review foreign key
        $order1 = \App\Models\Order::create([
            'user_id'          => $user1->id,
            'status'           => OrderStatus::PendingPayment,
            'subtotal'         => 100,
            'discount_amount'  => 0,
            'total'            => 100,
        ]);
        $order2 = \App\Models\Order::create([
            'user_id'          => $user2->id,
            'status'           => OrderStatus::PendingPayment,
            'subtotal'         => 100,
            'discount_amount'  => 0,
            'total'            => 100,
        ]);

        // Approved review
        Review::create([
            'product_id' => $product->id,
            'user_id'    => $user1->id,
            'order_id'   => $order1->id,
            'rating'     => 5,
            'title'      => 'Great!',
            'body'       => 'Excellent product.',
            'status'     => ReviewStatus::Approved,
        ]);

        // Pending review
        Review::create([
            'product_id' => $product->id,
            'user_id'    => $user2->id,
            'order_id'   => $order2->id,
            'rating'     => 3,
            'title'      => 'OK',
            'body'       => 'Average product.',
            'status'     => ReviewStatus::Pending,
        ]);

        $response = $this->getJson('/api/products/review-product-test/reviews');

        $response->assertOk()
                 ->assertJsonCount(1, 'data');
    }
}
