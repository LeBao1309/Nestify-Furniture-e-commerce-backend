<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\GlbScaleProcessor;
use App\Services\VariantModelStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Mockery\MockInterface;
use Tests\TestCase;

class VariantModelWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeSuperAdmin();
        config(['filesystems.disks.r2.url' => 'https://models.example.test']);
    }

    public function test_full_presign_measure_preview_and_confirm_happy_path(): void
    {
        $variant = $this->leafVariant();
        $storage = $this->mockStorageForPresign();
        $storage->shouldReceive('copyToLocal')->twice();
        $storage->shouldReceive('putImmutable')->once();
        $storage->shouldReceive('publicUrl')->once()->andReturnUsing(
            fn (string $key) => 'https://models.example.test/'.$key,
        );
        $storage->shouldReceive('delete')->once()->withArgs(
            fn (string $key) => str_starts_with($key, "models/staging/{$variant->id}/"),
        );

        $this->mock(GlbScaleProcessor::class, function (MockInterface $mock) {
            $mock->shouldReceive('measure')->once()->ordered()->andReturn(['x' => 0.5, 'y' => 0.25, 'z' => 1.0]);
            $mock->shouldReceive('bake')->once()->andReturnUsing(function ($input, $output) {
                file_put_contents($output, 'deterministic-baked-glb');

                return ['x' => 1.25, 'y' => 0.625, 'z' => 2.5];
            });
            $mock->shouldReceive('measure')->once()->ordered()->andReturn(['x' => 1.25, 'y' => 0.625, 'z' => 2.5]);
        });

        $presign = $this->actingAs($this->admin)
            ->postJson("/api/admin/variants/{$variant->id}/model/presign")
            ->assertOk()
            ->assertJsonPath('data.presigned_url', 'https://r2-upload.example.test/signed')
            ->json('data');

        $token = $presign['staging_token'];
        $this->actingAs($this->admin)
            ->postJson("/api/admin/variants/{$variant->id}/model/measure", ['staging_token' => $token])
            ->assertOk()
            ->assertJsonPath('data.bounds.z', 1);

        $payload = $this->confirmPayload($token, false);
        $this->actingAs($this->admin)
            ->postJson("/api/admin/variants/{$variant->id}/model/confirm", $payload)
            ->assertOk()
            ->assertJsonPath('data.scale_factor', 2.5)
            ->assertJsonPath('data.width_cm', 250)
            ->assertJsonPath('data.height_cm', 62.5)
            ->assertJsonPath('data.depth_cm', 125);

        $this->assertNull($variant->fresh()->model_scaled_at);

        $payload['confirmed'] = true;
        $this->actingAs($this->admin)
            ->postJson("/api/admin/variants/{$variant->id}/model/confirm", $payload)
            ->assertOk()
            ->assertJsonPath('data.variant.width_cm', 250)
            ->assertJsonPath('data.variant.model_reference_axis', 'z');

        $saved = $variant->fresh();
        $this->assertSame('2.50000000', $saved->model_scale_factor);
        $this->assertSame('250.00', $saved->width_cm);
        $this->assertSame('62.50', $saved->height_cm);
        $this->assertSame('125.00', $saved->depth_cm);
        $this->assertNotNull($saved->model_scaled_at);
        $this->assertStringStartsWith("models/variants/{$variant->id}/", $saved->model_3d_key);
    }

    public function test_confirm_without_measure_fails(): void
    {
        $variant = $this->leafVariant();
        $this->mockStorageForPresign();

        $token = $this->actingAs($this->admin)
            ->postJson("/api/admin/variants/{$variant->id}/model/presign")
            ->json('data.staging_token');

        $this->actingAs($this->admin)
            ->postJson("/api/admin/variants/{$variant->id}/model/confirm", $this->confirmPayload($token, true))
            ->assertUnprocessable()
            ->assertJsonPath('error.details.fields.staging_token.0', 'Phiên tải mô hình chưa được đo, đã hết hạn hoặc không thuộc biến thể này.');
    }

    public function test_expired_staging_token_fails_measure(): void
    {
        Carbon::setTestNow('2026-07-16 10:00:00');
        $variant = $this->leafVariant();
        $this->mockStorageForPresign();

        $token = $this->actingAs($this->admin)
            ->postJson("/api/admin/variants/{$variant->id}/model/presign")
            ->json('data.staging_token');
        Carbon::setTestNow('2026-07-16 10:31:00');

        $this->actingAs($this->admin)
            ->postJson("/api/admin/variants/{$variant->id}/model/measure", ['staging_token' => $token])
            ->assertUnprocessable()
            ->assertJsonPath('error.details.fields.staging_token.0', 'Phiên tải mô hình đã hết hạn hoặc không thuộc biến thể này.');
    }

    public function test_new_variant_under_root_category_is_blocked_at_confirm(): void
    {
        $root = Category::factory()->create();
        Category::factory()->create(['parent_id' => $root->id]);
        $variant = ProductVariant::factory()->for(Product::factory()->for($root))->create();

        $this->actingAs($this->admin)
            ->postJson("/api/admin/variants/{$variant->id}/model/confirm", $this->confirmPayload('token', false))
            ->assertUnprocessable()
            ->assertJsonPath(
                'error.details.fields.category.0',
                'Sản phẩm phải thuộc một danh mục con cụ thể trước khi xác nhận kích thước mô hình 3D.',
            );
    }

    public function test_baked_bounds_mismatch_aborts_without_persisting_or_uploading(): void
    {
        $variant = $this->leafVariant();
        $storage = $this->mockStorageForPresign();
        $storage->shouldReceive('copyToLocal')->twice();
        $storage->shouldNotReceive('putImmutable');
        $this->mock(GlbScaleProcessor::class, function (MockInterface $mock) {
            $mock->shouldReceive('measure')->once()->ordered()->andReturn(['x' => 0.5, 'y' => 0.25, 'z' => 1.0]);
            $mock->shouldReceive('bake')->once()->andReturnUsing(function ($input, $output) {
                file_put_contents($output, 'bad-baked-glb');

                return ['x' => 9.0, 'y' => 9.0, 'z' => 9.0];
            });
            $mock->shouldReceive('measure')->once()->ordered()->andReturn(['x' => 9.0, 'y' => 9.0, 'z' => 9.0]);
        });

        $token = $this->presignAndMeasure($variant);
        $this->actingAs($this->admin)
            ->postJson("/api/admin/variants/{$variant->id}/model/confirm", $this->confirmPayload($token, true))
            ->assertUnprocessable()
            ->assertJsonPath('error.details.fields.model.0', 'Kích thước mô hình sau khi bake không khớp ở trục X.');

        $this->assertNull($variant->fresh()->model_scaled_at);
    }

    public function test_duplicate_confirm_consumes_token_and_uploads_exactly_once(): void
    {
        $variant = $this->leafVariant();
        $storage = $this->mockStorageForPresign();
        $storage->shouldReceive('copyToLocal')->twice();
        $storage->shouldReceive('putImmutable')->once();
        $storage->shouldReceive('publicUrl')->once()->andReturn('https://models.example.test/final.glb');
        $storage->shouldReceive('delete')->once()->withArgs(
            fn (string $key) => str_starts_with($key, 'models/staging/'),
        );
        $this->mock(GlbScaleProcessor::class, function (MockInterface $mock) {
            $mock->shouldReceive('measure')->once()->ordered()->andReturn(['x' => 0.5, 'y' => 0.25, 'z' => 1.0]);
            $mock->shouldReceive('bake')->once()->andReturnUsing(function ($input, $output) {
                file_put_contents($output, 'one-final-object');

                return ['x' => 1.25, 'y' => 0.625, 'z' => 2.5];
            });
            $mock->shouldReceive('measure')->once()->ordered()->andReturn(['x' => 1.25, 'y' => 0.625, 'z' => 2.5]);
        });

        $token = $this->presignAndMeasure($variant);
        $payload = $this->confirmPayload($token, true);
        $this->actingAs($this->admin)
            ->postJson("/api/admin/variants/{$variant->id}/model/confirm", $payload)
            ->assertOk();
        $firstKey = $variant->fresh()->model_3d_key;

        $this->actingAs($this->admin)
            ->postJson("/api/admin/variants/{$variant->id}/model/confirm", $payload)
            ->assertUnprocessable();

        $this->assertSame($firstKey, $variant->fresh()->model_3d_key);
        $this->assertDatabaseCount('product_variants', 1);
    }

    private function leafVariant(): ProductVariant
    {
        $leaf = Category::factory()->create(['name' => 'Ghế sofa', 'slug' => 'ghe-sofa']);

        return ProductVariant::factory()->for(Product::factory()->for($leaf))->create();
    }

    private function mockStorageForPresign(): MockInterface
    {
        return $this->mock(VariantModelStorage::class, function (MockInterface $mock) {
            $mock->shouldReceive('temporaryUploadUrl')->once()->andReturn([
                'url' => 'https://r2-upload.example.test/signed',
                'headers' => ['Content-Type' => ['model/gltf-binary']],
            ]);
        });
    }

    private function presignAndMeasure(ProductVariant $variant): string
    {
        $token = $this->actingAs($this->admin)
            ->postJson("/api/admin/variants/{$variant->id}/model/presign")
            ->json('data.staging_token');
        $this->actingAs($this->admin)
            ->postJson("/api/admin/variants/{$variant->id}/model/measure", ['staging_token' => $token])
            ->assertOk();

        return $token;
    }

    /** @return array<string,mixed> */
    private function confirmPayload(string $token, bool $confirmed): array
    {
        return [
            'staging_token' => $token,
            'axis_map' => ['width' => 'z', 'height' => 'y', 'depth' => 'x'],
            'reference_dimension' => 'width',
            'reference_value_cm' => 250,
            'confirmed' => $confirmed,
        ];
    }
}
