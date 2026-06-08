<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'rating'     => $this->rating,
            'title'      => $this->title,
            'body'       => $this->body,
            'status'     => $this->status,
            'user'       => $this->when($this->relationLoaded('user'), fn () => [
                'id'   => $this->user->id,
                'name' => $this->user->name,
            ]),
            'comments'   => ReviewCommentResource::collection($this->whenLoaded('comments')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
