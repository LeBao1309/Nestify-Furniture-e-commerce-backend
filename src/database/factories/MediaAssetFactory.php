<?php
declare(strict_types=1);
namespace Database\Factories;

use App\Models\MediaAsset;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<MediaAsset> */
class MediaAssetFactory extends Factory
{
    protected $model = MediaAsset::class;

    public function definition(): array
    {
        return [
            'cloudinary_id'     => 'nestify/'.Str::random(20),
            'url'               => 'https://res.cloudinary.com/demo/image/upload/'.Str::random(10).'.jpg',
            'type'              => 'image',
            'alt_text'          => fake()->words(3, true),
            'width'             => 1200,
            'height'            => 800,
            'bytes'             => 240000,
            'original_filename' => fake()->slug().'.jpg',
        ];
    }
}
