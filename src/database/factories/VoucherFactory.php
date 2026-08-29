<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\VoucherType;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Voucher>
 */
class VoucherFactory extends Factory
{
    protected $model = Voucher::class;

    public function definition(): array
    {
        return [
            'code'               => strtoupper(fake()->unique()->bothify('VOUCHER-####')),
            'type'               => VoucherType::Fixed,
            'value'              => 50000,
            'max_discount'       => null,
            'min_order_value'    => 0,
            'max_usage_total'    => 100,
            'current_usage'      => 0,
            'max_usage_per_user' => 1,
            'starts_at'          => null,
            'expires_at'         => null,
            'status'             => 'active',
            'is_public'          => true,
        ];
    }

    public function percentage(): static
    {
        return $this->state(fn () => [
            'type'         => VoucherType::Percentage,
            'value'        => 10,
            'max_discount' => 100000,
        ]);
    }

    public function exhausted(): static
    {
        return $this->state(fn () => [
            'max_usage_total' => 1,
            'current_usage'   => 1,
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn () => [
            'expires_at' => now()->subDay(),
        ]);
    }
}
