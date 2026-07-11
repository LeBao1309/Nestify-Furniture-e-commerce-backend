<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreRoleRequest;
use App\Http\Requests\Admin\UpdateRoleRequest;
use App\Http\Resources\RoleResource;
use App\Models\Role;
use App\Services\RoleService;
use Illuminate\Http\JsonResponse;

class RoleController extends Controller
{
    public function __construct(private readonly RoleService $service) {}

    /**
     * GET /api/admin/roles — list every role so the admin UI can offer them when
     * assigning roles to staff. Behind the manage_users permission (same as the user
     * list / assignRoles), so only user managers see the catalogue.
     */
    public function index(): JsonResponse
    {
        $roles = Role::withCount('users')->with('permissions')->orderBy('id')->get();

        return response()->json(['data' => RoleResource::collection($roles)]);
    }

    public function store(StoreRoleRequest $request): JsonResponse
    {
        $role = $this->service->create(
            $request->validated('name'),
            $request->validated('display_name'),
            $request->validated('permissions', []),
        );

        return response()->json(['data' => new RoleResource($role->loadCount('users'))], 201);
    }

    public function update(UpdateRoleRequest $request, Role $role): JsonResponse
    {
        $role = $this->service->update(
            $role,
            $request->validated('display_name'),
            $request->validated('permissions', []),
        );

        return response()->json(['data' => new RoleResource($role->loadCount('users'))]);
    }

    public function destroy(Role $role): JsonResponse
    {
        $this->service->delete($role);

        return response()->json(null, 204);
    }
}
