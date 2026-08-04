<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminCategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'parent_id' => $this->parent_id,
            'image_url' => $this->asset?->url ?? $this->image_url,
            'image_public_id' => $this->image_public_id,
            'media_asset_id' => $this->media_asset_id,
            'children' => AdminCategoryResource::collection($this->whenLoaded('children')),
        ];
    }
}
