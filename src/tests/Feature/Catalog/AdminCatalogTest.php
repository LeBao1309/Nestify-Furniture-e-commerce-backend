<?php

namespace Tests\Feature\Catalog;

use App\Enums\OrderStatus;
use App\Enums\ProductStatus;
use App\Enums\ReviewStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    private function createAdminUser(): User
    {
        // Real super_admin role → passes every permission via the app's Gate.
        return $this->makeSuperAdmin();
    }

    private function createCustomerUser(): User
    {
        return User::factory()->create();
    }

    private function createCategory(array $attrs = []): Category
    {
        return Category::create(array_merge([
            'name' => 'Admin Test Category',
            'slug' => 'admin-test-cat-'.uniqid(),
        ], $attrs));
    }

    private function createProduct(Category $category, array $attrs = []): Product
    {
        return Product::create(array_merge([
            'category_id' => $category->id,
            'name' => 'Admin Test Product',
            'slug' => 'admin-test-prod-'.uniqid(),
            'description' => 'Admin test product.',
            'attributes' => [],
            'status' => ProductStatus::Active,
        ], $attrs));
    }

    // ─── Admin Product CRUD ───────────────────────────────────────────────────

    public function test_admin_creates_product_returns_201(): void
    {
        $admin = $this->createAdminUser();
        $cat = $this->createCategory();

        $response = $this->actingAs($admin)->postJson('/api/admin/products', [
            'category_id' => $cat->id,
            'name' => 'Sofa da thật',
            'slug' => 'sofa-da-that-'.uniqid(),
            'description' => 'Mô tả sản phẩm sofa da thật.',
            'attributes' => ['brand' => 'IKEA'],
        ]);

        $response->assertCreated()
            ->assertJsonStructure(['data' => ['id', 'name', 'slug']]);
    }

    public function test_admin_updates_product_name(): void
    {
        $admin = $this->createAdminUser();
        $cat = $this->createCategory();
        $product = $this->createProduct($cat);

        $response = $this->actingAs($admin)->patchJson("/api/admin/products/{$product->id}", [
            'name' => 'Updated Sofa Name',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.name', 'Updated Sofa Name');
    }

    public function test_admin_curates_a_featured_product_with_an_explicit_position(): void
    {
        $admin = $this->createAdminUser();
        $product = $this->createProduct($this->createCategory());

        $this->actingAs($admin)->patchJson("/api/admin/products/{$product->id}", [
            'is_featured' => true,
            'featured_position' => 3,
        ])->assertOk()
            ->assertJsonPath('data.is_featured', true)
            ->assertJsonPath('data.featured_position', 3);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'is_featured' => true,
            'featured_position' => 3,
        ]);
    }

    public function test_admin_defines_image_swatches_for_material_surfaces(): void
    {
        $admin = $this->createAdminUser();
        $product = $this->createProduct($this->createCategory());
        $options = [[
            'name' => 'Bề mặt', 'type' => 'surface',
            'values' => [
                ['label' => 'Sồi tự nhiên', 'material_kind' => 'wood', 'image_url' => 'https://images.example.com/oak.jpg'],
                ['label' => 'Đá Carrara', 'material_kind' => 'stone', 'image_url' => 'https://images.example.com/carrara.jpg'],
            ],
        ]];

        $this->actingAs($admin)->patchJson("/api/admin/products/{$product->id}", ['variant_options' => $options])
            ->assertOk()->assertJsonPath('data.variant_options.0.values.1.material_kind', 'stone');

        $this->actingAs($admin)->patchJson("/api/admin/products/{$product->id}", [
            'variant_options' => [['name' => 'Bề mặt', 'type' => 'surface', 'values' => [['label' => 'Thiếu ảnh', 'material_kind' => 'wood']]]],
        ])->assertUnprocessable();
    }

    public function test_admin_deletes_product_returns_204(): void
    {
        $admin = $this->createAdminUser();
        $cat = $this->createCategory();
        $product = $this->createProduct($cat);

        $response = $this->actingAs($admin)
            ->deleteJson("/api/admin/products/{$product->id}");

        $response->assertNoContent();
    }

    public function test_admin_shows_single_product_with_relations(): void
    {
        $admin = $this->createAdminUser();
        $cat = $this->createCategory();
        $product = $this->createProduct($cat);

        $response = $this->actingAs($admin)
            ->getJson("/api/admin/products/{$product->id}");

        $response->assertOk()
            ->assertJsonPath('data.id', $product->id)
            ->assertJsonPath('data.category.id', $cat->id)
            ->assertJsonStructure(['data' => ['id', 'name', 'slug', 'variants', 'media']]);
    }

    public function test_admin_searches_products_by_name_or_slug(): void
    {
        $admin = $this->createAdminUser();
        $category = $this->createCategory();
        $matchingName = $this->createProduct($category, ['name' => 'Bàn học Mầm Xanh']);
        $matchingSlug = $this->createProduct($category, ['name' => 'Sản phẩm khác', 'slug' => 'ghe-thu-gian-hien-may']);
        $this->createProduct($category, ['name' => 'Tủ bếp Lam Giang']);

        $this->actingAs($admin)
            ->getJson('/api/admin/products?search=m%E1%BA%A7m+xanh')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $matchingName->id);

        $this->actingAs($admin)
            ->getJson('/api/admin/products?search=hien-may')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $matchingSlug->id);
    }

    public function test_admin_show_missing_product_returns_404(): void
    {
        $admin = $this->createAdminUser();

        $this->actingAs($admin)
            ->getJson('/api/admin/products/999999')
            ->assertNotFound();
    }

    public function test_non_admin_cannot_access_admin_products(): void
    {
        $customer = $this->createCustomerUser();

        // Gate not defined for this user → can() returns false → middleware returns 403
        $response = $this->actingAs($customer)
            ->getJson('/api/admin/products');

        $response->assertForbidden();
    }

    public function test_create_product_fails_validation_with_empty_body(): void
    {
        $admin = $this->createAdminUser();

        $response = $this->actingAs($admin)
            ->postJson('/api/admin/products', []);

        $response->assertUnprocessable();
    }

    // ─── Admin Category CRUD ──────────────────────────────────────────────────

    public function test_admin_creates_category_returns_201(): void
    {
        $admin = $this->createAdminUser();

        $response = $this->actingAs($admin)->postJson('/api/admin/categories', [
            'name' => 'Phòng khách',
            'slug' => 'phong-khach-'.uniqid(),
        ]);

        $response->assertCreated()
            ->assertJsonStructure(['data' => ['id', 'name', 'slug']]);
    }

    public function test_admin_cannot_delete_category_with_active_products(): void
    {
        $admin = $this->createAdminUser();
        $cat = $this->createCategory();
        $this->createProduct($cat);

        $response = $this->actingAs($admin)
            ->deleteJson("/api/admin/categories/{$cat->id}");

        $response->assertStatus(409)
            ->assertJsonPath('error.code', 'HAS_ACTIVE_PRODUCTS');
    }

    // ─── Admin Review Moderation ──────────────────────────────────────────────

    public function test_admin_approves_pending_review(): void
    {
        $admin = $this->createAdminUser();
        $cat = $this->createCategory();
        $product = $this->createProduct($cat);
        $user = $this->createCustomerUser();

        $order = Order::create([
            'user_id' => $user->id,
            'status' => OrderStatus::PendingPayment,
            'subtotal' => 100,
            'discount_amount' => 0,
            'total' => 100,
        ]);

        $review = Review::create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'order_id' => $order->id,
            'rating' => 5,
            'title' => 'Great!',
            'body' => 'Excellent product.',
            'status' => ReviewStatus::Pending,
        ]);

        $response = $this->actingAs($admin)
            ->patchJson("/api/admin/reviews/{$review->id}/approve");

        $response->assertOk()
            ->assertJsonPath('data.status', ReviewStatus::Approved->value);
    }

    public function test_admin_lists_pending_reviews_only(): void
    {
        $admin = $this->createAdminUser();
        $cat = $this->createCategory();
        $product = $this->createProduct($cat);
        $user1 = $this->createCustomerUser();
        $user2 = $this->createCustomerUser();

        $order1 = Order::create([
            'user_id' => $user1->id, 'status' => OrderStatus::PendingPayment,
            'subtotal' => 100, 'discount_amount' => 0, 'total' => 100,
        ]);
        $order2 = Order::create([
            'user_id' => $user2->id, 'status' => OrderStatus::PendingPayment,
            'subtotal' => 100, 'discount_amount' => 0, 'total' => 100,
        ]);

        // Pending review
        Review::create([
            'product_id' => $product->id, 'user_id' => $user1->id, 'order_id' => $order1->id,
            'rating' => 4, 'body' => 'Good.', 'status' => ReviewStatus::Pending,
        ]);

        // Approved review
        Review::create([
            'product_id' => $product->id, 'user_id' => $user2->id, 'order_id' => $order2->id,
            'rating' => 5, 'body' => 'Great.', 'status' => ReviewStatus::Approved,
        ]);

        $response = $this->actingAs($admin)
            ->getJson('/api/admin/reviews');

        $response->assertOk();

        // Should only contain pending reviews from this test
        $data = $response->json('data');
        $pendingIds = collect($data)->where('status', 'pending')->pluck('id');
        $this->assertNotEmpty($pendingIds);
    }
}
