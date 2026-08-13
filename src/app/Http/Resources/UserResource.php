<?php
declare(strict_types=1);

namespace App\Http\Resources;
use App\Models\Permission;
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
            'personalization_enabled' => (bool) ($this->personalization_enabled ?? true),
            'roles'             => $this->whenLoaded('roles', fn() =>
            $this->roles->pluck('name')
            ),
            // role_ids accompanies the role names so the admin UI can pre-select and
            // submit roles by id (assignRoles takes role_ids). Names stay for display
            // and for the auth layer's hasRole()/permission checks.
            'role_ids'          => $this->whenLoaded('roles', fn() =>
            $this->roles->pluck('id')
            ),
            'permissions'       => $this->whenLoaded('roles', function () {
                // super_admin bypasses every gate (Gate::before) — mirror that by
                // returning ALL permission slugs, not just the pivot union, so the
                // flat list never drifts when a new permission is added without a
                // re-sync of the super_admin role.
                if ($this->roles->contains('name', 'super_admin')) {
                    return Permission::query()->orderBy('slug')->pluck('slug')->all();
                }

                return $this->roles
                    ->flatMap(fn ($role) => $role->relationLoaded('permissions')
                        ? $role->permissions->pluck('slug')
                        : collect())
                    ->unique()
                    ->sort()
                    ->values()
                    ->all();
            }),
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
        ];
    }
}
