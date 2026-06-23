<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Product;
use App\Models\User;
use App\Services\MediaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Guards the mime/size limits on the product media upload endpoint
 * (POST /api/admin/products/{product}/media).
 *
 * These limits were previously declared via withValidator()/addRules(), which
 * Laravel does NOT re-validate — so a 6 MB or wrong-mime file slipped through.
 * MediaService is mocked and must never be reached when validation rejects.
 */
class AdminProductMediaUploadTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeSuperAdmin();
        $this->product = Product::factory()->create();
    }

    public function test_rejects_oversized_image(): void
    {
        // Validation must reject before MediaService is ever invoked.
        $this->mock(MediaService::class, fn (MockInterface $m) => $m->shouldNotReceive('upload'));

        $this->actingAs($this->admin)
            ->postJson("/api/admin/products/{$this->product->id}/media", [
                'type' => 'image',
                'file' => UploadedFile::fake()->create('big.jpg', 6000, 'image/jpeg'), // 6 MB > 5 MB
            ])
            ->assertStatus(422);
    }

    public function test_rejects_wrong_mime_for_image(): void
    {
        $this->mock(MediaService::class, fn (MockInterface $m) => $m->shouldNotReceive('upload'));

        $this->actingAs($this->admin)
            ->postJson("/api/admin/products/{$this->product->id}/media", [
                'type' => 'image',
                'file' => UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf'),
            ])
            ->assertStatus(422);
    }

    public function test_rejects_oversized_video(): void
    {
        $this->mock(MediaService::class, fn (MockInterface $m) => $m->shouldNotReceive('upload'));

        $this->actingAs($this->admin)
            ->postJson("/api/admin/products/{$this->product->id}/media", [
                'type' => 'video',
                'file' => UploadedFile::fake()->create('big.mp4', 110000, 'video/mp4'), // 110 MB > 100 MB
            ])
            ->assertStatus(422);
    }

    public function test_rejects_wrong_mime_for_video(): void
    {
        $this->mock(MediaService::class, fn (MockInterface $m) => $m->shouldNotReceive('upload'));

        $this->actingAs($this->admin)
            ->postJson("/api/admin/products/{$this->product->id}/media", [
                'type' => 'video',
                'file' => UploadedFile::fake()->image('x.jpg'),
            ])
            ->assertStatus(422);
    }
}
