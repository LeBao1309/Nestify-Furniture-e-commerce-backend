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
            'is_active'       => $this->is_active,
        ];
    }
}
