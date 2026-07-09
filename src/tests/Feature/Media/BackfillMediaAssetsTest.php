<?php
declare(strict_types=1);
namespace Tests\Feature\Media;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BackfillMediaAssetsTest extends TestCase
{
    use RefreshDatabase;

    public function test_final_schema_shape_after_all_migrations(): void
    {
        // After all migrations run (RefreshDatabase via TestCase), product_media is the junction:
        $this->assertTrue(Schema::hasColumn('product_media', 'media_asset_id'));
        $this->assertFalse(Schema::hasColumn('product_media', 'cloudinary_id'));
        $this->assertFalse(Schema::hasColumn('product_media', 'url'));
        $this->assertTrue(Schema::hasColumn('media_assets', 'cloudinary_id'));
        $this->assertTrue(Schema::hasColumn('categories', 'media_asset_id'));
    }
}
