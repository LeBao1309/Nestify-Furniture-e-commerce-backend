<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\MediaAsset;
use App\Models\Product;
use App\Models\ProductMedia;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * POST /api/admin/products/{product}/media/attach — attach existing Media
 * Library assets to a product (optionally tagged to a variant).
 *
 * DELETE /api/admin/products/{product}/media/{media} — now DETACHES: removes
 * the product_media junction row only, keeping the reusable MediaAsset (and
 * its Cloudinary file) intact.
 *
 * Decision: this class does NOT mock MediaService, unlike
 * AdminProductMediaVariantTest. attach()/detach() make no Cloudinary calls —
 * they only touch the DB — so the real service can run in tests.
 */
class AdminMediaAttachTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // AppServiceProvider binds Cloudinary::class as a singleton built from
        // config('cloudinary.*'); the SDK's Configuration::validate() throws
        // unless cloud_name is non-empty, regardless of whether any Cloudinary
        // API call actually happens. Since attach()/detach() never call
        // Cloudinary, this fake value only satisfies DI construction — no
        // network call is made in these tests.
        config(['cloudinary.cloud_name' => 'test']);
    }

    public function test_attach_existing_assets_appends_and_tags_variant(): void
    {
        $admin = $this->makeSuperAdmin();
        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
        $a1 = MediaAsset::factory()->create();
        $a2 = MediaAsset::factory()->create();

        $this->actingAs($admin)
            ->postJson("/api/admin/products/{$product->id}/media/attach", [
                'media_asset_ids' => [$a1->id, $a2->id],
                'variant_id'      => $variant->id,
            ])
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->assertDatabaseHas('product_media', [
            'product_id'     => $product->id,
            'media_asset_id' => $a1->id,
            'variant_id'     => $variant->id,
        ]);
        $this->assertDatabaseHas('product_media', [
            'product_id'     => $product->id,
            'media_asset_id' => $a2->id,
            'variant_id'     => $variant->id,
        ]);
    }

    public function test_detach_removes_attachment_but_keeps_asset(): void
    {
        $admin = $this->makeSuperAdmin();
        $product = Product::factory()->create();
        $asset = MediaAsset::factory()->create();
        $media = ProductMedia::create([
            'product_id'     => $product->id,
            'media_asset_id' => $asset->id,
            'sort_order'     => 0,
        ]);

        $this->actingAs($admin)
            ->deleteJson("/api/admin/products/{$product->id}/media/{$media->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('product_media', ['id' => $media->id]);
        $this->assertDatabaseHas('media_assets', ['id' => $asset->id]);
    }
}
