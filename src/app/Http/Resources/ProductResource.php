<?php

namespace App\Http\Resources;

use App\Services\SeoScoreCalculator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'slug'        => $this->slug,
            'description' => $this->description,
            'meta_title'       => $this->meta_title,
            'meta_description' => $this->meta_description,
            'focus_keyword'    => $this->focus_keyword,
            'base_price'  => $this->when(
                $this->relationLoaded('variants') && $this->variants->isNotEmpty(),
                fn () => (float) $this->variants->where('is_active', true)->min('price'),
            ),
            'attributes'  => $this->attributes,
            'variant_options' => $this->variant_options ?? [],
            'status'      => $this->status,
            'thumbnail'   => $this->when(
                $this->relationLoaded('media') && $this->media->isNotEmpty(),
                fn () => ($this->media->firstWhere('is_thumbnail', true) ?? $this->media->first())?->asset?->url,
            ),
            'category'    => new CategoryResource($this->whenLoaded('category')),
            'variants'    => ProductVariantResource::collection($this->whenLoaded('variants')),
            'media'       => ProductMediaResource::collection($this->whenLoaded('media')),
            'pending_draft_score' => $this->when(
                $this->relationLoaded('seoDraft') && $this->seoDraft?->status === 'pending',
                fn () => SeoScoreCalculator::compute([
                    'metaTitle' => $this->seoDraft->meta_title,
                    'metaDescription' => $this->seoDraft->meta_description,
                    'description' => $this->seoDraft->description,
                    'focusKeyword' => $this->seoDraft->focus_keyword,
                ]),
            ),
            'created_at'  => $this->created_at?->toIso8601String(),
        ];
    }
}
