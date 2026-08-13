<?php
declare(strict_types=1);
namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\MediaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MediaLibraryTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return $this->makeSuperAdmin(User::factory()->verified()->create());
    }

    public function test_lists_assets_with_usage_count_and_unused_filter(): void
    {
        // MediaLibraryController constructor-injects MediaService (needed by
        // store/destroy). Even though index() never calls it, Laravel still
        // resolves the full constructor when building the controller, which
        // would try to build a real Cloudinary client and fail in this test
        // env (no CLOUDINARY_* env vars). Mock it here — same pattern as
        // AdminProductMediaUploadTest — so only the DI resolution is stubbed.
        $this->mock(MediaService::class);

        $used   = MediaAsset::factory()->create();
        $unused = MediaAsset::factory()->create();
        Category::factory()->create(['media_asset_id' => $used->id]);

        $this->actingAs($this->admin())->getJson('/api/admin/media?unused=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $unused->id)
            ->assertJsonPath('data.0.usage_count', 0);
    }

    public function test_delete_in_use_asset_returns_409(): void
    {
        $this->mock(MediaService::class)->shouldReceive('deleteAsset')
            ->andThrow(new \App\Exceptions\MediaInUseException(2));
        $asset = MediaAsset::factory()->create();

        $this->actingAs($this->admin())->deleteJson("/api/admin/media/{$asset->id}")
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'MEDIA_IN_USE')
            ->assertJsonPath('error.details.usage_count', 2);
    }

    public function test_searches_assets_case_insensitively_across_filename_and_alt_text_words(): void
    {
        $this->mock(MediaService::class);

        $matchingAlt = MediaAsset::factory()->create([
            'original_filename' => 'asset-01.jpg',
            'alt_text' => 'Ghế Sofa Phòng Khách',
        ]);
        $matchingFilename = MediaAsset::factory()->create([
            'original_filename' => 'BAN-AN-GO-SOI.jpg',
            'alt_text' => null,
        ]);
        MediaAsset::factory()->create([
            'original_filename' => 'giuong-ngu.jpg',
            'alt_text' => 'Giường ngủ',
        ]);

        $this->actingAs($this->admin())->getJson('/api/admin/media?search=sofa%20kh%C3%A1ch')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $matchingAlt->id);

        $this->actingAs($this->admin())->getJson('/api/admin/media?search=ban-an-go')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $matchingFilename->id);
    }
}
