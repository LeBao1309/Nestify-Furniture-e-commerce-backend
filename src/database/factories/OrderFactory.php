<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Order> */
class OrderFactory extends Factory
{
    protected $model = Order::class;

    public function definition(): array
    {
        $subtotal = fake()->randomFloat(2, 100000, 10000000);

        return [
            'user_id'         => User::factory(),
            'voucher_id'      => null,
            'status'          => OrderStatus::PendingPayment,
            'subtotal'        => $subtotal,
            'discount_amount' => 0,
            'total'           => $subtotal,
            'notes'           => null,
        ];
    }

    public function paid(): static
    {
        return $this->state(fn () => ['status' => OrderStatus::Paid]);
    }

    public function cancelled(): static
    {
        return $this->state(fn () => ['status' => OrderStatus::Cancelled]);
    }

    public function processing(): static
    {
        return $this->state(fn () => ['status' => OrderStatus::Processing]);
    }

    public function shipped(): static
    {
        return $this->state(fn () => ['status' => OrderStatus::Shipped]);
    }

    public function delivered(): static
    {
        return $this->state(fn () => ['status' => OrderStatus::Delivered]);
    }
}
