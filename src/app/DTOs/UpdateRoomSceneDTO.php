<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Http\Requests\RoomScene\UpdateRoomSceneRequest;

final readonly class UpdateRoomSceneDTO
{
    public function __construct(
        public array $attributes,
        public ?array $items,
    ) {}

    public static function fromRequest(UpdateRoomSceneRequest $request): self
    {
        $validated = $request->validated();

        $attributes = array_intersect_key($validated, array_flip(['name', 'description', 'room_type', 'width', 'depth', 'height', 'wall_back', 'wall_left', 'wall_right', 'obstacles']));

        $items = array_key_exists('items', $validated)
            ? array_map(CreateRoomSceneDTO::flattenItem(...), $validated['items'])
            : null;

        return new self($attributes, $items);
    }
}
