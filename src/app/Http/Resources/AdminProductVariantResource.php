<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class AdminProductVariantResource extends ProductVariantResource
{
    public function toArray(Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'stock_quantity' => (int) $this->stock_quantity,
            'reserved_quantity' => (int) $this->reserved_quantity,
            'available_stock' => (int) $this->available_stock,
            'configured_sale_price' => $this->sale_price !== null ? (float) $this->sale_price : null,
            'flash_sale_enabled' => (bool) $this->flash_sale_enabled,
            'flash_sale_stock' => $this->flash_sale_stock !== null ? (int) $this->flash_sale_stock : null,
            'flash_sale_reserved_quantity' => (int) $this->flash_sale_reserved_quantity,
            'flash_sale_limit_per_order' => $this->flash_sale_limit_per_order !== null ? (int) $this->flash_sale_limit_per_order : null,
            'model_3d_key' => $this->model_3d_key,
            'model_source_bounds' => $this->model_source_bounds,
            'model_axis_map' => $this->model_axis_map,
            'model_reference_dimension' => $this->model_reference_dimension,
            'model_reference_axis' => $this->model_reference_axis,
            'model_reference_value_cm' => $this->model_reference_value_cm !== null
                ? (float) $this->model_reference_value_cm
                : null,
            'model_scale_factor' => $this->model_scale_factor !== null
                ? (float) $this->model_scale_factor
                : null,
            'width_cm' => $this->width_cm !== null ? (float) $this->width_cm : null,
            'height_cm' => $this->height_cm !== null ? (float) $this->height_cm : null,
            'depth_cm' => $this->depth_cm !== null ? (float) $this->depth_cm : null,
            'model_scaled_at' => $this->model_scaled_at?->toIso8601String(),
        ]);
    }
}
