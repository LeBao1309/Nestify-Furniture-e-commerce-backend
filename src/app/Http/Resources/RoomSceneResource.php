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
            'room_type'   => $this->room_type,
            'width'       => $this->width,
            'depth'       => $this->depth,
            'height'      => $this->height,
            'wall_back'   => $this->wall_back,
            'wall_left'   => $this->wall_left,
            'wall_right'  => $this->wall_right,
            'obstacles'   => $this->obstacles ?? [],
            'is_public'   => $this->is_public,
            'share_token' => $this->share_token,
            // Ảnh phối cảnh phòng (Cloudinary). preview_public_id KHÔNG serialize (guardrail cloudinary_id).
            'preview_url' => $this->preview_url,
            'items'       => RoomSceneItemResource::collection($this->whenLoaded('items')),
            'created_at'  => $this->created_at?->toIso8601String(),
        ];
    }
}
