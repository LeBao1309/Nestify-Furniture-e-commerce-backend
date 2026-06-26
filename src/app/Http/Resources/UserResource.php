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
            // role_ids accompanies the role names so the admin UI can pre-select and
            // submit roles by id (assignRoles takes role_ids). Names stay for display
            // and for the auth layer's hasRole()/permission checks.
            'role_ids'          => $this->whenLoaded('roles', fn() =>
            $this->roles->pluck('id')
            ),
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
        ];
    }
}
