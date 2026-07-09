<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RoomSceneItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            // Reuse ProductVariantResource so scene items carry name/price/thumbnail
            // (needed for the planner bill-of-materials and the shared-scene view).
            // It exposes thumbnail via asset->url — cloudinary_id is never serialized.
            'variant' => new ProductVariantResource($this->whenLoaded('variant')),
            'position' => [
                'x' => $this->pos_x,
                'y' => $this->pos_y,
                'z' => $this->pos_z,
            ],
            'rotation' => [
                'x' => $this->rot_x,
                'y' => $this->rot_y,
                'z' => $this->rot_z,
            ],
            'scale' => [
                'x' => $this->scale_x,
                'y' => $this->scale_y,
                'z' => $this->scale_z,
            ],
        ];
    }
}
