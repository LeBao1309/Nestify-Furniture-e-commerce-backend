<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<OrderItem> */
class OrderItemFactory extends Factory
{
    protected $model = OrderItem::class;

    public function definition(): array
    {
        $unitPrice = fake()->randomFloat(2, 100000, 10000000);

        return [
            'order_id'         => Order::factory(),
            'variant_id'       => ProductVariant::factory(),
            'unit_price'       => $unitPrice,
            'quantity'         => fake()->numberBetween(1, 5),
            'variant_snapshot' => [
                'product_name' => fake()->words(3, true),
                'sku'          => strtoupper(fake()->unique()->bothify('SKU-??-####')),
                'name'         => fake()->words(2, true),
                'attributes'   => ['color' => fake()->safeColorName()],
                'price'        => (float) $unitPrice,
            ],
        ];
    }
}
