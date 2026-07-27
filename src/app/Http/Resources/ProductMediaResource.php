<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * API representation of a ProductMedia record.
 *
 * Decision: `cloudinary_id` is intentionally OMITTED from this resource.
 * It is an internal operational field used for Cloudinary API calls and must
 * never be exposed in public or admin API responses.
 */
class ProductMediaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'product_id'     => $this->product_id,
            'variant_id'     => $this->variant_id, // null = agnostic (applies to all variants)
            'is_thumbnail'   => (bool) $this->is_thumbnail,
            'media_asset_id' => $this->media_asset_id,
            'url'            => $this->asset?->url,
            'type'           => $this->asset?->type instanceof \App\Enums\MediaType
                                ? $this->asset->type->value
                                : $this->asset?->type,
            'sort_order'     => $this->sort_order,
        ];
    }
}
