<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The variant SKU is optional from the admin UI — when omitted, the server
 * generates a unique code from the product slug (POST /api/admin/products/{id}/variants).
 */
class VariantSkuAutogenTest extends TestCase
{
    use RefreshDatabase;

    public function test_sku_is_generated_from_slug_when_omitted(): void
    {
        $admin = $this->makeSuperAdmin();
        $product = Product::factory()->create(['slug' => 'ghe-sofa-da']);

        $this->actingAs($admin)
            ->postJson("/api/admin/products/{$product->id}/variants", [
                'name' => 'Nâu',
                'price' => 5000000,
                'stock_quantity' => 5,
            ])
            ->assertCreated()
            ->assertJsonPath('data.sku', 'GHE-SOFA-DA-01');
    }

    public function test_generated_skus_do_not_collide(): void
    {
        $admin = $this->makeSuperAdmin();
        $product = Product::factory()->create(['slug' => 'ban-tra-go']);

        $first = $this->actingAs($admin)
            ->postJson("/api/admin/products/{$product->id}/variants", ['name' => 'A', 'price' => 100, 'stock_quantity' => 1])
            ->assertCreated()
            ->json('data.sku');

        $second = $this->actingAs($admin)
            ->postJson("/api/admin/products/{$product->id}/variants", ['name' => 'B', 'price' => 100, 'stock_quantity' => 1])
            ->assertCreated()
            ->json('data.sku');

        $this->assertNotSame($first, $second);
        $this->assertSame('BAN-TRA-GO-01', $first);
        $this->assertSame('BAN-TRA-GO-02', $second);
    }

    public function test_explicit_sku_is_respected(): void
    {
        $admin = $this->makeSuperAdmin();
        $product = Product::factory()->create(['slug' => 'tu-quan-ao']);

        $this->actingAs($admin)
            ->postJson("/api/admin/products/{$product->id}/variants", [
                'sku' => 'CUSTOM-SKU-9',
                'name' => 'Trắng',
                'price' => 100,
                'stock_quantity' => 1,
            ])
            ->assertCreated()
            ->assertJsonPath('data.sku', 'CUSTOM-SKU-9');
    }
}
