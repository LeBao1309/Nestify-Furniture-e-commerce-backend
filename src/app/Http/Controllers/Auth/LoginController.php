<?php
declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\DTOs\LoginDTO;
use App\Exceptions\AccountArchivedException;
use App\Exceptions\InvalidCredentialsException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class LoginController extends Controller
{
    public function store(LoginRequest $request, AuthService $service): JsonResponse
    {
        return $this->authenticate($request, $service, 'customer');
    }

    public function admin(LoginRequest $request, AuthService $service): JsonResponse
    {
        return $this->authenticate($request, $service, 'staff');
    }

    private function authenticate(LoginRequest $request, AuthService $service, string $intent): JsonResponse
    {
        try {
            ['user' => $user, 'token' => $token] = $service->login(
                LoginDTO::fromRequest($request),
                $intent,
            );

            return response()->json([
                'data' => [
                    'token' => $token,
                    'user'  => new UserResource($user->load('roles.permissions')),
                ],
            ]);

        } catch (InvalidCredentialsException) {
            return response()->json([
                'error' => ['code' => 'UNAUTHENTICATED', 'message' => $intent === 'staff'
                    ? 'Email, mật khẩu hoặc quyền truy cập không hợp lệ.'
                    : 'Email hoặc mật khẩu không đúng.'],
            ], 401);

        } catch (AccountArchivedException) {
            return response()->json([
                'error' => ['code' => 'ACCOUNT_INACTIVE', 'message' => 'Tài khoản đã bị vô hiệu hóa.'],
            ], 403);
        }
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'data' => new UserResource($request->user()->load('roles.permissions')),
        ]);
    }
}
