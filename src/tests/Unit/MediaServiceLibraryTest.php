<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Exceptions\MediaInUseException;
use App\Models\Category;
use App\Models\MediaAsset;
use App\Services\MediaService;
use Cloudinary\Api\ApiResponse;
use Cloudinary\Api\Upload\UploadApi;
use Cloudinary\Cloudinary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class MediaServiceLibraryTest extends TestCase
{
    use RefreshDatabase;

    public function test_delete_asset_blocks_when_in_use(): void
    {
        // Decision: mock the Cloudinary client with no expectations set on
        // uploadApi()/destroy() — deleteAsset() must throw BEFORE ever
        // touching Cloudinary when the asset is still in use. If the
        // implementation regressed to call destroy() first, this mock would
        // raise "no matching handler" rather than silently passing.
        $cloudinary = Mockery::mock(Cloudinary::class);
        $service = new MediaService($cloudinary);

        $asset = MediaAsset::factory()->create();
        Category::factory()->create(['media_asset_id' => $asset->id]);

        try {
            $service->deleteAsset($asset);
            $this->fail('Expected MediaInUseException was not thrown.');
        } catch (MediaInUseException $e) {
            $this->assertSame(1, $e->usageCount);
        }

        // The asset must survive: the exception unwinds before the delete().
        $this->assertDatabaseHas('media_assets', ['id' => $asset->id]);
    }

    public function test_delete_asset_destroys_cloudinary_and_row_when_unused(): void
    {
        $uploadApi = Mockery::mock(UploadApi::class);
        $uploadApi->shouldReceive('destroy')
            ->once()
            ->with(Mockery::type('string'), ['resource_type' => 'auto'])
            ->andReturn(new ApiResponse(['result' => 'ok'], []));

        $cloudinary = Mockery::mock(Cloudinary::class);
        $cloudinary->shouldReceive('uploadApi')->once()->andReturn($uploadApi);

        $service = new MediaService($cloudinary);

        $asset = MediaAsset::factory()->create();

        $service->deleteAsset($asset);

        $this->assertDatabaseMissing('media_assets', ['id' => $asset->id]);
    }
}
