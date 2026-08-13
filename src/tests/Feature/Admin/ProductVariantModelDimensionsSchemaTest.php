<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Http\Resources\AdminProductVariantResource;
use App\Http\Resources\ProductVariantResource;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductVariantModelDimensionsSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_model_dimension_columns_exist_and_are_cast_correctly(): void
    {
        foreach ([
            'model_3d_key', 'model_source_bounds', 'model_axis_map',
            'model_reference_dimension', 'model_reference_axis',
            'model_reference_value_cm', 'model_scale_factor', 'width_cm',
            'height_cm', 'depth_cm', 'model_scaled_at',
        ] as $column) {
            $this->assertTrue(Schema::hasColumn('product_variants', $column), "Missing column: {$column}");
        }

        $variant = ProductVariant::factory()->create([
            'model_3d_key' => 'models/variants/1/model-scaled.glb',
            'model_source_bounds' => ['x' => 0.5, 'y' => 0.25, 'z' => 1.0],
            'model_axis_map' => ['width' => 'z', 'height' => 'y', 'depth' => 'x'],
            'model_reference_dimension' => 'width',
            'model_reference_axis' => 'z',
            'model_reference_value_cm' => '250.00',
            'model_scale_factor' => '2.50000000',
            'width_cm' => '250.00',
            'height_cm' => '62.50',
            'depth_cm' => '125.00',
            'model_scaled_at' => '2026-07-16 12:00:00',
        ])->fresh();

        $this->assertSame(['x' => 0.5, 'y' => 0.25, 'z' => 1], $variant->model_source_bounds);
        // PostgreSQL jsonb does not preserve object-key order; semantic mapping does.
        $this->assertEqualsCanonicalizing(['width' => 'z', 'height' => 'y', 'depth' => 'x'], $variant->model_axis_map);
        $this->assertSame('250.00', $variant->model_reference_value_cm);
        $this->assertSame('2.50000000', $variant->model_scale_factor);
        $this->assertSame('250.00', $variant->width_cm);
        $this->assertInstanceOf(Carbon::class, $variant->model_scaled_at);
    }

    public function test_public_resource_exposes_confirmed_dimensions_but_keeps_processing_metadata_admin_only(): void
    {
        $variant = ProductVariant::factory()->create([
            'model_3d_url' => 'https://models.example.test/model.glb',
            'model_3d_key' => 'models/variants/1/model.glb',
            'model_source_bounds' => ['x' => 1, 'y' => 0.5, 'z' => 0.75],
            'model_scale_factor' => '2.00000000',
            'model_axis_map' => ['width' => 'z', 'height' => 'y', 'depth' => 'x'],
            'width_cm' => '200.00',
            'height_cm' => '90.00',
            'depth_cm' => '100.00',
            'model_scaled_at' => now(),
        ]);

        $request = Request::create('/');
        $public = (new ProductVariantResource($variant))->toArray($request);
        $admin = (new AdminProductVariantResource($variant))->toArray($request);

        $this->assertSame('https://models.example.test/model.glb', $public['model_3d_url']);
        $this->assertTrue($public['model_scale_confirmed']);
        $this->assertFalse($public['model_variant_fidelity_confirmed']);
        $this->assertArrayNotHasKey('model_3d_key', $public);
        $this->assertArrayNotHasKey('model_scale_factor', $public);
        $this->assertSame(200.0, $public['width_cm']);
        $this->assertSame(90.0, $public['height_cm']);
        $this->assertSame(100.0, $public['depth_cm']);
        $this->assertSame(['x' => 1.0, 'y' => 0.9, 'z' => 2.0], $public['model_size']);

        $this->assertSame('models/variants/1/model.glb', $admin['model_3d_key']);
        $this->assertSame(2.0, $admin['model_scale_factor']);
        $this->assertSame(200.0, $admin['width_cm']);
        $this->assertNotNull($admin['model_scaled_at']);
    }
}
