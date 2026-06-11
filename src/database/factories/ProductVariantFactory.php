<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductVariant>
 */
class ProductVariantFactory extends Factory
{
    protected $model = ProductVariant::class;

    public function definition(): array
    {
        return [
            'product_id'        => Product::factory(),
            'sku'               => 'SKU-' . fake()->unique()->bothify('??-####'),
            'name'              => fake()->words(2, true),
            'attributes'        => ['color' => fake()->safeColorName()],
            'price'             => fake()->numberBetween(100000, 10000000),
            'stock_quantity'    => 100,
            'reserved_quantity' => 0,
            'model_3d_url'      => null,
            'is_active'         => true,
        ];
    }

    public function outOfStock(): static
    {
        return $this->state(fn () => [
            'stock_quantity'    => 0,
            'reserved_quantity' => 0,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
