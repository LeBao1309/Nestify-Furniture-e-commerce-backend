<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RoomSceneResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'description' => $this->description,
            'width'       => $this->width,
            'depth'       => $this->depth,
            'height'      => $this->height,
            'is_public'   => $this->is_public,
            'share_token' => $this->share_token,
            'items'       => RoomSceneItemResource::collection($this->whenLoaded('items')),
            'created_at'  => $this->created_at?->toIso8601String(),
        ];
    }
}
