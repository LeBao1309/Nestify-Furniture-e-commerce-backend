<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AssignRolesRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function __construct(private readonly UserService $service) {}

    public function index(Request $request): JsonResponse
    {
        $users = $this->service->list(
            $request->query('search'),
            $request->query('type'),
            $request->query('role'),
        );

        return response()->json([
            'data' => UserResource::collection($users->items()),
            'meta' => [
                'pagination' => [
                    'total'     => $users->total(),
                    'page'      => $users->currentPage(),
                    'last_page' => $users->lastPage(),
                    'per_page'  => $users->perPage(),
                ],
            ],
        ]);
    }

    public function assignRoles(AssignRolesRequest $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);

        $user = $this->service->assignRoles($user, $request->validated('role_ids'));

        return response()->json(['data' => new UserResource($user)]);
    }
}
