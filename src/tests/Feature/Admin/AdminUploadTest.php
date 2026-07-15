<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\User;
use App\Services\MediaService;
use App\Services\R2ModelSpikeService;
use Cloudinary\Exception\ConfigurationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Covers the generic kind-driven upload endpoint and the category image cleanup
 * wiring. MediaService is mocked so no real Cloudinary call is made.
 */
class AdminUploadTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeSuperAdmin();
    }

    public function test_admin_uploads_image_returns_url_and_public_id(): void
    {
        $this->mock(R2ModelSpikeService::class, fn (MockInterface $m) => $m->shouldNotReceive('upload'));
        $this->mock(MediaService::class, function (MockInterface $m) {
            $m->shouldReceive('uploadRaw')
                ->once()
                ->andReturn([
                    'url' => 'https://res.cloudinary.com/demo/image/upload/sofa.webp',
                    'public_id' => 'furniture/products/sofa',
                ]);
        });

        $this->actingAs($this->admin)
            ->postJson('/api/admin/uploads', [
                'kind' => 'image',
                'file' => UploadedFile::fake()->image('sofa.jpg'),
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.url', 'https://res.cloudinary.com/demo/image/upload/sofa.webp')
            ->assertJsonPath('data.public_id', 'furniture/products/sofa');
    }

    public function test_admin_uploads_video_through_cloudinary_media_service(): void
    {
        $this->mock(R2ModelSpikeService::class, fn (MockInterface $m) => $m->shouldNotReceive('upload'));
        $this->mock(MediaService::class, function (MockInterface $m) {
            $m->shouldReceive('uploadRaw')
                ->once()
                ->withArgs(fn (UploadedFile $file, string $kind) => $kind === 'video')
                ->andReturn([
                    'url' => 'https://res.cloudinary.com/demo/video/upload/sofa.mp4',
                    'public_id' => 'furniture/products/sofa-video',
                ]);
        });

        $this->actingAs($this->admin)
            ->postJson('/api/admin/uploads', [
                'kind' => 'video',
                'file' => UploadedFile::fake()->create('sofa.mp4', 100, 'video/mp4'),
            ])
            ->assertCreated()
            ->assertJsonPath('data.public_id', 'furniture/products/sofa-video');
    }

    public function test_admin_uploads_glb_to_r2_and_returns_public_model_url(): void
    {
        $this->mock(MediaService::class, fn (MockInterface $m) => $m->shouldNotReceive('uploadRaw'));
        $this->mock(R2ModelSpikeService::class, function (MockInterface $m) {
            $m->shouldReceive('upload')->once()->withArgs(fn (string $path) => is_file($path))->andReturn([
                'key' => 'spikes/models/sofa.glb',
                'url' => 'https://models.nestify.asia/spikes/models/sofa.glb',
                'bytes' => 1024,
                'content_type' => 'model/gltf-binary',
            ]);
        });

        $this->actingAs($this->admin)
            ->postJson('/api/admin/uploads', [
                'kind' => 'model',
                'file' => UploadedFile::fake()->create('sofa.glb', 1, 'model/gltf-binary'),
            ])
            ->assertCreated()
            ->assertJsonPath('data.url', 'https://models.nestify.asia/spikes/models/sofa.glb')
            ->assertJsonMissingPath('data.secret');
    }

    public function test_upload_rejects_unknown_kind(): void
    {
        // Mock so the controller can be constructed without Cloudinary config;
        // validation must reject before the service is ever called.
        $this->mock(MediaService::class, fn (MockInterface $m) => $m->shouldNotReceive('uploadRaw'));

        $this->actingAs($this->admin)
            ->postJson('/api/admin/uploads', [
                'kind' => 'bogus',
                'file' => UploadedFile::fake()->image('x.jpg'),
            ])
            ->assertStatus(422);
    }

    public function test_upload_rejects_wrong_mime_for_image_kind(): void
    {
        $this->mock(MediaService::class, fn (MockInterface $m) => $m->shouldNotReceive('uploadRaw'));

        $this->actingAs($this->admin)
            ->postJson('/api/admin/uploads', [
                'kind' => 'image',
                'file' => UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf'),
            ])
            ->assertStatus(422);
    }

    public function test_upload_rejects_oversized_image(): void
    {
        $this->mock(MediaService::class, fn (MockInterface $m) => $m->shouldNotReceive('uploadRaw'));

        $this->actingAs($this->admin)
            ->postJson('/api/admin/uploads', [
                'kind' => 'image',
                'file' => UploadedFile::fake()->create('big.jpg', 6000, 'image/jpeg'), // 6 MB > 5 MB
            ])
            ->assertStatus(422);
    }

    public function test_non_admin_cannot_upload(): void
    {
        config([
            'cloudinary.cloud_name' => null,
            'cloudinary.api_key' => null,
            'cloudinary.api_secret' => null,
        ]);
        $this->mock(MediaService::class, fn (MockInterface $m) => $m->shouldNotReceive('uploadRaw'));
        $this->mock(R2ModelSpikeService::class, fn (MockInterface $m) => $m->shouldNotReceive('upload'));
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)
            ->postJson('/api/admin/uploads', [
                'kind' => 'image',
                'file' => UploadedFile::fake()->image('x.jpg'),
            ])
            ->assertStatus(403);
    }

    public function test_model_with_invalid_glb_header_is_rejected_without_cloudinary(): void
    {
        $this->mock(MediaService::class, fn (MockInterface $m) => $m->shouldNotReceive('uploadRaw'));

        $this->actingAs($this->admin)
            ->postJson('/api/admin/uploads', [
                'kind' => 'model',
                'file' => UploadedFile::fake()->create('invalid.glb', 1, 'model/gltf-binary'),
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'INVALID_GLB');
    }

    public function test_authorized_image_still_observes_missing_cloudinary_configuration(): void
    {
        config([
            'cloudinary.cloud_name' => null,
            'cloudinary.api_key' => null,
            'cloudinary.api_secret' => null,
        ]);
        $this->mock(R2ModelSpikeService::class, fn (MockInterface $m) => $m->shouldNotReceive('upload'));
        $this->withoutExceptionHandling();
        $this->expectException(ConfigurationException::class);

        $this->actingAs($this->admin)
            ->postJson('/api/admin/uploads', [
                'kind' => 'image',
                'file' => UploadedFile::fake()->image('sofa.jpg'),
            ]);
    }

    public function test_updating_category_image_deletes_old_cloudinary_asset(): void
    {
        $category = Category::create([
            'name' => 'Sofa',
            'slug' => 'sofa',
            'image_url' => 'https://res.cloudinary.com/demo/image/upload/old.webp',
            'image_public_id' => 'furniture/products/old',
        ]);

        $this->mock(MediaService::class, function (MockInterface $m) {
            $m->shouldReceive('destroyRaw')->once()->with('furniture/products/old');
        });

        $this->actingAs($this->admin)
            ->patchJson("/api/admin/categories/{$category->id}", [
                'image_url' => 'https://res.cloudinary.com/demo/image/upload/new.webp',
                'image_public_id' => 'furniture/products/new',
            ])
            ->assertOk()
            ->assertJsonPath('data.image_public_id', 'furniture/products/new');
    }

    public function test_partial_category_update_keeps_existing_image(): void
    {
        $category = Category::create([
            'name' => 'Sofa',
            'slug' => 'sofa',
            'image_url' => 'https://res.cloudinary.com/demo/image/upload/keep.webp',
            'image_public_id' => 'furniture/products/keep',
        ]);

        // destroyRaw must NOT fire when the payload omits image_public_id.
        $this->mock(MediaService::class, function (MockInterface $m) {
            $m->shouldNotReceive('destroyRaw');
        });

        $this->actingAs($this->admin)
            ->patchJson("/api/admin/categories/{$category->id}", ['name' => 'Sofa Updated'])
            ->assertOk()
            ->assertJsonPath('data.image_public_id', 'furniture/products/keep');
    }
}
