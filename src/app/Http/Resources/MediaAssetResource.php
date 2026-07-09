<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** cloudinary_id is intentionally OMITTED (internal). */
class MediaAssetResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                => $this->id,
            'url'               => $this->url,
            'type'              => $this->type instanceof \App\Enums\MediaType ? $this->type->value : $this->type,
            'alt_text'          => $this->alt_text,
            'width'             => $this->width,
            'height'            => $this->height,
            'bytes'             => $this->bytes,
            'original_filename' => $this->original_filename,
            // usage_count only when the model exposes it (list/detail eager-computes it).
            'usage_count'       => $this->when(
                isset($this->usage_count) || method_exists($this->resource, 'usageCount'),
                fn () => $this->usage_count ?? $this->usageCount()
            ),
            'created_at'        => $this->created_at?->toIso8601String(),
        ];
    }
}
