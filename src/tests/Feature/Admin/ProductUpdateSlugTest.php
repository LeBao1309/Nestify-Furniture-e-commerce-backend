<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regression: the admin product edit form always resubmits the (unchanged) slug.
 * The apiResource route names its param {product}, but UpdateProductRequest read
 * $this->route('id') → null → Rule::unique()->ignore(null) → the slug collides
 * with the product's own row → 422 on every edit. Reading the correct param fixes it.
 */
class ProductUpdateSlugTest extends TestCase
{
    use RefreshDatabase;

    public function test_updating_product_with_unchanged_slug_succeeds(): void
    {
        $admin = $this->makeSuperAdmin();
        $product = Product::factory()->create(['slug' => 'keep-this-slug']);

        $this->actingAs($admin)
            ->patchJson("/api/admin/products/{$product->id}", [
                'name' => 'Tên mới giữ nguyên slug',
                'slug' => 'keep-this-slug',   // ← unchanged, exactly what the UI sends
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Tên mới giữ nguyên slug');
    }

    public function test_updating_product_to_a_slug_used_by_another_still_rejected(): void
    {
        $admin = $this->makeSuperAdmin();
        Product::factory()->create(['slug' => 'taken-slug']);
        $product = Product::factory()->create(['slug' => 'my-slug']);

        $this->actingAs($admin)
            ->patchJson("/api/admin/products/{$product->id}", ['slug' => 'taken-slug'])
            ->assertStatus(422);
    }
}
