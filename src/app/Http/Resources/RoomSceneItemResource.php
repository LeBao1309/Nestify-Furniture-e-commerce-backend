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
            'variant' => [
                'id'           => $this->variant->id,
                'sku'          => $this->variant->sku,
                'model_3d_url' => $this->variant->model_3d_url,
            ],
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
