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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_parent_category_filter_includes_products_from_all_descendants(): void
    {
        $parent = $this->createCategory(['name' => 'Phòng khách', 'slug' => 'phong-khach-filter-test']);
        $child = $this->createCategory(['name' => 'Sofa', 'slug' => 'sofa-child-filter-test', 'parent_id' => $parent->id]);
        $grandchild = $this->createCategory(['name' => 'Sofa góc', 'slug' => 'sofa-corner-filter-test', 'parent_id' => $child->id]);
        $other = $this->createCategory(['name' => 'Phòng ngủ', 'slug' => 'phong-ngu-filter-test']);

        $directProduct = $this->createProduct($parent, ['slug' => 'living-direct-' . uniqid()]);
        $childProduct = $this->createProduct($child, ['slug' => 'living-child-' . uniqid()]);
        $grandchildProduct = $this->createProduct($grandchild, ['slug' => 'living-grandchild-' . uniqid()]);
        $this->createProduct($other, ['slug' => 'bedroom-other-' . uniqid()]);

        $response = $this->getJson('/api/products?filter[category]=phong-khach-filter-test');

        $response->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonFragment(['id' => $directProduct->id])
            ->assertJsonFragment(['id' => $childProduct->id])
            ->assertJsonFragment(['id' => $grandchildProduct->id]);
    }

    public function test_unknown_category_filter_returns_no_products(): void
    {
        $category = $this->createCategory();
        $this->createProduct($category);

        $this->getJson('/api/products?filter[category]=does-not-exist')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    private function makeVariant(Product $product, float $price, bool $active = true): ProductVariant
    {
        return ProductVariant::create([
            'product_id'        => $product->id,
            'sku'               => 'SKU-' . uniqid(),
            'name'              => 'Variant',
            'price'             => $price,
            'stock_quantity'    => 10,
            'reserved_quantity' => 0,
            'attributes'        => [],
            'is_active'         => $active,
        ]);
    }

    public function test_sorts_products_by_lowest_active_variant_price(): void
    {
        $cat    = $this->createCategory(['slug' => 'price-sort-' . uniqid()]);
        $cheap  = $this->createProduct($cat, ['name' => 'Cheap', 'slug' => 'cheap-' . uniqid()]);
        $mid    = $this->createProduct($cat, ['name' => 'Mid', 'slug' => 'mid-' . uniqid()]);
        $pricey = $this->createProduct($cat, ['name' => 'Pricey', 'slug' => 'pricey-' . uniqid()]);

        $this->makeVariant($cheap, 1_000_000);
        $this->makeVariant($mid, 3_000_000);
        $this->makeVariant($pricey, 9_000_000);
        // Lowest active variant wins: an extra cheaper variant on $pricey must NOT
        // move it (it stays cheapest only if this is the min) — here 9M stays min-of-two at 8M.
        $this->makeVariant($pricey, 8_000_000);

        $asc = $this->getJson("/api/products?filter[category]={$cat->slug}&sort=base_price");
        $asc->assertOk();
        $this->assertSame(
            [$cheap->slug, $mid->slug, $pricey->slug],
            array_column($asc->json('data'), 'slug'),
        );

        $desc = $this->getJson("/api/products?filter[category]={$cat->slug}&sort=-base_price");
        $this->assertSame(
            [$pricey->slug, $mid->slug, $cheap->slug],
            array_column($desc->json('data'), 'slug'),
        );
    }

    public function test_filters_products_by_price_range(): void
    {
        $cat    = $this->createCategory(['slug' => 'price-range-' . uniqid()]);
        $cheap  = $this->createProduct($cat, ['slug' => 'r-cheap-' . uniqid()]);
        $mid    = $this->createProduct($cat, ['slug' => 'r-mid-' . uniqid()]);
        $pricey = $this->createProduct($cat, ['slug' => 'r-pricey-' . uniqid()]);
        $this->makeVariant($cheap, 1_000_000);
        $this->makeVariant($mid, 5_000_000);
        $this->makeVariant($pricey, 9_000_000);

        $response = $this->getJson(
            "/api/products?filter[category]={$cat->slug}&filter[price_min]=2000000&filter[price_max]=6000000",
        );

        $response->assertOk()->assertJsonCount(1, 'data')
                 ->assertJsonPath('data.0.slug', $mid->slug);
    }

    private function sell(User $user, ProductVariant $variant, int $qty, OrderStatus $status): void
    {
        $order = \App\Models\Order::create([
            'user_id'         => $user->id,
            'status'          => $status,
            'subtotal'        => $variant->price * $qty,
            'discount_amount' => 0,
            'total'           => $variant->price * $qty,
        ]);
        \App\Models\OrderItem::create([
            'order_id'         => $order->id,
            'variant_id'       => $variant->id,
            'unit_price'       => $variant->price,
            'quantity'         => $qty,
            'variant_snapshot' => ['sku' => $variant->sku, 'name' => $variant->name],
        ]);
    }

    public function test_best_sellers_ranks_by_units_sold_and_ignores_unrealised_and_archived(): void
    {
        $cat      = $this->createCategory(['slug' => 'bs-' . uniqid()]);
        $a        = $this->createProduct($cat, ['name' => 'A', 'slug' => 'bs-a-' . uniqid()]);
        $b        = $this->createProduct($cat, ['name' => 'B', 'slug' => 'bs-b-' . uniqid()]);
        $c        = $this->createProduct($cat, ['name' => 'C', 'slug' => 'bs-c-' . uniqid()]);
        $archived = $this->createProduct($cat, ['slug' => 'bs-arch-' . uniqid(), 'status' => ProductStatus::Archived]);
        $va = $this->makeVariant($a, 1_000_000);
        $vb = $this->makeVariant($b, 2_000_000);
        $vc = $this->makeVariant($c, 3_000_000);
        $vd = $this->makeVariant($archived, 4_000_000);
        $user = User::factory()->create();

        $this->sell($user, $va, 2, OrderStatus::Paid);          // Legacy paid is not fulfilled and is excluded
        $this->sell($user, $va, 3, OrderStatus::Delivered);
        $this->sell($user, $vb, 10, OrderStatus::Delivered);    // B: 10 units → top seller
        $this->sell($user, $vc, 99, OrderStatus::Shipped);      // In transit is not sold yet
        $this->sell($user, $vc, 4, OrderStatus::Cancelled);     // C: cancelled → not counted
        $this->sell($user, $vc, 1, OrderStatus::PendingPayment); // C: unpaid → not counted
        $this->sell($user, $vd, 20, OrderStatus::Delivered);    // archived → excluded

        $response = $this->getJson('/api/products/best-sellers');

        $response->assertOk();
        $this->assertSame(
            [$b->slug, $a->slug],
            array_column($response->json('data'), 'slug'),
        );
    }

    public function test_featured_products_are_staff_curated_ordered_and_active_only(): void
    {
        $cat = $this->createCategory(['slug' => 'featured-'.uniqid()]);
        $second = $this->createProduct($cat, ['name' => 'Second', 'slug' => 'featured-second-'.uniqid(), 'is_featured' => true, 'featured_position' => 2]);
        $first = $this->createProduct($cat, ['name' => 'First', 'slug' => 'featured-first-'.uniqid(), 'is_featured' => true, 'featured_position' => 1]);
        $this->createProduct($cat, ['slug' => 'not-featured-'.uniqid(), 'is_featured' => false]);
        $this->createProduct($cat, ['slug' => 'featured-archived-'.uniqid(), 'is_featured' => true, 'featured_position' => 0, 'status' => ProductStatus::Archived]);
        $this->makeVariant($first, 1_000_000);
        $this->makeVariant($second, 2_000_000);

        $response = $this->getJson('/api/products/featured?limit=1');

        $response->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame($first->slug, $response->json('data.0.slug'));
        $this->assertArrayNotHasKey('is_featured', $response->json('data.0'));
    }

    public function test_best_sellers_returns_empty_when_no_realised_sales(): void
    {
        $cat = $this->createCategory(['slug' => 'bs-empty-' . uniqid()]);
        $this->makeVariant($this->createProduct($cat, ['slug' => 'bs-e-' . uniqid()]), 1_000_000);

        $this->getJson('/api/products/best-sellers')
             ->assertOk()
             ->assertJsonCount(0, 'data');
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
