<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ProductVariant;
use App\Models\RoomScene;
use App\Models\RoomSceneItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RoomSceneItem> */
class RoomSceneItemFactory extends Factory
{
    protected $model = RoomSceneItem::class;

    public function definition(): array
    {
        return [
            'room_scene_id' => RoomScene::factory(),
            'variant_id'    => ProductVariant::factory(),
            'pos_x'         => fake()->randomFloat(2, 0, 5),
            'pos_y'         => 0,
            'pos_z'         => fake()->randomFloat(2, 0, 5),
            'rot_x'         => 0,
            'rot_y'         => fake()->randomFloat(2, 0, 360),
            'rot_z'         => 0,
            'scale_x'       => 1,
            'scale_y'       => 1,
            'scale_z'       => 1,
        ];
    }
}
