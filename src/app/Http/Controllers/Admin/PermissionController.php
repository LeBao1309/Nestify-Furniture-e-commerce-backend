<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\PermissionResource;
use App\Models\Permission;
use Illuminate\Http\JsonResponse;

class PermissionController extends Controller
{
    /**
     * GET /api/admin/permissions — the full permission catalogue for the role
     * editor's checkbox matrix. Behind manage_users (same as role management).
     */
    public function index(): JsonResponse
    {
        $permissions = Permission::orderBy('slug')->get();

        return response()->json(['data' => PermissionResource::collection($permissions)]);
    }
}
