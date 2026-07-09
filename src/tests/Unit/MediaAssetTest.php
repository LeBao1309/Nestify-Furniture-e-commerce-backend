<?php
declare(strict_types=1);
namespace Tests\Unit;

use App\Models\Category;
use App\Models\MediaAsset;
use App\Models\Product;
use App\Models\ProductMedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MediaAssetTest extends TestCase
{
    use RefreshDatabase;

    public function test_usage_count_sums_product_attachments_and_categories(): void
    {
        $asset = MediaAsset::factory()->create();
        $this->assertSame(0, $asset->usageCount());

        $product = Product::factory()->create();
        ProductMedia::create(['product_id' => $product->id, 'media_asset_id' => $asset->id, 'sort_order' => 0]);
        Category::factory()->create(['media_asset_id' => $asset->id]);

        $this->assertSame(2, $asset->fresh()->usageCount());
    }
}
