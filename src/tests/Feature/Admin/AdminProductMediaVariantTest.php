<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\MediaAsset;
use App\Models\Product;
use App\Models\ProductMedia;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\MediaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Per-variant media tagging: PATCH /api/admin/products/{product}/media/{media}
 * sets a media's variant_id (or clears it back to agnostic), and the public
 * product-detail response exposes variant_id so the storefront can filter.
 */
class AdminProductMediaVariantTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        // ProductMediaController constructs MediaService (→ Cloudinary SDK, which
        // needs env we don't set in tests). update()/destroy() never call it, so a
        // bare mock lets the controller resolve without touching Cloudinary.
        $this->mock(MediaService::class);
        $this->admin = $this->makeSuperAdmin();
        $this->product = Product::factory()->create();
    }

    private function makeMedia(?int $variantId = null, ?Product $product = null): ProductMedia
    {
        $asset = MediaAsset::factory()->create();

        return ProductMedia::create([
            'product_id'     => ($product ?? $this->product)->id,
            'variant_id'     => $variantId,
            'media_asset_id' => $asset->id,
            'sort_order'     => 0,
        ]);
    }

    public function test_tags_media_to_a_variant_of_the_product(): void
    {
        $variant = ProductVariant::factory()->create(['product_id' => $this->product->id]);
        $media = $this->makeMedia();

        $this->actingAs($this->admin)
            ->patchJson("/api/admin/products/{$this->product->id}/media/{$media->id}", [
                'variant_id' => $variant->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.variant_id', $variant->id);

        $this->assertSame($variant->id, $media->fresh()->variant_id);
    }

    public function test_untags_media_back_to_agnostic(): void
    {
        $variant = ProductVariant::factory()->create(['product_id' => $this->product->id]);
        $media = $this->makeMedia($variant->id);

        $this->actingAs($this->admin)
            ->patchJson("/api/admin/products/{$this->product->id}/media/{$media->id}", [
                'variant_id' => null,
            ])
            ->assertOk()
            ->assertJsonPath('data.variant_id', null);

        $this->assertNull($media->fresh()->variant_id);
    }

    public function test_rejects_variant_from_another_product(): void
    {
        $otherProduct = Product::factory()->create();
        $foreignVariant = ProductVariant::factory()->create(['product_id' => $otherProduct->id]);
        $media = $this->makeMedia();

        $this->actingAs($this->admin)
            ->patchJson("/api/admin/products/{$this->product->id}/media/{$media->id}", [
                'variant_id' => $foreignVariant->id,
            ])
            ->assertStatus(422);

        $this->assertNull($media->fresh()->variant_id);
    }

    public function test_rejects_media_belonging_to_another_product(): void
    {
        $otherProduct = Product::factory()->create();
        $foreignMedia = $this->makeMedia(null, $otherProduct);

        $this->actingAs($this->admin)
            ->patchJson("/api/admin/products/{$this->product->id}/media/{$foreignMedia->id}", [
                'variant_id' => null,
            ])
            ->assertStatus(403);
    }

    public function test_requires_variant_id_to_be_present(): void
    {
        $media = $this->makeMedia();

        $this->actingAs($this->admin)
            ->patchJson("/api/admin/products/{$this->product->id}/media/{$media->id}", [])
            ->assertStatus(422);
    }

    public function test_marks_exactly_one_product_media_as_thumbnail_without_changing_scope(): void
    {
        $variant = ProductVariant::factory()->create(['product_id' => $this->product->id]);
        $oldThumbnail = $this->makeMedia();
        $oldThumbnail->update(['is_thumbnail' => true]);
        $variantMedia = $this->makeMedia($variant->id);

        $this->actingAs($this->admin)
            ->patchJson("/api/admin/products/{$this->product->id}/media/{$variantMedia->id}", [
                'is_thumbnail' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_thumbnail', true)
            ->assertJsonPath('data.variant_id', $variant->id);

        $this->assertFalse($oldThumbnail->fresh()->is_thumbnail);
        $this->assertTrue($variantMedia->fresh()->is_thumbnail);
        $this->assertSame($variant->id, $variantMedia->fresh()->variant_id);
    }

    public function test_public_product_show_exposes_variant_id_on_media(): void
    {
        $variant = ProductVariant::factory()->create(['product_id' => $this->product->id]);
        $this->makeMedia($variant->id);

        $this->getJson("/api/products/{$this->product->slug}")
            ->assertOk()
            ->assertJsonPath('data.media.0.variant_id', $variant->id);
    }
}
