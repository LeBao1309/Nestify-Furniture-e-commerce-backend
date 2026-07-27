<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\RoomScene;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<RoomScene> */
class RoomSceneFactory extends Factory
{
    protected $model = RoomScene::class;

    public function definition(): array
    {
        return [
            'user_id'     => User::factory(),
            'name'        => fake()->words(3, true),
            'description' => fake()->sentence(),
            'room_type'   => 'other',
            'width'       => fake()->randomFloat(2, 2, 10),
            'depth'       => fake()->randomFloat(2, 2, 10),
            'height'      => fake()->randomFloat(2, 2, 4),
            'is_public'   => false,
            'share_token' => null,
        ];
    }

    public function public(): static
    {
        return $this->state(fn () => [
            'is_public'   => true,
            'share_token' => Str::random(32),
        ]);
    }
}
