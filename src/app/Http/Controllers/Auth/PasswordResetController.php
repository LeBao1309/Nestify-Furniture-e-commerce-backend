<?php
declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Password;

final class PasswordResetController extends Controller
{
    public function sendLink(ForgotPasswordRequest $request): JsonResponse
    {
        $status = Password::sendResetLink(['email' => $request->validated('email')]);

        if ($status !== Password::RESET_LINK_SENT) {
            return response()->json([
                'error' => [
                    'code' => 'RESET_FAILED',
                    'message' => __($status)
                ],
            ], 422);
        }

        return response()->json([
            'data' => [
                'message' => 'Link đặt lại mật khẩu đã được gửi qua email.'
            ],
        ]);
    }

    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        $status = Password::reset(
            $request->only(
                'email',
                'password',
                'password_confirmation',
                'token'),
            function ($user, string $password) {
                $user->forceFill([
                    'password' => $password
                ])->save();
                $user->tokens()->delete();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json([
                'error' => [
                    'code' => 'RESET_FAILED',
                    'message' => __($status)],
            ], 422);
        }

        return response()->json([
            'data' => [
                'message' => 'Mật khẩu đã được đặt lại thành công.'
            ],
        ]);
    }
}
