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
            'id'         => $this->id,
            'product_id' => $this->product_id,
            'url'        => $this->url,
            'type'       => $this->type instanceof \App\Enums\MediaType
                                ? $this->type->value
                                : $this->type,
            'sort_order' => $this->sort_order,
        ];
    }
}
