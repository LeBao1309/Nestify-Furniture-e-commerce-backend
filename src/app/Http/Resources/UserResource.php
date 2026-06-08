<?php
declare(strict_types=1);

namespace App\Http\Resources;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class UserResource extends JsonResource
{
    public static $wrap = null;
    public function toArray(Request $request): array
    {
        return [
            'id'                => $this->id,
            'name'              => $this->name,
            'email'             => $this->email,
            'status'            => $this->status,
            'roles'             => $this->whenLoaded('roles', fn() =>
            $this->roles->pluck('name')
            ),
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
        ];
    }
}
