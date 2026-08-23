<?php

namespace Tests\Feature\Catalog;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\CuratedCollection;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CuratedCollectionTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $slug, ProductStatus $status = ProductStatus::Active): Product
    {
        $category = Category::create(['name' => 'Phòng khách '.$slug, 'slug' => 'cat-'.$slug]);

        return Product::create([
            'category_id' => $category->id, 'name' => 'Sản phẩm '.$slug, 'slug' => $slug,
            'description' => 'Mô tả', 'attributes' => [], 'status' => $status,
        ]);
    }

    public function test_public_lists_only_active_collections_in_merchandising_order(): void
    {
        CuratedCollection::create(['name' => 'Sau', 'slug' => 'sau', 'is_active' => true, 'position' => 2]);
        CuratedCollection::create(['name' => 'Ẩn', 'slug' => 'an', 'is_active' => false, 'position' => 1]);
        CuratedCollection::create(['name' => 'Trước', 'slug' => 'truoc', 'is_active' => true, 'position' => 1]);

        $this->getJson('/api/collections')->assertOk()
            ->assertJsonPath('data.0.slug', 'truoc')->assertJsonPath('data.1.slug', 'sau')
            ->assertJsonCount(2, 'data');
    }

    public function test_public_detail_preserves_manual_order_and_excludes_inactive_products(): void
    {
        $first = $this->product('ghe-go');
        $second = $this->product('ban-tra');
        $inactive = $this->product('sofa-an', ProductStatus::Archived);
        $collection = CuratedCollection::create(['name' => 'Góc đọc', 'slug' => 'goc-doc', 'is_active' => true]);
        $collection->products()->attach([
            $second->id => ['position' => 2], $inactive->id => ['position' => 3], $first->id => ['position' => 1],
        ]);

        $this->getJson('/api/collections/goc-doc')->assertOk()
            ->assertJsonPath('data.products.0.slug', 'ghe-go')
            ->assertJsonPath('data.products.1.slug', 'ban-tra')
            ->assertJsonCount(2, 'data.products');
    }

    public function test_inactive_collection_is_not_public(): void
    {
        CuratedCollection::create(['name' => 'Bản nháp', 'slug' => 'ban-nhap']);
        $this->getJson('/api/collections/ban-nhap')->assertNotFound();
    }

    public function test_admin_can_create_update_and_delete_a_collection(): void
    {
        $admin = $this->makeSuperAdmin();
        $first = $this->product('giuong-go');
        $second = $this->product('tu-dau-giuong');
        $this->actingAs($admin)->getJson('/api/admin/collections/product-options')->assertOk()->assertJsonCount(2, 'data');

        $created = $this->actingAs($admin)->postJson('/api/admin/collections', [
            'name' => 'Phòng ngủ dịu', 'slug' => 'phong-ngu-diu', 'description' => 'Một cách bắt đầu nhẹ nhàng.',
            'is_active' => true, 'show_on_home' => true, 'position' => 1,
            'products' => [['id' => $second->id, 'position' => 2], ['id' => $first->id, 'position' => 1]],
        ])->assertCreated()->assertJsonPath('data.products.0.id', $first->id);

        $id = $created->json('data.id');
        $this->actingAs($admin)->patchJson("/api/admin/collections/{$id}", [
            'name' => 'Phòng ngủ yên', 'products' => [['id' => $second->id, 'position' => 1]],
        ])->assertOk()->assertJsonPath('data.name', 'Phòng ngủ yên')->assertJsonCount(1, 'data.products');

        $this->actingAs($admin)->deleteJson("/api/admin/collections/{$id}")->assertNoContent();
        $this->assertDatabaseMissing('collections', ['id' => $id]);
    }

    public function test_customer_cannot_manage_collections_and_duplicate_positions_are_rejected(): void
    {
        $customer = User::factory()->create();
        $this->actingAs($customer)->getJson('/api/admin/collections')->assertForbidden();

        $admin = $this->makeSuperAdmin();
        $first = $this->product('den-san');
        $second = $this->product('ban-ben');
        $this->actingAs($admin)->postJson('/api/admin/collections', [
            'name' => 'Sai thứ tự', 'slug' => 'sai-thu-tu',
            'products' => [['id' => $first->id, 'position' => 1], ['id' => $second->id, 'position' => 1]],
        ])->assertUnprocessable();
    }
}
