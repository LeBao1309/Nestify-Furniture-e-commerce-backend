<?php

namespace App\Http\Resources;

use App\Enums\ReviewStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rating' => $this->rating,
            'title' => $this->title,
            'body' => $this->body,
            'status' => $this->status,
            'verified_purchase' => true,
            'evidence' => [
                'color_accuracy' => $this->color_accuracy,
                'size_fit' => $this->size_fit,
                'material_quality' => $this->material_quality,
                'delivery_experience' => $this->delivery_experience,
                'usage_duration' => $this->usage_duration,
            ],
            'moderation_flags' => $this->when(
                $this->status === ReviewStatus::Pending,
                $this->moderation_flags ?? [],
            ),
            'user' => $this->when($this->relationLoaded('user'), fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ]),
            'product' => $this->when($this->relationLoaded('product'), fn () => [
                'id' => $this->product->id,
                'name' => $this->product->name,
                'slug' => $this->product->slug,
            ]),
            'purchase' => $this->when($this->relationLoaded('order'), function () {
                $item = $this->order->items->first(fn ($candidate) => $candidate->variant?->product_id === $this->product_id);
                $snapshot = $item?->variant_snapshot ?? [];

                return [
                    'order_id' => $this->order_id,
                    'order_number' => $this->order->order_number,
                    'delivered_at' => $this->order->updated_at?->toIso8601String(),
                    'variant_name' => $snapshot['name'] ?? $item?->variant?->name,
                ];
            }),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
