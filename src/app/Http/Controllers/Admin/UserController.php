<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AssignRolesRequest;
use App\Http\Requests\Admin\CreateStaffRequest;
use App\Http\Requests\Admin\UpdateUserStatusRequest;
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

    public function store(CreateStaffRequest $request): JsonResponse
    {
        $result = $this->service->createStaff(
            $request->validated('name'),
            $request->validated('email'),
            (int) $request->validated('role_id'),
            $request->user(),
        );

        return response()->json([
            'data' => new UserResource($result['user']),
            'meta' => ['invitation_sent' => $result['invitation_sent']],
        ], 201);
    }

    public function assignRoles(AssignRolesRequest $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);

        $user = $this->service->assignRoles($user, $request->validated('role_ids'));

        return response()->json(['data' => new UserResource($user)]);
    }

    public function setStatus(UpdateUserStatusRequest $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);

        $user = $this->service->setStatus($user, UserStatus::from($request->validated('status')));

        return response()->json(['data' => new UserResource($user)]);
    }
}
