<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Http\Requests\RoomScene\StoreRoomSceneRequest;

final readonly class CreateRoomSceneDTO
{
    public function __construct(
        public string $name,
        public ?string $description,
        public string $roomType,
        public float $width,
        public float $depth,
        public float $height,
        public bool $wallBack = true,
        public bool $wallLeft = true,
        public bool $wallRight = true,
        public array $obstacles = [],
        public array $items = [],
    ) {}

    public static function fromRequest(StoreRoomSceneRequest $request): self
    {
        return self::fromArray($request->validated());
    }

    public static function fromArray(array $data): self
    {
        return new self(
            name:        $data['name'],
            description: $data['description'] ?? null,
            roomType:    $data['room_type'] ?? 'other',
            width:       (float) $data['width'],
            depth:       (float) $data['depth'],
            height:      (float) $data['height'],
            wallBack:    (bool) ($data['wall_back'] ?? true),
            wallLeft:    (bool) ($data['wall_left'] ?? true),
            wallRight:   (bool) ($data['wall_right'] ?? true),
            obstacles:   $data['obstacles'] ?? [],
            items:       array_map(self::flattenItem(...), $data['items'] ?? []),
        );
    }

    /**
     * Flatten the nested { variant_id, position, rotation, scale } shape
     * into the discrete pos_x..scale_z columns of room_scene_items.
     */
    public static function flattenItem(array $item): array
    {
        $position = $item['position'] ?? [];
        $rotation = $item['rotation'] ?? [];
        $scale    = $item['scale'] ?? [];

        return [
            'variant_id' => (int) $item['variant_id'],
            'pos_x'      => $position['x'] ?? 0,
            'pos_y'      => $position['y'] ?? 0,
            'pos_z'      => $position['z'] ?? 0,
            'rot_x'      => $rotation['x'] ?? 0,
            'rot_y'      => $rotation['y'] ?? 0,
            'rot_z'      => $rotation['z'] ?? 0,
            'scale_x'    => $scale['x'] ?? 1,
            'scale_y'    => $scale['y'] ?? 1,
            'scale_z'    => $scale['z'] ?? 1,
        ];
    }
}
