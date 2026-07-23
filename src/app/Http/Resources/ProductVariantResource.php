<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductVariantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'sku'             => $this->sku,
            'name'            => $this->name,
            'attributes'      => $this->attributes,
            'price'           => (float) $this->price,
            'available_stock' => $this->available_stock, // accessor: stock_quantity - reserved_quantity
            'model_3d_url'    => $this->model_3d_url,
            // Public booleans communicate decision confidence without exposing
            // storage keys or internal model-processing metadata.
            'model_scale_confirmed' => $this->model_scaled_at !== null,
            'model_variant_fidelity_confirmed' => false,
            'is_active'       => $this->is_active,
            // Parent product context — present when `product` is eager-loaded
            // (cart/wishlist queries). Lets the storefront show a thumbnail,
            // the product name, and a link to the product page per line item.
            'product_name'    => $this->whenLoaded('product', fn () => $this->product?->name),
            'product_slug'    => $this->whenLoaded('product', fn () => $this->product?->slug),
            'thumbnail'       => $this->whenLoaded(
                'product',
                fn () => $this->product?->relationLoaded('media')
                    ? $this->product->media->first()?->asset?->url
                    : null,
            ),
        ];
    }
}
