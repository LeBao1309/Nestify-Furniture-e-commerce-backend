<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\MediaAsset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCategoryMediaTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_image_reads_from_library_asset(): void
    {
        $asset = MediaAsset::factory()->create(['url' => 'https://cdn.example/x.jpg']);

        $response = $this->actingAs($this->makeSuperAdmin())
            ->postJson('/api/admin/categories', [
                'name'           => 'Sofas',
                'slug'           => 'sofas',
                'parent_id'      => null,
                'media_asset_id' => $asset->id,
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.image_url', 'https://cdn.example/x.jpg')
            ->assertJsonPath('data.media_asset_id', $asset->id);

        $this->assertDatabaseHas('categories', [
            'slug'           => 'sofas',
            'media_asset_id' => $asset->id,
        ]);
    }
}
