<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Address;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Address> */
class AddressFactory extends Factory
{
    protected $model = Address::class;

    public function definition(): array
    {
        return [
            'user_id'        => User::factory(),
            'recipient_name' => fake()->name(),
            'phone'          => '09' . fake()->numerify('#########'),
            'address_line1'  => fake()->streetAddress(),
            'address_line2'  => null,
            'city'           => 'Hà Nội',
            'province'       => 'Hà Nội',
            'postal_code'    => fake()->postcode(),
            'is_default'     => false,
        ];
    }

    public function default(): static
    {
        return $this->state(fn () => ['is_default' => true]);
    }
}
