<?php
declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\DTOs\RegisterDTO;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;


class RegisterController extends \App\Http\Controllers\Controller
{
    public function store(RegisterRequest $request, AuthService $service): JsonResponse
    {
        ['user' => $user, 'token' => $token] = $service -> register(
            RegisterDto::fromRequest($request),
        );

        return response()->json([
            'data' => [
                'token' => $token,
                'user' => new UserResource($user->load('roles')),
                ],
            ], 201);
    }
}
