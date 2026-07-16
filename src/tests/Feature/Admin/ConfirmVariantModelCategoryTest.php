<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Http\Requests\Admin\ConfirmVariantModelRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as LaravelValidator;
use Tests\TestCase;

class ConfirmVariantModelCategoryTest extends TestCase
{
    use RefreshDatabase;

    private function validate(ProductVariant $variant): LaravelValidator
    {
        $input = [
            'staging_token' => 'test-token',
            'axis_map' => ['width' => 'x', 'height' => 'y', 'depth' => 'z'],
            'reference_dimension' => 'width',
            'reference_value_cm' => 200,
            'confirmed' => false,
        ];

        $request = ConfirmVariantModelRequest::create('/', 'POST', $input);
        $request->setContainer($this->app);
        $request->setRouteResolver(fn () => new class($variant)
        {
            public function __construct(private readonly ProductVariant $variant) {}

            public function parameter(string $key): mixed
            {
                return $key === 'variant' ? $this->variant : null;
            }
        });

        $validator = Validator::make($input, $request->rules(), $request->messages());
        $request->withValidator($validator);

        return $validator;
    }

    public function test_new_variant_under_leaf_category_passes(): void
    {
        $leaf = Category::factory()->create();
        $variant = ProductVariant::factory()->for(Product::factory()->for($leaf))->create();

        $this->assertTrue($this->validate($variant)->passes());
    }

    public function test_new_variant_under_category_with_children_fails_in_vietnamese(): void
    {
        $root = Category::factory()->create();
        Category::factory()->create(['parent_id' => $root->id]);
        $variant = ProductVariant::factory()->for(Product::factory()->for($root))->create();

        $validator = $this->validate($variant);

        $this->assertFalse($validator->passes());
        $this->assertSame(
            'Sản phẩm phải thuộc một danh mục con cụ thể trước khi xác nhận kích thước mô hình 3D.',
            $validator->errors()->first('category'),
        );
    }

    public function test_pre_rollout_variant_under_root_category_is_grandfathered(): void
    {
        $root = Category::factory()->create();
        Category::factory()->create(['parent_id' => $root->id]);
        $variant = ProductVariant::factory()
            ->for(Product::factory()->for($root))
            ->create(['created_at' => '2026-07-15 00:00:00']);

        $this->assertTrue($this->validate($variant)->passes());
        $this->assertDatabaseHas('product_variants', ['id' => $variant->id]);
    }
}
