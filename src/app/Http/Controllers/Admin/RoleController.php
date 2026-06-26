<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\RoleResource;
use App\Models\Role;
use Illuminate\Http\JsonResponse;

class RoleController extends Controller
{
    /**
     * GET /api/admin/roles — list every role so the admin UI can offer them when
     * assigning roles to staff. Behind the manage_users permission (same as the user
     * list / assignRoles), so only user managers see the catalogue.
     */
    public function index(): JsonResponse
    {
        $roles = Role::orderBy('id')->get();

        return response()->json(['data' => RoleResource::collection($roles)]);
    }
}
