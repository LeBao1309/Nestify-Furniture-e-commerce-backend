<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class RoleResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'name'         => $this->name,
            'display_name' => $this->display_name,
            // Structural roles the code keys on by name — never editable/deletable.
            'locked'       => in_array($this->name, ['super_admin', 'customer'], true),
            'permissions'  => $this->whenLoaded('permissions', fn () => $this->permissions->pluck('slug')),
            'users_count'  => $this->whenCounted('users'),
        ];
    }
}
