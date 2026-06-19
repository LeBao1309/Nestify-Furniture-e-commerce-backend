<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;

final class ProfileController extends Controller
{
    public function update(UpdateProfileRequest $request, AuthService $service): JsonResponse
    {
        $user = $service->updateProfile($request->user(), $request->validated());

        return response()->json([
            'data' => new UserResource($user->load('roles')),
        ]);
    }
}
