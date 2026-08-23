<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductVariantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'name' => $this->name,
            'attributes' => $this->attributes,
            'price' => (float) $this->current_price,
            'regular_price' => (float) $this->price,
            'sale_price' => $this->is_on_sale ? (float) $this->sale_price : null,
            'is_on_sale' => $this->is_on_sale,
            'sale_starts_at' => $this->sale_starts_at?->toIso8601String(),
            'sale_ends_at' => $this->sale_ends_at?->toIso8601String(),
            'is_flash_sale' => $this->is_flash_sale,
            'flash_sale_remaining' => $this->flash_sale_enabled ? $this->flash_sale_remaining : null,
            'flash_sale_limit_per_order' => $this->flash_sale_enabled ? $this->flash_sale_limit_per_order : null,
            'available_stock' => $this->available_stock, // accessor: stock_quantity - reserved_quantity
            'model_3d_url' => $this->model_3d_url,
            // Public booleans communicate decision confidence without exposing
            // storage keys or internal model-processing metadata.
            'model_scale_confirmed' => $this->model_scaled_at !== null,
            // Confirmed real-world dimensions let the planner render a truthful
            // placeholder before the heavier GLB finishes loading.
            'width_cm' => $this->width_cm !== null ? (float) $this->width_cm : null,
            'height_cm' => $this->height_cm !== null ? (float) $this->height_cm : null,
            'depth_cm' => $this->depth_cm !== null ? (float) $this->depth_cm : null,
            // Local GLB axes, in metres. This is derived from the private axis
            // mapping so clients can size placeholders without learning the
            // model-processing representation.
            'model_size' => $this->publicModelSize(),
            'model_variant_fidelity_confirmed' => false,
            'is_active' => $this->is_active,
            // Parent product context — present when `product` is eager-loaded
            // (cart/wishlist queries). Lets the storefront show a thumbnail,
            // the product name, and a link to the product page per line item.
            'product_name' => $this->whenLoaded('product', fn () => $this->product?->name),
            'product_slug' => $this->whenLoaded('product', fn () => $this->product?->slug),
            'thumbnail' => $this->whenLoaded(
                'product',
                fn () => $this->product?->relationLoaded('media')
                    ? $this->product->media->first()?->asset?->url
                    : null,
            ),
        ];
    }

    /** @return array{x: float, y: float, z: float}|null */
    private function publicModelSize(): ?array
    {
        if ($this->model_scaled_at === null || $this->width_cm === null || $this->height_cm === null || $this->depth_cm === null) {
            return null;
        }

        $dimensions = [
            'width' => (float) $this->width_cm / 100,
            'height' => (float) $this->height_cm / 100,
            'depth' => (float) $this->depth_cm / 100,
        ];
        $axisMap = is_array($this->model_axis_map) ? $this->model_axis_map : [];
        $size = ['x' => $dimensions['width'], 'y' => $dimensions['height'], 'z' => $dimensions['depth']];

        foreach ($dimensions as $semantic => $value) {
            $axis = $axisMap[$semantic] ?? null;
            if (in_array($axis, ['x', 'y', 'z'], true)) {
                $size[$axis] = $value;
            }
        }

        return $size;
    }
}
